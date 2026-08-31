<?php

namespace App\Controllers;

use App\Core\View;
use App\Core\Session;
use App\Middleware\AuthMiddleware;
use App\Models\ClassOnlineMonth;
use App\Models\ClassModel;
use App\Config\Database;

class OnlineMonthController
{
    private ClassOnlineMonth $onlineMonthModel;
    private ClassModel $classModel;

    public function __construct()
    {
        AuthMiddleware::requireAdmin();
        $db = Database::getConnection();
        $this->onlineMonthModel = new ClassOnlineMonth($db);
        $this->classModel       = new ClassModel($db);
    }

    /**
     * List all online months + form to add a new one.
     * Supports optional ?filter_month= and ?filter_year= GET params.
     */
    public function index(): void
    {
        $filterMonth = isset($_GET['filter_month']) && (int)$_GET['filter_month'] >= 1
            ? (int)$_GET['filter_month'] : null;
        $filterYear  = isset($_GET['filter_year'])  && (int)$_GET['filter_year']  >= 2020
            ? (int)$_GET['filter_year']  : null;

        $onlineMonths = $this->onlineMonthModel->getAll($filterMonth, $filterYear);
        $classes      = $this->classModel->getAllClasses();

        View::render('admin/online_months/index', [
            'onlineMonths' => $onlineMonths,
            'classes'      => $classes,
            'filterMonth'  => $filterMonth,
            'filterYear'   => $filterYear,
        ], 'admin_layout');
    }

    /**
     * Mark a class month as online (POST).
     */
    public function create(): void
    {
        $classId = (int)($_POST['class_id'] ?? 0);
        $month   = (int)($_POST['month']    ?? 0);
        $year    = (int)($_POST['year']     ?? 0);
        $note    = trim($_POST['note']      ?? '');
        $adminId = Session::get('admin_id');

        if (!$classId || $month < 1 || $month > 12 || $year < 2020 || $year > 2100) {
            Session::flash('error', 'Invalid input. Please select a valid class, month, and year.');
            header('Location: /admin/online-months');
            exit();
        }

        try {
            $this->onlineMonthModel->create($classId, $month, $year, $note ?: null, $adminId);
            Session::flash('success', 'Month marked as online successfully.');
        } catch (\PDOException $e) {
            if ($e->getCode() === '23000') {
                Session::flash('error', 'That class/month/year is already marked as online.');
            } else {
                Session::flash('error', 'Database error: could not save the entry.');
            }
        }

        header('Location: /admin/online-months');
        exit();
    }

    /**
     * Remove an online month entry — blocked if payments have already been recorded
     * for that class/month/year (to protect fee history integrity).
     */
    public function delete(int $id): void
    {
        if ($this->onlineMonthModel->hasLinkedPayments($id)) {
            Session::flash('error',
                'Cannot delete: completed payments have already been recorded for this online month. ' .
                'Remove those payment records first if you need to undo this entry.');
            header('Location: /admin/online-months');
            exit();
        }

        $this->onlineMonthModel->delete($id);
        Session::flash('success', 'Online month entry removed. Fees for that month will revert to normal.');
        header('Location: /admin/online-months');
        exit();
    }
}
