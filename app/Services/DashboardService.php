<?php

namespace App\Services;

use App\Models\Student;
use App\Models\Payment;
use PDO;
use PDOException;

class DashboardService
{
    private Student $studentModel;
    private Payment $paymentModel;
    private PDO $db;
    private PendingService $pendingService;

    public function __construct(Student $studentModel, Payment $paymentModel, PDO $db, PendingService $pendingService)
    {
        $this->studentModel = $studentModel;
        $this->paymentModel = $paymentModel;
        $this->db = $db;
        $this->pendingService = $pendingService;
    }

    /**
     * Fetches all necessary data for the dashboard statistics.
     *
     * @param array $filters Filter criteria (startDate, endDate).
     * @return array Aggregated statistics.
     * @throws \PDOException If database queries fail.
     */
    public function getDashboardStats(array $filters): array
    {
        $startDate = $filters['startDate'] ?? date('Y-m-d', strtotime('first day of this month'));
        $endDate = $filters['endDate'] ?? date('Y-m-d');

        try {
            // Calculate all statistics
            $pendingFees = $this->calculatePendingFees($startDate, $endDate);
            
            // Debug: Log each method call
            
            $activeCount = $this->getActiveStudentsCount();
            
            $stats = [
                // Key metrics
                'activeStudentsCount' => $activeCount,
                'amountCollectedThisMonth' => $this->getTotalCollectedInPeriod($startDate, $endDate),
                'amountPendingThisMonth' => $pendingFees['period_pending'],
                'totalPendingAllTime' => $pendingFees['total_pending'],
                
                // Multi-subscription impact analysis
                'multiSubImpact' => $this->calculateMultiSubImpact($startDate, $endDate),
                
                // Secondary metrics
                'newRegistrationsThisMonth' => $this->getNewRegistrationsCount($startDate, $endDate),
                'newRegistrationsThisYear' => $this->getNewRegistrationsCount(date('Y-01-01'), date('Y-12-31')),
                
                // Breakdowns
                'courseBreakdown' => $this->getActiveStudentsByCourse(),
                'subscriptionBreakdown' => $this->getActiveStudentsBySubscription(),
                'paymentMethodBreakdown' => $this->getPaymentMethodBreakdown($startDate, $endDate),
                
                // Historical data for graphs
                'historicalActiveStudents' => $this->getMonthlyActiveStudents(),
                'historicalFeeCollection' => $this->getMonthlyFeeCollection(),
                'monthlyAttendanceRate' => $this->getMonthlyAttendanceRate(),
                
                // Recent activities
                'recentPayments' => $this->getRecentPayments(5),
                'upcomingExpiries' => $this->getUpcomingSubscriptionExpiries(30)
            ];
            

            return $stats;
            
        } catch (PDOException $e) {
            error_log("Error fetching dashboard stats: " . $e->getMessage());
            throw $e;
        }
    }

    /**
     * Get count of currently active students
     * Uses same logic as FeeService::getActiveStudents
     */
    private function getActiveStudentsCount(): int
    {
        $query = "SELECT COUNT(DISTINCT s.idStudent) as count
                  FROM student s
                  INNER JOIN student_subscription sub ON s.idStudent = sub.idStudent
                  INNER JOIN subscription subsc ON sub.idSubscription = subsc.idSubscription
                  LEFT JOIN student_class sc ON s.idStudent = sc.idStudent 
                       AND (sc.endDate IS NULL OR sc.endDate >= CURDATE())
                  WHERE sub.flag = 1
                      AND (sub.endDate IS NULL OR sub.endDate >= CURDATE())";
        
        $stmt = $this->db->prepare($query);
        $stmt->execute();
        return (int) $stmt->fetchColumn();
    }

