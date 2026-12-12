<?php

declare(strict_types=1);

namespace Catlyn\AiAssistantBundle\Llm;

use Anthropic\Client;
use Anthropic\Core\Exceptions\APIConnectionException;
use Anthropic\Core\Exceptions\APIStatusException;
use Anthropic\Core\Exceptions\AuthenticationException;
use Anthropic\Core\Exceptions\BadRequestException;
use Anthropic\Core\Exceptions\NotFoundException;
use Anthropic\Core\Exceptions\OverloadedException;
use Anthropic\Core\Exceptions\PermissionDeniedException;
use Anthropic\Core\Exceptions\RateLimitException;

final class AnthropicSession implements ChatSession
{
    /**
     * @param list<array<string, mixed>> $tools
     * @param list<array<string, mixed>> $messages
     */
    public function __construct(
        private readonly Client $client,
        private readonly string $model,
        private readonly string $effort,
        private readonly bool $fallbacks,
        private readonly int $maxTokens,
        private readonly string $system,
        private readonly array $tools,
        private array $messages,
    ) {
    }

    public function send(): ModelReply
    {
        $params = [
            'maxTokens' => $this->maxTokens,
            'messages' => $this->messages,
            'model' => $this->model,
            'system' => [['type' => 'text', 'text' => $this->system, 'cacheControl' => ['type' => 'ephemeral']]],
            'outputConfig' => ['effort' => $this->effort],
        ];
        if ($this->tools !== []) {
            $params['tools'] = $this->tools;
        }

        try {
            $message = $this->fallbacks
                ? $this->client->beta->messages->create(...$params, fallbacks: 'default', betas: [self::fallbackBeta()])
                : $this->client->messages->create(...$params);
        } catch (AuthenticationException) {
            throw new ModelException('Claude did not accept the API key. Check it in Setup.');
        } catch (PermissionDeniedException) {
            throw new ModelException('This API key may not use the selected Claude model.');
        } catch (NotFoundException) {
            throw new ModelException(sprintf('Claude does not know the model "%s". Check the model name in Setup.', $this->model));
        } catch (RateLimitException) {
            throw new ModelException('Claude is rate limiting this API key right now. Try again in a minute.');
        } catch (OverloadedException) {
            throw new ModelException('Claude is overloaded right now. Try again in a minute.');
        } catch (BadRequestException $e) {
            throw new ModelException('Claude rejected the request: ' . $e->getMessage());
        } catch (APIStatusException $e) {
            throw new ModelException('Claude returned an error: ' . $e->getMessage());
        } catch (APIConnectionException) {
            throw new ModelException('Could not reach Claude. Check the server can open outbound HTTPS connections.');
        }

        // Append the whole turn unchanged, thinking blocks included, so the next request replays it as sent.
        $this->messages[] = ['role' => 'assistant', 'content' => $message->content];

        $text = '';
        $calls = [];
        foreach ($message->content as $block) {
            if ($block->type === 'text') {
                $text .= ($text === '' ? '' : "\n") . $block->text;
            } elseif ($block->type === 'tool_use') {
                $input = $block->input;
                $calls[] = new ToolCall($block->id, $block->name, \is_array($input) ? $input : (array) json_decode((string) json_encode($input), true));
            }
        }

        $stop = match ($message->stopReason) {
            'tool_use' => ModelReply::TOOL_USE,
            'max_tokens' => ModelReply::MAX_TOKENS,
            'refusal' => ModelReply::REFUSAL,
            default => ModelReply::END,
        };

        return new ModelReply($text, $calls, $stop, (int) $message->usage->inputTokens, (int) $message->usage->outputTokens);
    }

    public function addToolResults(array $results): void
    {
        $this->messages[] = ['role' => 'user', 'content' => array_map(static fn (array $r): array => [
            'type' => 'tool_result',
            'toolUseID' => $r['id'],
            'content' => $r['content'],
            'isError' => $r['isError'],
        ], $results)];
    }

    private static function fallbackBeta(): string
    {
        return 'server-side-fallback-2026-07-01';
    }
}
