<?php

declare(strict_types=1);

namespace Catlyn\AiAssistantBundle\Catalog;

use Catlyn\AiAssistantBundle\Security\Actor;

/**
 * Everything the assistant reads from or writes to Catlyn goes through here.
 * Every method checks the actor's own Catlyn rights; the AI policy is checked one layer up.
 *
 * Objects come back as plain arrays: id, class, key, path, published, modified, values.
 */
interface CatalogGateway
{
    /** @return list<ClassInfo> */
    public function classes(): array;

    public function classInfo(string $name): ?ClassInfo;

    /** @return list<string> */
    public function languages(): array;

    public function canUseObjects(Actor $actor): bool;

    public function canUseAssets(Actor $actor): bool;

    /**
     * @param list<array{field: string, op: string, value?: mixed}> $filters
     * @param list<string>                                        $fields  fields to return, empty for a short default set
     *
     * @return array{total: int, items: list<array<string, mixed>>}
     */
    public function searchObjects(ClassInfo $class, array $filters, ?string $query, array $fields, int $limit, int $offset, ?string $sortBy, string $sortDir, ?string $locale, bool $includeUnpublished, Actor $actor): array;

    /**
     * @param list<string> $fields empty for all fields
     *
     * @return array<string, mixed>|null null when it does not exist or the actor may not see it
     */
    public function getObject(int $id, array $fields, ?string $locale, Actor $actor): ?array;

    /**
     * Throws ValidationException when the actor may not do $permission ("save", "publish", "delete") on it.
     *
     * @return array<string, mixed> the object as getObject returns it
     */
    public function checkObject(int $id, string $permission, Actor $actor): array;

    /** Returns an error message when the actor may not create objects under that folder, null when fine. */
    public function checkCreate(ClassInfo $class, string $folder, Actor $actor): ?string;

    /**
     * @param array<string, mixed> $values normalised by ValueNormalizer
     *
     * @return array<string, mixed>
     */
    public function createObject(ClassInfo $class, string $folder, string $key, array $values, bool $publish, ?string $locale, Actor $actor): array;

    /**
     * @param array<string, mixed> $values
     *
     * @return array<string, mixed>
     */
    public function updateObject(int $id, array $values, ?bool $publish, ?string $locale, Actor $actor): array;

    /** Moves the object to the recycle bin. */
    public function deleteObject(int $id, Actor $actor): void;

    /** @return list<array<string, mixed>> */
    public function searchAssets(?string $query, ?string $type, ?string $folder, int $limit, Actor $actor): array;

    /** @return list<array{workflow: string, transition: string, label: string}> */
    public function workflowTransitions(int $id, Actor $actor): array;

    /** @return array<string, mixed> */
    public function applyTransition(int $id, string $workflow, string $transition, ?string $comment, Actor $actor): array;
}
