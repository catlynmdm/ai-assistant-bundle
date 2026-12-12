<?php

declare(strict_types=1);

namespace Catlyn\AiAssistantBundle\Installer;

use Catlyn\AiAssistantBundle\Migrations\Version20261211120000;
use Catlyn\Extension\Bundle\Installer\SettingsStoreAwareInstaller;
use Catlyn\Model\User\Permission\Definition;
use Doctrine\DBAL\Connection;
use Symfony\Component\HttpKernel\Bundle\BundleInterface;

final class Installer extends SettingsStoreAwareInstaller
{
    public function __construct(BundleInterface $bundle, private readonly Connection $db)
    {
        parent::__construct($bundle);
    }

    public function getLastMigrationVersionClassName(): ?string
    {
        return Version20261211120000::class;
    }

    public function install(): void
    {
        foreach (Schema::createStatements() as $sql) {
            $this->db->executeStatement($sql);
        }

        Definition::create(Schema::PERMISSION)->setCategory(Schema::PERMISSION_CATEGORY)->save();
        Definition::create(Schema::ADMIN_PERMISSION)->setCategory(Schema::PERMISSION_CATEGORY)->save();

        parent::install();
    }

    /** Keeps the audit log on uninstall; it is the record of what the assistant changed. */
    public function uninstall(): void
    {
        if ($this->db->createSchemaManager()->tablesExist(['catlyn_ai_pending'])) {
            $this->db->executeStatement("UPDATE catlyn_ai_pending SET status = 'expired' WHERE status = 'pending'");
        }

        parent::uninstall();
    }

    public function needsReloadAfterInstall(): bool
    {
        return true;
    }
}
