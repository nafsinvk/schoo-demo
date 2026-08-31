<?php
namespace App\Controllers;
use App\Core\View;
use App\Core\Session;
use App\Core\TeacherAuthMiddleware;
use App\Services\TeacherService;
use App\Services\ActivityLogService;
use App\Config\Database;
use App\Models\Subscription;
use App\Models\ClassModel;
use App\Models\Student; // <-- Add this line
use App\Models\Payment;

class TeacherController
{
    private TeacherService $teacherService;
    public function __construct() {
        TeacherAuthMiddleware::requireTeacher();
        $this->teacherService = new TeacherService(Database::getConnection());
    }

    public function dashboard() {
        $staffId = Session::get('staff_id');
        $classes = $this->teacherService->getAssignedClasses($staffId);

        // How many students in each class are waiting to be followed up, so the
        // teacher sees it on the home screen rather than only after opening a class.
        $followup = new \App\Services\AttendanceFollowupService(Database::getConnection());
        foreach ($classes as $i => $c) {
            $classes[$i]['followup_count'] = count($followup->openForClass((int)$c['idClasses']));
        }

        View::render('teacher/dashboard', ['classes' => $classes], 'teacher_layout');
    }

    public function manageClass(int $classId) {
        $staffId = Session::get('staff_id');
        if (!$this->teacherService->isTeacherAssignedToClass($staffId, $classId)) {
            header('Location: /teacher/dashboard'); exit();
        }

        // Date range the roster covers. Defaults to the current academic session
        // (1 Jun 2025 – 30 Sep 2026 as of now); a teacher can widen or narrow it.
        [$rangeStart, $rangeEnd, $isDefaultRange] = $this->resolveRosterRange();

        // getStudentsInClass() already returns one row per student
        $students = $this->teacherService->getStudentsInClass($classId, $rangeStart, $rangeEnd);

        // Three buckets, not two. A student promoted into this class for a term that
        // starts in September is neither active yet nor past — filing them under "past"
        // would hide the incoming cohort from the receiving teacher.
        $activeStudents = [];
        $upcomingStudents = [];
        $expiredStudents = [];
        foreach ($students as $s) {
            if (!empty($s['is_active'])) {
                $activeStudents[] = $s;
            } elseif (!empty($s['is_upcoming'])) {
                $upcomingStudents[] = $s;
            } else {
                $expiredStudents[] = $s;
            }
        }

        $activeCount = count($activeStudents);
        $upcomingCount = count($upcomingStudents);
        $expiredCount = count($expiredStudents);

        // Incoming students belong with the current roster, flagged with their start date.
        $currentStudents = array_merge($activeStudents, $upcomingStudents);

        // Load class details so view can show the class name
        $classModel = new ClassModel(Database::getConnection());
        $class = $classModel->findById($classId) ?: ['name' => 'Unknown'];

        $subscriptions = (new Subscription(Database::getConnection()))->getAllSubscriptions();
        $terminatedStudents = $this->teacherService->getTerminatedStudentsInClass($classId);

        // Students whose last few classes were all absences and whom nobody has
        // followed up yet. Keyed by student id so the roster can badge a row without
        // a lookup per student.
        $followups = (new \App\Services\AttendanceFollowupService(Database::getConnection()))
            ->openForClass($classId);

        View::render('teacher/manage_class', [
            'students' => $students,
            'activeStudents' => $currentStudents,
            'upcomingStudents' => $upcomingStudents,
            'expiredStudents' => $expiredStudents,
            'terminatedStudents' => $terminatedStudents,
            'activeCount' => $activeCount,
            'upcomingCount' => $upcomingCount,
            'expiredCount' => $expiredCount,
            'terminatedCount' => count($terminatedStudents),
            'classId' => $classId,
            'class' => $class,
            'availableSubscriptions' => $subscriptions,
            'rangeStart' => $rangeStart,
            'rangeEnd' => $rangeEnd,
            'isDefaultRange' => $isDefaultRange,
            'defaultRangeLabel' => \App\Core\AcademicYear::describe(),
            'followups' => $followups
        ], 'teacher_layout');
    }

