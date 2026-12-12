<?php

declare(strict_types=1);

namespace Catlyn\AiAssistantBundle\Tests\Support;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;

/** In-memory SQLite with the bundle's three tables, close enough to MySQL for the repositories. */
final class Database
{
    public static function connection(): Connection
    {
        $db = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $db->executeStatement('CREATE TABLE catlyn_ai_config (id INTEGER PRIMARY KEY, settings TEXT NOT NULL, version INTEGER NOT NULL DEFAULT 1, updated_at TEXT NOT NULL, updated_by INTEGER NULL)');
        $db->executeStatement('CREATE TABLE catlyn_ai_audit (id INTEGER PRIMARY KEY AUTOINCREMENT, created_at TEXT NOT NULL, user_id INTEGER NULL, user_name TEXT NULL, kind TEXT NOT NULL, tool TEXT NULL, status TEXT NOT NULL, prompt TEXT NULL, summary TEXT NOT NULL, details TEXT NULL, tokens_in INTEGER NOT NULL DEFAULT 0, tokens_out INTEGER NOT NULL DEFAULT 0)');
        $db->executeStatement('CREATE TABLE catlyn_ai_pending (id TEXT PRIMARY KEY, user_id INTEGER NOT NULL, tool TEXT NOT NULL, input TEXT NOT NULL, preview TEXT NOT NULL, prompt TEXT NULL, status TEXT NOT NULL, created_at TEXT NOT NULL, expires_at TEXT NOT NULL)');

        return $db;
    }
}
