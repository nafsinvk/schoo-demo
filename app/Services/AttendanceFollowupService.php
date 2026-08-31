<?php

namespace App\Services;

use PDO;
use RuntimeException;

/**
 * Students who keep missing class, and what was done about it.
 *
 * The streak is always counted live from the register: the run of absences ending at the
 * student's most recently marked class. Nothing caches it, so correcting a register
 * immediately corrects the badge.
 *
 * A closure records what the teacher did, against the date the run ended. That date is
 * what makes the badge come back when the child misses another class — the closure
 * covers the run up to that day and nothing after it.
 */
class AttendanceFollowupService
{
    /** Absences in a row before a teacher is asked to follow up. */
    public const TEACHER_THRESHOLD = 2;

    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    /**
     * The current absence run for every student who has one, optionally for one class.
     *
     * Counts backwards from each student's latest marked class and stops at the first
     * attendance that is not an absence. A student marked 'late' has turned up, so the
     * run ends there.
     *
     * @return array<int,array> keyed by "studentId:classId"
     */
    public function streaks(int $minimum = self::TEACHER_THRESHOLD, ?int $classId = null): array
    {
        $where  = $classId !== null ? 'WHERE a.idClass = :class' : '';
        $params = $classId !== null ? [':class' => $classId] : [];

        $sql = "
            SELECT r.idStudent,
                   r.idClass,
                   COUNT(*)              AS streak,
                   MAX(r.attendance_date) AS last_absent_date,
                   MIN(r.attendance_date) AS first_absent_date
              FROM (
                    SELECT a.idStudent, a.idClass, a.attendance_date,
                           -- Running count of non-absences from the newest record
                           -- backwards. While it is zero, every class since has been
                           -- missed; the first time it is not, the run has ended.
                           SUM(a.status <> 'absent') OVER (
                               PARTITION BY a.idStudent, a.idClass
                               ORDER BY a.attendance_date DESC
                               ROWS BETWEEN UNBOUNDED PRECEDING AND CURRENT ROW
                           ) AS broken
                      FROM attendance a
                      $where
                   ) r
             WHERE r.broken = 0
             GROUP BY r.idStudent, r.idClass
            HAVING streak >= :minimum
        ";

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params + [':minimum' => max(1, $minimum)]);

        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $out[$row['idStudent'] . ':' . $row['idClass']] = [
                'idStudent'         => (int)$row['idStudent'],
                'idClass'           => (int)$row['idClass'],
                'streak'            => (int)$row['streak'],
                'last_absent_date'  => $row['last_absent_date'],
                'first_absent_date' => $row['first_absent_date'],
            ];
        }

        return $out;
    }

    /**
     * Closures that match the runs given, keyed the same way.
     *
     * Matched on the run's end date, not merely on the student: a closure written for
     * an earlier run does not silence a later one.
     *
     * @param array<int,array> $streaks as returned by streaks()
     * @return array<string,array>
     */
    public function closuresFor(array $streaks): array
    {
        if (!$streaks) {
            return [];
        }

        $clauses = [];
        $params  = [];
        foreach (array_values($streaks) as $i => $s) {
            $clauses[] = "(f.idStudent = :s$i AND f.idClass = :c$i AND f.last_absent_date = :d$i)";
            $params["s$i"] = $s['idStudent'];
            $params["c$i"] = $s['idClass'];
            $params["d$i"] = $s['last_absent_date'];
        }

        $stmt = $this->db->prepare("
            SELECT f.*, st.name AS closed_by_name
              FROM attendance_followup f
              LEFT JOIN staff st ON st.idStaff = f.closed_by
             WHERE " . implode(' OR ', $clauses)
        );
        $stmt->execute($params);

        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $out[$row['idStudent'] . ':' . $row['idClass']] = $row;
        }

        return $out;
    }

    /**
     * Runs still needing a teacher's attention in one class, as the badge uses.
     *
     * @return array<int,array> keyed by student id
     */
    public function openForClass(int $classId, int $minimum = self::TEACHER_THRESHOLD): array
    {
        $streaks  = $this->streaks($minimum, $classId);
        $closures = $this->closuresFor($streaks);

        $open = [];
        foreach ($streaks as $key => $s) {
            if (!isset($closures[$key])) {
                $open[$s['idStudent']] = $s;
            }
        }

        if (!$open) {
            return [];
        }

        // Names come from here rather than from the caller's roster. The attendance
        // sheet lists only currently-enrolled students, so a flagged student whose
        // enrolment has ended had no name to show and rendered as "Student".
        $ids  = implode(',', array_map('intval', array_keys($open)));   // ints only
        $rows = $this->db->query(
            "SELECT idStudent, name, gRNumber FROM student WHERE idStudent IN ($ids)"
        )->fetchAll(\PDO::FETCH_ASSOC);

        foreach ($rows as $r) {
            $id = (int)$r['idStudent'];
            if (isset($open[$id])) {
                $open[$id]['student_name'] = $r['name'];
                $open[$id]['gRNumber']     = $r['gRNumber'];
            }
        }

        return $open;
    }

    /**
     * Records what a teacher did, which clears the badge.
     *
     * The run is re-read here rather than trusted from the form: a stale page could
     * otherwise close a run that has already been overtaken by a further absence, and
     * the badge would vanish without anyone having followed up on the real gap.
     *
     * @throws RuntimeException when the comment is empty or there is no run to close.
     */
    public function close(int $studentId, int $classId, string $comment, ?int $staffId): void
    {
        $comment = trim($comment);
        if ($comment === '') {
            throw new RuntimeException('Please say what you did before closing this.');
        }

        $streaks = $this->streaks(1, $classId);
        $run     = $streaks[$studentId . ':' . $classId] ?? null;

        if ($run === null) {
            throw new RuntimeException('This student is no longer on an absence run.');
        }

        $stmt = $this->db->prepare("
            INSERT INTO attendance_followup
                (idStudent, idClass, streak_at_close, last_absent_date, comment, closed_by)
            VALUES (:s, :c, :streak, :d, :comment, :by)
            ON DUPLICATE KEY UPDATE
                comment         = VALUES(comment),
                streak_at_close = VALUES(streak_at_close),
                closed_at       = NOW(),
                closed_by       = VALUES(closed_by)
        ");
        $stmt->execute([
            ':s' => $studentId, ':c' => $classId,
            ':streak' => $run['streak'], ':d' => $run['last_absent_date'],
            ':comment' => mb_substr($comment, 0, 2000), ':by' => $staffId ?: null,
        ]);
    }

    /**
     * The office's view: every run at or above the threshold, with the teacher's comment
     * or the fact that there isn't one.
     *
     * @return array<int,array>
     */
    public function report(int $minimum, ?int $classId = null): array
    {
        $streaks = $this->streaks($minimum, $classId);
        if (!$streaks) {
            return [];
        }

        $closures = $this->closuresFor($streaks);

        $ids = implode(',', array_map(fn($s) => (int)$s['idStudent'], $streaks));   // ints only
        $rows = $this->db->query("
            SELECT s.idStudent, s.gRNumber, s.name AS student_name,
                   p.name AS parent_name, p.phone AS parent_phone, p.whatsapp AS parent_whatsapp
              FROM student s
              LEFT JOIN parents p ON p.idParents = s.idParents
             WHERE s.idStudent IN ($ids)
        ")->fetchAll(PDO::FETCH_ASSOC);
        $students = [];
        foreach ($rows as $r) {
            $students[(int)$r['idStudent']] = $r;
        }

        $classes = $this->db->query('SELECT idClasses, name FROM classes')->fetchAll(PDO::FETCH_KEY_PAIR);

        // Teachers are named so the office knows who to ask when nobody followed up.
        $teachers = [];
        foreach ($this->db->query("
            SELECT sc.idClasses, GROUP_CONCAT(DISTINCT st.name ORDER BY st.name SEPARATOR ', ') AS names
              FROM staff_class sc JOIN staff st ON st.idStaff = sc.idStaff
             GROUP BY sc.idClasses
        ")->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $teachers[(int)$r['idClasses']] = $r['names'];
        }

        $out = [];
        foreach ($streaks as $key => $s) {
            $closure = $closures[$key] ?? null;
            $student = $students[$s['idStudent']] ?? [];

            $out[] = $s + [
                'gRNumber'        => $student['gRNumber'] ?? '',
                'student_name'    => $student['student_name'] ?? 'Unknown',
                'parent_name'     => $student['parent_name'] ?? '',
                'parent_phone'    => $student['parent_phone'] ?? '',
                'class_name'      => $classes[$s['idClass']] ?? ('Class ' . $s['idClass']),
                'teacher_names'   => $teachers[$s['idClass']] ?? null,
                'followed_up'     => $closure !== null,
                'comment'         => $closure['comment'] ?? null,
                'closed_at'       => $closure['closed_at'] ?? null,
                'closed_by_name'  => $closure['closed_by_name'] ?? null,
            ];
        }

        // Worst first, and among those the ones nobody has acted on.
        usort($out, static fn($a, $b) =>
            [$a['followed_up'], -$a['streak']] <=> [$b['followed_up'], -$b['streak']]);

        return $out;
    }
}
