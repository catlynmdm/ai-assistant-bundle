<?php

declare(strict_types=1);

namespace Catlyn\AiAssistantBundle\Agent;

use Catlyn\AiAssistantBundle\Action\PendingActionRepository;
use Catlyn\AiAssistantBundle\Audit\AuditLog;
use Catlyn\AiAssistantBundle\Catalog\CatalogGateway;
use Catlyn\AiAssistantBundle\Catalog\ClassInfo;
use Catlyn\AiAssistantBundle\Config\SettingsRepository;
use Catlyn\AiAssistantBundle\Exception\AssistantException;
use Catlyn\AiAssistantBundle\Exception\ValidationException;
use Catlyn\AiAssistantBundle\Llm\ModelException;
use Catlyn\AiAssistantBundle\Llm\ModelFactory;
use Catlyn\AiAssistantBundle\Llm\ModelReply;
use Catlyn\AiAssistantBundle\Llm\ToolCall;
use Catlyn\AiAssistantBundle\Security\Actor;
use Catlyn\AiAssistantBundle\Tool\ToolContext;
use Catlyn\AiAssistantBundle\Tool\ToolInterface;
use Catlyn\AiAssistantBundle\Tool\ToolRegistry;
use Catlyn\AiAssistantBundle\Tool\WriteToolInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * The tool loop: the model asks for tools, reads run straight away, writes turn into previews the user confirms.
 */
class Assistant
{
    public const MAX_MESSAGE = 8000;
    private const MAX_HISTORY = 20;
    private const MAX_WRITES_PER_TURN = 5;
    private const MAX_RESULT_CHARS = 60000;

    public function __construct(
        private readonly SettingsRepository $settings,
        private readonly ModelFactory $models,
        private readonly ToolRegistry $tools,
        private readonly CatalogGateway $catalog,
        private readonly PendingActionRepository $pending,
        private readonly AuditLog $audit,
        private readonly LoggerInterface $logger = new NullLogger(),
    ) {
    }

    /** @param list<array{role?: mixed, text?: mixed}> $history earlier turns of this chat, plain text only */
    public function chat(Actor $actor, string $message, array $history = []): AssistantReply
    {
        $message = trim($message);
        if ($message === '') {
            throw new ValidationException('Type a question or a request.');
        }
        if (mb_strlen($message) > self::MAX_MESSAGE) {
            throw new ValidationException(sprintf('That message is too long. Keep it under %d characters.', self::MAX_MESSAGE));
        }

        $settings = $this->settings->load();
        if (!$settings->enabled) {
            throw new AssistantException('The assistant is switched off. An admin can switch it on under Setup.');
        }
        if ($settings->dailyLimit > 0 && $this->audit->countSince($actor->id, AuditLog::CHAT, new \DateTimeImmutable('today')) >= $settings->dailyLimit) {
            throw new AssistantException(sprintf('You have used today\'s %d questions. The limit resets at midnight.', $settings->dailyLimit));
        }

        $policy = $settings->policy->forRoles($actor->roleIds);
        $context = new ToolContext($actor, $policy, $this->catalog);
        $tools = $this->tools->available($policy);
        $model = $this->models->create($settings);

        $classes = $policy->allowsModule('objects') ? array_map(static fn (ClassInfo $c) => $c->name, $context->classes()) : [];
        $system = SystemPrompt::build($settings->assistantName, $actor, $policy, $tools, $classes, $this->catalog->languages(), new \DateTimeImmutable());
        $definitions = array_map(static fn (ToolInterface $t) => ['name' => $t->name(), 'description' => $t->description(), 'schema' => $t->schema()], $tools);

        $session = $model->open($system, $definitions, self::history($history), $message);
        $displays = [];
        $text = '';
        $in = 0;
        $out = 0;
        $writes = 0;
        $steps = 0;

        try {
            while (true) {
                ++$steps;
                $reply = $session->send();
                $in += $reply->inputTokens;
                $out += $reply->outputTokens;

                if ($reply->stopReason === ModelReply::REFUSAL) {
                    $text = 'I can\'t help with that request.';
                    break;
                }
                if (!$reply->wantsTools()) {
                    $text = trim($reply->text);
                    if ($reply->stopReason === ModelReply::MAX_TOKENS) {
                        $text .= ($text !== '' ? "\n\n" : '') . '(The answer was cut off. Ask for a shorter answer or narrow the request.)';
                    }
                    break;
                }
                if ($steps >= $settings->maxSteps) {
                    $text = trim($reply->text . "\n\nI stopped after {$steps} steps without finishing. Try a narrower request.");
                    break;
                }

                $results = [];
                foreach ($reply->toolCalls as $call) {
                    $result = $this->execute($call, $context, $message, $writes);
                    if ($result['display'] !== null) {
                        $displays[] = $result['display'];
                    }
                    $results[] = ['id' => $call->id, 'content' => $result['content'], 'isError' => $result['isError']];
                }
                $session->addToolResults($results);
            }
        } catch (ModelException $e) {
            $this->audit->record(AuditLog::CHAT, $actor, 'error', null, $message, $e->getMessage(), [], $in, $out);
            throw $e;
        }

        if ($text === '') {
            $text = $displays !== [] ? 'Here is what I found.' : 'I have no answer for that.';
        }
        $this->audit->record(AuditLog::CHAT, $actor, 'ok', null, $message, mb_substr($text, 0, 500), ['steps' => $steps, 'model' => $model->label()], $in, $out);

        return new AssistantReply($text, $displays, $steps, $in, $out);
    }

