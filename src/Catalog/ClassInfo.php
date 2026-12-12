<?php

declare(strict_types=1);

namespace Catlyn\AiAssistantBundle\Catalog;

final class ClassInfo
{
    /** @param list<FieldInfo> $fields */
    public function __construct(
        public readonly string $id,
        public readonly string $name,
        public readonly string $title,
        public readonly array $fields,
    ) {
    }

    public function field(string $name): ?FieldInfo
    {
        foreach ($this->fields as $field) {
            if ($field->name === $name) {
                return $field;
            }
        }
        foreach ($this->fields as $field) {
            if (strcasecmp($field->name, $name) === 0) {
                return $field;
            }
        }

        return null;
    }

    /** @return list<FieldInfo> */
    public function mandatoryFields(): array
    {
        return array_values(array_filter($this->fields, static fn (FieldInfo $f) => $f->mandatory));
    }

    /**
     * @param list<string> $names
     *
     * @return array<string, string>
     */
    public function labels(array $names): array
    {
        $labels = [];
        foreach ($names as $name) {
            $labels[$name] = $this->field($name)?->title ?: $name;
        }

        return $labels;
    }

    /** A field that reads well as the object's label in lists. */
    public function labelField(): ?FieldInfo
    {
        foreach (['name', 'title', 'productName', 'label'] as $candidate) {
            $field = $this->field($candidate);
            if ($field && \in_array($field->type, [FieldInfo::TEXT, FieldInfo::TEXTAREA], true)) {
                return $field;
            }
        }

        return null;
    }
}
