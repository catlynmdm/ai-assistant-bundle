<?php

declare(strict_types=1);

namespace Catlyn\AiAssistantBundle\Tool;

final class WritePlan
{
    /**
     * @param list<array{label: string, before?: mixed, after?: mixed, object?: string}> $changes what the user sees before confirming
     * @param list<string>                                                              $warnings
     */
    public function __construct(
        public readonly string $title,
        public readonly string $summary,
        public readonly array $changes,
        public readonly array $warnings = [],
        public readonly bool $destructive = false,
    ) {
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'title' => $this->title,
            'summary' => $this->summary,
            'changes' => $this->changes,
            'warnings' => $this->warnings,
            'destructive' => $this->destructive,
        ];
    }
}
