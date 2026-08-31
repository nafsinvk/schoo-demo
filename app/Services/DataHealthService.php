<?php

namespace App\Services;

use PDO;

/**
 * The money-side data-health reports.
 *
 * All read-only. They surface money that looks wrong rather than correcting it — every
 * row here is real collected cash, and deciding what to do with it is the office's call,
 * not a script's.
 */
class DataHealthService
{
    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    /**
     * Subscription months carrying more than one payment.
     *
     * Ordered by how close together the payments landed: two rows seconds apart are a
     * double-click or a replayed gateway callback, two months apart is usually a genuine
     * second payment against the same month.
     *
     * @return array<int,array>
     */
    public function duplicatePayments(): array
    {
        $sql = "
            SELECT
                p.idStudentSubscription,
                s.idStudent,
                s.gRNumber,
                s.name          AS student_name,
                par.name        AS parent_name,
                par.phone       AS parent_phone,
                p.year,
                p.month,
                COUNT(*)        AS payments,
                ROUND(SUM(p.amount), 3) AS total_collected,
                COALESCE(ss.fee_snapshot, sub.fee) AS expected_fee,
                ROUND(SUM(p.amount) - COALESCE(ss.fee_snapshot, sub.fee), 3) AS overpaid_by,
                GROUP_CONCAT(p.idPayment ORDER BY p.idPayment) AS payment_ids,
                GROUP_CONCAT(CONCAT(p.method, ' ', p.amount) ORDER BY p.idPayment SEPARATOR ' | ') AS breakdown,
                MIN(p.creation_date) AS first_seen,
                MAX(p.creation_date) AS last_seen,
                TIMESTAMPDIFF(SECOND, MIN(p.creation_date), MAX(p.creation_date)) AS seconds_apart
            FROM payment p
            JOIN student_subscription ss ON ss.idStudentSubscription = p.idStudentSubscription
            JOIN subscription sub        ON sub.idSubscription = ss.idSubscription
            LEFT JOIN student s          ON s.idStudent = ss.idStudent
            LEFT JOIN parents par        ON par.idParents = s.idParents
            WHERE p.payment_type = 'subscription'
              AND p.flag = 1
              AND p.type = 1
              AND p.idStudentSubscription > 0
            GROUP BY p.idStudentSubscription, p.year, p.month, s.idStudent, s.gRNumber,
                     s.name, par.name, par.phone, ss.fee_snapshot, sub.fee
            HAVING COUNT(*) > 1
            ORDER BY seconds_apart ASC, last_seen DESC
        ";

        return $this->db->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Subscription months where what was collected does not match the fee.
     *
     * A month clears as soon as any payment exists against it, so these shortfalls never
     * show up in a pending total. Note that months predating the fee snapshot compare
     * against the plan's price as it stands now, so a plan whose price changed can look
     * short when nothing was underpaid — read this as a list to investigate, not a debt.
     *
     * @param bool $overpaid true lists money collected above the fee instead.
     * @return array<int,array>
     */
    public function paymentShortfalls(bool $overpaid = false): array
    {
        $comparison = $overpaid
            ? 'collected > expected + 0.001'
            : 'collected < expected - 0.001';

        $sql = "
            SELECT * FROM (
                SELECT
                    p.idStudentSubscription,
                    s.idStudent,
                    s.gRNumber,
                    s.name    AS student_name,
                    par.phone AS parent_phone,
                    p.year,
                    p.month,
                    sub.name  AS plan_name,
                    COALESCE(ss.fee_snapshot, sub.fee) AS expected,
                    ROUND(SUM(p.amount), 3)            AS collected,
                    COUNT(*)  AS payments,
                    GROUP_CONCAT(p.idPayment ORDER BY p.idPayment) AS payment_ids,
                    MAX(p.creation_date) AS last_payment
                FROM payment p
                JOIN student_subscription ss ON ss.idStudentSubscription = p.idStudentSubscription
                JOIN subscription sub        ON sub.idSubscription = ss.idSubscription
                LEFT JOIN student s          ON s.idStudent = ss.idStudent
                LEFT JOIN parents par        ON par.idParents = s.idParents
                WHERE p.payment_type = 'subscription'
                  AND p.flag = 1
                  AND p.type = 1
                GROUP BY p.idStudentSubscription, p.year, p.month, s.idStudent, s.gRNumber,
                         s.name, par.phone, sub.name, ss.fee_snapshot, sub.fee
            ) t
            WHERE {$comparison}
            ORDER BY ABS(collected - expected) DESC, last_payment DESC
        ";

        return $this->db->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Headline counts for the landing page, so the three reports can be triaged. */
    public function headline(): array
    {
        $dupPayments = $this->duplicatePayments();
        $under = $this->paymentShortfalls(false);
        $over  = $this->paymentShortfalls(true);

        return [
            'duplicate_payment_groups' => count($dupPayments),
            'duplicate_payment_value'  => round(array_sum(array_map(
                static fn($r) => max(0, (float)$r['overpaid_by']), $dupPayments)), 3),
            'underpaid_months'         => count($under),
            'underpaid_value'          => round(array_sum(array_map(
                static fn($r) => (float)$r['expected'] - (float)$r['collected'], $under)), 3),
            'overpaid_months'          => count($over),
            'overpaid_value'           => round(array_sum(array_map(
                static fn($r) => (float)$r['collected'] - (float)$r['expected'], $over)), 3),
        ];
    }
}
