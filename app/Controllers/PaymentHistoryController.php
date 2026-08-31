<?php

namespace App\Controllers;

use App\Core\View;
use App\Core\Session;
use App\Middleware\AuthMiddleware;
use App\Models\Student;
use App\Models\ParentModel;
use App\Models\Payment;
use App\Services\PaymentHistoryService;
use App\Core\Paginator;
// If SubscriptionModel is needed for FeeController and not for PaymentHistoryService directly,
// this use statement might not be strictly required here for PaymentHistoryController.
// If PaymentHistoryService needs it for the query, ensure it's injected into PaymentHistoryService.
// For now, assuming getPaymentHistory does not directly use SubscriptionModel.
// use App\Models\Subscription;

class PaymentHistoryController
{
    private PaymentHistoryService $paymentHistoryService;
    private Student $studentModel;
    private ParentModel $parentModel;
    private Payment $paymentModel;

    public function __construct()
    {
        AuthMiddleware::requireAdmin();

        $db = \App\Config\Database::getConnection(); // Get the DB connection
        $studentModel = new Student($db);
        $parentModel = new ParentModel($db);
        $paymentModel = new Payment($db);
        // $subscriptionModel = new Subscription($db); // If needed elsewhere

        // --- CORRECT THE INSTANTIATION OF PaymentHistoryService ---
        // Ensure it receives all 4 arguments: Student, ParentModel, Payment, PDO
        $this->paymentHistoryService = new PaymentHistoryService(
            $studentModel,
            $parentModel,
            $paymentModel,
            $db // <-- THIS ARGUMENT WAS MISSING OR INCORRECTLY HANDLED
        );
        // --- ---

        $this->studentModel = $studentModel;
        $this->parentModel = $parentModel;
        $this->paymentModel = $paymentModel;
    }
    /**
     * The payment methods actually present in the data, for the filter dropdown.
     * Hard-coding "Cash" and "Benefit Pay" left three of the five methods — including
     * 1,659 older payments recorded as 'unknown' — unreachable.
     *
     * @return array<string,string> value => label
     */
    private function methodOptions(): array
    {
        return [
            'cash'           => 'Cash',
            'benefit_pay'    => 'Benefit Pay',
            'online_mpgs'    => 'Online (Card)',
            'online_benefit' => 'Online (Benefit)',
            'bank_transfer'  => 'Bank Transfer',
            'correction'     => 'Correction',
            'unknown'        => 'Not recorded',
        ];
    }

    private function validMethodOrNull($value): ?string
    {
        return (is_string($value) && isset($this->methodOptions()[$value])) ? $value : null;
    }

    public function index()
    {
        // Filters persist in the session across page loads, so Clear has to empty that
        // too — otherwise the button appears to do nothing.
        if (isset($_GET['reset'])) {
            Session::remove('payment_history_filters');
            header('Location: /admin/payments/history');
            exit();
        }

        $filters = [];
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $filters = [
                'startDate'    => filter_input(INPUT_POST, 'startDate'), // filter_input is safe for date strings
                'endDate'      => filter_input(INPUT_POST, 'endDate'),
                'studentQuery' => filter_input(INPUT_POST, 'studentQuery', FILTER_SANITIZE_SPECIAL_CHARS),
                'method'       => $this->validMethodOrNull($_POST['method'] ?? ''),
            ];
            Session::set('payment_history_filters', $filters);
        } elseif (Session::has('payment_history_filters')) {
             $filters = Session::get('payment_history_filters');
        }

        // Set default date filters for the form if not provided
        $filters['startDate'] = $filters['startDate'] ?? date('Y-m-d', strtotime('first day of this month'));
        $filters['endDate'] = $filters['endDate'] ?? date('Y-m-d');
        $filters['method'] = $filters['method'] ?? null;

        $currentPage = filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT) ?: 1;
        $perPage = 50;

        $paymentHistory = [];
        $paginator = null;
        $totalRecords = 0;
        $totalAmount = 0.0;

        try {
            // Count and total cover EVERY match, not just the page on screen, so the
            // figures describe the search rather than the first 50 rows of it.
            $totalRecords = $this->paymentHistoryService->countPaymentHistory($filters);
            $totalAmount  = $this->paymentHistoryService->sumPaymentHistory($filters);

            $paginator = new Paginator($totalRecords, $perPage, $currentPage);

            $paymentHistory = $this->paymentHistoryService->getPaymentHistory(
                $filters, false, $paginator->getLimit(), $paginator->getOffset()
            );
        } catch (\PDOException $e) {
            error_log("Error fetching payment history: " . $e->getMessage());
            Session::flash('error', 'Failed to load payment history. Please try again.');
            $paymentHistory = []; // Ensure it's an array even on error
        }

        View::render('payment_history/index', [
            'paymentHistory' => $paymentHistory,
            'filters' => $filters,
            'paginator' => $paginator,
            'totalRecords' => $totalRecords,
            'totalAmount' => $totalAmount,
            'methodOptions' => $this->methodOptions(),
            'message' => Session::flash('message'),
            'error' => Session::flash('error'),
            'warning' => Session::flash('warning')
        ]);
    }

    
public function downloadExcel()
{
    // Use the same filters the page is showing. These used to come from the query
    // string, but the Download button links here without one — so the export ignored
    // whatever had been filtered and returned every payment in the system.
    $filters = Session::has('payment_history_filters')
        ? Session::get('payment_history_filters')
        : [];

    // A query string still wins, so a bookmarked export URL keeps working.
    foreach ([
        'startDate'    => filter_input(INPUT_GET, 'startDate'),
        'endDate'      => filter_input(INPUT_GET, 'endDate'),
        'studentQuery' => filter_input(INPUT_GET, 'studentQuery', FILTER_SANITIZE_SPECIAL_CHARS),
        'method'       => $this->validMethodOrNull($_GET['method'] ?? ''),
    ] as $key => $value) {
        if (!empty($value)) {
            $filters[$key] = $value;
        }
    }
    try {
        // Fetch ALL data for the export based on the provided filters
        $paymentHistoryData = $this->paymentHistoryService->getPaymentHistory($filters, true); // exportMode = true
//print_r($paymentHistoryData); die();
        if (empty($paymentHistoryData)) {
            Session::flash('warning', 'No data found for the selected filters to export.');
            header('Location: /admin/payments/history');
            exit();
        }

        // Generate and output the Excel file
        // $paymentHistoryData = $this->paymentHistoryService->getPaymentHistory($filters, true);

            $excelContent = $this->paymentHistoryService->generateExcel($paymentHistoryData);
        $fileName = "payment_history_" . date('Y-m-d') . ".xlsx";
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="' . $fileName . '"');
        header('Cache-Control: max-age=0'); // Prevent caching
        echo $excelContent; // No Content-Length needed as output buffering handles it
        exit();

    } catch (\Exception $e) {
        error_log("Excel Export Error: " . $e->getMessage());
        Session::flash('error', 'Failed to generate Excel export. Please try again.');
        header('Location: /admin/payments/history');
        exit();
    }
}
}