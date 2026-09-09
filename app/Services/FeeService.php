<?php

namespace App\Services;

use App\Models\Student;
use App\Models\Payment;
use App\Core\Session;
use App\Models\Admin;
use App\Models\Subscription; // Needed if FeeService interacts with Admin
use PDO; // Needed for PDO connection
use App\Models\MiscellaneousFeeModel;
use App\Models\StudentMiscFeeModel;
use App\Models\GatewayTransactionModel;

use App\Models\ClassModel;

class FeeService
{
    private Student $studentModel;
    private Payment $paymentModel;
    private EmailService $emailService;
    public PdfService $pdfService;
    private PDO $db; // For potential direct DB access if needed by sub-methods
    private Subscription $subscriptionModel; // Add Subscription model
    private ClassModel $classModel;
    private GatewayTransactionModel $gatewayLogModel;

    /**
     * How the last collection was split up, for the receipt and the flash message.
     * Null until processAdminPayment() has run.
     */
    private ?array $lastAllocation = null;

    // Inject dependencies
    public function __construct(Student $studentModel, Payment $paymentModel, EmailService $emailService, PdfService $pdfService, PDO $db, Subscription $subscriptionModel, ClassModel $classModel)
    {
        $this->studentModel = $studentModel;
        $this->paymentModel = $paymentModel;
        $this->emailService = $emailService;
        $this->pdfService = $pdfService;
        $this->db = $db;
        $this->subscriptionModel = $subscriptionModel;
        $this->classModel = $classModel;
    }

    public function searchStudentByGR(string $grNumber): ?array
    {
        return $this->studentModel->findByGRNumber($grNumber);
    }
public function searchStudentsByNameOrContact(string $query): array
{
    // Delegate to the Student model's search method
    return $this->studentModel->searchStudentsByNameOrContact($query);
}
    /**
     * Get student pending fees
     * @param int $studentId
     * @param bool $includeFuture If true, includes advance/future fees for admin collection
     * @return array
     */
    /**
     * @param array $filters accepts 'bad_debt' => exclude|only|all.
     */
    public function getStudentPendingFees(int $studentId, bool $includeFuture = true, array $filters = []): array
    {
        // Admin fee collection should include future fees by default
        return $this->studentModel->getStudentPendingFees($studentId, $includeFuture, $filters);
    }

    /**
     * Get all students with active subscriptions
     * @param int|null $subscriptionId Filter by subscription type
     * @param int|null $classId Filter by class
     * @param int|null $courseId Filter by course
     * @param string $search Search by student name, GR, parent name/phone
     * @return array
     */
    /**
     * @param string|null $activeFrom Y-m-d. With $activeTo, lists students whose
     *                                subscription overlapped that window rather than
     *                                only those active today.
     * @param string|null $activeTo   Y-m-d.
     */
    /**
     * @param string|null $transport with | without | mismatch | null for everyone.
     *                               'mismatch' lists students whose transport marker
     *                               disagrees with the plan they are actually billed on,
     *                               which is how the office keeps the two in step.
     */
    public function getActiveStudents(
        ?int $subscriptionId = null,
        ?int $classId = null,
        ?int $courseId = null,
        string $search = '',
        ?string $endDateStatus = null,
        ?string $activeFrom = null,
        ?string $activeTo = null,
        ?string $transport = null
    ): array
    {
        $hasRange = $activeFrom !== null || $activeTo !== null;

        // With no range the behaviour is exactly as before: subscriptions that have not
        // ended. With a range, a student counts if their subscription overlapped it at
        // any point. The class join follows the same window so filtering by class still
        // works when looking at a past period.
        if ($hasRange) {
            $from = $activeFrom ?? '1000-01-01';
            $to   = $activeTo   ?? '9999-12-31';

            $classJoinCondition = "(sc.endDate IS NULL OR sc.endDate >= :class_from)
                                   AND (sc.commencingDate IS NULL OR sc.commencingDate <= :class_to)";
            // Same test, on the alias used by the fallback guard below. Native prepared
            // statements reject a reused named parameter, so it needs its own.
            $linkedClassExists  = "(scl.endDate IS NULL OR scl.endDate >= :guard_from)
                                   AND (scl.commencingDate IS NULL OR scl.commencingDate <= :guard_to)";
            $subscriptionWindow = "ss.commencingDate <= :sub_to
                                   AND (ss.endDate IS NULL OR ss.endDate >= :sub_from)";
        } else {
            $classJoinCondition = "(sc.endDate IS NULL OR sc.endDate >= CURDATE())";
            $linkedClassExists  = "(scl.endDate IS NULL OR scl.endDate >= CURDATE())";
            $subscriptionWindow = "(ss.endDate IS NULL OR ss.endDate >= CURDATE())";
        }

        $query = "
            SELECT DISTINCT
                s.idStudent,
                s.gRNumber AS gr_number,
                s.name AS student_name,
                p.name AS parent_name,
                p.phone AS parent_phone,
                sub.name AS subscription_name,
                sub.idSubscription,
                c.name AS class_name,
                course.name AS course_name,
                s.bus_stop,
                s.transport AS uses_transport,
                sub.has_transport AS plan_has_transport,
                ss.idStudentSubscription,
                ss.commencingDate AS subscription_start_date,
                ss.endDate AS subscription_end_date
            FROM student s
            INNER JOIN student_subscription ss ON s.idStudent = ss.idStudent
            INNER JOIN subscription sub ON ss.idSubscription = sub.idSubscription
            LEFT JOIN parents p ON s.idParents = p.idParents
            -- Tie the class to the SUBSCRIPTION being listed, not merely to the student.
            -- Joining on idStudent alone made no difference for today's roster, but over a
            -- past window it matched any class the student was ever in, over-reporting a
            -- class by roughly double. 347 legacy class rows have no subscription link at
            -- all, so those fall back to the student to keep their class name visible.
            LEFT JOIN student_class sc ON (
                    sc.idStudentSubscription = ss.idStudentSubscription
                    -- The fallback exists only to keep the 347 legacy class rows that
                    -- carry no subscription link visible. It must not fire when a real
                    -- link is present: a student with both got two rows naming two
                    -- different classes for one subscription, and the export inherited it.
                 OR (sc.idStudentSubscription IS NULL AND sc.idStudent = s.idStudent
                     AND NOT EXISTS (
                         SELECT 1 FROM student_class scl
                          WHERE scl.idStudentSubscription = ss.idStudentSubscription
                            AND {$linkedClassExists}
                     ))
                )
                AND {$classJoinCondition}
            LEFT JOIN classes c ON sc.idClasses = c.idClasses
            LEFT JOIN course ON c.idCourse = course.idCourse
            WHERE ss.flag = 1
              AND {$subscriptionWindow}
        ";

        $params = [];

        if ($hasRange) {
            // Each placeholder is used exactly once — native prepared statements reject
            // a reused named parameter.
            $params[':class_from'] = $from;
            $params[':class_to']   = $to;
            $params[':guard_from'] = $from;
            $params[':guard_to']   = $to;
            $params[':sub_from']   = $from;
            $params[':sub_to']     = $to;
        }

        // Apply filters
        if ($subscriptionId) {
            $query .= " AND sub.idSubscription = :subscription_id";
            $params[':subscription_id'] = $subscriptionId;
        }

        if ($classId) {
            $query .= " AND c.idClasses = :class_id";
            $params[':class_id'] = $classId;
        }

        if ($courseId) {
            $query .= " AND c.idCourse = :course_id";
            $params[':course_id'] = $courseId;
        }

        // Transport. The marker on the student is what the office maintains; the plan's
        // has_transport is what the family is billed for. They are kept in step by the
        // backfill in migrations/2026-08-23_transport_marker_backfill.sql, and 'mismatch'
        // exists so anyone can see when they have drifted apart again.
        if ($transport === 'with') {
            $query .= " AND s.transport = 1";
        } elseif ($transport === 'without') {
            $query .= " AND COALESCE(s.transport, 0) = 0";
        } elseif ($transport === 'mismatch') {
            $query .= " AND COALESCE(s.transport, 0) <> sub.has_transport";
        }

        if (!empty($search)) {
            // Each occurrence needs its own placeholder: Database.php disables emulated
            // prepares, and native prepared statements reject a reused named parameter.
            $query .= " AND (
                s.name LIKE :search_name
                OR s.gRNumber LIKE :search_gr
                OR p.name LIKE :search_parent
                OR p.phone LIKE :search_phone
            )";
            $term = '%' . $search . '%';
            $params[':search_name']   = $term;
            $params[':search_gr']     = $term;
            $params[':search_parent'] = $term;
            $params[':search_phone']  = $term;
        }

