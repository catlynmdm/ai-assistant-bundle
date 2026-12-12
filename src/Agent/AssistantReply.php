<?php

declare(strict_types=1);

namespace Catlyn\AiAssistantBundle\Agent;

final class AssistantReply
{
    /** @param list<array<string, mixed>> $displays tables, object cards, previews and downloads shown with the answer */
    public function __construct(
        public readonly string $text,
        public readonly array $displays,
        public readonly int $steps,
        public readonly int $inputTokens,
        public readonly int $outputTokens,
    ) {
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'text' => $this->text,
            'displays' => $this->displays,
            'steps' => $this->steps,
            'usage' => ['input' => $this->inputTokens, 'output' => $this->outputTokens],
        ];
    }
}
