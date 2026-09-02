<?php
// app/Views/dashboard/index_improved.php
use App\Core\View;
?>

<div class="dashboard-container">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h2 class="mb-0">Admin Dashboard</h2>
        <div class="text-muted">
            <i class="bi bi-calendar"></i> <?= date('l, F j, Y') ?>
        </div>
    </div>

    <!-- Filter Form -->
    <div class="card mb-4 shadow-sm">
        <div class="card-header bg-white">
            <h5 class="mb-0"><i class="bi bi-funnel"></i> Filter Dashboard Data</h5>
        </div>
        <div class="card-body">
            <form action="/admin/dashboard" method="POST" class="row g-3">
        <?= \App\Core\Csrf::field() ?>
                <div class="col-md-4">
                    <label for="startDatePicker" class="form-label">Start Date</label>
                    <input type="date" class="form-control" id="startDatePicker" name="startDate" 
                           value="<?= htmlspecialchars($filters['startDate'] ?? ''); ?>">
                </div>
                <div class="col-md-4">
                    <label for="endDatePicker" class="form-label">End Date</label>
                    <input type="date" class="form-control" id="endDatePicker" name="endDate" 
                           value="<?= htmlspecialchars($filters['endDate'] ?? ''); ?>">
                </div>
                <div class="col-md-4">
                    <label class="form-label d-block">&nbsp;</label>
                    <button type="submit" class="btn btn-primary me-2 filter-btn-align">
                        <i class="bi bi-filter"></i> Apply Filter
                    </button>
                    <button type="button" class="btn btn-outline-secondary filter-btn-align" 
                            onclick="window.location.href='/admin/dashboard'">
                        <i class="bi bi-x-circle"></i> Clear
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Key Metrics Cards -->
    <div class="row g-4 mb-4">
        <!-- Active Students -->
        <div class="col-lg-3 col-md-6">
            <div class="card stat-card shadow-sm h-100">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-start">
                        <div>
                            <p class="text-muted mb-1">Active Students</p>
                            <h3 class="mb-0"><?= number_format($stats['activeStudentsCount'] ?? 0) ?></h3>
                        </div>
                        <div class="stat-icon bg-primary">
                            <i class="bi bi-people-fill"></i>
                        </div>
                    </div>
                    <div class="mt-3">
                        <a href="/admin/students/active" class="btn btn-sm btn-outline-primary">
                            <i class="bi bi-eye"></i> View All
                        </a>
                    </div>
                </div>
            </div>
        </div>

        <!-- Amount Collected -->
        <div class="col-lg-3 col-md-6">
            <div class="card stat-card shadow-sm h-100">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-start">
                        <div>
                            <p class="text-muted mb-1">Collected (Period)</p>
                            <h3 class="mb-0 text-success">
                                <?= APP_CURRENCY_SYMBOL . number_format($stats['amountCollectedThisMonth'] ?? 0, 2) ?>
                            </h3>
                        </div>
                        <div class="stat-icon bg-success">
                            <i class="bi bi-cash-coin"></i>
                        </div>
                    </div>
                    <div class="mt-3">
                        <small class="text-muted">
                            <?= date('M j', strtotime($filters['startDate'])) ?> - 
                            <?= date('M j, Y', strtotime($filters['endDate'])) ?>
                        </small>
                    </div>
                </div>
            </div>
        </div>

        <!-- Pending This Period -->
        <div class="col-lg-3 col-md-6">
            <div class="card stat-card shadow-sm h-100">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-start">
                        <div>
                            <p class="text-muted mb-1">Pending (Period)</p>
                            <h3 class="mb-0 text-warning">
                                <?= APP_CURRENCY_SYMBOL . number_format($stats['amountPendingThisMonth'] ?? 0, 2) ?>
                            </h3>
                        </div>
                        <div class="stat-icon bg-warning">
                            <i class="bi bi-hourglass-split"></i>
                        </div>
                    </div>
                    <div class="mt-3">
                        <small class="text-muted">Expected but not received</small>
                    </div>
                </div>
            </div>
        </div>

        <!-- Total Pending -->
        <div class="col-lg-3 col-md-6">
            <div class="card stat-card shadow-sm h-100">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-start">
                        <div>
                            <p class="text-muted mb-1">Total Pending</p>
                            <h3 class="mb-0 text-danger">
                                <?= APP_CURRENCY_SYMBOL . number_format($stats['totalPendingAllTime'] ?? 0, 2) ?>
                            </h3>
                        </div>
                        <div class="stat-icon bg-danger">
                            <i class="bi bi-exclamation-triangle"></i>
                        </div>
                    </div>
                    <div class="mt-3">
                        <small class="text-muted">All outstanding fees</small>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Data Quality: Multiple Subscription Impact -->
    <?php
        $multiSub = $stats['multiSubImpact'] ?? ['multi_sub_count' => 0, 'extra_period_pending' => 0, 'extra_total_pending' => 0];
        $multiSubCount = $multiSub['multi_sub_count'];
    ?>
    <?php if ($multiSubCount > 0): ?>
        <?php
            $extraPeriod = $multiSub['extra_period_pending'];
            $extraTotal  = $multiSub['extra_total_pending'];
            $adjPeriod   = max(0, ($stats['amountPendingThisMonth'] ?? 0) - $extraPeriod);
            $adjTotal    = max(0, ($stats['totalPendingAllTime'] ?? 0) - $extraTotal);
        ?>
        <div class="row g-4 mb-4">
            <div class="col-12">
                <div class="card shadow-sm border-warning">
                    <div class="card-header bg-warning bg-opacity-10 d-flex justify-content-between align-items-center">
                        <h6 class="mb-0">
                            <i class="bi bi-exclamation-triangle text-warning"></i>
                            Data Quality: <?= $multiSubCount ?> Student<?= $multiSubCount > 1 ? 's' : '' ?> with Multiple Active Subscriptions
                        </h6>
                        <a href="/admin/students/active?end_date=multiple_subs" class="btn btn-sm btn-outline-warning">
                            <i class="bi bi-arrow-right"></i> Manage Overlaps
                        </a>
                    </div>
                    <div class="card-body">
                        <p class="text-muted mb-3">
                            The figures above include <strong>all</strong> active subscriptions. Below are the adjusted
                            amounts considering only the <strong>latest subscription</strong> per student (excluding older duplicates).
                        </p>
                        <div class="row g-3">
                            <!-- Adjusted Period Pending -->
                            <div class="col-md-4">
                                <div class="border rounded p-3 text-center bg-light">
                                    <small class="text-muted d-block mb-1">Adjusted Period Pending</small>
                                    <h4 class="text-warning mb-1">
                                        <?= APP_CURRENCY_SYMBOL . number_format($adjPeriod, 2) ?>
                                    </h4>
                                    <small class="text-danger">
                                        <i class="bi bi-dash-circle"></i>
                                        <?= APP_CURRENCY_SYMBOL . number_format($extraPeriod, 2) ?> from extra subs
                                    </small>
                                </div>
                            </div>
                            <!-- Adjusted Total Pending -->
                            <div class="col-md-4">
                                <div class="border rounded p-3 text-center bg-light">
                                    <small class="text-muted d-block mb-1">Adjusted Total Pending</small>
                                    <h4 class="text-danger mb-1">
                                        <?= APP_CURRENCY_SYMBOL . number_format($adjTotal, 2) ?>
                                    </h4>
                                    <small class="text-danger">
                                        <i class="bi bi-dash-circle"></i>
                                        <?= APP_CURRENCY_SYMBOL . number_format($extraTotal, 2) ?> from extra subs
                                    </small>
                                </div>
                            </div>
                            <!-- Summary -->
                            <div class="col-md-4">
                                <div class="border rounded p-3 bg-light h-100">
                                    <small class="text-muted d-block mb-2">How this works</small>
                                    <ul class="small mb-0 ps-3">
                                        <li><strong><?= $multiSubCount ?></strong> student<?= $multiSubCount > 1 ? 's have' : ' has' ?> more than one active subscription</li>
                                        <li>Only the <strong>latest</strong> subscription (by ID) is kept</li>
                                        <li>Older subscriptions' unpaid fees are subtracted</li>
                                    </ul>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <!-- Secondary Metrics -->
    <div class="row g-4 mb-4">
        <div class="col-lg-6 col-md-6">
            <div class="card stat-card shadow-sm h-100">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-start">
                        <div>
                            <p class="text-muted mb-1">New Registrations (Month)</p>
                            <h4 class="mb-0"><?= number_format($stats['newRegistrationsThisMonth'] ?? 0) ?></h4>
                        </div>
                        <div class="stat-icon bg-info">
                            <i class="bi bi-person-plus"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-6 col-md-6">
            <div class="card stat-card shadow-sm h-100">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-start">
                        <div>
                            <p class="text-muted mb-1">New Registrations (Year)</p>
                            <h4 class="mb-0"><?= number_format($stats['newRegistrationsThisYear'] ?? 0) ?></h4>
                        </div>
                        <div class="stat-icon bg-purple">
                            <i class="bi bi-calendar-check"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Breakdown Cards -->
    <div class="row g-4 mb-4">
        <!-- Course Breakdown -->
        <div class="col-lg-4">
            <div class="card shadow-sm h-100">
                <div class="card-header bg-white">
                    <h6 class="mb-0"><i class="bi bi-mortarboard"></i> Students by Course</h6>
                </div>
                <div class="card-body">
                    <?php if (!empty($stats['courseBreakdown'])): ?>
                        <canvas id="courseChart" style="max-height: 250px;"></canvas>
                    <?php else: ?>
                        <p class="text-muted text-center">No data available</p>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Subscription Breakdown -->
        <div class="col-lg-4">
            <div class="card shadow-sm h-100">
                <div class="card-header bg-white">
                    <h6 class="mb-0"><i class="bi bi-card-list"></i> Subscription Types</h6>
                </div>
                <div class="card-body">
                    <?php if (!empty($stats['subscriptionBreakdown'])): ?>
                        <div class="subscription-list">
                            <?php foreach (array_slice($stats['subscriptionBreakdown'], 0, 5) as $sub): ?>
                                <div class="d-flex justify-content-between align-items-center mb-3">
                                    <div>
                                        <strong><?= htmlspecialchars($sub['subscription_name']) ?></strong>
                                        <br>
                                        <small class="text-muted">
                                            <?= APP_CURRENCY_SYMBOL . number_format($sub['amount'], 2) ?> per student
                                        </small>
                                    </div>
                                    <div class="text-end">
                                        <h5 class="mb-0"><?= number_format($sub['student_count']) ?></h5>
                                        <small class="text-muted">students</small>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <p class="text-muted text-center">No data available</p>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Payment Methods -->
        <div class="col-lg-4">
            <div class="card shadow-sm h-100">
                <div class="card-header bg-white">
                    <h6 class="mb-0"><i class="bi bi-credit-card"></i> Payment Methods</h6>
                </div>
                <div class="card-body">
                    <?php if (!empty($stats['paymentMethodBreakdown'])): ?>
                        <canvas id="paymentMethodChart" style="max-height: 250px;"></canvas>
                    <?php else: ?>
                        <p class="text-muted text-center">No data available</p>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Historical Charts -->
    <div class="row g-4 mb-4">
        <div class="col-lg-8">
            <div class="card shadow-sm">
                <div class="card-header bg-white">
                    <h6 class="mb-0"><i class="bi bi-graph-up"></i> Fee Collection Trend (Last 12 Months)</h6>
                </div>
                <div class="card-body">
                    <canvas id="feeCollectionChart" style="height: 300px;"></canvas>
                </div>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="card shadow-sm">
                <div class="card-header bg-white">
                    <h6 class="mb-0"><i class="bi bi-people"></i> Active Students Trend</h6>
                </div>
                <div class="card-body">
                    <canvas id="activeStudentsChart" style="height: 300px;"></canvas>
                </div>
            </div>
        </div>
    </div>

    <!-- Attendance Chart -->
    <div class="row g-4 mb-4">
        <div class="col-lg-12">
            <div class="card shadow-sm">
                <div class="card-header bg-white">
                    <h6 class="mb-0"><i class="bi bi-calendar-check"></i> Attendance Rate (Last 6 Months)</h6>
                </div>
                <div class="card-body">
                    <canvas id="attendanceChart" style="height: 250px;"></canvas>
                </div>
            </div>
        </div>
    </div>

    <!-- Quick Actions & Recent Activities -->
    <div class="row g-4 mb-4">
        <!-- Recent Payments -->
        <div class="col-lg-7">
            <div class="card shadow-sm">
                <div class="card-header bg-white d-flex justify-content-between align-items-center">
                    <h6 class="mb-0"><i class="bi bi-clock-history"></i> Recent Payment History</h6>
                    <a href="/admin/payments/history" class="btn btn-sm btn-outline-primary">View All</a>
                </div>
                <div class="card-body">
                    <?php if (!empty($stats['recentPayments'])): ?>
                        <div class="table-responsive">
                            <table class="table table-hover">
                                <thead>
                                    <tr>
                                        <th>Student</th>
                                        <th>Amount</th>
                                        <th>Method</th>
                                        <th>Date</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($stats['recentPayments'] as $payment): ?>
                                        <tr>
                                            <td>
                                                <strong><?= htmlspecialchars($payment['student_name'] ?? 'N/A') ?></strong>
                                                <br>
                                                <small class="text-muted"><?= htmlspecialchars($payment['gRNumber'] ?? '') ?></small>
                                            </td>
                                            <td><?= APP_CURRENCY_SYMBOL . number_format($payment['amount'], 2) ?></td>
                                            <td>
                                                <span class="badge bg-info">
                                                    <?= htmlspecialchars(ucfirst($payment['paymentMethod'] ?? 'N/A')) ?>
                                                </span>
                                            </td>
                                            <td><?= date('M j, Y', strtotime($payment['paymentDate'])) ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php else: ?>
                        <p class="text-muted text-center">No recent payments</p>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Upcoming Expiries -->
        <div class="col-lg-5">
            <div class="card shadow-sm">
                <div class="card-header bg-white">
                    <h6 class="mb-0"><i class="bi bi-exclamation-circle"></i> Upcoming Expiries (30 Days)</h6>
                </div>
                <div class="card-body" style="max-height: 400px; overflow-y: auto;">
                    <?php if (!empty($stats['upcomingExpiries'])): ?>
                        <div class="list-group list-group-flush">
                            <?php foreach ($stats['upcomingExpiries'] as $expiry): ?>
                                <div class="list-group-item px-0">
                                    <div class="d-flex justify-content-between align-items-start">
                                        <div>
                                            <strong><?= htmlspecialchars($expiry['student_name']) ?></strong>
                                            <br>
                                            <small class="text-muted">
                                                <?= htmlspecialchars($expiry['gRNumber']) ?> - 
                                                <?= htmlspecialchars($expiry['subscription_name']) ?>
                                            </small>
                                        </div>
                                        <span class="badge <?= $expiry['days_remaining'] <= 7 ? 'bg-danger' : 'bg-warning' ?>">
                                            <?= $expiry['days_remaining'] ?> days
                                        </span>
                                    </div>
                                    <small class="text-muted">
                                        Expires: <?= date('M j, Y', strtotime($expiry['endDate'])) ?>
                                    </small>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <p class="text-muted text-center">No upcoming expiries</p>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Chart.js -->
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>