        // End date status filter.
        // The zero-date comparisons that used to be here ('0000-00-00') are a MariaDB
        // legacy: MySQL rejects them outright with "Incorrect DATETIME value", which
        // made both of these options fail with a fatal error. There are no zero dates
        // left in the data, so a plain NULL test is both correct and portable.
        if ($endDateStatus === 'no_end_date') {
            $query .= " AND ss.endDate IS NULL";
        } elseif ($endDateStatus === 'has_end_date') {
            $query .= " AND ss.endDate IS NOT NULL";
        } elseif ($endDateStatus === 'multiple_subs') {
            // Detect subscriptions whose periods OVERLAP, not merely two that happen to
            // be current today. The old test missed every real case: in all six students
            // carrying duplicate subscriptions, at least one duplicate had already
            // expired, so none of them ever appeared here to be merged — while the
            // overlapping months were still being billed twice.
            $query .= " AND s.idStudent IN (
                SELECT a.idStudent
                FROM student_subscription a
                JOIN student_subscription b
                  ON a.idStudent = b.idStudent
                 AND a.idStudentSubscription < b.idStudentSubscription
                 AND a.flag = 1 AND b.flag = 1
                 AND a.commencingDate <= COALESCE(b.endDate, '9999-12-31')
                 AND COALESCE(a.endDate, '9999-12-31') >= b.commencingDate
            )";
        }

        $query .= " ORDER BY s.name ASC";

        $stmt = $this->db->prepare($query);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // app/Services/FeeService.php

