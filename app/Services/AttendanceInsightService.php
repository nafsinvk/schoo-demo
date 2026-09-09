<?php

namespace App\Services;

use PDO;

/**
 * What the attendance office needs to know at a glance.
 *
 * Two things shape this class.
 *
 * The dashboard used to ask the database once per class — 29 round trips to build one
 * table. Everything here answers in a fixed number of queries regardless of how many
 * classes there are.
 *
 * And "should this class have marked today?" cannot be answered from classes.weekdays.
 * That column is the configured timetable, and in practice it drifts from what actually
 * happens — classes are marked on days the timetable does not list, and some rows hold
 * values that are not a weekday at all. Judging a missed register by it would cry wolf
 * every week. Instead a class is judged against its own batch: if the other morning
 * classes marked on a given day, the morning class that did not stands out, and no
 * configuration has to be correct for that to work.
 */
class AttendanceInsightService
{
    private PDO $db;

    /**
     * Seconds to add to a UTC epoch to get the school's local clock.
     *
     * Read from the configured timezone rather than hard-coded, so a school on any offset
     * gets its own reading. Resolved once per request against "now", which is right for a
     * fixed-offset zone and off by an hour for at most one register a year in a zone that
     * observes daylight saving — a trade taken deliberately over putting a timezone
     * conversion in every query.
     */
    private int $localOffset;

    public function __construct(PDO $db)
    {
        $this->db = $db;

        // App\Config\App sets the default timezone from APP_TIMEZONE, so this is the
        // school's clock without needing to read the environment again here.
        try {
            $this->localOffset = (new \DateTimeZone($this->displayTz()))
                ->getOffset(new \DateTimeImmutable('now', new \DateTimeZone('UTC')));
        } catch (\Throwable $e) {
            $this->localOffset = 0;
        }
    }

    /** The school's timezone, for formatting a stored epoch as a wall clock. */
    private function displayTz(): string
    {
        return date_default_timezone_get();
    }

    /**
     * How many days after the lesson the register was written.
     *
     * Done in epoch arithmetic rather than DATEDIFF(DATE(created_at), attendance_date),
     * because created_at is a TIMESTAMP and DATE() renders it in the database session's
     * timezone, which is not necessarily the school's. An evening register survives that,
     * but one taken after midnight local time falls on the previous UTC day and would be
     * reported as filled in a day *early*. Shifting the epoch by the school's own offset
     * and comparing whole days gives the same answer wherever the query runs.
     *
     * 719528 is TO_DAYS('1970-01-01'), which puts TO_DAYS on the same scale as the epoch.
     */
    private function daysLateSql(): string
    {
        return 'FLOOR((UNIX_TIMESTAMP(f.first_at) + ' . $this->localOffset . ') / 86400)'
             . ' - (TO_DAYS(f.attendance_date) - 719528)';
    }

    /** Seconds past local midnight that the register was started. */
    private function localSecsSql(): string
    {
        return '(UNIX_TIMESTAMP(f.first_at) + ' . $this->localOffset . ') % 86400';
    }

    /**
     * One row per class, with its totals for the period.
     *
     * @param array{start:string, end:string, course_id?:?int, search?:string, only_missed?:bool} $f
     * @return array<int,array<string,mixed>>
     */
    public function classSummary(array $f): array
    {
        $sql = "
            SELECT c.idClasses            AS class_id,
                   c.name                 AS class_name,
                   c.idCourse             AS course_id,
                   co.name                AS batch_name,
                   c.weekdays,
                   COUNT(DISTINCT a.attendance_date)                    AS total_days,
                   COALESCE(SUM(a.status = 'present'), 0)               AS total_present,
                   COALESCE(SUM(a.status = 'absent'), 0)                AS total_absent,
                   COALESCE(SUM(a.status = 'late'), 0)                  AS total_late,
                   COUNT(DISTINCT a.idStudent)                          AS unique_students
              FROM classes c
              LEFT JOIN course co ON co.idCourse = c.idCourse
              LEFT JOIN attendance a
                     ON a.idClass = c.idClasses
                    AND a.attendance_date BETWEEN :start AND :end
             WHERE c.is_active = 1
        ";
        $params = [':start' => $f['start'], ':end' => $f['end']];

        if (!empty($f['course_id'])) {
            $sql .= " AND c.idCourse = :course_id";
            $params[':course_id'] = (int) $f['course_id'];
        }
        if (!empty($f['search'])) {
            $sql .= " AND c.name LIKE :search";
            $params[':search'] = '%' . $f['search'] . '%';
        }

        $sql .= " GROUP BY c.idClasses, c.name, c.idCourse, co.name, c.weekdays
                  ORDER BY co.name, c.name";

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $marking = $this->markingTimes(array_column($rows, 'class_id'));

        foreach ($rows as &$r) {
            $marked = (int) $r['total_present'] + (int) $r['total_absent'] + (int) $r['total_late'];
            // Late still means the child was there, so it counts towards attendance.
            $r['attendance_rate'] = $marked > 0
                ? round((((int) $r['total_present'] + (int) $r['total_late']) / $marked) * 100, 1)
                : null;
            $r['absent_rate'] = $marked > 0 ? round(((int) $r['total_absent'] / $marked) * 100, 1) : null;
            $r['marked_records'] = $marked;
            // last_marked_date comes from the unbounded lookup, not the filtered join:
            // a class last marked in May should say so on a September report rather than
            // reading as though it had never been marked at all.
            $r += $marking[(int) $r['class_id']]
                ?? ['started_at' => null, 'marked_by' => null, 'last_marked_date' => null];
            $r['days_since_marked'] = $r['last_marked_date']
                ? (int) (new \DateTimeImmutable('today'))
                    ->diff(new \DateTimeImmutable($r['last_marked_date']))->format('%a')
                : null;
        }
        unset($r);

        return $rows;
    }

