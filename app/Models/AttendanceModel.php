<?php
namespace App\Models;
use PDO;

class AttendanceModel
{
    private PDO $db;
    private string $table = 'attendance';

    public function __construct(PDO $db) { $this->db = $db; }

    /**
     * Inserts a new attendance record or updates an existing one for the same student, class, and date.
     *
     * @param array $attendanceData Associative array of data to save.
     * @return bool True on success, false on failure.
     */
    public function saveOrUpdate(array $attendanceData): bool
    {
        $sql = "
            INSERT INTO {$this->table} (idStudent, idClass, idStaff, attendance_date, status, remarks)
            VALUES (:student_id, :class_id, :staff_id, :date, :status, :remarks)
            ON DUPLICATE KEY UPDATE
                status = VALUES(status),
                remarks = VALUES(remarks),
                idStaff = VALUES(idStaff), -- Also update who last marked the attendance
                updated_at = NOW()
        ";
        $stmt = $this->db->prepare($sql);

        // --- THE FIX: Return the result of the execute() call ---
        return $stmt->execute($attendanceData);
    }
}