/**
 * Processes a manual payment for one or more fees.
 * Creates a separate payment record for each fee.
 *
 * @param int $studentId
 * @param array $feesToPay
 * @param string $paymentMethod
 * @param string|null $paymentReference
 * @return array|null An array of all newly created payment IDs, or null on failure.
 */
    /**
     * Works out where a sum of money goes.
     *
     * Charges are settled strictly in the order given — oldest first, as the pending
     * list produces them — so money always clears the longest-standing debt before it
     * touches anything newer.
     *
     * A subscription month may be settled in part; whatever is short stays owed. A
     * miscellaneous charge or a book sale is all-or-nothing, because there is nowhere
     * sensible to record half a charge, so allocation stops when one cannot be met in
     * full and the rest of the money becomes advance credit.
     *
     * @param array $feesToPay in the order they should be settled
     * @param float $funds     cash received plus any credit being applied
     * @return array{lines:array,surplus:float,allocated:float,shortfall:float}
     */
    public static function planAllocation(array $feesToPay, float $funds): array
    {
        $remaining = round(max(0, $funds), 3);
        $lines = [];
        $allocated = 0.0;
        $shortfall = 0.0;
        $stopped = false;

        foreach ($feesToPay as $fee) {
            $due = round((float)$fee['fee_amount'], 3);

            if ($stopped || $remaining < 0.0005) {
                $lines[] = self::allocationLine($fee, $due, 0.0, 'skipped');
                $shortfall = round($shortfall + $due, 3);
                continue;
            }

            // One-off charges used to be all or nothing: short of the full amount, the
            // line was skipped and the money left over became advance credit. A parent
            // handing over 27 against 28 had 23 applied, a 5 book charge untouched, and
            // 4 recorded as "paid ahead" — with a receipt showing 23 for 27 of cash.
            // They now take a part payment, exactly as a month does, so the money lands
            // against what it was handed over for.

            $take = round(min($remaining, $due), 3);
            $remaining = round($remaining - $take, 3);
            $allocated = round($allocated + $take, 3);

            $isPartial = $take < $due - 0.0005;
            if ($isPartial) {
                $shortfall = round($shortfall + ($due - $take), 3);
            }

            $lines[] = self::allocationLine($fee, $due, $take, $isPartial ? 'partial' : 'full');
        }

        return [
            'lines'     => $lines,
            'surplus'   => $remaining,
            'allocated' => $allocated,
            'shortfall' => $shortfall,
        ];
    }

    /** How the last collection was split. Null if nothing has been processed. */
    public function lastAllocation(): ?array
    {
        return $this->lastAllocation;
    }

    /** @param array $feesToPay */
    public function feesTotal(array $feesToPay): float
    {
        $t = 0.0;
        foreach ($feesToPay as $f) {
            $t += (float)$f['fee_amount'];
        }

        return round($t, 3);
    }

    /** @param array $booksToPay */
    public function bookSaleTotal(array $booksToPay): float
    {
        $t = 0.0;
        foreach ($booksToPay as $b) {
            $t += (int)($b['quantity'] ?? 0) * (float)($b['price'] ?? 0);
        }

        return round($t, 3);
    }

    /** @return array{fee:array,due:float,allocated:float,status:string,label:string} */
    private static function allocationLine(array $fee, float $due, float $allocated, string $status): array
    {
        $label = !empty($fee['is_misc_fee'])
            ? (string)($fee['month_name'] ?? 'Charge')
            : trim(($fee['month_name'] ?? '') . ' ' . ($fee['year'] ?? ''));

        return [
            'fee'       => $fee,
            'due'       => $due,
            'allocated' => $allocated,
            'status'    => $status,   // full | partial | skipped
            'label'     => $label !== '' ? $label : 'Charge',
        ];
    }

    /**
     * @param float|null $amountReceived What the parent actually handed over. Null keeps
     *                                   the original behaviour: settle everything selected.
     * @param float      $creditToApply  Advance credit to spend on this collection.
     */
    public function processAdminPayment(int $studentId, array $feesToPay, array $booksToPay, string $paymentMethod, ?string $paymentReference = null, ?string $transactionDate = null, ?float $amountReceived = null, float $creditToApply = 0.0): ?array
    {
        $adminId = Session::get('admin_id');
        if (!$adminId) {
            Session::flash('error', 'Your session has expired. Please log in again.');
            return null;
        }

        $createdPaymentIds = [];
        $this->lastAllocation = null;
        $this->db->beginTransaction();

        try {
            $creditModel = new \App\Models\StudentCredit($this->db);

            // Lock the account before reading it, or two counters collecting at the same
            // moment both see the same credit and both spend it.
            $creditToApply = round(max(0, $creditToApply), 3);
            if ($creditToApply > 0) {
                $available = $creditModel->balanceForUpdate($studentId);
                if ($creditToApply > $available + 0.0005) {
                    throw new \RuntimeException(sprintf(
                        'Only %s of advance credit is available; %s was requested.',
                        number_format($available, 3),
                        number_format($creditToApply, 3)
                    ));
                }
            }

            $bookTotal = $this->bookSaleTotal($booksToPay);

            // Books are funded first and in full. A part-paid book sale has nowhere to
            // live in the schema, and the stock has already left the shelf.
            $funds = $amountReceived === null
                ? round($this->feesTotal($feesToPay) + $bookTotal, 3)   // settle everything, as before
                : round($amountReceived + $creditToApply, 3);

            // Books are funded first: the stock has left the shelf, so what was handed
            // over covers it before anything else. A short amount no longer refuses the
            // sale — the charge is raised for the full price and part paid, leaving the
            // balance owed, which is what the counter was doing on paper anyway.
            $bookPaid = min($funds, $bookTotal);

            $plan = self::planAllocation($feesToPay, round($funds - $bookPaid, 3));

            // --- PART 1: Process pre-existing pending fees (subscriptions and misc charges) ---
            foreach ($plan['lines'] as $line) {
                if ($line['status'] === 'skipped') {
                    continue;
                }

                $paymentId = $this->createPaymentForPendingFee(
                    $line['fee'], $studentId, $paymentMethod, $paymentReference, $adminId, $transactionDate,
                    $line['allocated'],
                    $line['status'] === 'partial' ? $line['due'] : null
                );
                $createdPaymentIds[] = $paymentId;
            }

            // --- PART 2: Process new book sale transaction ---
            if (!empty($booksToPay)) {
                $bookPaymentId = $this->createBookSaleTransaction(
                    $studentId, $booksToPay, $paymentMethod, $paymentReference,
                    $adminId, $transactionDate, round($bookPaid, 3)
                );
                if ($bookPaymentId !== null) {
                    $createdPaymentIds[] = $bookPaymentId;
                }
            }

            $anchorPaymentId = $createdPaymentIds[0] ?? null;

            // --- PART 3: Move the credit ---
            if ($creditToApply > 0) {
                $creditModel->apply(
                    $studentId, $creditToApply, $anchorPaymentId,
                    'Applied to fee collection on ' . date('j M Y'),
                    (int)$adminId
                );
            }

            if ($plan['surplus'] > 0.0005) {
                $creditModel->addAdvance(
                    $studentId, $plan['surplus'], $anchorPaymentId,
                    'Advance from payment received on ' . date('j M Y'),
                    (int)$adminId
                );
            }

            if (empty($createdPaymentIds) && $plan['surplus'] <= 0.0005) {
                throw new \RuntimeException('Nothing could be recorded for this payment.');
            }

            $this->lastAllocation = $plan + [
                'credit_applied'  => $creditToApply,
                'advance_created' => $plan['surplus'],
                'book_total'      => $bookTotal,
                'book_paid'       => round($bookPaid, 3),
                'book_owed'       => round($bookTotal - $bookPaid, 3),
            ];

            $this->db->commit();
            return $createdPaymentIds;

        } catch (\App\Core\CashDayClosedException $e) {
            // A refusal, not a failure. It is re-thrown so the controller can say exactly
            // what happened instead of reporting a generic error the admin cannot act on.
            $this->db->rollBack();
            error_log("Cash payment refused: " . $e->getMessage());
            throw $e;
        } catch (\Exception $e) {
            $this->db->rollBack();
            error_log("Payment processing failed: " . $e->getMessage());
            Session::flash('error', 'An error occurred while processing the payment: ' . $e->getMessage());
            return null;
        }
    }
  /**
     * NEW: Processes a payment completed via an online gateway.
     * Does NOT require an admin_id.
     */
    public function processOnlinePayment(int $studentId, array $feesToPay, array $booksToPay, string $paymentMethod, ?string $transactionId): ?array
    {
        // This method is simpler as it doesn't need to check for an admin session.
        // The adminId will be NULL.
        $adminId = null; 
        
        try {
            $this->db->beginTransaction();
            $createdPaymentIds = [];

            // Re-use the same private helpers, just pass null for adminId
            foreach ($feesToPay as $fee) {
                $paymentId = $this->createPaymentForPendingFee($fee, $studentId, $paymentMethod, $transactionId, $adminId);
                $createdPaymentIds[] = $paymentId;
            }

            if (!empty($booksToPay)) {
                // The gateway always collects the full amount, so this cannot come back
                // null — guarded rather than assumed, since the helper may now return it.
                $bookPaymentId = $this->createBookSaleTransaction($studentId, $booksToPay, $paymentMethod, $transactionId, $adminId);
                if ($bookPaymentId !== null) {
                    $createdPaymentIds[] = $bookPaymentId;
                }
            }

            $this->db->commit();
            return $createdPaymentIds;

        } catch (\Exception $e) {
            $this->db->rollBack();
            error_log("Online Payment processing failed: " . $e->getMessage());
            // Don't set a session flash here, as the controller will do it.
            return null;
        }
    }
    /**
     * PRIVATE HELPER: Creates a payment record for a single pending fee.
     * @return int The new payment ID.
     * @throws \Exception
     */
    /**
     * @param float|null $amount   What to actually put against this fee. Null means the
     *                             whole thing, which is the long-standing behaviour.
     * @param float|null $feeDue   Recorded only when $amount deliberately leaves a
     *                             balance; it is what keeps the month open.
     */
    private function createPaymentForPendingFee(array $fee, int $studentId, string $paymentMethod, ?string $paymentReference, ?int $adminId, ?string $transactionDate = null, ?float $amount = null, ?float $feeDue = null): int
    {
        // Re-check inside the caller's transaction that this fee is still unpaid.
        // The pending list was built before the confirmation screen was rendered, so
        // without this a double-click, a concurrent cashier, or a replayed gateway
        // callback each write a second full set of payment rows.
        $this->assertFeeUnpaid($fee, $studentId);

        $paymentData = [
            'student_id' => $studentId,
            'amount' => $amount ?? $fee['fee_amount'],
            'fee_due' => $feeDue,
            'method' => $paymentMethod,
            'payment_reference' => $paymentReference,
            'admin_id' => $adminId, // Correctly passes null or an int
            'payment_type' => !empty($fee['is_misc_fee']) ? 'misc_fee' : 'subscription',
            'transaction_date' => $transactionDate
        ];

        if (!empty($fee['is_misc_fee'])) {
            $paymentData['idStudentSubscription'] = null;
            $paymentData['idStudentMiscFee'] = $fee['idStudentMiscFee'];
            $paymentData['month'] = null;
            $paymentData['year'] = $fee['year'];
            $paymentData['payment_type'] = 'misc_fee';
        } else {
            $paymentData['idStudentSubscription'] = $fee['idStudentSubscription'];
            $paymentData['idStudentMiscFee'] = null;
            $paymentData['month'] = $fee['month_num'];
            $paymentData['year'] = $fee['year'];
            $paymentData['payment_type'] = 'subscription';
        }

        $paymentId = $this->paymentModel->recordPayment($paymentData);
        if (!$paymentId) {
            throw new \Exception("Failed to save a payment record in the database.");
        }

        if (!empty($fee['is_misc_fee'])) {
            // payment_id is what every "unpaid" filter in the app reads, so it is set
            // only once the charge is fully covered. On a part payment it stays NULL and
            // the charge keeps appearing, for the balance rather than the whole sum.
            $miscFeeModel = new StudentMiscFeeModel($this->db);
            if ($miscFeeModel->outstanding((int) $fee['idStudentMiscFee']) <= 0.0005
                && !$miscFeeModel->markAsPaid($fee['idStudentMiscFee'], $paymentId)) {
                throw new \Exception("Failed to mark miscellaneous fee as paid.");
            }
        }

        // If this charge had been written off as bad debt, it was collectable after all.
        // Restoring it keeps the write-off book honest rather than leaving a paid month
        // sitting in it. Runs inside the caller's transaction with the payment.
        if (empty($fee['is_misc_fee']) && !empty($fee['plan_id'])) {
            (new \App\Services\BadDebtService($this->db))->restoreIfPaid(
                $studentId,
                (int)$fee['plan_id'],
                (int)$fee['year'],
                (int)$fee['month_num']
            );
        }

        return $paymentId;
    }

    /**
     * Throws if the fee already has a payment against it.
     *
     * Uses FOR UPDATE so two concurrent transactions serialise here instead of both
     * seeing "unpaid" and both inserting. Runs inside the caller's transaction, so a
     * failure rolls the whole payment back.
     *
     * @throws \RuntimeException when the fee has already been settled.
     */
    private function assertFeeUnpaid(array $fee, int $studentId): void
    {
        if (!empty($fee['is_misc_fee'])) {
            // A charge carrying a part payment may be topped up; a settled one may not.
            // Judged on the money against it rather than on whether any payment exists,
            // which is what used to block the second half of a part payment.
            $stmt = $this->db->prepare(
                "SELECT smf.amount AS charge,
                        COALESCE((SELECT SUM(pm.amount) FROM payment pm
                                   WHERE pm.idStudentMiscFee = smf.idStudentMiscFee
                                     AND pm.flag = 1 AND pm.type = 1), 0) AS paid
                   FROM student_misc_fees smf
                  WHERE smf.idStudentMiscFee = :misc_id
                  FOR UPDATE"
            );
            $stmt->execute([':misc_id' => $fee['idStudentMiscFee']]);
            $row = $stmt->fetch(\PDO::FETCH_ASSOC) ?: ['charge' => 0, 'paid' => 0];

            if (round((float) $row['paid'], 3) >= round((float) $row['charge'], 3) - 0.0005) {
                throw new \RuntimeException(
                    'That charge has already been paid. Refresh the page to see the current balance.'
                );
            }
            return;
        }

        // A month that already carries a part payment may be topped up; one that is
        // settled may not. The two are told apart exactly as the pending engine does
        // it, so the screen and the guard can never disagree.
        $stmt = $this->db->prepare(
            "SELECT SUM(fee_due IS NULL) AS closed_outright,
                    COALESCE(SUM(amount), 0) AS paid_total,
                    MAX(fee_due) AS fee_due
               FROM payment
              WHERE idStudentSubscription = :sub_id
                AND year  = :year
                AND month = :month
                AND payment_type = 'subscription'
                AND flag = 1 AND type = 1
              FOR UPDATE"
        );
        $stmt->execute([
            ':sub_id' => $fee['idStudentSubscription'],
            ':year'   => $fee['year'],
            ':month'  => $fee['month_num'],
        ]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC) ?: [];

        $closedOutright = (int)($row['closed_outright'] ?? 0) > 0;
        $paidTotal      = round((float)($row['paid_total'] ?? 0), 3);
        $feeDue         = isset($row['fee_due']) ? (float)$row['fee_due'] : null;
        $settled        = $closedOutright || ($feeDue !== null && $paidTotal >= $feeDue - 0.0005);

        if ($settled && $paidTotal > 0) {
            $monthName = date('F', mktime(0, 0, 0, (int)$fee['month_num'], 1));
            throw new \RuntimeException(
                "{$monthName} {$fee['year']} has already been paid for this subscription. "
                . 'Refresh the page to see the current balance.'
            );
        }
    }

    /**
     * PRIVATE HELPER: Handles the entire transaction for a new book sale.
     * @return int The new payment ID for the book sale.
     * @throws \Exception
     */
    /**
     * Rings up a book sale.
     *
     * The charge is always raised for the full price of the books; $amountPaid is what
     * was actually handed over for them. When that is less, the payment carries fee_due
     * so the balance keeps showing as owed, and payment_id is left unset so the charge
     * stays in the unpaid filters — the same shape a part-paid month has.
     *
     * Returns null when nothing at all was put towards the books, so the charge still
     * exists to be collected later without a zero-value payment row on the receipt.
     */
    private function createBookSaleTransaction(int $studentId, array $books, string $paymentMethod, ?string $paymentReference, ?int $adminId, ?string $transactionDate = null, ?float $amountPaid = null): ?int
    {
        // 1. Calculate total and prepare details
        $totalAmount = 0;
        $bookDetailsForJson = [];
        foreach ($books as $book) {
            $totalAmount += $book['quantity'] * $book['price'];
            $bookDetailsForJson[] = [
                'name'      => $book['name'],
                'quantity'  => (int)$book['quantity'],
                'price'     => (float)$book['price']
            ];
        }

        if ($totalAmount <= 0) {
            throw new \Exception("Book sale amount must be positive.");
        }

        // 2. Create a generic "Book Sale" entry in miscellaneous_fees
        $miscFeeModel = new MiscellaneousFeeModel($this->db);
        $bookSaleFeeId = $miscFeeModel->createOrGetFee('Book Sale', 0.00);

        // 3. Create the specific CHARGE for this transaction in student_misc_fees
        $studentMiscFeeModel = new StudentMiscFeeModel($this->db);
        $chargeDescriptionJson = json_encode($bookDetailsForJson);
        $chargeId = $studentMiscFeeModel->createCharge(
            $studentId,
            $bookSaleFeeId,
            $totalAmount,
            date('Y-m-d'),
            $adminId,
            $chargeDescriptionJson // Use JSON description
        );
        if (!$chargeId) {
            throw new \Exception("Failed to create the charge record for the book sale.");
        }

        // 4. Create the PAYMENT record linked to this new charge
        $paid = $amountPaid === null ? (float) $totalAmount : round(max(0, $amountPaid), 3);
        $paid = min($paid, round((float) $totalAmount, 3));
        $isPartial = $paid < round((float) $totalAmount, 3) - 0.0005;

        if ($paid <= 0.0005) {
            // The books are charged and owed; nothing was put towards them today.
            return null;
        }

        $bookPaymentData = [
            'student_id'            => $studentId,
            'amount'                => $paid,
            'fee_due'               => $isPartial ? round((float) $totalAmount, 3) : null,
            'method'                => $paymentMethod,
            'payment_reference'     => $paymentReference,
            'admin_id'              => $adminId,
            'payment_type'          => 'book_sale',
            'idStudentSubscription' => null,
            'idStudentMiscFee'      => $chargeId, // Link to the new charge
            'month'                 => null,
            'year'                  => date('Y'),
            'transaction_date'      => $transactionDate
        ];
        $bookPaymentId = $this->paymentModel->recordPayment($bookPaymentData);
        if (!$bookPaymentId) {
            throw new \Exception("Failed to record the payment for the book sale.");
        }

        // 5. Settle the charge only if it was actually settled. On a part payment it
        //    stays open, carrying the balance.
        if (!$isPartial && !$studentMiscFeeModel->markAsPaid($chargeId, $bookPaymentId)) {
            throw new \Exception("Failed to link payment to the book sale charge.");
        }
        
        return $bookPaymentId;
    }


    public function getPaymentReceiptDetails(int $paymentId): ?array
    {
        return $this->paymentModel->getPaymentDetails($paymentId);
    }

