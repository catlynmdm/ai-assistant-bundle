<?php

declare(strict_types=1);

namespace Catlyn\AiAssistantBundle\Tool;

/**
 * A tool that changes data. The assistant only prepares it, the user confirms it in the UI and then it is applied.
 */
interface WriteToolInterface extends ToolInterface
{
    /** @param array<string, mixed> $input */
    public function prepare(array $input, ToolContext $context): WritePlan;

    /**
     * Runs the plan. Everything is checked again, because rights or data may have changed since the preview.
     *
     * @param array<string, mixed> $input the same input prepare() got
     */
    public function apply(array $input, ToolContext $context): ToolResult;
}