    /**
     * Show standalone pending page for active students only
     */
    public function showClassPendingActive(int $classId) {
        $staffId = Session::get('staff_id');
        if (!$this->teacherService->isTeacherAssignedToClass($staffId, $classId)) {
            header('Location: /teacher/dashboard'); exit();
        }

        // Same date range as the roster. Past students are included on purpose: a
        // student who left in June can still owe fees, and that is exactly who a
        // teacher needs to chase.
        [$rangeStart, $rangeEnd, $isDefaultRange] = $this->resolveRosterRange();

        $students = $this->teacherService->getStudentsInClass($classId, $rangeStart, $rangeEnd);

        // One query for the whole class instead of one per student. Asking the engine
        // 33 times took 0.96s for a single class; this takes about a quarter of that,
        // from the same subquery, so the figures cannot drift from the student page.
        $db = Database::getConnection();
        $ids = array_map(fn($s) => (int)($s['idStudent'] ?? 0), $students);
        $totals = (new \App\Services\PendingService($db))->totalsForStudents($ids);
        $miscTotals = (new \App\Models\StudentMiscFeeModel($db))->unpaidTotalsFor($ids);

        $rows = [];
        foreach ($students as $s) {
            $studentId = (int)($s['idStudent'] ?? 0);

            // Miscellaneous charges are counted alongside the months. Summing months
            // alone used to understate 27 parents' balances by BHD 125.000 between them,
            // and hid entirely anyone who owed nothing else.
            $t = $totals[$studentId] ?? ['total' => 0.0, 'months' => 0, 'months_list' => ''];
            $misc = $miscTotals[$studentId] ?? 0.0;
            $total = round($t['total'] + $misc, 3);

            if ($total <= 0.0005) continue;

            $rows[] = [
                'idStudent' => $studentId,
                'student_name' => $s['student_name'] ?? ($s['name'] ?? 'Unknown'),
                'gRNumber' => $s['gRNumber'] ?? '',
                'parent_name' => $s['parent_name'] ?? '',
                'parent_phone' => $s['parent_phone'] ?? '',
                'pending_months_list' => $t['months_list'],
                'pending_months_count' => $t['months'],
                'pending_fee_total' => number_format($total, 3, '.', ''),
                'misc_total' => $misc,
                'is_active' => (int)($s['is_active'] ?? 0),
                'is_terminated' => (int)($s['is_terminated'] ?? 0)
            ];
        }

        // Still-enrolled students first — they are the ones a teacher can act on today.
        usort($rows, function ($a, $b) {
            return [$b['is_active'], $a['student_name']] <=> [$a['is_active'], $b['student_name']];
        });

        View::render('teacher/pending_active', [
            'classId' => $classId,
            'class' => (new ClassModel(Database::getConnection()))->findById($classId) ?: ['name' => 'Unknown'],
            'rows' => $rows,
            'rangeStart' => $rangeStart,
            'rangeEnd' => $rangeEnd,
            'isDefaultRange' => $isDefaultRange
        ], 'teacher_layout');
    }

    public function searchStudentsJson() {
        header('Content-Type: application/json');
        $classId = (int)($_GET['class_id'] ?? 0);

        if (!$this->teacherService->isTeacherAssignedToClass((int)Session::get('staff_id'), $classId)) {
            http_response_code(403);
            echo json_encode(['error' => 'Unauthorized']);
            exit();
        }

        $query = $_GET['q'] ?? '';
        $results = $this->teacherService->searchStudentsNotInClass($classId, $query);
        echo json_encode($results);
    }

    public function addStudentToClass() {
        $studentId = (int)($_POST['student_id'] ?? 0);
        $classId = (int)($_POST['class_id'] ?? 0);
        $subId = (int)($_POST['subscription_id'] ?? 0);
        $startDate = $_POST['start_date'] ?? '';
        $endDate = $_POST['end_date'] ?? '';

        // This creates a student_subscription row, which is what the fee engine bills
        // against — so it must be gated on the teacher actually owning the class.
        if (!$this->teacherService->isTeacherAssignedToClass((int)Session::get('staff_id'), $classId)) {
            Session::flash('error', 'You are not assigned to that class.');
            header('Location: /teacher/dashboard');
            exit();
        }

        if (!$studentId || !$subId || !$this->isValidDate($startDate) || !$this->isValidDate($endDate)) {
            Session::flash('error', 'All fields are required, and the dates must be valid.');
            header('Location: /teacher/class/' . $classId);
            exit();
        }

        if ($endDate < $startDate) {
            Session::flash('error', 'The end date cannot be before the start date.');
            header('Location: /teacher/class/' . $classId);
            exit();
        }

        try {
            $this->teacherService->addStudentToClassAndSubscription($studentId, $classId, $subId, $startDate, $endDate);
            Session::flash('message', 'Student added successfully!');
        } catch (\Exception $e) {
            error_log('addStudentToClass failed: ' . $e->getMessage());
            Session::flash('error', 'The student could not be added. Please try again.');
        }

        header('Location: /teacher/class/' . $classId);
        exit();
    }

