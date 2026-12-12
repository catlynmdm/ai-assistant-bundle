<?php

declare(strict_types=1);

namespace Catlyn\AiAssistantBundle\Controller;

use Catlyn\AiAssistantBundle\Action\ActionExecutor;
use Catlyn\AiAssistantBundle\Agent\Assistant;
use Catlyn\AiAssistantBundle\Audit\AuditLog;
use Catlyn\AiAssistantBundle\Catalog\CatalogGateway;
use Catlyn\AiAssistantBundle\Catalog\ClassInfo;
use Catlyn\AiAssistantBundle\Catalog\FieldInfo;
use Catlyn\AiAssistantBundle\Config\Settings;
use Catlyn\AiAssistantBundle\Config\SettingsRepository;
use Catlyn\AiAssistantBundle\Exception\AssistantException;
use Catlyn\AiAssistantBundle\Exception\ConfigurationException;
use Catlyn\AiAssistantBundle\Exception\ValidationException;
use Catlyn\AiAssistantBundle\Export\ExportStore;
use Catlyn\AiAssistantBundle\Export\ReportWriter;
use Catlyn\AiAssistantBundle\Llm\ModelFactory;
use Catlyn\AiAssistantBundle\Security\AccessGuard;
use Catlyn\AiAssistantBundle\Security\Actor;
use Catlyn\AiAssistantBundle\Security\CsrfGuard;
use Catlyn\AiAssistantBundle\Security\SecretBox;
use Catlyn\AiAssistantBundle\Tool\ToolRegistry;
use Catlyn\Model\User;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/**
 * JSON API behind the assistant screen. The new Catlyn UI can call it directly too.
 */
#[Route('/admin/catlyn/ai-assistant/api', name: 'catlyn_ai_assistant_api_')]
final class ApiController extends AbstractController
{
    public function __construct(
        private readonly AccessGuard $access,
        private readonly CsrfGuard $csrf,
        private readonly Assistant $assistant,
        private readonly ActionExecutor $actions,
        private readonly SettingsRepository $settings,
        private readonly SecretBox $secrets,
        private readonly ModelFactory $models,
        private readonly CatalogGateway $catalog,
        private readonly ToolRegistry $tools,
        private readonly AuditLog $audit,
        private readonly ExportStore $exports,
        private readonly LoggerInterface $logger,
    ) {
    }

    #[Route('/meta', name: 'meta', methods: ['GET'])]
    public function meta(Request $request): JsonResponse
    {
        return $this->guarded($request, false, false, function (User $user) {
            $settings = $this->settings->load();
            $actor = Actor::fromUser($user);
            $policy = $settings->policy->forRoles($actor->roleIds);

            return [
                'user' => ['name' => $actor->name, 'canConfigure' => AccessGuard::canConfigure($user)],
                'assistantName' => $settings->assistantName,
                'enabled' => $settings->enabled,
                'configured' => $settings->isConfigured(),
                'model' => $settings->model,
                'policy' => $policy->toArray(),
                'tools' => array_map(static fn ($t) => $t->name(), $this->tools->available($policy)),
                'dailyLimit' => $settings->dailyLimit,
                'usedToday' => $this->audit->countSince($actor->id, AuditLog::CHAT, new \DateTimeImmutable('today')),
            ];
        });
    }

    #[Route('/chat', name: 'chat', methods: ['POST'])]
    public function chat(Request $request): JsonResponse
    {
        return $this->guarded($request, true, false, function (User $user) use ($request) {
            $body = $this->body($request);
            $history = \is_array($body['history'] ?? null) ? $body['history'] : [];

            return $this->assistant->chat(Actor::fromUser($user), (string) ($body['message'] ?? ''), $history)->toArray();
        });
    }

    #[Route('/actions/{id}/confirm', name: 'action_confirm', methods: ['POST'], requirements: ['id' => '[a-f0-9]{32}'])]
    public function confirm(Request $request, string $id): JsonResponse
    {
        return $this->guarded($request, true, false, fn (User $user) => $this->actions->confirm($id, Actor::fromUser($user)));
    }

    #[Route('/actions/{id}/cancel', name: 'action_cancel', methods: ['POST'], requirements: ['id' => '[a-f0-9]{32}'])]
    public function cancel(Request $request, string $id): JsonResponse
    {
        return $this->guarded($request, true, false, function (User $user) use ($id) {
            $this->actions->cancel($id, Actor::fromUser($user));

            return ['status' => 'cancelled'];
        });
    }

    #[Route('/export/{token}', name: 'export', methods: ['GET'], requirements: ['token' => '[a-f0-9]{32}'])]
    public function export(Request $request, string $token): Response
    {
        try {
            $user = $this->access->denyUnlessAllowed($request);
        } catch (AccessDeniedException $e) {
            return new JsonResponse(['message' => $e->getMessage()], 403);
        }
        $file = $this->exports->open($token, (int) $user->getId());
        if (!$file) {
            return new JsonResponse(['message' => 'This download has expired or belongs to someone else. Ask for the report again.'], 404);
        }
        $response = new BinaryFileResponse($file['path']);
        $response->headers->set('Content-Type', $file['mime']);
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Cache-Control', 'no-store');
        $response->setContentDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, $file['filename'], 'report' . strrchr($file['filename'], '.'));

