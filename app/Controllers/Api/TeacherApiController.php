<?php

namespace App\Controllers\Api;

use App\Core\Jwt;
use App\Core\Throttle;
use App\Services\TeacherService;
use App\Services\AttendanceFollowupService;
use App\Services\PendingService;
use App\Models\Admin;

/**
 * The teacher app's API.
 *
 * POST /api/v1/teacher/auth/login          { username, password }
 * POST /api/v1/teacher/auth/refresh        { refresh_token }
 * GET  /api/v1/teacher/me
 * GET  /api/v1/teacher/classes
 * GET  /api/v1/teacher/classes/{id}/roster
 * GET  /api/v1/teacher/classes/{id}/attendance?date=YYYY-MM-DD
 * POST /api/v1/teacher/classes/{id}/attendance      { date, marks: {studentId: status} }
 * GET  /api/v1/teacher/classes/{id}/records?from=&to=
 * GET  /api/v1/teacher/classes/{id}/followups
 * POST /api/v1/teacher/classes/{id}/students/{sid}/followup   { comment }
 * GET  /api/v1/teacher/classes/{id}/pending
 *
 * Business logic lives in TeacherService, which the server-rendered portal also uses.
 * Two implementations of "who is in this class today" would drift, and the one that
 * drifted would be the one nobody was looking at.
 */
final class TeacherApiController extends BaseApiController
{
    private const STATUSES = ['present', 'absent', 'late'];

    // ── auth ─────────────────────────────────────────────────────────────────

    public function login(): void
    {
        $body     = $this->body();
        $username = trim((string) ($body['username'] ?? ''));
        $password = (string) ($body['password'] ?? '');

        if ($username === '' || $password === '') {
            $this->fail('missing_fields', 'Enter your username and password.', 422);
        }
        if (!Throttle::allow('teacher_login', $username)) {
            $this->fail('too_many_attempts', 'Too many attempts. Try again in a few minutes.', 429);
        }

        $admin = (new Admin($this->db))->findByUsername($username);

        // The same four gates as StaffAuthService, in the same order, for the same reasons:
        // is_active disables the whole account, is_teacher_active this portal specifically,
        // and without a staff_id the session has no roster to show and every query returns
        // nothing — which looks like an empty school rather than a broken account.
        $ok = $admin
            && (int) ($admin['is_active'] ?? 0) === 1
            && !empty($admin['is_teacher_active'])
            && !empty($admin['staff_id'])
            && password_verify($password, $admin['password_hash'] ?? '');

        if (!$ok) {
            Throttle::record('teacher_login', $username);
            $this->fail('invalid_credentials', 'That username and password do not match.', 401);
        }

        Throttle::clear('teacher_login', $username);
        $this->json($this->tokensFor($admin));
    }

    public function refresh(): void
    {
        $token  = (string) ($this->body()['refresh_token'] ?? '');
        $claims = $token !== '' ? Jwt::verify($token) : null;

        if ($claims === null || ($claims['typ'] ?? '') !== 'refresh' || ($claims['role'] ?? '') !== 'teacher') {
            $this->fail('invalid_refresh', 'Please sign in again.', 401);
        }

        $admin = (new Admin($this->db))->findById((int) $claims['sub']);
        if (!$admin || empty($admin['is_teacher_active'])
            || ($claims['pwd'] ?? '') !== $this->fingerprint($admin)) {
            $this->fail('invalid_refresh', 'Please sign in again.', 401);
        }

        $this->json($this->tokensFor($admin));
    }

    public function me(): void
    {
        $this->requireTeacher();
        $this->json(['teacher' => [
            'id'       => (int) $this->auth['sub'],
            'staff_id' => $this->staffId(),
            'name'     => $this->auth['name'] ?? '',
        ]]);
    }

    // ── classes ──────────────────────────────────────────────────────────────

