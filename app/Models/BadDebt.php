<?php

namespace App\Models;

use PDO;

/**
 * The bad-debt ledger.
 *
 * A row says "we have stopped expecting to collect this charge". It is not a payment
 * and not forgiveness: the debt stays on the books, the parent can still pay it, and
 * reversal restores it. Rows are never deleted — a reversed write-off keeps its row so
 * the history still shows it happened.
 */
class BadDebt
{
    /** Filter states used by every pending query. */
    public const EXCLUDE = 'exclude';   // default: live receivables only
    public const ONLY    = 'only';      // the write-off book
    public const ALL     = 'all';       // everything, as before this feature

    public const MODES = [self::EXCLUDE, self::ONLY, self::ALL];

    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    /** Normalises whatever arrived in the query string. */
    public static function mode($value): string
    {
        return in_array($value, self::MODES, true) ? $value : self::EXCLUDE;
    }

    /**
     * Writes off one subscription month.
     *
     * Reviving a previously reversed row rather than inserting a second one keeps the
     * unique key meaningful and the history in one place.
     */
    public function writeOffMonth(int $studentId, int $planId, int $year, int $month, float $amount, string $reason, ?int $adminId): bool
    {
        $stmt = $this->db->prepare("
            INSERT INTO student_bad_debt
                (idStudent, plan_id, year, month, amount, reason, written_off_by, written_off_at)
            VALUES (:s, :p, :y, :m, :amt, :reason, :by, NOW())
            ON DUPLICATE KEY UPDATE
                amount          = VALUES(amount),
                reason          = VALUES(reason),
                written_off_by  = VALUES(written_off_by),
                written_off_at  = NOW(),
                reversed_by     = NULL,
                reversed_at     = NULL,
                reversal_reason = NULL
        ");

        return $stmt->execute([
            ':s' => $studentId, ':p' => $planId, ':y' => $year, ':m' => $month,
            ':amt' => round($amount, 3), ':reason' => mb_substr($reason, 0, 255), ':by' => $adminId ?: null,
        ]);
    }

    /** Writes off one miscellaneous charge. */
    public function writeOffMiscFee(int $studentId, int $miscFeeId, float $amount, string $reason, ?int $adminId): bool
    {
        $stmt = $this->db->prepare("
            INSERT INTO student_bad_debt
                (idStudent, idStudentMiscFee, amount, reason, written_off_by, written_off_at)
            VALUES (:s, :mf, :amt, :reason, :by, NOW())
            ON DUPLICATE KEY UPDATE
                amount          = VALUES(amount),
                reason          = VALUES(reason),
                written_off_by  = VALUES(written_off_by),
                written_off_at  = NOW(),
                reversed_by     = NULL,
                reversed_at     = NULL,
                reversal_reason = NULL
        ");

        return $stmt->execute([
            ':s' => $studentId, ':mf' => $miscFeeId,
            ':amt' => round($amount, 3), ':reason' => mb_substr($reason, 0, 255), ':by' => $adminId ?: null,
        ]);
    }

    /**
     * Puts a written-off charge back on the books.
     *
     * @return int rows restored
     */
    public function reverse(int $studentId, ?int $upToYear, ?int $upToMonth, int $adminId, string $reason): int
    {
        $sql = "UPDATE student_bad_debt
                   SET reversed_at = NOW(), reversed_by = :by, reversal_reason = :reason
                 WHERE idStudent = :s AND reversed_at IS NULL";
        $params = [':by' => $adminId ?: null, ':reason' => mb_substr($reason, 0, 255), ':s' => $studentId];

        // Restricting to a period lets a partial reversal undo only the recent part.
        if ($upToYear !== null && $upToMonth !== null) {
            $sql .= " AND (month IS NULL OR (year * 100 + month) <= :cut)";
            $params[':cut'] = $upToYear * 100 + $upToMonth;
        }

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);

        return $stmt->rowCount();
    }

    /** Restores a single month — used when a payment arrives against written-off debt. */
    public function reverseMonth(int $studentId, int $planId, int $year, int $month, string $reason): int
    {
        $stmt = $this->db->prepare("
            UPDATE student_bad_debt
               SET reversed_at = NOW(), reversal_reason = :reason
             WHERE idStudent = :s AND plan_id = :p AND year = :y AND month = :m AND reversed_at IS NULL
        ");
        $stmt->execute([':reason' => mb_substr($reason, 0, 255), ':s' => $studentId, ':p' => $planId, ':y' => $year, ':m' => $month]);

        return $stmt->rowCount();
    }

    /** What is currently written off for one student. */
    public function forStudent(int $studentId, bool $liveOnly = true): array
    {
        $sql = "SELECT b.*, COALESCE(a.name, a.username) AS written_off_by_name,
                       COALESCE(r.name, r.username) AS reversed_by_name, sub.name AS plan_name
                  FROM student_bad_debt b
                  LEFT JOIN rs_admins a  ON a.id = b.written_off_by
                  LEFT JOIN rs_admins r  ON r.id = b.reversed_by
                  LEFT JOIN subscription sub ON sub.idSubscription = b.plan_id
                 WHERE b.idStudent = :s";
        if ($liveOnly) {
            $sql .= " AND b.reversed_at IS NULL";
        }
        $sql .= " ORDER BY b.year, b.month, b.id";

        $stmt = $this->db->prepare($sql);
        $stmt->execute([':s' => $studentId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /** @return array{students:int,rows:int,amount:float} */
    public function summary(): array
    {
        $row = $this->db->query("
            SELECT COUNT(DISTINCT idStudent) AS students, COUNT(*) AS rows_written, COALESCE(SUM(amount),0) AS amount
              FROM student_bad_debt WHERE reversed_at IS NULL
        ")->fetch(PDO::FETCH_ASSOC) ?: [];

        return [
            'students' => (int)($row['students'] ?? 0),
            'rows'     => (int)($row['rows_written'] ?? 0),
            'amount'   => round((float)($row['amount'] ?? 0), 3),
        ];
    }

    /**
     * One row per student rather than one per written-off month.
     *
     * The review screen used to list every charge, so a single student written off for
     * two years filled two dozen rows and the page stopped being readable at a few
     * hundred. The month-by-month detail still exists — it lives on the student's own
     * write-off page, which is one click from here.
     *
     * @param string $scope live (default) = students who still have something written
     *                      off; reversed = only those whose write-offs were all undone;
     *                      all = both.
     * @return array<int,array>
     */
    public function studentTotals(string $scope = 'live', string $query = '', int $limit = 25, int $offset = 0): array
    {
        [$where, $having, $params] = $this->totalsFilter($scope, $query);

        $sql = "
            SELECT b.idStudent,
                   s.gRNumber,
                   s.name AS student_name,
                   SUM(b.reversed_at IS NULL)                                   AS live_rows,
                   SUM(CASE WHEN b.reversed_at IS NULL THEN b.amount ELSE 0 END) AS live_amount,
                   SUM(b.reversed_at IS NOT NULL)                               AS reversed_rows,
                   SUM(CASE WHEN b.reversed_at IS NULL AND b.month IS NOT NULL THEN 1 ELSE 0 END) AS live_months,
                   SUM(CASE WHEN b.reversed_at IS NULL AND b.month IS NULL     THEN 1 ELSE 0 END) AS live_misc,
                   MIN(CASE WHEN b.reversed_at IS NULL AND b.month IS NOT NULL
                            THEN b.year * 100 + b.month END)                    AS first_period,
                   MAX(CASE WHEN b.reversed_at IS NULL AND b.month IS NOT NULL
                            THEN b.year * 100 + b.month END)                    AS last_period,
                   MAX(b.written_off_at)                                        AS last_written_at
              FROM student_bad_debt b
              JOIN student s ON s.idStudent = b.idStudent
            $where
             GROUP BY b.idStudent, s.gRNumber, s.name
            $having
             ORDER BY live_amount DESC, last_written_at DESC
             LIMIT :lim OFFSET :off
        ";

        $stmt = $this->db->prepare($sql);
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v);
        }
        $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':off', $offset, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /** How many students the same filter matches, for paging. */
    public function countStudentTotals(string $scope = 'live', string $query = ''): int
    {
        [$where, $having, $params] = $this->totalsFilter($scope, $query);

        $sql = "
            SELECT COUNT(*) FROM (
                SELECT b.idStudent,
                       SUM(b.reversed_at IS NULL)     AS live_rows,
                       SUM(b.reversed_at IS NOT NULL) AS reversed_rows,
                       SUM(CASE WHEN b.reversed_at IS NULL THEN b.amount ELSE 0 END) AS live_amount
                  FROM student_bad_debt b
                  JOIN student s ON s.idStudent = b.idStudent
                $where
                 GROUP BY b.idStudent
                $having
            ) t
        ";

        $stmt = $this->db->prepare($sql);
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v);
        }
        $stmt->execute();

        return (int)$stmt->fetchColumn();
    }

    /**
     * Totals across everything the current filter matches — so the figure above the
     * table describes the whole result, not just the page being looked at.
     *
     * @return array{students:int,live_rows:int,live_amount:float}
     */
    public function filteredSummary(string $scope = 'live', string $query = ''): array
    {
        [$where, $having, $params] = $this->totalsFilter($scope, $query);

        $sql = "
            SELECT COUNT(*) AS students, COALESCE(SUM(live_rows),0) AS live_rows,
                   COALESCE(SUM(live_amount),0) AS live_amount
              FROM (
                SELECT b.idStudent,
                       SUM(b.reversed_at IS NULL)     AS live_rows,
                       SUM(b.reversed_at IS NOT NULL) AS reversed_rows,
                       SUM(CASE WHEN b.reversed_at IS NULL THEN b.amount ELSE 0 END) AS live_amount
                  FROM student_bad_debt b
                  JOIN student s ON s.idStudent = b.idStudent
                $where
                 GROUP BY b.idStudent
                $having
              ) t
        ";

        $stmt = $this->db->prepare($sql);
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v);
        }
        $stmt->execute();
        $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

        return [
            'students'    => (int)($row['students'] ?? 0),
            'live_rows'   => (int)($row['live_rows'] ?? 0),
            'live_amount' => round((float)($row['live_amount'] ?? 0), 3),
        ];
    }

    /**
     * Shared HAVING clause for the three grouped queries above, so the table, the count
     * and the summary can never disagree about which students are in scope.
     *
     * The scope test sits in HAVING because it is about the aggregate — whether anything
     * of this student's is still written off — not about individual rows.
     *
     * @return array{0:string,1:array<string,mixed>}
     */
    private function totalsFilter(string $scope, string $query): array
    {
        $having = match ($scope) {
            'reversed' => 'HAVING live_rows = 0 AND reversed_rows > 0',
            'all'      => '',
            default    => 'HAVING live_rows > 0',
        };

        // The name/GR search filters rows, not aggregates, so it belongs in WHERE.
        // Putting it in HAVING would also reference s.name outside the GROUP BY, which
        // ONLY_FULL_GROUP_BY rejects.
        $where  = '';
        $params = [];
        if ($query !== '') {
            // Two placeholders, not one reused: prepares are not emulated on this connection.
            $where = 'WHERE (s.name LIKE :q1 OR s.gRNumber LIKE :q2)';
            $params[':q1'] = '%' . $query . '%';
            $params[':q2'] = '%' . $query . '%';
        }

        return [$where, $having, $params];
    }

    /** Recent write-offs across all students, for the review screen. */
    public function recent(int $limit = 200): array
    {
        $stmt = $this->db->prepare("
            SELECT b.*, s.gRNumber, s.name AS student_name, sub.name AS plan_name,
                   COALESCE(a.name, a.username) AS written_off_by_name,
                   COALESCE(r.name, r.username) AS reversed_by_name
              FROM student_bad_debt b
              JOIN student s ON s.idStudent = b.idStudent
              LEFT JOIN subscription sub ON sub.idSubscription = b.plan_id
              LEFT JOIN rs_admins a ON a.id = b.written_off_by
              LEFT JOIN rs_admins r ON r.id = b.reversed_by
             ORDER BY b.written_off_at DESC, b.id DESC
             LIMIT :lim
        ");
        $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}
