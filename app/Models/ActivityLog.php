<?php

namespace App\Models;

use PDO;

/**
 * Read-only model for admin_activity_log queries.
 * Writing is handled exclusively by ActivityLogService.
 */
class ActivityLog
{
    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    /**
     * Return a paginated slice of log entries matching the given filters.
     *
     * @param array $filters  Keys: actor_username, module, action, date_from, date_to
     * @param int   $page     1-based page number
     * @param int   $perPage  Rows per page (default 50)
     * @return array<int, array>
     */
    public function getLogs(array $filters = [], int $page = 1, int $perPage = 50): array
    {
        [$where, $params] = $this->buildWhere($filters);

        $offset = max(0, ($page - 1)) * $perPage;

        $sql = "SELECT id, admin_id, actor_username, actor_role, module, action,
                       description, ip_address, created_at
                FROM admin_activity_log
                {$where}
                ORDER BY created_at DESC
                LIMIT :limit OFFSET :offset";

        $stmt = $this->db->prepare($sql);
        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value);
        }
        $stmt->bindValue(':limit',  $perPage, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset,  PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Return the total row count for the same filters (used for pagination math).
     *
     * @param array $filters
     * @return int
     */
    public function countLogs(array $filters = []): int
    {
        [$where, $params] = $this->buildWhere($filters);

        $sql  = "SELECT COUNT(*) FROM admin_activity_log {$where}";
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);

        return (int) $stmt->fetchColumn();
    }

    /**
     * Return distinct actor usernames for the datalist / autocomplete widget.
     *
     * @return string[]
     */
    public function getDistinctActors(): array
    {
        $stmt = $this->db->query(
            "SELECT DISTINCT actor_username FROM admin_activity_log ORDER BY actor_username ASC"
        );
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }

    // ── Private helpers ───────────────────────────────────────────────────────

    /**
     * Build a WHERE clause + bound-parameter array from the filter map.
     * Only adds conditions for non-empty values, preventing SQL injection.
     *
     * @return array{0: string, 1: array}
     */
    private function buildWhere(array $filters): array
    {
        $conditions = [];
        $params     = [];

        if (!empty($filters['actor_username'])) {
            $conditions[] = 'actor_username LIKE :actor_username';
            $params[':actor_username'] = '%' . $filters['actor_username'] . '%';
        }

        if (!empty($filters['module'])) {
            $conditions[] = 'module = :module';
            $params[':module'] = $filters['module'];
        }

        if (!empty($filters['action'])) {
            $conditions[] = 'action = :action';
            $params[':action'] = $filters['action'];
        }

        if (!empty($filters['date_from'])) {
            $conditions[] = 'created_at >= :date_from';
            $params[':date_from'] = $filters['date_from'] . ' 00:00:00';
        }

        if (!empty($filters['date_to'])) {
            $conditions[] = 'created_at <= :date_to';
            $params[':date_to'] = $filters['date_to'] . ' 23:59:59';
        }

        $where = $conditions ? 'WHERE ' . implode(' AND ', $conditions) : '';
        return [$where, $params];
    }
}
