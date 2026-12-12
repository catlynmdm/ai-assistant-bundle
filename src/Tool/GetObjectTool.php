<?php

declare(strict_types=1);

namespace Catlyn\AiAssistantBundle\Tool;

use Catlyn\AiAssistantBundle\Exception\ValidationException;

final class GetObjectTool extends AbstractTool
{
    public function name(): string
    {
        return 'get_object';
    }

    public function description(): string
    {
        return 'Reads one data object by id with all of its fields, or the fields you name.';
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'id' => ['type' => 'integer'],
                'fields' => ['type' => 'array', 'items' => ['type' => 'string']],
                'language' => ['type' => 'string'],
            ],
            'required' => ['id'],
        ];
    }

    protected function module(): string
    {
        return 'objects';
    }

    protected function operation(): string
    {
        return 'read';
    }

    public function run(array $input, ToolContext $context): ToolResult
    {
        $context->requireObjects();
        $id = self::int($input, 'id', 0, 0, \PHP_INT_MAX);
        $object = $context->catalog->getObject($id, self::strings($input, 'fields', 60), $context->language($input['language'] ?? null), $context->actor);
        if (!$object || !$context->policy->allowsClass((string) $object['class'])) {
            throw new ValidationException(sprintf('Object %d does not exist, you cannot see it, or its class is not open to the assistant.', $id));
        }
        $object = $context->visible($object);

        return ToolResult::ok($object, sprintf('Read %s %d', $object['class'], $id), ['type' => 'object', 'object' => $object]);
    }
}
