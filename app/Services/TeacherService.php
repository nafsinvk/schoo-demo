<?php
namespace App\Services;

use PDO;
use App\Core\AcademicYear;
use App\Models\StaffModel;
use App\Models\Student;
use App\Models\AttendanceModel;
use App\Models\TerminationModel;

class TeacherService
{
    private PDO $db;
    private StaffModel $staffModel;
    private Student $studentModel;
    private AttendanceModel $attendanceModel;

    private function titleCase(?string $value): string
    {
        $value = trim((string)$value);
        return $value === '' ? '' : ucwords(strtolower($value));
    }

    public function __construct(PDO $db) {
        $this->db = $db;
        $this->staffModel = new StaffModel($db);
        $this->studentModel = new Student($db);
        $this->attendanceModel = new AttendanceModel($db);
    }

    public function getAssignedClasses(int $staffId): array {
        return $this->staffModel->getAssignedClasses($staffId);
    }

    public function isTeacherAssignedToClass(int $staffId, int $classId): bool {
        $stmt = $this->db->prepare("SELECT 1 FROM staff_class WHERE idStaff = ? AND idClasses = ?");
        $stmt->execute([$staffId, $classId]);
        return $stmt->fetchColumn() !== false;
    }

    /**
     * True when the student is, or ever was, enrolled in the class.
     *
     * Owning the class is not enough to view a student's records — the student has to
     * actually be in it, otherwise any teacher can read any student by editing the URL.
     * Deliberately NOT limited to the current session: the roster carries a date filter
     * a teacher can widen to any range, and a student who sat in your class two years
     * ago is still your student. The class assignment is the security boundary; the
     * date range is only a view filter.
     */
    public function isStudentInClass(int $studentId, int $classId): bool {
        $stmt = $this->db->prepare(
            "SELECT 1 FROM student_class WHERE idStudent = :student_id AND idClasses = :class_id LIMIT 1"
        );
        $stmt->execute([':student_id' => $studentId, ':class_id' => $classId]);

        return $stmt->fetchColumn() !== false;
    }

