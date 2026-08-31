<?php

namespace App\Models;

use PDO;

/**
 * The daily cash lock.
 *
 * A day is closed when a row exists for it and reopened_at is NULL. Closing is what
 * stops further cash being recorded for that day; the stored totals are the snapshot
 * the admin signed off on.
 */
class CashDayClosure
{
    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    /**
     * The closure row for a day, whether or not it was later reopened.
     *
     * @return array|null
     */
    public function find(string $date): ?array
    {
        $sql = "
            SELECT c.*,
                   COALESCE(a.name, a.username, CONCAT('User #', c.closed_by))       AS closed_by_name,
                   COALESCE(r.name, r.username, CONCAT('User #', c.reopened_by))     AS reopened_by_name
            FROM cash_day_closure c
            LEFT JOIN rs_admins a ON a.id = c.closed_by
            LEFT JOIN rs_admins r ON r.id = c.reopened_by
            WHERE c.business_date = :d
        ";

        $stmt = $this->db->prepare($sql);
        $stmt->execute([':d' => $date]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ?: null;
    }

    /** True when cash may no longer be recorded against this day. */
    public function isClosed(string $date): bool
    {
        $stmt = $this->db->prepare(
            "SELECT 1 FROM cash_day_closure WHERE business_date = :d AND reopened_at IS NULL"
        );
        $stmt->execute([':d' => $date]);

        return (bool)$stmt->fetchColumn();
    }

    /**
     * Closes a day, or reinstates a day that was previously reopened.
     *
     * The UNIQUE key on business_date is what makes this safe against two admins
     * pressing Close at the same moment: the second INSERT collides and takes the
     * UPDATE branch, which only fires on a row that is currently reopened. A day that
     * is already closed is therefore never overwritten, and its original snapshot and
     * closed_at survive.
     *
     * @return bool False when the day was already closed by someone else.
     */
    public function close(string $date, int $adminId, int $count, float $total, ?int $maxPaymentId): bool
    {
        $sql = "
            INSERT INTO cash_day_closure
                (business_date, closed_by, closed_at, payment_count, total_amount, max_payment_id)
            VALUES (:d, :admin, NOW(), :count, :total, :maxid)
            ON DUPLICATE KEY UPDATE
                closed_by      = IF(reopened_at IS NULL, closed_by,      VALUES(closed_by)),
                closed_at      = IF(reopened_at IS NULL, closed_at,      NOW()),
                payment_count  = IF(reopened_at IS NULL, payment_count,  VALUES(payment_count)),
                total_amount   = IF(reopened_at IS NULL, total_amount,   VALUES(total_amount)),
                max_payment_id = IF(reopened_at IS NULL, max_payment_id, VALUES(max_payment_id)),
                reopened_by    = IF(reopened_at IS NULL, reopened_by,    NULL),
                reopen_reason  = IF(reopened_at IS NULL, reopen_reason,  NULL),
                reopened_at    = NULL
        ";

        $stmt = $this->db->prepare($sql);
        $stmt->execute([
            ':d'     => $date,
            ':admin' => $adminId,
            ':count' => $count,
            ':total' => $total,
            ':maxid' => $maxPaymentId,
        ]);

        // rowCount is 1 for a fresh insert and 2 for an update that changed something.
        // A collision with an already-closed day changes nothing and returns 0.
        return $stmt->rowCount() > 0;
    }

    /**
     * Lifts the lock on a day. Only ever reached from a super-admin route.
     *
     * @return bool False when the day was not closed to begin with.
     */
    public function reopen(string $date, int $adminId, string $reason): bool
    {
        $stmt = $this->db->prepare("
            UPDATE cash_day_closure
            SET reopened_at = NOW(), reopened_by = :admin, reopen_reason = :reason
            WHERE business_date = :d AND reopened_at IS NULL
        ");
        $stmt->execute([':admin' => $adminId, ':reason' => $reason, ':d' => $date]);

        return $stmt->rowCount() > 0;
    }

    /**
     * Recent closures, newest first, for the history panel.
     *
     * @return array<int,array>
     */
    public function recent(int $limit = 30): array
    {
        $sql = "
            SELECT c.*,
                   COALESCE(a.name, a.username, CONCAT('User #', c.closed_by))   AS closed_by_name,
                   COALESCE(r.name, r.username, CONCAT('User #', c.reopened_by)) AS reopened_by_name
            FROM cash_day_closure c
            LEFT JOIN rs_admins a ON a.id = c.closed_by
            LEFT JOIN rs_admins r ON r.id = c.reopened_by
            ORDER BY c.business_date DESC
            LIMIT :lim
        ";

        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}