        return $response;
    }

    #[Route('/settings', name: 'settings', methods: ['GET'])]
    public function settings(Request $request): JsonResponse
    {
        return $this->guarded($request, false, true, fn () => $this->settingsPayload());
    }

    #[Route('/settings', name: 'settings_save', methods: ['POST'])]
    public function saveSettings(Request $request): JsonResponse
    {
        return $this->guarded($request, true, true, function (User $user) use ($request) {
            $body = $this->body($request);
            $settings = $this->candidate($body);
            if ($settings->enabled || $settings->apiKey !== '') {
                $settings->validate();
            } else {
                $settings->policy->validate();
            }
            $this->settings->save($settings, (int) $user->getId(), isset($body['version']) ? (int) $body['version'] : null);
            $this->audit->record(AuditLog::SETTINGS, Actor::fromUser($user), 'ok', null, null, 'Settings saved', ['policy' => $settings->policy->toArray(), 'enabled' => $settings->enabled, 'model' => $settings->model]);

            return $this->settingsPayload();
        });
    }

    #[Route('/settings/test', name: 'settings_test', methods: ['POST'])]
    public function test(Request $request): JsonResponse
    {
        return $this->guarded($request, true, true, function () use ($request) {
            $settings = $this->candidate($this->body($request));
            $settings->validate();
            $started = microtime(true);
            $model = $this->models->create($settings);
            $reply = $model->open('You check a connection. Reply with the single word OK.', [], [], 'Connection test')->send();

            return [
                'ok' => true,
                'model' => $model->label(),
                'reply' => mb_substr(trim($reply->text), 0, 80),
                'ms' => (int) round((microtime(true) - $started) * 1000),
            ];
        });
    }

    #[Route('/audit', name: 'audit', methods: ['GET'])]
    public function audit(Request $request): JsonResponse
    {
        return $this->guarded($request, false, true, function () use ($request) {
            $page = max(1, $request->query->getInt('page', 1));
            $filters = array_filter([
                'kind' => (string) $request->query->get('kind', ''),
                'status' => (string) $request->query->get('status', ''),
                'q' => mb_substr((string) $request->query->get('q', ''), 0, 100),
            ]);

            return $this->audit->list($filters, 50, ($page - 1) * 50) + [
                'page' => $page,
                'today' => $this->audit->stats(new \DateTimeImmutable('today')),
                'week' => $this->audit->stats(new \DateTimeImmutable('-7 days')),
            ];
        });
    }

    /** Saved settings, with the posted changes on top. An empty key keeps the saved one. */
    private function candidate(array $body): Settings
    {
        $current = $this->settings->load();
        $input = \is_array($body['settings'] ?? null) ? $body['settings'] : [];
        unset($input['apiKey']);
        $key = trim((string) ($body['apiKey'] ?? ''));
        if (!empty($body['clearKey'])) {
            $input['apiKey'] = '';
        } elseif ($key !== '') {
            $input['apiKey'] = $this->secrets->seal($key);
        }
        if (($input['provider'] ?? $current->provider) !== $current->provider && $key === '') {
            // A key for one provider is useless for another.
            $input['apiKey'] = '';
        }

        return $current->with($input);
    }

    /** @return array<string, mixed> */
    private function settingsPayload(): array
    {
        $settings = $this->settings->load();
        $data = $settings->toArray();
        unset($data['apiKey']);

        $roles = [];
        if (class_exists(\Catlyn\Model\User\Role\Listing::class)) {
            foreach ((new \Catlyn\Model\User\Role\Listing())->load() as $role) {
                if ($role instanceof \Catlyn\Model\User\Role) {
                    $roles[] = ['id' => (int) $role->getId(), 'name' => (string) $role->getName()];
                }
            }
        }

        return [
            'settings' => $data,
            'version' => $this->settings->version(),
            'key' => $this->secrets->describe($settings->apiKey),
            'dedicatedEncryptionKey' => $this->secrets->hasDedicatedKey(),
            'classes' => array_map(static fn (ClassInfo $c) => [
                'name' => $c->name,
                'title' => $c->title,
                'fields' => array_map(static fn (FieldInfo $f) => ['name' => $f->name, 'title' => $f->title, 'type' => $f->type], $c->fields),
            ], $this->catalog->classes()),
            'roles' => $roles,
            'formatsAvailable' => array_values(array_filter(['csv', 'xlsx', 'pdf'], [ReportWriter::class, 'supports'])),
        ];
    }

    private function body(Request $request): array
    {
        $data = json_decode($request->getContent() ?: '{}', true);

        return \is_array($data) ? $data : [];
    }

    private function guarded(Request $request, bool $write, bool $admin, callable $fn): JsonResponse
    {
        try {
            $user = $admin ? $this->access->denyUnlessAdmin($request) : $this->access->denyUnlessAllowed($request);
            if ($write) {
                $this->csrf->check($request);
            }
            $data = $fn($user);
            $response = $data instanceof JsonResponse ? $data : new JsonResponse($data);
        } catch (AccessDeniedException $e) {
            $response = new JsonResponse(['message' => $e->getMessage()], 403);
        } catch (ValidationException $e) {
            $response = new JsonResponse(['message' => $e->getMessage(), 'errors' => $e->errors], 422);
        } catch (ConfigurationException $e) {
            $response = new JsonResponse(['message' => $e->getMessage()], 409);
        } catch (AssistantException $e) {
            $response = new JsonResponse(['message' => $e->getMessage()], 400);
        } catch (\Throwable $e) {
            $this->logger->error('AI assistant request failed: {message}', ['message' => $e->getMessage(), 'exception' => $e]);
            $response = new JsonResponse(['message' => 'Something went wrong inside Catlyn. The details are in the Catlyn log.'], 500);
        }
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }
}
