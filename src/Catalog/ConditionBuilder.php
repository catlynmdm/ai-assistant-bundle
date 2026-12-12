<?php

declare(strict_types=1);

namespace Catlyn\AiAssistantBundle\Catalog;

use Catlyn\AiAssistantBundle\Exception\ValidationException;

/**
 * Turns the model's filters into a parameterised SQL condition for a Catlyn object listing.
 * Field names come only from the class definition, values only travel as parameters.
 */
final class ConditionBuilder
{
    public const OPERATORS = ['eq', 'neq', 'contains', 'starts_with', 'gt', 'gte', 'lt', 'lte', 'in', 'empty', 'not_empty'];

    /** System columns every object listing has. */
    private const SYSTEM = [
        'id' => FieldInfo::INTEGER,
        'key' => FieldInfo::TEXT,
        'path' => FieldInfo::TEXT,
        'published' => FieldInfo::BOOLEAN,
        'creationDate' => FieldInfo::DATE,
        'modificationDate' => FieldInfo::DATE,
    ];

    public function __construct(private readonly ValueNormalizer $values = new ValueNormalizer())
    {
    }

    /**
     * @param list<array{field?: mixed, op?: mixed, value?: mixed}> $filters
     * @param callable(string): bool                                 $hidden  fields the policy hides
     *
     * @return array{0: string, 1: list<mixed>}
     */
    public function build(ClassInfo $class, array $filters, ?string $query = null, ?callable $hidden = null): array
    {
        $parts = [];
        $params = [];

        foreach ($filters as $i => $filter) {
            if (!\is_array($filter)) {
                throw new ValidationException(sprintf('Filter %d is not an object.', $i + 1));
            }
            $name = trim((string) ($filter['field'] ?? ''));
            $op = strtolower(trim((string) ($filter['op'] ?? 'eq')));
            if (!\in_array($op, self::OPERATORS, true)) {
                throw new ValidationException(sprintf('Unknown operator "%s". Use one of: %s.', $op, implode(', ', self::OPERATORS)));
            }
            $field = $this->resolve($class, $name, $hidden);
            // Quantity values live in two columns, the number is in "<name>__value".
            $column = self::column($field->type === FieldInfo::QUANTITY ? $field->name . '__value' : $field->name);

            if ($op === 'empty' || $op === 'not_empty') {
                $parts[] = $op === 'empty'
                    ? "({$column} IS NULL OR {$column} = '')"
                    : "({$column} IS NOT NULL AND {$column} <> '')";
                continue;
            }

            $value = $filter['value'] ?? null;
            if ($op === 'in') {
                $list = \is_array($value) ? array_values($value) : array_map('trim', explode(',', (string) $value));
                if ($list === [] || \count($list) > 200) {
                    throw new ValidationException('The "in" filter needs between 1 and 200 values.');
                }
                $parts[] = $column . ' IN (' . implode(', ', array_fill(0, \count($list), '?')) . ')';
                foreach ($list as $item) {
                    $params[] = $this->storable($field, $item);
                }
                continue;
            }

            if ($op === 'contains' || $op === 'starts_with') {
                $like = addcslashes((string) $value, '%_\\');
                $parts[] = "{$column} LIKE ?";
                $params[] = ($op === 'contains' ? '%' : '') . $like . '%';
                continue;
            }

            if ($field->type === FieldInfo::MULTISELECT && $op === 'eq') {
                // Multiselects are stored as ",a,b," so a single option is a substring match.
                $parts[] = "{$column} LIKE ?";
                $params[] = '%,' . addcslashes((string) $value, '%_\\') . ',%';
                continue;
            }

            $sql = ['eq' => '=', 'neq' => '<>', 'gt' => '>', 'gte' => '>=', 'lt' => '<', 'lte' => '<='][$op];
            $parts[] = $op === 'neq' ? "({$column} {$sql} ? OR {$column} IS NULL)" : "{$column} {$sql} ?";
            $params[] = $this->storable($field, $value);
        }

        $query = trim((string) $query);
        if ($query !== '') {
            $textFields = array_filter(
                $class->fields,
                static fn (FieldInfo $f) => \in_array($f->type, [FieldInfo::TEXT, FieldInfo::TEXTAREA], true) && !($hidden && $hidden($f->name)),
            );
            $or = ['`key` LIKE ?'];
            $params[] = '%' . addcslashes($query, '%_\\') . '%';
            foreach (\array_slice(array_values($textFields), 0, 25) as $f) {
                $or[] = self::column($f->name) . ' LIKE ?';
                $params[] = '%' . addcslashes($query, '%_\\') . '%';
            }
            $parts[] = '(' . implode(' OR ', $or) . ')';
        }

        return [implode(' AND ', $parts), $params];
    }

    /** @param callable(string): bool|null $hidden */
    public function resolve(ClassInfo $class, string $name, ?callable $hidden = null): FieldInfo
    {
        if ($name === '') {
            throw new ValidationException('Every filter needs a field name.');
        }
        if (isset(self::SYSTEM[$name])) {
            return new FieldInfo($name, $name, self::SYSTEM[$name], readOnly: true);
        }
        $field = $class->field($name);
        if (!$field || ($hidden && $hidden($field->name))) {
            throw new ValidationException(sprintf('Class %s has no field "%s" the assistant may use. Call describe_data_model to see the fields.', $class->name, $name));
        }
        if (!$field->isFilterable()) {
            throw new ValidationException(sprintf('Field "%s" is a %s field and cannot be used in a filter.', $field->name, $field->type));
        }

        return $field;
    }

    public static function column(string $name): string
    {
        if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]{0,70}$/', $name)) {
            throw new ValidationException(sprintf('"%s" is not a valid field name.', $name));
        }

        return '`' . $name . '`';
    }

    private function storable(FieldInfo $field, mixed $value): mixed
    {
        // Filters compare against stored values, so they go through the same checks as writes.
        $normal = $this->values->normalize($field->readOnly ? new FieldInfo($field->name, $field->title, $field->type) : $field, $value, forFilter: true);

        return match (true) {
            $normal instanceof \DateTimeInterface => $normal->getTimestamp(),
            \is_bool($normal) => $normal ? 1 : 0,
            \is_array($normal) && isset($normal['value']) => $normal['value'],
            \is_array($normal) => implode(',', $normal),
            default => $normal,
        };
    }
}
