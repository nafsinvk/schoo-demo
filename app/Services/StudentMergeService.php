<?php

namespace App\Services;

use PDO;
use RuntimeException;

/**
 * Merges one student record into another.
 *
 * Everything that hangs off the retired record is repointed at the surviving one, in a
 * single transaction. The retired record is kept — never deleted — with flag = 0 and a
 * pointer to its successor, so the old GR number still resolves and no foreign key is
 * left dangling.
 *
 * plan() is the dry run. It answers "what would move, and what would go wrong" without
 * touching anything, and execute() refuses to run when the plan reports a blocker.
 */
class StudentMergeService
{
    /**
     * Every table keyed to a student, and how to repoint it.
     *
     * Ordered so the money moves before the things that reference it. student_credit is
     * included: an advance balance belongs to the child, not to the duplicate record.
     */
    private const MOVE = [
        'student_subscription'         => 'idStudent',
        'student_class'                => 'idStudent',
        'payment'                      => 'student_id',
        'payment_intent'               => 'student_id',
        'rs_receipts'                  => 'student_id',
        'student_misc_fees'            => 'idStudent',
        'student_credit'               => 'idStudent',
        'attendance'                   => 'idStudent',
        'class_material'               => 'idStudent',
        'termination_request'          => 'idStudent',
    ];

    /**
     * Tables whose unique key includes the student column.
     *
     * Repointing one of these can collide with a row the target already owns — the same
     * child in the same class in the same year, or marked present in the same class on the
     * same day — and the whole merge then dies on a duplicate-key error. The target's row
     * is the one to keep, so the redundant source rows are dropped first and counted.
     *
     * These are the only two: every other unique key in MOVE is either a surrogate id or
     * a value that cannot repeat across students (a payment reference, a receipt number).
     *
     * table => the columns of the unique key, student column first
     */
    private const UNIQUE_ON_STUDENT = [
        'student_class' => ['idStudent', 'idClasses', 'year'],
        'attendance'    => ['idStudent', 'idClass', 'attendance_date'],
    ];

    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    /**
     * What a merge would do. Read-only.
     *
     * @return array{
     *   source:array, target:array, moves:array<string,int>, total:int,
     *   blockers:array<int,string>, warnings:array<int,string>, collisions:array
     * }
     */
    public function plan(int $sourceId, int $targetId): array
    {
        $source = $this->student($sourceId);
        $target = $this->student($targetId);

        $blockers = [];
        $warnings = [];

        if (!$source || !$target) {
            $blockers[] = 'One of the two records does not exist.';
            return $this->emptyPlan($source, $target, $blockers);
        }
        if ($sourceId === $targetId) {
            $blockers[] = 'A record cannot be merged into itself.';
            return $this->emptyPlan($source, $target, $blockers);
        }
        if (!empty($source['merged_into'])) {
            $blockers[] = 'GR ' . $source['gRNumber'] . ' has already been merged into student #'
                        . $source['merged_into'] . '.';
        }
        if (!empty($target['merged_into'])) {
            $blockers[] = 'GR ' . $target['gRNumber'] . ' is itself a retired record; merge into the '
                        . 'record that absorbed it instead (#' . $target['merged_into'] . ').';
        }

        // Different parents is not fatal — a child can be re-registered under a second
        // parent record — but it is worth a second look before the histories are joined.
        if ((int)$source['idParents'] !== (int)$target['idParents']) {
            $warnings[] = 'The two records are linked to different parents (#' . $source['idParents']
                        . ' and #' . $target['idParents'] . '). The surviving record keeps its own parent.';
        }
        if (trim((string)$source['cpr']) !== '' && trim((string)$source['cpr']) !== trim((string)$target['cpr'])) {
            $warnings[] = 'The CPR numbers differ (' . $source['cpr'] . ' vs ' . $target['cpr']
                        . '). Confirm these really are the same child.';
        }

        $moves = [];
        $total = 0;
        foreach (self::MOVE as $table => $col) {
            $n = $this->countRows($table, $col, $sourceId);
            if ($n > 0) {
                $moves[$table] = $n;
                $total += $n;
            }
        }

        // The one thing a merge can genuinely break: both records holding a payment for
        // the same plan and month. Joining them would put two payments on one month,
        // which is exactly the duplicate the fee engine cannot represent.
        $collisions = $this->paymentCollisions($sourceId, $targetId);
        if ($collisions) {
            $blockers[] = count($collisions) . ' month(s) are paid on BOTH records. Resolve those '
                        . 'payments first — refund or void the surplus — then merge.';
        }

        // Subscriptions covering the same months on DIFFERENT plans. The fee engine bills
        // per (student, plan, month), so once one child holds both they are charged twice
        // for every month the two overlap — the merge appears to invent pending months.
        // Two subscriptions on the SAME plan are harmless: the engine already collapses
        // them into one charge, which is how the existing duplicate-plan rows behave.
        $overlaps = $this->subscriptionOverlaps($sourceId, $targetId);
        $billTwice = array_values(array_filter($overlaps, static fn($o) => $o['same_plan'] === 0));

        if ($billTwice) {
            $months = array_sum(array_column($billTwice, 'overlap_months'));
            $blockers[] = sprintf(
                '%d subscription(s) cover the same period on different plans, so merging would '
                . 'bill this child twice for about %d month(s). End or deactivate whichever '
                . 'subscription is wrong first, then merge.',
                count($billTwice),
                $months
            );
        }

        $sameplan = array_values(array_filter($overlaps, static fn($o) => $o['same_plan'] === 1));
        if ($sameplan) {
            $warnings[] = count($sameplan) . ' subscription(s) overlap on the same plan. That is '
                        . 'safe — the fee engine charges such months once — but the duplicate '
                        . 'rows are worth tidying afterwards.';
        }

        return [
            'source'     => $source,
            'target'     => $target,
            'moves'      => $moves,
            'total'      => $total,
            'blockers'   => $blockers,
            'warnings'   => $warnings,
            'collisions' => $collisions,
            'overlaps'   => $overlaps,
        ];
    }