    /**
     * Promotion form: pick students, a class on the same course, and the new term.
     */
    public function showPromoteForm(int $classId) {
        $staffId = (int)Session::get('staff_id');
        if (!$this->teacherService->isTeacherAssignedToClass($staffId, $classId)) {
            header('Location: /teacher/dashboard');
            exit();
        }

        [$rangeStart, $rangeEnd, $isDefaultRange] = $this->resolveRosterRange();

        $classModel = new ClassModel(Database::getConnection());
        [$defaultStart, $defaultEnd] = $this->defaultPromotionTerm();

        View::render('teacher/promote', [
            'classId'       => $classId,
            'class'         => $classModel->findById($classId) ?: ['name' => 'Unknown'],
            'students'      => $this->teacherService->getStudentsInClass($classId, $rangeStart, $rangeEnd),
            'targetClasses' => $this->teacherService->getPromotionTargetClasses($classId),
            'defaultStart'  => $defaultStart,
            'defaultEnd'    => $defaultEnd,
            'rangeStart'    => $rangeStart,
            'rangeEnd'      => $rangeEnd,
            'isDefaultRange'=> $isDefaultRange,
            'message'       => Session::flash('message'),
            'error'         => Session::flash('error')
        ], 'teacher_layout');
    }

    /**
     * Applies a promotion. Each student is moved in their own transaction, so one
     * failure does not abandon the rest of the batch.
     */
    public function promoteStudents() {
        $staffId       = (int)Session::get('staff_id');
        $sourceClassId = (int)($_POST['source_class_id'] ?? 0);

        if (!$this->teacherService->isTeacherAssignedToClass($staffId, $sourceClassId)) {
            Session::flash('error', 'You are not assigned to that class.');
            header('Location: /teacher/dashboard');
            exit();
        }

        $studentIds    = array_map('intval', (array)($_POST['student_ids'] ?? []));
        $targetClassId = (int)($_POST['target_class_id'] ?? 0);
        $startDate     = $_POST['start_date'] ?? '';
        $endDate       = $_POST['end_date'] ?? '';

        $back = '/teacher/class/' . $sourceClassId . '/promote';

        if (empty($studentIds)) {
            Session::flash('error', 'Select at least one student to promote.');
            header('Location: ' . $back);
            exit();
        }
        if (!$targetClassId) {
            Session::flash('error', 'Choose a class to promote into.');
            header('Location: ' . $back);
            exit();
        }
        if (!$this->isValidDate($startDate) || !$this->isValidDate($endDate) || $endDate < $startDate) {
            Session::flash('error', 'Enter a valid subscription start and end date.');
            header('Location: ' . $back);
            exit();
        }

        try {
            $result = $this->teacherService->promoteStudents(
                $sourceClassId, $studentIds, $targetClassId, $startDate, $endDate
            );
        } catch (\RuntimeException $e) {
            Session::flash('error', $e->getMessage());
            header('Location: ' . $back);
            exit();
        } catch (\Exception $e) {
            error_log('Promotion batch failed: ' . $e->getMessage());
            Session::flash('error', 'The promotion could not be completed. Please try again.');
            header('Location: ' . $back);
            exit();
        }

        $targetName = '';
        foreach ($this->teacherService->getPromotionTargetClasses($sourceClassId) as $c) {
            if ((int)$c['idClasses'] === $targetClassId) { $targetName = $c['name']; break; }
        }

        ActivityLogService::log(
            'teacher',
            'promote_students',
            sprintf(
                'Promoted %d student(s) from class #%d to "%s" (#%d); each kept their existing '
                . 'subscription plan, new term %s to %s. Skipped: %d.',
                $result['promoted'], $sourceClassId, $targetName, $targetClassId,
                $startDate, $endDate, count($result['skipped'])
            ),
            null,
            (string)Session::get('staff_name'),
            'teacher'
        );

        if ($result['promoted'] > 0) {
            $msg = sprintf(
                '%d student%s promoted to %s. They no longer appear on this class roster.',
                $result['promoted'],
                $result['promoted'] === 1 ? '' : 's',
                $targetName !== '' ? $targetName : 'the new class'
            );
            if (!empty($result['skipped'])) {
                $msg .= sprintf(' %d could not be moved.', count($result['skipped']));
            }
            Session::flash('message', $msg);
        } else {
            Session::flash('error', 'No students were promoted. Please check your selection and try again.');
        }

        header('Location: /teacher/class/' . $sourceClassId);
        exit();
    }

    /**
     * Default term for a promotion: 1 September to 31 July of the following year.
     * Once September has passed, the next intake is the one being planned for.
     */
    private function defaultPromotionTerm(): array {
        $year = (int)date('Y');
        if ((int)date('n') > 9) {
            $year++;
        }

        return [sprintf('%d-09-01', $year), sprintf('%d-07-31', $year + 1)];
    }

