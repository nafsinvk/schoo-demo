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
    background: linear-gradient(135deg, #4facfe 0%, #00f2fe 100%);
}
.stats-card .stat-value {
    font-size: 2rem;
    font-weight: bold;
}
.stats-card .stat-label {
    font-size: 0.9rem;
    opacity: 0.9;
}
.sub-badge {
    display: inline-block;
    padding: 4px 10px;
    border-radius: 6px;
    font-size: 0.8rem;
    margin: 2px 0;
    border: 1px solid rgba(0,0,0,0.1);
}
.sub-badge-even {
    background-color: #fff3cd;
    color: #856404;
}
.sub-badge-odd {
    background-color: #d1ecf1;
    color: #0c5460;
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
        <div class="col-md-4">
            <div class="stats-card">
                <div class="stat-value"><?= $stats['total_students'] ?? 0; ?></div>
                <div class="stat-label">Students with Overlapping Subscriptions</div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="stats-card stats-card-pink">
                <div class="stat-value"><?= $stats['total_subscriptions'] ?? 0; ?></div>
                <div class="stat-label">Total Active Subscriptions (in overlaps)</div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="stats-card stats-card-blue">
                <div class="stat-value"><?= APP_CURRENCY_SYMBOL . number_format($stats['total_monthly_fee'] ?? 0, 2); ?></div>
                <div class="stat-label">Combined Monthly Fee</div>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center">
            <h5 class="mb-0"><i class="fas fa-clone me-2"></i>Overlapping Subscriptions</h5>
            <a href="/admin/students/pending" class="btn btn-sm btn-outline-secondary">
                <i class="fas fa-arrow-left me-1"></i>Back to Pending
            </a>
        </div>
        <div class="card-body">
            <!-- Filter Form -->
            <form action="/admin/students/overlapping" method="GET" class="row g-3 align-items-end mb-4 pending-filter-form">
                <div class="col-md-4">
                    <label for="search" class="form-label">Search</label>
                    <input type="text" class="form-control" id="search" name="search" 
                           placeholder="Student name, GR number, or phone..." 
                           value="<?= htmlspecialchars($filters['search'] ?? ''); ?>"
                           autocomplete="off">
                    <small class="text-muted">Search by name, GR number, or parent phone</small>
                </div>
                <div class="col-md-3">
                    <label for="classFilter" class="form-label">Filter by Class</label>
                    <select class="form-select" id="classFilter" name="class_id">
                        <option value="">All Classes</option>
                        <?php foreach ($availableClasses as $class): ?>
                            <option value="<?= $class['idClasses']; ?>" 
                                <?= ($filters['class_id'] == $class['idClasses']) ? 'selected' : ''; ?>>
                                <?= htmlspecialchars($class['name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <button type="submit" class="btn btn-primary w-100">
                        <i class="fas fa-search me-1"></i>Search
                    </button>
                </div>
                <div class="col-md-2">
                    <a href="/admin/students/overlapping" class="btn btn-secondary w-100">
                        <i class="fas fa-times me-1"></i>Clear
                    </a>
                </div>
            </form>

            <hr>

            <?php if (empty($students)): ?>
                <div class="alert alert-success text-center">
                    <i class="fas fa-check-circle me-2"></i>No students with overlapping subscriptions found. All clear!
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
                                <th>Active Subscriptions</th>
                                <th class="text-center">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($students as $student): ?>
                                <?php
                                    // Handle multiple phones
                                    $phones = [];
                                    if (!empty($student['parent_phone'])) {
                                        $phones[] = $student['parent_phone'];
                                    }
                                    if (!empty($student['parent_whatsapp']) && $student['parent_whatsapp'] != $student['parent_phone']) {
                                        $phones[] = '<i class="fab fa-whatsapp text-success"></i> ' . htmlspecialchars($student['parent_whatsapp']);
                                    }
                                    $phoneDisplay = !empty($phones) ? implode('<br>', $phones) : 'N/A';
                                ?>
                                <tr>
                                    <td><strong><?= htmlspecialchars($student['gRNumber'] ?? 'N/A'); ?></strong></td>
                                    <td><?= htmlspecialchars($student['student_name'] ?? ''); ?></td>
                                    <td><?= htmlspecialchars($student['class_name'] ?? 'Not Assigned'); ?></td>
                                    <td><?= htmlspecialchars($student['parent_name'] ?? 'N/A'); ?></td>
                                    <td><?= $phoneDisplay; ?></td>
                                    <td>
                                        <?php foreach ($student['subscriptions'] as $idx => $sub): ?>
                                            <?php
                                                $badgeClass = ($idx % 2 === 0) ? 'sub-badge-even' : 'sub-badge-odd';
                                                $start = !empty($sub['commencingDate']) ? date('d M Y', strtotime($sub['commencingDate'])) : '?';
                                                $end = !empty($sub['endDate']) ? date('d M Y', strtotime($sub['endDate'])) : 'Ongoing';
                                            ?>
                                            <div class="sub-badge <?= $badgeClass; ?>">
                                                <strong><?= htmlspecialchars($sub['name']); ?></strong>
                                                &mdash; <?= APP_CURRENCY_SYMBOL . number_format($sub['fee'], 3); ?>/mo
                                                <br>
                                                <small><?= $start; ?> &rarr; <?= $end; ?></small>
                                            </div>
                                        <?php endforeach; ?>
                                    </td>
                                    <td class="text-center">
                                        <a href="/admin/fees/student/<?= $student['idStudent']; ?>" 
                                           class="btn btn-sm btn-primary" title="View & manage student fees">
                                            <i class="fas fa-eye me-1"></i>View
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <!-- Pagination Controls -->
                <div class="mt-4">
                    <?= $paginator ? $paginator->renderControls($filters) : ''; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div> <!-- .pending-fees-page -->
</div>
