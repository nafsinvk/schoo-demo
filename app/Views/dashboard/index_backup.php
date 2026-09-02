<?php
// app/Views/dashboard/index.php

use App\Core\View; // For rendering components if needed
?>

<div class="dashboard-container">
    <h2 class="mb-4">Admin Dashboard</h2>

    <!-- Filter Form -->
    <div class="card mb-4">
        <div class="card-header">
            Filter Dashboard Data
        </div>
        <div class="card-body">
            <form action="/admin/dashboard" method="POST" class="row g-3 align-items-end">
        <?= \App\Core\Csrf::field() ?>
                <div class="col-md-4">
                    <label for="startDatePicker" class="form-label">Start Date</label>
                    <input type="date" class="form-control" id="startDatePicker" name="startDate" value="<?= htmlspecialchars($filters['startDate'] ?? ''); ?>">
                </div>
                <div class="col-md-4">
                    <label for="endDatePicker" class="form-label">End Date</label>
                    <input type="date" class="form-control" id="endDatePicker" name="endDate" value="<?= htmlspecialchars($filters['endDate'] ?? ''); ?>">
                </div>
                <div class="col-md-2">
                    <button type="submit" class="btn btn-primary w-100">Filter</button>
                </div>
                <div class="col-md-2">
                    <button type="button" class="btn btn-secondary w-100" onclick="window.location.href='/admin/dashboard'">Clear</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Statistics Cards -->
    <div class="row g-4">
        <div class="col-lg-4 col-md-6">
            <div class="card text-center stat-card">
                <div class="card-header" style="background-color: var(--primary-color);">
                    Amount Collected (This Period)
                </div>
                <div class="card-body">
                    <h3 class="card-title mb-0"><?= APP_CURRENCY_SYMBOL . number_format($stats['amountCollectedThisMonth'] ?? 0, 2); ?></h3>
                </div>
            </div>
        </div>

        <div class="col-lg-4 col-md-6">
            <div class="card text-center stat-card">
                <div class="card-header" style="background-color: var(--secondary-color);">
                    Amount Pending (This Period)
                </div>
                <div class="card-body">
                    <h3 class="card-title mb-0"><?= APP_CURRENCY_SYMBOL . number_format($stats['amountPendingThisMonth'] ?? 0, 2); ?></h3>
                </div>
            </div>
        </div>

        <div class="col-lg-4 col-md-6">
            <div class="card text-center stat-card">
                <div class="card-header" style="background-color: #f39c12; /* Example: Orange */">
                    Total Pending
                </div>
                <div class="card-body">
                    <h3 class="card-title mb-0"><?= APP_CURRENCY_SYMBOL . number_format($stats['totalPending'] ?? 0, 2); ?></h3>
                </div>
            </div>
        </div>

        <div class="col-lg-6 col-md-6">
            <div class="card text-center stat-card">
                <div class="card-header" style="background-color: #2ecc71; /* Green */">
                    New Registrations (This Month)
                </div>
                <div class="card-body">
                    <h3 class="card-title mb-0"><?= $stats['newRegistrationsThisMonth'] ?? 0; ?></h3>
                </div>
            </div>
        </div>

        <div class="col-lg-6 col-md-6">
            <div class="card text-center stat-card">
                <div class="card-header" style="background-color: #9b59b6; /* Purple */">
                    New Registrations (This Year)
                </div>
                <div class="card-body">
                    <h3 class="card-title mb-0"><?= $stats['newRegistrationsThisYear'] ?? 0; ?></h3>
                </div>
            </div>
        </div>
    </div>

    <!-- Graphs Area -->
    <h4 class="mt-5 mb-3">Historical Data</h4>
    <div class="row g-4">
        <div class="col-lg-6">
            <div class="card">
                <div class="card-header">Active Students Over Time</div>
                <div class="card-body">
                    <canvas id="activeStudentsChart"></canvas>
                </div>
            </div>
        </div>
        <div class="col-lg-6">
            <div class="card">
                <div class="card-header">Fee Collection Over Time</div>
                <div class="card-body">
                    <canvas id="feeCollectionChart"></canvas>
                </div>
            </div>
        </div>
    </div>