<style>
.stat-card {
    border: none;
    transition: transform 0.2s;
}

.stat-card:hover {
    transform: translateY(-5px);
}

.stat-icon {
    width: 50px;
    height: 50px;
    border-radius: 10px;
    display: flex;
    align-items: center;
    justify-content: center;
    color: white;
    font-size: 1.5rem;
}

.bg-purple {
    /* Was a flat-UI purple — a fifth hue with no meaning behind it. The stat tiles
       carry their meaning in the figure, not the swatch, so this takes a stop from
       the brand ramp like the others. */
    background-color: var(--brand-400) !important;
}

.subscription-list {
    max-height: 300px;
    overflow-y: auto;
}
</style>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // Chart colors
    const primaryColor = getComputedStyle(document.documentElement).getPropertyValue('--primary-color').trim() || '#14653F';
    const secondaryColor = getComputedStyle(document.documentElement).getPropertyValue('--secondary-color').trim() || '#B8781A';
    
    // Course Breakdown Chart
    <?php if (!empty($stats['courseBreakdown'])): ?>
    const courseData = <?= json_encode($stats['courseBreakdown']) ?>;
    new Chart(document.getElementById('courseChart'), {
        type: 'doughnut',
        data: {
            labels: courseData.map(item => item.course_name || 'Not Assigned'),
            datasets: [{
                data: courseData.map(item => item.student_count),
                backgroundColor: [
                    '#14653F',
                    '#B8781A',
                    '#2E7B57',
                    '#579878',
                    '#88B79C'
                ]
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: true,
            plugins: {
                legend: {
                    position: 'bottom'
                }
            }
        }
    });
    <?php endif; ?>

    // Payment Method Chart
    <?php if (!empty($stats['paymentMethodBreakdown'])): ?>
    const paymentMethodData = <?= json_encode($stats['paymentMethodBreakdown']) ?>;
    new Chart(document.getElementById('paymentMethodChart'), {
        type: 'pie',
        data: {
            labels: paymentMethodData.map(item => item.paymentMethod || 'Unknown'),
            datasets: [{
                data: paymentMethodData.map(item => item.total_amount),
                backgroundColor: [
                    '#579878',
                    '#2E7B57',
                    '#B8781A',
                    '#88B79C',
                    '#AC3A2C'
                ]
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: true,
            plugins: {
                legend: {
                    position: 'bottom'
                },
                tooltip: {
                    callbacks: {
                        label: function(context) {
                            return context.label + ': <?= APP_CURRENCY_SYMBOL ?>' + context.parsed.toFixed(2);
                        }
                    }
                }
            }
        }
    });
    <?php endif; ?>

    // Fee Collection Chart
    <?php if (!empty($stats['historicalFeeCollection'])): ?>
    const feeCollectionData = <?= json_encode($stats['historicalFeeCollection']) ?>;
    new Chart(document.getElementById('feeCollectionChart'), {
        type: 'bar',
        data: {
            labels: feeCollectionData.map(item => item.month_name),
            datasets: [{
                label: 'Amount Collected',
                data: feeCollectionData.map(item => item.total_amount),
                backgroundColor: secondaryColor,
                borderColor: secondaryColor,
                borderWidth: 1
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            scales: {
                y: {
                    beginAtZero: true,
                    ticks: {
                        callback: function(value) {
                            return '<?= APP_CURRENCY_SYMBOL ?>' + value.toLocaleString();
                        }
                    }
                }
            },
            plugins: {
                tooltip: {
                    callbacks: {
                        label: function(context) {
                            return 'Amount: <?= APP_CURRENCY_SYMBOL ?>' + context.parsed.y.toFixed(2);
                        }
                    }
                }
            }
        }
    });
    <?php endif; ?>

    // Active Students Chart
    <?php if (!empty($stats['historicalActiveStudents'])): ?>
    const activeStudentsData = <?= json_encode($stats['historicalActiveStudents']) ?>;
    new Chart(document.getElementById('activeStudentsChart'), {
        type: 'line',
        data: {
            labels: activeStudentsData.map(item => item.month_name),
            datasets: [{
                label: 'Active Students',
                data: activeStudentsData.map(item => item.count),
                borderColor: primaryColor,
                backgroundColor: 'rgba(20, 101, 63, 0.1)',
                fill: true,
                tension: 0.4
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            scales: {
                y: {
                    beginAtZero: true,
                    ticks: {
                        stepSize: 10
                    }
                }
            }
        }
    });
    <?php endif; ?>

    // Attendance Chart
    <?php if (!empty($stats['monthlyAttendanceRate'])): ?>
    const attendanceData = <?= json_encode($stats['monthlyAttendanceRate']) ?>;
    new Chart(document.getElementById('attendanceChart'), {
        type: 'line',
        data: {
            labels: attendanceData.map(item => item.month_name),
            datasets: [{
                label: 'Attendance Rate (%)',
                data: attendanceData.map(item => item.attendance_rate),
                borderColor: '#2E7B57',
                backgroundColor: 'rgba(46, 204, 113, 0.1)',
                fill: true,
                tension: 0.4
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            scales: {
                y: {
                    beginAtZero: true,
                    max: 100,
                    ticks: {
                        callback: function(value) {
                            return value + '%';
                        }
                    }
                }
            },
            plugins: {
                tooltip: {
                    callbacks: {
                        label: function(context) {
                            return 'Rate: ' + context.parsed.y.toFixed(2) + '%';
                        }
                    }
                }
            }
        }
    });
    <?php endif; ?>
});
</script>
