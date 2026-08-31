<?php

namespace App\Controllers;

use App\Config\Database;
use App\Core\View;
use App\Core\Session;
use App\Middleware\AuthMiddleware;
use App\Models\EnquiryModel;

/**
 * Admin panel – Enquiry management
 *
 * GET  /admin/enquiries               – list
 * GET  /admin/enquiries/{id}          – detail
 * POST /admin/enquiries/{id}/comment  – add comment / change status
 */
class AdminEnquiryController
{
    private EnquiryModel $model;

    public function __construct()
    {
        AuthMiddleware::requireAdmin();
        $this->model = new EnquiryModel(Database::getConnection());
    }

    // ------------------------------------------------------------------ //
    //  List                                                                //
    // ------------------------------------------------------------------ //

    public function index(): void
    {
        $status  = in_array($_GET['status'] ?? '', ['new', 'in_progress', 'closed'], true)
                    ? $_GET['status'] : '';
        $page    = max(1, (int) ($_GET['page'] ?? 1));
        $data    = $this->model->list($status, $page, 25);
        $counts  = $this->model->countByStatus();

        View::render('admin/enquiries/index', [
            'enquiries'    => $data['items'],
            'total'        => $data['total'],
            'current_page' => $data['page'],
            'total_pages'  => $data['total_pages'],
            'filter_status'=> $status,
            'counts'       => $counts,
            'flash_success'=> Session::flash('success'),
            'flash_error'  => Session::flash('error'),
        ]);
    }

    // ------------------------------------------------------------------ //
    //  Detail                                                              //
    // ------------------------------------------------------------------ //

    public function detail(int $id): void
    {
        $enquiry = $this->model->findById($id);
        if (!$enquiry) {
            Session::flash('error', 'Enquiry not found.');
            header('Location: /admin/enquiries');
            exit;
        }

        $comments = $this->model->getComments($id);

        View::render('admin/enquiries/detail', [
            'enquiry'      => $enquiry,
            'comments'     => $comments,
            'flash_success'=> Session::flash('success'),
            'flash_error'  => Session::flash('error'),
        ]);
    }

    // ------------------------------------------------------------------ //
    //  Add comment / change status                                         //
    // ------------------------------------------------------------------ //

    public function addComment(int $id): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: /admin/enquiries/' . $id);
            exit;
        }

        $enquiry = $this->model->findById($id);
        if (!$enquiry) {
            Session::flash('error', 'Enquiry not found.');
            header('Location: /admin/enquiries');
            exit;
        }

        $comment   = trim($_POST['comment'] ?? '');
        $newStatus = trim($_POST['new_status'] ?? '');

        if (empty($comment)) {
            Session::flash('error', 'Comment text is required.');
            header('Location: /admin/enquiries/' . $id);
            exit;
        }

        $allowedStatuses = ['new', 'in_progress', 'closed'];
        $statusToStore   = in_array($newStatus, $allowedStatuses, true) ? $newStatus : null;

        $adminId   = (int) Session::get('admin_id');
        $adminName = Session::get('admin_name') ?? Session::get('admin_username') ?? 'Admin';

        $this->model->addComment($id, $adminId, $adminName, $comment, $statusToStore);

        Session::flash('success', 'Comment added' . ($statusToStore ? ' and status updated.' : '.'));
        header('Location: /admin/enquiries/' . $id);
        exit;
    }
}
