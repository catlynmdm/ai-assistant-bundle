<?php

declare(strict_types=1);

namespace Catlyn\AiAssistantBundle\Catalog;

use Catlyn\AiAssistantBundle\Exception\ValidationException;

/**
 * Checks and converts a value from the model into the shape a field expects.
 * Dates come back as DateTimeImmutable, quantities as ['value' => float, 'unit' => string].
 */
final class ValueNormalizer
{
    public function normalize(FieldInfo $field, mixed $value, bool $forFilter = false): mixed
    {
        if (!$forFilter && !$field->isWritable()) {
            throw new ValidationException(sprintf('Field "%s" (%s) cannot be set by the assistant.', $field->name, $field->type), [$field->name => 'Read only for the assistant.']);
        }
        if ($value === null || $value === '') {
            if ($field->type === FieldInfo::BOOLEAN && $value === '') {
                return false;
            }
            if ($field->mandatory && !$forFilter) {
                throw new ValidationException(sprintf('Field "%s" is mandatory and cannot be emptied.', $field->name), [$field->name => 'Mandatory.']);
            }

            return null;
        }

        return match ($field->type) {
            FieldInfo::TEXT => $this->text($field, $value, 1000),
            FieldInfo::TEXTAREA => $this->text($field, $value, 65000),
            FieldInfo::NUMBER => $this->number($field, $value),
            FieldInfo::INTEGER => (int) $this->number($field, $value, true),
            FieldInfo::BOOLEAN => $this->bool($field, $value),
            FieldInfo::DATE => $this->date($field, $value),
            FieldInfo::SELECT => $this->option($field, $value),
            FieldInfo::MULTISELECT => array_values(array_unique(array_map(fn ($v) => $this->option($field, $v), \is_array($value) ? $value : explode(',', (string) $value)))),
            FieldInfo::QUANTITY => $this->quantity($field, $value),
            default => throw new ValidationException(sprintf('Field "%s" cannot be set by the assistant.', $field->name)),
        };
    }

    private function text(FieldInfo $field, mixed $value, int $max): string
    {
        if (\is_array($value) || \is_object($value)) {
            throw new ValidationException(sprintf('Field "%s" takes text.', $field->name), [$field->name => 'Expected text.']);
        }
        $text = trim((string) $value);
        if (mb_strlen($text) > $max) {
            throw new ValidationException(sprintf('Field "%s" is limited to %d characters.', $field->name, $max), [$field->name => 'Too long.']);
        }

        return $text;
    }

    private function number(FieldInfo $field, mixed $value, bool $integer = false): float|int
    {
        if (\is_string($value)) {
            $clean = str_replace([' ', "\u{00a0}"], '', $value);
            // "1.299,50" and "1,299.50" both happen in pasted data; the last separator is the decimal one.
            if (preg_match('/^-?[\d.,]+$/', $clean) && str_contains($clean, ',')) {
                $lastComma = strrpos($clean, ',');
                $lastDot = strrpos($clean, '.');
                $clean = $lastDot !== false && $lastDot > $lastComma
                    ? str_replace(',', '', $clean)
                    : str_replace(['.', ','], ['', '.'], $clean);
            }
            $value = $clean;
        }
        if (!is_numeric($value)) {
            throw new ValidationException(sprintf('Field "%s" takes a number, got "%s".', $field->name, \is_scalar($value) ? (string) $value : \gettype($value)), [$field->name => 'Expected a number.']);
        }
        if ($integer && (float) $value != (int) $value) {
            throw new ValidationException(sprintf('Field "%s" takes a whole number.', $field->name), [$field->name => 'Expected a whole number.']);
        }

        return $integer ? (int) $value : (float) $value;
    }

    private function bool(FieldInfo $field, mixed $value): bool
    {
        if (\is_bool($value)) {
            return $value;
        }
        $v = strtolower(trim((string) $value));

        return match (true) {
            \in_array($v, ['1', 'true', 'yes', 'y', 'on', 'ja', 'haan'], true) => true,
            \in_array($v, ['0', 'false', 'no', 'n', 'off', 'nein', 'nahi'], true) => false,
            default => throw new ValidationException(sprintf('Field "%s" takes yes or no.', $field->name), [$field->name => 'Expected yes or no.']),
        };
    }

    private function date(FieldInfo $field, mixed $value): \DateTimeImmutable
    {
        try {
            $date = \is_int($value) ? (new \DateTimeImmutable())->setTimestamp($value) : new \DateTimeImmutable((string) $value);
        } catch (\Exception) {
            throw new ValidationException(sprintf('Field "%s" takes a date like 2026-12-31, got "%s".', $field->name, (string) $value), [$field->name => 'Expected a date.']);
        }

        return $date;
    }

    private function option(FieldInfo $field, mixed $value): string
    {
        $value = trim((string) $value);
        if ($field->options === []) {
            return $value;
        }
        foreach ($field->options as $option) {
            if ($option['value'] === $value) {
                return $option['value'];
            }
        }
        foreach ($field->options as $option) {
            if (strcasecmp($option['value'], $value) === 0 || strcasecmp($option['label'], $value) === 0) {
                return $option['value'];
            }
        }

        throw new ValidationException(
            sprintf('"%s" is not an option of field "%s". Options: %s.', $value, $field->name, implode(', ', array_column(\array_slice($field->options, 0, 40), 'value'))),
            [$field->name => 'Not one of the options.'],
        );
    }

    /** @return array{value: float, unit: string|null} */
    private function quantity(FieldInfo $field, mixed $value): array
    {
        $unit = null;
        if (\is_array($value)) {
            $number = $value['value'] ?? null;
            $unit = isset($value['unit']) ? trim((string) $value['unit']) : null;
        } elseif (\is_string($value) && preg_match('/^\s*(-?[\d.,]+)\s*([^\d\s].*)?$/u', $value, $m)) {
            $number = $m[1];
            $unit = isset($m[2]) ? trim($m[2]) : null;
        } else {
            $number = $value;
        }
        $amount = (float) $this->number($field, $number);
        if ($unit !== null && $unit !== '' && $field->units !== []) {
            $match = null;
            foreach ($field->units as $known) {
                if (strcasecmp($known, $unit) === 0) {
                    $match = $known;
                }
            }
            if ($match === null) {
                throw new ValidationException(sprintf('Unit "%s" is not allowed for field "%s". Units: %s.', $unit, $field->name, implode(', ', $field->units)), [$field->name => 'Unknown unit.']);
            }
            $unit = $match;
        }

        return ['value' => $amount, 'unit' => $unit !== '' ? $unit : null];
    }
}
