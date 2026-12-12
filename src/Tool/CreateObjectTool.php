<?php

declare(strict_types=1);

namespace Catlyn\AiAssistantBundle\Tool;

use Catlyn\AiAssistantBundle\Catalog\ClassInfo;
use Catlyn\AiAssistantBundle\Catalog\FieldInfo;
use Catlyn\AiAssistantBundle\Exception\ValidationException;

final class CreateObjectTool extends AbstractWriteTool
{
    public function name(): string
    {
        return 'create_object';
    }

    public function description(): string
    {
        return 'Prepares a new data object from values you pulled out of the user\'s text. Map each value to a field from describe_data_model; leave out what the text does not say, never guess. Nothing is saved until the user confirms the preview.';
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'class' => ['type' => 'string'],
                'folder' => ['type' => 'string', 'description' => 'Folder path, for example /Products/Shoes. If the user did not say, use the folder where similar objects already are.'],
                'key' => ['type' => 'string', 'description' => 'Object key (name in the tree). Leave out to use the name or title value.'],
                'values' => ['type' => 'object', 'description' => 'Field name => value. Dates as YYYY-MM-DD, quantities as {"value": 2.5, "unit": "kg"}, multiselects as a list.'],
                'language' => ['type' => 'string', 'description' => 'Language of the localized values. Default is the project default.'],
                'publish' => ['type' => 'boolean', 'description' => 'Default false: saved unpublished so someone can review it.'],
            ],
            'required' => ['class', 'folder', 'values'],
        ];
    }

    protected function module(): string
    {
        return 'objects';
    }

    protected function operation(): string
    {
        return 'create';
    }

    public function prepare(array $input, ToolContext $context): WritePlan
    {
        [$class, $folder, $key, $values, $publish, $language, $missing] = $this->plan($input, $context);

        $changes = [
            ['label' => 'Class', 'after' => $class->title],
            ['label' => 'Folder', 'after' => $folder],
            ['label' => 'Key', 'after' => $key],
        ];
        foreach ($values as $field => $value) {
            $changes[] = ['label' => self::label($class, $field, $language), 'after' => self::show($value)];
        }
        $changes[] = ['label' => 'Published', 'after' => $publish ? 'Yes' : 'No'];

        $warnings = [];
        if ($missing !== []) {
            $warnings[] = sprintf('Mandatory fields still empty: %s. It is saved unpublished.', implode(', ', $missing));
        }

        return new WritePlan(
            sprintf('Create %s', $class->title),
            sprintf('Create %s "%s" in %s with %d fields', $class->name, $key, $folder, \count($values)),
            $changes,
            $warnings,
        );
    }

    public function apply(array $input, ToolContext $context): ToolResult
    {
        [$class, $folder, $key, $values, $publish, $language] = $this->plan($input, $context);
        $object = $context->visible($context->catalog->createObject($class, $folder, $key, $values, $publish, $language, $context->actor));

        return ToolResult::ok(
            ['created' => $object],
            sprintf('Created %s %d at %s', $class->name, $object['id'], $object['path']),
            ['type' => 'object', 'object' => $object],
        );
    }

    /** @return array{0: ClassInfo, 1: string, 2: string, 3: array<string, mixed>, 4: bool, 5: ?string, 6: list<string>} */
    private function plan(array $input, ToolContext $context): array
    {
        $context->requireObjects();
        $class = $context->classFor($input['class'] ?? '');
        $language = $context->language($input['language'] ?? null);
        $values = $this->normalizeValues($class, $input['values'] ?? null);

        $folder = '/' . trim(preg_replace('#/+#', '/', str_replace('\\', '/', trim((string) ($input['folder'] ?? '')))) ?? '', '/');
        if (preg_match('#(^|/)\.\.?(/|$)|[<>"|?*\x00-\x1f]#', $folder)) {
            throw new ValidationException(sprintf('"%s" is not a usable folder path.', $folder));
        }

        $key = trim((string) ($input['key'] ?? ''));
        if ($key === '') {
            $label = $class->labelField();
            $key = $label && \is_string($values[$label->name] ?? null) ? $values[$label->name] : '';
        }
        if ($key === '') {
            foreach ($values as $value) {
                if (\is_string($value) && $value !== '' && mb_strlen($value) <= 80) {
                    $key = $value;
                    break;
                }
            }
        }
        if ($key === '') {
            throw new ValidationException('Give a key for the new object.');
        }
        $key = mb_substr(trim(str_replace('/', '-', $key)), 0, 200);

        $missing = [];
        foreach ($class->mandatoryFields() as $field) {
            if (!\array_key_exists($field->name, $values) || $values[$field->name] === null || $values[$field->name] === []) {
                $missing[] = $field->name;
            }
        }
        $publish = (bool) ($input['publish'] ?? false);
        if ($publish && $missing !== []) {
            throw new ValidationException(sprintf('Cannot publish: mandatory fields %s are empty. Ask the user for them, or save it unpublished.', implode(', ', $missing)));
        }

        if ($error = $context->catalog->checkCreate($class, $folder, $context->actor)) {
            throw new ValidationException($error);
        }

        return [$class, $folder, $key, $values, $publish, $language, $missing];
    }
}
