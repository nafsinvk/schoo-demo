<?php

namespace App\Controllers;

use App\Core\View;
use App\Core\Session;
use App\Middleware\AuthMiddleware;
use App\Services\PendingService; // New service
use App\Models\ClassModel;
use App\Config\Database;
use App\Core\Paginator; // New Paginator class

class PendingController
{
    private PendingService $pendingService;
    private ClassModel $classModel;

    public function __construct()
    {
        AuthMiddleware::requireAdmin();

        $db = Database::getConnection();
        $this->pendingService = new PendingService($db); // Service will handle its own models
        $this->classModel = new ClassModel($db);
    }

    /**
     * Turns a month (YYYY-MM) or a date into the first of that month, which is how
     * pending months are keyed. $isEnd only affects nothing here — the comparison is
     * always against the month's first day — but keeps the call sites readable.
     *
     * @return string|null Y-m-d, or null when the input is not a usable date.
     */
    /**
     * The window the dashboard opens on: the current month and the eleven before it.
     *
     * @return array{0:string,1:string} first-of-month bounds, inclusive.
     */
    private static function defaultPeriod(): array
    {
        $to = new \DateTimeImmutable('first day of this month');

        return [$to->modify('-11 months')->format('Y-m-01'), $to->format('Y-m-01')];
    }

