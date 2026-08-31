<?php
namespace App\Controllers;

use App\Core\View;
use App\Core\Session;
use App\Middleware\AuthMiddleware;
use App\Models\TerminationModel;
use App\Models\Student;
use App\Models\Payment;
use App\Services\ActivityLogService;
use App\Services\TerminationService;
use App\Config\Database;

class TerminationController
{
    private TerminationModel $model;
    private TerminationService $service;
    private Student $studentModel;
    private \PDO $db;

    public function __construct()
    {
        AuthMiddleware::requireAdmin();
        $this->db           = Database::getConnection();
        $this->model        = new TerminationModel($this->db);
        $this->service      = new TerminationService($this->db);
        $this->studentModel = new Student($this->db);
    }

    /**
     * GET /admin/terminations
     * Lists all pending termination requests.
     */
    public function index(): void
    {
        $pending = $this->model->getPendingRequests();
        View::render('admin/termination/pending', [
            'pending'   => $pending,
            'processed' => $this->model->getProcessedRequests(100),
            'message'   => Session::flash('message'),
            'error'     => Session::flash('error'),
            'warning'   => Session::flash('warning'),
        ]);
    }

    /**
     * GET /admin/terminations/{id}/reverse — the dry run. Writes nothing.
     */
    public function reversePreview(int $id): void
    {
        View::render('admin/termination/reverse', [
            'plan'    => $this->service->planReversal($id),
            'id'      => $id,
            'message' => Session::flash('message'),
            'error'   => Session::flash('error'),
        ]);
    }

    /**
     * POST /admin/terminations/{id}/reverse
     *
     * Undoes a termination applied by mistake. No message of any kind reaches the
     * parent — see TerminationService::reverseTermination().
     */
    public function reverse(int $id): void
    {
        $reason    = trim((string)($_POST['reversal_reason'] ?? ''));
        $restoreTo = trim((string)($_POST['restore_to'] ?? ''));
        $confirm   = trim((string)($_POST['confirm'] ?? ''));

        if ($confirm !== 'REVERSE') {
            Session::flash('error', 'Nothing was changed: the confirmation did not match.');
            header('Location: /admin/terminations/' . $id . '/reverse');
            exit();
        }

        // A blank date means "put it back to open-ended", which is a real choice, so it
        // is only accepted when the admin ticked the box saying so.
        $openEnded = !empty($_POST['open_ended']);
        $restoreDate = $openEnded ? null : ($restoreTo !== '' ? $restoreTo : null);

        if (!$openEnded && $restoreDate === null) {
            $plan = $this->service->planReversal($id);
            if (empty($plan['exact'])) {
                Session::flash('error', 'This termination has no saved restore point, so you must give '
                    . 'the date the enrolment should run to (or tick "leave open-ended").');
                header('Location: /admin/terminations/' . $id . '/reverse');
                exit();
            }
        }

        $result = $this->service->reverseTermination(
            $id,
            (int)Session::get('admin_id'),
            $reason,
            $restoreDate
        );

        if (!$result['success']) {
            Session::flash('error', $result['message']);
            header('Location: /admin/terminations/' . $id . '/reverse');
            exit();
        }

        ActivityLogService::log(
            'termination',
            'reverse_termination',
            sprintf(
                'Reversed termination request #%d. %d enrolment record(s) restored. Reason: %s. '
                . 'No parent notification was sent.',
                $id, $result['restored'], $reason
            )
        );

        Session::flash('message', $result['message']);
        header('Location: /admin/terminations');
        exit();
    }

    /**
     * POST /admin/terminations/{id}/approve
     */
    public function approve(int $id): void
    {
        $adminId      = Session::get('admin_id');
        $newDate      = trim($_POST['effective_end_date'] ?? '');
        $adminComment = trim($_POST['admin_comment'] ?? '');

        $result = $this->service->approveRequest(
            $id,
            $adminId,
            $newDate      !== '' ? $newDate      : null,
            $adminComment !== '' ? $adminComment : null
        );

        if ($result['success']) {
            Session::flash('message', $result['message']);
        } else {
            Session::flash('error', $result['message']);
        }
        header('Location: /admin/terminations');
        exit();
    }

    /**
     * POST /admin/terminations/{id}/reject
     */
    public function reject(int $id): void
    {
        $adminId = Session::get('admin_id');
        $reason  = trim($_POST['rejection_reason'] ?? '');

        if (empty($reason)) {
            Session::flash('error', 'A rejection reason is required.');
            header('Location: /admin/terminations');
            exit();
        }

        $result = $this->service->rejectRequest($id, $adminId, $reason);
        if ($result['success']) {
            Session::flash('message', $result['message']);
        } else {
            Session::flash('error', $result['message']);
        }
        header('Location: /admin/terminations');
        exit();
    }

