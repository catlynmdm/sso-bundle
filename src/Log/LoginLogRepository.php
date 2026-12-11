<?php

declare(strict_types=1);

namespace Catlyn\SsoBundle\Log;

use Doctrine\DBAL\Connection;

final class LoginLogRepository
{
    public const TABLE = 'catlyn_sso_login_log';

    public const EVENTS = ['login', 'logout'];
    public const METHODS = ['sso', 'password', 'token'];

    public function __construct(private readonly Connection $db)
    {
    }

    public function add(LoginLogEntry $entry): void
    {
        $this->db->insert(self::TABLE, [
            'created_at' => $entry->createdAt->format('Y-m-d H:i:s'),
            'event' => $entry->event,
            'method' => $entry->method,
            'provider' => $entry->provider !== null ? mb_substr($entry->provider, 0, 100) : null,
            'username' => $entry->username !== null ? mb_substr($entry->username, 0, 190) : null,
            'user_id' => $entry->userId,
            'success' => $entry->success ? 1 : 0,
            'reason' => $entry->reason !== null ? mb_substr($entry->reason, 0, 100) : null,
            'detail' => $entry->detail !== null ? mb_substr($entry->detail, 0, 500) : null,
            'ip' => $entry->ip !== null ? mb_substr($entry->ip, 0, 45) : null,
            'user_agent' => $entry->userAgent !== null ? mb_substr($entry->userAgent, 0, 255) : null,
        ]);
    }

    /**
     * @return array{rows: array<int, array>, total: int}
     */
    public function search(LogFilter $filter, int $page = 1, int $perPage = 50): array
    {
        [$where, $params] = $this->where($filter);
        $total = (int) $this->db->fetchOne('SELECT COUNT(*) FROM ' . self::TABLE . $where, $params);
        $offset = max(0, ($page - 1) * $perPage);
        $rows = $this->db->fetchAllAssociative(
            'SELECT * FROM ' . self::TABLE . $where . ' ORDER BY created_at DESC, id DESC LIMIT ' . (int) $perPage . ' OFFSET ' . (int) $offset,
            $params
        );

        return ['rows' => $rows, 'total' => $total];
    }

    /** @return iterable<array> */
    public function iterate(LogFilter $filter, int $limit = 50000): iterable
    {
        [$where, $params] = $this->where($filter);
        $result = $this->db->executeQuery(
            'SELECT * FROM ' . self::TABLE . $where . ' ORDER BY created_at DESC, id DESC LIMIT ' . (int) $limit,
            $params
        );
        while (($row = $result->fetchAssociative()) !== false) {
            yield $row;
        }
    }

    /**
     * @return array{total: int, failed: int, sso: int, users: int}
     */
    public function stats(\DateTimeImmutable $since): array
    {
        $row = $this->db->fetchAssociative(
            "SELECT COUNT(*) AS total,
                    SUM(CASE WHEN success = 0 THEN 1 ELSE 0 END) AS failed,
                    SUM(CASE WHEN method = 'sso' AND success = 1 THEN 1 ELSE 0 END) AS sso,
                    COUNT(DISTINCT CASE WHEN success = 1 THEN user_id END) AS users
             FROM " . self::TABLE . " WHERE event = 'login' AND created_at >= ?",
            [$since->format('Y-m-d H:i:s')]
        ) ?: [];

        return [
            'total' => (int) ($row['total'] ?? 0),
            'failed' => (int) ($row['failed'] ?? 0),
            'sso' => (int) ($row['sso'] ?? 0),
            'users' => (int) ($row['users'] ?? 0),
        ];
    }

    public function lastSuccessByProvider(): array
    {
        $rows = $this->db->fetchAllAssociative(
            "SELECT provider, MAX(created_at) AS last_at, COUNT(*) AS logins FROM " . self::TABLE . "
             WHERE event = 'login' AND method = 'sso' AND success = 1 AND provider IS NOT NULL
             GROUP BY provider"
        );
        $out = [];
        foreach ($rows as $row) {
            $out[$row['provider']] = ['last_at' => $row['last_at'], 'logins' => (int) $row['logins']];
        }

        return $out;
    }

    public function purgeOlderThan(int $days): int
    {
        if ($days < 1) {
            return 0;
        }
        $cutoff = (new \DateTimeImmutable())->modify('-' . $days . ' days')->format('Y-m-d H:i:s');
        $deleted = 0;
        // delete in chunks so a big backlog doesn't lock the table for long
        do {
            $n = (int) $this->db->executeStatement('DELETE FROM ' . self::TABLE . ' WHERE created_at < ? LIMIT 5000', [$cutoff]);
            $deleted += $n;
        } while ($n === 5000);

        return $deleted;
    }

    /** @return string[] */
    public function knownProviders(): array
    {
        return $this->db->fetchFirstColumn('SELECT DISTINCT provider FROM ' . self::TABLE . ' WHERE provider IS NOT NULL ORDER BY provider');
    }

    private function where(LogFilter $filter): array
    {
        $sql = [];
        $params = [];

        if ($filter->from) {
            $sql[] = 'created_at >= ?';
            $params[] = $filter->from->format('Y-m-d 00:00:00');
        }
        if ($filter->to) {
            $sql[] = 'created_at <= ?';
            $params[] = $filter->to->format('Y-m-d 23:59:59');
        }
        if ($filter->status === 'success' || $filter->status === 'failed') {
            $sql[] = 'success = ?';
            $params[] = $filter->status === 'success' ? 1 : 0;
        }
        if (in_array($filter->method, self::METHODS, true)) {
            $sql[] = 'method = ?';
            $params[] = $filter->method;
        }
        if (in_array($filter->event, self::EVENTS, true)) {
            $sql[] = 'event = ?';
            $params[] = $filter->event;
        }
        if ($filter->provider) {
            $sql[] = 'provider = ?';
            $params[] = $filter->provider;
        }
        if ($filter->query) {
            $like = '%' . addcslashes($filter->query, '%_\\') . '%';
            $sql[] = '(username LIKE ? OR ip LIKE ? OR reason LIKE ?)';
            array_push($params, $like, $like, $like);
        }

        return [$sql ? ' WHERE ' . implode(' AND ', $sql) : '', $params];
    }
}
