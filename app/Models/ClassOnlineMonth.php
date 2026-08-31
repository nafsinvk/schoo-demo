<?php

namespace App\Models;

use PDO;

class ClassOnlineMonth
{
    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    /**
     * All online months, with class name, admin who created, and a flag indicating
     * whether any completed payments have already been recorded for that class/month/year.
     * Optionally filtered by month and/or year.
     */
    public function getAll(?int $filterMonth = null, ?int $filterYear = null): array
    {
        $conditions = [];
        $params     = [];

        if ($filterMonth !== null) {
            $conditions[] = 'com.month = :filter_month';
            $params[':filter_month'] = $filterMonth;
        }
        if ($filterYear !== null) {
            $conditions[] = 'com.year = :filter_year';
            $params[':filter_year'] = $filterYear;
        }

        $whereClause = $conditions ? ('WHERE ' . implode(' AND ', $conditions)) : '';

        $sql = "
            SELECT com.*, cl.name AS class_name,
                   a.name AS created_by_name,
                   CASE WHEN EXISTS (
                       SELECT 1
                       FROM payment p
                       INNER JOIN student_class sc
                           ON sc.idStudentSubscription = p.idStudentSubscription
                          AND sc.flag = 1
                       WHERE sc.idClasses = com.idClass
                         AND p.month      = com.month
                         AND p.year       = com.year
                         AND p.status     <> 'cancelled'
                   ) THEN 1 ELSE 0 END AS has_payments
            FROM class_online_month com
            JOIN classes cl ON com.idClass = cl.idClasses
            LEFT JOIN rs_admins a ON com.created_by = a.id
            {$whereClause}
            ORDER BY com.year DESC, com.month DESC, cl.name ASC
        ";

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Returns true if any completed payment exists for the class/month/year
     * associated with the given online month entry id.
     */
    public function hasLinkedPayments(int $id): bool
    {
        $stmt = $this->db->prepare("
            SELECT CASE WHEN EXISTS (
                SELECT 1
                FROM class_online_month com
                INNER JOIN payment p
                    ON p.month  = com.month
                   AND p.year   = com.year
                INNER JOIN student_class sc
                    ON sc.idStudentSubscription = p.idStudentSubscription
                   AND sc.idClasses             = com.idClass
                   AND sc.flag                  = 1
                WHERE com.id     = :id
                  AND p.status   <> 'cancelled'
            ) THEN 1 ELSE 0 END
        ");
        $stmt->execute([':id' => $id]);
        return (bool) $stmt->fetchColumn();
    }

    /**
     * All online months for a specific class.
     */
    public function getByClassId(int $classId): array
    {
        $stmt = $this->db->prepare("
            SELECT * FROM class_online_month
            WHERE idClass = :class_id
            ORDER BY year DESC, month DESC
        ");
        $stmt->execute([':class_id' => $classId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Check whether a given class/month/year is flagged online.
     */
    public function isOnlineMonth(int $classId, int $month, int $year): bool
    {
        $stmt = $this->db->prepare("
            SELECT COUNT(*) FROM class_online_month
            WHERE idClass = :class_id AND month = :month AND year = :year
        ");
        $stmt->execute([':class_id' => $classId, ':month' => $month, ':year' => $year]);
        return (int)$stmt->fetchColumn() > 0;
    }

    /**
     * Mark a class month as online.
     *
     * @throws \PDOException on duplicate (SQLSTATE 23000)
     */
    public function create(int $classId, int $month, int $year, ?string $note, ?int $adminId): void
    {
        $stmt = $this->db->prepare("
            INSERT INTO class_online_month (idClass, month, year, note, created_by)
            VALUES (:class_id, :month, :year, :note, :created_by)
        ");
        $stmt->execute([
            ':class_id'   => $classId,
            ':month'      => $month,
            ':year'       => $year,
            ':note'       => $note,
            ':created_by' => $adminId,
        ]);
    }

    /**
     * Remove an online month entry by its PK.
     */
    public function delete(int $id): bool
    {
        $stmt = $this->db->prepare("DELETE FROM class_online_month WHERE id = :id");
        return $stmt->execute([':id' => $id]);
    }
}
