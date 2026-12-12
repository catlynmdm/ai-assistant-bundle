<?php

declare(strict_types=1);

namespace Catlyn\AiAssistantBundle\Installer;

/**
 * Table definitions shared by the installer and the Doctrine migration, so both stay idempotent.
 */
final class Schema
{
    public const PERMISSION = 'catlyn_ai_assistant';
    public const ADMIN_PERMISSION = 'catlyn_ai_assistant_admin';
    public const PERMISSION_CATEGORY = 'Catlyn';

    /**
     * @return list<string>
     */
    public static function createStatements(): array
    {
        return [
            'CREATE TABLE IF NOT EXISTS `catlyn_ai_config` (
                `id` TINYINT UNSIGNED NOT NULL,
                `settings` LONGTEXT NOT NULL,
                `version` INT UNSIGNED NOT NULL DEFAULT 1,
                `updated_at` DATETIME NOT NULL,
                `updated_by` INT UNSIGNED NULL,
                PRIMARY KEY (`id`)
            ) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',

            'CREATE TABLE IF NOT EXISTS `catlyn_ai_audit` (
                `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                `created_at` DATETIME NOT NULL,
                `user_id` INT UNSIGNED NULL,
                `user_name` VARCHAR(190) NULL,
                `kind` VARCHAR(32) NOT NULL,
                `tool` VARCHAR(64) NULL,
                `status` VARCHAR(16) NOT NULL,
                `prompt` TEXT NULL,
                `summary` VARCHAR(1000) NOT NULL,
                `details` LONGTEXT NULL,
                `tokens_in` INT UNSIGNED NOT NULL DEFAULT 0,
                `tokens_out` INT UNSIGNED NOT NULL DEFAULT 0,
                PRIMARY KEY (`id`),
                KEY `idx_created` (`created_at`),
                KEY `idx_user_created` (`user_id`, `created_at`)
            ) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',

            'CREATE TABLE IF NOT EXISTS `catlyn_ai_pending` (
                `id` CHAR(32) NOT NULL,
                `user_id` INT UNSIGNED NOT NULL,
                `tool` VARCHAR(64) NOT NULL,
                `input` LONGTEXT NOT NULL,
                `preview` LONGTEXT NOT NULL,
                `prompt` TEXT NULL,
                `status` VARCHAR(16) NOT NULL,
                `created_at` DATETIME NOT NULL,
                `expires_at` DATETIME NOT NULL,
                PRIMARY KEY (`id`),
                KEY `idx_user` (`user_id`, `status`)
            ) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
        ];
    }
}
