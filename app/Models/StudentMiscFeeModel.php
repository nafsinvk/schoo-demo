<?php
namespace App\Models;
use PDO;

class StudentMiscFeeModel
{
    /**
     * What has been collected against a one-off charge.
     *
     * Expects the charge table aliased as `smf`. Type 1 excludes correction rows, and
     * flag 1 excludes reversed ones, matching how the subscription side counts payments.
     */
    public const PAID_ON_CHARGE = "(SELECT COALESCE(SUM(pm.amount), 0)
                                      FROM payment pm
                                     WHERE pm.idStudentMiscFee = smf.idStudentMiscFee
                                       AND pm.flag = 1 AND pm.type = 1)";

    /**
     * What is still owed on it.
     *
     * A charge may now be part paid: payment_id stays NULL until it is settled in full,
     * so it remains in every "unpaid" filter, but the amount owed shrinks as money lands
     * against it. Summing smf.amount instead would report the whole charge as receivable
     * when most of it has been collected.
     */
    public const OUTSTANDING = "GREATEST(0, ROUND(smf.amount - " . self::PAID_ON_CHARGE . ", 3))";

    private PDO $db;
    private string $table = 'student_misc_fees';

    public function __construct(PDO $db) { $this->db = $db; }

    /**
     * Unpaid one-off charges for many students at once, so a class list does not need
     * one query per student. Written-off charges are excluded, as everywhere else.
     *
     * @param array<int,int> $studentIds
     * @return array<int,float> studentId => amount owed
     */
    public function unpaidTotalsFor(array $studentIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $studentIds))));
        if (!$ids) {
            return [];
        }

        $in = implode(',', $ids);   // integers only, cast above
        $rows = $this->db->query("
            SELECT smf.idStudent, COALESCE(SUM(" . self::OUTSTANDING . "), 0) AS total
              FROM {$this->table} smf
             WHERE smf.idStudent IN ($in)
               AND smf.payment_id IS NULL
               AND NOT EXISTS (SELECT 1 FROM student_bad_debt b
                                WHERE b.idStudentMiscFee = smf.idStudentMiscFee
                                  AND b.reversed_at IS NULL)
             GROUP BY smf.idStudent
        ")->fetchAll(PDO::FETCH_ASSOC);

        $out = [];
        foreach ($rows as $r) {
            $out[(int)$r['idStudent']] = round((float)$r['total'], 3);
        }

        return $out;
    }

    /**
     * @param string $badDebtMode exclude (default) | only | all — see App\Models\BadDebt.
     */
    public function getUnpaidMiscFeesForStudent(int $studentId, string $badDebtMode = 'exclude'): array
    {
        // A written-off one-off charge leaves the receivables alongside the months.
        $written = "EXISTS (SELECT 1 FROM student_bad_debt b
                             WHERE b.idStudentMiscFee = smf.idStudentMiscFee
                               AND b.reversed_at IS NULL)";

        $badDebt = match ($badDebtMode) {
            'only' => " AND $written",
            'all'  => '',
            default => " AND NOT $written",
        };

        // amount is overwritten with what is still owed, so callers that already read
        // it — the pending list, the payment screen, the allocator — need no change.
        // charge_amount keeps the original for anywhere that needs to show the full sum.
        $outstanding = self::OUTSTANDING;
        $stmt = $this->db->prepare("
            SELECT smf.*, mf.name as fee_name,
                   smf.amount AS charge_amount,
                   {$outstanding} AS amount
            FROM {$this->table} smf
            JOIN miscellaneous_fees mf ON smf.idMiscFee = mf.idMiscFee
            WHERE smf.idStudent = :student_id AND smf.payment_id IS NULL
              AND {$outstanding} > 0.0005
            $badDebt
            ORDER BY smf.due_date
        ");
        $stmt->execute([':student_id' => $studentId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * What is still owed on one charge, in money.
     *
     * Read after a payment has been written inside the same transaction, to decide
     * whether that payment settled the charge or only part of it.
     */
    public function outstanding(int $studentMiscFeeId): float
    {
        $stmt = $this->db->prepare(
            "SELECT " . self::OUTSTANDING . " AS owed
               FROM {$this->table} smf
              WHERE smf.idStudentMiscFee = :id"
        );
        $stmt->execute([':id' => $studentMiscFeeId]);

        return round((float) $stmt->fetchColumn(), 3);
    }

    // Method to update payment_id when a fee is paid
    public function markAsPaid(int $studentMiscFeeId, int $paymentId): bool
    {
        $stmt = $this->db->prepare("UPDATE {$this->table} SET payment_id = :payment_id WHERE idStudentMiscFee = :id");
        return $stmt->execute([':payment_id' => $paymentId, ':id' => $studentMiscFeeId]);
    }
    
/**
 * Creates a new miscellaneous fee charge for a student.
 *
 * @param int $studentId
 * @param int $miscFeeId
 * @param float $amount
 * @param string $dueDate
 * @param int|null $adminId
 * @return bool True on success, false on failure.
 * @throws PDOException
 */
public function createCharge(int $studentId, int $miscFeeId, float $amount, string $dueDate, ?int $adminId, ?string $description = null): int|false
{
    $sql = "
        INSERT INTO {$this->table} (idStudent, idMiscFee, amount, description, due_date, created_by_admin_id)
        VALUES (:student_id, :misc_fee_id, :amount, :description, :due_date, :admin_id)
    ";
    $stmt = $this->db->prepare($sql);
    $executed = $stmt->execute([
        ':student_id'   => $studentId,
        ':misc_fee_id'  => $miscFeeId,
        ':amount'       => $amount,
        ':description'  => $description,
        ':due_date'     => $dueDate,
        ':admin_id'     => $adminId
    ]);

    if ($executed) {
        return (int)$this->db->lastInsertId(); // Return the new ID on success
    }
    return false;
}
    /**
 * Checks if a specific miscellaneous fee has already been charged to a student in a given year.
 *
 * @param int $studentId
 * @param int $miscFeeId
 * @param int $year
 * @return bool True if the charge already exists, false otherwise.
 */
public function hasChargeForYear(int $studentId, int $miscFeeId, int $year): bool
{
    $stmt = $this->db->prepare("
        SELECT 1
        FROM {$this->table}
        WHERE idStudent = :student_id
          AND idMiscFee = :misc_fee_id
          AND YEAR(due_date) = :year
        LIMIT 1
    ");
    $stmt->execute([
        ':student_id'   => $studentId,
        ':misc_fee_id'  => $miscFeeId,
        ':year'         => $year
    ]);
    return $stmt->fetchColumn() !== false;
}
    
/**
 * Deletes a specific miscellaneous fee charge.
 * It will only delete if the fee has NOT been paid yet (payment_id IS NULL).
 *
 * @param int $studentMiscFeeId The ID of the charge to delete.
 * @return bool True if a row was deleted, false otherwise.
 * @throws PDOException
 */
public function deleteCharge(int $studentMiscFeeId): bool
{
    $sql = "
        DELETE FROM {$this->table}
        WHERE idStudentMiscFee = :charge_id AND payment_id IS NULL
    ";
    $stmt = $this->db->prepare($sql);
    $stmt->execute([':charge_id' => $studentMiscFeeId]);

    // execute() for DELETE returns true on success.
    // rowCount() checks if a row was actually affected.
    return $stmt->rowCount() > 0;
}
    
    /**
 * Fetches the details of a single miscellaneous fee charge by its ID.
 */
public function getChargeById(int $chargeId): ?array
{
    $stmt = $this->db->prepare("
        SELECT smf.idStudentMiscFee, smf.amount, smf.due_date, smf.description,
               mf.name as fee_name
        FROM {$this->table} smf
        JOIN miscellaneous_fees mf ON smf.idMiscFee = mf.idMiscFee
        WHERE smf.idStudentMiscFee = :charge_id
    ");
    $stmt->execute([':charge_id' => $chargeId]);
    return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

/**
 * Creates a one-off custom charge for a student.
 * Unlike createCharge(), this intentionally skips the per-year duplicate check
 * so admins can charge the same fee type more than once in the same year
 * (e.g. a second trip contribution, extra materials, etc.).
 *
 * @param int         $studentId
 * @param int         $miscFeeId         Catalog entry (may be a shared "custom" row)
 * @param float       $amount
 * @param string      $dueDate           YYYY-MM-DD
 * @param int|null    $adminId
 * @param string|null $description       The admin's freeform label/note shown on receipts
 * @return int|false  New idStudentMiscFee on success, false on failure.
 */
public function createOneOffCharge(int $studentId, int $miscFeeId, float $amount, string $dueDate, ?int $adminId, ?string $description = null): int|false
{
    $stmt = $this->db->prepare("
        INSERT INTO {$this->table} (idStudent, idMiscFee, amount, description, due_date, created_by_admin_id)
        VALUES (:student_id, :misc_fee_id, :amount, :description, :due_date, :admin_id)
    ");
    $executed = $stmt->execute([
        ':student_id'   => $studentId,
        ':misc_fee_id'  => $miscFeeId,
        ':amount'       => $amount,
        ':description'  => $description,
        ':due_date'     => $dueDate,
        ':admin_id'     => $adminId,
    ]);
    return $executed ? (int)$this->db->lastInsertId() : false;
}
}