<?php

declare(strict_types=1);

namespace Catlyn\AiAssistantBundle\Audit;

use Catlyn\AiAssistantBundle\Security\Actor;
use Doctrine\DBAL\Connection;

/**
 * Every question, every tool call and every confirmed change, with who asked.
 */
class AuditLog
{
    public const CHAT = 'chat';
    public const READ = 'read';
    public const PREPARE = 'prepare';
    public const CONFIRM = 'confirm';
    public const CANCEL = 'cancel';
    public const BLOCKED = 'blocked';
    public const SETTINGS = 'settings';

    private const TABLE = 'catlyn_ai_audit';

    public function __construct(private readonly Connection $db)
    {
    }

    /** @param array<string, mixed> $details */
    public function record(string $kind, Actor $actor, string $status, ?string $tool = null, ?string $prompt = null, ?string $summary = null, array $details = [], int $tokensIn = 0, int $tokensOut = 0): void
    {
        $this->db->insert(self::TABLE, [
            'created_at' => (new \DateTimeImmutable())->format('Y-m-d H:i:s'),
            'user_id' => $actor->id,
            'user_name' => mb_substr($actor->name, 0, 190),
            'kind' => $kind,
            'tool' => $tool,
            'status' => $status,
            'prompt' => $prompt !== null ? mb_substr($prompt, 0, 4000) : null,
            'summary' => mb_substr((string) $summary, 0, 1000),
            'details' => $details !== [] ? mb_substr((string) json_encode($details, \JSON_UNESCAPED_UNICODE | \JSON_PARTIAL_OUTPUT_ON_ERROR), 0, 60000) : null,
            'tokens_in' => $tokensIn,
            'tokens_out' => $tokensOut,
        ]);
    }

    /**
     * @param array{user?: int, kind?: string, status?: string, q?: string} $filters
     *
     * @return array{total: int, items: list<array<string, mixed>>}
     */
    public function list(array $filters = [], int $limit = 50, int $offset = 0): array
    {
        $where = [];
        $params = [];
        if (!empty($filters['user'])) {
            $where[] = 'user_id = ?';
            $params[] = (int) $filters['user'];
        }
        foreach (['kind', 'status'] as $column) {
            if (!empty($filters[$column])) {
                $where[] = $column . ' = ?';
                $params[] = (string) $filters[$column];
            }
        }
        if (!empty($filters['q'])) {
            $where[] = '(prompt LIKE ? OR summary LIKE ? OR user_name LIKE ?)';
            $like = '%' . addcslashes((string) $filters['q'], '%_\\') . '%';
            array_push($params, $like, $like, $like);
        }
        $sqlWhere = $where !== [] ? ' WHERE ' . implode(' AND ', $where) : '';
        $total = (int) $this->db->fetchOne('SELECT COUNT(*) FROM ' . self::TABLE . $sqlWhere, $params);
        $rows = $this->db->fetchAllAssociative(
            sprintf('SELECT id, created_at, user_id, user_name, kind, tool, status, prompt, summary, details, tokens_in, tokens_out FROM %s%s ORDER BY id DESC LIMIT %d OFFSET %d', self::TABLE, $sqlWhere, max(1, min(200, $limit)), max(0, $offset)),
            $params,
        );
        foreach ($rows as &$row) {
            $row['details'] = $row['details'] ? json_decode((string) $row['details'], true) : null;
        }

        return ['total' => $total, 'items' => $rows];
    }

    public function countSince(int $userId, string $kind, \DateTimeImmutable $since): int
    {
        return (int) $this->db->fetchOne(
            'SELECT COUNT(*) FROM ' . self::TABLE . ' WHERE user_id = ? AND kind = ? AND created_at >= ?',
            [$userId, $kind, $since->format('Y-m-d H:i:s')],
        );
    }

    /** @return array{questions: int, changes: int, blocked: int, tokens: int} */
    public function stats(\DateTimeImmutable $since): array
    {
        $row = $this->db->fetchAssociative(
            'SELECT SUM(kind = ?) AS questions, SUM(kind = ? AND status = ?) AS changes, SUM(kind = ?) AS blocked, SUM(tokens_in + tokens_out) AS tokens FROM ' . self::TABLE . ' WHERE created_at >= ?',
            [self::CHAT, self::CONFIRM, 'ok', self::BLOCKED, $since->format('Y-m-d H:i:s')],
        ) ?: [];

        return [
            'questions' => (int) ($row['questions'] ?? 0),
            'changes' => (int) ($row['changes'] ?? 0),
            'blocked' => (int) ($row['blocked'] ?? 0),
            'tokens' => (int) ($row['tokens'] ?? 0),
        ];
    }

    public function purgeOlderThan(\DateTimeImmutable $before): int
    {
        return $this->db->executeStatement('DELETE FROM ' . self::TABLE . ' WHERE created_at < ?', [$before->format('Y-m-d H:i:s')]);
    }
}
