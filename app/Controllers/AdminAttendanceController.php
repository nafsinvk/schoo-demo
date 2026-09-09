<?php

namespace App\Controllers;

use App\Core\View;
use App\Core\Session;
use App\Middleware\AuthMiddleware;
use App\Services\TeacherService;
use App\Services\AttendanceInsightService;
use App\Config\Database;
use App\Models\ClassModel;
use App\Models\Student;

class AdminAttendanceController
{
    private TeacherService $teacherService;

    public function __construct()
    {
        AuthMiddleware::requireAdmin();
        $this->teacherService = new TeacherService(Database::getConnection());
    }

    /**
     * Admin Dashboard - Overall attendance by class
     */
    public function dashboard()
    {
        $data = $this->gatherInsights($this->insightFilters());

        // The service itself is only a carrier between the two callers; the view has no
        // business with it.
        $insights = $data['insights'];
        unset($data['insights']);

        View::render('admin/attendance/dashboard', $data + [
            'batches'        => $insights->batches(),
        ], 'admin_layout');
    }

    /**
     * The same figures the dashboard shows, as a PDF.
     *
     * Built from gatherInsights() rather than its own queries, so a filtered screen and
     * the sheet downloaded from it cannot disagree.
     */
    public function downloadInsightsPdf(): void
    {
        $data = $this->gatherInsights($this->insightFilters());

        try {
            $pdf = (new \App\Services\PdfService())->generateAttendanceInsightsPdf($data);
        } catch (\Throwable $e) {
            error_log('Attendance insights PDF failed: ' . $e->getMessage());
            Session::flash('error', 'The insights sheet could not be generated.');
            header('Location: /admin/attendance?' . http_build_query(array_filter([
                'start_date' => $data['startDate'],
                'end_date'   => $data['endDate'],
                'course_id'  => $data['courseId'],
                'q'          => $data['search'],
            ], static fn($v) => $v !== null && $v !== '')));
            exit();
        }

        $filename = 'attendance-insights-' . $data['startDate'] . '-to-' . $data['endDate'] . '.pdf';

        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Content-Length: ' . strlen($pdf));
        header('Cache-Control: private, max-age=0, must-revalidate');
        header('Pragma: public');
        echo $pdf;
        exit();
    }

    /** The filter values off the query string, defaulting to the current month. */
    private function insightFilters(): array
    {
        return [
            'start'     => $_GET['start_date'] ?? date('Y-m-d', strtotime('first day of this month')),
            'end'       => $_GET['end_date'] ?? date('Y-m-d'),
            'course_id' => isset($_GET['course_id']) && $_GET['course_id'] !== '' ? (int) $_GET['course_id'] : null,
            'search'    => trim((string) ($_GET['q'] ?? '')),
            'only_gaps' => ($_GET['gaps'] ?? '') === '1',
        ];
    }

    /**
     * Everything the dashboard and its PDF both need.
     *
     * @return array<string,mixed>
     */
    private function gatherInsights(array $f): array
    {
        // One query for every class, rather than one query per class. The old loop asked
        // the database 29 times to build a single table.
        $insights = new AttendanceInsightService(Database::getConnection());
        $classStats = $insights->classSummary($f);
        $missed     = $insights->missedOnLastActiveDay($f);

        // The rest of the panel: the things worth knowing that a table of percentages
        // cannot show. Each is cheap and answers a question an admin would otherwise
        // have to go looking for class by class. Every one takes the same filter as the
        // table, so narrowing to a batch narrows the findings with it.
        $stale       = $insights->staleClasses($f);
        $neverMarked = $insights->neverMarked($f);
        $backdated   = $insights->backdated($f['start'], $f['end'], $f);
        $outliers    = $insights->absenceOutliers($f['start'], $f['end'], $f);
        $punctuality = $insights->punctuality($f['start'], $f['end'], $f);

        // The gaps view narrows the table to the registers that were not taken, so the
        // list and the alert above it cannot disagree about who is missing.
        if (!empty($f['only_gaps']) && $missed['missed']) {
            $missedIds = array_column($missed['missed'], 'class_id');
            $classStats = array_values(array_filter(
                $classStats,
                static fn(array $r): bool => in_array($r['class_id'], $missedIds)
            ));
        }

        // The PDF has no filter bar to look at, so it has to name the batch it was
        // filtered to rather than just showing a shorter list.
        $batchName = null;
        if ($f['course_id']) {
            foreach ($insights->batches() as $b) {
                if ((int) $b['idCourse'] === (int) $f['course_id']) {
                    $batchName = $b['name'];
                    break;
                }
            }
        }

        return [
            'startDate'   => $f['start'],
            'batchName'   => $batchName,
            'endDate'     => $f['end'],
            'courseId'    => $f['course_id'],
            'search'      => $f['search'],
            'onlyGaps'    => !empty($f['only_gaps']),
            'classStats'  => $classStats,
            'missed'      => $missed,
            'stale'       => $stale,
            'neverMarked' => $neverMarked,
            'backdated'   => $backdated,
            'outliers'    => $outliers,
            'punctuality' => $punctuality,
            'insights'    => $insights,
        ];
    }

    /**
     * View attendance for a specific class
     */
    public function viewClassAttendance(int $classId)
    {
        // Default to current month
        $defaultEndDate = date('Y-m-d');
        $defaultStartDate = date('Y-m-d', strtotime('first day of this month'));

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

        View::render('admin/attendance/class_view', [
            'classId' => $classId,
            'class' => $class,
            'startDate' => $startDate,
            'endDate' => $endDate,
            'records' => $records,
            'recordsByDate' => $recordsByDate,
            'stats' => $stats,
            'highAbsenceStudents' => $highAbsenceStudents,
        ], 'admin_layout');
    }

    /**
     * View attendance for a specific student
     */
    public function viewStudentAttendance(int $classId, int $studentId)
    {
        // Get student details
        $studentModel = new Student(Database::getConnection());
        $student = $studentModel->findStudentById($studentId);
        if (!$student) {
            Session::flash('error', 'Student not found.');
            header('Location: /admin/attendance/class/' . $classId);
            exit();
        }

        // Get subscription start date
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

        // Get class details
        $classModel = new ClassModel(Database::getConnection());
        $class = $classModel->findById($classId) ?: ['name' => 'Unknown'];

        View::render('admin/attendance/student_view', [
            'classId' => $classId,
            'class' => $class,
            'student' => $student,
            'startDate' => $startDate,
            'endDate' => $endDate,
            'records' => $records,
            'stats' => $stats,
        ], 'admin_layout');
    }

    /**
     * Download class attendance PDF
     */
    public function downloadClassAttendancePdf(int $classId)
    {
        $defaultEndDate = date('Y-m-d');
        $defaultStartDate = date('Y-m-d', strtotime('first day of this month'));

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

    /**
     * Download student attendance PDF
     */
    public function downloadStudentAttendancePdf(int $classId, int $studentId)
    {
        // Get student details
        $studentModel = new Student(Database::getConnection());
        $student = $studentModel->findStudentById($studentId);
        if (!$student) {
            Session::flash('error', 'Student not found.');
            header('Location: /admin/attendance/class/' . $classId);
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
}
