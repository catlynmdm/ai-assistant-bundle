<?php

declare(strict_types=1);

namespace Catlyn\AiAssistantBundle\Action;

use Catlyn\AiAssistantBundle\Audit\AuditLog;
use Catlyn\AiAssistantBundle\Catalog\CatalogGateway;
use Catlyn\AiAssistantBundle\Config\SettingsRepository;
use Catlyn\AiAssistantBundle\Exception\AssistantException;
use Catlyn\AiAssistantBundle\Exception\ValidationException;
use Catlyn\AiAssistantBundle\Security\Actor;
use Catlyn\AiAssistantBundle\Tool\ToolContext;
use Catlyn\AiAssistantBundle\Tool\ToolRegistry;
use Catlyn\AiAssistantBundle\Tool\WriteToolInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * Applies a change the user confirmed. Policy and rights are checked again here, not taken from the preview.
 */
class ActionExecutor
{
    public function __construct(
        private readonly PendingActionRepository $pending,
        private readonly SettingsRepository $settings,
        private readonly ToolRegistry $tools,
        private readonly CatalogGateway $catalog,
        private readonly AuditLog $audit,
        private readonly LoggerInterface $logger = new NullLogger(),
    ) {
    }

    /** @return array{status: string, summary: string, display: array<string, mixed>|null, failed: list<mixed>} */
    public function confirm(string $id, Actor $actor): array
    {
        $action = $this->pending->find($id);
        if (!$action || $action->userId !== $actor->id) {
            throw new AssistantException('This change is not available.');
        }
        if ($action->status !== PendingAction::PENDING) {
            throw new AssistantException(match ($action->status) {
                PendingAction::DONE => 'This change was already applied.',
                PendingAction::CANCELLED => 'This change was cancelled.',
                PendingAction::RUNNING => 'This change is being applied right now.',
                default => 'This preview is no longer valid. Ask again.',
            });
        }
        if (!$action->isOpen(new \DateTimeImmutable())) {
            $this->pending->finish($id, PendingAction::EXPIRED);
            throw new AssistantException('This preview expired after 30 minutes. Ask again to get a fresh one.');
        }

        $settings = $this->settings->load();
        $policy = $settings->policy->forRoles($actor->roleIds);
        $tool = $this->tools->get($action->tool);
        if (!$settings->enabled || !$tool instanceof WriteToolInterface || !$tool->permits($policy)) {
            $this->pending->finish($id, PendingAction::CANCELLED);
            $this->audit->record(AuditLog::BLOCKED, $actor, 'blocked', $action->tool, $action->prompt, 'Policy changed before confirmation');
            throw new AssistantException('The admin has switched this off since the preview, so nothing was changed.');
        }
        if (!$this->pending->claim($id)) {
            throw new AssistantException('This change is already being applied.');
        }

        try {
            $result = $tool->apply($action->input, new ToolContext($actor, $policy, $this->catalog));
        } catch (ValidationException|AssistantException $e) {
            $this->pending->finish($id, PendingAction::FAILED);
            $this->audit->record(AuditLog::CONFIRM, $actor, 'error', $action->tool, $action->prompt, $e->getMessage(), ['input' => $action->input]);

            return ['status' => 'failed', 'summary' => $e->getMessage(), 'display' => null, 'failed' => []];
        } catch (\Throwable $e) {
            $this->pending->finish($id, PendingAction::FAILED);
            $this->logger->error('AI assistant action {tool} failed: {message}', ['tool' => $action->tool, 'message' => $e->getMessage(), 'exception' => $e]);
            $this->audit->record(AuditLog::CONFIRM, $actor, 'error', $action->tool, $action->prompt, 'Internal error', ['input' => $action->input]);

            return ['status' => 'failed', 'summary' => 'Catlyn could not apply the change. The details are in the Catlyn log.', 'display' => null, 'failed' => []];
        }

        $this->pending->finish($id, $result->isError ? PendingAction::FAILED : PendingAction::DONE);
        $this->audit->record(AuditLog::CONFIRM, $actor, $result->isError ? 'error' : 'ok', $action->tool, $action->prompt, $result->summary, ['input' => $action->input, 'result' => $result->data]);

        return [
            'status' => $result->isError ? 'failed' : 'done',
            'summary' => $result->summary,
            'display' => $result->display,
            'failed' => (array) ($result->data['failed'] ?? []),
        ];
    }

    public function cancel(string $id, Actor $actor): void
    {
        $action = $this->pending->find($id);
        if ($action && $this->pending->cancel($id, $actor->id)) {
            $this->audit->record(AuditLog::CANCEL, $actor, 'ok', $action->tool, $action->prompt, $action->preview['summary'] ?? null);
        }
    }
}
