<?php

namespace App\Controllers\Api;

use App\Services\PendingService;
use App\Core\AcademicYear;

/**
 * Everything the parent portal reads.
 *
 * GET /api/v1/children                      the family, with a due total each
 * GET /api/v1/children/{id}                 one child, in full
 * GET /api/v1/children/{id}/fees            pending months and charges
 * GET /api/v1/children/{id}/payments        payment history
 * GET /api/v1/children/{id}/attendance      register, with a summary
 * GET /api/v1/children/{id}/timetable       the week
 * PATCH /api/v1/profile                     the parent's own contact details
 *
 * Attendance and timetable are new to parents. The data has been collected all along —
 * 5,625 attendance records — and never shown to the families it is about.
 */
final class ParentApiController extends BaseApiController
{
    // ── the family ───────────────────────────────────────────────────────────

    public function children(): void
    {
        $this->requireParent();

        $stmt = $this->db->prepare(
            "SELECT s.idStudent, s.gRNumber, s.name, s.gender, s.dob_date, s.transport,
                    (s.photo_file IS NOT NULL AND s.photo_file <> '') AS has_photo,
                    c.name AS class_name, c.idClasses,
                    sub.name AS plan_name, ss.fee_snapshot,
                    ss.commencingDate, ss.endDate,
                    (ss.idStudentSubscription IS NOT NULL
                     AND ss.commencingDate <= CURDATE()
                     AND (ss.endDate IS NULL OR ss.endDate >= CURDATE())) AS is_enrolled
               FROM student s
          LEFT JOIN student_subscription ss
                 ON ss.idStudent = s.idStudent AND ss.flag = 1
                AND ss.idStudentSubscription = (
                      SELECT x.idStudentSubscription FROM student_subscription x
                       WHERE x.idStudent = s.idStudent AND x.flag = 1
                    ORDER BY x.commencingDate DESC, x.idStudentSubscription DESC LIMIT 1)
          LEFT JOIN subscription sub ON sub.idSubscription = ss.idSubscription
          LEFT JOIN student_class sc
                 ON sc.idStudent = s.idStudent
                AND sc.idStudentSubscription = ss.idStudentSubscription
          LEFT JOIN classes c ON c.idClasses = sc.idClasses
              WHERE s.idParents = :pid AND s.merged_into IS NULL
           ORDER BY s.name"
        );
        $stmt->execute([':pid' => $this->parentId()]);
        $rows = $stmt->fetchAll();

        $pending  = new PendingService($this->db);
        $children = [];
        $familyDue = 0.0;

        foreach ($rows as $r) {
            $due = $this->dueTotal($pending, (int) $r['idStudent']);
            $familyDue += $due;
            $children[] = [
                'id'          => (int) $r['idStudent'],
                'has_photo'   => (bool) $r['has_photo'],
                'gr_number'   => $r['gRNumber'],
                'name'        => $r['name'],
                'class'       => $r['class_name'],
                'plan'        => $r['plan_name'],
                'enrolled'    => (bool) $r['is_enrolled'],
                'transport'   => (bool) $r['transport'],
                'amount_due'  => round($due, 3),
                'attendance'  => $this->attendanceSummary((int) $r['idStudent']),
            ];
        }

        $this->json([
            'children'  => $children,
            'total_due' => round($familyDue, 3),
            'currency'  => 'BD',
        ]);
    }

    public function child(int $id): void
    {
        $this->requireParent();
        $s = $this->ownedStudent($id);

        $this->json(['child' => [
            'id'         => (int) $s['idStudent'],
            'has_photo'  => !empty($s['photo_file']),
            'gr_number'  => $s['gRNumber'],
            'name'       => $s['name'],
            'gender'     => $s['gender'],
            'dob'        => $s['dob_date'],
            'nationality'=> $s['nationality'] ?? null,
            'transport'  => (bool) ($s['transport'] ?? 0),
            'bus_stop'   => $s['bus_stop'] ?? null,
            'attendance' => $this->attendanceSummary($id),
        ]]);
    }

    // ── money ────────────────────────────────────────────────────────────────

