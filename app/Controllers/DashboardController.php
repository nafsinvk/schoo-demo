<?php

namespace App\Controllers;

use App\Core\View;
use App\Core\Session;
use App\Middleware\AuthMiddleware;
use App\Services\DashboardService; // New service for dashboard logic
use App\Services\PendingService;   // For pending fee calculations
use App\Models\Student;          // For student counts
use App\Models\Payment;          // For payment stats
use App\Config\Database;         // For DB connection
use App\Models\Subscription;     // If needed for active student counts

class DashboardController
{
    private DashboardService $dashboardService;
    private Student $studentModel;
    private Payment $paymentModel;
    // Add other models/services if needed

    public function __construct()
    {
        AuthMiddleware::requireAdmin(); // Ensure admin is logged in

        $db = Database::getConnection();
        $studentModel = new Student($db);
        $paymentModel = new Payment($db);
        $pendingService = new PendingService($db);
        
        // Instantiate DashboardService with its dependencies including PDO and PendingService
        $this->dashboardService = new DashboardService($studentModel, $paymentModel, $db, $pendingService);
        $this->studentModel = $studentModel;
        $this->paymentModel = $paymentModel;
    }

    public function index()
    {
        $filters = [];
        // Handle filters from POST or session
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $filters = $_POST;
            Session::set('dashboard_filters', $filters);
        } elseif (Session::has('dashboard_filters')) {
            $filters = Session::get('dashboard_filters');
        }

        // Default date filters
        $filters['startDate'] = $filters['startDate'] ?? date('Y-m-d', strtotime('first day of this month'));
        $filters['endDate'] = $filters['endDate'] ?? date('Y-m-d');

        try {
            // Fetch all dashboard stats
            $dashboardStats = $this->dashboardService->getDashboardStats($filters);
        } catch (\PDOException $e) {
            error_log("Dashboard data fetch error: " . $e->getMessage());
            Session::flash('error', 'Failed to load dashboard data. Please try again.');
            $dashboardStats = []; // Ensure it's an array on error
        } catch (\Exception $e) {
            error_log("Dashboard data fetch error: " . $e->getMessage());
            Session::flash('error', 'An error occurred: ' . $e->getMessage());
            $dashboardStats = [];
        }

        View::render('dashboard/index', [
            'stats' => $dashboardStats,
            'filters' => $filters, // Pass filters to view for pre-filling
            'message' => Session::flash('message'),
            'error' => Session::flash('error'),
            'warning' => Session::flash('warning')
        ]);
    }
}