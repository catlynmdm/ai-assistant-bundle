<?php

declare(strict_types=1);

namespace Catlyn\AiAssistantBundle\Tool;

use Catlyn\AiAssistantBundle\Exception\ValidationException;

final class UpdateObjectsTool extends AbstractWriteTool
{
    private const PREVIEW_ROWS = 60;

    public function name(): string
    {
        return 'update_objects';
    }

    public function description(): string
    {
        return 'Prepares a change of the same field values on one or more data objects, by id. Search first to get the ids. The user sees each old and new value and confirms before anything is saved.';
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'ids' => ['type' => 'array', 'items' => ['type' => 'integer']],
                'values' => ['type' => 'object', 'description' => 'Field name => new value. Use null to empty a field.'],
                'language' => ['type' => 'string'],
                'publish' => ['type' => 'boolean', 'description' => 'Set to publish or unpublish. Leave out to keep it as it is.'],
            ],
            'required' => ['ids'],
        ];
    }

    protected function module(): string
    {
        return 'objects';
    }

    protected function operation(): string
    {
        return 'update';
    }

    public function prepare(array $input, ToolContext $context): WritePlan
    {
        $plan = $this->plan($input, $context);
        $changes = [];
        $fields = [];
        foreach ($plan['objects'] as [$object, $class, $values]) {
            foreach ($values as $field => $value) {
                $fields[$field] = true;
                $changes[] = [
                    'object' => $object['path'],
                    'label' => self::label($class, $field, $plan['language']),
                    'before' => self::show($object['values'][$field] ?? null),
                    'after' => self::show($value),
                ];
            }
            if ($plan['publish'] !== null) {
                $changes[] = ['object' => $object['path'], 'label' => 'Published', 'before' => $object['published'] ? 'Yes' : 'No', 'after' => $plan['publish'] ? 'Yes' : 'No'];
            }
        }
        $count = \count($plan['objects']);
        $shown = \array_slice($changes, 0, self::PREVIEW_ROWS);

        return new WritePlan(
            $count === 1 ? 'Update 1 object' : sprintf('Update %d objects', $count),
            sprintf('Update %d objects: %s', $count, implode(', ', array_keys($fields) ?: ['published'])),
            $shown,
            \count($changes) > \count($shown) ? [sprintf('%d more changes are not shown.', \count($changes) - \count($shown))] : [],
        );
    }

    public function apply(array $input, ToolContext $context): ToolResult
    {
        $plan = $this->plan($input, $context);
        $done = [];
        $failed = [];
        foreach ($plan['objects'] as [$object, , $values]) {
            try {
                $done[] = $context->visible($context->catalog->updateObject((int) $object['id'], $values, $plan['publish'], $plan['language'], $context->actor));
            } catch (ValidationException $e) {
                $failed[] = ['id' => $object['id'], 'path' => $object['path'], 'error' => $e->getMessage()];
            }
        }

        return new ToolResult(
            ['updated' => \count($done), 'failed' => $failed],
            sprintf('Updated %d objects%s', \count($done), $failed ? sprintf(', %d failed', \count($failed)) : ''),
            $done === [] && $failed !== [],
            ['type' => 'table', 'title' => 'Updated', 'total' => \count($done), 'columns' => array_keys($done[0]['values'] ?? []), 'labels' => $plan['objects'][0][1]->labels(array_keys($done[0]['values'] ?? [])), 'rows' => $done, 'failed' => $failed],
        );
    }

    /** @return array{objects: list<array{0: array<string, mixed>, 1: \Catlyn\AiAssistantBundle\Catalog\ClassInfo, 2: array<string, mixed>}>, language: ?string, publish: ?bool} */
    private function plan(array $input, ToolContext $context): array
    {
        $context->requireObjects();
        $ids = self::ids($input, $context->policy->maxBulk);
        $language = $context->language($input['language'] ?? null);
        $publish = isset($input['publish']) ? (bool) $input['publish'] : null;
        if (($input['values'] ?? []) === [] && $publish === null) {
            throw new ValidationException('Say which values to change.');
        }

        $objects = [];
        foreach ($ids as $id) {
            $current = $context->catalog->checkObject($id, 'save', $context->actor);
            if (!$context->policy->allowsClass((string) $current['class'])) {
                throw new ValidationException(sprintf('Object %d is a %s, a class the assistant may not change.', $id, $current['class']));
            }
            $class = $context->classFor($current['class']);
            $values = ($input['values'] ?? []) === [] ? [] : $this->normalizeValues($class, $input['values']);
            if ($language && $values !== []) {
                $current = $context->catalog->getObject($id, array_keys($values), $language, $context->actor) ?? $current;
            }
            $objects[] = [$current, $class, $values];
        }

        return ['objects' => $objects, 'language' => $language, 'publish' => $publish];
    }
}
