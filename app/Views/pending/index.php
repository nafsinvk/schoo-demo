<style>
.stats-card {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: white;
    border-radius: 10px;
    padding: 20px;
    margin-bottom: 20px;
}
.stats-card-pink {
    background: linear-gradient(135deg, #f093fb 0%, #f5576c 100%);
}
.stats-card-blue {
    /* Fixed: was #4facfe → #00f2fe (near-white cyan) which made white text invisible */
    background: linear-gradient(135deg, #1e6ef0 0%, #0ab4e8 100%);
}
.stats-card-yellow {
    /* Fixed: was #fa709a → #fee140 (light yellow) which made white text invisible */
    background: linear-gradient(135deg, #f76c6c 0%, #f9832c 100%);
}
.stats-card .stat-value {
    font-size: 1.5rem;
    font-weight: bold;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
    text-shadow: 0 1px 4px rgba(0,0,0,0.35);
}
.stats-card .stat-label {
    font-size: 0.9rem;
    /* Removed opacity:0.9 — keep label fully white for legibility */
    text-shadow: 0 1px 3px rgba(0,0,0,0.3);
}
.critical-badge {
    background-color: #dc3545;
    color: white;
    padding: 2px 8px;
    border-radius: 12px;
    font-size: 0.75rem;
}
</style>

<div class="pending-fees-page">
<div class="container-fluid pending-dashboard">
    <?php if (!empty($error)): ?>
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            <?= htmlspecialchars($error); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <?php if (!empty($message)): ?>
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <?= htmlspecialchars($message); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <!-- Dashboard Stats -->
    <div class="row mb-4">
        <div class="col-md-3">
            <div class="stats-card">
                <div class="stat-value"><?= $stats['total_students'] ?? 0; ?></div>
                <div class="stat-label">Students with Pending</div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="stats-card stats-card-pink">
                <div class="stat-value"><?= APP_CURRENCY_SYMBOL . number_format($stats['total_pending_amount'] ?? 0, 2); ?></div>
                <div class="stat-label">Total Pending Amount</div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="stats-card stats-card-blue">
                <div class="stat-value"><?= $stats['total_pending_months'] ?? 0; ?></div>
                <div class="stat-label">Total Pending Months</div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="stats-card stats-card-yellow">
                <div class="stat-value"><?= $stats['critical_students'] ?? 0; ?></div>
                <div class="stat-label">Critical (≥3 months)</div>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h5 class="mb-0"><i class="fas fa-users me-2"></i>Pending Fees Dashboard</h5>
        </div>
        <div class="card-body">
            <!-- Filter Form -->
            <form action="/admin/students/pending" method="GET" class="filter-bar">
                <div class="filter-field filter-field--wide">
                    <label for="search" class="form-label">Search</label>
                    <input type="text" class="form-control mb-0" id="search" name="search"
                           placeholder="Name, GR or phone"
                           value="<?= htmlspecialchars($filters['search'] ?? ''); ?>"
                           autocomplete="off">
                </div>
                <div class="filter-field">
                    <label for="classFilter" class="form-label">Filter by Class</label>
                    <select class="form-select mb-0" id="classFilter" name="class_id">
                        <option value="">All Classes</option>
                        <?php foreach ($availableClasses as $class): ?>
                            <option value="<?= $class['idClasses']; ?>"
                                <?= ($filters['class_id'] == $class['idClasses']) ? 'selected' : ''; ?>>
                                <?= htmlspecialchars($class['name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="filter-field filter-field--wide">
                    <label for="statusFilter" class="form-label">Enrolment</label>
                    <?php $st = $filters['student_status'] ?? ''; ?>
                    <select class="form-select mb-0" id="statusFilter" name="status">
                        <option value="">Anyone</option>
                        <option value="active"     <?= $st === 'active' ? 'selected' : ''; ?>>Enrolled</option>
                        <option value="expired"    <?= $st === 'expired' ? 'selected' : ''; ?>>Ended</option>
                        <option value="terminated" <?= $st === 'terminated' ? 'selected' : ''; ?>>Withdrawn</option>
                    </select>
                </div>
                <div class="filter-field">
                    <label for="delivery" class="form-label">Teaching</label>
                    <?php $dl = $filters['delivery'] ?? 'offline'; ?>
                    <select class="form-select mb-0" id="delivery" name="delivery">
                        <option value="offline" <?= $dl === 'offline' ? 'selected' : ''; ?>>Offline</option>
                        <option value="online"  <?= $dl === 'online'  ? 'selected' : ''; ?>>Online</option>
                        <option value="both"    <?= $dl === 'both'    ? 'selected' : ''; ?>>Both</option>
                    </select>
                </div>
                <div class="filter-field filter-field--wide">
                    <label for="badDebt" class="form-label">Bad debt</label>
                    <?php $bd = $filters['bad_debt'] ?? 'exclude'; ?>
                    <select class="form-select mb-0" id="badDebt" name="bad_debt">
                        <option value="exclude" <?= $bd === 'exclude' ? 'selected' : ''; ?>>Excluded</option>
                        <option value="only"    <?= $bd === 'only'    ? 'selected' : ''; ?>>Bad debt only</option>
                        <option value="all"     <?= $bd === 'all'     ? 'selected' : ''; ?>>All, including bad debt</option>
                    </select>
                </div>
                <div class="filter-field">
                    <label for="periodFrom" class="form-label">Months from</label>
                    <input type="month" class="form-control mb-0" id="periodFrom" name="period_from"
                           value="<?= htmlspecialchars(substr((string)($filters['period_from'] ?? ''), 0, 7)); ?>">
                </div>
                <div class="filter-field">
                    <label for="periodTo" class="form-label">Months to</label>
                    <input type="month" class="form-control mb-0" id="periodTo" name="period_to"
                           value="<?= htmlspecialchars(substr((string)($filters['period_to'] ?? ''), 0, 7)); ?>">
                </div>
                
                <div class="filter-actions">
                    <button type="submit" class="btn btn-primary filter-btn-align">
                        <i class="fas fa-search me-1"></i>Search
                    </button>
                    <?php
                        // Same query string as the page, minus paging: the file is the
                        // whole filtered result, not the page being looked at.
                        $exportQuery = $_GET;
                        unset($exportQuery['page']);
                    ?>
                    <a href="/admin/students/pending/export?<?= htmlspecialchars(http_build_query($exportQuery)) ?>"
                       class="btn btn-success filter-btn-align"
                       title="Download every student matching these filters, across all pages">
                        <i class="fas fa-file-excel me-1"></i>Excel
                    </a>
                    <a href="/admin/students/pending" class="btn btn-secondary filter-btn-align">
                        <i class="fas fa-times me-1"></i>Clear
                    </a>
                </div>
            </form>
            <div class="small text-muted mt-2 mb-3"><i class="fas fa-circle-info me-1"></i>
                        Showing <strong>offline</strong> teaching by default; students with no class
                        assigned are counted as offline so nobody drops off the chase list.
                        The Excel download covers every page of the current filter.<br>
                        Showing the last 12 months by default. Pick your own range, or clear both
                        months to see every outstanding fee &mdash; the totals above follow the
                        same range.</div>

            <hr>    
            
            <?php if (empty($pendingStudents)): ?>
                <div class="alert alert-info text-center">
                    <i class="fas fa-info-circle me-2"></i>No students with pending fees found for the selected criteria.
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover align-middle">
                        <thead class="table-light">
                            <tr>
                                <th>GR #</th>
                                <th>Student Name</th>
                                <th>Class</th>
                                <th>Parent Name</th>
                                <th>Parent Phone</th>
                                <th>Subscription</th>
                                <th>Period</th>
                                <th class="text-end">Pending Amount</th>
                                <th>Pending Months</th>
                                <th class="text-center">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($pendingStudents as $student): ?>
                                <?php
                                    $rowClass = '';
                                    if ($student['pending_months_count'] >= 3) {
                                        $rowClass = 'table-danger';
                                    } elseif ($student['pending_months_count'] >= 2) {
                                        $rowClass = 'table-warning';
                                    }
                                    
                                    // Format subscription period
                                    $subPeriod = '';
                                    if (!empty($student['subscription_start'])) {
                                        $subPeriod = date('M Y', strtotime($student['subscription_start']));
                                        if (!empty($student['subscription_end'])) {
                                            $subPeriod .= ' - ' . date('M Y', strtotime($student['subscription_end']));
                                        } else {
                                            $subPeriod .= ' - Present';
                                        }
                                    }
                                    
                                    // Handle multiple phones
                                    $phones = [];
                                    if (!empty($student['parent_phone'])) {
                                        $phones[] = $student['parent_phone'];
                                    }
                                    if (!empty($student['parent_whatsapp']) && $student['parent_whatsapp'] != $student['parent_phone']) {
                                        $phones[] = '<i class="fab fa-whatsapp text-success"></i> ' . $student['parent_whatsapp'];
                                    }
                                    $phoneDisplay = !empty($phones) ? implode('<br>', $phones) : 'N/A';
                                ?>
                                <tr class="<?= $rowClass; ?>">
                                    <td><strong><?= htmlspecialchars($student['gRNumber'] ?? 'N/A'); ?></strong></td>
                                    <td>
                                        <?= htmlspecialchars($student['student_name'] ?? ''); ?>
                                        <?php
                                            $st = $student['student_status'] ?? 'active';
                                            $stLabel = ['active' => 'Enrolled', 'expired' => 'Ended', 'terminated' => 'Withdrawn'][$st] ?? $st;
                                            $stClass = ['active' => 'bg-success', 'expired' => 'bg-secondary', 'terminated' => 'bg-dark'][$st] ?? 'bg-secondary';
                                        ?>
                                        <br><span class="badge <?= $stClass; ?>"><?= htmlspecialchars($stLabel); ?></span>
                                        <?php if (($student['active_sub_count'] ?? 1) > 1): ?>
                                            <span class="badge bg-warning text-dark" title="This student has more than one subscription on record">
                                                <i class="fas fa-exclamation-triangle"></i> <?= $student['active_sub_count'] ?> subs
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                    <td><?= htmlspecialchars($student['class_name'] ?? 'Not Assigned'); ?></td>
                                    <td><?= htmlspecialchars($student['parent_name'] ?? 'N/A'); ?></td>
                                    <td><?= $phoneDisplay; ?></td>
                                    <td><?= htmlspecialchars($student['subscription_name'] ?? 'N/A'); ?></td>
                                    <td><small><?= $subPeriod; ?></small></td>
                                    <td class="text-end">
                                        <?php $miscDue = (float)($student['misc_pending_amount'] ?? 0); ?>
                                        <strong class="text-danger">
                                            <?= APP_CURRENCY_SYMBOL . number_format((float)$student['total_pending_amount'] + $miscDue, 2); ?>
                                        </strong>
                                        <?php if ($miscDue > 0): ?>
                                            <div class="small text-muted">
                                                <?= APP_CURRENCY_SYMBOL . number_format((float)$student['total_pending_amount'], 2); ?> fees
                                                + <?= APP_CURRENCY_SYMBOL . number_format($miscDue, 2); ?> other charges
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($student['pending_months_count'] >= 3): ?>
                                            <span class="critical-badge">
                                                <?= $student['pending_months_count']; ?> months
                                            </span>
                                        <?php else: ?>
                                            <?= $student['pending_months_count']; ?> months
                                        <?php endif; ?>
                                        <br><small class="text-muted"><?= htmlspecialchars($student['pending_months_list']); ?></small>
                                    </td>
                                    <td class="text-center">
                                        <?php if (!empty($isSuperAdmin)): ?>
                                        <a href="/admin/bad-debt/student/<?= $student['idStudent']; ?>"
                                           class="btn btn-sm btn-outline-danger mb-1" title="Write off as bad debt">
                                            <i class="fas fa-file-invoice-dollar"></i>
                                        </a>
                                        <?php endif; ?>
                                        <a href="/admin/students/pending/detail/<?= $student['idStudent']; ?>" 
                                           class="btn btn-sm btn-primary">
                                            <i class="fas fa-eye me-1"></i>Details
                                        </a>
                                        <?php if (($student['active_sub_count'] ?? 1) > 1): ?>
                                            <a href="/admin/students/active?end_date=multiple_subs&search=<?= urlencode($student['gRNumber'] ?? '') ?>" 
                                               class="btn btn-sm btn-outline-warning mt-1" title="Manage Subscriptions">
                                                <i class="fas fa-edit"></i>
                                            </a>
                                        <?php endif; ?>
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <!-- Pagination Controls -->
                <div class="mt-4">
                    <?php
                        // Page links must speak the request's vocabulary, not the service's:
                        // student_status is read from `status`. Every period key is emitted even
                        // when empty, so a deliberately cleared range survives paging instead of
                        // reverting to the twelve-month default.
                        $pageParams = [
                            'search'      => $filters['search'] ?? '',
                            'class_id'    => $filters['class_id'] ?? '',
                            'status'      => $filters['student_status'] ?? '',
                            'bad_debt'    => $filters['bad_debt'] ?? 'exclude',
                            'period_from' => substr((string)($filters['period_from'] ?? ''), 0, 7),
                            'period_to'   => substr((string)($filters['period_to'] ?? ''), 0, 7),
                        ];
                    ?>
                    <?= $paginator ? $paginator->renderControls($pageParams) : ''; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div> <!-- .pending-fees-page -->
</div>