<?php

declare(strict_types=1);

namespace Catlyn\AiAssistantBundle\Llm;

use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final class OpenAiCompatibleSession implements ChatSession
{
    /**
     * @param list<array<string, mixed>> $tools
     * @param list<array<string, mixed>> $messages
     */
    public function __construct(
        private readonly HttpClientInterface $http,
        private readonly string $apiKey,
        private readonly string $model,
        private readonly string $baseUrl,
        private readonly int $maxTokens,
        private readonly array $tools,
        private array $messages,
    ) {
    }

    public function send(): ModelReply
    {
        $body = ['model' => $this->model, 'messages' => $this->messages, 'max_completion_tokens' => $this->maxTokens];
        if ($this->tools !== []) {
            $body['tools'] = $this->tools;
        }

        try {
            $response = $this->http->request('POST', $this->baseUrl . '/chat/completions', [
                'headers' => ['Authorization' => 'Bearer ' . $this->apiKey],
                'json' => $body,
                'timeout' => 120,
            ]);
            $status = $response->getStatusCode();
            $data = $response->toArray(false);
        } catch (ExceptionInterface) {
            throw new ModelException('Could not reach the model provider. Check the base URL and that the server can open outbound HTTPS connections.');
        }

        if ($status >= 400) {
            $detail = (string) ($data['error']['message'] ?? 'HTTP ' . $status);
            throw new ModelException(match (true) {
                $status === 401 => 'The model provider did not accept the API key. Check it in Setup.',
                $status === 404 => sprintf('The provider does not know the model "%s". Check the model name in Setup.', $this->model),
                $status === 429 => 'The model provider is rate limiting this API key right now. Try again in a minute.',
                default => 'The model provider returned an error: ' . $detail,
            });
        }

        $choice = $data['choices'][0] ?? null;
        if (!\is_array($choice) || !\is_array($choice['message'] ?? null)) {
            throw new ModelException('The model provider sent an answer in an unexpected format.');
        }
        $msg = $choice['message'];
        $this->messages[] = array_filter([
            'role' => 'assistant',
            'content' => $msg['content'] ?? null,
            'tool_calls' => $msg['tool_calls'] ?? null,
        ], static fn ($v) => $v !== null);

        $calls = [];
        foreach ($msg['tool_calls'] ?? [] as $call) {
            $args = json_decode((string) ($call['function']['arguments'] ?? '{}'), true);
            $calls[] = new ToolCall((string) $call['id'], (string) ($call['function']['name'] ?? ''), \is_array($args) ? $args : []);
        }

        $stop = match (true) {
            $calls !== [] => ModelReply::TOOL_USE,
            ($choice['finish_reason'] ?? '') === 'length' => ModelReply::MAX_TOKENS,
            ($choice['finish_reason'] ?? '') === 'content_filter' => ModelReply::REFUSAL,
            default => ModelReply::END,
        };

        return new ModelReply(
            trim((string) ($msg['content'] ?? '')),
            $calls,
            $stop,
            (int) ($data['usage']['prompt_tokens'] ?? 0),
            (int) ($data['usage']['completion_tokens'] ?? 0),
        );
    }

    public function addToolResults(array $results): void
    {
        foreach ($results as $r) {
            $this->messages[] = ['role' => 'tool', 'tool_call_id' => $r['id'], 'content' => ($r['isError'] ? 'Error: ' : '') . $r['content']];
        }
    }
}