    /**
     * Performs the merge.
     *
     * @param string $note free text recorded against the merge
     * @return array{moved:array<string,int>,total:int,merge_id:int}
     * @throws RuntimeException when the plan reports a blocker.
     */
    public function execute(int $sourceId, int $targetId, ?int $adminId, string $note = ''): array
    {
        // Re-planned inside the transaction, not trusted from the preview screen: the
        // data may have moved since the admin looked at it.
        $this->db->beginTransaction();

        try {
            $plan = $this->plan($sourceId, $targetId);

            if ($plan['blockers']) {
                throw new RuntimeException(implode(' ', $plan['blockers']));
            }

            $moved = [];

            // Clear the rows that would collide on a unique key before repointing anything.
            foreach (self::UNIQUE_ON_STUDENT as $table => $key) {
                $studentCol = $key[0];
                $rest = array_slice($key, 1);

                $on = implode(' AND ', array_map(
                    static fn(string $c) => "b.`$c` = a.`$c`",
                    $rest
                ));

                $dupes = $this->db->prepare("
                    DELETE a FROM `$table` a
                    JOIN `$table` b ON b.`$studentCol` = :target AND $on
                    WHERE a.`$studentCol` = :source
                ");
                $dupes->execute([':target' => $targetId, ':source' => $sourceId]);

                if ($dupes->rowCount() > 0) {
                    $moved[$table . '_duplicates_dropped'] = $dupes->rowCount();
                }
            }

            foreach (self::MOVE as $table => $col) {
                try {
                    $stmt = $this->db->prepare("UPDATE `$table` SET `$col` = :target WHERE `$col` = :source");
                    $stmt->execute([':target' => $targetId, ':source' => $sourceId]);
                } catch (\PDOException $e) {
                    // A table absent on this deployment is not a failure.
                    if (str_contains($e->getMessage(), 'Base table or view not found')) {
                        continue;
                    }
                    throw $e;
                }

                if ($stmt->rowCount() > 0) {
                    $moved[$table] = $stmt->rowCount();
                }
            }

            // Retire the source. Kept, not deleted: the old GR must keep resolving and
            // every foreign key pointing at this row must stay valid.
            $stmt = $this->db->prepare("
                UPDATE student
                   SET flag = 0, status = 0, merged_into = :target, merged_at = NOW(), update_date = NOW()
                 WHERE idStudent = :source
            ");
            $stmt->execute([':target' => $targetId, ':source' => $sourceId]);

            $stmt = $this->db->prepare("
                INSERT INTO student_merge (source_id, source_gr, target_id, target_gr, moved, note, performed_by, performed_at)
                VALUES (:sid, :sgr, :tid, :tgr, :moved, :note, :by, NOW())
            ");
            $stmt->execute([
                ':sid'   => $sourceId,
                ':sgr'   => (string)$plan['source']['gRNumber'],
                ':tid'   => $targetId,
                ':tgr'   => (string)$plan['target']['gRNumber'],
                ':moved' => json_encode($moved),
                ':note'  => mb_substr($note, 0, 255),
                ':by'    => $adminId ?: null,
            ]);
            $mergeId = (int)$this->db->lastInsertId();

            $this->db->commit();

            return ['moved' => $moved, 'total' => array_sum($moved), 'merge_id' => $mergeId];
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    /**
     * Live subscriptions on the two records whose periods overlap.
     *
     * same_plan = 1 means both are the same subscription type, which the fee engine
     * already collapses to a single monthly charge. same_plan = 0 means two different
     * plans covering the same months, and merging would bill the child for both.
     *
     * @return array<int,array>
     */
    public function subscriptionOverlaps(int $sourceId, int $targetId): array
    {
        $sql = "
            SELECT a.idStudentSubscription AS source_sub,
                   b.idStudentSubscription AS target_sub,
                   pa.name AS source_plan, pb.name AS target_plan,
                   a.commencingDate AS source_from, a.endDate AS source_to,
                   b.commencingDate AS target_from, b.endDate AS target_to,
                   (a.idSubscription = b.idSubscription) AS same_plan,
                   TIMESTAMPDIFF(
                       MONTH,
                       GREATEST(a.commencingDate, b.commencingDate),
                       LEAST(COALESCE(a.endDate, '9999-12-31'), COALESCE(b.endDate, '9999-12-31'))
                   ) + 1 AS overlap_months
            FROM student_subscription a
            JOIN student_subscription b ON b.idStudent = :target AND b.flag = 1
            JOIN subscription pa ON pa.idSubscription = a.idSubscription
            JOIN subscription pb ON pb.idSubscription = b.idSubscription
            WHERE a.idStudent = :source
              AND a.flag = 1
              AND a.commencingDate <= COALESCE(b.endDate, '9999-12-31')
              AND b.commencingDate <= COALESCE(a.endDate, '9999-12-31')
            ORDER BY same_plan ASC, a.commencingDate
        ";

        $stmt = $this->db->prepare($sql);
        $stmt->execute([':source' => $sourceId, ':target' => $targetId]);

        return array_map(static function (array $r): array {
            $r['same_plan'] = (int)$r['same_plan'];
            $r['overlap_months'] = max(0, (int)$r['overlap_months']);
            return $r;
        }, $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    /**
     * Months paid on both records for the same plan — the only true blocker.
     *
     * @return array<int,array>
     */
    public function paymentCollisions(int $sourceId, int $targetId): array
    {
        $sql = "
            SELECT a.plan_id, a.year, a.month,
                   a.paid AS source_paid, b.paid AS target_paid,
                   sub.name AS plan_name
            FROM (
                SELECT ss.idSubscription AS plan_id, p.year, p.month, ROUND(SUM(p.amount),3) AS paid
                  FROM payment p
                  JOIN student_subscription ss ON ss.idStudentSubscription = p.idStudentSubscription
                 WHERE ss.idStudent = :source AND p.flag = 1 AND p.type = 1
                   AND p.payment_type = 'subscription' AND p.month IS NOT NULL
                 GROUP BY ss.idSubscription, p.year, p.month
            ) a
            JOIN (
                SELECT ss.idSubscription AS plan_id, p.year, p.month, ROUND(SUM(p.amount),3) AS paid
                  FROM payment p
                  JOIN student_subscription ss ON ss.idStudentSubscription = p.idStudentSubscription
                 WHERE ss.idStudent = :target AND p.flag = 1 AND p.type = 1
                   AND p.payment_type = 'subscription' AND p.month IS NOT NULL
                 GROUP BY ss.idSubscription, p.year, p.month
            ) b ON b.plan_id = a.plan_id AND b.year = a.year AND b.month = a.month
            LEFT JOIN subscription sub ON sub.idSubscription = a.plan_id
            ORDER BY a.year, a.month
        ";

        $stmt = $this->db->prepare($sql);
        $stmt->execute([':source' => $sourceId, ':target' => $targetId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Follows a retired record to whatever absorbed it. Returns null if it is live. */
    public function resolveMerged(int $studentId): ?int
    {
        $seen = [];
        $current = $studentId;

        // A chain (A merged into B, B later merged into C) has to be walked, and the
        // guard stops a cycle from ever spinning.
        while (true) {
            $stmt = $this->db->prepare("SELECT merged_into FROM student WHERE idStudent = :id");
            $stmt->execute([':id' => $current]);
            $next = $stmt->fetchColumn();

            if (!$next || isset($seen[$next])) {
                break;
            }
            $seen[$next] = true;
            $current = (int)$next;
        }

        return $current === $studentId ? null : $current;
    }

    /** @return array<int,array> merges performed, newest first */
    public function history(int $limit = 50): array
    {
        $stmt = $this->db->prepare("
            SELECT m.*, COALESCE(a.name, a.username) AS performed_by_name
            FROM student_merge m
            LEFT JOIN rs_admins a ON a.id = m.performed_by
            ORDER BY m.id DESC LIMIT :lim
        ");
        $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // ----------------------------------------------------------------- helpers

    private function student(int $id): ?array
    {
        $stmt = $this->db->prepare("
            SELECT s.*, p.name AS parent_name, p.phone AS parent_phone
            FROM student s
            LEFT JOIN parents p ON p.idParents = s.idParents
            WHERE s.idStudent = :id
        ");
        $stmt->execute([':id' => $id]);

        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    private function countRows(string $table, string $col, int $id): int
    {
        try {
            $stmt = $this->db->prepare("SELECT COUNT(*) FROM `$table` WHERE `$col` = :id");
            $stmt->execute([':id' => $id]);

            return (int)$stmt->fetchColumn();
        } catch (\Throwable $e) {
            return 0;   // table absent on this deployment
        }
    }

    private function emptyPlan(?array $source, ?array $target, array $blockers): array
    {
        return [
            'source' => $source ?? [], 'target' => $target ?? [],
            'moves' => [], 'total' => 0,
            'blockers' => $blockers, 'warnings' => [], 'collisions' => [],
        ];
    }
}
