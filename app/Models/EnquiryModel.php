<?php

namespace App\Models;

use PDO;

class EnquiryModel
{
    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    // ------------------------------------------------------------------ //
    //  Enquiry CRUD                                                        //
    // ------------------------------------------------------------------ //

    public function create(array $data): int
    {
        $stmt = $this->db->prepare("
            INSERT INTO enquiries (source, name, phone, email, message)
            VALUES (:source, :name, :phone, :email, :message)
        ");
        $stmt->execute([
            ':source'  => $data['source']  ?? 'website',
            ':name'    => $data['name'],
            ':phone'   => $data['phone'],
            ':email'   => $data['email']   ?? null,
            ':message' => $data['message'],
        ]);
        return (int) $this->db->lastInsertId();
    }

    public function findById(int $id): ?array
    {
        $stmt = $this->db->prepare("SELECT * FROM enquiries WHERE id = :id");
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /**
     * Paginated list with optional status filter.
     */
    public function list(string $status = '', int $page = 1, int $perPage = 20): array
    {
        $offset = ($page - 1) * $perPage;
        $where  = $status ? "WHERE status = :status" : "";

        $countSql = "SELECT COUNT(*) FROM enquiries $where";
        $dataSql  = "SELECT * FROM enquiries $where ORDER BY created_at DESC LIMIT :limit OFFSET :offset";

        $params = $status ? [':status' => $status] : [];

        $countStmt = $this->db->prepare($countSql);
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();

        $dataStmt = $this->db->prepare($dataSql);
        if ($status) {
            $dataStmt->bindValue(':status', $status);
        }
        $dataStmt->bindValue(':limit',  $perPage, PDO::PARAM_INT);
        $dataStmt->bindValue(':offset', $offset,  PDO::PARAM_INT);
        $dataStmt->execute();

        return [
            'items'       => $dataStmt->fetchAll(),
            'total'       => $total,
            'page'        => $page,
            'per_page'    => $perPage,
            'total_pages' => (int) ceil($total / $perPage),
        ];
    }

    public function updateStatus(int $id, string $status): bool
    {
        $allowed = ['new', 'in_progress', 'closed'];
        if (!in_array($status, $allowed, true)) {
            return false;
        }
        $stmt = $this->db->prepare("UPDATE enquiries SET status = :status WHERE id = :id");
        return $stmt->execute([':status' => $status, ':id' => $id]);
    }

    // ------------------------------------------------------------------ //
    //  Comments                                                            //
    // ------------------------------------------------------------------ //

    public function addComment(int $enquiryId, int $adminId, string $adminName, string $comment, ?string $newStatus = null): int
    {
        if ($newStatus !== null) {
            $this->updateStatus($enquiryId, $newStatus);
        }

        $stmt = $this->db->prepare("
            INSERT INTO enquiry_comments (enquiry_id, admin_id, admin_name, comment, status_changed_to)
            VALUES (:enquiry_id, :admin_id, :admin_name, :comment, :status_changed_to)
        ");
        $stmt->execute([
            ':enquiry_id'        => $enquiryId,
            ':admin_id'          => $adminId,
            ':admin_name'        => $adminName,
            ':comment'           => $comment,
            ':status_changed_to' => $newStatus,
        ]);
        return (int) $this->db->lastInsertId();
    }

    public function getComments(int $enquiryId): array
    {
        $stmt = $this->db->prepare("
            SELECT * FROM enquiry_comments
            WHERE enquiry_id = :id
            ORDER BY created_at ASC
        ");
        $stmt->execute([':id' => $enquiryId]);
        return $stmt->fetchAll();
    }

    public function countNew(): int
    {
        return (int) $this->db->query("SELECT COUNT(*) FROM enquiries WHERE status = 'new'")->fetchColumn();
    }

    public function countByStatus(): array
    {
        $stmt = $this->db->query("
            SELECT status, COUNT(*) AS cnt FROM enquiries GROUP BY status
        ");
        $rows = $stmt->fetchAll();
        $counts = ['new' => 0, 'in_progress' => 0, 'closed' => 0];
        foreach ($rows as $r) {
            $counts[$r['status']] = (int) $r['cnt'];
        }
        return $counts;
    }
}
