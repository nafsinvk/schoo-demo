<?php
namespace App\Controllers;

use App\Core\View;
use App\Core\Session;
use App\Middleware\AuthMiddleware;
use App\Models\TerminationModel;
use App\Models\Student;
use App\Models\ParentModel;
use App\Services\TerminationService;
use App\Config\Database;

class ParentTerminationController
{
    private TerminationModel $model;
    private TerminationService $service;
    private Student $studentModel;
    private \PDO $db;

    public function __construct()
    {
        AuthMiddleware::requireParent();
        $this->db           = Database::getConnection();
        $this->model        = new TerminationModel($this->db);
        $this->service      = new TerminationService($this->db);
        $this->studentModel = new Student($this->db);
    }

    /**
     * GET /parent/termination/{student_id}
     * Shows the termination request form for a specific child.
     */
    public function showForm(int $studentId): void
    {
        $this->authorizeStudent($studentId);

        $student    = $this->studentModel->findStudentById($studentId);
        $existing   = $this->model->getActiveRequestForStudent($studentId);

        View::render('parent/request_termination', [
            'student'   => $student,
            'existing'  => $existing,
            'today'     => date('Y-m-d'),
            'message'   => Session::flash('message'),
            'error'     => Session::flash('error'),
        ], 'parent_layout');
    }

    /**
     * POST /parent/termination/{student_id}
     * Submits a termination request.
     */
    public function submit(int $studentId): void
    {
        $this->authorizeStudent($studentId);

        $requestedDate = trim($_POST['requested_date'] ?? '');
        $reason        = trim($_POST['reason'] ?? '') ?: null;

        if (empty($requestedDate)) {
            Session::flash('error', 'Please select a termination date.');
            header("Location: /parent/termination/{$studentId}");
            exit();
        }

        $student     = $this->studentModel->findStudentById($studentId);
        $parentId    = Session::get('parent_id');
        $parentModel = new ParentModel($this->db);
        $parent      = $parentModel->findById($parentId);

        $result = $this->service->submitParentRequest(
            $studentId,
            $requestedDate,
            $reason,
            $parent['email']  ?? '',
            $parent['name']   ?? 'Parent',
            $student['name']  ?? 'Student'
        );

        if ($result['success']) {
            Session::flash('message', $result['message']);
        } else {
            Session::flash('error', $result['message']);
        }

        header("Location: /parent/termination/{$studentId}");
        exit();
    }

    /**
     * Ensure the student belongs to the logged-in parent.
     */
    private function authorizeStudent(int $studentId): void
    {
        $parentId = Session::get('parent_id');
        $student  = $this->studentModel->findStudentById($studentId);
        if (!$student || (int) $student['idParents'] !== (int) $parentId) {
            header('Location: /parent/dashboard');
            exit();
        }
    }
}
