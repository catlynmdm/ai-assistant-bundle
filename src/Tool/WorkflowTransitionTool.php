<?php

declare(strict_types=1);

namespace Catlyn\AiAssistantBundle\Tool;

use Catlyn\AiAssistantBundle\Exception\ValidationException;

final class WorkflowTransitionTool extends AbstractWriteTool
{
    public function name(): string
    {
        return 'workflow_transition';
    }

    public function description(): string
    {
        return 'Prepares a workflow step on one data object. Call list_workflow_transitions first for the exact workflow and transition names. The user confirms before it runs.';
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'id' => ['type' => 'integer'],
                'workflow' => ['type' => 'string'],
                'transition' => ['type' => 'string'],
                'comment' => ['type' => 'string', 'description' => 'Note saved with the step, if the user gave one.'],
            ],
            'required' => ['id', 'workflow', 'transition'],
        ];
    }

    protected function module(): string
    {
        return 'workflow';
    }

    protected function operation(): string
    {
        return 'update';
    }

    public function prepare(array $input, ToolContext $context): WritePlan
    {
        [$object, $step] = $this->plan($input, $context);

        return new WritePlan(
            sprintf('Workflow: %s', $step['label']),
            sprintf('Apply "%s" (%s) to %s', $step['transition'], $step['workflow'], $object['path']),
            array_values(array_filter([
                ['object' => $object['path'], 'label' => 'Workflow step', 'after' => $step['label']],
                trim((string) ($input['comment'] ?? '')) !== '' ? ['object' => $object['path'], 'label' => 'Note', 'after' => trim((string) $input['comment'])] : null,
            ])),
        );
    }

    public function apply(array $input, ToolContext $context): ToolResult
    {
        [$object, $step] = $this->plan($input, $context);
        $result = $context->catalog->applyTransition((int) $object['id'], $step['workflow'], $step['transition'], trim((string) ($input['comment'] ?? '')) ?: null, $context->actor);

        return ToolResult::ok(
            ['applied' => $step, 'object' => $context->visible($result)],
            sprintf('Applied %s to %s', $step['transition'], $object['path']),
        );
    }

    /** @return array{0: array<string, mixed>, 1: array{workflow: string, transition: string, label: string}} */
    private function plan(array $input, ToolContext $context): array
    {
        $context->requireObjects();
        $id = self::int($input, 'id', 0, 0, \PHP_INT_MAX);
        $object = $context->catalog->checkObject($id, 'save', $context->actor);
        if (!$context->policy->allowsClass((string) $object['class'])) {
            throw new ValidationException(sprintf('Object %d is a %s, a class the assistant may not change.', $id, $object['class']));
        }
        $workflow = trim((string) ($input['workflow'] ?? ''));
        $transition = trim((string) ($input['transition'] ?? ''));
        foreach ($context->catalog->workflowTransitions($id, $context->actor) as $step) {
            if ($step['workflow'] === $workflow && $step['transition'] === $transition) {
                return [$object, $step];
            }
        }

        throw new ValidationException(sprintf('"%s" in workflow "%s" is not possible for object %d right now. Call list_workflow_transitions.', $transition, $workflow, $id));
    }
}