    /**
     * When marking started on each class's most recent day, and who did it.
     *
     * The first row written is when the teacher opened the register and saved; later
     * rows are the rest of the roster. The earliest is therefore the moment the register
     * was taken, which is the thing worth knowing.
     *
     * @param array<int,int|string> $classIds
     * @return array<int,array{started_at:?string, marked_by:?string, last_marked_date:?string}>
     */
    private function markingTimes(array $classIds): array
    {
        $ids = array_values(array_filter(array_map('intval', $classIds)));
        if (!$ids) {
            return [];
        }

        $in = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $this->db->prepare(
            "SELECT a.idClass,
                    -- The epoch, not the formatted string. A TIMESTAMP column is
                    -- rendered in the session's timezone, which is UTC on the server and
                    -- something else on a developer's machine — so reading the string and
                    -- assuming UTC gives a time that is right in one place and three hours
                    -- out in the other. The epoch is the same number everywhere.
                    UNIX_TIMESTAMP(MIN(a.created_at)) AS started_epoch,
                    MAX(a.attendance_date) AS last_marked_date,
                    MAX(st.name)          AS marked_by
               FROM attendance a
               JOIN (SELECT idClass, MAX(attendance_date) AS d
                       FROM attendance WHERE idClass IN ($in) GROUP BY idClass) last
                 ON last.idClass = a.idClass AND last.d = a.attendance_date
               LEFT JOIN staff st ON st.idStaff = a.idStaff
              GROUP BY a.idClass"
        );
        $stmt->execute($ids);

        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $out[(int) $row['idClass']] = [
                'started_at'       => $this->toLocal($row['started_epoch']),
                'last_marked_date' => $row['last_marked_date'],
                'marked_by'        => $row['marked_by'],
            ];
        }

