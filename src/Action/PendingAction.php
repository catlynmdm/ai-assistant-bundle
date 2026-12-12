<?php

declare(strict_types=1);

namespace Catlyn\AiAssistantBundle\Action;

final class PendingAction
{
    public const PENDING = 'pending';
    public const RUNNING = 'running';
    public const DONE = 'done';
    public const FAILED = 'failed';
    public const CANCELLED = 'cancelled';
    public const EXPIRED = 'expired';

    /**
     * @param array<string, mixed> $input   the tool input, applied again on confirm
     * @param array<string, mixed> $preview WritePlan::toArray()
     */
    public function __construct(
        public readonly string $id,
        public readonly int $userId,
        public readonly string $tool,
        public readonly array $input,
        public readonly array $preview,
        public readonly string $prompt,
        public readonly string $status,
        public readonly \DateTimeImmutable $createdAt,
        public readonly \DateTimeImmutable $expiresAt,
    ) {
    }

    public function isOpen(\DateTimeImmutable $now): bool
    {
        return $this->status === self::PENDING && $this->expiresAt > $now;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'tool' => $this->tool,
            'status' => $this->status,
            'preview' => $this->preview,
            'expiresAt' => $this->expiresAt->format(\DATE_ATOM),
        ];
    }
}
