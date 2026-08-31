<div class="attendance-page">
<div class="card">
    <div class="card-header">
        <div class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center gap-3">
            <h5 class="mb-0">
                <i class="fas fa-chart-bar me-2"></i>Overall Attendance Dashboard
            </h5>
        </div>
    </div>
    <div class="card-body">
        <!-- Date Range Filter -->
        <div class="attendance-filter-section mb-4">
            <form action="/admin/attendance" method="GET" class="row g-3">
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

        <!-- Class Statistics Table -->
        <?php if (!empty($classStats)): ?>
        <div class="table-responsive">
            <table class="table table-hover align-middle">
                <thead class="table-light">
                    <tr>
                        <th><i class="fas fa-chalkboard me-2"></i>Class Name</th>
                        <th class="text-center"><i class="fas fa-calendar-day me-2"></i>Total Days</th>
                        <th class="text-center"><i class="fas fa-check-circle me-2"></i>Present</th>
                        <th class="text-center"><i class="fas fa-times-circle me-2"></i>Absent</th>
                        <th class="text-center"><i class="fas fa-clock me-2"></i>Late</th>
                        <th class="text-center"><i class="fas fa-percent me-2"></i>Attendance Rate</th>
                        <th class="text-center"><i class="fas fa-eye me-2"></i>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($classStats as $stat): ?>
                    <tr>
                        <td>
                            <strong><?= htmlspecialchars($stat['class_name']); ?></strong>
                        </td>
                        <td class="text-center"><?= $stat['total_days'] ?? 0; ?></td>
                        <td class="text-center">
                            <span class="badge bg-success">
                                <?= $stat['total_present'] ?? 0; ?>
                                <?php if (!empty($stat['present_percentage'])): ?>
                                    (<?= $stat['present_percentage']; ?>%)
                                <?php endif; ?>
                            </span>
                        </td>
                        <td class="text-center">
                            <span class="badge bg-danger">
                                <?= $stat['total_absent'] ?? 0; ?>
                                <?php if (!empty($stat['absent_percentage'])): ?>
                                    (<?= $stat['absent_percentage']; ?>%)
                                <?php endif; ?>
                            </span>
                        </td>
                        <td class="text-center">
                            <span class="badge bg-warning text-dark">
                                <?= $stat['total_late'] ?? 0; ?>
                                <?php if (!empty($stat['late_percentage'])): ?>
                                    (<?= $stat['late_percentage']; ?>%)
                                <?php endif; ?>
                            </span>
                        </td>
                        <td class="text-center">
                            <?php 
                            $attendanceRate = $stat['attendance_rate'] ?? 0;
                            $badgeClass = 'bg-secondary';
                            if ($attendanceRate >= 90) {
                                $badgeClass = 'bg-success';
                            } elseif ($attendanceRate >= 75) {
                                $badgeClass = 'bg-warning text-dark';
                            } elseif ($attendanceRate > 0) {
                                $badgeClass = 'bg-danger';
                            }
                            ?>
                            <span class="badge <?= $badgeClass; ?> fs-6">
                                <?= $attendanceRate; ?>%
                            </span>
                        </td>
                        <td class="text-center">
                            <a href="/admin/attendance/class/<?= $stat['class_id']; ?>?start_date=<?= urlencode($startDate); ?>&end_date=<?= urlencode($endDate); ?>" 
                               class="btn btn-sm btn-primary" 
                               title="View Details">
                                <i class="fas fa-eye me-1"></i>View Details
                            </a>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php else: ?>
        <div class="alert alert-info text-center" role="alert">
            <i class="fas fa-info-circle me-2"></i>
            No attendance data found for the selected period.
        </div>
        <?php endif; ?>

        <!-- Summary Cards -->
        <?php if (!empty($classStats)): ?>
        <div class="row g-3 mt-4">
            <?php
            $totalDays = array_sum(array_column($classStats, 'total_days'));
            $totalPresent = array_sum(array_column($classStats, 'total_present'));
            $totalAbsent = array_sum(array_column($classStats, 'total_absent'));
            $totalLate = array_sum(array_column($classStats, 'total_late'));
            $totalRecords = $totalPresent + $totalAbsent + $totalLate;
            $overallRate = $totalRecords > 0 ? round((($totalPresent + $totalLate) / $totalRecords) * 100, 1) : 0;
            ?>
            <div class="col-md-3">
                <div class="card bg-primary text-white">
                    <div class="card-body">
                        <h6 class="card-title"><i class="fas fa-chalkboard me-2"></i>Total Classes</h6>
                        <h3 class="mb-0"><?= count($classStats); ?></h3>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card bg-success text-white">
                    <div class="card-body">
                        <h6 class="card-title"><i class="fas fa-check-circle me-2"></i>Total Present</h6>
                        <h3 class="mb-0"><?= $totalPresent; ?></h3>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card bg-danger text-white">
                    <div class="card-body">
                        <h6 class="card-title"><i class="fas fa-times-circle me-2"></i>Total Absent</h6>
                        <h3 class="mb-0"><?= $totalAbsent; ?></h3>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card bg-info text-white">
                    <div class="card-body">
                        <h6 class="card-title"><i class="fas fa-percent me-2"></i>Overall Rate</h6>
                        <h3 class="mb-0"><?= $overallRate; ?>%</h3>
                    </div>
                </div>
            </div>
        </div>
        <?php endif; ?>
    </div>
</div>
</div> <!-- .attendance-page -->
