<?php

declare(strict_types=1);

namespace Catlyn\AiAssistantBundle\Migrations;

use Catlyn\AiAssistantBundle\Installer\Schema;
use Catlyn\Migrations\BundleAwareMigration;
use Catlyn\Model\User\Permission\Definition;
use Doctrine\DBAL\Schema\Schema as DbSchema;

final class Version20261211120000 extends BundleAwareMigration
{
    public function getDescription(): string
    {
        return 'Catlyn AI Assistant: settings, audit log and pending action tables, plus the two permissions.';
    }

    protected function getBundleName(): string
    {
        return 'CatlynAiAssistantBundle';
    }

    public function up(DbSchema $schema): void
    {
        foreach (Schema::createStatements() as $sql) {
            $this->addSql($sql);
        }

        Definition::create(Schema::PERMISSION)->setCategory(Schema::PERMISSION_CATEGORY)->save();
        Definition::create(Schema::ADMIN_PERMISSION)->setCategory(Schema::PERMISSION_CATEGORY)->save();
    }

    public function down(DbSchema $schema): void
    {
        $this->write('Tables are kept on purpose, the audit log is a record of changes. Drop catlyn_ai_* manually if needed.');
    }
}
