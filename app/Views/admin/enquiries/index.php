<?php
// app/Views/admin/enquiries/index.php
$statusLabels = ['new' => 'New', 'in_progress' => 'In Progress', 'closed' => 'Closed'];
$statusBadge  = ['new' => 'primary', 'in_progress' => 'warning text-dark', 'closed' => 'success'];
?>

<div class="container-fluid py-4">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h4 class="mb-0"><i class="fas fa-envelope-open-text me-2"></i>Enquiries</h4>
    </div>

    <?php if (!empty($flash_success)): ?>
        <div class="alert alert-success alert-dismissible fade show"><?= htmlspecialchars($flash_success) ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
    <?php endif; ?>
    <?php if (!empty($flash_error)): ?>
        <div class="alert alert-danger alert-dismissible fade show"><?= htmlspecialchars($flash_error) ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
    <?php endif; ?>

    <!-- Summary counts -->
    <div class="row g-3 mb-4">
        <?php foreach ([
            'new'         => ['label'=>'New',         'icon'=>'envelope',     'accent'=>'accent-primary'],
            'in_progress' => ['label'=>'In Progress',  'icon'=>'clock',        'accent'=>'accent-warning'],
            'closed'      => ['label'=>'Closed',        'icon'=>'check-circle', 'accent'=>'accent-success'],
        ] as $s => $meta): ?>
        <div class="col-6 col-md-3">
            <a href="/admin/enquiries?status=<?= $s ?>" class="admin-stat-card <?= $meta['accent'] ?> h-100">
                <div class="d-flex align-items-center gap-3">
                    <div class="stat-icon">
                        <i class="fas fa-<?= $meta['icon'] ?>"></i>
                    </div>
                    <div>
                        <div class="stat-count"><?= $counts[$s] ?? 0 ?></div>
                        <div class="stat-label"><?= $meta['label'] ?></div>
                    </div>
                </div>
            </a>
        </div>
        <?php endforeach; ?>
        <div class="col-6 col-md-3">
            <a href="/admin/enquiries" class="admin-stat-card accent-muted h-100">
                <div class="d-flex align-items-center gap-3">
                    <div class="stat-icon"><i class="fas fa-list"></i></div>
                    <div>
                        <div class="stat-count"><?= array_sum($counts) ?></div>
                        <div class="stat-label">All</div>
                    </div>
                </div>
            </a>
        </div>
    </div>

    <!-- Filter bar -->
    <form method="GET" action="/admin/enquiries" class="admin-filter-bar">
        <label>Status</label>
        <select name="status" class="form-select w-auto">
            <option value="">All</option>
            <?php foreach ($statusLabels as $val => $lbl): ?>
                <option value="<?= $val ?>" <?= $filter_status === $val ? 'selected' : '' ?>><?= $lbl ?></option>
            <?php endforeach; ?>
        </select>
        <button class="btn btn-primary" type="submit"><i class="fas fa-filter"></i> Filter</button>
        <?php if ($filter_status): ?>
            <a href="/admin/enquiries" class="btn btn-outline-secondary"><i class="fas fa-times"></i> Clear</a>
        <?php endif; ?>
    </form>

    <!-- Table -->
    <div class="card shadow-sm">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>#</th>
                            <th>Name</th>
                            <th>Phone</th>
                            <th>Email</th>
                            <th>Source</th>
                            <th>Status</th>
                            <th>Received</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($enquiries)): ?>
                            <tr><td colspan="8" class="text-center text-muted py-4">No enquiries found.</td></tr>
                        <?php else: ?>
                            <?php foreach ($enquiries as $enq): ?>
                            <tr>
                                <td><?= $enq['id'] ?></td>
                                <td><?= htmlspecialchars($enq['name']) ?></td>
                                <td><?= htmlspecialchars($enq['phone']) ?></td>
                                <td><?= htmlspecialchars($enq['email'] ?? '—') ?></td>
                                <td><span class="badge bg-secondary"><?= htmlspecialchars($enq['source']) ?></span></td>
                                <td><span class="badge bg-<?= $statusBadge[$enq['status']] ?? 'secondary' ?>"><?= $statusLabels[$enq['status']] ?? $enq['status'] ?></span></td>
                                <td class="text-nowrap small text-muted"><?= date('d M Y H:i', strtotime($enq['created_at'])) ?></td>
                                <td>
                                    <a href="/admin/enquiries/<?= $enq['id'] ?>" class="btn btn-sm btn-outline-primary">View</a>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Pagination -->
    <?php if ($total_pages > 1): ?>
    <nav class="mt-3">
        <ul class="pagination pagination-sm">
            <?php for ($p = 1; $p <= $total_pages; $p++): ?>
                <li class="page-item <?= $p === $current_page ? 'active' : '' ?>">
                    <a class="page-link" href="?page=<?= $p ?><?= $filter_status ? '&status=' . urlencode($filter_status) : '' ?>"><?= $p ?></a>
                </li>
            <?php endfor; ?>
        </ul>
    </nav>
    <?php endif; ?>
</div>
