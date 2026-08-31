<?php

namespace App\Services;

use App\Models\BadDebt;
use PDO;
use RuntimeException;

/**
 * Writing off receivables the centre no longer expects to collect.
 *
 * The admin picks a cut-off month; everything the student owes up to and including it is
 * written off. That granularity matters: 118 of the 470 students with arrears owe both
 * old money and current money, and a per-student flag would have hidden the debt still
 * worth chasing along with the rest.
 *
 * Nothing here moves money. No payment is created, no flag is flipped — the charges stay
 * exactly where they are, and the ledger records that we have stopped counting on them.
 */
class BadDebtService
{
    private PDO $db;
    private BadDebt $ledger;
    private PendingService $pending;

    public function __construct(PDO $db)
    {
        $this->db = $db;
        $this->ledger = new BadDebt($db);
        $this->pending = new PendingService($db);
    }

    public function ledger(): BadDebt
    {
        return $this->ledger;
    }

    /**
     * What writing off up to a month would cover. Read-only.
     *
     * @param string|null $upTo 'YYYY-MM'; null means everything currently owed.
     * @return array{months:array,misc:array,total:float,count:int}
     */
    public function preview(int $studentId, ?string $upTo): array
    {
        $cut = self::cutoff($upTo);

        // Everything owed, written-off rows included, so a second pass over the same
        // student does not silently re-list what is already off the books.
        $rows = $this->pending->getStudentPendingFees($studentId, false, ['bad_debt' => BadDebt::ALL]);
        $already = [];
        foreach ($this->ledger->forStudent($studentId) as $b) {
            if ($b['month'] !== null) {
                $already[$b['plan_id'] . ':' . $b['year'] . ':' . $b['month']] = true;
            }
        }

        $months = [];
        $total = 0.0;
        foreach ($rows as $r) {
            $key = ($r['plan_id'] ?? '') . ':' . $r['year'] . ':' . $r['month_num'];
            if (isset($already[$key])) {
                continue;
            }
            if ($cut !== null && ((int)$r['year'] * 100 + (int)$r['month_num']) > $cut) {
                continue;
            }

            $months[] = $r;
            $total += (float)$r['fee_amount'];
        }

        // One-off charges are dated by their due date rather than a billing month.
        $misc = [];
        $stmt = $this->db->prepare("
            SELECT smf.idStudentMiscFee, smf.amount, smf.due_date, mf.name
              FROM student_misc_fees smf
              JOIN miscellaneous_fees mf ON mf.idMiscFee = smf.idMiscFee
             WHERE smf.idStudent = :s
               AND smf.payment_id IS NULL
               AND NOT EXISTS (SELECT 1 FROM student_bad_debt b
                                WHERE b.idStudentMiscFee = smf.idStudentMiscFee AND b.reversed_at IS NULL)
        ");
        $stmt->execute([':s' => $studentId]);

        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $m) {
            if ($cut !== null && (int)date('Ym', strtotime((string)$m['due_date'])) > $cut) {
                continue;
            }
            $misc[] = $m;
            $total += (float)$m['amount'];
        }

        return [
            'months' => $months,
            'misc'   => $misc,
            'total'  => round($total, 3),
            'count'  => count($months) + count($misc),
        ];
    }

    /**
     * Writes off everything owed up to the cut-off.
     *
     * @return array{written:int,total:float}
     */
    public function writeOff(int $studentId, ?string $upTo, string $reason, ?int $adminId): array
    {
        if (trim($reason) === '') {
            throw new RuntimeException('A reason is required to write off a debt.');
        }

        $this->db->beginTransaction();
        try {
            // Re-previewed inside the transaction: the balance may have moved since the
            // admin looked at it, and the amounts recorded must be the ones written off.
            $plan = $this->preview($studentId, $upTo);

            if ($plan['count'] === 0) {
                throw new RuntimeException('There is nothing left to write off for this student in that period.');
            }

            foreach ($plan['months'] as $m) {
                $this->ledger->writeOffMonth(
                    $studentId,
                    (int)$m['plan_id'],
                    (int)$m['year'],
                    (int)$m['month_num'],
                    (float)$m['fee_amount'],
                    $reason,
                    $adminId
                );
            }

            foreach ($plan['misc'] as $m) {
                $this->ledger->writeOffMiscFee(
                    $studentId,
                    (int)$m['idStudentMiscFee'],
                    (float)$m['amount'],
                    $reason,
                    $adminId
                );
            }

            $this->db->commit();

            return ['written' => $plan['count'], 'total' => $plan['total']];
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    /**
     * Puts written-off debt back on the books.
     *
     * @return int rows restored
     */
    public function reverse(int $studentId, ?string $upTo, string $reason, ?int $adminId): int
    {
        if (trim($reason) === '') {
            throw new RuntimeException('A reason is required to reverse a write-off.');
        }

        $cut = self::cutoff($upTo);
        $year = $cut !== null ? intdiv($cut, 100) : null;
        $month = $cut !== null ? $cut % 100 : null;

        return $this->ledger->reverse($studentId, $year, $month, (int)$adminId, $reason);
    }

    /**
     * A payment has landed against a month that was written off, so it was collectable
     * after all. Restoring it keeps the ledger honest rather than leaving a paid month
     * sitting in the write-off book.
     */
    public function restoreIfPaid(int $studentId, int $planId, int $year, int $month): void
    {
        $this->ledger->reverseMonth(
            $studentId, $planId, $year, $month,
            'Automatically restored — payment received after write-off'
        );
    }

    /** 'YYYY-MM' as the integer YYYYMM the queries compare against, or null. */
    private static function cutoff(?string $upTo): ?int
    {
        $upTo = trim((string)$upTo);
        if ($upTo === '' || !preg_match('/^(\d{4})-(\d{2})$/', $upTo, $m)) {
            return null;
        }

        return (int)$m[1] * 100 + (int)$m[2];
    }
}
