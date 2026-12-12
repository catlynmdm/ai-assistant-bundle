<?php

declare(strict_types=1);

namespace Catlyn\AiAssistantBundle\Llm;

interface ChatModelInterface
{
    /**
     * Starts one request's worth of conversation.
     *
     * @param list<array{name: string, description: string, schema: array<string, mixed>}> $tools
     * @param list<array{role: 'user'|'assistant', text: string}>                          $history earlier turns, plain text
     */
    public function open(string $system, array $tools, array $history, string $userMessage): ChatSession;

    public function label(): string;
}
