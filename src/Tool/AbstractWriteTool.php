<?php

declare(strict_types=1);

namespace Catlyn\AiAssistantBundle\Tool;

use Catlyn\AiAssistantBundle\Catalog\ClassInfo;
use Catlyn\AiAssistantBundle\Catalog\FieldInfo;
use Catlyn\AiAssistantBundle\Catalog\ValueNormalizer;
use Catlyn\AiAssistantBundle\Exception\ValidationException;

abstract class AbstractWriteTool extends AbstractTool implements WriteToolInterface
{
    public function __construct(protected readonly ValueNormalizer $values = new ValueNormalizer())
    {
    }

    final public function run(array $input, ToolContext $context): ToolResult
    {
        throw new \LogicException('Write tools are prepared and confirmed, never run directly.');
    }

    /**
     * Checks every value against the class. Collects all problems so the model can fix them in one go.
     *
     * @param array<string, mixed> $input
     *
     * @return array<string, mixed> field name => normalised value
     */
    protected function normalizeValues(ClassInfo $class, mixed $input, int $max = 100): array
    {
        if (!\is_array($input) || $input === []) {
            throw new ValidationException('Give the field values as an object, for example {"name": "Trail shoe", "gtin": "444555"}.');
        }
        if (\count($input) > $max) {
            throw new ValidationException(sprintf('At most %d fields in one action.', $max));
        }
        $out = [];
        $errors = [];
        foreach ($input as $name => $value) {
            $field = $class->field((string) $name);
            if (!$field) {
                $errors[(string) $name] = sprintf('Class %s has no field "%s" the assistant may use.', $class->name, $name);
                continue;
            }
            try {
                $out[$field->name] = $this->values->normalize($field, $value);
            } catch (ValidationException $e) {
                $errors[$field->name] = $e->getMessage();
            }
        }
        if ($errors !== []) {
            throw new ValidationException('Some values were not accepted: ' . implode(' ', $errors), $errors);
        }

        return $out;
    }

    /** Readable form of a value for the preview. */
    protected static function show(mixed $value): string
    {
        return match (true) {
            $value === null || $value === '' => '—',
            \is_bool($value) => $value ? 'Yes' : 'No',
            $value instanceof \DateTimeInterface => $value->format('Y-m-d'),
            \is_array($value) && \array_key_exists('value', $value) => trim($value['value'] . ' ' . ($value['unit'] ?? '')),
            \is_array($value) => implode(', ', array_map(static fn ($v) => self::show($v), $value)),
            \is_float($value) => rtrim(rtrim(number_format($value, 4, '.', ''), '0'), '.'),
            default => mb_strimwidth((string) $value, 0, 200, '…'),
        };
    }

    protected static function label(ClassInfo $class, string $field, ?string $language): string
    {
        $info = $class->field($field);
        $title = $info ? $info->title : $field;

        return $info instanceof FieldInfo && $info->localized && $language ? sprintf('%s (%s)', $title, $language) : $title;
    }
}
