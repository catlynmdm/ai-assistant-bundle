<?php

declare(strict_types=1);

namespace Catlyn\AiAssistantBundle\Security;

use Catlyn\AiAssistantBundle\Installer\Schema;
use Catlyn\Model\User;
use Catlyn\Security\User\User as SecurityUser;
use Catlyn\Tool\Authentication;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/**
 * "catlyn_ai_assistant" lets someone chat, "catlyn_ai_assistant_admin" lets them change what the assistant may do.
 */
class AccessGuard
{
    public const PERMISSION = Schema::PERMISSION;
    public const ADMIN_PERMISSION = Schema::ADMIN_PERMISSION;

    public function __construct(private readonly ?Security $security = null)
    {
    }

    public function currentUser(?Request $request = null): ?User
    {
        $user = $this->security?->getUser();
        if ($user instanceof SecurityUser) {
            return $user->getUser();
        }

        // New Catlyn UI may run on its own firewall; the admin session is still valid there.
        return $request ? Authentication::authenticateSession($request) : null;
    }

    public function denyUnlessAllowed(?Request $request = null): User
    {
        $user = $this->currentUser($request);
        if (!$user instanceof User || !self::canUse($user)) {
            throw new AccessDeniedException('You need the "AI Assistant" permission to use the assistant.');
        }

        return $user;
    }

    public function denyUnlessAdmin(?Request $request = null): User
    {
        $user = $this->currentUser($request);
        if (!$user instanceof User || !self::canConfigure($user)) {
            throw new AccessDeniedException('You need the "AI Assistant admin" permission to change these settings.');
        }

        return $user;
    }

    public static function canUse(User $user): bool
    {
        return $user->isAdmin() || $user->isAllowed(self::PERMISSION) || $user->isAllowed(self::ADMIN_PERMISSION);
    }

    public static function canConfigure(User $user): bool
    {
        return $user->isAdmin() || $user->isAllowed(self::ADMIN_PERMISSION);
    }
}
