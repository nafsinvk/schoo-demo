<?php

namespace App\Models;

use PDO;
use PDOException;

class BankReconciliation
{
    private PDO $db;
    private string $table = 'bank_reconciliation';

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    /**
     * Get unreconciled payments with filters
     *
     * @param array $filters Filter criteria (search, class, dateFrom, dateTo)
     * @return array List of unreconciled payments with student details
     */
    public function getUnreconciledPayments(array $filters = []): array
    {
        $sql = "SELECT 
                    p.idPayment,
                    p.amount,
                    p.payment_type,
                    p.method as payment_method,
                    p.payment_reference as transaction_ref,
                    p.transaction_date,
                    p.creation_date as system_date,
                    p.year,
                    p.month,
                    CASE
                        WHEN p.payment_type = 'misc_fee' AND mf.name IS NOT NULL THEN
                            CONCAT(mf.name, IF(smf.description IS NOT NULL AND smf.description != '',
                                               CONCAT(' \u2014 ', smf.description), ''))
                        WHEN p.payment_type = 'book_sale' THEN 'Book Sale'
                        WHEN p.misc_fee_description != '' THEN p.misc_fee_description
                        ELSE 'Subscription Payment'
                    END AS description,
                    s.idStudent,
                    s.gRNumber,
                    s.name as student_name,
                    par.name as parent_name,
                    par.phone as parent_phone,
                    c.name as class_name,
                    c.idClasses,
                    CASE WHEN com.id IS NOT NULL THEN 1 ELSE 0 END AS is_online_month
                FROM payment p
                LEFT JOIN bank_reconciliation br ON p.idPayment = br.idPayment
                LEFT JOIN student s ON p.student_id = s.idStudent
                LEFT JOIN parents par ON s.idParents = par.idParents
                LEFT JOIN student_subscription ss ON p.idStudentSubscription = ss.idStudentSubscription
                -- Latest class per subscription. The previous form grouped by
                -- idStudentSubscription while selecting a non-aggregated idClasses,
                -- which MySQL rejects under ONLY_FULL_GROUP_BY: the whole query failed
                -- and the page silently showed no data. ROW_NUMBER picks one row
                -- deterministically and is valid on both MySQL and MariaDB.
                LEFT JOIN (
                    SELECT idStudentSubscription, idClasses
                    FROM (
                        SELECT sc1.idStudentSubscription,
                               sc1.idClasses,
                               ROW_NUMBER() OVER (
                                   PARTITION BY sc1.idStudentSubscription
                                   ORDER BY COALESCE(sc1.endDate, '0000-01-01') DESC, sc1.idClasses DESC
                               ) AS rn
                        FROM student_class sc1
                        WHERE sc1.idStudentSubscription IS NOT NULL
                    ) ranked
                    WHERE rn = 1
                ) sc ON sc.idStudentSubscription = ss.idStudentSubscription
                LEFT JOIN classes c ON sc.idClasses = c.idClasses
                LEFT JOIN class_online_month com
                    ON com.idClass = sc.idClasses
                   AND com.month = p.month
                   AND com.year  = p.year
                LEFT JOIN student_misc_fees smf ON p.idStudentMiscFee = smf.idStudentMiscFee
                LEFT JOIN miscellaneous_fees mf  ON smf.idMiscFee = mf.idMiscFee
                WHERE br.id IS NULL
                    AND p.status <> 'cancelled'";

        $params = [];

        // Date range filter (default to last 30 days)
        if (!empty($filters['dateFrom'])) {
            $sql .= " AND DATE(p.creation_date) >= :dateFrom";
            $params[':dateFrom'] = $filters['dateFrom'];
        } else {
            $sql .= " AND p.creation_date >= DATE_SUB(NOW(), INTERVAL 30 DAY)";
        }

        if (!empty($filters['dateTo'])) {
            $sql .= " AND DATE(p.creation_date) <= :dateTo";
            $params[':dateTo'] = $filters['dateTo'];
        }

        // Search filter (GR, Name, Phone)
        if (!empty($filters['search'])) {
            $searchTerm = '%' . $filters['search'] . '%';
            $sql .= " AND (s.gRNumber LIKE :search1 OR s.name LIKE :search2 OR par.phone LIKE :search3 OR par.name LIKE :search4 OR p.payment_reference LIKE :search5)";
            $params[':search1'] = $searchTerm;
            $params[':search2'] = $searchTerm;
            $params[':search3'] = $searchTerm;
            $params[':search4'] = $searchTerm;
            $params[':search5'] = $searchTerm;
        }

        // Class filter
        if (!empty($filters['classId']) && $filters['classId'] !== 'all') {
            $sql .= " AND c.idClasses = :classId";
            $params[':classId'] = $filters['classId'];
        }

        // Payment method filter
        if (!empty($filters['paymentMethod']) && $filters['paymentMethod'] !== 'all') {
            $sql .= " AND p.method = :paymentMethod";
            $params[':paymentMethod'] = $filters['paymentMethod'];
        }

        $sql .= " ORDER BY p.creation_date DESC";

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Get reconciled payments with filters
     *
     * @param array $filters Filter criteria (search, class, dateFrom, dateTo)
     * @return array List of reconciled payments with reconciliation details
     */
    public function getReconciledPayments(array $filters = []): array
    {
        $sql = "SELECT 
                    p.idPayment,
                    p.amount,
                    p.payment_type,
                    p.method as payment_method,
                    p.payment_reference as transaction_ref,
                    p.transaction_date,
                    p.creation_date as system_date,
                    p.year,
                    p.month,
                    CASE
                        WHEN p.payment_type = 'misc_fee' AND mf.name IS NOT NULL THEN
                            CONCAT(mf.name, IF(smf.description IS NOT NULL AND smf.description != '',
                                               CONCAT(' \u2014 ', smf.description), ''))
                        WHEN p.payment_type = 'book_sale' THEN 'Book Sale'
                        WHEN p.misc_fee_description != '' THEN p.misc_fee_description
                        ELSE 'Subscription Payment'
                    END AS description,
                    s.idStudent,
                    s.gRNumber,
                    s.name as student_name,
                    par.name as parent_name,
                    par.phone as parent_phone,
                    c.name as class_name,
                    c.idClasses,
                    br.reconciliation_date,
                    br.reconciliation_comment,
                    COALESCE(ra.name, st.name, CONCAT('User #', br.reconciled_by)) as reconciled_by_name,
                    st.idStaff as reconciled_by_id,
                    CASE WHEN com.id IS NOT NULL THEN 1 ELSE 0 END AS is_online_month
                FROM payment p
                INNER JOIN bank_reconciliation br ON p.idPayment = br.idPayment
                LEFT JOIN student s ON p.student_id = s.idStudent
                LEFT JOIN parents par ON s.idParents = par.idParents
                -- reconciled_by holds an rs_admins.id (see markAsReconciled), so resolve
                -- the admin first and keep the staff join as a fallback for any row
                -- that genuinely carries a staff id.
                LEFT JOIN rs_admins ra ON br.reconciled_by = ra.id
                LEFT JOIN staff st ON br.reconciled_by = st.idStaff
                LEFT JOIN student_subscription ss ON p.idStudentSubscription = ss.idStudentSubscription
                -- Latest class per subscription. The previous form grouped by
                -- idStudentSubscription while selecting a non-aggregated idClasses,
                -- which MySQL rejects under ONLY_FULL_GROUP_BY: the whole query failed
                -- and the page silently showed no data. ROW_NUMBER picks one row
                -- deterministically and is valid on both MySQL and MariaDB.
                LEFT JOIN (
                    SELECT idStudentSubscription, idClasses
                    FROM (
                        SELECT sc1.idStudentSubscription,
                               sc1.idClasses,
                               ROW_NUMBER() OVER (
                                   PARTITION BY sc1.idStudentSubscription
                                   ORDER BY COALESCE(sc1.endDate, '0000-01-01') DESC, sc1.idClasses DESC
                               ) AS rn
                        FROM student_class sc1
                        WHERE sc1.idStudentSubscription IS NOT NULL
                    ) ranked
                    WHERE rn = 1
                ) sc ON sc.idStudentSubscription = ss.idStudentSubscription
                LEFT JOIN classes c ON sc.idClasses = c.idClasses
                LEFT JOIN class_online_month com
                    ON com.idClass = sc.idClasses
                   AND com.month = p.month
                   AND com.year  = p.year
                LEFT JOIN student_misc_fees smf ON p.idStudentMiscFee = smf.idStudentMiscFee
                LEFT JOIN miscellaneous_fees mf  ON smf.idMiscFee = mf.idMiscFee
                WHERE br.is_reconciled = 1";

        $params = [];

        // Date range filter — applied to the chosen date column
        $dateColumn = match($filters['dateType'] ?? 'reconciliation_date') {
            'transaction_date' => 'p.transaction_date',
            'system_date'      => 'p.creation_date',
            default            => 'br.reconciliation_date',
        };

        if (!empty($filters['dateFrom'])) {
            // NULL transaction_date rows are naturally excluded by the DATE() comparison
            $sql .= " AND DATE($dateColumn) >= :dateFrom";
            $params[':dateFrom'] = $filters['dateFrom'];
        }

        if (!empty($filters['dateTo'])) {
            $sql .= " AND DATE($dateColumn) <= :dateTo";
            $params[':dateTo'] = $filters['dateTo'];
        }

        // Search filter
        if (!empty($filters['search'])) {
            $searchTerm = '%' . $filters['search'] . '%';
            $sql .= " AND (s.gRNumber LIKE :search1 OR s.name LIKE :search2 OR par.phone LIKE :search3 OR par.name LIKE :search4 OR p.payment_reference LIKE :search5)";
            $params[':search1'] = $searchTerm;
            $params[':search2'] = $searchTerm;
            $params[':search3'] = $searchTerm;
            $params[':search4'] = $searchTerm;
            $params[':search5'] = $searchTerm;
        }

        // Class filter
        if (!empty($filters['classId']) && $filters['classId'] !== 'all') {
            $sql .= " AND c.idClasses = :classId";
            $params[':classId'] = $filters['classId'];
        }

        // Payment method filter
        if (!empty($filters['paymentMethod']) && $filters['paymentMethod'] !== 'all') {
            $sql .= " AND p.method = :paymentMethod";
            $params[':paymentMethod'] = $filters['paymentMethod'];
        }

        $sql .= " ORDER BY br.reconciliation_date DESC";

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Mark a payment as reconciled
     *
     * @param int $paymentId Payment ID to reconcile
     * @param int $staffId Staff ID performing reconciliation
     * @param string|null $comment Optional reconciliation comment
     * @return bool Success status
     */
    public function markAsReconciled(int $paymentId, int $staffId, ?string $comment = null): bool
    {
        try {
            $sql = "INSERT INTO {$this->table} 
                    (idPayment, reconciled_by, reconciliation_comment, reconciliation_date, is_reconciled)
                    VALUES (:paymentId, :staffId, :comment, NOW(), 1)";

            $stmt = $this->db->prepare($sql);
            return $stmt->execute([
                ':paymentId' => $paymentId,
                ':staffId' => $staffId,
                ':comment' => $comment
            ]);
        } catch (PDOException $e) {
            error_log("Reconciliation error: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Bulk mark multiple payments as reconciled
     *
     * @param array $paymentIds Array of payment IDs
     * @param int $staffId Staff ID performing reconciliation
     * @param string|null $comment Optional reconciliation comment
     * @return array ['success' => count, 'failed' => count]
     */
    public function bulkMarkAsReconciled(array $paymentIds, int $staffId, ?string $comment = null): array
    {
        $success = 0;
        $failed = 0;

        $this->db->beginTransaction();

        try {
            foreach ($paymentIds as $paymentId) {
                if ($this->markAsReconciled($paymentId, $staffId, $comment)) {
                    $success++;
                } else {
                    $failed++;
                }
            }

            $this->db->commit();
        } catch (PDOException $e) {
            $this->db->rollBack();
            error_log("Bulk reconciliation error: " . $e->getMessage());
            return ['success' => 0, 'failed' => count($paymentIds)];
        }

        return ['success' => $success, 'failed' => $failed];
    }

    /**
     * Check if a payment is already reconciled
     *
     * @param int $paymentId Payment ID to check
     * @return bool True if reconciled, false otherwise
     */
    public function isReconciled(int $paymentId): bool
    {
        $sql = "SELECT COUNT(*) FROM {$this->table} WHERE idPayment = :paymentId";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':paymentId' => $paymentId]);

        return $stmt->fetchColumn() > 0;
    }

    /**
     * Get reconciliation statistics
     *
     * @param array $filters Optional date filters
     * @return array Statistics array
     */
    public function getReconciliationStats(array $filters = []): array
    {
        $sql = "SELECT 
                    COUNT(DISTINCT p.idPayment) as total_payments,
                    COUNT(DISTINCT br.id) as reconciled_count,
                    COUNT(DISTINCT p.idPayment) - COUNT(DISTINCT br.id) as pending_count,
                    SUM(CASE WHEN br.id IS NOT NULL THEN p.amount ELSE 0 END) as reconciled_amount,
                    SUM(CASE WHEN br.id IS NULL THEN p.amount ELSE 0 END) as pending_amount
                FROM payment p
                LEFT JOIN bank_reconciliation br ON p.idPayment = br.idPayment
                -- Same joins as the listing, so the tiles can honour the same filters.
                LEFT JOIN student_subscription ss ON p.idStudentSubscription = ss.idStudentSubscription
                LEFT JOIN student s ON ss.idStudent = s.idStudent
                LEFT JOIN parents par ON s.idParents = par.idParents
                LEFT JOIN (
                    SELECT idStudentSubscription, idClasses
                    FROM (
                        SELECT sc1.idStudentSubscription,
                               sc1.idClasses,
                               ROW_NUMBER() OVER (
                                   PARTITION BY sc1.idStudentSubscription
                                   ORDER BY COALESCE(sc1.endDate, '0000-01-01') DESC, sc1.idClasses DESC
                               ) AS rn
                        FROM student_class sc1
                        WHERE sc1.idStudentSubscription IS NOT NULL
                    ) ranked
                    WHERE rn = 1
                ) sc ON sc.idStudentSubscription = ss.idStudentSubscription
                WHERE p.status <> 'cancelled'";

        $params = [];

        // Date filter
        if (!empty($filters['dateFrom'])) {
            $sql .= " AND DATE(p.creation_date) >= :dateFrom";
            $params[':dateFrom'] = $filters['dateFrom'];
        } else {
            $sql .= " AND p.creation_date >= DATE_SUB(NOW(), INTERVAL 30 DAY)";
        }

        if (!empty($filters['dateTo'])) {
            $sql .= " AND DATE(p.creation_date) <= :dateTo";
            $params[':dateTo'] = $filters['dateTo'];
        }

        // The tiles must describe the same rows as the table underneath them.
        if (!empty($filters['search'])) {
            $sql .= " AND (s.gRNumber LIKE :s1 OR s.name LIKE :s2 OR par.phone LIKE :s3
                           OR par.name LIKE :s4 OR p.payment_reference LIKE :s5)";
            $term = '%' . $filters['search'] . '%';
            $params[':s1'] = $term; $params[':s2'] = $term; $params[':s3'] = $term;
            $params[':s4'] = $term; $params[':s5'] = $term;
        }

        if (!empty($filters['classId']) && $filters['classId'] !== 'all') {
            $sql .= " AND sc.idClasses = :classId";
            $params[':classId'] = $filters['classId'];
        }

        if (!empty($filters['paymentMethod']) && $filters['paymentMethod'] !== 'all') {
            $sql .= " AND p.method = :paymentMethod";
            $params[':paymentMethod'] = $filters['paymentMethod'];
        }

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
    }

    /**
     * Unmark a reconciliation (for corrections)
     *
     * @param int $paymentId Payment ID to unreconcile
     * @return bool Success status
     */
    public function unmarkReconciliation(int $paymentId): bool
    {
        try {
            $sql = "DELETE FROM {$this->table} WHERE idPayment = :paymentId";
            $stmt = $this->db->prepare($sql);
            return $stmt->execute([':paymentId' => $paymentId]);
        } catch (PDOException $e) {
            error_log("Unmark reconciliation error: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Get reconciliation details for a specific payment
     *
     * @param int $paymentId Payment ID
     * @return array|null Reconciliation details or null if not found
     */
    public function getReconciliationDetails(int $paymentId): ?array
    {
        $sql = "SELECT 
                    br.*,
                    COALESCE(ra.name, st.name, CONCAT('User #', br.reconciled_by)) as reconciled_by_name,
                    COALESCE(ra.email, st.email) as reconciled_by_email
                FROM {$this->table} br
                -- reconciled_by holds an rs_admins.id (see markAsReconciled), so resolve
                -- the admin first and keep the staff join as a fallback for any row
                -- that genuinely carries a staff id.
                LEFT JOIN rs_admins ra ON br.reconciled_by = ra.id
                LEFT JOIN staff st ON br.reconciled_by = st.idStaff
                WHERE br.idPayment = :paymentId";

        $stmt = $this->db->prepare($sql);
        $stmt->execute([':paymentId' => $paymentId]);

        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        return $result ?: null;
    }
}
