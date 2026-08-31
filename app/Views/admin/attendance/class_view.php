<div class="attendance-page">
<div class="card">
    <div class="card-header">
        <div class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center gap-3">
            <h5 class="mb-0">
                <i class="fas fa-calendar-check me-2"></i>Attendance Records: <?= htmlspecialchars($class['name']); ?>
            </h5>
            <div class="d-flex gap-2">
                <a href="/admin/attendance/class/<?= $classId; ?>/pdf?start_date=<?= urlencode($startDate); ?>&end_date=<?= urlencode($endDate); ?>" 
                   class="btn btn-sm btn-success" 
                   title="Download PDF Report">
                    <i class="fas fa-file-pdf me-2"></i>Download PDF
                </a>
                <a href="/admin/attendance" class="btn btn-sm btn-outline-secondary">
                    <i class="fas fa-arrow-left me-2"></i>Back to Dashboard
                </a>
            </div>
        </div>
    </div>
    <div class="card-body">
        <!-- Date Range Filter -->
        <div class="attendance-filter-section mb-4">
            <form action="/admin/attendance/class/<?= $classId; ?>" method="GET" class="row g-3">
                <div class="col-md-4">
                    <label for="start_date" class="form-label">
                        <i class="fas fa-calendar-alt me-2"></i>Start Date
                    </label>
                    <input type="date" class="form-control" id="start_date" name="start_date" value="<?= htmlspecialchars($startDate); ?>" required>
                </div>
                <div class="col-md-4">
                    <label for="end_date" class="form-label">
                        <i class="fas fa-calendar-alt me-2"></i>End Date
                    </label>
                    <input type="date" class="form-control" id="end_date" name="end_date" value="<?= htmlspecialchars($endDate); ?>" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label d-block">&nbsp;</label>
                    <button type="submit" class="btn btn-primary w-100">
                        <i class="fas fa-filter me-2"></i>Apply Filter
                    </button>
                </div>
            </form>
        </div>

        <!-- Statistics Summary -->
        <?php if (!empty($stats)): ?>
        <div class="attendance-stats-summary mb-4">
            <div class="row g-3">
                <div class="col-6 col-md-3">
                    <div class="stat-card">
                        <div class="stat-icon">
                            <i class="fas fa-calendar-day"></i>
                        </div>
                        <div class="stat-info">
                            <div class="stat-label">Total Days</div>
                            <div class="stat-value"><?= $stats['total_days'] ?? 0; ?></div>
                            <?php if (!empty($stats['attendance_rate'])): ?>
                            <div class="stat-subtitle text-success">
                                <i class="fas fa-chart-line me-1"></i><?= $stats['attendance_rate']; ?>% Rate
                            </div>
                            <?php endif; ?>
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
        </div>
        <?php endif; ?>

        <!-- High Absence Alert -->
        <?php if (!empty($highAbsenceStudents)): ?>
        <div class="alert alert-danger mb-4" role="alert">
            <div class="d-flex align-items-start gap-3">
                <div class="flex-shrink-0">
                    <i class="fas fa-exclamation-triangle fa-2x"></i>
                </div>
                <div class="flex-grow-1">
                    <h6 class="alert-heading mb-2">
                        <i class="fas fa-user-times me-2"></i>Students with High Absenteeism (Sorted by Highest)
                    </h6>
                    <p class="mb-2">The following students have more than 2 absences in the selected period, sorted by number of absences:</p>
                    
                    <!-- Desktop List -->
                    <div class="d-none d-md-block">
                        <div class="table-responsive">
                            <table class="table table-sm table-bordered mb-0 bg-white">
                                <thead class="table-light">
                                    <tr>
                                        <th><i class="fas fa-user me-2"></i>Student Name</th>
                                        <th><i class="fas fa-id-card me-2"></i>GR Number</th>
                                        <th class="text-center"><i class="fas fa-times-circle me-2"></i>Absences</th>
                                        <th class="text-center"><i class="fas fa-clock me-2"></i>Late</th>
                                        <th class="text-center"><i class="fas fa-percent me-2"></i>Rate</th>
                                        <th class="text-center"><i class="fas fa-calendar-check me-2"></i>Total Days</th>
                                        <th class="text-center"><i class="fas fa-eye me-2"></i>Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($highAbsenceStudents as $student): ?>
                                    <tr>
                                        <td><strong><?= htmlspecialchars($student['student_name']); ?></strong></td>
                                        <td><?= htmlspecialchars($student['gRNumber']); ?></td>
                                        <td class="text-center">
                                            <span class="badge bg-danger"><?= $student['absent_count']; ?></span>
                                        </td>
                                        <td class="text-center">
                                            <?php if ($student['late_count'] > 0): ?>
                                                <span class="badge bg-warning text-dark"><?= $student['late_count']; ?></span>
                                            <?php else: ?>
                                                <span class="text-muted">0</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-center">
                                            <span class="badge bg-danger"><?= $student['absence_percentage'] ?? 0; ?>%</span>
                                        </td>
                                        <td class="text-center"><?= $student['total_records']; ?></td>
                                        <td class="text-center">
                                            <a href="/admin/attendance/class/<?= $classId; ?>/student/<?= $student['idStudent']; ?>?start_date=<?= urlencode($startDate); ?>&end_date=<?= urlencode($endDate); ?>" 
                                               class="btn btn-sm btn-outline-primary" 
                                               title="View Details">
                                                <i class="fas fa-chart-line me-1"></i>View Report
                                            </a>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                    
                    <!-- Mobile List -->
                    <div class="d-md-none">
                        <?php foreach ($highAbsenceStudents as $student): ?>
                        <div class="card mb-2">
                            <div class="card-body p-2">
                                <div class="d-flex justify-content-between align-items-start mb-2">
                                    <div>
                                        <strong class="d-block"><?= htmlspecialchars($student['student_name']); ?></strong>
                                        <small class="text-muted">
                                            <i class="fas fa-id-card me-1"></i>GR: <?= htmlspecialchars($student['gRNumber']); ?>
                                        </small>
                                    </div>
                                    <div class="text-end">
                                        <span class="badge bg-danger d-block mb-1"><?= $student['absent_count']; ?> absent</span>
                                        <?php if ($student['late_count'] > 0): ?>
                                            <span class="badge bg-warning text-dark"><?= $student['late_count']; ?> late</span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <div class="d-flex justify-content-between align-items-center">
                                    <small class="text-muted">
                                        Total: <?= $student['total_records']; ?> days 
                                        <span class="badge bg-danger ms-1"><?= $student['absence_percentage'] ?? 0; ?>%</span>
                                    </small>
                                    <a href="/admin/attendance/class/<?= $classId; ?>/student/<?= $student['idStudent']; ?>?start_date=<?= urlencode($startDate); ?>&end_date=<?= urlencode($endDate); ?>" 
                                       class="btn btn-sm btn-outline-primary">
                                        <i class="fas fa-chart-line me-1"></i>View
                                    </a>
                                </div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <?php if (empty($recordsByDate)): ?>
            <div class="text-center text-muted py-5">
                <i class="fas fa-clipboard-list fa-4x mb-3 d-block opacity-50"></i>
                <p class="fs-5">No attendance records found for the selected date range.</p>
            </div>
        <?php else: ?>
            <!-- Desktop View -->
            <div class="attendance-records-desktop d-none d-lg-block">
                <?php foreach ($recordsByDate as $date => $dateRecords): ?>
                    <div class="attendance-date-group mb-4">
                        <div class="date-header">
                            <h6 class="mb-0">
                                <i class="fas fa-calendar-day me-2"></i>
                                <?= date('l, F j, Y', strtotime($date)); ?>
                            </h6>
                            <span class="badge bg-secondary"><?= count($dateRecords); ?> students</span>
                        </div>
                        <div class="table-responsive">
                            <table class="table table-hover table-sm attendance-records-table">
                                <thead>
                                    <tr>
                                        <th><i class="fas fa-user me-2"></i>Student Name</th>
                                        <th><i class="fas fa-id-card me-2"></i>GR Number</th>
                                        <th class="text-center"><i class="fas fa-clipboard-check me-2"></i>Status</th>
                                        <th><i class="fas fa-comment me-2"></i>Remarks</th>
                                        <th class="text-center"><i class="fas fa-eye me-2"></i>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($dateRecords as $record): ?>
                                        <tr>
                                            <td><strong><?= htmlspecialchars($record['student_name']); ?></strong></td>
                                            <td><?= htmlspecialchars($record['gRNumber']); ?></td>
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
                                            <td>
                                                <?= !empty($record['remarks']) ? htmlspecialchars($record['remarks']) : '<span class="text-muted">—</span>'; ?>
                                            </td>
                                            <td class="text-center">
                                                <a href="/admin/attendance/class/<?= $classId; ?>/student/<?= $record['idStudent']; ?>?start_date=<?= urlencode($startDate); ?>&end_date=<?= urlencode($endDate); ?>" class="btn btn-sm btn-outline-primary" title="View Student Attendance">
                                                    <i class="fas fa-chart-line"></i>
                                                </a>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <!-- Mobile View -->
            <div class="attendance-records-mobile d-lg-none">
                <?php foreach ($recordsByDate as $date => $dateRecords): ?>
                    <div class="date-section mb-4">
                        <div class="date-section-header">
                            <h6 class="mb-0">
                                <i class="fas fa-calendar-day me-2"></i>
                                <?= date('M j, Y', strtotime($date)); ?>
                            </h6>
                            <span class="badge bg-secondary"><?= count($dateRecords); ?></span>
                        </div>
                        <div class="date-records">
                            <?php foreach ($dateRecords as $record): ?>
                                <div class="attendance-record-card">
                                    <div class="record-header">
                                        <div class="student-info-compact">
                                            <div class="student-name-compact">
                                                <i class="fas fa-user me-2"></i>
                                                <strong><?= htmlspecialchars($record['student_name']); ?></strong>
                                            </div>
                                            <div class="student-gr-compact">
                                                <i class="fas fa-id-card me-1"></i>
                                                GR: <?= htmlspecialchars($record['gRNumber']); ?>
                                            </div>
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
                                        <span class="badge bg-<?= $statusClass; ?> status-badge-mobile">
                                            <i class="fas fa-<?= $statusIcon; ?>"></i>
                                            <span><?= $statusText; ?></span>
                                        </span>
                                    </div>
                                    <?php if (!empty($record['remarks'])): ?>
                                    <div class="record-remarks">
                                        <i class="fas fa-comment-dots me-2"></i>
                                        <span><?= htmlspecialchars($record['remarks']); ?></span>
                                    </div>
                                    <?php endif; ?>
                                    <div class="record-actions-mobile mt-2">
                                        <a href="/admin/attendance/class/<?= $classId; ?>/student/<?= $record['idStudent']; ?>?start_date=<?= urlencode($startDate); ?>&end_date=<?= urlencode($endDate); ?>" class="btn btn-sm btn-outline-primary w-100">
                                            <i class="fas fa-chart-line me-2"></i>View Student Report
                                        </a>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</div>
</div> <!-- .attendance-page -->