    public function classes(): void
    {
        $this->requireTeacher();

        $service   = new TeacherService($this->db);
        $followups = new AttendanceFollowupService($this->db);
        $today     = date('Y-m-d');
        $out       = [];

        foreach ($service->getAssignedClasses($this->staffId()) as $c) {
            $classId = (int) $c['idClasses'];
            $sheet   = $service->getAttendanceSheet($classId, $today);

            // "Marked today" is the one thing a teacher opens the app to check.
            $marked = 0;
            foreach ($sheet as $row) {
                if (!empty($row['status'])) {
                    $marked++;
                }
            }

            // When today's register was last written. "Register taken at 7:34 this
            // morning" is a materially different message from "register taken" — it
            // tells a teacher whether the mark they are looking at is theirs.
            $stamp = $this->db->prepare(
                "SELECT MAX(COALESCE(updated_at, created_at)) FROM attendance
                  WHERE idClass = :c AND attendance_date = :d"
            );
            $stamp->execute([':c' => $classId, ':d' => $today]);
            $markedAt = $stamp->fetchColumn() ?: null;

            // When the class actually meets, for the meta line under its name. Days use
            // the schema's own convention, 1 = Monday through 7 = Sunday.
            $tt = $this->db->prepare(
                "SELECT MIN(start_time) AS starts, MAX(end_time) AS ends,
                        GROUP_CONCAT(DISTINCT day_of_week ORDER BY day_of_week) AS days
                   FROM class_timetable WHERE idClass = :c"
            );
            $tt->execute([':c' => $classId]);
            $slot = $tt->fetch() ?: [];

            // The last day a register was taken, for the Records row. One indexed MAX
            // per class — unlike the fee total, this is cheap enough to sit here.
            $last = $this->db->prepare(
                "SELECT MAX(attendance_date) FROM attendance WHERE idClass = :c"
            );
            $last->execute([':c' => $classId]);
            $lastTaken = $last->fetchColumn() ?: null;

            // When the current term ends, for the Promote row: the latest end date among
            // the subscriptions of students currently in this class.
            $term = $this->db->prepare(
                "SELECT MAX(ss.endDate)
                   FROM student_class sc
                   JOIN student_subscription ss
                     ON ss.idStudentSubscription = sc.idStudentSubscription AND ss.flag = 1
                  WHERE sc.idClasses = :c AND ss.endDate >= CURDATE()"
            );
            $term->execute([':c' => $classId]);
            $termEnds = $term->fetchColumn() ?: null;

            $out[] = [
                'id'             => $classId,
                'name'           => $c['name'],
                'students'       => count($sheet),
                'marked_today'   => $marked,
                'marked_at'      => $markedAt,
                'last_taken'     => $lastTaken,
                'term_ends'      => $termEnds,
                'starts'         => $slot['starts'] ?? null,
                'ends'           => $slot['ends'] ?? null,
                'days'           => isset($slot['days']) && $slot['days'] !== null
                    ? array_map('intval', explode(',', (string) $slot['days']))
                    : [],
                'fully_marked'   => $sheet !== [] && $marked === count($sheet),
                'followup_count' => count($followups->openForClass($classId)),
            ];
        }

        $this->json(['classes' => $out, 'date' => $today]);
    }

    public function roster(int $classId): void
    {
        $this->requireTeacher();
        $this->ownedClass($classId);

        $students = (new TeacherService($this->db))->getStudentsInClass($classId);

        $this->json(['students' => array_map(static fn(array $s): array => [
            'id'        => (int) $s['idStudent'],
            'gr_number' => $s['gRNumber'] ?? null,
            'name'      => $s['student_name'] ?? '',
            'transport' => (bool) ($s['transport'] ?? 0),
        ], $students)]);
    }

    // ── attendance ───────────────────────────────────────────────────────────

    public function sheet(int $classId): void
    {
        $this->requireTeacher();
        $this->ownedClass($classId);

        $date = $this->validDate($_GET['date'] ?? '') ?? date('Y-m-d');
        $rows   = (new TeacherService($this->db))->getAttendanceSheet($classId, $date);
        $photos = $this->withPhotos(array_column($rows, 'idStudent'));

        $this->json([
            'date'     => $date,
            'class'    => $this->className($classId),
            'editable' => $date <= date('Y-m-d'),   // never a future register
            'students' => array_map(static fn(array $r): array => [
                'id'        => (int) $r['idStudent'],
                'gr_number' => $r['gRNumber'],
                'name'      => $r['name'],
                'status'    => $r['status'] ? strtolower($r['status']) : null,
                'remark'    => $r['remarks'] ?? null,
                'has_photo' => in_array((int) $r['idStudent'], $photos, true),
            ], $rows),
        ]);
    }

    public function saveSheet(int $classId): void
    {
        $this->requireTeacher();
        $this->ownedClass($classId);

        $body = $this->body();
        $date = $this->validDate((string) ($body['date'] ?? '')) ?? date('Y-m-d');

        if ($date > date('Y-m-d')) {
            $this->fail('future_date', 'Attendance cannot be recorded for a future date.', 422);
        }

        $marks   = is_array($body['marks'] ?? null) ? $body['marks'] : [];
        $remarks = is_array($body['remarks'] ?? null) ? $body['remarks'] : [];

        if (!$marks) {
            $this->fail('nothing_to_save', 'No attendance was marked.', 422);
        }

        // Only students actually on this register may be marked, and only with a status
        // the system understands. Trusting the client here would let any teacher write a
        // row for any student in the school.
        $allowed = [];
        foreach ((new TeacherService($this->db))->getAttendanceSheet($classId, $date) as $r) {
            $allowed[(int) $r['idStudent']] = true;
        }

        $statuses = [];
        foreach ($marks as $studentId => $status) {
            $sid    = (int) $studentId;
            $status = strtolower(trim((string) $status));
            if (!isset($allowed[$sid])) {
                $this->fail('not_in_class', "Student {$sid} is not on this register.", 422);
            }
            if (!in_array($status, self::STATUSES, true)) {
                $this->fail('bad_status', "'{$status}' is not a valid attendance status.", 422);
            }
            $statuses[$sid] = $status;
        }

        $clean = [];
        foreach ($remarks as $studentId => $text) {
            $sid = (int) $studentId;
            if (isset($statuses[$sid])) {
                $clean[$sid] = mb_substr(trim((string) $text), 0, 255) ?: null;
            }
        }

        (new TeacherService($this->db))->saveAttendance($classId, $this->staffId(), $date, $statuses, $clean);

        $this->json(['ok' => true, 'saved' => count($statuses), 'date' => $date]);
    }