    public function fees(int $id): void
    {
        $this->requireParent();
        $this->ownedStudent($id);

        $pending = (new PendingService($this->db))->getStudentPendingFees($id, false);
        $items   = [];
        $total   = 0.0;

        // Keys come from PendingService: fee_amount, month_name, subscription_name.
        foreach ($pending as $row) {
            $amount = (float) ($row['fee_amount'] ?? 0);
            $total += $amount;
            $items[] = [
                'kind'        => !empty($row['is_online_month']) ? 'online_month' : 'subscription',
                'description' => trim(($row['month_name'] ?? 'Monthly fee') . ' ' . ($row['year'] ?? '')),
                'month'       => $row['month_name'] ?? null,
                'year'        => isset($row['year']) ? (int) $row['year'] : null,
                'plan'        => $row['subscription_name'] ?? null,
                'amount'      => round($amount, 3),
                // An advance is a month paid ahead of its due date, not an arrear. The UI
                // labels it so a parent is not told they are behind when they are ahead.
                'is_advance'  => (bool) ($row['is_advance'] ?? false),
                'reference'   => $row['idStudentSubscription'] ?? null,
            ];
        }

        $this->json(['items' => $items, 'total' => round($total, 3), 'currency' => 'BD']);
    }

    public function payments(int $id): void
    {
        $this->requireParent();
        $this->ownedStudent($id);

        $stmt = $this->db->prepare(
            "SELECT p.idPayment, p.amount, p.month, p.year, p.method,
                    p.transaction_date, p.creation_date, p.payment_reference,
                    p.misc_fee_description, sub.name AS plan_name
               FROM payment p
          LEFT JOIN student_subscription ss ON ss.idStudentSubscription = p.idStudentSubscription
          LEFT JOIN subscription sub        ON sub.idSubscription = ss.idSubscription
              WHERE p.student_id = :sid AND p.status = 'completed'
           ORDER BY COALESCE(p.transaction_date, p.creation_date) DESC, p.idPayment DESC
              LIMIT 200"
        );
        $stmt->execute([':sid' => $id]);

        // payment.month is stored as a number. "3 2026" is not what a parent reads.
        $monthName = static function ($m): string {
            $n = (int) $m;
            return ($n >= 1 && $n <= 12)
                ? date('F', mktime(0, 0, 0, $n, 1))
                : trim((string) $m);
        };

        $payments = array_map(static fn(array $p): array => [
            'id'          => (int) $p['idPayment'],
            'amount'      => round((float) $p['amount'], 3),
            'for'         => $p['month']
                ? trim($monthName($p['month']) . ' ' . $p['year'])
                : ($p['misc_fee_description'] ?: 'Payment'),
            'plan'        => $p['plan_name'],
            'method'      => $p['method'],
            'paid_on'     => $p['transaction_date'] ?: $p['creation_date'],
            'reference'   => $p['payment_reference'] ?: null,
            'receipt_url' => '/parent/fees/download_receipt/' . (int) $p['idPayment'],
        ], $stmt->fetchAll());

        $this->json([
            'payments' => $payments,
            'total_paid' => round(array_sum(array_column($payments, 'amount')), 3),
            'currency' => 'BD',
        ]);
    }

    // ── attendance: new to parents ───────────────────────────────────────────

    public function attendance(int $id): void
    {
        $this->requireParent();
        $this->ownedStudent($id);

        // Defaults to the academic session, overridable with ?from= and ?to=.
        $session = AcademicYear::current();
        $from = $this->validDate($_GET['from'] ?? '') ?? $session['start'];
        $to   = $this->validDate($_GET['to'] ?? '')   ?? $session['end'];

        $stmt = $this->db->prepare(
            "SELECT a.attendance_date, a.status, c.name AS class_name
               FROM attendance a
          LEFT JOIN classes c ON c.idClasses = a.idClass
              WHERE a.idStudent = :sid
                AND a.attendance_date BETWEEN :from AND :to
           ORDER BY a.attendance_date DESC"
        );
        $stmt->execute([':sid' => $id, ':from' => $from, ':to' => $to]);
        $rows = $stmt->fetchAll();

        $counts = ['present' => 0, 'absent' => 0, 'late' => 0];
        foreach ($rows as $r) {
            $status = strtolower((string) $r['status']);
            if (isset($counts[$status])) {
                $counts[$status]++;
            }
        }
        $marked = array_sum($counts);

        $this->json([
            'from' => $from,
            'to'   => $to,
            'summary' => $counts + [
                'total'    => $marked,
                // Late still means they were there. A rate that counted lateness as absence
                // would tell a parent their child missed days they actually attended.
                'rate'     => $marked > 0 ? round((($counts['present'] + $counts['late']) / $marked) * 100) : null,
            ],
            'records' => array_map(static fn(array $r): array => [
                'date'   => $r['attendance_date'],
                'status' => strtolower((string) $r['status']),
                'class'  => $r['class_name'],
            ], $rows),
        ]);
    }

    // ── timetable: also new ──────────────────────────────────────────────────

