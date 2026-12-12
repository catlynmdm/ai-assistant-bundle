<?php

declare(strict_types=1);

namespace Catlyn\AiAssistantBundle\Tool;

use Catlyn\AiAssistantBundle\Config\Policy;
use Catlyn\AiAssistantBundle\Exception\ValidationException;

abstract class AbstractTool implements ToolInterface
{
    /** The policy module and operation this tool needs. */
    abstract protected function module(): string;

    abstract protected function operation(): string;

    public function permits(Policy $policy): bool
    {
        return $policy->allowsModule($this->module()) && $policy->allowsOperation($this->operation());
    }

    /** @param array<string, mixed> $input */
    protected static function int(array $input, string $key, int $default, int $min, int $max): int
    {
        $value = $input[$key] ?? $default;
        if (!is_numeric($value)) {
            throw new ValidationException(sprintf('"%s" must be a number.', $key));
        }

        return max($min, min($max, (int) $value));
    }

    /**
     * @param array<string, mixed> $input
     *
     * @return list<int>
     */
    protected static function ids(array $input, int $max): array
    {
        $raw = $input['ids'] ?? [];
        $ids = array_values(array_unique(array_map('intval', \is_array($raw) ? $raw : [$raw])));
        $ids = array_values(array_filter($ids, static fn (int $id) => $id > 0));
        if ($ids === []) {
            throw new ValidationException('Give the ids of the objects. Search for them first.');
        }
        if (\count($ids) > $max) {
            throw new ValidationException(sprintf('That is %d objects; the admin allows at most %d in one action. Split it up.', \count($ids), $max));
        }

        return $ids;
    }

    /**
     * @param array<string, mixed> $input
     *
     * @return list<array{field: string, op: string, value?: mixed}>
     */
    protected static function filters(array $input): array
    {
        $filters = $input['filters'] ?? [];
        if (!\is_array($filters)) {
            throw new ValidationException('"filters" must be a list.');
        }
        if (\count($filters) > 20) {
            throw new ValidationException('Use at most 20 filters.');
        }

        return array_values($filters);
    }

    /**
     * @param array<string, mixed> $input
     *
     * @return list<string>
     */
    protected static function strings(array $input, string $key, int $max = 40): array
    {
        $raw = $input[$key] ?? [];
        $list = array_values(array_filter(array_map(static fn ($v) => trim((string) $v), \is_array($raw) ? $raw : explode(',', (string) $raw)), static fn ($v) => $v !== ''));

        return \array_slice(array_values(array_unique($list)), 0, $max);
    }

    /** @return array<string, mixed> */
    protected static function filterSchema(): array
    {
        return [
            'type' => 'array',
            'description' => 'Conditions that must all match. Use field names from describe_data_model, or id, key, path, published, creationDate, modificationDate.',
            'items' => [
                'type' => 'object',
                'properties' => [
                    'field' => ['type' => 'string'],
                    'op' => ['type' => 'string', 'enum' => ['eq', 'neq', 'contains', 'starts_with', 'gt', 'gte', 'lt', 'lte', 'in', 'empty', 'not_empty']],
                    'value' => ['description' => 'A string, number or boolean; a list for "in"; leave out for empty/not_empty.'],
                ],
                'required' => ['field', 'op'],
            ],
        ];
    }
}