    /**
     * The date range the class roster covers, from ?start_date / ?end_date.
     *
     * Falls back to the current academic session whenever a value is missing or not a
     * real date, so a mistyped URL shows the usual roster rather than an empty page.
     *
     * @return array{0:string,1:string,2:bool} start, end, and whether it is the default
     */
    private function resolveRosterRange(): array {
        $default = \App\Core\AcademicYear::current();

        $start = $_GET['start_date'] ?? '';
        $end   = $_GET['end_date'] ?? '';

        $start = (is_string($start) && $this->isValidDate($start)) ? $start : $default['start'];
        $end   = (is_string($end)   && $this->isValidDate($end))   ? $end   : $default['end'];

        // A backwards range would return nothing at all; swap rather than show an empty class.
        if ($end < $start) {
            [$start, $end] = [$end, $start];
        }

        $isDefault = ($start === $default['start'] && $end === $default['end']);

        return [$start, $end, $isDefault];
    }

    /** Accepts only a real YYYY-MM-DD calendar date. */
    private function isValidDate(string $date): bool {
        $d = \DateTime::createFromFormat('Y-m-d', $date);
        return $d !== false && $d->format('Y-m-d') === $date;
    }

    /**
     * Guards a student-scoped page: the teacher must own the class AND the student
     * must be enrolled in it. Owning the class alone is not enough — otherwise any
     * student ID can be swapped into the URL of a class you do own.
     */
    /**
     * GET /teacher/class/{class_id}/student/{student_id}/profile
     *
     * The student's profile, with the handful of fields a teacher may correct: their
     * name, the ways of contacting the parent, and transport. Everything else — GR
     * number, date of birth, fees, subscriptions — is the office's to change and is
     * shown read-only or not at all.
     */
    public function studentProfile(int $classId, int $studentId): void
    {
        $this->requireClassAndStudent($classId, $studentId);

        $db      = Database::getConnection();
        $student = (new Student($db))->findStudentById($studentId);
        if (!$student) {
            Session::flash('error', 'That student could not be found.');
            header('Location: /teacher/class/' . $classId);
            exit();
        }

        $classModel = new ClassModel($db);

        View::render('teacher/student_profile', [
            'student'    => $student,
            'classId'    => $classId,
            'class'      => $classModel->findById($classId) ?: ['name' => null],
            // Drives the locked transport switch, exactly as on the admin form.
            'planHasTransport' => (new Student($db))->activeSubscriptionHasTransport($studentId),
            'hasPhoto'   => (new \App\Services\StudentPhotoService($db))->hasPhoto($studentId),
            'message'    => Session::flash('message'),
            'error'      => Session::flash('error'),
        ], 'teacher_layout');
    }

    /**
     * POST /teacher/class/{class_id}/student/{student_id}/profile
     *
     * Saves only the fields the form offers. The narrow model methods exist for exactly
     * this reason — the admin's full update would blank the columns a teacher never sees.
     */
    public function updateStudentProfile(int $classId, int $studentId): void
    {
        $this->requireClassAndStudent($classId, $studentId);

        $db      = Database::getConnection();
        $model   = new Student($db);
        $student = $model->findStudentById($studentId);

        if (!$student) {
            Session::flash('error', 'That student could not be found.');
            header('Location: /teacher/class/' . $classId);
            exit();
        }

        $name = trim((string)($_POST['student_name'] ?? ''));
        if ($name === '') {
            Session::flash('error', 'The student name cannot be empty.');
            header('Location: /teacher/class/' . $classId . '/student/' . $studentId . '/profile');
            exit();
        }

        $email = trim((string)($_POST['parent_email'] ?? ''));
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            Session::flash('error', 'That e-mail address does not look right.');
            header('Location: /teacher/class/' . $classId . '/student/' . $studentId . '/profile');
            exit();
        }

        // Same rule as the admin screen: a student billed on a transport plan cannot be
        // saved as not using transport.
        $wantsTransport = !empty($_POST['student_transport']);
        if ($model->activeSubscriptionHasTransport($studentId) === true && !$wantsTransport) {
            Session::flash('error', 'This student is on a subscription that includes transport, so transport cannot be switched off. Ask the office to change their plan first.');
            header('Location: /teacher/class/' . $classId . '/student/' . $studentId . '/profile');
            exit();
        }

        $model->updateTeacherEditableFields($studentId, [
            'name'      => $name,
            'transport' => $wantsTransport ? 1 : 0,
            'bus_stop'  => $_POST['student_bus_stop'] ?? '',
        ]);

        if (!empty($student['idParents'])) {
            (new \App\Models\ParentModel($db))->updateContactDetails((int)$student['idParents'], [
                'phone'    => $_POST['parent_phone'] ?? '',
                'whatsapp' => $_POST['parent_whatsapp'] ?? '',
                'email'    => $email,
            ]);
        }

        ActivityLogService::log(
            'student',
            'profile_update',
            "Teacher updated the profile of student #{$studentId} ({$name}).",
            $studentId
        );

