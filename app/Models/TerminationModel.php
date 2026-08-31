<?php
namespace App\Models;

use PDO;

class TerminationModel
{
    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    /**
     * Create a new termination request.
     */
    public function create(array $data): int
    {
        $stmt = $this->db->prepare("
            INSERT INTO termination_request
                (idStudent, requested_by, requested_date, effective_end_date, reason, status)
            VALUES
                (:idStudent, :requested_by, :requested_date, :effective_end_date, :reason, :status)
        ");
        $stmt->execute([
            ':idStudent'          => $data['idStudent'],
            ':requested_by'       => $data['requested_by'],
            ':requested_date'     => $data['requested_date'],
            ':effective_end_date' => $data['effective_end_date'],
            ':reason'             => $data['reason'] ?? null,
            ':status'             => $data['status'] ?? 'pending',
        ]);
        return (int) $this->db->lastInsertId();
    }

    /**
     * Get all pending requests (admin list view).
     */
    public function getPendingRequests(): array
    {
        $stmt = $this->db->prepare("
            SELECT tr.*, s.name AS student_name, s.gRNumber,
                   p.name AS parent_name, p.email AS parent_email
            FROM termination_request tr
            JOIN student s ON tr.idStudent = s.idStudent
            LEFT JOIN parents p ON s.idParents = p.idParents
            WHERE tr.status = 'pending'
            ORDER BY tr.created_at ASC
        ");
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Terminations that have been applied, newest first — the list a reversal starts from.
     *
     * Reversed ones are included so the page shows that an undo happened rather than the
     * record simply vanishing.
     *
     * @return array<int,array>
     */
    public function getProcessedRequests(int $limit = 100): array
    {
        $stmt = $this->db->prepare("
            SELECT tr.*, s.name AS student_name, s.gRNumber,
                   p.name AS parent_name, p.email AS parent_email,
                   COALESCE(a.name, a.username) AS reviewed_by_name,
                   COALESCE(r.name, r.username) AS reversed_by_name
            FROM termination_request tr
            JOIN student s ON tr.idStudent = s.idStudent
            LEFT JOIN parents p   ON s.idParents = p.idParents
            LEFT JOIN rs_admins a ON a.id = tr.reviewed_by
            LEFT JOIN rs_admins r ON r.id = tr.reversed_by
            WHERE tr.status IN ('approved', 'reversed')
            ORDER BY tr.reviewed_at DESC, tr.id DESC
            LIMIT :lim
        ");
        $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Get pending or approved request for a student (latest).
     */
    public function getActiveRequestForStudent(int $studentId): ?array
    {
        $stmt = $this->db->prepare("
            SELECT * FROM termination_request
            WHERE idStudent = :id
              AND status IN ('pending', 'approved')
            ORDER BY created_at DESC
            LIMIT 1
        ");
        $stmt->execute([':id' => $studentId]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /**
     * Get the approved/completed termination for a student (for display).
     */
    public function getApprovedTermination(int $studentId): ?array
    {
        $stmt = $this->db->prepare("
            SELECT * FROM termination_request
            WHERE idStudent = :id AND status = 'approved'
            ORDER BY effective_end_date DESC
            LIMIT 1
        ");
        $stmt->execute([':id' => $studentId]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /**
     * Get all requests for a student (history).
     */
    public function getAllForStudent(int $studentId): array
    {
        $stmt = $this->db->prepare("
            SELECT * FROM termination_request
            WHERE idStudent = :id
            ORDER BY created_at DESC
        ");
        $stmt->execute([':id' => $studentId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Count requests currently awaiting admin action.
     */
    public function countPending(): int
    {
        $stmt = $this->db->query("SELECT COUNT(*) FROM termination_request WHERE status = 'pending'");
        return (int) $stmt->fetchColumn();
    }

    /**
     * Approve a pending request.
     * Optionally update the effective_end_date and store an admin comment.
     */
    public function approve(
        int    $id,
        int    $adminId,
        bool   $overpaymentFlagged = false,
        ?string $effectiveEndDate  = null,
        ?string $adminComment      = null
    ): bool {
        $extraSet = '';
        $params   = [
            ':id'      => $id,
            ':admin_id' => $adminId,
            ':flagged'  => $overpaymentFlagged ? 1 : 0,
        ];

        if ($effectiveEndDate !== null) {
            $extraSet .= ', effective_end_date = :effective_end_date';
            $params[':effective_end_date'] = $effectiveEndDate;
        }
        if ($adminComment !== null) {
            $extraSet .= ', admin_comment = :admin_comment';
            $params[':admin_comment'] = $adminComment;
        }

        $stmt = $this->db->prepare("
            UPDATE termination_request
            SET status = 'approved',
                reviewed_by = :admin_id,
                reviewed_at = NOW(),
                overpayment_flagged = :flagged
                {$extraSet},
                updated_at = NOW()
            WHERE id = :id AND status = 'pending'
        ");
        $stmt->execute($params);
        return $stmt->rowCount() > 0;
    }

    /**
     * Reject a pending request.
     */
    public function reject(int $id, int $adminId, string $reason): bool
    {
        $stmt = $this->db->prepare("
            UPDATE termination_request
            SET status = 'rejected',
                reviewed_by = :admin_id,
                reviewed_at = NOW(),
                rejection_reason = :reason,
                updated_at = NOW()
            WHERE id = :id AND status = 'pending'
        ");
        $stmt->execute([
            ':id'      => $id,
            ':admin_id' => $adminId,
            ':reason'  => $reason,
        ]);
        return $stmt->rowCount() > 0;
    }

    /**
     * Mark parent notification as sent.
     */
    public function markNotified(int $id): void
    {
        $this->db->prepare("UPDATE termination_request SET parent_notified = 1 WHERE id = ?")
                 ->execute([$id]);
    }

    /**
     * Find a request by its ID (with student/parent info).
     */
    public function findById(int $id): ?array
    {
        $stmt = $this->db->prepare("
            SELECT tr.*, s.name AS student_name, s.gRNumber,
                   p.name AS parent_name, p.email AS parent_email, p.idParents
            FROM termination_request tr
            JOIN student s ON tr.idStudent = s.idStudent
            LEFT JOIN parents p ON s.idParents = p.idParents
            WHERE tr.id = :id
        ");
        $stmt->execute([':id' => $id]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /**
     * Get terminated students in a given class (for teacher view).
     * A student is "terminated" if there is an approved termination_request
     *   whose effective_end_date is in the past and the student_class row exists.
     */
    public function getTerminatedStudentsInClass(int $classId): array
    {
        $stmt = $this->db->prepare("
            SELECT DISTINCT
                s.idStudent,
                s.name AS student_name,
                s.gRNumber,
                p.name AS parent_name,
                p.phone AS parent_phone,
                p.whatsapp AS parent_whatsapp,
                tr.effective_end_date AS terminated_on,
                tr.reason AS termination_reason
            FROM termination_request tr
            JOIN student s ON tr.idStudent = s.idStudent
            LEFT JOIN parents p ON s.idParents = p.idParents
            JOIN student_class sc ON s.idStudent = sc.idStudent AND sc.idClasses = :class_id
            WHERE tr.status = 'approved'
              AND tr.effective_end_date < CURDATE()
            ORDER BY tr.effective_end_date DESC, s.name ASC
        ");
        $stmt->execute([':class_id' => $classId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}
