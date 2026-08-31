<?php

namespace App\Controllers;

use App\Core\View;
use App\Core\Session;
use App\Middleware\AuthMiddleware;
use App\Models\BankReconciliation;
use App\Models\ClassModel;
use App\Config\Database;
use PDO;

class ReconciliationController
{
    private BankReconciliation $reconciliationModel;
    private ClassModel $classModel;
    private PDO $db;

    public function __construct()
    {
        AuthMiddleware::requireAdmin(); // Ensure admin is logged in
        $this->db = Database::getConnection();
        $this->reconciliationModel = new BankReconciliation($this->db);
        $this->classModel = new ClassModel($this->db);
    }

    /**
     * Display pending reconciliations (unreconciled payments)
     */
    public function index()
    {
        // Get filters from request
        $filters = $this->getFilters();

        try {
            // Get unreconciled payments
            $payments = $this->reconciliationModel->getUnreconciledPayments($filters);
            
            // Get statistics
            $stats = $this->reconciliationModel->getReconciliationStats($filters);
            
            // Get all classes for filter dropdown
            $classes = $this->classModel->getAllClasses('active');

            View::render('reconciliation/index', [
                'payments' => $payments,
                'stats' => $stats,
                'classes' => $classes,
                'filters' => $filters,
                'message' => Session::flash('message'),
                'error' => Session::flash('error'),
                'warning' => Session::flash('warning')
            ]);
        } catch (\Exception $e) {
            error_log("Reconciliation index error: " . $e->getMessage());
            Session::flash('error', 'Failed to load reconciliation data. Please try again.');
            View::render('reconciliation/index', [
                'payments' => [],
                'stats' => [],
                'classes' => [],
                'filters' => $filters,
                'error' => Session::flash('error')
            ]);
        }
    }

    /**
     * Display reconciled payments
     */
    public function reconciled()
    {
        $filters = $this->getFilters();

        try {
            // Get reconciled payments
            $payments = $this->reconciliationModel->getReconciledPayments($filters);
            
            // Get statistics
            $stats = $this->reconciliationModel->getReconciliationStats($filters);
            
            // Get all classes for filter dropdown
            $classes = $this->classModel->getAllClasses('active');

            View::render('reconciliation/reconciled', [
                'payments' => $payments,
                'stats' => $stats,
                'classes' => $classes,
                'filters' => $filters,
                'message' => Session::flash('message'),
                'error' => Session::flash('error')
            ]);
        } catch (\Exception $e) {
            error_log("Reconciled view error: " . $e->getMessage());
            Session::flash('error', 'Failed to load reconciled payments. Please try again.');
            View::render('reconciliation/reconciled', [
                'payments' => [],
                'stats' => [],
                'classes' => [],
                'filters' => $filters,
                'error' => Session::flash('error')
            ]);
        }
    }

