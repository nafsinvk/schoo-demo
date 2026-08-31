<?php

namespace App\Services;

use App\Models\CashDayClosure;
use PDO;
use RuntimeException;

/**
 * The daily cash drawer: what cash came in on a given day, and whether that day has
 * been counted and closed.
 *
 * The day a payment belongs to is DATE(payment.creation_date) — when the money was
 * entered into the system. payment.transaction_date is not used: it is NULL on the
 * overwhelming majority of cash rows and, where set, usually records the fee period
 * rather than the day the cash was taken.
 */
class CashReportService
{
    /** The only method this section governs. */
    public const METHOD = 'cash';

    private PDO $db;
    private CashDayClosure $closures;

    public function __construct(PDO $db)
    {
        $this->db = $db;
        $this->closures = new CashDayClosure($db);
    }

    public function closures(): CashDayClosure
    {
        return $this->closures;
    }

    /** Today, as the application reckons it. The lock is a calendar-day lock. */
    public static function today(): string
    {
        return date('Y-m-d');
    }

    /** True when cash may no longer be recorded against $date. Defaults to today. */
    public function isDayClosed(?string $date = null): bool
    {
        return $this->closures->isClosed($date ?? self::today());
    }

    /**
     * Every cash payment taken on one day, oldest first, with the student and the
     * person who recorded it resolved across all three ways a payment links to a
     * student.
     *
     * @return array<int,array>
     */
    public function getDayPayments(string $date): array
    {
        $sql = "
            SELECT
                p.idPayment,
                p.creation_date,
                p.amount,
                p.payment_reference,
                p.payment_type,
                p.month,
                p.year,
                COALESCE(s_sub.gRNumber, s_misc.gRNumber, s_direct.gRNumber) AS gRNumber,
                COALESCE(s_sub.name, s_misc.name, s_direct.name)             AS student_name,
                pr.name                                                      AS parent_name,
                sub.name                                                     AS subscription_name,
                mf.name                                                      AS misc_fee_name,
                p.misc_fee_description,
                COALESCE(a.name, a.username)                                 AS recorded_by
            FROM payment p
            LEFT JOIN student_subscription ss ON p.idStudentSubscription = ss.idStudentSubscription
            LEFT JOIN student s_sub           ON ss.idStudent = s_sub.idStudent
            LEFT JOIN subscription sub        ON ss.idSubscription = sub.idSubscription
            LEFT JOIN student_misc_fees smf   ON p.idStudentMiscFee = smf.idStudentMiscFee
            LEFT JOIN student s_misc          ON smf.idStudent = s_misc.idStudent
            LEFT JOIN miscellaneous_fees mf   ON smf.idMiscFee = mf.idMiscFee
            LEFT JOIN student s_direct        ON p.student_id = s_direct.idStudent
            LEFT JOIN parents pr              ON pr.idParents = COALESCE(s_sub.idParents, s_misc.idParents, s_direct.idParents)
            LEFT JOIN rs_admins a             ON a.id = p.admin_id
            WHERE p.method = :method
              AND DATE(p.creation_date) = :d
            ORDER BY p.creation_date ASC, p.idPayment ASC
        ";

        $stmt = $this->db->prepare($sql);
        $stmt->execute([':method' => self::METHOD, ':d' => $date]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // A line saying 15.000 when 20.000 crossed the counter is not a cash sheet, so
        // each row carries what it sent to, or took from, the advance account.
        $credit = $this->creditByPayment($date);
        foreach ($rows as $i => $r) {
            $m = $credit[(int)$r['idPayment']] ?? ['advance_taken' => 0.0, 'credit_used' => 0.0];
            $rows[$i]['advance_taken'] = $m['advance_taken'];
            $rows[$i]['credit_used']   = $m['credit_used'];
            $rows[$i]['cash_in']       = round((float)$r['amount'] + $m['advance_taken'] - $m['credit_used'], 3);
        }

        return $rows;
    }

    /**
     * Headline figures for a day, read straight from the table rather than summed in
     * PHP so the banner and the report can never disagree with each other.
     *
     * @return array{count:int,total:float,students:int,max_payment_id:int|null,first_at:?string,last_at:?string}
     */
    public function getDayTotals(string $date): array
    {
        $sql = "
            SELECT
                COUNT(*)                                                        AS cnt,
                COALESCE(SUM(p.amount), 0)                                      AS total,
                COUNT(DISTINCT COALESCE(p.student_id, ss.idStudent, smf.idStudent)) AS students,
                MAX(p.idPayment)                                                AS max_id,
                MIN(p.creation_date)                                            AS first_at,
                MAX(p.creation_date)                                            AS last_at
            FROM payment p
            LEFT JOIN student_subscription ss ON p.idStudentSubscription = ss.idStudentSubscription
            LEFT JOIN student_misc_fees smf   ON p.idStudentMiscFee = smf.idStudentMiscFee
            WHERE p.method = :method
              AND DATE(p.creation_date) = :d
        ";

        $stmt = $this->db->prepare($sql);
        $stmt->execute([':method' => self::METHOD, ':d' => $date]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

        $paymentsTotal = (float)($row['total'] ?? 0);
        $credit        = $this->creditMovements($date);

        return [
            'count'          => (int)($row['cnt'] ?? 0),
            // What the payment rows add up to. Not the same as the cash in the drawer:
            // see the reconciliation below.
            'payments_total' => $paymentsTotal,
            'advance_taken'  => $credit['advance_taken'],
            'credit_used'    => $credit['credit_used'],
            // The figure the drawer must match at close of day.
            'total'          => round($paymentsTotal + $credit['advance_taken'] - $credit['credit_used'], 3),
            'students'       => (int)($row['students'] ?? 0),
            'max_payment_id' => isset($row['max_id']) ? (int)$row['max_id'] : null,
            'first_at'       => $row['first_at'] ?? null,
            'last_at'        => $row['last_at'] ?? null,
        ];
    }

    /**
     * Cash that moved through the advance-credit account today.
     *
     * The payment table records what each charge was settled for, which is not the same
     * as what crossed the counter. A parent handing over 20 against a 15 charge leaves
     * one payment row of 15 and puts 5 on account, so the drawer holds 5 more than the
     * rows say. A parent spending 5 of that credit later leaves a payment row of 15
     * while only 10 in notes changed hands, so the drawer holds 5 less.
     *
     * Both are read back from the credit ledger and anchored to the payment they were
     * created with, so only movements belonging to this day's cash are counted.
     * Hand-made adjustments carry no payment and are correctly ignored — they correct
     * a balance, they do not move money through the till.
     *
     * @return array{advance_taken:float,credit_used:float}
     */
    private function creditMovements(string $date): array
    {
        $sql = "
            SELECT
                COALESCE(SUM(CASE WHEN c.entry_type = 'advance' THEN c.amount ELSE 0 END), 0)  AS advance_taken,
                COALESCE(-SUM(CASE WHEN c.entry_type = 'applied' THEN c.amount ELSE 0 END), 0) AS credit_used
            FROM student_credit c
            JOIN payment p ON p.idPayment = c.idPayment
            WHERE p.method = :method AND DATE(p.creation_date) = :d
        ";

        $stmt = $this->db->prepare($sql);
        $stmt->execute([':method' => self::METHOD, ':d' => $date]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

        return [
            'advance_taken' => round((float)($row['advance_taken'] ?? 0), 3),
            'credit_used'   => round((float)($row['credit_used'] ?? 0), 3),
        ];
    }

    /**
     * The same movements, per payment, so each line on the sheet can explain itself.
     *
     * @return array<int,array{advance_taken:float,credit_used:float}>
     */
    private function creditByPayment(string $date): array
    {
        $sql = "
            SELECT c.idPayment,
                   COALESCE(SUM(CASE WHEN c.entry_type = 'advance' THEN c.amount ELSE 0 END), 0)  AS advance_taken,
                   COALESCE(-SUM(CASE WHEN c.entry_type = 'applied' THEN c.amount ELSE 0 END), 0) AS credit_used
            FROM student_credit c
            JOIN payment p ON p.idPayment = c.idPayment
            WHERE p.method = :method AND DATE(p.creation_date) = :d
            GROUP BY c.idPayment
        ";

        $stmt = $this->db->prepare($sql);
        $stmt->execute([':method' => self::METHOD, ':d' => $date]);

        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $out[(int)$r['idPayment']] = [
                'advance_taken' => round((float)$r['advance_taken'], 3),
                'credit_used'   => round((float)$r['credit_used'], 3),
            ];
        }

        return $out;
    }

    /**
     * A breakdown of what the cash was collected for, so the sheet says more than one
     * number.
     *
     * @return array<int,array{label:string,count:int,total:float}>
     */
    public function getDayBreakdown(string $date): array
    {
        $sql = "
            SELECT p.payment_type AS label, COUNT(*) AS cnt, COALESCE(SUM(p.amount), 0) AS total
            FROM payment p
            WHERE p.method = :method AND DATE(p.creation_date) = :d
            GROUP BY p.payment_type
            ORDER BY total DESC
        ";

        $stmt = $this->db->prepare($sql);
        $stmt->execute([':method' => self::METHOD, ':d' => $date]);

        $labels = ['subscription' => 'Subscription fees', 'misc_fee' => 'Other charges', 'book_sale' => 'Book sales'];

        $out = array_map(static function (array $r) use ($labels): array {
            return [
                'label' => $labels[$r['label']] ?? ucfirst(str_replace('_', ' ', (string)$r['label'])),
                'count' => (int)$r['cnt'],
                'total' => (float)$r['total'],
            ];
        }, $stmt->fetchAll(PDO::FETCH_ASSOC));

        // The breakdown has to add up to the drawer, so the two credit movements appear
        // as lines of their own rather than being folded silently into the charges.
        $credit = $this->creditMovements($date);
        if ($credit['advance_taken'] > 0.0005) {
            $out[] = ['label' => 'Advance credit taken', 'count' => 0, 'total' => $credit['advance_taken']];
        }
        if ($credit['credit_used'] > 0.0005) {
            $out[] = ['label' => 'Paid from advance credit (no cash)', 'count' => 0, 'total' => -$credit['credit_used']];
        }

        return $out;
    }

    /**
     * Closes a day.
     *
     * Only today can be closed. A past day needs no lock — creation_date is always
     * NOW() at insert, so no new cash can ever land on a day that has already gone by
     * — and a future day has nothing to count.
     *
     * @return array{ok:bool,reason:?string,totals:array} ok=false leaves the day untouched.
     */
    public function closeDay(string $date, int $adminId): array
    {
        if ($date !== self::today()) {
            return ['ok' => false, 'reason' => 'only_today', 'totals' => []];
        }

        if ($adminId <= 0) {
            throw new RuntimeException('Closing the cash day requires a signed-in administrator.');
        }

        // Take the snapshot and write the lock in one transaction so a payment landing
        // mid-close is either counted in the totals or rejected by the lock, never lost
        // between the two.
        $this->db->beginTransaction();
        try {
            $totals = $this->getDayTotals($date);

            $ok = $this->closures->close(
                $date,
                $adminId,
                $totals['count'],
                $totals['total'],
                $totals['max_payment_id']
            );

            if (!$ok) {
                $this->db->rollBack();
                return ['ok' => false, 'reason' => 'already_closed', 'totals' => $totals];
            }

            $this->db->commit();
            return ['ok' => true, 'reason' => null, 'totals' => $totals];
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    /**
     * Lifts the lock on a day. The caller is responsible for checking privilege.
     *
     * @return bool False when the day was not closed.
     */
    public function reopenDay(string $date, int $adminId, string $reason): bool
    {
        return $this->closures->reopen($date, $adminId, $reason);
    }

    /**
     * Everything one page or one PDF needs about a day.
     *
     * @return array{date:string,payments:array,totals:array,breakdown:array,closure:?array,is_closed:bool}
     */
    public function getDayReport(string $date): array
    {
        $closure = $this->closures->find($date);

        return [
            'date'      => $date,
            'payments'  => $this->getDayPayments($date),
            'totals'    => $this->getDayTotals($date),
            'breakdown' => $this->getDayBreakdown($date),
            'closure'   => $closure,
            'is_closed' => $closure !== null && $closure['reopened_at'] === null,
        ];
    }

    /**
     * The last $days calendar days with their cash totals and closure state, for the
     * at-a-glance panel. Days with no cash at all are included so a missed close is
     * visible rather than absent.
     *
     * @return array<int,array{date:string,count:int,total:float,is_closed:bool,closed_by_name:?string}>
     */
    public function getRecentDays(int $days = 14): array
    {
        $out = [];
        $cursor = new \DateTimeImmutable(self::today());

        for ($i = 0; $i < $days; $i++) {
            $d = $cursor->modify("-$i days")->format('Y-m-d');
            $totals = $this->getDayTotals($d);
            $closure = $this->closures->find($d);

            $out[] = [
                'date'           => $d,
                'count'          => $totals['count'],
                'total'          => $totals['total'],
                'is_closed'      => $closure !== null && $closure['reopened_at'] === null,
                'was_reopened'   => $closure !== null && $closure['reopened_at'] !== null,
                'closed_by_name' => $closure['closed_by_name'] ?? null,
            ];
        }

        return $out;
    }
}