    public function timetable(int $id): void
    {
        $this->requireParent();
        $this->ownedStudent($id);

        $stmt = $this->db->prepare(
            "SELECT t.day_of_week, t.period_number, t.start_time, t.end_time,
                    COALESCE(NULLIF(t.subject, ''), sj.name) AS subject,
                    st.name AS teacher, c.name AS class_name
               FROM class_timetable t
               JOIN student_class sc ON sc.idClasses = t.idClass
          LEFT JOIN classes c  ON c.idClasses = t.idClass
          LEFT JOIN subject sj ON sj.idSubject = t.idSubject
          LEFT JOIN staff st   ON st.idStaff = t.idStaff
              WHERE sc.idStudent = :sid
           GROUP BY t.id
           ORDER BY t.day_of_week, t.period_number, t.start_time"
        );
        $stmt->execute([':sid' => $id]);

        $days = [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday',
                 5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday'];
        $week = [];
        foreach ($stmt->fetchAll() as $r) {
            $d = (int) $r['day_of_week'];
            $week[$d]['day'] = $days[$d] ?? "Day {$d}";
            $week[$d]['periods'][] = [
                'period'  => (int) $r['period_number'],
                'from'    => substr((string) $r['start_time'], 0, 5),
                'to'      => substr((string) $r['end_time'], 0, 5),
                'subject' => $r['subject'] ?: 'Lesson',
                'teacher' => $r['teacher'],
            ];
        }
        ksort($week);

        $this->json(['week' => array_values($week), 'class' => $week ? reset($week)['day'] : null]);
    }

    // ── the parent's own details ─────────────────────────────────────────────

    public function updateProfile(): void
    {
        $this->requireParent();
        $body = $this->body();

        $phone    = trim((string) ($body['phone'] ?? ''));
        $whatsapp = trim((string) ($body['whatsapp'] ?? ''));

        // The school needs a way to reach a family. Everything else here is optional.
        if ($phone === '') {
            $this->fail('phone_required', 'A contact number is required.', 422);
        }

        $stmt = $this->db->prepare(
            "UPDATE parents SET phone = :phone, whatsapp = :whatsapp WHERE idParents = :id"
        );
        $stmt->execute([':phone' => $phone, ':whatsapp' => $whatsapp ?: null, ':id' => $this->parentId()]);

        $this->json(['ok' => true, 'message' => 'Your details have been updated.']);
    }

    // ── helpers ──────────────────────────────────────────────────────────────

    private function dueTotal(PendingService $pending, int $studentId): float
    {
        $rows = $pending->getStudentPendingFees($studentId, false);

        return array_sum(array_map(
            static fn(array $r): float => (float) ($r['fee_amount'] ?? 0),
            $rows
        ));
    }

    /**
     * Attendance for the current academic session.
     *
     * Not a rolling 90 days: a parent looking in September wants the year so far, and a
     * rolling window shows an empty register over every holiday — which reads as "no
     * data" rather than "no school".
     */
    private function attendanceSummary(int $studentId): array
    {
        $session = AcademicYear::current();
        $stmt = $this->db->prepare(
            "SELECT LOWER(status) AS status, COUNT(*) n
               FROM attendance
              WHERE idStudent = :sid AND attendance_date BETWEEN :from AND :to
           GROUP BY LOWER(status)"
        );
        $stmt->execute([':sid' => $studentId, ':from' => $session['start'], ':to' => $session['end']]);

        $counts = ['present' => 0, 'absent' => 0, 'late' => 0];
        foreach ($stmt->fetchAll() as $r) {
            if (isset($counts[$r['status']])) {
                $counts[$r['status']] = (int) $r['n'];
            }
        }
        $marked = array_sum($counts);

        return $counts + [
            'total' => $marked,
            'rate'  => $marked > 0 ? round((($counts['present'] + $counts['late']) / $marked) * 100) : null,
        ];
    }

    private function validDate(string $value): ?string
    {
        $d = \DateTime::createFromFormat('Y-m-d', $value);

        return ($d && $d->format('Y-m-d') === $value) ? $value : null;
    }

    /**
     * A child's photograph.
     *
     * Same rules as the teacher endpoint: the file lives outside the document root and
     * only ever reaches a browser through here, after ownedStudent() has confirmed this
     * parent is entitled to see this particular child. Private caching, because a shared
     * cache must never hold a photograph of a child.
     */
    public function photo(int $studentId): void
    {
        $this->requireParent();
        $this->ownedStudent($studentId);

        $path = (new \App\Services\StudentPhotoService($this->db))->pathFor($studentId);
        if ($path === null || !is_file($path)) {
            $this->fail('no_photo', 'No photograph on file.', 404);
        }

        header('Content-Type: image/jpeg');
        header('Content-Length: ' . filesize($path));
        header('Cache-Control: private, max-age=300');
        header('X-Content-Type-Options: nosniff');
        readfile($path);
        exit;
    }
}