    /**
     * Get active students grouped by course
     */
    private function getActiveStudentsByCourse(): array
    {
        $query = "SELECT 
                    c.name as course_name,
                    COUNT(DISTINCT s.idStudent) as student_count
                  FROM student s
                  INNER JOIN student_subscription sub ON s.idStudent = sub.idStudent
                  LEFT JOIN student_class sc ON s.idStudent = sc.idStudent 
                       AND (sc.endDate IS NULL OR sc.endDate >= CURDATE())
                  LEFT JOIN classes cl ON sc.idClasses = cl.idClasses
                  LEFT JOIN course c ON cl.idCourse = c.idCourse
                  WHERE sub.flag = 1
                      AND (sub.endDate IS NULL OR sub.endDate >= CURDATE())
                  GROUP BY c.idCourse, c.name
                  ORDER BY student_count DESC";
        
        $stmt = $this->db->prepare($query);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Get active students grouped by subscription type
     */
    private function getActiveStudentsBySubscription(): array
    {
        $query = "SELECT 
                    subsc.name as subscription_name,
                    subsc.fee as amount,
                    COUNT(DISTINCT s.idStudent) as student_count,
                    (subsc.fee * COUNT(DISTINCT s.idStudent)) as potential_revenue
                  FROM student s
                  INNER JOIN student_subscription sub ON s.idStudent = sub.idStudent
                  INNER JOIN subscription subsc ON sub.idSubscription = subsc.idSubscription
                  WHERE sub.flag = 1
                      AND (sub.endDate IS NULL OR sub.endDate >= CURDATE())
                  GROUP BY subsc.idSubscription, subsc.name, subsc.fee
                  ORDER BY student_count DESC";
        
        $stmt = $this->db->prepare($query);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Get total amount collected in a specific period
     */
    private function getTotalCollectedInPeriod(string $startDate, string $endDate): float
    {
        $query = "SELECT COALESCE(SUM(amount), 0) as total
                  FROM payment
                  WHERE status = 'completed'
                  AND creation_date BETWEEN :startDate AND :endDate";
        
        $stmt = $this->db->prepare($query);
        $stmt->execute(['startDate' => $startDate, 'endDate' => $endDate]);
        return (float) $stmt->fetchColumn();
    }

    /**
     * Get payment method breakdown
     */
    private function getPaymentMethodBreakdown(string $startDate, string $endDate): array
    {
        $query = "SELECT 
                    method as paymentMethod,
                    COUNT(*) as transaction_count,
                    COALESCE(SUM(amount), 0) as total_amount
                  FROM payment
                  WHERE status = 'completed'
                  AND creation_date BETWEEN :startDate AND :endDate
                  GROUP BY method
                  ORDER BY total_amount DESC";
        
        $stmt = $this->db->prepare($query);
        $stmt->execute(['startDate' => $startDate, 'endDate' => $endDate]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Calculate pending fees
     */
    /**
     * Calculate pending fees using PendingService (centralized logic).
     * This ensures consistency with the /admin/students/pending page.
     */
    private function calculatePendingFees(string $startDate, string $endDate): array
    {
        // Both figures come from PendingService, so the dashboard, the pending list and
        // every student page are computed by exactly one piece of logic.
        return [
            'period_pending' => $this->pendingService->getPendingTotalForPeriod($startDate, $endDate),
            'total_pending'  => $this->pendingService->getDashboardStats([])['total_pending_amount'],
        ];
    }

    /**
     * Get monthly active students for last 12 months
     */
    private function getMonthlyActiveStudents(): array
    {
        $query = "SELECT 
                    DATE_FORMAT(month_date, '%b %Y') as month_name,
                    COUNT(DISTINCT s.idStudent) as count
                  FROM (
                      SELECT DATE_FORMAT(DATE_SUB(CURDATE(), INTERVAL n MONTH), '%Y-%m-01') as month_date
                      FROM (SELECT 0 n UNION SELECT 1 UNION SELECT 2 UNION SELECT 3 UNION SELECT 4 
                            UNION SELECT 5 UNION SELECT 6 UNION SELECT 7 UNION SELECT 8 
                            UNION SELECT 9 UNION SELECT 10 UNION SELECT 11) numbers
                  ) months
                  LEFT JOIN student s ON 1=1
                  LEFT JOIN student_subscription sub ON s.idStudent = sub.idStudent
                      AND sub.commencingDate <= LAST_DAY(months.month_date)
                      AND sub.endDate >= months.month_date
                  GROUP BY months.month_date
                  ORDER BY months.month_date ASC";
        
        $stmt = $this->db->prepare($query);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Get monthly fee collection for last 12 months
     */
    private function getMonthlyFeeCollection(): array
    {
        $query = "SELECT 
                    DATE_FORMAT(month_date, '%b %Y') as month_name,
                    COALESCE(SUM(p.amount), 0) as total_amount
                  FROM (
                      SELECT DATE_FORMAT(DATE_SUB(CURDATE(), INTERVAL n MONTH), '%Y-%m-01') as month_date
                      FROM (SELECT 0 n UNION SELECT 1 UNION SELECT 2 UNION SELECT 3 UNION SELECT 4 
                            UNION SELECT 5 UNION SELECT 6 UNION SELECT 7 UNION SELECT 8 
                            UNION SELECT 9 UNION SELECT 10 UNION SELECT 11) numbers
                  ) months
                  LEFT JOIN payment p ON YEAR(p.creation_date) = YEAR(months.month_date)
                      AND MONTH(p.creation_date) = MONTH(months.month_date)
                      AND p.status = 'completed'
                  GROUP BY months.month_date
                  ORDER BY months.month_date ASC";
        
        $stmt = $this->db->prepare($query);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Get monthly attendance rate for last 6 months
     */
    private function getMonthlyAttendanceRate(): array
    {
        $query = "SELECT 
                    DATE_FORMAT(month_date, '%b %Y') as month_name,
                    ROUND(
                        COALESCE(
                            (SUM(CASE WHEN a.status IN ('present', 'late') THEN 1 ELSE 0 END) * 100.0 / 
                            NULLIF(COUNT(a.id), 0)),
                            0
                        ), 
                        2
                    ) as attendance_rate
                  FROM (
                      SELECT DATE_FORMAT(DATE_SUB(CURDATE(), INTERVAL n MONTH), '%Y-%m-01') as month_date
                      FROM (SELECT 0 n UNION SELECT 1 UNION SELECT 2 UNION SELECT 3 
                            UNION SELECT 4 UNION SELECT 5) numbers
                  ) months
                  LEFT JOIN attendance a ON YEAR(a.attendance_date) = YEAR(months.month_date)
                      AND MONTH(a.attendance_date) = MONTH(months.month_date)
                  GROUP BY months.month_date
                  ORDER BY months.month_date ASC";
        
        $stmt = $this->db->prepare($query);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Get recent payments
     */
    private function getRecentPayments(int $limit = 5): array
    {
        // One row per student — their most recent completed payment
        $query = "SELECT 
                    p.idPayment,
                    p.amount,
                    p.method as paymentMethod,
                    p.creation_date as paymentDate,
                    s.name as student_name,
                    s.gRNumber
                  FROM payment p
                  INNER JOIN student s ON p.student_id = s.idStudent
                  INNER JOIN (
                      SELECT student_id, MAX(idPayment) AS max_id
                      FROM payment
                      WHERE status = 'completed'
                      GROUP BY student_id
                  ) latest ON p.student_id = latest.student_id AND p.idPayment = latest.max_id
                  ORDER BY p.creation_date DESC, p.idPayment DESC
                  LIMIT :limit";
        
        $stmt = $this->db->prepare($query);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Get upcoming subscription expiries
     */
    private function getUpcomingSubscriptionExpiries(int $days = 30): array
    {
        $query = "SELECT 
                    s.idStudent,
                    s.name as student_name,
                    s.gRNumber,
                    sub.endDate,
                    subsc.name as subscription_name,
                    DATEDIFF(sub.endDate, CURDATE()) as days_remaining
                  FROM student s
                  INNER JOIN student_subscription sub ON s.idStudent = sub.idStudent
                  INNER JOIN subscription subsc ON sub.idSubscription = subsc.idSubscription
                  WHERE sub.endDate BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL :days DAY)
                  AND sub.flag = 1
                  AND NOT EXISTS (
                      SELECT 1 FROM termination_request tr
                      WHERE tr.idStudent = s.idStudent AND tr.status = 'approved'
                  )
                  ORDER BY sub.endDate ASC
                  LIMIT 10";
        
        $stmt = $this->db->prepare($query);
        $stmt->bindValue(':days', $days, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Get new registrations count
     */
    private function getNewRegistrationsCount(string $startDate, string $endDate): int
    {
        $query = "SELECT COUNT(*) as count
                  FROM student
                  WHERE creation_date BETWEEN :startDate AND :endDate";
        
        $stmt = $this->db->prepare($query);
        $stmt->execute(['startDate' => $startDate, 'endDate' => $endDate]);
        return (int) $stmt->fetchColumn();
    }

    /**
     * Calculate the pending amount contributed by non-latest subscriptions
     * for students who have multiple active subscriptions.
     *
     * "Non-latest" = every active subscription EXCEPT the one with the highest
     * idStudentSubscription among that student's currently-active subscriptions.
     *
     * Returns: multi_sub_count, extra_period_pending, extra_total_pending
     */
    public function calculateMultiSubImpact(string $startDate, string $endDate): array
    {
        // 1. Count students with multiple active subscriptions
        $countSql = "
            SELECT COUNT(*) FROM (
                SELECT idStudent
                FROM student_subscription
                WHERE flag = 1
                  AND commencingDate <= CURDATE()
                  AND (endDate IS NULL OR endDate >= CURDATE())
                GROUP BY idStudent
                HAVING COUNT(*) > 1
            ) multi_students
        ";
        $stmt = $this->db->prepare($countSql);
        $stmt->execute();
        $multiSubCount = (int) $stmt->fetchColumn();

        if ($multiSubCount === 0) {
            return [
                'multi_sub_count' => 0,
                'extra_period_pending' => 0.0,
                'extra_total_pending' => 0.0
            ];
        }

        // Reusable SQL fragment: only non-latest subs of multi-subscription students
        $nonLatestFilter = "
            AND ss.idStudent IN (
                SELECT ss_m.idStudent
                FROM student_subscription ss_m
                WHERE ss_m.flag = 1
                  AND ss_m.commencingDate <= CURDATE()
                  AND (ss_m.endDate IS NULL OR ss_m.endDate >= CURDATE())
                GROUP BY ss_m.idStudent
                HAVING COUNT(*) > 1
            )
            AND ss.idStudentSubscription != (
                SELECT MAX(ss_l.idStudentSubscription)
                FROM student_subscription ss_l
                WHERE ss_l.idStudent = ss.idStudent
                  AND ss_l.flag = 1
                  AND ss_l.commencingDate <= CURDATE()
                  AND (ss_l.endDate IS NULL OR ss_l.endDate >= CURDATE())
            )
        ";

        // Month-generation CTE (same as existing pending queries)
        $monthGenerator = "
            SELECT DATE_ADD('2023-01-01', INTERVAL n.n MONTH) AS dt
            FROM (
               SELECT a.N + b.N * 10 AS n
               FROM (SELECT 0 AS N UNION ALL SELECT 1 UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL SELECT 4
                     UNION ALL SELECT 5 UNION ALL SELECT 6 UNION ALL SELECT 7 UNION ALL SELECT 8 UNION ALL SELECT 9) a
               CROSS JOIN (SELECT 0 AS N UNION ALL SELECT 1 UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL SELECT 4
                           UNION ALL SELECT 5 UNION ALL SELECT 6 UNION ALL SELECT 7 UNION ALL SELECT 8 UNION ALL SELECT 9) b
               ORDER BY n
            ) n
            WHERE DATE_ADD('2023-01-01', INTERVAL n.n MONTH) <= DATE_ADD(NOW(), INTERVAL 10 YEAR)
        ";

        // Payment LEFT JOIN (same as existing pending queries)
        $paymentJoin = "
            LEFT JOIN payment pay
              ON e.idStudentSubscription = pay.idStudentSubscription
             AND e.year = pay.year
             AND e.month = pay.month
             AND pay.flag = 1
             AND pay.type = 1
             AND pay.payment_type = 'subscription'
            WHERE pay.idPayment IS NULL
        ";

        // 2. Extra PERIOD pending (within date range, non-latest subs only)
        $periodSql = "
            SELECT COALESCE(SUM(e.fee), 0) AS extra_pending
            FROM (
                SELECT
                    ss.idStudent,
                    ss.idStudentSubscription,
                    sub.fee,
                    YEAR(d.dt) AS year,
                    MONTH(d.dt) AS month
                FROM ({$monthGenerator}) d
                JOIN student_subscription ss
                  ON d.dt BETWEEN ss.commencingDate
                  AND COALESCE(ss.endDate, DATE_ADD(NOW(), INTERVAL 10 YEAR))
                JOIN subscription sub ON ss.idSubscription = sub.idSubscription
                WHERE ss.flag = 1
                  AND sub.flag = 1
                  AND MONTH(d.dt) NOT IN (7, 8)
                  AND d.dt BETWEEN :startDate AND :endDate
                  AND d.dt <= LAST_DAY(NOW())
                  {$nonLatestFilter}
            ) e
            {$paymentJoin}
        ";

        $stmt = $this->db->prepare($periodSql);
        $stmt->execute(['startDate' => $startDate, 'endDate' => $endDate]);
        $extraPeriodPending = (float) ($stmt->fetchColumn() ?? 0);

        // 3. Extra TOTAL pending (all time up to current month, non-latest subs only)
        $totalSql = "
            SELECT COALESCE(SUM(e.fee), 0) AS extra_pending
            FROM (
                SELECT
                    ss.idStudent,
                    ss.idStudentSubscription,
                    sub.fee,
                    YEAR(d.dt) AS year,
                    MONTH(d.dt) AS month
                FROM ({$monthGenerator}) d
                JOIN student_subscription ss
                  ON d.dt BETWEEN ss.commencingDate
                  AND COALESCE(ss.endDate, DATE_ADD(NOW(), INTERVAL 10 YEAR))
                JOIN subscription sub ON ss.idSubscription = sub.idSubscription
                WHERE ss.flag = 1
                  AND sub.flag = 1
                  AND MONTH(d.dt) NOT IN (7, 8)
                  AND d.dt <= LAST_DAY(NOW())
                  {$nonLatestFilter}
            ) e
            {$paymentJoin}
        ";

        $stmt = $this->db->prepare($totalSql);
        $stmt->execute();
        $extraTotalPending = (float) ($stmt->fetchColumn() ?? 0);

        return [
            'multi_sub_count' => $multiSubCount,
            'extra_period_pending' => $extraPeriodPending,
            'extra_total_pending' => $extraTotalPending
        ];
    }
}