// app/Services/FeeService.php

/**
 * Generates a consolidated PDF receipt and sends it via email with a detailed summary.
 *
 * @param array $allPaymentDetails An array of payment detail arrays for the transaction.
 * @param string|null $parentEmail The recipient's email address.
 * @return bool True if the email was sent successfully.
 */
public function generateAndSendReceipt(array $allPaymentDetails, ?string $parentEmail = null): bool
{
    if (empty($allPaymentDetails) || !$parentEmail) {
        return false;
    }

    // Use details from the first payment for common info (student name, etc.)
    $firstPayment = $allPaymentDetails[0];
    $paymentIdsString = implode('-', array_column($allPaymentDetails, 'idPayment'));

    // --- 1. Generate the Consolidated PDF (No changes needed here) ---
    try {
        $pdfContent = $this->pdfService->generateConsolidatedReceiptPdf($allPaymentDetails);
        $fileName = "receipt-{$paymentIdsString}.pdf";
        $filePath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . $fileName;
        file_put_contents($filePath, $pdfContent);
    } catch (\Exception $e) {
        error_log("Error generating PDF for email attachment: " . $e->getMessage());
        return false; // Stop if PDF generation fails
    }

    // --- 2. Build a Detailed and Summarized Email Body ---
    $totalAmount = 0;
    $advanceTaken = 0.0;
    $creditUsed = 0.0;
    $particularsList = '<ul>';

    
    foreach ($allPaymentDetails as $payment) {
        $totalAmount += $payment['amount'];
        $advanceTaken += (float) ($payment['advance_taken'] ?? 0);
        $creditUsed   += (float) ($payment['credit_used'] ?? 0);
        $paymentType = $payment['payment_type'] ?? 'subscription';

        if ($paymentType === 'book_sale' && !empty($payment['misc_fee_details'])) {
            $particularsList .= '<p><b>' . htmlspecialchars($payment['misc_fee_name']) . ':</b></p><ul>';
            $booksPurchased = json_decode($payment['misc_fee_details'], true);
            $booksTotal = 0.0;
            if (is_array($booksPurchased)) {
                foreach ($booksPurchased as $book) {
                    $lineTotal = $book['quantity'] * $book['price'];
                    $booksTotal += $lineTotal;
                    $particularsList .= '<li>' . htmlspecialchars($book['quantity'] . 'x ' . $book['name'])
                                      . ' @ ' . APP_CURRENCY_SYMBOL . number_format($book['price'], 3)
                                      . ' = ' . APP_CURRENCY_SYMBOL . number_format($lineTotal, 3)
                                      . '</li>';
                }
            }
            $particularsList .= '</ul>';

            // A book sale may be part paid. Without this the listed books add up to more
            // than the total at the foot of the email, and a parent is right to query it.
            if ($booksTotal - (float) $payment['amount'] > 0.0005) {
                $particularsList .= '<p style="margin-left:1em;">Paid towards these books: <b>'
                    . APP_CURRENCY_SYMBOL . number_format((float) $payment['amount'], 3)
                    . '</b><br>Balance still owed on books: <b>'
                    . APP_CURRENCY_SYMBOL . number_format($booksTotal - (float) $payment['amount'], 3)
                    . '</b></p>';
            }
        } elseif ($paymentType === 'misc_fee') {
            $particularsList .= '<p><b>' . htmlspecialchars($payment['misc_fee_name']) . ':</b> ' . APP_CURRENCY_SYMBOL . number_format($payment['amount'], 3) . '</p>';
        } else {
            $monthName = date('F', mktime(0, 0, 0, $payment['month'], 10));
            $advanceMarker = (isset($payment['is_advance']) && $payment['is_advance'] == 1) ? ' <span style="background-color: #17a2b8; color: white; padding: 2px 6px; border-radius: 3px; font-size: 10px;">ADVANCE</span>' : '';
            $particularsList .= '<p><b>Subscription Fee for ' . htmlspecialchars($monthName . ' ' . $payment['year']) . ':</b> ' . APP_CURRENCY_SYMBOL . number_format($payment['amount'], 3) . $advanceMarker . '</p>';
        }
    }
    
    // --- Construct the Final Email Body ---
    $subject = APP_NAME . " - Payment Receipt for " . htmlspecialchars($firstPayment['student_name']);
    $body = "Dear Parent,<br><br>";
    $body .= "Thank you for your payment. Please find your consolidated receipt attached as a PDF.<br><br>";
    $body .= "<b><u>Payment Summary:</u></b><br>";
    $body .= "<b>Student Name:</b> " . htmlspecialchars($firstPayment['student_name']) . "<br>";
    $body .= "<b>Transaction Date:</b> " . date('Y-m-d H:i', strtotime($firstPayment['creation_date'])) . "<br><br>";
    $body .= "<b>Details:</b>";
    $body .= $particularsList; // Insert the detailed list
    // The same reconciliation the receipt and the cash report use, so all three agree
    // on what the parent actually handed over.
    if ($advanceTaken > 0.0005) {
        $body .= "<p>Held on account for future fees: <b>" . APP_CURRENCY_SYMBOL
               . number_format($advanceTaken, 3) . "</b></p>";
    }
    if ($creditUsed > 0.0005) {
        $body .= "<p>Paid from advance credit held on account: <b>-" . APP_CURRENCY_SYMBOL
               . number_format($creditUsed, 3) . "</b></p>";
    }
    $cashReceived = round($totalAmount + $advanceTaken - $creditUsed, 3);
    $body .= "<p><b>Total received: " . APP_CURRENCY_SYMBOL . number_format($cashReceived, 3) . "</b></p><br>";
    $body .= "Regards,<br>" . APP_NAME;

    $emailSent = $this->emailService->sendEmail($parentEmail, $subject, $body, [$filePath]);

    // 4. Clean up the temporary PDF file
    if (file_exists($filePath)) {
        unlink($filePath);
    }

    if (!$emailSent) {
        error_log("Failed to send consolidated e-receipt for payments {$paymentIdsString} to {$parentEmail}.");
    }

    return $emailSent;
}

    public function updateParentEmail(int $parentId, string $email): bool
    {
        return $this->studentModel->updateParentEmail($parentId, $email);
    }
     /**
     * Creates a new subscription entry for a student.
     *
     * @param int $studentId The ID of the student.
     * @param int $subscriptionTypeId The ID of the subscription type being renewed.
     * @param string $startDate The start date for the new subscription (YYYY-MM-DD).
     * @param string $endDate The end date for the new subscription (YYYY-MM-DD).
     * @return int The ID of the newly created student_subscription record, or 0/null on failure.
     * @throws \Exception If any part of the process fails.
     */
    public function createSubscriptionRenewal(int $studentId, int $subscriptionTypeId, string $startDate, string $endDate): ?int
    {
        // Fetch subscription details to get the fee amount (needed for payment record if it also creates payment)
        // However, this function is ONLY for creating the subscription entry. Payment creation is a separate step.
        $subscription = $this->subscriptionModel->getSubscriptionById($subscriptionTypeId);
        if (!$subscription) {
            throw new \Exception("Subscription type not found.");
        }

        // Use the current date for the subscription's commencing and end dates as provided.
        // You might want to enforce that the start date is not in the past, or handle it differently.
        // For now, we'll use the provided dates.

        // Snapshot the plan's price at renewal, so a later price change does not
        // retroactively re-price this subscription's unpaid months.
        $sql = "
            INSERT INTO student_subscription
            (idStudent, idSubscription, fee_snapshot, transport_fee_snapshot, commencingDate, endDate, creation_date, update_date)
            SELECT :idStudent, sub.idSubscription, sub.fee, sub.transport_fee, :commencingDate, :endDate, NOW(), NOW()
              FROM subscription sub
             WHERE sub.idSubscription = :idSubscription
        ";

        try {
            $stmt = $this->db->prepare($sql);
            $stmt->execute([
                ':idStudent' => $studentId,
                ':idSubscription' => $subscriptionTypeId,
                // Billing runs by whole month, so store the month the admin chose.
                ':commencingDate' => \App\Core\BillingPeriod::startOfMonth($startDate),
                ':endDate' => $endDate,         // Assuming YYYY-MM-DD format from date picker
            ]);

            return (int)$this->db->lastInsertId();

        } catch (PDOException $e) {
            error_log("Failed to create new subscription: " . $e->getMessage());
            // Re-throw to be caught by the controller
            throw new \Exception("Database error creating subscription.");
        } catch (\Exception $e) {
            error_log("Error during subscription renewal process: " . $e->getMessage());
            throw $e; // Re-throw for controller
        }
    }

     /**
     * Creates a new student_subscription and a new student_class record within a transaction.
     *
     * @param int $studentId
     * @param int $subscriptionTypeId
     * @param int $classId
     * @param string $startDate
     * @param string $endDate
     * @return bool True on success, false on failure.
     * @throws \Exception
     */
    public function createSubscriptionAndAssignClass(int $studentId, int $subscriptionTypeId, int $classId, string $startDate, string $endDate): bool
    {
        $this->db->beginTransaction(); // Correct: use ->

        try {
            $newSubscriptionId = $this->studentModel->addSubscription($studentId, $subscriptionTypeId, $startDate, $endDate);
            if (!$newSubscriptionId) {
                throw new \Exception("Could not create the new subscription record.");
            }

            $newClassAssignment = $this->studentModel->assignToClass($studentId, $classId, $newSubscriptionId, $startDate, $endDate);
            if (!$newClassAssignment) {
                throw new \Exception("Could not assign the student to the selected class.");
            }

            $this->db->commit(); // Correct: use ->
            return true;

        } catch (\Exception $e) {
            $this->db->rollBack(); // Correct: use ->
            throw $e;
        }
    }
    
