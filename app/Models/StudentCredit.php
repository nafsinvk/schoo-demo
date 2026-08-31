<?php

namespace App\Models;

use PDO;
use RuntimeException;

/**
 * A student's advance-credit account.
 *
 * Append-only and signed: a positive entry puts money on account, a negative one
 * spends it. The balance is always derived from the entries, never stored, so it
 * cannot drift away from the history that explains it.
 */
class StudentCredit
{
    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    /** What the student currently has on account. Never negative in practice. */
    public function balance(int $studentId): float
    {
        $stmt = $this->db->prepare(
            "SELECT COALESCE(SUM(amount), 0) FROM student_credit WHERE idStudent = :s"
        );
        $stmt->execute([':s' => $studentId]);

        return round((float)$stmt->fetchColumn(), 3);
    }

    /**
     * The balance, locked for the duration of the caller's transaction.
     *
     * Two admins collecting from the same student at the same moment would otherwise
     * both read the same credit and both spend it. FOR UPDATE makes the second wait.
     */
    public function balanceForUpdate(int $studentId): float
    {
        $stmt = $this->db->prepare(
            "SELECT COALESCE(SUM(amount), 0) FROM student_credit WHERE idStudent = :s FOR UPDATE"
        );
        $stmt->execute([':s' => $studentId]);

        return round((float)$stmt->fetchColumn(), 3);
    }

    /**
     * Puts money on account — the parent handed over more than was due.
     *
     * @param float $amount positive
     */
    public function addAdvance(int $studentId, float $amount, ?int $paymentId, string $description, ?int $adminId): int
    {
        if ($amount <= 0) {
            throw new RuntimeException('An advance must be a positive amount.');
        }

        return $this->insert($studentId, 'advance', round($amount, 3), $paymentId, $description, $adminId);
    }

    /**
     * Spends credit against a fee.
     *
     * @param float $amount positive; stored negative.
     */
    public function apply(int $studentId, float $amount, ?int $paymentId, string $description, ?int $adminId): int
    {
        if ($amount <= 0) {
            throw new RuntimeException('An applied credit must be a positive amount.');
        }

        return $this->insert($studentId, 'applied', -round($amount, 3), $paymentId, $description, $adminId);
    }

    /** A correction made by hand. Sign is the caller's to decide. */
    public function adjust(int $studentId, float $amount, string $description, ?int $adminId): int
    {
        return $this->insert($studentId, 'adjustment', round($amount, 3), null, $description, $adminId);
    }

    private function insert(int $studentId, string $type, float $amount, ?int $paymentId, string $description, ?int $adminId): int
    {
        $stmt = $this->db->prepare("
            INSERT INTO student_credit (idStudent, entry_type, amount, idPayment, description, created_by, created_at)
            VALUES (:s, :t, :a, :p, :d, :by, NOW())
        ");
        $stmt->execute([
            ':s'  => $studentId,
            ':t'  => $type,
            ':a'  => $amount,
            ':p'  => $paymentId,
            ':d'  => mb_substr($description, 0, 255),
            ':by' => $adminId ?: null,
        ]);

        return (int)$this->db->lastInsertId();
    }

    /**
     * Statement for one student, newest first.
     *
     * @return array<int,array>
     */
    public function history(int $studentId, int $limit = 50): array
    {
        $stmt = $this->db->prepare("
            SELECT c.*, COALESCE(a.name, a.username) AS created_by_name
            FROM student_credit c
            LEFT JOIN rs_admins a ON a.id = c.created_by
            WHERE c.idStudent = :s
            ORDER BY c.id DESC
            LIMIT :lim
        ");
        $stmt->bindValue(':s', $studentId, PDO::PARAM_INT);
        $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Balances for many students at once, for list screens.
     *
     * @param array<int,int> $studentIds
     * @return array<int,float> studentId => balance
     */
    public function balancesFor(array $studentIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $studentIds))));
        if (!$ids) {
            return [];
        }

        $in = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $this->db->prepare(
            "SELECT idStudent, COALESCE(SUM(amount), 0) AS bal
               FROM student_credit
              WHERE idStudent IN ($in)
              GROUP BY idStudent
             HAVING bal <> 0"
        );
        $stmt->execute($ids);

        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $out[(int)$r['idStudent']] = round((float)$r['bal'], 3);
        }

        return $out;
    }
}
