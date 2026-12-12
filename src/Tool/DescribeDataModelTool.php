<?php

declare(strict_types=1);

namespace Catlyn\AiAssistantBundle\Tool;

use Catlyn\AiAssistantBundle\Catalog\ClassInfo;
use Catlyn\AiAssistantBundle\Catalog\FieldInfo;
use Catlyn\AiAssistantBundle\Config\Policy;

final class DescribeDataModelTool extends AbstractTool
{
    public function name(): string
    {
        return 'describe_data_model';
    }

    public function description(): string
    {
        return 'Lists the data object classes the assistant may use, or the fields of one class with their types, options and units. Call it before searching or writing when you are not sure of a class or field name.';
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'class' => ['type' => 'string', 'description' => 'Class name, for example Product. Leave out to list the classes.'],
            ],
        ];
    }

    public function permits(Policy $policy): bool
    {
        return $policy->allowsOperation('read') && ($policy->allowsModule('objects') || $policy->allowsModule('reports'));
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
        if (trim((string) ($input['class'] ?? '')) === '') {
            $classes = array_map(static fn (ClassInfo $c) => ['name' => $c->name, 'title' => $c->title, 'fields' => \count($c->fields)], $context->classes());

            return ToolResult::ok([
                'classes' => $classes,
                'languages' => $context->catalog->languages(),
            ], sprintf('Listed %d classes', \count($classes)));
        }

        $class = $context->classFor($input['class']);

        return ToolResult::ok([
            'class' => $class->name,
            'title' => $class->title,
            'fields' => array_map(static fn (FieldInfo $f) => $f->describe(), $class->fields),
            'system_fields' => ['id', 'key', 'path', 'published', 'creationDate', 'modificationDate'],
        ], sprintf('Described class %s', $class->name));
    }
}
