<?php

declare(strict_types=1);

namespace Catlyn\AiAssistantBundle\Action;

use Catlyn\AiAssistantBundle\Tool\WritePlan;
use Doctrine\DBAL\Connection;

class PendingActionRepository
{
    private const TABLE = 'catlyn_ai_pending';
    private const LIFETIME = '+30 minutes';

    public function __construct(private readonly Connection $db)
    {
    }

    /** @param array<string, mixed> $input */
    public function create(int $userId, string $tool, array $input, WritePlan $plan, string $prompt): PendingAction
    {
        $now = new \DateTimeImmutable();
        $action = new PendingAction(bin2hex(random_bytes(16)), $userId, $tool, $input, $plan->toArray(), mb_substr($prompt, 0, 4000), PendingAction::PENDING, $now, $now->modify(self::LIFETIME));
        $this->db->insert(self::TABLE, [
            'id' => $action->id,
            'user_id' => $userId,
            'tool' => $tool,
            'input' => json_encode($input, \JSON_UNESCAPED_UNICODE | \JSON_THROW_ON_ERROR),
            'preview' => json_encode($action->preview, \JSON_UNESCAPED_UNICODE | \JSON_THROW_ON_ERROR),
            'prompt' => $action->prompt,
            'status' => $action->status,
            'created_at' => $now->format('Y-m-d H:i:s'),
            'expires_at' => $action->expiresAt->format('Y-m-d H:i:s'),
        ]);

        return $action;
    }

    public function find(string $id): ?PendingAction
    {
        if (!preg_match('/^[a-f0-9]{32}$/', $id)) {
            return null;
        }
        $row = $this->db->fetchAssociative('SELECT * FROM ' . self::TABLE . ' WHERE id = ?', [$id]);

        return $row ? new PendingAction(
            (string) $row['id'],
            (int) $row['user_id'],
            (string) $row['tool'],
            (array) json_decode((string) $row['input'], true),
            (array) json_decode((string) $row['preview'], true),
            (string) $row['prompt'],
            (string) $row['status'],
            new \DateTimeImmutable((string) $row['created_at']),
            new \DateTimeImmutable((string) $row['expires_at']),
        ) : null;
    }

    /** Moves a pending action to running. Only one request can win, so a double click cannot apply it twice. */
    public function claim(string $id): bool
    {
        return $this->db->executeStatement(
            'UPDATE ' . self::TABLE . ' SET status = ? WHERE id = ? AND status = ? AND expires_at > ?',
            [PendingAction::RUNNING, $id, PendingAction::PENDING, (new \DateTimeImmutable())->format('Y-m-d H:i:s')],
        ) === 1;
    }

    public function finish(string $id, string $status): void
    {
        $this->db->update(self::TABLE, ['status' => $status], ['id' => $id]);
    }

    public function cancel(string $id, int $userId): bool
    {
        return $this->db->executeStatement(
            'UPDATE ' . self::TABLE . ' SET status = ? WHERE id = ? AND user_id = ? AND status = ?',
            [PendingAction::CANCELLED, $id, $userId, PendingAction::PENDING],
        ) === 1;
    }

    public function expireAll(): int
    {
        return $this->db->executeStatement(
            'UPDATE ' . self::TABLE . ' SET status = ? WHERE status = ? AND expires_at < ?',
            [PendingAction::EXPIRED, PendingAction::PENDING, (new \DateTimeImmutable())->format('Y-m-d H:i:s')],
        );
    }

    /** Drops finished rows older than a week; the audit log keeps the record. */
    public function purge(): int
    {
        return $this->db->executeStatement(
            'DELETE FROM ' . self::TABLE . ' WHERE created_at < ?',
            [(new \DateTimeImmutable('-7 days'))->format('Y-m-d H:i:s')],
        );
    }
}
