<?php

declare(strict_types=1);

namespace Catlyn\AiAssistantBundle\Config;

use Catlyn\AiAssistantBundle\Exception\AssistantException;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception as DbalException;

class SettingsRepository
{
    private const TABLE = 'catlyn_ai_config';

    private ?Settings $loaded = null;
    private int $version = 0;

    public function __construct(private readonly Connection $db)
    {
    }

    public function load(): Settings
    {
        if ($this->loaded) {
            return $this->loaded;
        }
        try {
            $row = $this->db->fetchAssociative('SELECT settings, version FROM ' . self::TABLE . ' WHERE id = 1');
        } catch (DbalException) {
            // Table missing means the bundle is not installed yet; behave as "not set up".
            $row = false;
        }
        if ($row === false) {
            $this->version = 0;

            return $this->loaded = Settings::defaults();
        }
        $data = json_decode((string) $row['settings'], true);
        $this->version = (int) $row['version'];

        return $this->loaded = Settings::fromArray(\is_array($data) ? $data : []);
    }

    public function version(): int
    {
        $this->load();

        return $this->version;
    }

    /** Saves with optimistic locking, so two admins editing at once don't overwrite each other silently. */
    public function save(Settings $settings, ?int $userId, ?int $expectedVersion = null): void
    {
        $current = $this->version();
        if ($expectedVersion !== null && $expectedVersion !== $current) {
            throw new AssistantException('Someone else changed these settings a moment ago. Reload the page to see their changes.');
        }
        $json = json_encode($settings->toArray(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        $now = (new \DateTimeImmutable())->format('Y-m-d H:i:s');

        if ($current === 0) {
            $this->db->insert(self::TABLE, ['id' => 1, 'settings' => $json, 'version' => 1, 'updated_at' => $now, 'updated_by' => $userId]);
        } else {
            $this->db->executeStatement(
                'UPDATE ' . self::TABLE . ' SET settings = ?, version = version + 1, updated_at = ?, updated_by = ? WHERE id = 1',
                [$json, $now, $userId],
            );
        }
        $this->loaded = null;
    }
}
