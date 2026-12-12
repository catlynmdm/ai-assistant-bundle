<?php

declare(strict_types=1);

namespace Catlyn\AiAssistantBundle;

use Catlyn\AiAssistantBundle\Installer\Installer;
use Catlyn\Extension\Bundle\AbstractCatlynBundle;
use Catlyn\Extension\Bundle\CatlynBundleAdminClassicInterface;
use Catlyn\Extension\Bundle\Installer\InstallerInterface;
use Catlyn\Extension\Bundle\Traits\BundleAdminClassicTrait;

final class CatlynAiAssistantBundle extends AbstractCatlynBundle implements CatlynBundleAdminClassicInterface
{
    use BundleAdminClassicTrait;

    public const VERSION = '1.0.0';

    public function getNiceName(): string
    {
        return 'Catlyn AI Assistant';
    }

    public function getDescription(): string
    {
        return 'Ask for product data in plain language: search, create, update and export, inside the limits an admin sets.';
    }

    public function getVersion(): string
    {
        return self::VERSION;
    }

    public function getPath(): string
    {
        return \dirname(__DIR__);
    }

    public function getJsPaths(): array
    {
        return ['/bundles/catlynaiassistant/js/classic-admin.js'];
    }

    public function getCssPaths(): array
    {
        return ['/bundles/catlynaiassistant/css/classic-admin.css'];
    }

    public function getInstaller(): ?InstallerInterface
    {
        return $this->container->get(Installer::class);
    }
}
