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

            $out[] = [
                'id'             => $classId,
                'name'           => $c['name'],
                'students'       => count($sheet),
                'marked_today'   => $marked,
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
            'name'      => $s['name'],
            'transport' => (bool) ($s['transport'] ?? 0),
        ], $students)]);
    }

    // ── attendance ───────────────────────────────────────────────────────────

    public function sheet(int $classId): void
    {
        $this->requireTeacher();
        $this->ownedClass($classId);

        $date = $this->validDate($_GET['date'] ?? '') ?? date('Y-m-d');
        $rows = (new TeacherService($this->db))->getAttendanceSheet($classId, $date);

        $this->json([
            'date'     => $date,
            'editable' => $date <= date('Y-m-d'),   // never a future register
            'students' => array_map(static fn(array $r): array => [
                'id'        => (int) $r['idStudent'],
                'gr_number' => $r['gRNumber'],
                'name'      => $r['name'],
                'status'    => $r['status'] ? strtolower($r['status']) : null,
                'remark'    => $r['remarks'] ?? null,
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

        $this->json([
            'from'    => $from,
            'to'      => $to,
            'stats'   => $service->getAttendanceStats($classId, $from, $to),
            'records' => $service->getAttendanceRecords($classId, $from, $to),
        ]);
    }

    // ── follow-ups ───────────────────────────────────────────────────────────

    public function followups(int $classId): void
    {
        $this->requireTeacher();
        $this->ownedClass($classId);

        $open = (new AttendanceFollowupService($this->db))->openForClass($classId);

        $this->json(['followups' => array_map(static fn(array $f): array => [
            'student_id' => (int) ($f['idStudent'] ?? $f['student_id'] ?? 0),
            'name'       => $f['student_name'] ?? $f['name'] ?? 'Student',
            'gr_number'  => $f['gRNumber'] ?? null,
            'missed'     => (int) ($f['streak'] ?? $f['missed'] ?? 0),
            'from'       => $f['first_absence'] ?? null,
            'to'         => $f['last_absence'] ?? null,
        ], $open)]);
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
                    'name'       => $s['name'],
                    'gr_number'  => $s['gRNumber'] ?? null,
                    'months'     => count($rows),
                    'amount_due' => round($due, 3),
                ];
            }
        }

        usort($out, static fn(array $a, array $b): int => $b['amount_due'] <=> $a['amount_due']);

        $this->json([
            'students' => $out,
            'total'    => round(array_sum(array_column($out, 'amount_due')), 3),
            'currency' => 'BHD',
        ]);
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
