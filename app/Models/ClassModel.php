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
        $sql = "SELECT c.idClasses, c.name, c.periods_per_day, c.weekdays, c.is_active,
                       c.idStream, c.grade_level, c.division,
                       s.name AS stream_name, s.short_name AS stream_short, s.sort_order AS stream_sort
                  FROM {$this->table} c
             LEFT JOIN streams s ON s.idStream = c.idStream";
            if ($statusFilter === 'active') {
            $sql .= " WHERE c.is_active = 1";
        } elseif ($statusFilter === 'inactive') {
            $sql .= " WHERE c.is_active = 0";
        }

        /* Stream, then grade as a number, then division. Ordering by name put "Grade 10"
           between "Grade 1C" and "Grade 2A", because that sort is alphabetical on a
           string. Classes with no grade sort last rather than ahead of Grade 1. */
        $sql .= " ORDER BY s.sort_order, s.name,
                           CASE WHEN c.grade_level IS NULL THEN 1 ELSE 0 END,
                           c.grade_level, c.division, c.name";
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
    /**
     * Stream, grade and division, normalised.
     *
     * A blank grade means the class sits outside the grade system — a Reception, a
     * standalone CRE — and must stay NULL rather than becoming 0, which would sort it
     * ahead of Grade 1 in every grouped list.
     */
    private function hierarchyFields(array $data): array
    {
        $grade    = trim((string) ($data['grade_level'] ?? ''));
        $division = strtoupper(trim((string) ($data['division'] ?? '')));
        $stream   = (int) ($data['idStream'] ?? 0);

        return [
            ':idStream'    => $stream > 0 ? $stream : null,
            ':grade_level' => $grade === '' ? null : (int) $grade,
            ':division'    => $division === '' ? null : $division,
        ];
    }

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
                     idBookSet, idCourse, idStream, grade_level, division)
                VALUES (:name, :is_active, :periods_per_day, :weekdays,
                        :start_time, :end_time, :break_after_period, :break_minutes,
                        :idBookSet, :idCourse, :idStream, :grade_level, :division)";
        $stmt = $this->db->prepare($sql);
        return $stmt->execute([
            ':name' => $data['name'],
            ':is_active' => $data['is_active'],
            ':periods_per_day' => $data['periods_per_day'],
            ':weekdays' => $data['weekdays'],
            ':idBookSet' => $data['idBookSet'] ?: null,
            ':idCourse' => $data['idCourse'] ?: null,
        ] + $this->scheduleFields($data) + $this->hierarchyFields($data));
    }   
    public function update(int $classId, array $data): bool {
        $data['weekdays'] = implode(',', $data['weekdays'] ?? []);
        $sql = "UPDATE {$this->table} SET
                    name = :name, is_active = :is_active, periods_per_day = :periods_per_day,
                    weekdays = :weekdays, idBookSet = :idBookSet, idCourse = :idCourse,
                    start_time = :start_time, end_time = :end_time,
                    break_after_period = :break_after_period, break_minutes = :break_minutes,
                    idStream = :idStream, grade_level = :grade_level, division = :division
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
        ] + $this->scheduleFields($data) + $this->hierarchyFields($data));
    }
}