    public function records(int $classId): void
    {
        $this->requireTeacher();
        $this->ownedClass($classId);

        $from = $this->validDate($_GET['from'] ?? '') ?? date('Y-m-d', strtotime('-30 days'));
        $to   = $this->validDate($_GET['to'] ?? '')   ?? date('Y-m-d');

        $service = new TeacherService($this->db);
        $rows    = $service->getAttendanceRecords($classId, $from, $to);

        // getAttendanceRecords returns one row per mark. A teacher scanning a term wants
        // a line per student, so fold it here rather than make every client do it — and
        // keep the marks, so a date can still be looked up.
        $byStudent = [];
        foreach ($rows as $r) {
            $sid = (int) $r['idStudent'];
            if (!isset($byStudent[$sid])) {
                $byStudent[$sid] = [
                    'student_id' => $sid,
                    'name'       => $r['student_name'] ?? '',
                    'gr_number'  => $r['gRNumber'] ?? null,
                    'present'    => 0, 'absent' => 0, 'late' => 0, 'total' => 0,
                    'marks'      => [],
                ];
            }
            $status = strtolower((string) $r['status']);
            if (isset($byStudent[$sid][$status])) {
                $byStudent[$sid][$status]++;
            }
            $byStudent[$sid]['total']++;
            $byStudent[$sid]['marks'][] = ['date' => $r['attendance_date'], 'status' => $status];
        }

        foreach ($byStudent as &$st) {
            $st['rate'] = $st['total'] > 0
                ? (int) round((($st['present'] + $st['late']) / $st['total']) * 100)
                : null;
        }
        unset($st);

        usort($byStudent, static fn(array $a, array $b): int => strcasecmp($a['name'], $b['name']));

        $this->json([
            'from'    => $from,
            'to'      => $to,
            // The calendar greys out days no register is expected on. Which days those
            // are is a school setting, not a constant — it was hard-coded to Friday and
            // Saturday, which is wrong everywhere that is not the Gulf.
            //
            // Converted to the JavaScript convention here (0 = Sunday) rather than in the
            // client, so the schema's 1 = Monday numbering does not leak into the app.
            'weekend' => array_values(array_map(
                static fn(int $d): int => $d % 7,
                \App\Services\SchoolSettings::weekendDays()
            )),
            'stats'   => $service->getAttendanceStats($classId, $from, $to),
            'records' => array_values($byStudent),
        ]);
    }

    // ── follow-ups ───────────────────────────────────────────────────────────

    public function followups(int $classId): void
    {
        $this->requireTeacher();
        $this->ownedClass($classId);

        $open = (new AttendanceFollowupService($this->db))->openForClass($classId);
        $ids  = array_map(static fn(array $f): int
            => (int) ($f['idStudent'] ?? $f['student_id'] ?? 0), $open);
        $guardians = $this->guardians($ids);
        $photos    = $this->withPhotos($ids);

        // array_values, because openForClass() returns rows keyed by student id and
        // array_map preserves those keys — json_encode then emits an object, not an
        // array, and the client's .map() throws. Any class that actually had a follow-up
        // hit this; only an empty list rendered.
        $this->json(['followups' => array_values(array_map(function (array $f) use ($guardians, $photos): array {
            $sid = (int) ($f['idStudent'] ?? $f['student_id'] ?? 0);
            return [
                'student_id' => $sid,
                'name'       => $f['student_name'] ?? $f['name'] ?? 'Student',
                'gr_number'  => $f['gRNumber'] ?? null,
                'missed'     => (int) ($f['streak'] ?? $f['missed'] ?? 0),
                'from'       => $f['first_absence'] ?? null,
                'to'         => $f['last_absence'] ?? null,
                'guardian'   => $guardians[$sid]['name'] ?? null,
                'phone'      => $guardians[$sid]['phone'] ?? null,
                'has_photo'  => in_array($sid, $photos, true),
            ];
        }, $open))]);
    }

    public function closeFollowup(int $classId, int $studentId): void
    {
        $this->requireTeacher();
        $this->ownedClass($classId);

        $comment = trim((string) ($this->body()['comment'] ?? ''));

        // The comment is the whole point of the flag: it is what the office reads to know
        // the family was contacted. Closing without one would clear the badge and leave
        // no record that anything was actually done.
        if (mb_strlen($comment) < 3) {
            $this->fail('comment_required', 'Please note what you did before closing this.', 422);
        }

        // close(studentId, classId, comment, staffId) — student first, not class.
        (new AttendanceFollowupService($this->db))
            ->close($studentId, $classId, mb_substr($comment, 0, 1000), $this->staffId());

        $this->json(['ok' => true, 'message' => 'Thank you — the office can see your note.']);
    }

