<?php

declare(strict_types=1);

namespace Catlyn\AiAssistantBundle\Integration;

use Catlyn\AiAssistantBundle\Security\AccessGuard;
use Catlyn\Model\User;
use Vezo\CatlynWorkspaceBundle\Menu\MenuItem;
use Vezo\CatlynWorkspaceBundle\Menu\MenuProviderInterface;

/** Sidebar entry in the Catlyn workspace. Only registered when the workspace bundle is installed. */
final class WorkspaceMenuProvider implements MenuProviderInterface
{
    public function items(User $user): iterable
    {
        if (!AccessGuard::canUse($user)) {
            return;
        }

        yield new MenuItem(
            'ai-assistant',
            'products',
            'AI Assistant',
            href: '/admin/catlyn/ai-assistant',
            icon: '/bundles/catlynaiassistant/img/ai-assistant.svg',
            order: 50,
        );
    }
}