/**
 * Updates an existing student_subscription and its corresponding student_class record.
 * This is done within a transaction.
 *
 * @param int $studentSubscriptionId
 * @param int $subscriptionTypeId
 * @param int $classId
 * @param string $startDate
 * @param string $endDate
 * @return bool
 * @throws \Exception
 */
public function updateSubscriptionAndClass(int $studentSubscriptionId, int $subscriptionTypeId, int $classId, string $startDate, string $endDate): bool
{
    $this->db->beginTransaction();

    try {
        // Step 1: Update the student_subscription record
        $subUpdated = $this->studentModel->updateSubscription(
            $studentSubscriptionId,
            $subscriptionTypeId,
            $startDate,
            $endDate
        );
        if (!$subUpdated) {
            throw new \Exception("Could not update the subscription record.");
        }

        // Step 2: Update the student_class record
        // This assumes a 1-to-1 relationship for this UI action.
        // If a student can be in multiple classes for one subscription, this logic needs refinement.
        $classUpdated = $this->studentModel->updateClassAssignment($studentSubscriptionId, $classId);
        if (!$classUpdated) {
            // This might fail if no class was assigned initially. Consider an UPSERT or separate check.
            throw new \Exception("Could not update the class assignment.");
        }

        $this->db->commit();
        return true;

    } catch (\Exception $e) {
        $this->db->rollBack();
        throw $e;
    }
}
    