    /** @return array{content: string, isError: bool, display: array<string, mixed>|null} */
    private function execute(ToolCall $call, ToolContext $context, string $prompt, int &$writes): array
    {
        $tool = $this->tools->get($call->name);
        if (!$tool || !$tool->permits($context->policy)) {
            // The model only sees allowed tools; this catches a stale or made up name.
            $this->audit->record(AuditLog::BLOCKED, $context->actor, 'blocked', $call->name, $prompt, 'Tool not allowed by the AI policy');

            return self::error(sprintf('The tool "%s" is not enabled by the admin.', $call->name));
        }

        try {
            if ($tool instanceof WriteToolInterface) {
                if (++$writes > self::MAX_WRITES_PER_TURN) {
                    return self::error('Too many changes in one answer. Ask the user to confirm these first.');
                }
                $plan = $tool->prepare($call->input, $context);
                $action = $this->pending->create($context->actor->id, $tool->name(), $call->input, $plan, $prompt);
                $this->audit->record(AuditLog::PREPARE, $context->actor, 'ok', $tool->name(), $prompt, $plan->summary, ['input' => $call->input]);

                return [
                    'content' => json_encode([
                        'status' => 'waiting_for_user_confirmation',
                        'preview' => $plan->summary,
                        'warnings' => $plan->warnings,
                        'note' => 'Nothing is saved yet. The user sees a preview with Confirm and Cancel buttons.',
                    ], \JSON_UNESCAPED_UNICODE),
                    'isError' => false,
                    'display' => ['type' => 'pending', 'action' => $action->toArray()],
                ];
            }

            $result = $tool->run($call->input, $context);
            $this->audit->record(AuditLog::READ, $context->actor, $result->isError ? 'error' : 'ok', $tool->name(), $prompt, $result->summary, ['input' => $call->input]);
            $content = $result->forModel();
            if (\strlen($content) > self::MAX_RESULT_CHARS) {
                $content = json_encode(['note' => 'The result was too large to show you in full. Narrow the search or ask for fewer fields.', 'partial' => mb_substr($content, 0, self::MAX_RESULT_CHARS)], \JSON_UNESCAPED_UNICODE);
            }

            return ['content' => $content, 'isError' => $result->isError, 'display' => $result->display];
        } catch (ValidationException|AssistantException $e) {
            $this->audit->record(AuditLog::READ, $context->actor, 'error', $tool->name(), $prompt, $e->getMessage(), ['input' => $call->input]);

            return self::error($e->getMessage());
        } catch (\Throwable $e) {
            $this->logger->error('AI assistant tool {tool} failed: {message}', ['tool' => $tool->name(), 'message' => $e->getMessage(), 'exception' => $e]);
            $this->audit->record(AuditLog::READ, $context->actor, 'error', $tool->name(), $prompt, 'Internal error', ['input' => $call->input]);

            return self::error('The tool failed inside Catlyn. Tell the user it did not work; the details are in the Catlyn log.');
        }
    }

    /** @return array{content: string, isError: bool, display: null} */
    private static function error(string $message): array
    {
        return ['content' => json_encode(['error' => $message], \JSON_UNESCAPED_UNICODE), 'isError' => true, 'display' => null];
    }

    /**
     * Keeps the last turns as plain text, starting with the user, roles alternating.
     *
     * @param list<array{role?: mixed, text?: mixed}> $history
     *
     * @return list<array{role: string, text: string}>
     */
    public static function history(array $history): array
    {
        $out = [];
        foreach (\array_slice($history, -self::MAX_HISTORY) as $turn) {
            $role = ($turn['role'] ?? '') === 'assistant' ? 'assistant' : 'user';
            $text = trim(mb_substr((string) ($turn['text'] ?? ''), 0, self::MAX_MESSAGE));
            if ($text === '' || ($out === [] && $role === 'assistant')) {
                continue;
            }
            $last = array_key_last($out);
            if ($last !== null && $out[$last]['role'] === $role) {
                $out[$last]['text'] .= "\n\n" . $text;
                continue;
            }
            $out[] = ['role' => $role, 'text' => $text];
        }
        // The new message is a user turn, so history must end with the assistant.
        if ($out !== [] && $out[array_key_last($out)]['role'] === 'user') {
            array_pop($out);
        }

        return $out;
    }
}