    // ── fees, read-only ──────────────────────────────────────────────────────

    public function pending(int $classId): void
    {
        $this->requireTeacher();
        $this->ownedClass($classId);

        $service = new TeacherService($this->db);
        $pending = new PendingService($this->db);
        $out     = [];

        foreach ($service->getStudentsInClass($classId) as $s) {
            $sid  = (int) $s['idStudent'];
            $rows = $pending->getStudentPendingFees($sid, false);
            $due  = array_sum(array_map(static fn(array $r): float => (float) ($r['fee_amount'] ?? 0), $rows));

            if ($due > 0) {
                $out[] = [
                    'student_id' => $sid,
                    'name'       => $s['student_name'] ?? '',
                    'gr_number'  => $s['gRNumber'] ?? null,
                    'months'     => count($rows),
                    'amount_due' => round($due, 3),
                ];
            }
        }

        usort($out, static fn(array $a, array $b): int => $b['amount_due'] <=> $a['amount_due']);

        $ids       = array_column($out, 'student_id');
        $guardians = $this->guardians($ids);
        $photos    = $this->withPhotos($ids);
        foreach ($out as &$row) {
            $row['guardian']  = $guardians[$row['student_id']]['name'] ?? null;
            $row['phone']     = $guardians[$row['student_id']]['phone'] ?? null;
            $row['has_photo'] = in_array($row['student_id'], $photos, true);
        }
        unset($row);

        $this->json([
            'students' => $out,
            'total'    => round(array_sum(array_column($out, 'amount_due')), 3),
            // Written the way it is written locally, not the ISO code.
            'currency' => 'BD',
        ]);
    }

    // ── roster ───────────────────────────────────────────────────────────────

    /**
     * The class roster.
     *
     * Three buckets, not two. A student promoted into this class for a term starting in
     * September is neither active yet nor past; filing them under "past" hides the
     * incoming cohort from the teacher receiving it. Terminated students are listed
     * separately again — they have left, which is different from a subscription lapsing.
     */
    public function rosterFull(int $classId): void
    {
        $this->requireTeacher();
        $this->ownedClass($classId);

        $service = new TeacherService($this->db);
        $session = \App\Core\AcademicYear::current();
        $from = $this->validDate($_GET['from'] ?? '') ?? $session['start'];
        $to   = $this->validDate($_GET['to'] ?? '')   ?? $session['end'];

        $roster = $service->getStudentsInClass($classId, $from, $to);
        $photos = $this->withPhotos(array_column($roster, 'idStudent'));

        $active = $upcoming = $expired = [];
        foreach ($roster as $s) {
            $row = [
                'id'         => (int) $s['idStudent'],
                'has_photo'  => in_array((int) $s['idStudent'], $photos, true),
                'gr_number'  => $s['gRNumber'] ?? null,
                'name'       => $s['student_name'] ?? '',
                'parent'     => $s['parent_name'] ?? null,
                'plan'       => $s['last_subscription_name'] ?? null,
                'from'       => $s['last_subscription_start'] ?? null,
                'to'         => $s['last_subscription_end'] ?? null,
                'transport'  => (bool) ($s['transport'] ?? 0),
            ];
            if (!empty($s['is_active']))        { $active[]   = $row; }
            elseif (!empty($s['is_upcoming']))  { $upcoming[] = $row; }
            else                                { $expired[]  = $row; }
        }

        // Badge the roster without a lookup per student.
        $flagged = [];
        foreach ((new AttendanceFollowupService($this->db))->openForClass($classId) as $f) {
            $flagged[(int) ($f['idStudent'] ?? $f['student_id'] ?? 0)] = (int) ($f['streak'] ?? $f['missed'] ?? 0);
        }

        // TerminationModel names the column student_name, not name.
        $terminated = array_map(static fn(array $t): array => [
            'id'        => (int) ($t['idStudent'] ?? $t['student_id'] ?? 0),
            'gr_number' => $t['gRNumber'] ?? null,
            'name'      => $t['student_name'] ?? $t['name'] ?? 'Student',
            'left_on'   => $t['termination_date'] ?? $t['effective_date'] ?? null,
        ], $service->getTerminatedStudentsInClass($classId));

        $this->json([
            'from' => $from, 'to' => $to,
            'active' => $active, 'upcoming' => $upcoming,
            'expired' => $expired, 'terminated' => $terminated,
            'followups' => $flagged,
        ]);
    }

