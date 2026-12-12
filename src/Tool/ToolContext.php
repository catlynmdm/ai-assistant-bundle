<?php

declare(strict_types=1);

namespace Catlyn\AiAssistantBundle\Tool;

use Catlyn\AiAssistantBundle\Catalog\CatalogGateway;
use Catlyn\AiAssistantBundle\Catalog\ClassInfo;
use Catlyn\AiAssistantBundle\Catalog\FieldInfo;
use Catlyn\AiAssistantBundle\Config\Policy;
use Catlyn\AiAssistantBundle\Exception\ValidationException;
use Catlyn\AiAssistantBundle\Security\Actor;

/**
 * What a tool runs with: who asked, what the admin allows for them, and the catalog.
 */
final class ToolContext
{
    /** @var list<string>|null */
    private ?array $languages = null;

    public function __construct(
        public readonly Actor $actor,
        public readonly Policy $policy,
        public readonly CatalogGateway $catalog,
    ) {
    }

    /** A class the assistant may use, with the fields the admin hides already removed. */
    public function classFor(mixed $name): ClassInfo
    {
        $name = trim((string) $name);
        if ($name === '') {
            throw new ValidationException('Name the class, for example "Product". Call describe_data_model to see the classes.');
        }
        $class = $this->catalog->classInfo($name);
        if (!$class || !$this->policy->allowsClass($class->name)) {
            $allowed = array_map(static fn (ClassInfo $c) => $c->name, $this->classes());
            throw new ValidationException(sprintf('The assistant cannot use a class called "%s". Classes it may use: %s.', $name, $allowed !== [] ? implode(', ', $allowed) : 'none'));
        }

        return new ClassInfo(
            $class->id,
            $class->name,
            $class->title,
            array_values(array_filter($class->fields, fn (FieldInfo $f) => !$this->policy->hidesField($f->name))),
        );
    }

    /** @return list<ClassInfo> */
    public function classes(): array
    {
        return array_values(array_filter($this->catalog->classes(), fn (ClassInfo $c) => $this->policy->allowsClass($c->name)));
    }

    public function hidden(): \Closure
    {
        return fn (string $field): bool => $this->policy->hidesField($field);
    }

    /** Checks a language code against the ones the project has. Null means the default language. */
    public function language(mixed $code): ?string
    {
        $code = trim((string) $code);
        if ($code === '') {
            return null;
        }
        $this->languages ??= $this->catalog->languages();
        foreach ($this->languages as $language) {
            if (strcasecmp($language, $code) === 0) {
                return $language;
            }
        }

        throw new ValidationException(sprintf('Language "%s" is not set up in this project. Languages: %s.', $code, implode(', ', $this->languages)));
    }

    public function requireObjects(): void
    {
        if (!$this->catalog->canUseObjects($this->actor)) {
            throw new ValidationException('Your Catlyn rights do not include data objects.');
        }
    }

    /**
     * Removes hidden fields from an object array before the model or the user sees it.
     *
     * @param array<string, mixed> $object
     *
     * @return array<string, mixed>
     */
    public function visible(array $object): array
    {
        if (isset($object['values']) && \is_array($object['values'])) {
            $object['values'] = array_filter($object['values'], fn ($k) => !$this->policy->hidesField((string) $k), \ARRAY_FILTER_USE_KEY);
        }

        return $object;
    }
}
