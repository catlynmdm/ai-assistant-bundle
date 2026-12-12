<?php

declare(strict_types=1);

namespace Catlyn\AiAssistantBundle\Tool;

use Catlyn\AiAssistantBundle\Config\Policy;

interface ToolInterface
{
    public function name(): string;

    public function description(): string;

    /** @return array<string, mixed> JSON schema of the input */
    public function schema(): array;

    /** Whether the admin's policy lets the assistant use this tool at all. */
    public function permits(Policy $policy): bool;

    /** @param array<string, mixed> $input */
    public function run(array $input, ToolContext $context): ToolResult;
}