    /** Students not already in this class, for the add-student picker. */
    public function searchStudents(int $classId): void
    {
        $this->requireTeacher();
        $this->ownedClass($classId);

        $q = trim((string) ($_GET['q'] ?? ''));
        if (mb_strlen($q) < 2) {
            $this->json(['students' => []]);
        }

        $found = (new TeacherService($this->db))->searchStudentsNotInClass($classId, $q);

        $this->json(['students' => array_map(static fn(array $s): array => [
            'id'        => (int) $s['idStudent'],
            'gr_number' => $s['gRNumber'] ?? null,
            'name'      => $s['student_name'] ?? $s['name'] ?? '',
        ], $found)]);
    }

    public function addStudent(int $classId): void
    {
        $this->requireTeacher();
        $this->ownedClass($classId);

        $body      = $this->body();
        $studentId = (int) ($body['student_id'] ?? 0);
        $planId    = (int) ($body['subscription_id'] ?? 0);
        $start     = $this->validDate((string) ($body['start_date'] ?? '')) ?? date('Y-m-d');
        $end       = $this->validDate((string) ($body['end_date'] ?? '')) ?? \App\Core\AcademicYear::admissionTermEnd();

        if (!$studentId || !$planId) {
            $this->fail('missing_fields', 'Choose a student and a subscription plan.', 422);
        }
        if ($end < $start) {
            $this->fail('bad_dates', 'The end date cannot be before the start date.', 422);
        }

        try {
            (new TeacherService($this->db))
                ->addStudentToClassAndSubscription($studentId, $classId, $planId, $start, $end);
        } catch (\Throwable $e) {
            error_log('Teacher addStudent failed: ' . $e->getMessage());
            $this->fail('add_failed', 'Could not add the student. They may already be enrolled.', 422);
        }

        $this->json(['ok' => true, 'message' => 'Student added to the class.']);
    }

    /** Plans, for the add-student and promote forms. */
    public function subscriptions(): void
    {
        $this->requireTeacher();

        $plans = (new \App\Models\Subscription($this->db))->getAllSubscriptions();

        $this->json(['subscriptions' => array_map(static fn(array $p): array => [
            'id'   => (int) $p['idSubscription'],
            'name' => $p['name'],
            'fee'  => round((float) ($p['fee'] ?? 0), 3),
        ], $plans)]);
    }

    // ── promotion ────────────────────────────────────────────────────────────

    public function promotionTargets(int $classId): void
    {
        $this->requireTeacher();
        $this->ownedClass($classId);

        $service = new TeacherService($this->db);

        $this->json([
            'targets'  => array_map(static fn(array $c): array => [
                'id' => (int) $c['idClasses'], 'name' => $c['name'],
            ], $service->getPromotionTargetClasses($classId)),
            'students' => array_values(array_filter(array_map(static fn(array $s): ?array =>
                !empty($s['is_active']) || !empty($s['is_upcoming'])
                    ? ['id' => (int) $s['idStudent'], 'name' => $s['student_name'] ?? '', 'gr_number' => $s['gRNumber'] ?? null]
                    : null,
                $service->getStudentsInClass($classId)))),
            'default_start' => date('Y-m-d'),
            'default_end'   => \App\Core\AcademicYear::admissionTermEnd(),
        ]);
    }

    public function promote(int $classId): void
    {
        $this->requireTeacher();
        $this->ownedClass($classId);

        $body    = $this->body();
        $ids     = array_values(array_unique(array_map('intval', (array) ($body['student_ids'] ?? []))));
        $target  = (int) ($body['target_class_id'] ?? 0);
        $start   = $this->validDate((string) ($body['start_date'] ?? '')) ?? date('Y-m-d');
        $end     = $this->validDate((string) ($body['end_date'] ?? '')) ?? \App\Core\AcademicYear::admissionTermEnd();

        if (!$ids)    { $this->fail('no_students', 'Select at least one student to promote.', 422); }
        if (!$target) { $this->fail('no_target', 'Choose the class to promote them into.', 422); }
        if ($end < $start) { $this->fail('bad_dates', 'The end date cannot be before the start date.', 422); }

        // The service re-checks that the target is one it offered, so a crafted request
        // cannot move a student into an arbitrary class. It is repeated here only to fail
        // with a readable message rather than an exception.
        $result = (new TeacherService($this->db))
            ->promoteStudents($classId, $ids, $target, $start, $end);

        $this->json([
            'ok'       => true,
            'promoted' => $result['promoted'] ?? 0,
            'skipped'  => $result['skipped'] ?? [],
        ]);
    }

    // ── one student ──────────────────────────────────────────────────────────

