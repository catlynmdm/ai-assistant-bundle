<?php

declare(strict_types=1);

namespace Catlyn\AiAssistantBundle\Tests\Support;

use Catlyn\AiAssistantBundle\Catalog\CatalogGateway;
use Catlyn\AiAssistantBundle\Catalog\ClassInfo;
use Catlyn\AiAssistantBundle\Catalog\FieldInfo;
use Catlyn\AiAssistantBundle\Security\Actor;

/** A tiny product catalog kept in memory. */
final class FakeCatalog implements CatalogGateway
{
    /** @var array<int, array<string, mixed>> */
    public array $objects = [];
    /** @var list<int> */
    public array $deleted = [];
    public bool $objectsAllowed = true;
    private int $nextId = 100;

    public function __construct()
    {
        $this->objects[11] = ['id' => 11, 'class' => 'Product', 'key' => 'Trail Runner', 'path' => '/Products/Shoes/Trail Runner', 'published' => true, 'modified' => '2026-12-01 10:00',
            'values' => ['name' => 'Trail Runner', 'gtin' => '444555', 'price' => 89.9, 'costPrice' => 41.0, 'color' => 'red']];
        $this->objects[12] = ['id' => 12, 'class' => 'Product', 'key' => 'City Walker', 'path' => '/Products/Shoes/City Walker', 'published' => false, 'modified' => '2026-12-02 10:00',
            'values' => ['name' => 'City Walker', 'gtin' => '777888', 'price' => 59.0, 'costPrice' => 22.0, 'color' => 'blue']];
    }

    public function product(): ClassInfo
    {
        return new ClassInfo('1', 'Product', 'Product', [
            new FieldInfo('name', 'Name', FieldInfo::TEXT, true, true),
            new FieldInfo('gtin', 'GTIN', FieldInfo::TEXT),
            new FieldInfo('price', 'Price', FieldInfo::NUMBER),
            new FieldInfo('costPrice', 'Cost price', FieldInfo::NUMBER),
            new FieldInfo('color', 'Color', FieldInfo::SELECT, false, false, [['value' => 'red', 'label' => 'Red'], ['value' => 'blue', 'label' => 'Blue']]),
            new FieldInfo('weight', 'Weight', FieldInfo::QUANTITY, false, false, [], ['g', 'kg']),
        ]);
    }

    public function classes(): array
    {
        return [$this->product()];
    }

    public function classInfo(string $name): ?ClassInfo
    {
        return strcasecmp($name, 'Product') === 0 ? $this->product() : null;
    }

    public function languages(): array
    {
        return ['en', 'de'];
    }

    public function canUseObjects(Actor $actor): bool
    {
        return $this->objectsAllowed;
    }

    public function canUseAssets(Actor $actor): bool
    {
        return true;
    }

    public function searchObjects(ClassInfo $class, array $filters, ?string $query, array $fields, int $limit, int $offset, ?string $sortBy, string $sortDir, ?string $locale, bool $includeUnpublished, Actor $actor): array
    {
        $items = array_values(array_filter($this->objects, static function (array $o) use ($filters, $query) {
            foreach ($filters as $f) {
                $v = (string) ($o['values'][$f['field']] ?? '');
                $want = (string) ($f['value'] ?? '');
                $hit = match ($f['op'] ?? 'eq') {
                    'contains' => str_contains(strtolower($v), strtolower($want)),
                    default => $v === $want,
                };
                if (!$hit) {
                    return false;
                }
            }

            return $query === null || $query === '' || str_contains(strtolower($o['key']), strtolower($query));
        }));

        return ['total' => \count($items), 'items' => \array_slice($items, $offset, $limit)];
    }

    public function getObject(int $id, array $fields, ?string $locale, Actor $actor): ?array
    {
        return $this->objects[$id] ?? null;
    }

    public function checkObject(int $id, string $permission, Actor $actor): array
    {
        if (!isset($this->objects[$id])) {
            throw new \Catlyn\AiAssistantBundle\Exception\ValidationException(sprintf('Object %d does not exist.', $id));
        }

        return $this->objects[$id];
    }

    public function checkCreate(ClassInfo $class, string $folder, Actor $actor): ?string
    {
        return str_starts_with($folder, '/Products') ? null : 'You may not create objects in ' . $folder . '.';
    }

    public function createObject(ClassInfo $class, string $folder, string $key, array $values, bool $publish, ?string $locale, Actor $actor): array
    {
        $id = $this->nextId++;

        return $this->objects[$id] = ['id' => $id, 'class' => $class->name, 'key' => $key, 'path' => rtrim($folder, '/') . '/' . $key, 'published' => $publish, 'modified' => '2026-12-11 12:00', 'values' => $values];
    }

    public function updateObject(int $id, array $values, ?bool $publish, ?string $locale, Actor $actor): array
    {
        $this->objects[$id]['values'] = array_replace($this->objects[$id]['values'], $values);
        if ($publish !== null) {
            $this->objects[$id]['published'] = $publish;
        }

        return $this->objects[$id];
    }

    public function deleteObject(int $id, Actor $actor): void
    {
        $this->deleted[] = $id;
        unset($this->objects[$id]);
    }

    public function searchAssets(?string $query, ?string $type, ?string $folder, int $limit, Actor $actor): array
    {
        return [['id' => 5, 'path' => '/Images/trail-runner.jpg', 'type' => 'image', 'mime' => 'image/jpeg', 'size_kb' => 120, 'modified' => '2026-12-01 10:00']];
    }

    public function workflowTransitions(int $id, Actor $actor): array
    {
        return [];
    }

    public function applyTransition(int $id, string $workflow, string $transition, ?string $comment, Actor $actor): array
    {
        return $this->objects[$id];
    }
}
