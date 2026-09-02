<?php
namespace App\Models; // Use backslash for namespace

use PDO;
use PDOException;

class ClassModel
{
    private PDO $db;
    private string $table = 'classes';

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }
    public function findById(int $classId): ?array {
        $stmt = $this->db->prepare("
            SELECT c.*, s.name AS class_teacher_name
            FROM {$this->table} c
            LEFT JOIN staff s ON c.idStaff = s.idStaff
            WHERE c.idClasses = ?
        ");
        $stmt->execute([$classId]);
        return $stmt->fetch() ?: null;
    }

    public function getAllClasses(string $statusFilter = 'active'): array
    {
        $sql = "SELECT c.idClasses, c.name, c.periods_per_day, c.weekdays, c.is_active 
                FROM {$this->table} c";
            if ($statusFilter === 'active') {
            $sql .= " WHERE c.is_active = 1";
        } elseif ($statusFilter === 'inactive') {
            $sql .= " WHERE c.is_active = 0";
        }
        
        $sql .= " ORDER BY c.name";
        $stmt = $this->db->prepare($sql);
        $stmt->execute();
        return $stmt->fetchAll();
    }
    /**
     * The day-schedule fields, normalised.
     *
     * Times arrive from an <input type="time"> as "HH:MM" or as an empty string when the
     * admin has left them blank; empty must become NULL rather than '00:00', or a class
     * with no schedule would look like one that starts at midnight. A break is only a
     * break if it has both a position and a length.
     */
    private function scheduleFields(array $data): array
    {
        $time = static fn(?string $v): ?string => ($v = trim((string) $v)) === '' ? null : $v;

        $after   = (int) ($data['break_after_period'] ?? 0);
        $minutes = (int) ($data['break_minutes'] ?? 0);
        if ($after < 1 || $minutes < 1) {
            $after = 0;
            $minutes = 0;
        }

        return [
            ':start_time'         => $time($data['start_time'] ?? null),
            ':end_time'           => $time($data['end_time'] ?? null),
            ':break_after_period' => $after ?: null,
            ':break_minutes'      => $minutes,
        ];
    }

    public function create(array $data): bool {
        $data['weekdays'] = implode(',', $data['weekdays'] ?? []); // Convert array to string
        $sql = "INSERT INTO {$this->table}
                    (name, is_active, periods_per_day, weekdays,
                     start_time, end_time, break_after_period, break_minutes,
                     idBookSet, idCourse)
                VALUES (:name, :is_active, :periods_per_day, :weekdays,
                        :start_time, :end_time, :break_after_period, :break_minutes,
                        :idBookSet, :idCourse)";
        $stmt = $this->db->prepare($sql);
        return $stmt->execute([
            ':name' => $data['name'],
            ':is_active' => $data['is_active'],
            ':periods_per_day' => $data['periods_per_day'],
            ':weekdays' => $data['weekdays'],
            ':idBookSet' => $data['idBookSet'] ?: null,
            ':idCourse' => $data['idCourse'] ?: null,
        ] + $this->scheduleFields($data));
    }   
    public function update(int $classId, array $data): bool {
        $data['weekdays'] = implode(',', $data['weekdays'] ?? []);
        $sql = "UPDATE {$this->table} SET
                    name = :name, is_active = :is_active, periods_per_day = :periods_per_day,
                    weekdays = :weekdays, idBookSet = :idBookSet, idCourse = :idCourse,
                    start_time = :start_time, end_time = :end_time,
                    break_after_period = :break_after_period, break_minutes = :break_minutes
                WHERE idClasses = :idClasses";
        $stmt = $this->db->prepare($sql);
        return $stmt->execute([
            ':name' => $data['name'],
            ':is_active' => $data['is_active'], 
            ':periods_per_day' => $data['periods_per_day'],
            ':weekdays' => $data['weekdays'],
            ':idBookSet' => $data['idBookSet'] ?: null,
            ':idCourse' => $data['idCourse'] ?: null,
            ':idClasses' => $classId
        ] + $this->scheduleFields($data));
    }
}