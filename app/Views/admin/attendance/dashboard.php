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

        <?php /* The question asked first thing every morning: did anyone not take a
                 register yesterday? Judged against the batch rather than the configured
                 timetable, because on this data the two do not agree. */ ?>
        <?php if (!empty($missed['date'])): ?>
            <?php $missedCount = count($missed['missed']); ?>
            <div class="alert <?= $missedCount ? 'alert-warning' : 'alert-success'; ?> d-flex flex-wrap align-items-center gap-3">
                <div class="flex-grow-1">
                    <i class="fas <?= $missedCount ? 'fa-triangle-exclamation' : 'fa-circle-check'; ?> me-2"></i>
                    <?php if ($missedCount): ?>
                        <strong><?= $missedCount; ?> register<?= $missedCount === 1 ? '' : 's'; ?> not taken</strong>
                    <?php else: ?>
                        <strong>Every register was taken</strong>
                    <?php endif; ?>
                    on <?= htmlspecialchars(date('D j M Y', strtotime($missed['date']))); ?>
                    <span class="text-muted">&mdash; last day the school ran<?php if (!empty($missed['batches'])): ?>, <?= htmlspecialchars(implode(' and ', $missed['batches'])); ?><?php endif; ?></span>
                    <?php if ($missedCount): ?>
                        <div class="small mt-2">
                            <?php foreach ($missed['missed'] as $i => $m): ?>
                                <a href="/admin/attendance/class/<?= (int) $m['class_id']; ?>" class="text-decoration-none"><?= htmlspecialchars($m['class_name']); ?></a><?= $i < $missedCount - 1 ? ' &middot; ' : ''; ?>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
                <?php if ($missedCount): ?>
                    <a class="btn btn-sm <?= !empty($onlyGaps) ? 'btn-secondary' : 'btn-outline-dark'; ?>"
                       href="/admin/attendance?<?= htmlspecialchars(http_build_query(array_filter([
                           'start_date' => $startDate, 'end_date' => $endDate,
                           'course_id'  => $courseId, 'q' => $search,
                           'gaps'       => !empty($onlyGaps) ? null : '1',
                       ], static fn($v) => $v !== null && $v !== ''))); ?>">
                        <?= !empty($onlyGaps) ? 'Show all classes' : 'Show only these'; ?>
                    </a>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <!-- Date Range Filter -->
        <div class="attendance-filter-section mb-4">
            <!--
                The .filter-bar convention every other admin filter uses (see
                attendance/follow-up, cash report, reconciliation). The Bootstrap grid this
                replaced put the buttons in bottom-aligned columns, which lines up the COLUMN
                bottoms — but .form-control carries a 15px bottom margin, so the buttons sat
                15px below the fields, and at 44-46px tall they were shorter than the 50px
                inputs besides. Both are already solved for .filter-bar in style.css.
            -->
            <form action="/admin/attendance" method="GET" class="filter-bar">
                <div class="filter-field">
                    <label for="start_date" class="form-label">
                        <i class="fas fa-calendar-alt me-2"></i>Start Date
                    </label>
                    <input type="date" class="form-control mb-0" id="start_date" name="start_date" value="<?= htmlspecialchars($startDate); ?>" required>
                </div>
                <div class="filter-field">
                    <label for="end_date" class="form-label">
                        <i class="fas fa-calendar-alt me-2"></i>End Date
                    </label>
                    <input type="date" class="form-control mb-0" id="end_date" name="end_date" value="<?= htmlspecialchars($endDate); ?>" required>
                </div>
                <div class="filter-field">
                    <label for="course_id" class="form-label">
                        <i class="fas fa-layer-group me-2"></i>Batch
                    </label>
                    <select class="form-select mb-0" id="course_id" name="course_id">
                        <option value="">All batches</option>
                        <?php foreach ($batches as $b): ?>
                            <option value="<?= (int) $b['idCourse']; ?>" <?= (int) $b['idCourse'] === (int) $courseId ? 'selected' : ''; ?>>
                                <?= htmlspecialchars($b['name']); ?> (<?= (int) $b['class_count']; ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="filter-field filter-field--wide">
                    <label for="q" class="form-label">
                        <i class="fas fa-magnifying-glass me-2"></i>Class
                    </label>
                    <input type="text" class="form-control mb-0" id="q" name="q"
                           value="<?= htmlspecialchars($search); ?>"
                           placeholder="Search by class name, e.g. 3RD GRADE or Evening">
                </div>
                <?php if (!empty($onlyGaps)): ?><input type="hidden" name="gaps" value="1"><?php endif; ?>
                <div class="filter-actions">
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-filter me-2"></i>Apply Filter
                    </button>
                    <a href="/admin/attendance" class="btn btn-outline-secondary">
                        <i class="fas fa-times me-2"></i>Clear
                    </a>
                </div>
            </form>
        </div>

        <!-- Class Statistics Table -->
        <?php if (!empty($classStats)): ?>
        <div class="table-responsive">
            <table class="table table-hover align-middle">
                <thead class="table-light">
                    <tr>
                        <th><i class="fas fa-chalkboard me-2"></i>Class</th>
                        <th><i class="fas fa-layer-group me-2"></i>Batch</th>
                        <th><i class="fas fa-clock-rotate-left me-2"></i>Register last taken</th>
                        <th class="text-center"><i class="fas fa-calendar-day me-2"></i>Days</th>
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
                        <td class="text-muted small"><?= htmlspecialchars((string) ($stat['batch_name'] ?? '—')); ?></td>
                        <td>
                            <?php if (!empty($stat['last_marked_date'])): ?>
                                <?= htmlspecialchars(date('D j M Y', strtotime($stat['last_marked_date']))); ?>
                                <?php $days = $stat['days_since_marked']; ?>
                                <?php if ($days !== null && $days > 0): ?>
                                    <span class="badge <?= $days > 7 ? 'bg-danger' : ($days > 2 ? 'bg-warning text-dark' : 'bg-secondary'); ?> ms-1"><?= (int) $days; ?>d ago</span>
                                <?php elseif ($days === 0): ?>
                                    <span class="badge bg-success ms-1">today</span>
                                <?php endif; ?>
                                <?php if (!empty($stat['started_at'])): ?>
                                    <?php /* Stored UTC, shown in the school's local time. The first row written is the
                                             moment the teacher saved the register. */ ?>
                                    <div class="small text-muted">
                                        started <?= htmlspecialchars(date('H:i', strtotime($stat['started_at']))); ?>
                                        <?php if (!empty($stat['marked_by'])): ?>&middot; <?= htmlspecialchars($stat['marked_by']); ?><?php endif; ?>
                                    </div>
                                <?php endif; ?>
                            <?php else: ?>
                                <span class="text-muted">never</span>
                            <?php endif; ?>
                        </td>
                        <td class="text-center"><?= $stat['total_days'] ?? 0; ?></td>
                        <td class="text-center">
                            <span class="badge bg-success">
                                <?= $stat['total_present'] ?? 0; ?>
                                <?php if (!empty($stat['attendance_rate'])): ?>
                                    (<?= $stat['attendance_rate']; ?>%)
                                <?php endif; ?>
                            </span>
                        </td>
                        <td class="text-center">
                            <span class="badge bg-danger">
                                <?= $stat['total_absent'] ?? 0; ?>
                                <?php if (!empty($stat['absent_rate'])): ?>
                                    (<?= $stat['absent_rate']; ?>%)
                                <?php endif; ?>
                            </span>
                        </td>
                        <td class="text-center">
                            <span class="badge bg-warning text-dark">
                                <?= $stat['total_late'] ?? 0; ?>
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

        <!-- Insight panel: the things a table of percentages cannot show. -->
        <?php
        $hasInsights = !empty($stale) || !empty($neverMarked) || !empty($backdated['count'])
            || !empty($outliers['rows']) || !empty($punctuality);
        ?>
        <?php if ($hasInsights): ?>
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mt-4 mb-3">
            <h5 class="mb-0"><i class="fas fa-lightbulb me-2 text-warning"></i>Insights</h5>
            <?php /* The sheet is built from the same filters as the screen, so what is
                     downloaded matches what is being looked at. */ ?>
            <a class="btn btn-outline-secondary btn-sm"
               href="/admin/attendance/insights.pdf<?= ($qs = http_build_query(array_filter([
                   'start_date' => $startDate,
                   'end_date'   => $endDate,
                   'course_id'  => $courseId,
                   'q'          => $search,
               ], static fn($v) => $v !== null && $v !== ''))) ? '?' . htmlspecialchars($qs) : ''; ?>">
                <i class="fas fa-file-pdf me-2"></i>Download as PDF
            </a>
        </div>
        <div class="row g-3">

            <?php if (!empty($stale)): ?>
            <div class="col-lg-6">
                <div class="card h-100 border-warning">
                    <div class="card-header">
                        <strong><i class="fas fa-clock-rotate-left me-2"></i>Gone quiet</strong>
                        <span class="badge bg-warning text-dark ms-2"><?= count($stale); ?></span>
                    </div>
                    <div class="card-body p-0">
                        <p class="small text-muted mb-0 px-3 pt-3">Their batch has met since, but these registers were not taken.</p>
                        <table class="table table-sm mb-0">
                            <thead><tr><th>Class</th><th>Batch</th><th class="text-end">Last taken</th></tr></thead>
                            <tbody>
                            <?php foreach (array_slice($stale, 0, 10) as $s): ?>
                                <tr>
                                    <td><a href="/admin/attendance/class/<?= (int) $s['class_id']; ?>"><?= htmlspecialchars($s['class_name']); ?></a></td>
                                    <td class="text-muted small"><?= htmlspecialchars((string) $s['batch_name']); ?></td>
                                    <td class="text-end">
                                        <?= htmlspecialchars(date('j M', strtotime($s['last_marked']))); ?>
                                        <span class="badge bg-secondary ms-1"><?= (int) $s['days_quiet']; ?>d</span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                        <?php if (count($stale) > 10): ?>
                            <div class="p-2 small text-muted">and <?= count($stale) - 10; ?> more</div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <?php endif; ?>

            <?php if (!empty($neverMarked)): ?>
            <div class="col-lg-6">
                <div class="card h-100 border-danger">
                    <div class="card-header">
                        <strong><i class="fas fa-ban me-2"></i>Never marked</strong>
                        <span class="badge bg-danger ms-2"><?= count($neverMarked); ?></span>
                    </div>
                    <div class="card-body">
                        <p class="small text-muted mb-0 px-3 pt-3">Active classes with no register ever taken &mdash; either not running, or nobody has started.</p>
                        <?php foreach ($neverMarked as $n): ?>
                            <a href="/admin/attendance/class/<?= (int) $n['class_id']; ?>" class="badge bg-light text-dark border text-decoration-none me-1 mb-1">
                                <?= htmlspecialchars($n['class_name']); ?>
                                <?php if (!empty($n['batch_name'])): ?><span class="text-muted">&middot; <?= htmlspecialchars($n['batch_name']); ?></span><?php endif; ?>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
            <?php endif; ?>

            <?php if (!empty($outliers['rows'])): ?>
            <div class="col-lg-6">
                <div class="card h-100">
                    <div class="card-header">
                        <strong><i class="fas fa-user-xmark me-2"></i>Absence well above average</strong>
                    </div>
                    <div class="card-body p-0">
                        <p class="small text-muted mb-0 px-3 pt-3">School average this period is <?= htmlspecialchars((string) $outliers['average']); ?>% absent. These sit 10 points or more above it.</p>
                        <table class="table table-sm mb-0">
                            <thead><tr><th>Class</th><th>Batch</th><th class="text-end">Absent</th></tr></thead>
                            <tbody>
                            <?php foreach ($outliers['rows'] as $o): ?>
                                <tr>
                                    <td><a href="/admin/attendance/class/<?= (int) $o['class_id']; ?>"><?= htmlspecialchars($o['class_name']); ?></a></td>
                                    <td class="text-muted small"><?= htmlspecialchars((string) $o['batch_name']); ?></td>
                                    <td class="text-end"><strong class="text-danger"><?= htmlspecialchars((string) $o['absent_rate']); ?>%</strong>
                                        <span class="text-muted small">of <?= (int) $o['records']; ?></span></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            <?php endif; ?>

            <?php if (!empty($punctuality)): ?>
            <div class="col-lg-6">
                <div class="card h-100">
                    <div class="card-header">
                        <strong><i class="fas fa-hourglass-half me-2"></i>When registers get taken</strong>
                    </div>
                    <div class="card-body p-0">
                        <p class="small text-muted mb-0 px-3 pt-3">First entry of the day, same-day registers only.</p>
                        <table class="table table-sm mb-0">
                            <thead><tr><th>Batch</th><th class="text-end">Typical</th><th class="text-end">Earliest</th><th class="text-end">Latest</th><th class="text-end">Registers</th></tr></thead>
                            <tbody>
                            <?php foreach ($punctuality as $p): ?>
                                <tr>
                                    <td><?= htmlspecialchars((string) $p['batch_name']); ?></td>
                                    <td class="text-end"><strong><?= htmlspecialchars($p['typical']); ?></strong></td>
                                    <td class="text-end text-muted"><?= htmlspecialchars($p['earliest']); ?></td>
                                    <td class="text-end text-muted"><?= htmlspecialchars($p['latest']); ?></td>
                                    <td class="text-end"><?= (int) $p['registers']; ?></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            <?php endif; ?>

            <?php if (!empty($backdated['count'])): ?>
            <div class="col-lg-6">
                <div class="card h-100">
                    <div class="card-header">
                        <strong><i class="fas fa-calendar-plus me-2"></i>Filled in later</strong>
                        <span class="badge bg-secondary ms-2"><?= (int) $backdated['count']; ?></span>
                    </div>
                    <div class="card-body p-0">
                        <p class="small text-muted mb-0 px-3 pt-3">Registers written on a later day than the one they record.</p>
                        <table class="table table-sm mb-0">
                            <thead><tr><th>Class</th><th>For</th><th class="text-end">Days later</th></tr></thead>
                            <tbody>
                            <?php foreach (array_slice($backdated['rows'], 0, 10) as $b): ?>
                                <tr>
                                    <td><?= htmlspecialchars($b['class_name']); ?>
                                        <span class="text-muted small d-block"><?= htmlspecialchars((string) $b['batch_name']); ?></span></td>
                                    <td><?= htmlspecialchars(date('j M', strtotime($b['attendance_date']))); ?></td>
                                    <td class="text-end"><span class="badge bg-light text-dark border"><?= (int) $b['days_late']; ?></span></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                        <?php if ((int) $backdated['count'] > 10): ?>
                            <div class="p-2 small text-muted">Showing the 10 latest of <?= (int) $backdated['count']; ?>.</div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <?php endif; ?>

        </div>
        <?php endif; ?>
    </div>
</div>
</div> <!-- .attendance-page -->
