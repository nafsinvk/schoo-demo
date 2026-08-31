<div class="attendance-page">
<div class="card">
    <div class="card-header">
        <div class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center gap-3">
            <h5 class="mb-0">
                <i class="fas fa-user-check me-2"></i><?= htmlspecialchars($student['name']); ?> - Attendance Report
            </h5>
            <div class="d-flex gap-2">
                <a href="/admin/attendance/class/<?= $classId; ?>/student/<?= $student['idStudent']; ?>/pdf?start_date=<?= urlencode($startDate); ?>&end_date=<?= urlencode($endDate); ?>" 
                   class="btn btn-sm btn-success" 
                   title="Download PDF Report">
                    <i class="fas fa-file-pdf me-2"></i>Download PDF
                </a>
                <a href="/admin/attendance/class/<?= $classId; ?>" class="btn btn-sm btn-outline-secondary">
                    <i class="fas fa-arrow-left me-2"></i>Back to Class
                </a>
            </div>
        </div>
    </div>
    <div class="card-body">
        <!-- Student Info Bar -->
        <div class="student-info-bar mb-4">
            <div class="student-detail-item">
                <i class="fas fa-id-card me-2"></i>
                <strong>GR Number:</strong> <?= htmlspecialchars($student['gRNumber']); ?>
            </div>
            <div class="student-detail-item">
                <i class="fas fa-book me-2"></i>
                <strong>Class:</strong> <?= htmlspecialchars($class['name']); ?>
            </div>
        </div>

        <!-- Date Range Filter -->
        <div class="attendance-filter-section mb-4">
            <form action="/admin/attendance/class/<?= $classId; ?>/student/<?= $student['idStudent']; ?>" method="GET" class="row g-3">
                <div class="col-md-4">
                    <label for="start_date" class="form-label">
                        <i class="fas fa-calendar-alt me-2"></i>Start Date
                    </label>
                    <input type="date" class="form-control" id="start_date" name="start_date" value="<?= htmlspecialchars($startDate); ?>" required>
                    <small class="text-muted">Value: <?= var_export($startDate, true); ?></small>
                </div>
                <div class="col-md-4">
                    <label for="end_date" class="form-label">
                        <i class="fas fa-calendar-alt me-2"></i>End Date
                    </label>
                    <input type="date" class="form-control" id="end_date" name="end_date" value="<?= htmlspecialchars($endDate); ?>" required>
                    <small class="text-muted">Value: <?= var_export($endDate, true); ?></small>
                </div>
                <div class="col-md-4">
                    <label class="form-label d-block">&nbsp;</label>
                    <button type="submit" class="btn btn-primary w-100">
                        <i class="fas fa-filter me-2"></i>Apply Filter
                    </button>
                </div>
            </form>
        </div>

        <?php if (empty($records)): ?>
            <div class="text-center text-muted py-5">
                <i class="fas fa-calendar-times fa-4x mb-3 d-block opacity-50"></i>
                <p class="fs-5">No attendance records found for the selected date range.</p>
            </div>
        <?php else: ?>
            <!-- Statistics Cards -->
            <div class="row g-3 mb-4">
                <div class="col-6 col-md-3">
                    <div class="stat-card">
                        <div class="stat-icon">
                            <i class="fas fa-calendar-check"></i>
                        </div>
                        <div class="stat-info">
                            <div class="stat-label">Total Days</div>
                            <div class="stat-value"><?= $stats['total_records'] ?? 0; ?></div>
                        </div>
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="stat-card stat-success">
                        <div class="stat-icon">
                            <i class="fas fa-check-circle"></i>
                        </div>
                        <div class="stat-info">
                            <div class="stat-label">Present</div>
                            <div class="stat-value"><?= $stats['total_present'] ?? 0; ?></div>
                            <?php if (!empty($stats['present_percentage'])): ?>
                            <div class="stat-subtitle">
                                <?= $stats['present_percentage']; ?>%
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="stat-card stat-danger">
                        <div class="stat-icon">
                            <i class="fas fa-times-circle"></i>
                        </div>
                        <div class="stat-info">
                            <div class="stat-label">Absent</div>
                            <div class="stat-value"><?= $stats['total_absent'] ?? 0; ?></div>
                            <?php if (!empty($stats['absent_percentage'])): ?>
                            <div class="stat-subtitle">
                                <?= $stats['absent_percentage']; ?>%
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="stat-card stat-warning">
                        <div class="stat-icon">
                            <i class="fas fa-clock"></i>
                        </div>
                        <div class="stat-info">
                            <div class="stat-label">Late</div>
                            <div class="stat-value"><?= $stats['total_late'] ?? 0; ?></div>
                            <?php if (!empty($stats['late_percentage'])): ?>
                            <div class="stat-subtitle">
                                <?= $stats['late_percentage']; ?>%
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Attendance Percentage -->
            <div class="attendance-percentage-card mb-4">
                <div class="percentage-header">
                    <h6><i class="fas fa-chart-pie me-2"></i>Attendance Rate</h6>
                </div>
                <div class="percentage-body">
                    <div class="percentage-circle">
                        <svg viewBox="0 0 36 36" class="circular-chart">
                            <path class="circle-bg"
                                d="M18 2.0845
                                a 15.9155 15.9155 0 0 1 0 31.831
                                a 15.9155 15.9155 0 0 1 0 -31.831"
                            />
                            <path class="circle" 
                                stroke-dasharray="<?= $stats['attendance_percentage']; ?>, 100"
                                d="M18 2.0845
                                a 15.9155 15.9155 0 0 1 0 31.831
                                a 15.9155 15.9155 0 0 1 0 -31.831"
                            />
                            <text x="18" y="20.35" class="percentage-text"><?= number_format($stats['attendance_percentage'], 1); ?>%</text>
                        </svg>
                    </div>
                    <div class="percentage-details">
                        <p class="mb-2">
                            <?php
                            $percentage = $stats['attendance_percentage'];
                            if ($percentage >= 90) {
                                echo '<span class="badge bg-success"><i class="fas fa-star me-1"></i>Excellent</span>';
                            } elseif ($percentage >= 75) {
                                echo '<span class="badge bg-primary"><i class="fas fa-thumbs-up me-1"></i>Good</span>';
                            } elseif ($percentage >= 60) {
                                echo '<span class="badge bg-warning"><i class="fas fa-exclamation-triangle me-1"></i>Fair</span>';
                            } else {
                                echo '<span class="badge bg-danger"><i class="fas fa-times-circle me-1"></i>Needs Improvement</span>';
                            }
                            ?>
                        </p>
                        <p class="text-muted mb-0">
                            Present <?= $stats['total_present']; ?> out of <?= $stats['total_records']; ?> days
                        </p>
                    </div>
                </div>
            </div>

            <!-- Attendance Chart -->
            <div class="attendance-chart-card mb-4">
                <div class="chart-header">
                    <h6><i class="fas fa-chart-bar me-2"></i>Attendance Overview</h6>
                </div>
                <div class="chart-body" style="height: 300px;">
                    <canvas id="attendanceChart"></canvas>
                </div>
            </div>

            <!-- Attendance Records Table -->
            <div class="attendance-records-section">
                <h6 class="mb-3"><i class="fas fa-list me-2"></i>Detailed Records</h6>
                
                <!-- Desktop View -->
                <div class="d-none d-md-block">
                    <div class="table-responsive">
                        <table class="table table-hover table-bordered">
                            <thead class="table-light">
                                <tr>
                                    <th><i class="fas fa-calendar-day me-2"></i>Date</th>
                                    <th><i class="fas fa-book me-2"></i>Class</th>
                                    <th class="text-center"><i class="fas fa-clipboard-check me-2"></i>Status</th>
                                    <th><i class="fas fa-comment me-2"></i>Remarks</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($records as $record): ?>
                                    <tr>
                                        <td><?= date('M j, Y', strtotime($record['attendance_date'])); ?></td>
                                        <td><?= htmlspecialchars($record['class_name']); ?></td>
                                        <td class="text-center">
                                            <?php
                                            $status = $record['status'];
                                            $statusClass = 'secondary';
                                            $statusIcon = 'question-circle';
                                            $statusText = ucfirst($status);
                                            
                                            if ($status === 'present') {
                                                $statusClass = 'success';
                                                $statusIcon = 'check-circle';
                                            } elseif ($status === 'absent') {
                                                $statusClass = 'danger';
                                                $statusIcon = 'times-circle';
                                            } elseif ($status === 'late') {
                                                $statusClass = 'warning';
                                                $statusIcon = 'clock';
                                            }
                                            ?>
                                            <span class="badge bg-<?= $statusClass; ?>">
                                                <i class="fas fa-<?= $statusIcon; ?> me-1"></i><?= $statusText; ?>
                                            </span>
                                        </td>
                                        <td><?= !empty($record['remarks']) ? htmlspecialchars($record['remarks']) : '<span class="text-muted">—</span>'; ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Mobile View -->
                <div class="d-md-none">
                    <?php foreach ($records as $record): ?>
                        <div class="mobile-record-card mb-3">
                            <div class="mobile-record-header">
                                <div class="record-date">
                                    <i class="fas fa-calendar-day me-2"></i>
                                    <?= date('M j, Y', strtotime($record['attendance_date'])); ?>
                                </div>
                                <?php
                                $status = $record['status'];
                                $statusClass = 'secondary';
                                $statusIcon = 'question-circle';
                                $statusText = ucfirst($status);
                                
                                if ($status === 'present') {
                                    $statusClass = 'success';
                                    $statusIcon = 'check-circle';
                                } elseif ($status === 'absent') {
                                    $statusClass = 'danger';
                                    $statusIcon = 'times-circle';
                                } elseif ($status === 'late') {
                                    $statusClass = 'warning';
                                    $statusIcon = 'clock';
                                }
                                ?>
                                <span class="badge bg-<?= $statusClass; ?>">
                                    <i class="fas fa-<?= $statusIcon; ?>"></i> <?= $statusText; ?>
                                </span>
                            </div>
                            <div class="mobile-record-body">
                                <div class="record-class">
                                    <i class="fas fa-book me-2"></i>
                                    <strong>Class:</strong> <?= htmlspecialchars($record['class_name']); ?>
                                </div>
                                <?php if (!empty($record['remarks'])): ?>
                                <div class="record-remarks-mobile">
                                    <i class="fas fa-comment-dots me-2"></i>
                                    <span><?= htmlspecialchars($record['remarks']); ?></span>
                                </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- Chart.js CDN -->
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
<script>
<?php if (!empty($records)): ?>
// Prepare data for chart
const attendanceData = {
    present: <?= $stats['total_present'] ?? 0; ?>,
    absent: <?= $stats['total_absent'] ?? 0; ?>,
    late: <?= $stats['total_late'] ?? 0; ?>
};

