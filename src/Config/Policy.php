<?php

declare(strict_types=1);

namespace Catlyn\AiAssistantBundle\Config;

use Catlyn\AiAssistantBundle\Exception\ValidationException;

/**
 * What the assistant may touch. It never widens a user's own Catlyn rights, it only narrows them further.
 */
final class Policy
{
    public const MODULES = ['objects', 'assets', 'reports', 'workflow'];
    public const OPERATIONS = ['read', 'create', 'update', 'delete'];
    public const REPORT_FORMATS = ['csv', 'xlsx', 'pdf'];

    /**
     * @param array<string, bool>                                                         $modules
     * @param array<string, bool>                                                         $operations
     * @param list<string>                                                                $classes     only used when $classMode is "only"
     * @param list<string>                                                                $hiddenFields
     * @param list<string>                                                                $reportFormats
     * @param array<string, array{modules?: array<string, bool>, operations?: array<string, bool>}> $roleRules role id => narrower rules
     */
    public function __construct(
        public readonly array $modules,
        public readonly array $operations,
        public readonly string $classMode,
        public readonly array $classes,
        public readonly array $hiddenFields,
        public readonly array $reportFormats,
        public readonly int $maxBulk,
        public readonly array $roleRules = [],
    ) {
    }

    public static function defaults(): self
    {
        return new self(
            ['objects' => true, 'assets' => true, 'reports' => true, 'workflow' => false],
            ['read' => true, 'create' => true, 'update' => true, 'delete' => false],
            'all',
            [],
            [],
            self::REPORT_FORMATS,
            25,
        );
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        $d = self::defaults();
        $flags = static function (mixed $in, array $keys, array $fallback): array {
            $out = [];
            foreach ($keys as $k) {
                $out[$k] = \is_array($in) && \array_key_exists($k, $in) ? (bool) $in[$k] : $fallback[$k];
            }

            return $out;
        };
        $names = static fn (mixed $in): array => \is_array($in)
            ? array_values(array_unique(array_filter(array_map(static fn ($v) => trim((string) $v), $in), static fn (string $v) => $v !== '')))
            : [];

        $roleRules = [];
        foreach ((array) ($data['roleRules'] ?? []) as $roleId => $rule) {
            if (!\is_array($rule)) {
                continue;
            }
            $roleRules[(string) $roleId] = [
                'modules' => $flags($rule['modules'] ?? null, self::MODULES, array_fill_keys(self::MODULES, true)),
                'operations' => $flags($rule['operations'] ?? null, self::OPERATIONS, array_fill_keys(self::OPERATIONS, true)),
            ];
        }

        return new self(
            $flags($data['modules'] ?? null, self::MODULES, $d->modules),
            $flags($data['operations'] ?? null, self::OPERATIONS, $d->operations),
            ($data['classMode'] ?? 'all') === 'only' ? 'only' : 'all',
            $names($data['classes'] ?? []),
            $names($data['hiddenFields'] ?? []),
            \array_key_exists('reportFormats', $data) ? array_values(array_intersect(self::REPORT_FORMATS, $names($data['reportFormats']))) : $d->reportFormats,
            max(1, min(200, (int) ($data['maxBulk'] ?? $d->maxBulk))),
            $roleRules,
        );
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'modules' => $this->modules,
            'operations' => $this->operations,
            'classMode' => $this->classMode,
            'classes' => $this->classes,
            'hiddenFields' => $this->hiddenFields,
            'reportFormats' => $this->reportFormats,
            'maxBulk' => $this->maxBulk,
            'roleRules' => (object) $this->roleRules,
        ];
    }

    public function validate(): void
    {
        if ($this->classMode === 'only' && $this->classes === []) {
            throw new ValidationException('Pick at least one class, or let the assistant use all classes.', ['classes' => 'Pick at least one class.']);
        }
    }

    /**
     * Applies the rules of the user's roles. A role can switch things off, never on.
     *
     * @param list<int|string> $roleIds
     */
    public function forRoles(array $roleIds): self
    {
        $modules = $this->modules;
        $operations = $this->operations;
        foreach ($roleIds as $id) {
            $rule = $this->roleRules[(string) $id] ?? null;
            if ($rule === null) {
                continue;
            }
            foreach ($rule['modules'] ?? [] as $k => $on) {
                $modules[$k] = ($modules[$k] ?? false) && $on;
            }
            foreach ($rule['operations'] ?? [] as $k => $on) {
                $operations[$k] = ($operations[$k] ?? false) && $on;
            }
        }

        return new self($modules, $operations, $this->classMode, $this->classes, $this->hiddenFields, $this->reportFormats, $this->maxBulk, []);
    }

    public function allowsModule(string $module): bool
    {
        return $this->modules[$module] ?? false;
    }

    public function allowsOperation(string $operation): bool
    {
        return $this->operations[$operation] ?? false;
    }

    public function allowsClass(string $class): bool
    {
        if ($this->classMode === 'all') {
            return true;
        }
        foreach ($this->classes as $allowed) {
            if (strcasecmp($allowed, $class) === 0) {
                return true;
            }
        }

        return false;
    }

    public function hidesField(string $field): bool
    {
        foreach ($this->hiddenFields as $hidden) {
            if (strcasecmp($hidden, $field) === 0) {
                return true;
            }
        }

        return false;
    }

    public function allowsReportFormat(string $format): bool
    {
        return $this->allowsModule('reports') && \in_array($format, $this->reportFormats, true);
    }
}
