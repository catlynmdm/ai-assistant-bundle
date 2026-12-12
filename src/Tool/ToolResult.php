<?php

declare(strict_types=1);

namespace Catlyn\AiAssistantBundle\Tool;

final class ToolResult
{
    /**
     * @param array<string, mixed>      $data    what the model reads
     * @param array<string, mixed>|null $display what the user sees next to the answer (table, object, download)
     */
    public function __construct(
        public readonly array $data,
        public readonly string $summary,
        public readonly bool $isError = false,
        public readonly ?array $display = null,
    ) {
    }

    /**
     * @param array<string, mixed>      $data
     * @param array<string, mixed>|null $display
     */
    public static function ok(array $data, string $summary, ?array $display = null): self
    {
        return new self($data, $summary, false, $display);
    }

    public static function error(string $message): self
    {
        return new self(['error' => $message], $message, true);
    }

    public function forModel(): string
    {
        return json_encode($this->data, \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES | \JSON_PARTIAL_OUTPUT_ON_ERROR) ?: '{}';
    }
}
