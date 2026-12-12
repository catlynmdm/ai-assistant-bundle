<?php

declare(strict_types=1);

namespace Catlyn\AiAssistantBundle\Tool;

use Catlyn\AiAssistantBundle\Catalog\ConditionBuilder;
use Catlyn\AiAssistantBundle\Exception\ValidationException;

final class SearchObjectsTool extends AbstractTool
{
    public function __construct(private readonly ConditionBuilder $conditions = new ConditionBuilder())
    {
    }

    public function name(): string
    {
        return 'search_objects';
    }

    public function description(): string
    {
        return 'Finds data objects of one class by field conditions and/or free text. Use it for questions like "find the product with GTIN 444555" or "products without a description". The user sees the result table, so do not repeat every row in your answer.';
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'class' => ['type' => 'string'],
                'filters' => self::filterSchema(),
                'query' => ['type' => 'string', 'description' => 'Free text matched against the key and the text fields.'],
                'fields' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Fields to show. Leave out for a short default set.'],
                'sort_by' => ['type' => 'string'],
                'sort_dir' => ['type' => 'string', 'enum' => ['asc', 'desc']],
                'limit' => ['type' => 'integer', 'description' => 'Default 20, at most 100.'],
                'offset' => ['type' => 'integer'],
                'language' => ['type' => 'string', 'description' => 'Language for localized fields, for example de. Default is the project default.'],
                'include_unpublished' => ['type' => 'boolean', 'description' => 'Default true.'],
            ],
            'required' => ['class'],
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
        $class = $context->classFor($input['class'] ?? '');
        $filters = self::filters($input);
        $query = isset($input['query']) ? (string) $input['query'] : null;
        // Validates every field name and value against the class before anything runs.
        $this->conditions->build($class, $filters, $query, $context->hidden());

        $fields = self::strings($input, 'fields', 15);
        foreach ($fields as $field) {
            if (!$class->field($field)) {
                throw new ValidationException(sprintf('Class %s has no field "%s".', $class->name, $field));
            }
        }
        $sortBy = trim((string) ($input['sort_by'] ?? '')) ?: null;
        if ($sortBy) {
            $this->conditions->resolve($class, $sortBy, $context->hidden());
        }
        $limit = self::int($input, 'limit', 20, 1, 100);
        $offset = self::int($input, 'offset', 0, 0, 1_000_000);
        $language = $context->language($input['language'] ?? null);

        $result = $context->catalog->searchObjects(
            $class, $filters, $query, $fields, $limit, $offset, $sortBy,
            (string) ($input['sort_dir'] ?? 'asc'), $language,
            (bool) ($input['include_unpublished'] ?? true), $context->actor,
        );
        $items = array_map(fn (array $o) => $context->visible($o), $result['items']);

        $columns = [];
        foreach ($items as $item) {
            foreach (array_keys($item['values']) as $key) {
                $columns[$key] = true;
            }
        }

        return ToolResult::ok(
            [
                'total' => $result['total'],
                'returned' => \count($items),
                'offset' => $offset,
                'items' => $items,
                'note' => $result['total'] > \count($items) + $offset ? 'More match. Use offset to page, or narrow the filters.' : null,
            ],
            sprintf('Searched %s: %d of %d', $class->name, \count($items), $result['total']),
            [
                'type' => 'table',
                'title' => $class->title,
                'class' => $class->name,
                'total' => $result['total'],
                'columns' => array_keys($columns),
                'labels' => $class->labels(array_keys($columns)),
                'rows' => $items,
            ],
        );
    }
}
