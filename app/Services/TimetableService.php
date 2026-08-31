<?php
namespace App\Services;
use PDO;

class TimetableService
{
    private PDO $db;

    public function __construct(PDO $db) { $this->db = $db; }

    /**
     * Fetches the formatted timetable for a specific class, joining the subject table
     * to resolve idSubject → subject name.
     */
    public function getTimetableForClass(int $classId): array
    {
        $stmt = $this->db->prepare("
            SELECT ct.*, s.name AS subject_name
            FROM class_timetable ct
            LEFT JOIN subject s ON ct.idSubject = s.idSubject
            WHERE ct.idClass = :class_id
            ORDER BY ct.day_of_week, ct.period_number
        ");
        $stmt->execute([':class_id' => $classId]);
        $results = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $formattedTimetable = [];
        foreach ($results as $row) {
            // Prefer the linked subject name; fall back to the stored free-text value
            if (!empty($row['subject_name'])) {
                $row['subject'] = $row['subject_name'];
            }
            $formattedTimetable[$row['day_of_week']][$row['period_number']] = $row;
        }
        return $formattedTimetable;
    }

    /**
     * Checks whether any of the new slot assignments double-book a staff member in
     * another class at the same day+period.
     *
     * @param int   $classId        The class being saved (excluded from the check).
     * @param array $entries        Validated insert entries (each has day, period, staff_id).
     * @return array                Human-readable conflict strings (may be empty).
     */
    public function detectStaffConflicts(int $classId, array $entries): array
    {
        $dayLabels = [1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 7 => 'Sun'];
        $conflicts = [];

        $stmt = $this->db->prepare("
            SELECT ct.day_of_week, ct.period_number, st.name AS staff_name, c.name AS class_name
            FROM class_timetable ct
            JOIN staff   st ON ct.idStaff  = st.idStaff
            JOIN classes c  ON ct.idClass  = c.idClasses
            WHERE ct.idClass       != :classId
              AND ct.idStaff        = :staffId
              AND ct.day_of_week    = :day
              AND ct.period_number  = :period
            LIMIT 1
        ");

        foreach ($entries as $entry) {
            if ($entry['staff_id'] === null) continue;
            $stmt->execute([
                ':classId' => $classId,
                ':staffId' => $entry['staff_id'],
                ':day'     => (int) $entry['day'],
                ':period'  => (int) $entry['period'],
            ]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($row) {
                $dayLabel = $dayLabels[$row['day_of_week']] ?? 'Day ' . $row['day_of_week'];
                $conflicts[] = sprintf(
                    '%s is already assigned to "%s" on %s Period %d.',
                    $row['staff_name'],
                    $row['class_name'],
                    $dayLabel,
                    $row['period_number']
                );
            }
        }

        return array_values(array_unique($conflicts));
    }

    /**
     * Saves the entire timetable for a class (delete-and-reinsert).
     * Returns an array of staff conflict warning strings (timetable is saved regardless).
     */
    public function saveTimetable(int $classId, array $data): array
    {
        // Pre-fetch subject id → name map for resolving dropdown selections
        $subjectNames = [];
        foreach ($this->db->query("SELECT idSubject, name FROM subject WHERE flag = 1")->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $subjectNames[(int) $row['idSubject']] = $row['name'];
        }

        // Build a clean, validated list of entries to insert
        $insertEntries = [];
        foreach ($data as $day => $periods) {
            $day = (int) $day;
            foreach ($periods as $periodNum => $details) {
                $periodNum   = (int) $periodNum;
                $idSubject   = null;
                $subjectText = '';
                $staffId     = !empty($details['staff_id']) ? (int) $details['staff_id'] : null;

                if (!empty($details['idSubject']) && $details['idSubject'] !== 'custom' && is_numeric($details['idSubject'])) {
                    $idSubject   = (int) $details['idSubject'];
                    $subjectText = $subjectNames[$idSubject] ?? '';
                } elseif (!empty(trim($details['subject'] ?? ''))) {
                    $subjectText = trim($details['subject']);
                }

                // Only insert if the slot has a subject or an assigned teacher
                if ($idSubject !== null || $subjectText !== '' || $staffId !== null) {
                    $insertEntries[] = [
                        'day'        => $day,
                        'period'     => $periodNum,
                        'start_time' => $details['start_time'] ?: '00:00:00',
                        'end_time'   => $details['end_time']   ?: '00:00:00',
                        'subject'    => $subjectText,
                        'idSubject'  => $idSubject,
                        'staff_id'   => $staffId,
                    ];
                }
            }
        }

        $conflicts = $this->detectStaffConflicts($classId, $insertEntries);

        $this->db->beginTransaction();
        try {
            $this->db->prepare("DELETE FROM class_timetable WHERE idClass = :class_id")
                     ->execute([':class_id' => $classId]);

            $insertStmt = $this->db->prepare("
                INSERT INTO class_timetable
                    (idClass, day_of_week, period_number, start_time, end_time, subject, idSubject, idStaff)
                VALUES
                    (:class_id, :day, :period, :start_time, :end_time, :subject, :idSubject, :staff_id)
            ");

            foreach ($insertEntries as $entry) {
                $insertStmt->execute([
                    ':class_id'   => $classId,
                    ':day'        => $entry['day'],
                    ':period'     => $entry['period'],
                    ':start_time' => $entry['start_time'],
                    ':end_time'   => $entry['end_time'],
                    ':subject'    => $entry['subject'],
                    ':idSubject'  => $entry['idSubject'],
                    ':staff_id'   => $entry['staff_id'],
                ]);
            }

            $this->db->commit();
        } catch (\Exception $e) {
            $this->db->rollBack();
            throw $e;
        }

        return $conflicts;
    }
}