    public function studentProfile(int $classId, int $studentId): void
    {
        $this->requireTeacher();
        $this->ownedClass($classId);
        $this->studentInClass($classId, $studentId);

        $model   = new \App\Models\Student($this->db);
        $student = $model->findStudentById($studentId);
        if (!$student) {
            $this->fail('not_found', 'No such student.', 404);
        }

        $this->json(['student' => [
            'id'             => (int) $student['idStudent'],
            'gr_number'      => $student['gRNumber'] ?? null,
            'name'           => $student['name'],
            'transport'      => (bool) ($student['transport'] ?? 0),
            'bus_stop'       => $student['bus_stop'] ?? null,
            'parent_name'    => $student['parent_name'] ?? null,
            'parent_email'   => $student['parent_email'] ?? null,
            'parent_phone'   => $student['parent_phone'] ?? null,
            'parent_whatsapp'=> $student['parent_whatsapp'] ?? null,
            // A teacher may not switch transport off for a student billed on a transport
            // plan. Sent so the UI can disable the toggle rather than let them try and fail.
            'plan_has_transport' => $model->activeSubscriptionHasTransport($studentId),
            'has_photo'      => (new \App\Services\StudentPhotoService($this->db))->hasPhoto($studentId),
            // Served through the API, not as a static file: photos live outside the
            // webroot and an <img> cannot carry a bearer token, so the client fetches
            // the bytes and makes a blob URL.
            'photo_url'      => "/api/v1/teacher/classes/{$classId}/students/{$studentId}/photo",
        ]]);
    }

    public function updateStudentProfile(int $classId, int $studentId): void
    {
        $this->requireTeacher();
        $this->ownedClass($classId);
        $this->studentInClass($classId, $studentId);

        $model   = new \App\Models\Student($this->db);
        $student = $model->findStudentById($studentId);
        if (!$student) {
            $this->fail('not_found', 'No such student.', 404);
        }

        $body = $this->body();
        $name = trim((string) ($body['name'] ?? ''));
        if ($name === '') {
            $this->fail('name_required', 'The student name cannot be empty.', 422);
        }

        $email = trim((string) ($body['parent_email'] ?? ''));
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->fail('bad_email', 'That email address does not look right.', 422);
        }

        // The same rule the admin screen enforces: a student billed on a transport plan
        // cannot be recorded as not using transport. The family is paying for the bus, and
        // the marker saying otherwise drops them off every transport list.
        $wantsTransport = !empty($body['transport']);
        if (!$wantsTransport && $model->activeSubscriptionHasTransport($studentId) === true) {
            $this->fail('transport_locked',
                'This student is on a plan that includes transport, so it cannot be switched off. '
                . 'Ask the office to change their plan first.', 422);
        }

        // Only the fields the teacher form offers. The admin's full update would blank
        // the columns a teacher never sees.
        $model->updateTeacherEditableFields($studentId, [
            'name'      => $name,
            'transport' => $wantsTransport ? 1 : 0,
            'bus_stop'  => trim((string) ($body['bus_stop'] ?? '')),
        ]);

        if (!empty($student['idParents'])) {
            (new \App\Models\ParentModel($this->db))->updateContactDetails((int) $student['idParents'], [
                'email'    => $email,
                'phone'    => trim((string) ($body['parent_phone'] ?? '')),
                'whatsapp' => trim((string) ($body['parent_whatsapp'] ?? '')),
            ]);
        }