        return $out;
    }

    /**
     * The batch and class-name narrowing, for a query with a `classes c` alias in scope.
     *
     * Every panel takes the same filter as the table above it. Without this a sheet
     * headed "Filtered to the Offline Morning Batch" still listed Online Madrassa
     * classes under Never marked, and the screen did the same.
     *
     * @param array<string,mixed> $f
     * @param array<string,mixed> $params bound values, added to by reference
     */
    private function narrow(array $f, array &$params): string
    {
        $sql = '';
        if (!empty($f['course_id'])) {
            $sql .= ' AND c.idCourse = :n_course';
            $params[':n_course'] = (int) $f['course_id'];
        }
        if (!empty($f['search'])) {
            $sql .= ' AND c.name LIKE :n_search';
            $params[':n_search'] = '%' . $f['search'] . '%';
        }

        return $sql;
    }

    /**
     * Registers not taken on the last day the school actually ran.
     *
     * A batch counts as having run on a day if any of its classes marked that day. Only
     * the classes in a batch that ran, on the day it ran, can be said to have missed one
     * — which keeps a quiet Friday from being reported as thirty missed registers.
     *
     * @return array{date:?string, missed:array<int,array<string,mixed>>, batches:array<int,string>}
     */
    public function missedOnLastActiveDay(array $f = []): array
    {
        $lastDay = $this->db->query("SELECT MAX(attendance_date) FROM attendance")->fetchColumn();
        if (!$lastDay) {
            return ['date' => null, 'missed' => [], 'batches' => []];
        }

        $params = [':d1' => $lastDay, ':d2' => $lastDay];
        $stmt = $this->db->prepare(
            "SELECT c.idClasses AS class_id, c.name AS class_name, co.name AS batch_name,
                    c.idCourse AS course_id
               FROM classes c
               JOIN course co ON co.idCourse = c.idCourse
              WHERE c.is_active = 1
                -- the batch ran that day
                AND EXISTS (SELECT 1 FROM attendance a2
                             JOIN classes c2 ON c2.idClasses = a2.idClass
                            WHERE c2.idCourse = c.idCourse AND a2.attendance_date = :d1)
                -- but this class did not mark
                AND NOT EXISTS (SELECT 1 FROM attendance a
                                 WHERE a.idClass = c.idClasses AND a.attendance_date = :d2)"
            . $this->narrow($f, $params) .
            " ORDER BY co.name, c.name"
        );
        $stmt->execute($params);
        $missed = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $b = $this->db->prepare(
            "SELECT DISTINCT co.name
               FROM attendance a JOIN classes c ON c.idClasses = a.idClass
               JOIN course co ON co.idCourse = c.idCourse
              WHERE a.attendance_date = :d ORDER BY co.name"
        );
        $b->execute([':d' => $lastDay]);

        return ['date' => $lastDay, 'missed' => $missed, 'batches' => $b->fetchAll(PDO::FETCH_COLUMN)];
    }

    /**
     * Classes that have gone quiet while their batch carried on.
     *
     * Not simply "has not marked in a week" — a batch that does not run cannot miss a
     * register. This asks whether the batch has met since this class last marked, which
     * is the difference between a class on holiday and a class being forgotten.
     *
     * The batch also has to have met recently. Without that the list fills with last
     * year's classes — quiet for months because the whole batch wound up at the end of
     * the year, which is not something anyone needs telling.
     *
     * @return array<int,array<string,mixed>>
     */
    public function staleClasses(array $f = [], int $minDays = 7): array
    {
        $params = [':d' => $minDays, ':d2' => $minDays];
        $stmt = $this->db->prepare(
            "SELECT c.idClasses AS class_id, c.name AS class_name, co.name AS batch_name,
                    MAX(a.attendance_date) AS last_marked,
                    DATEDIFF(CURDATE(), MAX(a.attendance_date)) AS days_quiet,
                    (SELECT MAX(a2.attendance_date)
                       FROM attendance a2 JOIN classes c2 ON c2.idClasses = a2.idClass
                      WHERE c2.idCourse = c.idCourse) AS batch_last_ran
               FROM classes c
               JOIN course co ON co.idCourse = c.idCourse
               JOIN attendance a ON a.idClass = c.idClasses
              WHERE c.is_active = 1" . $this->narrow($f, $params) . "
              GROUP BY c.idClasses, c.name, co.name, c.idCourse
             HAVING days_quiet >= :d
                AND batch_last_ran > last_marked
                AND DATEDIFF(CURDATE(), batch_last_ran) <= :d2
              ORDER BY days_quiet DESC"
        );
        $stmt->execute($params);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Active classes with no register ever taken. */
    public function neverMarked(array $f = []): array
    {
        $params = [];
        $stmt = $this->db->prepare(
            "SELECT c.idClasses AS class_id, c.name AS class_name, co.name AS batch_name
               FROM classes c
               LEFT JOIN course co ON co.idCourse = c.idCourse
              WHERE c.is_active = 1
                AND NOT EXISTS (SELECT 1 FROM attendance a WHERE a.idClass = c.idClasses)"
            . $this->narrow($f, $params) .
            " ORDER BY co.name, c.name"
        );
        $stmt->execute($params);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Registers filled in on a later day than the one they record.
     *
     * A register written three days afterwards is a recollection, not a record. Worth
     * seeing, because it is the difference between attendance data and attendance
     * paperwork.
     *
     * @return array{count:int, rows:array<int,array<string,mixed>>}
     */
    public function backdated(string $start, string $end, array $f = []): array
    {
        $params = [':s' => $start, ':e' => $end];
        $stmt = $this->db->prepare(
            "SELECT c.name AS class_name, co.name AS batch_name, f.attendance_date,
                    " . $this->daysLateSql() . " AS days_late
               FROM (SELECT a.idClass, a.attendance_date, MIN(a.created_at) AS first_at
                       FROM attendance a
                      WHERE a.attendance_date BETWEEN :s AND :e
                      GROUP BY a.idClass, a.attendance_date) f
               JOIN classes c ON c.idClasses = f.idClass
               LEFT JOIN course co ON co.idCourse = c.idCourse
              WHERE " . $this->daysLateSql() . " >= 1" . $this->narrow($f, $params) . "
              ORDER BY days_late DESC, f.attendance_date DESC
              LIMIT 25"
        );
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $cParams = [':s' => $start, ':e' => $end];
        $c = $this->db->prepare(
            "SELECT COUNT(*) FROM (SELECT 1
                                     FROM (SELECT a.idClass, a.attendance_date, MIN(a.created_at) AS first_at
                                             FROM attendance a
                                            WHERE a.attendance_date BETWEEN :s AND :e
                                            GROUP BY a.idClass, a.attendance_date) f
                                     JOIN classes c ON c.idClasses = f.idClass
                                    WHERE " . $this->daysLateSql() . " >= 1"
            . $this->narrow($f, $cParams) . ") x"
        );
        $c->execute($cParams);

        return ['count' => (int) $c->fetchColumn(), 'rows' => $rows];
    }

    /**
     * Classes whose absence rate sits well above the school's.
     *
     * Measured against the school's own average rather than a fixed number, so it keeps
     * meaning if attendance improves overall. Classes with barely any records are left
     * out — three absences out of four is noise, not a pattern.
     *
     * @return array{average:?float, rows:array<int,array<string,mixed>>}
     */
    public function absenceOutliers(string $start, string $end, array $f = [], float $marginPoints = 10.0): array
    {
        $params = [':s' => $start, ':e' => $end];
        $stmt = $this->db->prepare(
            "SELECT c.idClasses AS class_id, c.name AS class_name, co.name AS batch_name,
                    COUNT(*) AS records,
                    ROUND(SUM(a.status = 'absent') / COUNT(*) * 100, 1) AS absent_rate
               FROM attendance a
               JOIN classes c ON c.idClasses = a.idClass
               LEFT JOIN course co ON co.idCourse = c.idCourse
              WHERE a.attendance_date BETWEEN :s AND :e AND c.is_active = 1" . $this->narrow($f, $params) . "
              GROUP BY c.idClasses, c.name, co.name
             HAVING records >= 20
              ORDER BY absent_rate DESC"
        );
        $stmt->execute($params);
        $all = $stmt->fetchAll(PDO::FETCH_ASSOC);

        if (!$all) {
            return ['average' => null, 'rows' => []];
        }

        $avg = round(array_sum(array_column($all, 'absent_rate')) / count($all), 1);
        $rows = array_values(array_filter(
            $all,
            static fn(array $r): bool => (float) $r['absent_rate'] >= $avg + $marginPoints
        ));

        return ['average' => $avg, 'rows' => $rows];
    }

    /**
     * When each batch usually takes its register, and the ones taken far later.
     *
     * Only same-day registers count: one filled in three days afterwards says nothing
     * about punctuality, and is reported separately as back-dated.
     *
     * @return array<int,array<string,mixed>>
     */
    public function punctuality(string $start, string $end, array $f = []): array
    {
        $params = [':s' => $start, ':e' => $end];
        $stmt = $this->db->prepare(
            "SELECT co.name AS batch_name,
                    COUNT(*) AS registers,
                    MIN(" . $this->localSecsSql() . ") AS earliest_secs,
                    MAX(" . $this->localSecsSql() . ") AS latest_secs,
                    AVG(" . $this->localSecsSql() . ") AS typical_secs
               FROM (SELECT a.idClass, a.attendance_date, MIN(a.created_at) AS first_at
                       FROM attendance a
                      WHERE a.attendance_date BETWEEN :s AND :e
                      GROUP BY a.idClass, a.attendance_date) f
               JOIN classes c ON c.idClasses = f.idClass
               JOIN course co ON co.idCourse = c.idCourse
              WHERE " . $this->daysLateSql() . " = 0" . $this->narrow($f, $params) . "
              GROUP BY co.name
              ORDER BY co.name"
        );
        $stmt->execute($params);

        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            // Seconds past midnight UTC, shifted to the school's clock for display.
            $out[] = $r + [
                'earliest' => $this->secsToLocalClock($r['earliest_secs']),
                'latest'   => $this->secsToLocalClock($r['latest_secs']),
                'typical'  => $this->secsToLocalClock($r['typical_secs']),
            ];
        }

        return $out;
    }

    /** Seconds past local midnight as a clock time. */
    private function secsToLocalClock($secs): string
    {
        $s = (int) $secs;

        return sprintf('%02d:%02d', intdiv($s, 3600), intdiv($s % 3600, 60));
    }

    /** The batches, for the filter. */
    public function batches(): array
    {
        return $this->db->query(
            "SELECT co.idCourse, co.name, COUNT(c.idClasses) AS class_count
               FROM course co
               LEFT JOIN classes c ON c.idCourse = co.idCourse AND c.is_active = 1
              GROUP BY co.idCourse, co.name
              HAVING class_count > 0
              ORDER BY co.name"
        )->fetchAll(PDO::FETCH_ASSOC);
    }

    /** An epoch second as a local time string, or null. */
    private function toLocal($epoch): ?string
    {
        if ($epoch === null || $epoch === '') {
            return null;
        }

        try {
            return (new \DateTimeImmutable('@' . (int) $epoch))
                ->setTimezone(new \DateTimeZone($this->displayTz()))
                ->format('Y-m-d H:i');
        } catch (\Exception $e) {
            return null;
        }
    }
}
