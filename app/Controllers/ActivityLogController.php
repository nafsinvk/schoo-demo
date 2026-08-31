<?php

namespace App\Controllers;

use App\Core\View;
use App\Core\Session;
use App\Config\Database;
use App\Models\ActivityLog;
use App\Middleware\AuthMiddleware;

class ActivityLogController
{
    private ActivityLog $logModel;

    public function __construct()
    {
        // Super-admin only: redirects to /admin/fees if not super-admin
        AuthMiddleware::requireSuperAdmin();

        $db = Database::getConnection();
        $this->logModel = new ActivityLog($db);
    }

    /**
     * GET /admin/activity-log
     *
     * Paginated, filterable list of all activity log entries.
     */
    public function index(): void
    {
        // ── Filter inputs (safe: passed to parameterised queries) ────────────
        $filters = [
            'actor_username' => trim($_GET['actor_username'] ?? ''),
            'module'         => trim($_GET['module'] ?? ''),
            'action'         => trim($_GET['action'] ?? ''),
            'date_from'      => trim($_GET['date_from'] ?? ''),
            'date_to'        => trim($_GET['date_to'] ?? ''),
        ];

        // Sanitise date fields — only accept YYYY-MM-DD
        foreach (['date_from', 'date_to'] as $dateKey) {
            if ($filters[$dateKey] !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $filters[$dateKey])) {
                $filters[$dateKey] = '';
            }
        }

        // ── Pagination ────────────────────────────────────────────────────────
        $perPage     = 50;
        $currentPage = max(1, (int) ($_GET['page'] ?? 1));
        $totalRows   = $this->logModel->countLogs($filters);
        $totalPages  = (int) ceil($totalRows / $perPage);
        $currentPage = min($currentPage, max(1, $totalPages));

        $logs    = $this->logModel->getLogs($filters, $currentPage, $perPage);
        $actors  = $this->logModel->getDistinctActors();

        View::render('admin/activity_log/index', [
            'logs'        => $logs,
            'actors'      => $actors,
            'filters'     => $filters,
            'currentPage' => $currentPage,
            'totalPages'  => $totalPages,
            'totalRows'   => $totalRows,
            'perPage'     => $perPage,
            'error'       => Session::flash('error'),
            'success'     => Session::flash('success'),
        ], 'admin_layout');
    }
}