/**
 * Corrects a historical subscription: updates the plan/dates/class and inserts
 * per-month adjustment records (type=2) for every already-paid month where the
 * fee changed. Adjustment records are excluded from the pending calculation.
 *
 * @param int         $studentSubscriptionId   The subscription row to correct.
 * @param int         $newSubscriptionTypeId   The correct plan ID.
 * @param int         $newClassId              The correct class ID.
 * @param string      $newStartDate            YYYY-MM-DD
 * @param string      $newEndDate              YYYY-MM-DD
 * @param string      $reason                  Admin-supplied reason text.
 * @param int|null    $adminId                 ID of the admin making the correction.
 * @return array      Summary: adjustments_created, total_delta, old_fee, new_fee, direction
 * @throws \Exception On any failure (wrapped in a DB transaction).
 */
public function correctSubscription(
    int    $studentSubscriptionId,
    int    $newSubscriptionTypeId,
    int    $newClassId,
    string $newStartDate,
    string $newEndDate,
    string $reason,
    ?int   $adminId
): array {
    $this->db->beginTransaction();
    try {
        // 1. Fetch current subscription record (plan + student)
        // old_fee must be the fee this subscription was actually billed at, which is the
        // snapshot — not whatever the plan happens to cost today.
        $stmt = $this->db->prepare("
            SELECT ss.idSubscription, ss.idStudent,
                   COALESCE(ss.fee_snapshot, sub.fee) AS old_fee,
                   sub.name AS old_name
            FROM student_subscription ss
            JOIN subscription sub ON ss.idSubscription = sub.idSubscription
            WHERE ss.idStudentSubscription = :id
        ");
        $stmt->execute([':id' => $studentSubscriptionId]);
        $oldSub = $stmt->fetch(\PDO::FETCH_ASSOC);
        if (!$oldSub) {
            throw new \Exception("Subscription #$studentSubscriptionId not found.");
        }

        $oldFee    = (float)$oldSub['old_fee'];
        $studentId = (int)$oldSub['idStudent'];

        // 2. Fetch new plan fee
        $newPlan = $this->subscriptionModel->getSubscriptionById($newSubscriptionTypeId);
        if (!$newPlan) {
            throw new \Exception("Subscription plan #$newSubscriptionTypeId not found.");
        }
        $newFee = (float)$newPlan['fee'];

        // 3. Update the subscription record
        $updated = $this->studentModel->updateSubscription(
            $studentSubscriptionId,
            $newSubscriptionTypeId,
            $newStartDate,
            $newEndDate
        );
        if (!$updated) {
            throw new \Exception("Failed to update subscription record.");
        }

        // 4. Update class assignment
        $this->studentModel->updateClassAssignment($studentSubscriptionId, $newClassId);

        // 5. Insert per-month adjustment records for already-paid months
        $adjustmentsCreated = 0;
        $totalDelta         = 0.0;

        if (abs($newFee - $oldFee) > 0.001) {
            $paidMonths = $this->paymentModel->getCompletedPaymentsForSubscription($studentSubscriptionId);

            foreach ($paidMonths as $pm) {
                $delta     = $newFee - $oldFee;           // + underpayment, - overpayment
                $direction = $delta > 0 ? 'DEBIT' : 'CREDIT';
                $monthName = date('F', mktime(0, 0, 0, (int)$pm['month'], 1));
                // Store the SIGNED delta. abs() made a credit and a debit identical in the
                // amount column, leaving the direction readable only in free text.
                $signedAmount = round($delta, 3);

                $description = sprintf(
                    'CORRECTION_%s: %s (%s %d) — plan changed from "%s" (%.3f) to "%s" (%.3f)',
                    $direction,
                    $reason,
                    $monthName,
                    (int)$pm['year'],
                    $oldSub['old_name'],
                    $oldFee,
                    $newPlan['name'],
                    $newFee
                );

                $this->paymentModel->recordAdjustmentPayment([
                    'idStudentSubscription' => $studentSubscriptionId,
                    'student_id'            => $studentId,
                    'amount'                => $signedAmount,
                    'month'                 => (int)$pm['month'],
                    'year'                  => (int)$pm['year'],
                    'misc_fee_description'  => $description,
                    'admin_id'              => $adminId,
                ]);

                $adjustmentsCreated++;
                $totalDelta += $delta;
            }
        }

        $this->db->commit();

        $direction    = $totalDelta > 0 ? 'debit' : ($totalDelta < 0 ? 'credit' : 'none');
        return [
            'adjustments_created' => $adjustmentsCreated,
            'total_delta'         => round($totalDelta, 3),
            'old_fee'             => $oldFee,
            'new_fee'             => $newFee,
            'direction'           => $direction,
        ];

    } catch (\Exception $e) {
        $this->db->rollBack();
        throw $e;
    }
}

    // app/Services/FeeService.php
public function createBookSaleCharge(int $studentId, array $books, float $totalAmount, ?int $adminId): bool
{
    $this->db->beginTransaction();
    try {
        // 1. Prepare a detailed description (can be simple text or JSON)
        $bookDetailsForJson = [];
        foreach ($books as $book) {
            $bookDetailsForJson[] = [
                'name'      => $book['name'],
                'quantity'  => (int)$book['quantity'],
                'price'     => (float)$book['price']
            ];
        }
        $chargeDescriptionJson = json_encode($bookDetailsForJson);

        // 2. Get or create the generic "Book Sale" fee type
        $miscFeeModel = new \App\Models\MiscellaneousFeeModel($this->db);
        $bookSaleFeeId = $miscFeeModel->createOrGetFee('Book Sale', 0.00);

        // 3. Create the charge in the student_misc_fees table
        $studentMiscFeeModel = new \App\Models\StudentMiscFeeModel($this->db);
        $chargeId = $studentMiscFeeModel->createCharge(
            $studentId,
            $bookSaleFeeId,
            $totalAmount,
            date('Y-m-d'),
            $adminId,
            $chargeDescriptionJson // Store the JSON details
        );

        if (!$chargeId) {
            throw new \Exception("Could not create the charge record in student_misc_fees.");
        }
        
        $this->db->commit();
        return true;

    } catch (\Exception $e) {
        $this->db->rollBack();
        error_log("Create Book Sale Charge failed: " . $e->getMessage());
        // Re-throw or return false
        return false;
    }
}
    
}
