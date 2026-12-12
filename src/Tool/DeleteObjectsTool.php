<?php

declare(strict_types=1);

namespace Catlyn\AiAssistantBundle\Tool;

use Catlyn\AiAssistantBundle\Exception\ValidationException;

final class DeleteObjectsTool extends AbstractWriteTool
{
    public function name(): string
    {
        return 'delete_objects';
    }

    public function description(): string
    {
        return 'Prepares moving data objects to the recycle bin, by id. Search first to get the ids. The user confirms before anything happens.';
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => ['ids' => ['type' => 'array', 'items' => ['type' => 'integer']]],
            'required' => ['ids'],
        ];
    }

    protected function module(): string
    {
        return 'objects';
    }

    protected function operation(): string
    {
        return 'delete';
    }

    public function prepare(array $input, ToolContext $context): WritePlan
    {
        $objects = $this->plan($input, $context);
        $count = \count($objects);

        return new WritePlan(
            $count === 1 ? 'Delete 1 object' : sprintf('Delete %d objects', $count),
            sprintf('Move %d objects to the recycle bin', $count),
            array_map(static fn (array $o) => ['label' => $o['class'], 'object' => $o['path'], 'before' => 'Exists', 'after' => 'In recycle bin'], \array_slice($objects, 0, 60)),
            ['They go to the recycle bin and can be restored there.'],
            true,
        );
    }

    public function apply(array $input, ToolContext $context): ToolResult
    {
        $deleted = [];
        $failed = [];
        foreach ($this->plan($input, $context) as $object) {
            try {
                $context->catalog->deleteObject((int) $object['id'], $context->actor);
                $deleted[] = ['id' => $object['id'], 'path' => $object['path']];
            } catch (ValidationException $e) {
                $failed[] = ['id' => $object['id'], 'path' => $object['path'], 'error' => $e->getMessage()];
            }
        }

        return new ToolResult(
            ['deleted' => $deleted, 'failed' => $failed],
            sprintf('Moved %d objects to the recycle bin%s', \count($deleted), $failed ? sprintf(', %d failed', \count($failed)) : ''),
            $deleted === [] && $failed !== [],
            ['type' => 'deleted', 'rows' => $deleted, 'failed' => $failed],
        );
    }

    /** @return list<array<string, mixed>> */
    private function plan(array $input, ToolContext $context): array
    {
        $context->requireObjects();
        $objects = [];
        foreach (self::ids($input, $context->policy->maxBulk) as $id) {
            $object = $context->catalog->checkObject($id, 'delete', $context->actor);
            if (!$context->policy->allowsClass((string) $object['class'])) {
                throw new ValidationException(sprintf('Object %d is a %s, a class the assistant may not change.', $id, $object['class']));
            }
            $objects[] = $object;
        }

        return $objects;
    }
}