// Create pie/doughnut chart
const ctx = document.getElementById('attendanceChart').getContext('2d');
const attendanceChart = new Chart(ctx, {
    type: 'doughnut',
    data: {
        labels: ['Present', 'Absent', 'Late'],
        datasets: [{
            data: [attendanceData.present, attendanceData.absent, attendanceData.late],
            backgroundColor: [
                'rgba(40, 167, 69, 0.8)',
                'rgba(220, 53, 69, 0.8)',
                'rgba(255, 193, 7, 0.8)'
            ],
            borderColor: [
                'rgba(40, 167, 69, 1)',
                'rgba(220, 53, 69, 1)',
                'rgba(255, 193, 7, 1)'
            ],
            borderWidth: 2
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        animation: false, // Disable animation to prevent blinking
        plugins: {
            legend: {
                position: 'bottom',
                labels: {
                    padding: 15,
                    font: {
                        size: 14
                    }
                }
            },
            tooltip: {
                callbacks: {
                    label: function(context) {
                        const label = context.label || '';
                        const value = context.parsed || 0;
                        const total = attendanceData.present + attendanceData.absent + attendanceData.late;
                        const percentage = total > 0 ? ((value / total) * 100).toFixed(1) : 0;
                        return label + ': ' + value + ' (' + percentage + '%)';
                    }
                }
            }
        }
    }
});
<?php endif; ?>
</script>
</div> <!-- .attendance-page -->