        Session::flash('message', 'Profile updated.');
        header('Location: /teacher/class/' . $classId . '/student/' . $studentId . '/profile');
        exit();
    }

    /**
     * POST /teacher/class/{class_id}/student/{student_id}/followup
     *
     * Clears the absence badge by recording what the teacher did about it. The badge
     * cannot be dismissed without a comment: the comment is the whole point, since it is
     * what the office reads to know the family was contacted.
     */
    public function closeFollowup(int $classId, int $studentId): void
    {
        $this->requireClassAndStudent($classId, $studentId);

        $service = new \App\Services\AttendanceFollowupService(Database::getConnection());

        try {
            $service->close($studentId, $classId, (string)($_POST['comment'] ?? ''), (int)Session::get('staff_id'));

            ActivityLogService::log(
                'attendance',
                'followup_closed',
                "Teacher logged an absence follow-up for student #{$studentId} in class #{$classId}.",
                $studentId
            );

            Session::flash('message', 'Follow-up recorded. Thank you.');
        } catch (\RuntimeException $e) {
            Session::flash('error', $e->getMessage());
        }

        header('Location: /teacher/class/' . $classId);
        exit();
    }

    private function requireClassAndStudent(int $classId, int $studentId): void {
        $staffId = (int)Session::get('staff_id');

        if (!$this->teacherService->isTeacherAssignedToClass($staffId, $classId)) {
            header('Location: /teacher/dashboard');
            exit();
        }

        if (!$this->teacherService->isStudentInClass($studentId, $classId)) {
            Session::flash('error', 'That student is not in this class.');
            header('Location: /teacher/class/' . $classId);
            exit();
        }
    }

    /**
     * GET /teacher/class/{class_id}/student/{student_id}/remind
     *
     * Records that a teacher set out to remind this parent, then hands off to WhatsApp.
     *
     * The message is built here rather than in the view so the figure quoted to the
     * parent is the one that gets logged — the two can never disagree. What is logged is
     * an intent: the link opens WhatsApp on the teacher's own phone, and nothing on the
     * server can see whether the message was actually sent.
     */
    public function sendReminder(int $classId, int $studentId): void
    {
        $this->requireClassAndStudent($classId, $studentId);

        $db = Database::getConnection();
        $student = (new Student($db))->findStudentById($studentId);

        if (!$student) {
            Session::flash('error', 'That student could not be found.');
            header('Location: /teacher/class/' . $classId);
            exit();
        }

        $reminder = new \App\Services\FeeReminderService($db);
        $balance  = $reminder->balance($studentId);

        // Nothing owed, nothing to chase.
        //
        // balance() already excludes written-off charges, so a student whose arrears
        // have all been written off reaches here with a total of zero. Without this the
        // reminder still went out reading "has an outstanding balance. Total due:
        // BHD 0.000" — the roster's WhatsApp button is offered whenever a phone number
        // exists, not only when money is owed, so it is reachable for exactly the
        // students the office has just written off.
        //
        // The teacher is told nothing is outstanding; why it is nothing — paid, or
        // written off — is the office's business and is not disclosed here.
        if (round((float)($balance['total'] ?? 0), 3) <= 0.0005) {
            Session::flash('message', trim((string)$student['name']) . ' has nothing outstanding, so no reminder was sent.');
            header('Location: /teacher/class/' . $classId . '/pending');
            exit();
        }

        $phone = $student['parent_phone'] ?? $student['whatsapp'] ?? '';
        $url   = $reminder->whatsappUrl(
            $phone,
            $reminder->buildMessage(trim((string)$student['name']), $balance)
        );

        if ($url === null) {
            Session::flash('error', 'No usable WhatsApp number is on file for this parent.');
            header('Location: /teacher/class/' . $classId);
            exit();
        }

        $reminder->logIntent($studentId, $student + ['parent_phone' => $phone], $balance);

        header('Location: ' . $url);
        exit();
    }

    public function showAttendanceSheet(int $classId) {
        $staffId = Session::get('staff_id');
        if (!$this->teacherService->isTeacherAssignedToClass($staffId, $classId)) {
             header('Location: /teacher/dashboard'); exit();
        }
        $date = $_GET['date'] ?? date('Y-m-d');
        $attendanceData = $this->teacherService->getAttendanceSheet($classId, $date);

        // A sheet already filled in looks identical to a blank one, so there is nothing
        // stopping a teacher overwriting this morning's work by accident.
        $stmt = Database::getConnection()->prepare(
            "SELECT COUNT(*) AS marks, MAX(created_at) AS marked_at
               FROM attendance WHERE idClass = :c AND attendance_date = :d"
        );
        $stmt->execute([':c' => $classId, ':d' => $date]);
        $already = $stmt->fetch(\PDO::FETCH_ASSOC) ?: ['marks' => 0, 'marked_at' => null];

        // The app bar names the class the sheet belongs to.
        $class = (new ClassModel(Database::getConnection()))->findById($classId) ?: ['name' => null];

        // The same follow-up list the roster shows. Marking a register is exactly when
        // a teacher notices somebody has stopped coming, so it belongs on this page too.
        $followups = (new \App\Services\AttendanceFollowupService(Database::getConnection()))
            ->openForClass($classId);

        View::render('teacher/attendance', [
            'attendanceData' => $attendanceData,
            'classId' => $classId,
            'class' => $class,
            'currentDate' => $date,
            'followups' => $followups,
            'alreadyMarked' => (int)($already['marks'] ?? 0),
            'markedAt' => $already['marked_at'] ?? null,
        ], 'teacher_layout');
    }

    public function showStudentPayments(int $classId, int $studentId) {
        $this->requireClassAndStudent($classId, $studentId);

        $studentModel = new Student(Database::getConnection());
        $student = $studentModel->findStudentById($studentId);
        if (!$student) {
            Session::flash('error', 'Student not found.');
            header('Location: /teacher/class/' . $classId);
            exit();
        }

        $paymentModel = new Payment(Database::getConnection());
        $page = max(1, (int)($_GET['page'] ?? 1));
        $limit = 20;
        $offset = ($page - 1) * $limit;

        $payments = $paymentModel->getPaymentsByStudentId($studentId);
        $totalPaid = $paymentModel->getTotalPaidByStudentId($studentId);

        View::render('teacher/student_payments', [
            'classId' => $classId,
            'student' => $student,
            'payments' => $payments,
            'totalPaid' => $totalPaid,
            'page' => $page,
            'limit' => $limit
        ], 'teacher_layout');
    }

    public function downloadStudentPaymentsPdf(int $classId, int $studentId) {
        $this->requireClassAndStudent($classId, $studentId);

        $studentModel = new Student(Database::getConnection());
        $student = $studentModel->findStudentById($studentId);
        if (!$student) {
            Session::flash('error', 'Student not found.');
            header('Location: /teacher/class/' . $classId);
            exit();
        }

        $paymentModel = new Payment(Database::getConnection());
        $payments = $paymentModel->getPaymentsByStudentId($studentId);
        $totalPaid = $paymentModel->getTotalPaidByStudentId($studentId);

        $pdfService = new \App\Services\PdfService();
        $pdfContent = $pdfService->generatePaymentHistoryPdf($student, $payments, $totalPaid);
        
        // Output PDF
        $filename = 'Payment_History_' . $student['gRNumber'] . '_' . date('Y-m-d') . '.pdf';
        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Content-Length: ' . strlen($pdfContent));
        echo $pdfContent;
        exit();
    }

    public function saveAttendance() {
        $staffId = (int)Session::get('staff_id');
        $classId = (int)($_POST['class_id'] ?? 0);
        $date = $_POST['date'] ?? '';
        $statuses = $_POST['status'] ?? [];
        $remarks = $_POST['remarks'] ?? [];

        // Writes here are an upsert on (idStudent, idClass, attendance_date), so an
        // unguarded save silently overwrites another teacher's marks.
        if (!$this->teacherService->isTeacherAssignedToClass($staffId, $classId)) {
            Session::flash('error', 'You are not assigned to that class.');
            header('Location: /teacher/dashboard');
            exit();
        }

        if (!$this->isValidDate($date) || !is_array($statuses) || empty($statuses)) {
            Session::flash('error', 'Failed to save attendance: no valid date or entries were submitted.');
            header('Location: /teacher/attendance/' . $classId);
            exit();
        }

        // Keep only students actually on this class roster, with a valid status value.
        // Student IDs arrive as array keys from the form and are otherwise unchecked.
        $roster  = $this->teacherService->getRosterStudentIds($classId);
        $allowed = ['present', 'absent', 'late'];

        $cleanStatuses = [];
        $cleanRemarks  = [];
        $rejected      = 0;

        foreach ($statuses as $studentId => $status) {
            $studentId = (int)$studentId;
            if (!isset($roster[$studentId]) || !in_array($status, $allowed, true)) {
                $rejected++;
                continue;
            }
            $cleanStatuses[$studentId] = $status;
            $remark = $remarks[$studentId] ?? null;
            $cleanRemarks[$studentId] = is_string($remark) ? mb_substr(trim($remark), 0, 255) : null;
        }

        if (empty($cleanStatuses)) {
            Session::flash('error', 'Failed to save attendance: none of the submitted entries were valid for this class.');
            header('Location: /teacher/attendance/' . $classId . '?date=' . urlencode($date));
            exit();
        }

        try {
            $this->teacherService->saveAttendance($classId, $staffId, $date, $cleanStatuses, $cleanRemarks);
            $message = 'Attendance saved successfully!';
            if ($rejected > 0) {
                $message .= " {$rejected} entr" . ($rejected === 1 ? 'y was' : 'ies were')
                          . ' skipped because the student is not on this class roster.';
            }
            Session::flash('message', $message);
        } catch (\Exception $e) {
            error_log('saveAttendance failed: ' . $e->getMessage());
            Session::flash('error', 'Attendance could not be saved. Please try again.');
        }

        header('Location: /teacher/attendance/' . $classId . '?date=' . urlencode($date));
        exit();
    }

    public function viewAttendanceRecords(int $classId) {
        $staffId = Session::get('staff_id');
        if (!$this->teacherService->isTeacherAssignedToClass($staffId, $classId)) {
            header('Location: /teacher/dashboard'); exit();
        }

        // Default to previous month
        $defaultEndDate = date('Y-m-d');
        $defaultStartDate = date('Y-m-d', strtotime('-1 month'));

        $startDate = $_GET['start_date'] ?? $defaultStartDate;
        $endDate = $_GET['end_date'] ?? $defaultEndDate;

        // Get attendance records and statistics
        $records = $this->teacherService->getAttendanceRecords($classId, $startDate, $endDate);
        $stats = $this->teacherService->getAttendanceStats($classId, $startDate, $endDate);
        
        // Get students with high absences (more than 2)
        $highAbsenceStudents = $this->teacherService->getStudentsWithHighAbsences($classId, $startDate, $endDate, 2);

        // Get class details
        $classModel = new ClassModel(Database::getConnection());
        $class = $classModel->findById($classId) ?: ['name' => 'Unknown'];

        // Group records by date for better display
        $recordsByDate = [];
        foreach ($records as $record) {
            $date = $record['attendance_date'];
            if (!isset($recordsByDate[$date])) {
                $recordsByDate[$date] = [];
            }
            $recordsByDate[$date][] = $record;
        }

        View::render('teacher/view_attendance', [
            'classId' => $classId,
            'class' => $class,
            'startDate' => $startDate,
            'endDate' => $endDate,
            'records' => $records,
            'recordsByDate' => $recordsByDate,
            'stats' => $stats,
            'highAbsenceStudents' => $highAbsenceStudents
        ], 'teacher_layout');
    }

    public function downloadAttendancePdf(int $classId) {
        $staffId = Session::get('staff_id');
        if (!$this->teacherService->isTeacherAssignedToClass($staffId, $classId)) {
            header('Location: /teacher/dashboard'); exit();
        }

        // Default to previous month
        $defaultEndDate = date('Y-m-d');
        $defaultStartDate = date('Y-m-d', strtotime('-1 month'));

        $startDate = $_GET['start_date'] ?? $defaultStartDate;
        $endDate = $_GET['end_date'] ?? $defaultEndDate;

        // Get attendance records and statistics
        $records = $this->teacherService->getAttendanceRecords($classId, $startDate, $endDate);
        $stats = $this->teacherService->getAttendanceStats($classId, $startDate, $endDate);

        // Get class details
        $classModel = new ClassModel(Database::getConnection());
        $class = $classModel->findById($classId) ?: ['name' => 'Unknown'];

        $pdfService = new \App\Services\PdfService();
        $pdfContent = $pdfService->generateAttendancePdf($class, $records, $stats, $startDate, $endDate);
        
        // Output PDF
        $filename = 'Attendance_Report_' . str_replace(' ', '_', $class['name']) . '_' . date('Y-m-d', strtotime($startDate)) . '_to_' . date('Y-m-d', strtotime($endDate)) . '.pdf';
        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Content-Length: ' . strlen($pdfContent));
        echo $pdfContent;
        exit();
    }

    public function viewStudentAttendance(int $classId, int $studentId) {
        $this->requireClassAndStudent($classId, $studentId);

        // Get student details
        $studentModel = new Student(Database::getConnection());
        $student = $studentModel->findStudentById($studentId);
        if (!$student) {
            Session::flash('error', 'Student not found.');
            header('Location: /teacher/class/' . $classId);
            exit();
        }

        // Default to subscription start date or 6 months ago as fallback
        $subscriptionStartDate = $this->teacherService->getStudentSubscriptionStartDate($studentId);
        
        // Convert datetime to date format (strip time component)
        if ($subscriptionStartDate) {
            $subscriptionStartDate = date('Y-m-d', strtotime($subscriptionStartDate));
        }
        
        $defaultStartDate = $subscriptionStartDate ? $subscriptionStartDate : date('Y-m-d', strtotime('-6 months'));
        $defaultEndDate = date('Y-m-d');

        $startDate = $_GET['start_date'] ?? $defaultStartDate;
        $endDate = $_GET['end_date'] ?? $defaultEndDate;

        // Ensure dates are in proper format and never empty
        if (empty($startDate)) {
            $startDate = date('Y-m-d', strtotime('-6 months'));
        } else {
            // Strip time component if present
            $startDate = date('Y-m-d', strtotime($startDate));
        }
        
        if (empty($endDate)) {
            $endDate = date('Y-m-d');
        } else {
            // Ensure proper format
            $endDate = date('Y-m-d', strtotime($endDate));
        }

        // Get attendance records and statistics
        $records = $this->teacherService->getStudentAttendanceRecords($studentId, $startDate, $endDate);
        $stats = $this->teacherService->getStudentAttendanceStats($studentId, $startDate, $endDate);

        // Get class details
        $classModel = new ClassModel(Database::getConnection());
        $class = $classModel->findById($classId) ?: ['name' => 'Unknown'];

        View::render('teacher/student_attendance', [
            'classId' => $classId,
            'class' => $class,
            'student' => $student,
            'startDate' => $startDate,
            'endDate' => $endDate,
            'records' => $records,
            'stats' => $stats
        ], 'teacher_layout');
    }
    public function downloadStudentAttendancePdf(int $classId, int $studentId) {
        $this->requireClassAndStudent($classId, $studentId);

        // Get student details
        $studentModel = new Student(Database::getConnection());
        $student = $studentModel->findStudentById($studentId);
        if (!$student) {
            Session::flash('error', 'Student not found.');
            header('Location: /teacher/class/' . $classId);
            exit();
        }

        // Get class details
        $classModel = new ClassModel(Database::getConnection());
        $class = $classModel->findById($classId) ?: ['name' => 'Unknown'];

        // Get date range
        $subscriptionStartDate = $this->teacherService->getStudentSubscriptionStartDate($studentId);
        if ($subscriptionStartDate) {
            $subscriptionStartDate = date('Y-m-d', strtotime($subscriptionStartDate));
        }
        $defaultStartDate = $subscriptionStartDate ?: date('Y-m-d', strtotime('-1 month'));
        
        $startDate = $_GET['start_date'] ?? $defaultStartDate;
        $endDate = $_GET['end_date'] ?? date('Y-m-d');
        
        $startDate = date('Y-m-d', strtotime($startDate));
        $endDate = date('Y-m-d', strtotime($endDate));

        // Get attendance records and statistics
        $records = $this->teacherService->getStudentAttendanceRecords($studentId, $startDate, $endDate);
        $stats = $this->teacherService->getStudentAttendanceStats($studentId, $startDate, $endDate);

        $pdfService = new \App\Services\PdfService();
        $pdfContent = $pdfService->generateStudentAttendancePdf($student, $class, $records, $stats, $startDate, $endDate);
        
        // Output PDF
        $filename = 'Attendance_Report_' . $student['gRNumber'] . '_' . date('Y-m-d', strtotime($startDate)) . '_to_' . date('Y-m-d', strtotime($endDate)) . '.pdf';
        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Content-Length: ' . strlen($pdfContent));
        echo $pdfContent;
        exit();
    }
    public function classStudentsPendingJson(int $classId) {
        $staffId = Session::get('staff_id');
        if (!$this->teacherService->isTeacherAssignedToClass($staffId, $classId)) {
            http_response_code(403);
            header('Content-Type: application/json');
            echo json_encode(['error' => 'Unauthorized']);
            exit();
        }

        // Students currently assigned to the class
        $students = $this->teacherService->getStudentsInClass($classId);

        $studentModel = new Student(Database::getConnection());
        $reminder = new \App\Services\FeeReminderService(Database::getConnection());
        $result = [];
        foreach ($students as $s) {
            $studentId = (int)($s['idStudent'] ?? 0);

            // Same source as the page and the reminder text, so the three cannot disagree.
            $balance = $reminder->balance($studentId);
            $pendingMonths = array_merge($balance['months'], $balance['misc']);
            $pendingMonthsCount = $balance['months_count'];
            $pendingFeeTotal = $balance['total'];

            $sub = $studentModel->getSubscriptionStatus($studentId);

            $result[] = [
                'idStudent' => $studentId,
                'student_name' => $s['student_name'] ?? ($s['name'] ?? 'Unknown'),
                'gRNumber' => $s['gRNumber'] ?? '',
                'current_subscription' => $sub['subscription_name'] ?? null,
                'subscription_end' => $sub['endDate'] ?? null,
                'pending_months_count' => $pendingMonthsCount,
                'pending_months_list' => implode(', ', $pendingMonths),
                'pending_fee_total' => number_format($pendingFeeTotal, 3, '.', '') // string numeric, BHD is 3dp
            ];
        }

        header('Content-Type: application/json');
        echo json_encode($result);
        exit();
    }
}