    /**
     * Mark a single payment as reconciled
     */
    public function markReconciled()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            Session::flash('error', 'Invalid request method.');
            header('Location: /reconciliation');
            exit;
        }

        $paymentId = filter_input(INPUT_POST, 'payment_id', FILTER_VALIDATE_INT);
        $rawComment = $_POST['comment'] ?? null;
        $comment = ($rawComment !== null && $rawComment !== '') ? trim(strip_tags($rawComment)) : null;
        $staffId = Session::get('admin_id') ?? Session::get('staff_id');

        if (!$paymentId) {
            Session::flash('error', 'Invalid payment ID.');
            header('Location: /reconciliation');
            exit;
        }

        if (!$staffId) {
            Session::flash('error', 'Staff ID not found in session.');
            header('Location: /reconciliation');
            exit;
        }

        try {
            // Check if already reconciled
            if ($this->reconciliationModel->isReconciled($paymentId)) {
                Session::flash('warning', 'Payment is already reconciled.');
            } else {
                $success = $this->reconciliationModel->markAsReconciled($paymentId, $staffId, $comment);

                if ($success) {
                    Session::flash('message', 'Payment marked as reconciled successfully.');
                } else {
                    Session::flash('error', 'Failed to mark payment as reconciled.');
                }
            }
        } catch (\Exception $e) {
            error_log("Mark reconciled error: " . $e->getMessage());
            Session::flash('error', 'An error occurred during reconciliation.');
        }

        // Redirect back — validate to prevent open redirect (OWASP)
        $redirect = $_POST['redirect'] ?? '/reconciliation';
        if (!str_starts_with($redirect, '/reconciliation')) {
            $redirect = '/reconciliation';
        }
        header('Location: ' . $redirect);
        exit;
    }

    /**
     * Bulk mark payments as reconciled
     */
    public function bulkMarkReconciled()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            Session::flash('error', 'Invalid request method.');
            header('Location: /reconciliation');
            exit;
        }

        $paymentIds = $_POST['payment_ids'] ?? [];
        $rawComment = $_POST['bulk_comment'] ?? null;
        $comment = ($rawComment !== null && $rawComment !== '') ? trim(strip_tags($rawComment)) : null;
        $staffId = Session::get('admin_id') ?? Session::get('staff_id');

        if (empty($paymentIds) || !is_array($paymentIds)) {
            Session::flash('error', 'No payments selected.');
            header('Location: /reconciliation');
            exit;
        }

        if (!$staffId) {
            Session::flash('error', 'Staff ID not found in session.');
            header('Location: /reconciliation');
            exit;
        }

        // Filter, deduplicate and validate payment IDs
        $paymentIds = array_values(array_unique(array_filter(array_map('intval', $paymentIds))));

        try {
            $result = $this->reconciliationModel->bulkMarkAsReconciled($paymentIds, $staffId, $comment);

            if ($result['success'] > 0) {
                $message = "Successfully reconciled {$result['success']} payment(s).";
                if ($result['failed'] > 0) {
                    $message .= " {$result['failed']} payment(s) failed.";
                }
                Session::flash('message', $message);
            } else {
                Session::flash('error', 'Failed to reconcile any payments.');
            }
        } catch (\Exception $e) {
            error_log("Bulk reconciliation error: " . $e->getMessage());
            Session::flash('error', 'An error occurred during bulk reconciliation.');
        }

        // Redirect back — validate to prevent open redirect (OWASP)
        $redirect = $_POST['redirect'] ?? '/reconciliation';
        if (!str_starts_with($redirect, '/reconciliation')) {
            $redirect = '/reconciliation';
        }
        header('Location: ' . $redirect);
        exit;
    }

    /**
     * Unmark a reconciliation (for corrections)
     */
    public function unmark()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            Session::flash('error', 'Invalid request method.');
            header('Location: /reconciliation/reconciled');
            exit;
        }

        $paymentId = filter_input(INPUT_POST, 'payment_id', FILTER_VALIDATE_INT);

        if (!$paymentId) {
            Session::flash('error', 'Invalid payment ID.');
            header('Location: /reconciliation/reconciled');
            exit;
        }

        try {
            $success = $this->reconciliationModel->unmarkReconciliation($paymentId);

            if ($success) {
                Session::flash('message', 'Reconciliation unmarked successfully.');
            } else {
                Session::flash('error', 'Failed to unmark reconciliation.');
            }
        } catch (\Exception $e) {
            error_log("Unmark reconciliation error: " . $e->getMessage());
            Session::flash('error', 'An error occurred while unmarking reconciliation.');
        }

        // Redirect back — validate to prevent open redirect (OWASP)
        $redirect = $_POST['redirect'] ?? '/reconciliation/reconciled';
        if (!str_starts_with($redirect, '/reconciliation')) {
            $redirect = '/reconciliation/reconciled';
        }
        header('Location: ' . $redirect);
        exit;
    }

    /**
     * Display reconciliation report
     */
    public function report()
    {
        $filters = $this->getFilters();

        try {
            // Get both reconciled and unreconciled payments
            $reconciledPayments = $this->reconciliationModel->getReconciledPayments($filters);
            $unreconciledPayments = $this->reconciliationModel->getUnreconciledPayments($filters);
            
            // Get statistics
            $stats = $this->reconciliationModel->getReconciliationStats($filters);
            
            // Get all classes for filter dropdown
            $classes = $this->classModel->getAllClasses('active');

            View::render('reconciliation/report', [
                'reconciledPayments' => $reconciledPayments,
                'unreconciledPayments' => $unreconciledPayments,
                'stats' => $stats,
                'classes' => $classes,
                'filters' => $filters,
                'message' => Session::flash('message'),
                'error' => Session::flash('error')
            ]);
        } catch (\Exception $e) {
            error_log("Reconciliation report error: " . $e->getMessage());
            Session::flash('error', 'Failed to generate report. Please try again.');
            View::render('reconciliation/report', [
                'reconciledPayments' => [],
                'unreconciledPayments' => [],
                'stats' => [],
                'classes' => [],
                'filters' => $filters,
                'error' => Session::flash('error')
            ]);
        }
    }

    /**
     * Export reconciliation data to Excel
     */
    public function exportExcel()
    {
        $filters = $this->getFilters();
        $type = $_GET['type'] ?? 'all'; // 'all', 'reconciled', 'unreconciled'

        try {
            $data = [];
            
            if ($type === 'reconciled' || $type === 'all') {
                $data['reconciled'] = $this->reconciliationModel->getReconciledPayments($filters);
            }
            
            if ($type === 'unreconciled' || $type === 'all') {
                $data['unreconciled'] = $this->reconciliationModel->getUnreconciledPayments($filters);
            }

            // Generate Excel file
            $this->generateExcelFile($data, $type);
        } catch (\Exception $e) {
            error_log("Excel export error: " . $e->getMessage());
            Session::flash('error', 'Failed to export data. Please try again.');
            header('Location: /reconciliation/report');
            exit;
        }
    }

    /**
     * Generate Excel file from data
     */
    private function generateExcelFile(array $data, string $type)
    {
        $filename = 'reconciliation_report_' . date('Y-m-d_His') . '.csv';
        
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename=' . $filename);
        header('Pragma: no-cache');
        header('Expires: 0');

        $output = fopen('php://output', 'w');
        
        // Add BOM for Excel UTF-8 support
        fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));

        // CSV Headers
        fputcsv($output, [
            'Payment ID',
            'GR Number',
            'Student Name',
            'Parent Name',
            'Parent Phone',
            'Class',
            'Transaction Date',
            'System Date',
            'Amount',
            'Payment Method',
            'Transaction Ref',
            'Description',
            'Reconciliation Status',
            'Reconciliation Date',
            'Reconciled By',
            'Reconciliation Comment'
        ], ',', '"', '');

        // Add unreconciled payments
        if (!empty($data['unreconciled'])) {
            foreach ($data['unreconciled'] as $payment) {
                fputcsv($output, [
                    $payment['idPayment'],
                    $payment['gRNumber'] ?? 'N/A',
                    $payment['student_name'] ?? 'N/A',
                    $payment['parent_name'] ?? 'N/A',
                    $payment['parent_phone'] ?? 'N/A',
                    $payment['class_name'] ?? 'N/A',
                    $payment['transaction_date'] ?? '',
                    $payment['system_date'],
                    $payment['amount'],
                    $payment['payment_method'],
                    $payment['transaction_ref'],
                    $payment['description'],
                    'Pending',
                    '',
                    '',
                    ''
                ], ',', '"', '');
            }
        }

        // Add reconciled payments
        if (!empty($data['reconciled'])) {
            foreach ($data['reconciled'] as $payment) {
                fputcsv($output, [
                    $payment['idPayment'],
                    $payment['gRNumber'] ?? 'N/A',
                    $payment['student_name'] ?? 'N/A',
                    $payment['parent_name'] ?? 'N/A',
                    $payment['parent_phone'] ?? 'N/A',
                    $payment['class_name'] ?? 'N/A',
                    $payment['transaction_date'] ?? '',
                    $payment['system_date'],
                    $payment['amount'],
                    $payment['payment_method'],
                    $payment['transaction_ref'],
                    $payment['description'],
                    'Reconciled',
                    $payment['reconciliation_date'] ?? '',
                    $payment['reconciled_by_name'] ?? '',
                    $payment['reconciliation_comment'] ?? ''
                ], ',', '"', '');
            }
        }

        fclose($output);
        exit;
    }

    /**
     * Get filters from request
     */
    private function getFilters(): array
    {
        $filters = [];

        // Date filters (default to last 30 days)
        $filters['dateFrom'] = $_GET['dateFrom'] ?? $_POST['dateFrom'] ?? date('Y-m-d', strtotime('-30 days'));
        $filters['dateTo'] = $_GET['dateTo'] ?? $_POST['dateTo'] ?? date('Y-m-d');

        // Date type filter — which date column to apply the range against
        $filters['dateType'] = $_GET['dateType'] ?? $_POST['dateType'] ?? 'reconciliation_date';
        if (!in_array($filters['dateType'], ['reconciliation_date', 'transaction_date', 'system_date'], true)) {
            $filters['dateType'] = 'reconciliation_date';
        }

        // Search filter
        $filters['search'] = trim($_GET['search'] ?? $_POST['search'] ?? '');

        // Class filter
        $filters['classId'] = $_GET['classId'] ?? $_POST['classId'] ?? 'all';

        // Payment method filter
        $filters['paymentMethod'] = $_GET['paymentMethod'] ?? $_POST['paymentMethod'] ?? 'all';

        return $filters;
    }
}
