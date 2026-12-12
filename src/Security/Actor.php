<?php

declare(strict_types=1);

namespace Catlyn\AiAssistantBundle\Security;

/**
 * The person the assistant works for. Keeps the Catlyn user next to the few facts the assistant needs,
 * so the agent itself does not depend on Catlyn classes.
 */
final class Actor
{
    /** @param list<int|string> $roleIds */
    public function __construct(
        public readonly int $id,
        public readonly string $name,
        public readonly bool $admin,
        public readonly array $roleIds = [],
        public readonly ?object $user = null,
        public readonly string $language = 'en',
    ) {
    }

    public static function fromUser(\Catlyn\Model\User $user): self
    {
        $name = trim((string) $user->getFirstname() . ' ' . (string) $user->getLastname());

        return new self(
            (int) $user->getId(),
            $name !== '' ? $name : (string) $user->getName(),
            (bool) $user->isAdmin(),
            array_values(array_map('intval', (array) $user->getRoles())),
            $user,
            (string) ($user->getLanguage() ?: 'en'),
        );
    }
}
