<?php

declare(strict_types=1);

namespace Catlyn\AiAssistantBundle\Tool;

use Catlyn\AiAssistantBundle\Exception\ValidationException;

final class ListWorkflowTransitionsTool extends AbstractTool
{
    public function name(): string
    {
        return 'list_workflow_transitions';
    }

    public function description(): string
    {
        return 'Lists the workflow steps that can be taken on a data object right now, for example "send to review" or "approve".';
    }

    public function schema(): array
    {
        return ['type' => 'object', 'properties' => ['id' => ['type' => 'integer']], 'required' => ['id']];
    }

    protected function module(): string
    {
        return 'workflow';
    }

    protected function operation(): string
    {
        return 'read';
    }

    public function run(array $input, ToolContext $context): ToolResult
    {
        $context->requireObjects();
        $id = self::int($input, 'id', 0, 0, \PHP_INT_MAX);
        $object = $context->catalog->getObject($id, [], null, $context->actor);
        if (!$object || !$context->policy->allowsClass((string) $object['class'])) {
            throw new ValidationException(sprintf('Object %d does not exist or is not open to the assistant.', $id));
        }
        $transitions = $context->catalog->workflowTransitions($id, $context->actor);

        return ToolResult::ok(
            ['id' => $id, 'path' => $object['path'], 'transitions' => $transitions],
            sprintf('Listed %d workflow steps for object %d', \count($transitions), $id),
        );
    }
}
