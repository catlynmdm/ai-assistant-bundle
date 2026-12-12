<?php

declare(strict_types=1);

namespace Catlyn\AiAssistantBundle\Llm;

final class ModelReply
{
    public const END = 'end';
    public const TOOL_USE = 'tool_use';
    public const MAX_TOKENS = 'max_tokens';
    public const REFUSAL = 'refusal';

    /** @param list<ToolCall> $toolCalls */
    public function __construct(
        public readonly string $text,
        public readonly array $toolCalls,
        public readonly string $stopReason,
        public readonly int $inputTokens = 0,
        public readonly int $outputTokens = 0,
    ) {
    }

    public function wantsTools(): bool
    {
        return $this->stopReason === self::TOOL_USE && $this->toolCalls !== [];
    }
}