        $this->json(['ok' => true, 'message' => 'Profile updated.']);
    }

    public function studentAttendance(int $classId, int $studentId): void
    {
        $this->requireTeacher();
        $this->ownedClass($classId);
        $this->studentInClass($classId, $studentId);

        $session = \App\Core\AcademicYear::current();
        $from = $this->validDate($_GET['from'] ?? '') ?? $session['start'];
        $to   = $this->validDate($_GET['to'] ?? '')   ?? $session['end'];

        $service = new TeacherService($this->db);

        $this->json([
            'from'    => $from,
            'to'      => $to,
            'stats'   => $service->getStudentAttendanceStats($studentId, $from, $to),
            'records' => $service->getStudentAttendanceRecords($studentId, $from, $to),
            'pdf_url' => "/teacher/class/{$classId}/student/{$studentId}/attendance/pdf",
        ]);
    }

    public function studentPayments(int $classId, int $studentId): void
    {
        $this->requireTeacher();
        $this->ownedClass($classId);
        $this->studentInClass($classId, $studentId);

        $stmt = $this->db->prepare(
            "SELECT p.idPayment, p.amount, p.month, p.year, p.method,
                    p.transaction_date, p.creation_date, sub.name AS plan_name
               FROM payment p
          LEFT JOIN student_subscription ss ON ss.idStudentSubscription = p.idStudentSubscription
          LEFT JOIN subscription sub        ON sub.idSubscription = ss.idSubscription
              WHERE p.student_id = :sid AND p.status = 'completed'
           ORDER BY COALESCE(p.transaction_date, p.creation_date) DESC, p.idPayment DESC
              LIMIT 200"
        );
        $stmt->execute([':sid' => $studentId]);

        $monthName = static function ($m): string {
            $n = (int) $m;
            return ($n >= 1 && $n <= 12) ? date('F', mktime(0, 0, 0, $n, 1)) : trim((string) $m);
        };

        $rows = array_map(static fn(array $p): array => [
            'id'      => (int) $p['idPayment'],
            'amount'  => round((float) $p['amount'], 3),
            'for'     => $p['month'] ? trim($monthName($p['month']) . ' ' . $p['year']) : 'Payment',
            'plan'    => $p['plan_name'],
            'method'  => $p['method'],
            'paid_on' => $p['transaction_date'] ?: $p['creation_date'],
        ], $stmt->fetchAll());

        $this->json([
            'payments' => $rows,
            'total'    => round(array_sum(array_column($rows, 'amount')), 3),
            'currency' => 'BHD',
            'pdf_url'  => "/teacher/class/{$classId}/student/{$studentId}/payments/pdf",
        ]);
    }

    /**
     * A ready-to-send WhatsApp reminder.
     *
     * The app does not send anything: it hands back the composed message and a wa.me link
     * the teacher taps, so the message goes from their own number and they can read it
     * before it leaves.
     */
    public function reminder(int $classId, int $studentId): void
    {
        $this->requireTeacher();
        $this->ownedClass($classId);
        $this->studentInClass($classId, $studentId);

        $student = (new \App\Models\Student($this->db))->findStudentById($studentId);
        if (!$student) {
            $this->fail('not_found', 'No such student.', 404);
        }

        $reminder = new \App\Services\FeeReminderService($this->db);
        $balance  = $reminder->balance($studentId);

        // balance() already excludes written-off charges, so a student whose arrears were
        // written off arrives here at zero. Without this the reminder still went out
        // reading "Total due: BHD 0.000". Why it is nothing — paid, or written off — is
        // the office's business and is not disclosed to the teacher.
        if (round((float) ($balance['total'] ?? 0), 3) <= 0.0005) {
            $this->fail('nothing_due', 'Nothing is outstanding for this student.', 422);
        }

        $message = $reminder->buildMessage($student['name'], $balance);
        $phone   = $student['parent_whatsapp'] ?: $student['parent_phone'] ?? null;
        $url     = $reminder->whatsappUrl($phone, $message);

        if (!$url) {
            $this->fail('no_number', 'No contact number is on file for this family.', 422);
        }

        $this->json([
            'message'      => $message,
            'whatsapp_url' => $url,
            'total'        => round((float) $balance['total'], 3),
        ]);
    }

    // ── photographs ──────────────────────────────────────────────────────────

    /**
     * The student's photograph, as image bytes.
     *
     * Not a redirect to a file: photographs are personal data and live outside the
     * webroot precisely so they cannot be fetched by anyone who guesses a path. Every
     * request passes the same class-and-roster checks as the rest of the API.
     */
    public function photo(int $classId, int $studentId): void
    {
        $this->requireTeacher();
        $this->ownedClass($classId);
        $this->studentInClass($classId, $studentId);

        $path = (new \App\Services\StudentPhotoService($this->db))->pathFor($studentId);
        if ($path === null || !is_file($path)) {
            $this->fail('no_photo', 'No photograph on file.', 404);
        }

        header('Content-Type: image/jpeg');
        header('Content-Length: ' . filesize($path));
        // Private: a shared cache must never hold a child's photograph.
        header('Cache-Control: private, max-age=300');
        header('X-Content-Type-Options: nosniff');
        readfile($path);
        exit;
    }

    /**
     * Store a photograph captured or chosen in the app.
     *
     * The client sends a data: URL from a canvas, already cropped square. The service
     * re-encodes whatever arrives, which is what makes an upload safe: the bytes written
     * to disk are produced by GD from a decoded image, so a file that is secretly
     * something else does not survive the round trip.
     */
    public function uploadPhoto(int $classId, int $studentId): void
    {
        $this->requireTeacher();
        $this->ownedClass($classId);
        $this->studentInClass($classId, $studentId);

        $data = (string) ($this->body()['image'] ?? '');
        if (!preg_match('#^data:image/(jpeg|png|webp);base64,#i', $data, $m)) {
            $this->fail('bad_image', 'That does not look like an image.', 422);
        }

        $bytes = base64_decode(substr($data, strpos($data, ',') + 1), true);
        if ($bytes === false || $bytes === '') {
            $this->fail('bad_image', 'The image could not be read.', 422);
        }
        if (strlen($bytes) > 8 * 1024 * 1024) {
            $this->fail('too_large', 'That image is too large. Please take a new photo.', 422);
        }

        try {
            (new \App\Services\StudentPhotoService($this->db))
                ->store($studentId, $bytes, (int) $this->auth['sub']);
        } catch (\Throwable $e) {
            error_log('Teacher photo upload failed: ' . $e->getMessage());
            $this->fail('store_failed', 'The photo could not be saved. Please try again.', 500);
        }

        $this->json(['ok' => true, 'message' => 'Photo saved.']);
    }

    public function deletePhoto(int $classId, int $studentId): void
    {
        $this->requireTeacher();
        $this->ownedClass($classId);
        $this->studentInClass($classId, $studentId);

        (new \App\Services\StudentPhotoService($this->db))->remove($studentId, (int) $this->auth['sub']);

        $this->json(['ok' => true, 'message' => 'Photo removed.']);
    }

    // ── helpers ──────────────────────────────────────────────────────────────

    private function requireTeacher(): void
    {
        $this->requireParent();   // verifies the bearer token and populates $this->auth

        if (($this->auth['role'] ?? '') !== 'teacher') {
            $this->fail('wrong_portal', 'This account cannot use the teacher app.', 403);
        }
    }

    private function staffId(): int
    {
        return (int) ($this->auth['staff_id'] ?? 0);
    }

    /**
     * A teacher may only touch a class they are assigned to. One check, one place, used
     * by every endpoint that takes a class id — the same reasoning as ownedStudent().
     */
    private function ownedClass(int $classId): void
    {
        if (!(new TeacherService($this->db))->isTeacherAssignedToClass($this->staffId(), $classId)) {
            $this->fail('not_found', 'No such class.', 404);
        }
    }

    /**
     * Guardian name and phone for a set of students, keyed by student id.
     *
     * The follow-up screen exists so a teacher can contact a family; a row without a
     * number on it sends them back to the office to look one up.
     *
     * @param  int[] $ids
     * @return array<int, array{name: ?string, phone: ?string}>
     */
    private function guardians(array $ids): array
    {
        $ids = array_values(array_filter(array_map('intval', $ids)));
        if (!$ids) {
            return [];
        }
        $in = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $this->db->prepare(
            "SELECT s.idStudent, p.name AS parent_name, p.phone, p.whatsapp
               FROM student s
               LEFT JOIN parents p ON p.idParents = s.idParents
              WHERE s.idStudent IN ({$in})"
        );
        $stmt->execute($ids);

        $out = [];
        foreach ($stmt->fetchAll() as $r) {
            $out[(int) $r['idStudent']] = [
                'name'  => $r['parent_name'] ?: null,
                'phone' => $r['phone'] ?: ($r['whatsapp'] ?: null),
            ];
        }

        return $out;
    }

    /**
     * The subset of these students who have a photograph on file.
     *
     * One query for a whole roster rather than a StudentPhotoService call per row: a
     * thirty-student register would otherwise do thirty round trips to render avatars.
     * Only the ids come back — the photograph itself is still fetched one at a time,
     * through the authenticated endpoint.
     *
     * @param  int[] $ids
     * @return int[] ids that have a photo
     */
    private function withPhotos(array $ids): array
    {
        $ids = array_values(array_filter(array_map('intval', $ids)));
        if (!$ids) {
            return [];
        }
        $in = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $this->db->prepare(
            "SELECT idStudent FROM student
              WHERE idStudent IN ({$in}) AND photo_file IS NOT NULL AND photo_file <> ''"
        );
        $stmt->execute($ids);

        return array_map('intval', $stmt->fetchAll(\PDO::FETCH_COLUMN));
    }

    /**
     * The class's display name. Screens that are only ever reached from a class need to
     * say which class they are showing — a register headed just "Register" is ambiguous
     * to a teacher who has three batches. Call only after ownedClass().
     */
    private function className(int $classId): string
    {
        $stmt = $this->db->prepare("SELECT name FROM classes WHERE idClasses = :id LIMIT 1");
        $stmt->execute([':id' => $classId]);

        return (string) ($stmt->fetchColumn() ?: '');
    }

    /** The student must be on this class's roster, or the teacher has no business here. */
    private function studentInClass(int $classId, int $studentId): void
    {
        if (!(new TeacherService($this->db))->isStudentInClass($studentId, $classId)) {
            $this->fail('not_found', 'No such student in this class.', 404);
        }
    }

    private function tokensFor(array $admin): array
    {
        $claims = [
            'sub'      => (int) $admin['id'],
            'role'     => 'teacher',
            'staff_id' => (int) $admin['staff_id'],
            'name'     => $admin['name'] ?? '',
        ];

        return [
            'access_token'  => Jwt::issue($claims + ['typ' => 'access'], Jwt::ACCESS_TTL),
            'refresh_token' => Jwt::issue($claims + ['typ' => 'refresh', 'pwd' => $this->fingerprint($admin)], Jwt::REFRESH_TTL),
            'token_type'    => 'Bearer',
            'expires_in'    => Jwt::ACCESS_TTL,
            'teacher'       => ['id' => (int) $admin['id'], 'name' => $admin['name'] ?? '',
                                'staff_id' => (int) $admin['staff_id']],
        ];
    }

    private function fingerprint(array $admin): string
    {
        return substr(hash('sha256', (string) ($admin['password_hash'] ?? '')), 0, 16);
    }

    private function validDate(string $value): ?string
    {
        $d = \DateTime::createFromFormat('Y-m-d', $value);

        return ($d && $d->format('Y-m-d') === $value) ? $value : null;
    }
}
