<?php

declare(strict_types=1);

namespace Catlyn\AiAssistantBundle\Catalog;

final class FieldInfo
{
    public const TEXT = 'text';
    public const TEXTAREA = 'textarea';
    public const NUMBER = 'number';
    public const INTEGER = 'integer';
    public const BOOLEAN = 'boolean';
    public const DATE = 'date';
    public const SELECT = 'select';
    public const MULTISELECT = 'multiselect';
    public const QUANTITY = 'quantity';
    public const RELATION = 'relation';
    public const IMAGE = 'image';
    public const OTHER = 'other';

    /** Types the assistant can filter on and write. Relations and images are read only in v1. */
    public const WRITABLE = [self::TEXT, self::TEXTAREA, self::NUMBER, self::INTEGER, self::BOOLEAN, self::DATE, self::SELECT, self::MULTISELECT, self::QUANTITY];

    /**
     * @param list<array{value: string, label: string}> $options for select fields
     * @param list<string>                              $units   for quantity fields
     */
    public function __construct(
        public readonly string $name,
        public readonly string $title,
        public readonly string $type,
        public readonly bool $mandatory = false,
        public readonly bool $localized = false,
        public readonly array $options = [],
        public readonly array $units = [],
        public readonly bool $readOnly = false,
        public readonly string $nativeType = '',
    ) {
    }

    public function isWritable(): bool
    {
        return !$this->readOnly && \in_array($this->type, self::WRITABLE, true);
    }

    public function isFilterable(): bool
    {
        return \in_array($this->type, self::WRITABLE, true);
    }

    /** @return array<string, mixed> */
    public function describe(): array
    {
        return array_filter([
            'name' => $this->name,
            'title' => $this->title !== $this->name ? $this->title : null,
            'type' => $this->type,
            'mandatory' => $this->mandatory ?: null,
            'localized' => $this->localized ?: null,
            'options' => $this->options !== [] ? array_column($this->options, 'value') : null,
            'units' => $this->units !== [] ? $this->units : null,
            'read_only' => $this->isWritable() ? null : true,
        ], static fn ($v) => $v !== null);
    }
}
