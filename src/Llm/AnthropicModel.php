<?php

declare(strict_types=1);

namespace Catlyn\AiAssistantBundle\Llm;

use Anthropic\Client;

/** Claude through the official Anthropic PHP SDK. */
final class AnthropicModel implements ChatModelInterface
{
    public const DEFAULT_MODEL = 'claude-opus-5-5';

    public function __construct(
        private readonly Client $client,
        private readonly string $model = self::DEFAULT_MODEL,
        private readonly string $effort = 'medium',
        private readonly bool $fallbacks = true,
        private readonly int $maxTokens = 16000,
    ) {
    }

    public function label(): string
    {
        return 'Claude (' . $this->model . ')';
    }

    public function open(string $system, array $tools, array $history, string $userMessage): ChatSession
    {
        $messages = [];
        foreach ($history as $turn) {
            $messages[] = ['role' => $turn['role'], 'content' => $turn['text']];
        }
        $messages[] = ['role' => 'user', 'content' => $userMessage];

        $toolDefs = array_map(static fn (array $t): array => [
            'name' => $t['name'],
            'description' => $t['description'],
            'inputSchema' => $t['schema'],
        ], $tools);

        return new AnthropicSession($this->client, $this->model, $this->effort, $this->fallbacks, $this->maxTokens, $system, $toolDefs, $messages);
    }
}