</div>

<!-- Include Chart.js Library -->
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // --- Fetching and Preparing Data for Charts ---
    // The $stats variable contains data fetched from the backend.
    // $stats['historicalActiveStudents'] = [['month_num' => 1, 'month_name' => 'January', 'count' => 150], ...]
    // $stats['historicalFeeCollection'] = [['month_num' => 1, 'month_name' => 'January', 'total_amount' => 123.45], ...]

    // --- Chart 1: Active Students ---
    const activeStudentsData = <?= json_encode($stats['historicalActiveStudents'] ?? []); ?>;
    const studentChartCtx = document.getElementById('activeStudentsChart').getContext('2d');
    const activeStudentsChart = new Chart(studentChartCtx, {
        type: 'line', // or 'bar'
        data: {
            labels: activeStudentsData.map(item => item.month_name),
            datasets: [{
                label: 'Active Students',
                data: activeStudentsData.map(item => item.count),
                borderColor: 'var(--primary-color)', // Use primary color
                backgroundColor: 'rgba(20, 101, 63, 0.2)', // Primary color with transparency
                fill: true,
                tension: 0.1
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false, // Allow chart to fill container
            scales: {
                y: {
                    beginAtZero: true
                }
            },
            plugins: {
                title: {
                    display: true,
                    text: 'Monthly Active Students'
                }
            }
        }
    });

    // --- Chart 2: Fee Collection ---
    const feeCollectionData = <?= json_encode($stats['historicalFeeCollection'] ?? []); ?>;
    const feeChartCtx = document.getElementById('feeCollectionChart').getContext('2d');
    const feeCollectionChart = new Chart(feeChartCtx, {
        type: 'bar', // Bar chart for financial data often looks good
        data: {
            labels: feeCollectionData.map(item => item.month_name),
            datasets: [{
                label: 'Amount Collected',
                data: feeCollectionData.map(item => item.total_amount),
                backgroundColor: 'var(--secondary-color)', // Use secondary color for bars
                borderColor: 'var(--secondary-color)',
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
                        // Format Y-axis as currency
                        callback: function(value, index, values) {
                            return '<?= APP_CURRENCY_SYMBOL; ?>' + value.toLocaleString();
                        }
                    }
                }
            },
            plugins: {
                title: {
                    display: true,
                    text: 'Monthly Fee Collection'
                },
                tooltip: {
                    callbacks: {
                        label: function(context) {
                            let label = context.dataset.label || '';
                            if (label) {
                                label += ': ';
                            }
                            if (context.parsed.y !== null) {
                                label += '<?= APP_CURRENCY_SYMBOL; ?>' + context.parsed.y.toLocaleString();
                            }
                            return label;
                        }
                    }
                }
            }
        }
    });
});
</script>

<style>
/* Dashboard Specific Styles */
.dashboard-container {
    max-width: 1200px; /* Limit width of main dashboard content */
    margin: 0 auto; /* Center the content */
}

.stat-card {
    text-align: center;
    height: 100%; /* Make cards same height within a row */
    display: flex;
    flex-direction: column;
}
.stat-card .card-header {
    color: white; /* Ensure header text is white */
}
.stat-card .card-body {
    display: flex;
    justify-content: center;
    align-items: center;
    flex-grow: 1; /* Allow body to grow */
}
.stat-card h3 {
    margin: 0;
    font-size: 1.8rem; /* Larger font for stats */
}

/* Graph containers */
#activeStudentsChart, #feeCollectionChart {
    max-height: 300px; /* Limit chart height */
}

/* Responsive adjustments for cards */
@media (max-width: 991.98px) {
    .stat-card {
        margin-bottom: 20px; /* Add space between stacked cards on mobile */
    }
    .col-md-6 { /* Ensure stacking on smaller screens */
        margin-bottom: 15px;
    }
    .col-lg-6 { /* Ensure stacking on medium screens */
        margin-bottom: 15px;
    }
}
</style>