    /**
     * The student IDs currently on a class roster, as an int-keyed lookup.
     * Used to reject attendance rows for students who are not in the class.
     */
    public function getRosterStudentIds(int $classId): array {
        $today = date('Y-m-d');
        $stmt = $this->db->prepare("
            SELECT DISTINCT sc.idStudent
            FROM student_class sc
            INNER JOIN student_subscription ss ON sc.idStudentSubscription = ss.idStudentSubscription
            WHERE sc.idClasses = :class_id
              AND ss.commencingDate <= :today1
              AND (ss.endDate IS NULL OR ss.endDate >= :today2)
              AND (sc.endDate IS NULL OR sc.endDate >= :today3)
        ");
        $stmt->execute([
            ':class_id' => $classId,
            ':today1'   => $today,
            ':today2'   => $today,
            ':today3'   => $today,
        ]);
        return array_flip(array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN)));
    }

    /**
     * Returns students of a class who have an active subscription.
     * A student is only shown if their student_class row links to a student_subscription
     * whose dates cover today and whose class enrollment has not ended.
     */
    /**
     * Everyone who was in the class during the current academic session, whether or not
     * they are still enrolled.
     *
     * A teacher needs last session's roster to look up payments, fees and attendance
     * history for a student whose subscription ended in June or who was terminated.
     * Each row carries is_active, so callers that must not include leavers — the
     * attendance sheet above all — can filter on it.
     *
     * One row per student: the active enrolment if there is one, otherwise the most
     * recent. Without this a student who changed class mid-year appears twice.
     *
     * @param string|null $windowStart Y-m-d; defaults to the current academic session.
     * @param string|null $windowEnd   Y-m-d; defaults to the current academic session.
     */
    public function getStudentsInClass(int $classId, ?string $windowStart = null, ?string $windowEnd = null): array {
        $today   = date('Y-m-d');
        $default = AcademicYear::current();
        $window  = [
            'start' => $windowStart ?: $default['start'],
            'end'   => $windowEnd   ?: $default['end'],
        ];

        $sql = "
            SELECT
                s.idStudent,
                s.name AS student_name,
                s.gRNumber,
                p.name AS parent_name,
                p.phone AS parent_phone,
                ss.idStudentSubscription,
                ss.idSubscription AS current_plan_id,
                sub.fee AS current_plan_fee,
                sub.name AS last_subscription_name,
                ss.commencingDate AS last_subscription_start,
                ss.endDate AS last_subscription_end,
                sc.endDate AS class_end_date,
                CASE
                    WHEN ss.commencingDate <= :today1
                     AND (ss.endDate IS NULL OR ss.endDate >= :today2)
                     AND (sc.endDate IS NULL OR sc.endDate >= :today3)
                    THEN 1 ELSE 0
                END AS is_active,
                -- Enrolment that has not started yet: a promoted student whose new term
                -- begins in September. They are incoming, not past, so the receiving
                -- teacher must not find them filed under past students.
                CASE
                    WHEN ss.commencingDate > :today4
                     AND (sc.endDate IS NULL OR sc.endDate >= :today5)
                    THEN 1 ELSE 0
                END AS is_upcoming,
                CASE WHEN tr.idStudent IS NULL THEN 0 ELSE 1 END AS is_terminated,
                tr.effective_end_date AS terminated_on,
                -- Where the student sits now, when that is somewhere other than this
                -- class. Lets the previous teacher see that a leaver was promoted
                -- rather than simply lapsing, and to which class.
                (SELECT cls.name
                   FROM student_class sc2
                   JOIN classes cls ON cls.idClasses = sc2.idClasses
                   JOIN student_subscription ss2 ON ss2.idStudentSubscription = sc2.idStudentSubscription
                  WHERE sc2.idStudent = s.idStudent
                    AND sc2.idClasses <> sc.idClasses
                    AND ss2.flag = 1
                    AND (sc2.endDate IS NULL OR sc2.endDate >= CURDATE())
                    AND (ss2.endDate IS NULL OR ss2.endDate >= CURDATE())
                  ORDER BY sc2.creation_date DESC
                  LIMIT 1) AS promoted_to_class
            FROM student_class sc
            INNER JOIN student s ON sc.idStudent = s.idStudent
            LEFT JOIN parents p ON s.idParents = p.idParents
            INNER JOIN student_subscription ss ON sc.idStudentSubscription = ss.idStudentSubscription
            INNER JOIN subscription sub ON ss.idSubscription = sub.idSubscription
            LEFT JOIN (
                SELECT idStudent, MAX(effective_end_date) AS effective_end_date
                FROM termination_request
                WHERE status = 'approved'
                GROUP BY idStudent
            ) tr ON tr.idStudent = s.idStudent AND tr.effective_end_date < CURDATE()
            WHERE sc.idClasses = :class_id
              -- the enrolment has to overlap the academic session window
              AND ss.commencingDate <= :window_end
              AND COALESCE(sc.endDate, ss.endDate, '9999-12-31') >= :window_start
            ORDER BY s.name ASC, is_active DESC, is_upcoming DESC, ss.commencingDate DESC
        ";

        $stmt = $this->db->prepare($sql);
        $stmt->execute([
            ':class_id'     => $classId,
            ':today1'       => $today,
            ':today2'       => $today,
            ':today3'       => $today,
            ':today4'       => $today,
            ':today5'       => $today,
            ':window_start' => $window['start'],
            ':window_end'   => $window['end'],
        ]);

        // Keep the first row per student — the ORDER BY has already put the best one first.
        $rows = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $id = (int)$row['idStudent'];
            if (isset($rows[$id])) {
                continue;
            }
            $row['is_active']     = (int)$row['is_active'];
            $row['is_upcoming']   = (int)$row['is_upcoming'];
            $row['is_terminated'] = (int)$row['is_terminated'];
            $row['student_name']  = $this->titleCase($row['student_name'] ?? '');
            $row['parent_name']   = $this->titleCase($row['parent_name'] ?? '');
            $rows[$id] = $row;
        }

        return array_values($rows);
    }

    /**
     * Classes a student may be promoted into: active classes on the same course as the
     * class they are leaving, excluding that class itself.
     */
    public function getPromotionTargetClasses(int $sourceClassId): array
    {
        $stmt = $this->db->prepare("
            SELECT c.idClasses, c.name, c.grade_level, c.division, co.name AS course_name,
                   (SELECT COUNT(DISTINCT x.idStudent)
                      FROM student_class x
                      JOIN student_subscription xs ON xs.idStudentSubscription = x.idStudentSubscription
                     WHERE x.idClasses = c.idClasses
                       AND xs.commencingDate <= CURDATE()
                       AND (xs.endDate IS NULL OR xs.endDate >= CURDATE())
                       AND (x.endDate IS NULL OR x.endDate >= CURDATE())) AS active_students
              FROM classes c
              JOIN classes src ON src.idClasses = :source_class
              LEFT JOIN course co ON co.idCourse = c.idCourse
             WHERE c.idCourse = src.idCourse
               AND c.idClasses <> src.idClasses
               AND c.is_active = 1
               AND c.flag = 1
          /* The next grade up first, and within it the matching division, because that is
             what promotion almost always means. Everything else stays on the list — a
             student can be moved sideways or held back — just further down it. */
             ORDER BY CASE
                        WHEN src.grade_level IS NOT NULL
                         AND c.grade_level = src.grade_level + 1
                         AND c.division   = src.division      THEN 0
                        WHEN src.grade_level IS NOT NULL
                         AND c.grade_level = src.grade_level + 1 THEN 1
                        ELSE 2
                      END,
                      CASE WHEN c.grade_level IS NULL THEN 1 ELSE 0 END,
                      c.grade_level, c.division, c.name
        ");
        $stmt->execute([':source_class' => $sourceClassId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Moves students from one class to another, giving each a fresh subscription for
     * the new term.
     *
     * A promotion is two things at once: the student leaves the old class and starts a
     * new term on the new one. Doing it in a single transaction per student means a
     * failure part-way cannot leave someone enrolled nowhere, or enrolled twice.
     *
     * Each student carries their OWN existing plan forward — a child on "Fee With One
     * Side Transport" stays on it, one on "Fee Without Transportation" stays on that.
     * The teacher never picks a plan, so a batch promotion cannot silently re-price a
     * family. Only the dates and the class change.
     *
     * The old class row is closed as of yesterday, so the student drops off the previous
     * teacher's active roster and attendance sheet immediately, while staying in their
     * Past Students tab with a "Promoted" marker.
     *
     * @param  int[] $studentIds
     * @return array{promoted:int, skipped:array<int,string>}
     */
    public function promoteStudents(
        int $sourceClassId,
        array $studentIds,
        int $targetClassId,
        string $startDate,
        string $endDate
    ): array {
        // The target must be a class we offered, or a crafted form post could move a
        // student anywhere in the school.
        $allowed = array_column($this->getPromotionTargetClasses($sourceClassId), 'idClasses');
        if (!in_array($targetClassId, array_map('intval', $allowed), true)) {
            throw new \RuntimeException('That class is not a valid promotion target for this class.');
        }

        // Only students actually on this class roster may be moved. Keep the whole row:
        // each student's current plan is what they carry into the new term.
        $roster = [];
        foreach ($this->getStudentsInClass($sourceClassId) as $row) {
            $roster[(int)$row['idStudent']] = $row;
        }

        $promoted = 0;
        $skipped  = [];

        foreach ($studentIds as $studentId) {
            $studentId = (int)$studentId;

            if (!isset($roster[$studentId])) {
                $skipped[$studentId] = 'not on this class roster';
                continue;
            }

            // Refuse to promote someone who already has a subscription covering the new
            // term. Without this, promoting the same student twice — easy to do, since
            // they stay on the roster afterwards marked "Promoted" — would create a
            // second subscription and bill the family twice for the same months.
            $dupe = $this->db->prepare("
                SELECT 1
                  FROM student_subscription
                 WHERE idStudent = :student_id
                   AND flag = 1
                   AND commencingDate >= :start_date
                 LIMIT 1
            ");
            $dupe->execute([':student_id' => $studentId, ':start_date' => $startDate]);

            if ($dupe->fetchColumn() !== false) {
                $skipped[$studentId] = 'already has a subscription for this term';
                continue;
            }

            // Carry the student's own plan forward.
            $planId = (int)($roster[$studentId]['current_plan_id'] ?? 0);
            if ($planId <= 0) {
                $skipped[$studentId] = 'has no current subscription plan to carry forward';
                continue;
            }

            $this->db->beginTransaction();
            try {
                // 1. Leave the old class, effective immediately.
                $close = $this->db->prepare("
                    UPDATE student_class
                       SET endDate = DATE_SUB(CURDATE(), INTERVAL 1 DAY),
                           update_date = NOW()
                     WHERE idStudent = :student_id
                       AND idClasses = :class_id
                       AND (endDate IS NULL OR endDate >= CURDATE())
                ");
                $close->execute([':student_id' => $studentId, ':class_id' => $sourceClassId]);

                // 2. New term on the SAME plan the student is already on
                //    (snapshots that plan's fee at today's price).
                $newSubId = $this->studentModel->addSubscription($studentId, $planId, $startDate, $endDate);
                if (!$newSubId) {
                    throw new \RuntimeException('could not create the new subscription');
                }

                // 3. Enrol on the new class against that subscription.
                if (!$this->studentModel->assignToClass($studentId, $targetClassId, $newSubId, $startDate, $endDate)) {
                    throw new \RuntimeException('could not assign the new class');
                }

                $this->db->commit();
                $promoted++;

            } catch (\Exception $e) {
                $this->db->rollBack();
                $skipped[$studentId] = $e->getMessage();
                error_log("Promotion failed for student {$studentId}: " . $e->getMessage());
            }
        }

        return ['promoted' => $promoted, 'skipped' => $skipped];
    }

    public function addStudentToClassAndSubscription(int $studentId, int $classId, int $subscriptionId, string $startDate, string $endDate): bool {
        $this->db->beginTransaction();
        try {
            // First add subscription to get the ID
            $studentSubscriptionId = $this->studentModel->addSubscription($studentId, $subscriptionId, $startDate, $endDate);
            if (!$studentSubscriptionId) {
                throw new \Exception("Failed to add subscription for student.");
            }
            // Then assign to class with the subscription ID
            if (!$this->studentModel->assignToClass($studentId, $classId, $studentSubscriptionId, $startDate, $endDate)) {
                throw new \Exception("Failed to assign student to class.");
            }
            $this->db->commit();
            return true;
        } catch (\Exception $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    /**
     * Searches for students not in the given class (used by AJAX add).
     */
    public function searchStudentsNotInClass(int $classId, string $query): array
    {
        return $this->studentModel->searchStudentsNotInClass($classId, $query);
    }

    public function getAttendanceSheet(int $classId, string $date): array {
        $today = date('Y-m-d');
        
        $stmt = $this->db->prepare("
            SELECT DISTINCT s.idStudent, s.gRNumber, s.name, a.status, a.remarks
            FROM student_class sc
            INNER JOIN student s ON sc.idStudent = s.idStudent
            INNER JOIN student_subscription ss ON sc.idStudentSubscription = ss.idStudentSubscription
            LEFT JOIN attendance a
                ON s.idStudent = a.idStudent
               AND a.idClass = :class_id_att
               AND a.attendance_date = :att_date
            WHERE sc.idClasses = :class_id_filter
              AND ss.commencingDate <= :today1
              AND (ss.endDate IS NULL OR ss.endDate >= :today2)
              AND (sc.endDate IS NULL OR sc.endDate >= :today3)
            ORDER BY s.name
        ");

        $stmt->execute([
            ':class_id_filter' => $classId,
            ':class_id_att'    => $classId,
            ':att_date'        => $date,
            ':today1'          => $today,
            ':today2'          => $today,
            ':today3'          => $today,
        ]);

        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as &$row) {
            $row['name'] = $this->titleCase($row['name'] ?? '');
        }
        unset($row);
        return $rows;
    }

    public function saveAttendance(int $classId, int $staffId, string $date, array $statuses, array $remarks): bool {
        $this->db->beginTransaction();
        try {
            foreach ($statuses as $studentId => $status) {
                $this->attendanceModel->saveOrUpdate([
                    'student_id' => $studentId,
                    'class_id'   => $classId,
                    'staff_id'   => $staffId,
                    'date'       => $date,
                    'status'     => $status,
                    'remarks'    => $remarks[$studentId] ?? null
                ]);
            }
            $this->db->commit();
            return true;
        } catch (\Exception $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    /**
     * Get attendance records for a class within a date range
     * Only includes students who are/were active during the date range
     */
    public function getAttendanceRecords(int $classId, string $startDate, string $endDate): array {
        $sql = "
            SELECT 
                a.attendance_date,
                a.status,
                a.remarks,
                s.idStudent,
                s.name AS student_name,
                s.gRNumber
            FROM attendance a
            INNER JOIN student s ON a.idStudent = s.idStudent
            INNER JOIN student_class sc ON s.idStudent = sc.idStudent AND sc.idClasses = a.idClass
            LEFT JOIN student_subscription ss ON sc.idStudentSubscription = ss.idStudentSubscription
            WHERE a.idClass = :class_id
              AND a.attendance_date BETWEEN :start_date AND :end_date
              AND (
                (sc.idStudentSubscription IS NOT NULL
                  AND ss.commencingDate <= a.attendance_date
                  AND (ss.endDate IS NULL OR ss.endDate >= a.attendance_date)
                  AND (sc.endDate IS NULL OR sc.endDate >= a.attendance_date))
                OR
                (sc.idStudentSubscription IS NULL
                  AND sc.commencingDate IS NOT NULL
                  AND sc.commencingDate <= a.attendance_date
                  AND (sc.endDate IS NULL OR sc.endDate >= a.attendance_date))
              )
            ORDER BY a.attendance_date DESC, s.name ASC
        ";

        $stmt = $this->db->prepare($sql);
        $stmt->execute([
            ':class_id' => $classId,
            ':start_date' => $startDate,
            ':end_date' => $endDate
        ]);

        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        foreach ($rows as &$row) {
            $row['student_name'] = $this->titleCase($row['student_name'] ?? '');
        }
        unset($row);
        return $rows;
    }

    /**
     * Get attendance statistics for a class within a date range
     */
    public function getAttendanceStats(int $classId, string $startDate, string $endDate): array {
        $sql = "
            SELECT 
                COUNT(DISTINCT attendance_date) as total_days,
                COUNT(CASE WHEN status = 'present' THEN 1 END) as total_present,
                COUNT(CASE WHEN status = 'absent' THEN 1 END) as total_absent,
                COUNT(CASE WHEN status = 'late' THEN 1 END) as total_late,
                COUNT(DISTINCT idStudent) as unique_students
            FROM attendance
            WHERE idClass = :class_id
              AND attendance_date BETWEEN :start_date AND :end_date
        ";

        $stmt = $this->db->prepare($sql);
        $stmt->execute([
            ':class_id' => $classId,
            ':start_date' => $startDate,
            ':end_date' => $endDate
        ]);

        $stats = $stmt->fetch(\PDO::FETCH_ASSOC) ?: [];
        
        // Calculate percentages for overview (late counts as present for attendance rate)
        $totalRecords = ($stats['total_present'] ?? 0) + ($stats['total_absent'] ?? 0) + ($stats['total_late'] ?? 0);
        if ($totalRecords > 0) {
            $stats['present_percentage'] = round(($stats['total_present'] / $totalRecords) * 100, 1);
            $stats['absent_percentage'] = round(($stats['total_absent'] / $totalRecords) * 100, 1);
            $stats['late_percentage'] = round(($stats['total_late'] / $totalRecords) * 100, 1);
            $stats['attendance_rate'] = round((($stats['total_present'] + $stats['total_late']) / $totalRecords) * 100, 1);
        } else {
            $stats['present_percentage'] = 0;
            $stats['absent_percentage'] = 0;
            $stats['late_percentage'] = 0;
            $stats['attendance_rate'] = 0;
        }
        
        return $stats;
    }

    /**
     * Get individual student attendance records within a date range
     */
    public function getStudentAttendanceRecords(int $studentId, string $startDate, string $endDate): array {
        $sql = "
            SELECT 
                a.attendance_date,
                a.status,
                a.remarks,
                c.name AS class_name
            FROM attendance a
            INNER JOIN classes c ON a.idClass = c.idClasses
            WHERE a.idStudent = :student_id
              AND a.attendance_date BETWEEN :start_date AND :end_date
            ORDER BY a.attendance_date DESC
        ";

        $stmt = $this->db->prepare($sql);
        $stmt->execute([
            ':student_id' => $studentId,
            ':start_date' => $startDate,
            ':end_date' => $endDate
        ]);

        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    /**
     * Get individual student attendance statistics
     */
    public function getStudentAttendanceStats(int $studentId, string $startDate, string $endDate): array {
        $sql = "
            SELECT 
                COUNT(*) as total_records,
                COUNT(CASE WHEN status = 'present' THEN 1 END) as total_present,
                COUNT(CASE WHEN status = 'absent' THEN 1 END) as total_absent,
                COUNT(CASE WHEN status = 'late' THEN 1 END) as total_late
            FROM attendance
            WHERE idStudent = :student_id
              AND attendance_date BETWEEN :start_date AND :end_date
        ";

        $stmt = $this->db->prepare($sql);
        $stmt->execute([
            ':student_id' => $studentId,
            ':start_date' => $startDate,
            ':end_date' => $endDate
        ]);

        $stats = $stmt->fetch(\PDO::FETCH_ASSOC) ?: [];
        
        // Calculate attendance percentage (late counts as present)
        if (!empty($stats['total_records']) && $stats['total_records'] > 0) {
            $totalPresent = ($stats['total_present'] ?? 0) + ($stats['total_late'] ?? 0);
            $stats['attendance_percentage'] = round(($totalPresent / $stats['total_records']) * 100, 1);
            
            // Calculate individual percentages for display
            $stats['present_percentage'] = round(($stats['total_present'] / $stats['total_records']) * 100, 1);
            $stats['absent_percentage'] = round(($stats['total_absent'] / $stats['total_records']) * 100, 1);
            $stats['late_percentage'] = round(($stats['total_late'] / $stats['total_records']) * 100, 1);
        } else {
            $stats['attendance_percentage'] = 0;
            $stats['present_percentage'] = 0;
            $stats['absent_percentage'] = 0;
            $stats['late_percentage'] = 0;
        }

        return $stats;
    }

    /**
     * Get student's current active subscription start date for default filter
     * Uses the FK relationship between student_class and student_subscription
     */
    public function getStudentSubscriptionStartDate(int $studentId): ?string {
        $today = date('Y-m-d');
        
        // Single query joining student_class and student_subscription via FK
        // First try to get active subscription, then fallback to most recent
        $sql = "
            SELECT ss.commencingDate as start_date
            FROM student_class sc
            INNER JOIN student_subscription ss ON sc.idStudentSubscription = ss.idStudentSubscription
            WHERE sc.idStudent = ?
            ORDER BY 
                CASE 
                    WHEN ss.commencingDate <= ? AND (ss.endDate IS NULL OR ss.endDate >= ?) THEN 0
                    ELSE 1
                END,
                ss.commencingDate DESC
            LIMIT 1
        ";

        $stmt = $this->db->prepare($sql);
        $stmt->execute([$studentId, $today, $today]);
        
        $result = $stmt->fetch(\PDO::FETCH_ASSOC);
        return $result['start_date'] ?? null;
    }

    /**
     * Get students with high absences (more than specified threshold) in a date range
     * Only includes students who were active during the date range
     */
    public function getStudentsWithHighAbsences(int $classId, string $startDate, string $endDate, int $threshold = 2): array {
        $sql = "
            SELECT 
                s.idStudent,
                s.name AS student_name,
                s.gRNumber,
                COUNT(CASE WHEN a.status = 'absent' THEN 1 END) as absent_count,
                COUNT(CASE WHEN a.status = 'late' THEN 1 END) as late_count,
                COUNT(*) as total_records,
                COUNT(CASE WHEN a.status = 'present' THEN 1 END) as present_count,
                ROUND((COUNT(CASE WHEN a.status = 'absent' THEN 1 END) / NULLIF(COUNT(*), 0)) * 100, 1) as absence_percentage
            FROM student_class sc
            INNER JOIN student s ON sc.idStudent = s.idStudent
            LEFT JOIN student_subscription ss ON sc.idStudentSubscription = ss.idStudentSubscription
            LEFT JOIN attendance a ON s.idStudent = a.idStudent 
                AND a.attendance_date BETWEEN ? AND ?
                AND a.idClass = sc.idClasses
            WHERE sc.idClasses = ?
              AND (ss.idStudentSubscription IS NULL OR (ss.commencingDate <= ?
              AND (ss.endDate IS NULL OR ss.endDate >= ?)))
            GROUP BY s.idStudent, s.name, s.gRNumber
            HAVING absent_count > ?
            ORDER BY absent_count DESC, late_count DESC, s.name ASC
        ";

        $stmt = $this->db->prepare($sql);
        $stmt->execute([$startDate, $endDate, $classId, $endDate, $startDate, $threshold]);
        
        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    /**
     * Get students with an approved termination associated with this class.
     * Delegates to TerminationModel and applies title-case formatting.
     */
    public function getTerminatedStudentsInClass(int $classId): array
    {
        $model = new TerminationModel($this->db);
        $rows  = $model->getTerminatedStudentsInClass($classId);
        foreach ($rows as &$row) {
            $row['student_name'] = $this->titleCase($row['student_name'] ?? '');
            $row['parent_name']  = $this->titleCase($row['parent_name']  ?? '');
        }
        unset($row);
        return $rows;
    }
}