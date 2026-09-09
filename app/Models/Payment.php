<?php

namespace App\Models;

use App\Core\CashDayClosedException;
use PDO;
use App\Services\TaxService;
use PDOException;
use RuntimeException; // Import RuntimeException for custom errors

class Payment
{
    private PDO $db;
    private string $table = 'payment'; // Your existing payment table name

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }
    /**
     * Finds all payment records associated with a specific gateway order ID (transaction reference).
     * This method is correct and does not need changes.
     */
    public function findPaymentIdsByOrderId(string $orderId): array
    {
        $stmt = $this->db->prepare(
            "SELECT idPayment FROM {$this->table} WHERE payment_reference = :order_id AND method = 'online_mpgs'"
        );
        $stmt->execute([':order_id' => $orderId]);
        return $stmt->fetchAll(PDO::FETCH_COLUMN, 0);
    }
    

    /**
     * REVISED: Finds the associated student ID for a given payment ID.
     * It first checks the direct `student_id` column. If that is NULL (for older records),
     * it falls back to checking through the subscription or misc fee links.
     *
     * @param int $paymentId
     * @return int|null The student ID, or null if not found.
     */
    public function findStudentIdByPaymentId(int $paymentId): ?int
    {
        // This query is now more robust.
        $sql = "
            SELECT 
                COALESCE(p.student_id, ss.idStudent, smf.idStudent) as student_id
            FROM {$this->table} p
            LEFT JOIN student_subscription ss ON p.idStudentSubscription = ss.idStudentSubscription
            LEFT JOIN student_misc_fees smf ON p.idStudentMiscFee = smf.idStudentMiscFee
            WHERE p.idPayment = :payment_id
        ";
        
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':payment_id' => $paymentId]);
        
        $result = $stmt->fetchColumn();
        
        return $result ? (int)$result : null;
    }

    
    /**
     * Records a payment into the database.
     *
     * @param array $data Associative array of payment details. Expected keys:
     *                    'idStudentSubscription', 'amount', 'month', 'method',
     *                    'year', 'type', 'flag', 'payment_reference', 'admin_id'.
     *                    Defaults are provided for optional/common fields.
     * @return int The ID of the newly inserted payment record.
     * @throws PDOException If a database error occurs during insertion.
     * @throws RuntimeException If critical data for payment is missing.
     */
    public function recordPayment(array $data): int
    {
        // 1. Define default values for payment fields
        $defaults = [
            'student_id'            => null,
            'idStudentSubscription' => null,
            // Absent from the defaults until now, so a subscription-only payment raised an
            // "Undefined array key" warning on every insert.
            'idStudentMiscFee'      => null,
            'amount' => 0.0,
            // Set only when this payment deliberately leaves a balance on the charge.
            // NULL keeps the historical meaning: the charge is settled outright.
            'fee_due' => null,
            'month' => null,
            'method' => 'cash',
            'year' => date('Y'),
            'type' => 1,
            'flag' => 1,
            // payment_reference and misc_fee_description are NOT NULL with no default.
            // Binding NULL (or omitting the column) only works on a server with a relaxed
            // sql_mode; under STRICT_TRANS_TABLES the whole insert is rejected. Defaulting
            // both to '' writes exactly what a relaxed server was coercing them to anyway,
            // so no existing row changes meaning.
            'payment_reference' => '',
            'misc_fee_description' => '',
            'paid_by_admin_id' => null,
            'payment_type'     => 'subscription',
            'transaction_date' => null,
        ];
        // Merge provided data with defaults. Provided data will override defaults.
        $data = array_merge($defaults, $data);  
        $isSubscriptionPayment = !empty($data['idStudentSubscription']);
        $isMiscFeePayment      = !empty($data['idStudentMiscFee']);

       /*     if (empty($data['student_id'])) {
                    throw new \RuntimeException("Student ID is required to record a payment.");
                }*/
        
        // Derive student_id when the caller did not supply it. Leaving it NULL is what
        // made 6,155 historical rows invisible to every query that joins on it.
        if (empty($data['student_id'])) {
            $data['student_id'] = $this->resolveStudentId($data);
        }

        // A payment must be for either a subscription OR a miscellaneous fee.
        if (!$isSubscriptionPayment && !$isMiscFeePayment) {
            throw new RuntimeException("Payment record must be linked to either a subscription or a miscellaneous fee charge.");
        }

        // A payment cannot be for BOTH at the same time.
        if ($isSubscriptionPayment && $isMiscFeePayment) {
            throw new RuntimeException("A single payment cannot be for both a subscription and a miscellaneous fee.");
        }

        // If it's a subscription payment, it must have a month and year.
        if ($isSubscriptionPayment && (empty($data['month']) || empty($data['year']))) {
            throw new RuntimeException("Subscription payments require a valid month and year.");
        }

        // The cash drawer for today may already have been counted and closed. This is
        // the last line of defence rather than the first — the UI stops it earlier and
        // more kindly — but it sits here so no code path can write cash behind the lock.
        // The day checked is today because creation_date is NOW() on insert.
        if ($data['method'] === 'cash') {
            $today = date('Y-m-d');
            if ((new CashDayClosure($this->db))->isClosed($today)) {
                throw new CashDayClosedException($today);
            }
        }

        // All payments must have a positive amount.
        if ($data['amount'] <= 0) {
            throw new RuntimeException("Payment requires a positive amount.");
        }

        // The tax split is derived here rather than at each call site, because there are
        // a dozen ways a payment gets recorded (counter, gateway, adjustment, onboarding)
        // and a rule applied in twelve places is a rule applied in eleven.
        //
        // $data['amount'] is what the payer actually handed over — gross. Prices are
        // VAT-exclusive, so the charge presented to them was already fee + VAT, and the
        // job here is to split that back out for the ledger.
        $tax = $this->taxSplitFor($data);

        // 3. Prepare the SQL INSERT statement
        $sql = "
            INSERT INTO {$this->table}
            (idStudentSubscription, idStudentMiscFee, student_id, amount, net_amount, tax_rate, tax_amount, fee_due, month, method, year, type, flag, payment_reference, misc_fee_description, transaction_date, status, admin_id, payment_type, creation_date, update_date)
            VALUES (:idStudentSubscription, :idStudentMiscFee, :student_id, :amount, :net_amount, :tax_rate, :tax_amount, :fee_due, :month, :method, :year, :type, :flag, :payment_reference, :misc_fee_description, :transaction_date, :paymentStatus, :admin_id, :payment_type, NOW(), NOW())
        ";

        try {
            // Prepare the SQL statement
            $stmt = $this->db->prepare($sql);

            // Execute the statement with the data, binding parameters
            $stmt->execute([
                ':idStudentSubscription' => $data['idStudentSubscription'],
                ':idStudentMiscFee'      => $data['idStudentMiscFee'],
                ':student_id'            => $data['student_id'], 
                ':amount'                => $data['amount'],
                ':net_amount'            => $tax['net'],
                // The rate is written onto the row and never read from settings again.
                // Bahrain went 5% -> 10% in 2022; a receipt reprinted in 2030 must still
                // show what was actually charged.
                ':tax_rate'              => $tax['rate'],
                ':tax_amount'            => $tax['tax'],
                ':fee_due'               => $data['fee_due'] ?? null,
                ':month'                 => $data['month'],
                ':method'                => $data['method'],
                ':year'                  => $data['year'],
                ':type'                  => $data['type'],
                ':flag'                  => $data['flag'],
                ':payment_reference'     => $data['payment_reference'] ?? '',
                ':misc_fee_description'  => $data['misc_fee_description'] ?? '',
                ':transaction_date'      => $data['transaction_date'],
                ':admin_id'              => $data['admin_id'],
                ':paymentStatus'         => 'completed',
                ':payment_type'          => $data['payment_type']
            ]);

            // If execution was successful, return the ID of the newly inserted record.
            return (int)$this->db->lastInsertId();

        } catch (PDOException $e) {
            // Catch specific PDO errors
            error_log("PDO Exception in recordPayment: " . $e->getMessage() . " | SQL: " . $sql . " | Data: " . print_r($data, true));
            // Re-throw the exception for handling by the caller
            throw $e;
        } catch (RuntimeException $e) {
            // Catch custom exceptions for missing data
            error_log("Runtime Exception in recordPayment: " . $e->getMessage());
            throw $e; // Re-throw for handling by caller
        }
    }

    /**
     * Splits a gross payment into net and tax.
     *
     * Taxability is a property of the thing being paid for, so it is looked up from
     * whichever charge this payment is against. Two deliberate choices:
     *
     * - When VAT is off, or the charge is exempt, net equals the amount and tax is zero.
     *   The columns are still written, so every row has a complete answer and no report
     *   has to special-case a NULL.
     * - fromTotal() is used rather than on(), because the amount in hand is gross. Backing
     *   the tax out of it guarantees net + tax equals the amount taken to the fils, which
     *   is the number the drawer has to reconcile against.
     *
     * @return array{net: float, tax: float, total: float, rate: float}
     */
    private function taxSplitFor(array $data): array
    {
        $amount = (float) $data['amount'];

        if (!TaxService::isEnabled() || !$this->chargeIsTaxable($data)) {
            return ['net' => $amount, 'tax' => 0.0, 'total' => $amount, 'rate' => 0.0];
        }

        return TaxService::fromTotal($amount, TaxService::rate());
    }

    /** Whether the charge this payment settles attracts VAT. Unknown means no. */
    private function chargeIsTaxable(array $data): bool
    {
        if (!empty($data['idStudentSubscription'])) {
            $stmt = $this->db->prepare(
                "SELECT sub.is_taxable
                   FROM student_subscription ss
                   JOIN subscription sub ON sub.idSubscription = ss.idSubscription
                  WHERE ss.idStudentSubscription = :id"
            );
            $stmt->execute([':id' => $data['idStudentSubscription']]);

            return (int) $stmt->fetchColumn() === 1;
        }

        if (!empty($data['idStudentMiscFee'])) {
            $stmt = $this->db->prepare(
                "SELECT mf.is_taxable
                   FROM student_misc_fees smf
                   JOIN miscellaneous_fees mf ON mf.idMiscFee = smf.idMiscFee
                  WHERE smf.idStudentMiscFee = :id"
            );
            $stmt->execute([':id' => $data['idStudentMiscFee']]);

            return (int) $stmt->fetchColumn() === 1;
        }

        return false;
    }

    /**
     * Looks up the student a payment belongs to via whichever link it carries.
     */
    private function resolveStudentId(array $data): ?int
    {
        if (!empty($data['idStudentSubscription'])) {
            $stmt = $this->db->prepare(
                "SELECT idStudent FROM student_subscription WHERE idStudentSubscription = :id"
            );
            $stmt->execute([':id' => $data['idStudentSubscription']]);
            $id = $stmt->fetchColumn();
            if ($id !== false) {
                return (int)$id;
            }
        }

        if (!empty($data['idStudentMiscFee'])) {
            $stmt = $this->db->prepare(
                "SELECT idStudent FROM student_misc_fees WHERE idStudentMiscFee = :id"
            );
            $stmt->execute([':id' => $data['idStudentMiscFee']]);
            $id = $stmt->fetchColumn();
            if ($id !== false) {
                return (int)$id;
            }
        }

        return null;
    }

  /**
 * NEW METHOD: Records the specific books sold in a payment transaction.
 */
