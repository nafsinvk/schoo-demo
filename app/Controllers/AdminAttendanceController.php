<?php

namespace App\Controllers;

use App\Core\View;
use App\Core\Session;
use App\Middleware\AuthMiddleware;
use App\Services\TeacherService;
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
        // Default to current month
        $defaultEndDate = date('Y-m-d');
        $defaultStartDate = date('Y-m-d', strtotime('first day of this month'));

        $startDate = $_GET['start_date'] ?? $defaultStartDate;
        $endDate = $_GET['end_date'] ?? $defaultEndDate;

        // Get all classes
        $classModel = new ClassModel(Database::getConnection());
        $classes = $classModel->getAllClasses();

        // Get attendance statistics for each class
        $classStats = [];
        foreach ($classes as $class) {
            $stats = $this->teacherService->getAttendanceStats($class['idClasses'], $startDate, $endDate);
            $stats['class_id'] = $class['idClasses'];
            $stats['class_name'] = $class['name'];
            $classStats[] = $stats;
        }

        View::render('admin/attendance/dashboard', [
            'startDate' => $startDate,
            'endDate' => $endDate,
            'classStats' => $classStats,
            'page_extra_css' => 'css/admin-attendance.css',
        ], 'admin_layout');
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
            'page_extra_css' => 'css/admin-attendance.css',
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
            'page_extra_css' => 'css/admin-attendance.css',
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
