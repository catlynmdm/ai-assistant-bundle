<?php

declare(strict_types=1);

namespace Catlyn\AiAssistantBundle\Llm;

use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Any provider that speaks the OpenAI chat completions format (OpenAI, Azure OpenAI, Mistral, a local Ollama...).
 * Claude has its own adapter on the official SDK.
 */
final class OpenAiCompatibleModel implements ChatModelInterface
{
    public function __construct(
        private readonly HttpClientInterface $http,
        private readonly string $apiKey,
        private readonly string $model,
        private readonly string $baseUrl = 'https://api.openai.com/v1',
        private readonly int $maxTokens = 8000,
    ) {
    }

    public function label(): string
    {
        return $this->model;
    }

    public function open(string $system, array $tools, array $history, string $userMessage): ChatSession
    {
        $messages = [['role' => 'system', 'content' => $system]];
        foreach ($history as $turn) {
            $messages[] = ['role' => $turn['role'], 'content' => $turn['text']];
        }
        $messages[] = ['role' => 'user', 'content' => $userMessage];

        $defs = array_map(static fn (array $t): array => [
            'type' => 'function',
            'function' => ['name' => $t['name'], 'description' => $t['description'], 'parameters' => $t['schema']],
        ], $tools);

        return new OpenAiCompatibleSession($this->http, $this->apiKey, $this->model, rtrim($this->baseUrl, '/'), $this->maxTokens, $defs, $messages);
    }
}
