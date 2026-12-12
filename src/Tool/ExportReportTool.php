<?php

declare(strict_types=1);

namespace Catlyn\AiAssistantBundle\Tool;

use Catlyn\AiAssistantBundle\Catalog\ConditionBuilder;
use Catlyn\AiAssistantBundle\Catalog\FieldInfo;
use Catlyn\AiAssistantBundle\Config\Policy;
use Catlyn\AiAssistantBundle\Exception\ValidationException;
use Catlyn\AiAssistantBundle\Export\ExportStore;
use Catlyn\AiAssistantBundle\Export\ReportWriter;

final class ExportReportTool extends AbstractTool
{
    private const PAGE = 200;

    public function __construct(
        private readonly ReportWriter $writer,
        private readonly ExportStore $store,
        private readonly ConditionBuilder $conditions = new ConditionBuilder(),
    ) {
    }

    public function name(): string
    {
        return 'export_report';
    }

    public function description(): string
    {
        return 'Makes a downloadable report (CSV, Excel or PDF) of data objects that match conditions, with the columns you choose. The user gets a download button; just say what the file holds.';
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'class' => ['type' => 'string'],
                'filters' => self::filterSchema(),
                'query' => ['type' => 'string'],
                'fields' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Columns, in order. At most 30. Leave out for the main fields of the class.'],
                'format' => ['type' => 'string', 'enum' => Policy::REPORT_FORMATS],
                'title' => ['type' => 'string', 'description' => 'Report title, for example "Shoes without images".'],
                'sort_by' => ['type' => 'string'],
                'sort_dir' => ['type' => 'string', 'enum' => ['asc', 'desc']],
                'language' => ['type' => 'string'],
                'limit' => ['type' => 'integer', 'description' => 'Rows, default 1000, at most 5000.'],
                'include_unpublished' => ['type' => 'boolean'],
            ],
            'required' => ['class', 'format'],
        ];
    }

    public function permits(Policy $policy): bool
    {
        return $policy->allowsModule('reports') && $policy->allowsModule('objects') && $policy->allowsOperation('read') && $policy->reportFormats !== [];
    }

    protected function module(): string
    {
        return 'reports';
    }

    protected function operation(): string
    {
        return 'read';
    }

    public function run(array $input, ToolContext $context): ToolResult
    {
        $context->requireObjects();
        $format = strtolower(trim((string) ($input['format'] ?? '')));
        if (!$context->policy->allowsReportFormat($format)) {
            throw new ValidationException(sprintf('The admin does not allow %s reports. Allowed: %s.', $format ?: 'this kind of', implode(', ', $context->policy->reportFormats) ?: 'none'));
        }
        $class = $context->classFor($input['class'] ?? '');
        $filters = self::filters($input);
        $query = isset($input['query']) ? (string) $input['query'] : null;
        $this->conditions->build($class, $filters, $query, $context->hidden());
        $fields = self::strings($input, 'fields', 30);
        if ($fields === []) {
            // No columns named: take the simple fields of the class, in their order.
            $fields = \array_slice(array_map(static fn (FieldInfo $f) => $f->name, array_values(array_filter($class->fields, static fn (FieldInfo $f) => $f->isFilterable()))), 0, 30);
        }
        foreach ($fields as $field) {
            if (!$class->field($field)) {
                throw new ValidationException(sprintf('Class %s has no field "%s".', $class->name, $field));
            }
        }
        $sortBy = trim((string) ($input['sort_by'] ?? '')) ?: null;
        if ($sortBy) {
            $this->conditions->resolve($class, $sortBy, $context->hidden());
        }
        $limit = self::int($input, 'limit', 1000, 1, 5000);
        $language = $context->language($input['language'] ?? null);

        $rows = [];
        $total = 0;
        for ($offset = 0; $offset < $limit; $offset += self::PAGE) {
            $page = $context->catalog->searchObjects($class, $filters, $query, $fields, min(self::PAGE, $limit - $offset), $offset, $sortBy, (string) ($input['sort_dir'] ?? 'asc'), $language, (bool) ($input['include_unpublished'] ?? true), $context->actor);
            $total = $page['total'];
            foreach ($page['items'] as $item) {
                $item = $context->visible($item);
                $row = ['ID' => $item['id'], 'Path' => $item['path'], 'Published' => $item['published'] ? 'Yes' : 'No'];
                foreach ($fields as $field) {
                    $row[$class->field($field)?->title ?? $field] = ReportWriter::cell($item['values'][$class->field($field)?->name ?? $field] ?? null);
                }
                $rows[] = $row;
            }
            if (\count($page['items']) < self::PAGE || $offset + self::PAGE >= $total) {
                break;
            }
        }

        $title = trim((string) ($input['title'] ?? '')) ?: sprintf('%s report', $class->title);
        $file = $this->writer->write($format, $title, $rows, [
            'Generated by' => $context->actor->name . ' with the AI assistant',
            'Date' => date('Y-m-d H:i'),
            'Rows' => (string) \count($rows) . ($total > \count($rows) ? sprintf(' of %d matching', $total) : ''),
        ]);
        $export = $this->store->save($context->actor->id, $file['filename'], $file['mime'], $file['content']);

        return ToolResult::ok(
            ['file' => $file['filename'], 'format' => $format, 'rows' => \count($rows), 'matching' => $total, 'note' => 'The user has a download button for this file.'],
            sprintf('Exported %d %s rows to %s', \count($rows), $class->name, $format),
            ['type' => 'export', 'token' => $export, 'filename' => $file['filename'], 'format' => $format, 'rows' => \count($rows), 'title' => $title],
        );
    }
}