    /**
     * POST /admin/fees/student/{student_id}/terminate
     * Admin directly terminates a student (with any date, past or future).
     */
    public function adminTerminate(int $studentId): void
    {
        $adminId = Session::get('admin_id');
        $date    = trim($_POST['termination_date'] ?? '');
        // The modal posts `reason`; this only ever read `termination_reason`, so every
        // reason an admin typed was discarded — all 35 admin terminations on file have
        // none. Both names are accepted so neither form nor any caller has to change.
        $reason  = trim($_POST['termination_reason'] ?? $_POST['reason'] ?? '') ?: null;

        if (empty($date)) {
            Session::flash('error', 'Termination date is required.');
            header("Location: /admin/fees/student/{$studentId}");
            exit();
        }

        // Validate date format
        if (!strtotime($date)) {
            Session::flash('error', 'Invalid termination date.');
            header("Location: /admin/fees/student/{$studentId}");
            exit();
        }

        $student = $this->studentModel->findStudentById($studentId);
        if (!$student) {
            Session::flash('error', 'Student not found.');
            header('Location: /admin/fees');
            exit();
        }

        $parentEmail = $student['parent_email'] ?? '';
        $parentName  = $student['parent_name']  ?? 'Parent';
        $studentName = $student['name']          ?? 'Student';

        $result = $this->service->adminTerminate(
            $studentId,
            $date,
            $reason,
            $adminId,
            $parentEmail,
            $parentName,
            $studentName
        );

        if ($result['success']) {
            $msg = $result['message'];
            if (!empty($result['overpayment_flagged'])) {
                $msg .= ' ⚠ Payments exist after the termination date — please review for potential overpayments.';
                Session::flash('warning', $msg);
            } else {
                Session::flash('message', $msg);
            }

            // Straight to the notice: the termination is done and the parent has not been
            // told, so this is the one screen the admin still has to deal with.
            if (!empty($result['termination_id'])) {
                header('Location: /admin/terminations/' . (int)$result['termination_id'] . '/notice');
                exit();
            }
        } else {
            Session::flash('error', $result['message']);
        }

        header("Location: /admin/fees/student/{$studentId}");
        exit();
    }

    // ------------------------------------------------------------------ //
    //  Parent notice: preview, edit, send                                  //
    // ------------------------------------------------------------------ //

    /** GET /admin/terminations/{id}/notice — read it, change it, decide. Sends nothing. */
    public function notice(int $id): void
    {
        $notices = new \App\Services\TerminationNoticeService(Database::getConnection());
        $notice  = $notices->forTermination($id);

        if (!$notice) {
            Session::flash('error', 'That termination could not be found.');
            header('Location: /admin/terminations');
            exit();
        }

        $request = $this->model->findById($id);
        $student = $this->studentModel->findStudentById((int)$notice['idStudent']);

        View::render('admin/termination/notice', [
            'notice'  => $notice,
            'request' => $request,
            'student' => $student,
            'message' => Session::flash('message'),
            'error'   => Session::flash('error'),
        ]);
    }

    /** POST /admin/terminations/{id}/notice — save the wording without sending. */
    public function noticeSave(int $id): void
    {
        $notices = new \App\Services\TerminationNoticeService(Database::getConnection());

        $saved = $notices->saveMessage(
            $id,
            trim($_POST['subject'] ?? ''),
            (string)($_POST['message_html'] ?? ''),
            Session::get('admin_id')
        );

        Session::flash(
            $saved ? 'message' : 'error',
            $saved
                ? 'Draft saved. Nothing has been sent to the parent yet.'
                : 'This notice has already been sent, so it can no longer be edited.'
        );

        header('Location: /admin/terminations/' . $id . '/notice');
        exit();
    }

    /** POST /admin/terminations/{id}/notice/send — save, then actually e-mail the parent. */
    public function noticeSend(int $id): void
    {
        $notices = new \App\Services\TerminationNoticeService(Database::getConnection());

        $result = $notices->send(
            $id,
            trim($_POST['subject'] ?? ''),
            (string)($_POST['message_html'] ?? ''),
            Session::get('admin_id')
        );

        Session::flash($result['success'] ? 'message' : 'error', $result['message']);
        header('Location: /admin/terminations/' . $id . '/notice');
        exit();
    }

    /** POST /admin/terminations/{id}/notice/skip — decide this parent gets no e-mail. */
    public function noticeSkip(int $id): void
    {
        $notices = new \App\Services\TerminationNoticeService(Database::getConnection());
        $notices->model()->markSkipped($id, Session::get('admin_id'), trim($_POST['reason'] ?? ''));

        Session::flash('message', 'Marked as "do not notify". No e-mail was sent.');
        header('Location: /admin/terminations/' . $id . '/notice');
        exit();
    }

    /** POST /admin/terminations/{id}/notice/reset — throw away edits, rebuild the draft. */
    public function noticeReset(int $id): void
    {
        $notices = new \App\Services\TerminationNoticeService(Database::getConnection());
        $ok      = $notices->resetToTemplate($id, Session::get('admin_id'));

        Session::flash(
            $ok ? 'message' : 'error',
            $ok ? 'Draft restored to the standard wording.'
                : 'This notice has already been sent, so it can no longer be edited.'
        );

        header('Location: /admin/terminations/' . $id . '/notice');
        exit();
    }
}