public function recordBookSaleItems(int $paymentId, array $books): bool
{
    $sql = "INSERT INTO payment_books (idPayment, idBook, quantity, price_per_unit) VALUES (:payment_id, :book_id, :quantity, :price)";
    $stmt = $this->db->prepare($sql);

    foreach ($books as $book) {
        $success = $stmt->execute([
            ':payment_id' => $paymentId,
            ':book_id'    => (int)$book['idBook'],
            ':quantity'   => (int)$book['quantity'],
            ':price'      => (float)$book['price']
        ]);
        if (!$success) return false;
    }
    return true;
}
/**
 * Retrieves details for a specific payment, correctly handling both
 * subscription and miscellaneous fee types.
 *
 * @param int $paymentId The ID of the payment to retrieve.
 * @return array|null An associative array of payment details, or null if not found.
 * @throws PDOException
 */
// app/Models/Payment.php

/**
 * Retrieves details for a specific payment, correctly handling all payment types.
 *
 * @param int $paymentId The ID of the payment to retrieve.
 * @return array|null An associative array of payment details, or null if not found.
 * @throws PDOException
 */
public function getPaymentDetails(int $paymentId): ?array
{
    // This query now also fetches the description from the student_misc_fees table.
     $sql = "
        SELECT
            p.*,
            COALESCE(s_sub.gRNumber, s_misc.gRNumber) as gRNumber,
            COALESCE(s_sub.name, s_misc.name) as student_name,
            pr.name as parent_name, pr.email as parent_email, pr.idParents,
            sub.name as subscription_name,
            mf.name as misc_fee_name,
            smf.description as misc_fee_details, -- <-- This is the crucial field
            admin.name as admin_full_name,
            CASE 
                WHEN p.payment_type = 'subscription' AND DATE(CONCAT(p.year, '-', p.month, '-01')) > LAST_DAY(NOW()) THEN 1
                ELSE 0
            END AS is_advance,
            -- Money that moved through the advance-credit account on this payment.
            -- The cash report has always read these to work out what actually crossed
            -- the counter; the receipt did not, so a payment that banked part of the
            -- cash as credit printed a total smaller than the sum handed over.
            COALESCE((SELECT SUM(c.amount) FROM student_credit c
                       WHERE c.idPayment = p.idPayment AND c.entry_type = 'advance'), 0) AS advance_taken,
            COALESCE((SELECT -SUM(c.amount) FROM student_credit c
                       WHERE c.idPayment = p.idPayment AND c.entry_type = 'applied'), 0) AS credit_used
        FROM {$this->table} p
        LEFT JOIN student_subscription ss ON p.idStudentSubscription = ss.idStudentSubscription
        LEFT JOIN student s_sub ON ss.idStudent = s_sub.idStudent
        LEFT JOIN subscription sub ON ss.idSubscription = sub.idSubscription
        LEFT JOIN student_misc_fees smf ON p.idStudentMiscFee = smf.idStudentMiscFee
        LEFT JOIN student s_misc ON smf.idStudent = s_misc.idStudent
        LEFT JOIN miscellaneous_fees mf ON smf.idMiscFee = mf.idMiscFee
        LEFT JOIN parents pr ON pr.idParents = COALESCE(s_sub.idParents, s_misc.idParents)
        LEFT JOIN rs_admins admin ON p.admin_id = admin.id
        WHERE p.idPayment = :payment_id
    ";

    try {
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':payment_id' => $paymentId]);
        $payment = $stmt->fetch();

        // The 'books_purchased' logic is no longer needed here, as the description
        // is now fetched directly. The view will handle the display.
        
        return $payment ?: null;
    } catch (PDOException $e) {
        error_log("PDOException in getPaymentDetails for paymentId {$paymentId}: " . $e->getMessage());
        throw $e;
    }
}
    /**
     * Gets the total amount collected within a date range.
     * @param string $startDate
     * @param string $endDate
     * @return float
     * @throws PDOException
     */
    public function getTotalAmountCollected(string $startDate, string $endDate): float
    {
        $stmt = $this->db->prepare("
            SELECT SUM(amount) as total_collected
            FROM {$this->table}
            WHERE creation_date BETWEEN :startDate AND :endDate
              AND flag = 1 AND type = 1 -- Assuming valid payments
        ");
        $stmt->execute([':startDate' => $startDate . ' 00:00:00', ':endDate' => $endDate . ' 23:59:59']);
        $result = $stmt->fetch();
        return (float)($result['total_collected'] ?? 0.0);
    }

    /**
     * Gets fee collection aggregated by month within a date range.
     * Returns an array like [['month_num' => 1, 'month_name' => 'January', 'total_amount' => 123.45], ...]
     * @param string $startDate
     * @param string $endDate
     * @return array
     * @throws PDOException
     */
    public function getFeeCollectionByMonth(string $startDate, string $endDate): array
    {
        $stmt = $this->db->prepare("
            SELECT MONTH(creation_date) as month_num, SUM(amount) as total_amount
            FROM {$this->table}
            WHERE creation_date BETWEEN :startDate AND :endDate
              AND flag = 1 AND type = 1
            GROUP BY MONTH(creation_date), YEAR(creation_date) -- Group by month and year
            ORDER BY YEAR(creation_date), month_num
        ");
        $stmt->execute([':startDate' => $startDate . ' 00:00:00', ':endDate' => $endDate . ' 23:59:59']);
        $results = $stmt->fetchAll();

        // Format month numbers to names
        $monthlyData = [];
        foreach ($results as $row) {
            $monthlyData[] = [
                'month_num' => $row['month_num'],
                'month_name' => date('F', mktime(0, 0, 0, $row['month_num'], 10)),
                'total_amount' => (float)$row['total_amount']
            ];
        }
        return $monthlyData;
    }

   
        /**
     * Calculate overall pending fees across all students (subscriptions started in 2023).
     * Skips July & August each year (holidays).
     * Pending (This Period) considers overlap of subscription with the given date range.
     *
     * @param string $periodStart Start date (YYYY-MM-DD)
     * @param string $periodEnd   End date (YYYY-MM-DD)
     * @return array ['total_pending' => float, 'pending_for_period' => float]
     * @throws PDOException
     */
    public function calculateOverallPending(string $periodStart, string $periodEnd): array
    {
        // 1. Load all subscriptions that started in 2023
        $sql = "
            SELECT ss.idStudentSubscription,
                   ss.commencingDate, ss.endDate,
                   sub.fee
            FROM student_subscription ss
            JOIN subscription sub ON ss.idSubscription = sub.idSubscription
            WHERE ss.flag = 1 AND sub.flag = 1
              AND YEAR(ss.commencingDate) >= 2023
        ";
        $subscriptions = $this->db->query($sql)->fetchAll(PDO::FETCH_ASSOC);

        if (!$subscriptions) {
            return ['total_pending' => 0.0, 'pending_for_period' => 0.0];
        }

        // 2. Load all payments
        $sql = "
            SELECT idStudentSubscription, year, month
            FROM {$this->table}
            WHERE flag = 1 AND type = 1
        ";
        $payments = $this->db->query($sql)->fetchAll(PDO::FETCH_ASSOC);

        $paid = [];
        foreach ($payments as $p) {
            $paid[$p['idStudentSubscription']][$p['year'].'-'.$p['month']] = true;
        }

        // 3. Iterate subscriptions
        $totalPending = 0.0;
        $pendingForPeriod = 0.0;

        foreach ($subscriptions as $sub) {
            $idSS = (int)$sub['idStudentSubscription'];
            $fee  = (float)$sub['fee'];

            if (empty($sub['commencingDate'])) {
                continue; // invalid
            }

            // Full subscription span
            $subStart = new \DateTime($sub['commencingDate']);
            $subEnd   = $sub['endDate']
                ? new \DateTime($sub['endDate'])
                : new \DateTime(); // ongoing if null
            $subEnd->modify('last day of this month');

            if ($subStart > $subEnd) {
                continue; // invalid
            }

            // Dashboard range
            $dashStart = new \DateTime($periodStart);
            $dashEnd   = new \DateTime($periodEnd);

            // Overlap period for "this period"
            $overlapStart = max($subStart, $dashStart);
            $overlapEnd   = min($subEnd, $dashEnd);

            $subPeriod = new \DatePeriod(
                $subStart,
                new \DateInterval('P1M'),
                (clone $subEnd)->modify('+1 day')
            );

            foreach ($subPeriod as $dt) {
                $year  = (int)$dt->format('Y');
                $month = (int)$dt->format('n');

                // Skip holiday months July (7) & August (8)
                if ($month === 7 || $month === 8) {
                    continue;
                }

                $key = "$year-$month";

                if (!isset($paid[$idSS][$key])) {
                    // Always count towards total pending
                    $totalPending += $fee;

                    // Count towards pending_for_period only if in overlap
                    if ($dt >= $overlapStart && $dt <= $overlapEnd) {
                        $pendingForPeriod += $fee;
                    }
                }
            }
        }

        return [
            'total_pending' => $totalPending,
            'pending_for_period' => $pendingForPeriod
        ];
    }

/**
 * Retrieves all payment records for a specific student.
 * Does not join all related tables for efficiency; only returns base payment info.
 * For detailed info, getPaymentDetails should be used.
 *
 * @param int $studentId
 * @return array A list of payment records.
 * @throws PDOException
 */
public function getPaymentsByStudentId__(int $studentId): array
{
    $stmt = $this->db->prepare("
        SELECT
            idPayment, amount, month, year, method, payment_reference,
            creation_date as payment_date, payment_type,    
        FROM {$this->table}
        WHERE student_id = :student_id
        ORDER BY creation_date DESC
    ");
    $stmt->execute([':student_id' => $studentId]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * Retrieves a paginated list of all payment records for a specific student.
 *
 * @param int $studentId
 * @param int|null $limit Optional limit for pagination (null for all records)
 * @param int|null $offset Optional offset for pagination
 * @return array A list of payment records.
 */
public function getPaymentsByStudentId(int $studentId, ?int $limit = null, ?int $offset = null): array
{
    // The query now includes LIMIT and OFFSET for pagination
    $sql = "
    SELECT 
    p.idPayment,
    p.idPayment AS receipt_number,
    p.amount,
    p.month,
    p.year,
    p.method,
    p.payment_reference,
    p.creation_date AS payment_date,
    p.flag,
    p.status,
    p.payment_type,

    -- Individual names for flexible display
    sub.name AS subscription_name,
    CONCAT(
        DATE_FORMAT(ss.commencingDate, '%d %b %Y'), 
        ' - ', 
        COALESCE(DATE_FORMAT(ss.endDate, '%d %b %Y'), 'Ongoing')
    ) AS particular_name,
    COALESCE(mf.name, p.misc_fee_description) AS misc_fee_name,
    smf.description AS misc_fee_details,
    GROUP_CONCAT(DISTINCT b.name SEPARATOR ', ') AS books_purchased,

    -- Combined particular name for simple display
    CASE 
        WHEN p.payment_type = 'subscription' THEN sub.name
        WHEN p.payment_type = 'misc_fee' THEN COALESCE(mf.name, p.misc_fee_description)
        WHEN p.payment_type = 'book_sale' THEN GROUP_CONCAT(DISTINCT b.name SEPARATOR ', ')
        ELSE 'Other'
    END AS particular_display

FROM {$this->table} p

-- Link payment → student_subscription → student
LEFT JOIN student_subscription ss 
       ON p.idStudentSubscription = ss.idStudentSubscription
LEFT JOIN student s
       ON ss.idStudent = s.idStudent

-- Subscription join
LEFT JOIN subscription sub 
       ON ss.idSubscription = sub.idSubscription

-- Miscellaneous fee join
LEFT JOIN student_misc_fees smf 
       ON p.idStudentMiscFee = smf.idStudentMiscFee
LEFT JOIN miscellaneous_fees mf 
       ON smf.idMiscFee = mf.idMiscFee

-- Book sale join
LEFT JOIN payment_books pb 
       ON p.idPayment = pb.idPayment
LEFT JOIN books b 
       ON pb.idBook = b.idBook

-- Resolve the student the same way everywhere: the direct column when it is set,
-- otherwise through whichever link the payment has. Filtering on s.idStudent alone
-- silently dropped every misc-fee and book-sale payment, because those have no
-- subscription to reach the student through.
WHERE COALESCE(p.student_id, ss.idStudent, smf.idStudent) = :student_id
  AND p.flag = 1
GROUP BY p.idPayment
ORDER BY p.creation_date DESC, p.idPayment DESC
    ";

    // Add pagination if limit is provided
    if ($limit !== null) {
        $sql .= " LIMIT :limit";
        if ($offset !== null) {
            $sql .= " OFFSET :offset";
        }
    }

    $stmt = $this->db->prepare($sql);
    // Bind values with their types for security and correctness
    $stmt->bindValue(':student_id', $studentId, PDO::PARAM_INT);
    
    if ($limit !== null) {
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        if ($offset !== null) {
            $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        }
    }
    
    $stmt->execute();
    
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * Returns all completed subscription payments for a given student_subscription ID.
 * Used during subscription correction to identify months that need adjustment records.
 *
 * @param int $studentSubscriptionId
 * @return array  Each row: idPayment, month, year, amount
 */
public function getCompletedPaymentsForSubscription(int $studentSubscriptionId): array
{
    $stmt = $this->db->prepare("
        SELECT idPayment, month, year, amount
        FROM {$this->table}
        WHERE idStudentSubscription = :sub_id
          AND flag   = 1
          AND type   = 1
          AND status <> 'cancelled'
          AND payment_type = 'subscription'
        ORDER BY year, month
    ");
    $stmt->execute([':sub_id' => $studentSubscriptionId]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * Inserts a correction/adjustment payment record.
 * Unlike recordPayment(), this method:
 *   - allows amount = 0 (no-op correction)
 *   - sets type = 2 so the pending calculation ignores the record
 *   - does NOT validate amount > 0
 *
 * @param array $data  Keys: idStudentSubscription, student_id, amount, month, year,
 *                           misc_fee_description, admin_id
 * @return int  ID of the inserted record.
 */
public function recordAdjustmentPayment(array $data): int
{
    $sql = "
        INSERT INTO {$this->table}
            (idStudentSubscription, student_id, amount, month, year,
             method, misc_fee_description, type, flag, status,
             payment_type, admin_id, creation_date, update_date)
        VALUES
            (:sub_id, :student_id, :amount, :month, :year,
             'correction', :description, 2, 1, 'completed',
             'subscription', :admin_id, NOW(), NOW())
    ";
    $stmt = $this->db->prepare($sql);
    $stmt->execute([
        ':sub_id'      => $data['idStudentSubscription'],
        ':student_id'  => $data['student_id'],
        ':amount'      => $data['amount'],
        ':month'       => $data['month'],
        ':year'        => $data['year'],
        ':description' => $data['misc_fee_description'],
        ':admin_id'    => $data['admin_id'] ?? null,
    ]);
    return (int)$this->db->lastInsertId();
}

/**
 * Counts the total number of payment records for a specific student.
 *
 * @param int $studentId
 * @return int The total count.
 */
public function getPaymentCountByStudentId(int $studentId): int
{
    // Must match getPaymentsByStudentId() exactly, or the paginator counts one
    // population and the page displays another.
    $stmt = $this->db->prepare(
        "SELECT COUNT(*)
           FROM {$this->table} p
           LEFT JOIN student_subscription ss ON p.idStudentSubscription = ss.idStudentSubscription
           LEFT JOIN student_misc_fees smf   ON p.idStudentMiscFee = smf.idStudentMiscFee
          WHERE COALESCE(p.student_id, ss.idStudent, smf.idStudent) = :student_id
            AND p.flag = 1"
    );
    $stmt->execute([':student_id' => $studentId]);
    return (int)$stmt->fetchColumn();
}

/**
 * Calculates the total amount paid by a specific student.
 *
 * @param int $studentId
 * @return float The total amount paid.
 */
public function getTotalPaidByStudentId(int $studentId): float
{
    // type = 1 only: type 2 rows are corrections stored as an absolute value, so
    // including them would add credits and debits together as if both were payments.
    $stmt = $this->db->prepare(
        "SELECT COALESCE(SUM(p.amount), 0)
           FROM {$this->table} p
           LEFT JOIN student_subscription ss ON p.idStudentSubscription = ss.idStudentSubscription
           LEFT JOIN student_misc_fees smf   ON p.idStudentMiscFee = smf.idStudentMiscFee
          WHERE COALESCE(p.student_id, ss.idStudent, smf.idStudent) = :student_id
            AND p.flag = 1
            AND p.type = 1"
    );
    $stmt->execute([':student_id' => $studentId]);
    return (float)$stmt->fetchColumn();
}

}