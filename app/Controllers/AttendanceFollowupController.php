<?php

namespace App\Controllers;

use App\Config\Database;
use App\Core\Session;
use App\Core\View;
use App\Middleware\AuthMiddleware;
use App\Models\ClassModel;
use App\Services\AttendanceFollowupService;

/**
 * The office's view of students who keep missing class.
 *
 * Answers two questions at once: which children have stopped turning up, and whether
 * anybody has done something about it. A run with no teacher comment against it is
 * reported as exactly that — not followed up.
 */
class AttendanceFollowupController
{
    private AttendanceFollowupService $service;
    private ClassModel $classes;

    public function __construct()
    {
        AuthMiddleware::requireAdmin();
        $db            = Database::getConnection();
        $this->service = new AttendanceFollowupService($db);
        $this->classes = new ClassModel($db);
    }

    /** GET /admin/attendance/follow-up */
    public function index(): void
    {
        // How many missed classes in a row before the office wants to see it. Two matches
        // the teacher's badge; a higher number narrows it to the persistent cases.
        $threshold = filter_input(INPUT_GET, 'streak', FILTER_VALIDATE_INT) ?: AttendanceFollowupService::TEACHER_THRESHOLD;
        $threshold = max(2, min(30, $threshold));

        $classId = filter_input(INPUT_GET, 'class_id', FILTER_VALIDATE_INT) ?: null;
        $status  = in_array($_GET['status'] ?? '', ['pending', 'done'], true) ? $_GET['status'] : '';

        $rows = $this->service->report($threshold, $classId);

        if ($status === 'pending') {
            $rows = array_values(array_filter($rows, fn($r) => !$r['followed_up']));
        } elseif ($status === 'done') {
            $rows = array_values(array_filter($rows, fn($r) => $r['followed_up']));
        }

        View::render('admin/attendance/followup', [
            'rows'      => $rows,
            'threshold' => $threshold,
            'classId'   => $classId,
            'status'    => $status,
            'classes'   => $this->classes->getAllClasses(),
            'notFollowedUp' => count(array_filter($rows, fn($r) => !$r['followed_up'])),
            'message'   => Session::flash('message'),
            'error'     => Session::flash('error'),
        ]);
    }
}