    private function normalisePeriod(string $value, bool $isEnd): ?string
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }

        if (preg_match('/^\d{4}-\d{2}$/', $value)) {
            $value .= '-01';
        }

        $d = \DateTime::createFromFormat('Y-m-d', $value);
        if ($d === false) {
            return null;
        }

        return $d->format('Y-m-01');
    }

    /**
     * The filters for this request, built from the query string.
     *
     * Shared by index() and export() on purpose: a download has to describe exactly the
     * same set of students as the page it was started from, and two copies of this
     * parsing would eventually disagree.
     *
     * @return array{0:array,1:int} filters, page number
     */
    private function filtersFromRequest(): array
    {
        $search = isset($_GET['search']) ? trim($_GET['search']) : '';

        // Enrolment status is a filter, not a precondition. The list shows everyone who
        // owes money by default — arrears do not stop mattering when a student leaves.
        $status = $_GET['status'] ?? '';
        $status = in_array($status, ['active', 'expired', 'terminated'], true) ? $status : null;

        // Optional period: which unpaid MONTHS to count. Accepts a month picker
        // (YYYY-MM) or a full date; anything else is ignored rather than erroring.
        //
        // Arriving with no period parameters at all means the page was opened fresh,
        // so it defaults to the last twelve months. Submitting the form with the
        // months blanked sends empty values, which is a deliberate ask for every
        // outstanding month and is left alone.
        if (!isset($_GET['period_from']) && !isset($_GET['period_to'])) {
            [$periodFrom, $periodTo] = self::defaultPeriod();
        } else {
            $periodFrom = $this->normalisePeriod($_GET['period_from'] ?? '', false);
            $periodTo   = $this->normalisePeriod($_GET['period_to'] ?? '', true);
        }

        if ($periodFrom && $periodTo && $periodTo < $periodFrom) {
            [$periodFrom, $periodTo] = [$periodTo, $periodFrom];
        }

        $filters = [
            'class_id' => filter_input(INPUT_GET, 'class_id', FILTER_VALIDATE_INT) ?: null,
            'search' => $search !== '' ? $search : null,
            'student_status' => $status,
            'period_from' => $periodFrom,
            'period_to' => $periodTo,
            // Written-off debt is out of the receivables unless asked for.
            'bad_debt' => \App\Models\BadDebt::mode($_GET['bad_debt'] ?? null),
            // Classroom teaching unless asked otherwise — that is most of the school.
            'delivery' => \App\Services\PendingService::delivery($_GET['delivery'] ?? null),
        ];

        return [$filters, filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT) ?: 1];
    }

    public function index()
    {
        [$filters, $currentPage] = $this->filtersFromRequest();
        $recordsPerPage = 50;

        try {
            // Get dashboard stats
            $stats = $this->pendingService->getDashboardStats($filters);

            // Get the total count of pending students for pagination
            $totalRecords = $this->pendingService->getPendingStudentsCount($filters);

            // Create a Paginator instance
            $paginator = new Paginator($totalRecords, $recordsPerPage, $currentPage);

            // Fetch the paginated list of pending students
            $pendingStudents = $this->pendingService->getPendingStudentsList(
                $filters,
                $paginator->getLimit(),
                $paginator->getOffset()
            );

            // Fetch all classes for the filter dropdown
            $availableClasses = $this->classModel->getAllClasses();

            View::render('pending/index', [
                'pendingStudents' => $pendingStudents,
                'availableClasses' => $availableClasses,
                'stats' => $stats,
                'paginator' => $paginator,
                'filters' => $filters,
                // The write-off action is super-admin only; showing it to anyone else is
                // a dead end, since the route refuses them.
                'isSuperAdmin' => (bool)Session::get('is_super_admin'),
                'message' => Session::flash('message'),
                'error' => Session::flash('error')
            ]);

        } catch (\Exception $e) {
            error_log("Error fetching pending students: " . $e->getMessage());
            Session::flash('error', 'Could not load the list of pending students.');
            View::render('pending/index', [
                'pendingStudents' => [],
                'availableClasses' => [],
                'stats' => ['total_students' => 0, 'total_pending_amount' => 0, 'total_pending_months' => 0, 'critical_students' => 0],
                'paginator' => null,
                'filters' => $filters,
                'error' => Session::flash('error')
            ]);
        }
    }

    /**
     * GET /admin/students/pending/export
     *
     * The whole result set for the current filters, not the page being looked at.
     * A file that silently held only the visible 50 rows would be reconciled against
     * the headline total and read as a system error.
     */
    public function export(): void
    {
        [$filters] = $this->filtersFromRequest();

        try {
            $exporter = new \App\Services\PendingExportService(Database::getConnection());
            $content  = $exporter->build($filters);
            $name     = $exporter->filename($filters);

            // Any stray output would corrupt the archive, so clear it before the body.
            while (ob_get_level() > 0) { ob_end_clean(); }

            header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            header('Content-Disposition: attachment; filename="' . $name . '"');
            header('Content-Length: ' . strlen($content));
            header('Cache-Control: max-age=0, must-revalidate');
            echo $content;
            exit();
        } catch (\Throwable $e) {
            error_log('Pending export failed: ' . $e->getMessage());
            Session::flash('error', 'The spreadsheet could not be generated. Please try again.');
            header('Location: /admin/students/pending?' . http_build_query($_GET));
            exit();
        }
    }

    public function detail(int $studentId)
    {
        try {
            $db = Database::getConnection();
            $studentModel = new \App\Models\Student($db);
            $paymentModel = new \App\Models\Payment($db);

            // Get student basic info and subscription status
            $student = $studentModel->findStudentById($studentId);
            if (!$student) {
                Session::flash('error', 'Student not found.');
                header('Location: /admin/students/pending');
                exit;
            }

            $subscriptionStatus = $studentModel->getSubscriptionStatus($studentId);
            
            // Get pending fees details
            $pendingFees = $this->pendingService->getStudentPendingFees($studentId);
            
            // Get payment history
            $paymentHistory = $paymentModel->getPaymentsByStudentId($studentId, 20, 0);

            View::render('pending/detail', [
                'student' => $student,
                'subscriptionStatus' => $subscriptionStatus,
                'pendingFees' => $pendingFees,
                'paymentHistory' => $paymentHistory,
                'message' => Session::flash('message'),
                'error' => Session::flash('error')
            ]);

        } catch (\Exception $e) {
            error_log("Error fetching student pending details: " . $e->getMessage());
            Session::flash('error', 'Could not load student details.');
            header('Location: /admin/students/pending');
            exit;
        }
    }

    /**
     * List students with overlapping (multiple active) subscriptions.
     */
    public function overlaps()
    {
        // Consolidated into the Active Students page with "Multiple Subscriptions" filter
        header('Location: /admin/students/active?end_date=multiple_subs');
        exit;
    }
}