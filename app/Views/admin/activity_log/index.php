<?php
/**
 * Activity Log — super-admin view.
 * Variables injected by ActivityLogController::index():
 *   $logs        array        Paginated log rows
 *   $actors      array        Distinct actor usernames for datalist
 *   $filters     array        Current filter values (actor_username, module, action, date_from, date_to)
 *   $currentPage int
 *   $totalPages  int
 *   $totalRows   int
 *   $perPage     int
 *   $error       string|null
 *   $success     string|null
 */

$e = fn(string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');

// ── Label maps ────────────────────────────────────────────────────────────────
$moduleLabels = [
    ''            => 'All Modules',
    'auth'        => 'Authentication',
    'admin_users' => 'Admin Users',
];
$actionLabels = [
    ''                  => 'All Actions',
    'login'             => 'Login',
    'logout'            => 'Logout',
    'failed_login'      => 'Failed Login',
    'create_admin'      => 'Create Admin',
    'enable_admin'      => 'Enable Admin',
    'disable_admin'     => 'Disable Admin',
    'enable_teacher'    => 'Enable Teacher',
    'disable_teacher'   => 'Disable Teacher',
    'promote_to_admin'  => 'Promote to Admin',
    'grant_super_admin'       => 'Grant Super Admin',
    'revoke_super_admin'      => 'Revoke Super Admin',
    'create_subscription'     => 'Create Subscription',
    'edit_subscription'       => 'Edit Subscription',
    'deactivate_subscription' => 'Deactivate Subscription',
    'reactivate_subscription' => 'Reactivate Subscription',
];

// ── Badge classes (Bootstrap) ─────────────────────────────────────────────────
$roleBadge = [
    'super_admin' => 'bg-danger',
    'admin'       => 'bg-primary',
    'teacher'     => 'bg-info text-dark',
];
$actionBadge = [
    'login'             => 'bg-success',
    'logout'            => 'bg-secondary',
    'failed_login'      => 'bg-danger',
    'create_admin'      => 'bg-primary',
    'enable_admin'      => 'bg-success',
    'disable_admin'     => 'bg-warning text-dark',
    'enable_teacher'    => 'bg-success',
    'disable_teacher'   => 'bg-warning text-dark',
    'promote_to_admin'  => 'bg-info text-dark',
    'grant_super_admin'       => 'bg-danger',
    'revoke_super_admin'      => 'bg-secondary',
    'create_subscription'     => 'bg-success',
    'edit_subscription'       => 'bg-primary',
    'deactivate_subscription' => 'bg-warning text-dark',
    'reactivate_subscription' => 'bg-success',
];

// Build query-string for pagination links (preserves active filters)
function pagLink(array $filters, int $page): string {
    $q = array_filter($filters, fn($v) => $v !== '');
    $q['page'] = $page;
    return '/admin/activity-log?' . http_build_query($q);
}
?>

<div class="container-fluid">

    <!-- ── Page header ──────────────────────────────────────────────────────── -->
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h3><i class="fas fa-clipboard-list me-2 text-primary"></i>Activity Log</h3>
        <span class="text-muted small">
            <?= number_format($totalRows) ?> event<?= $totalRows !== 1 ? 's' : '' ?> &mdash; last 6 months retained
        </span>
    </div>

    <!-- ── Flash messages ───────────────────────────────────────────────────── -->
    <?php if ($success): ?>
        <div class="alert alert-success alert-dismissible fade show">
            <i class="fas fa-check-circle me-1"></i><?= $e($success) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>
    <?php if ($error): ?>
        <div class="alert alert-danger alert-dismissible fade show">
            <i class="fas fa-exclamation-triangle me-1"></i><?= $e($error) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <!-- ── Filter card ───────────────────────────────────────────────────────── -->
    <div class="card shadow-sm mb-4">
        <div class="card-header bg-white">
            <h6 class="mb-0"><i class="fas fa-filter me-2 text-secondary"></i>Filter</h6>
        </div>
        <div class="card-body">
            <form method="GET" action="/admin/activity-log">
                <div class="row g-3 align-items-end">

                    <!-- User -->
                    <div class="col-12 col-sm-6 col-lg-3">
                        <label class="form-label form-label-sm fw-semibold" for="filter-actor">User</label>
                        <input id="filter-actor"
                               type="text"
                               name="actor_username"
                               list="actor-list"
                               value="<?= $e($filters['actor_username']) ?>"
                               placeholder="Any user…"
                               class="form-control form-control-sm">
                        <datalist id="actor-list">
                            <?php foreach ($actors as $actor): ?>
                            <option value="<?= $e($actor) ?>">
                            <?php endforeach; ?>
                        </datalist>
                    </div>

                    <!-- Module -->
                    <div class="col-12 col-sm-6 col-lg-2">
                        <label class="form-label form-label-sm fw-semibold" for="filter-module">Module</label>
                        <select id="filter-module" name="module" class="form-select form-select-sm">
                            <?php foreach ($moduleLabels as $val => $label): ?>
                            <option value="<?= $e($val) ?>" <?= $filters['module'] === $val ? 'selected' : '' ?>>
                                <?= $e($label) ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <!-- Action -->
                    <div class="col-12 col-sm-6 col-lg-2">
                        <label class="form-label form-label-sm fw-semibold" for="filter-action">Action</label>
                        <select id="filter-action" name="action" class="form-select form-select-sm">
                            <?php foreach ($actionLabels as $val => $label): ?>
                            <option value="<?= $e($val) ?>" <?= $filters['action'] === $val ? 'selected' : '' ?>>
                                <?= $e($label) ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <!-- Date from -->
                    <div class="col-12 col-sm-6 col-lg-2">
                        <label class="form-label form-label-sm fw-semibold" for="filter-from">From</label>
                        <input id="filter-from"
                               type="date"
                               name="date_from"
                               value="<?= $e($filters['date_from']) ?>"
                               class="form-control form-control-sm">
                    </div>

                    <!-- Date to -->
                    <div class="col-12 col-sm-6 col-lg-2">
                        <label class="form-label form-label-sm fw-semibold" for="filter-to">To</label>
                        <input id="filter-to"
                               type="date"
                               name="date_to"
                               value="<?= $e($filters['date_to']) ?>"
                               class="form-control form-control-sm">
                    </div>

                    <!-- Buttons -->
                    <div class="col-12 col-lg-1 d-flex gap-2">
                        <button type="submit" class="btn btn-primary btn-sm">
                            <i class="fas fa-search me-1"></i>Filter
                        </button>
                        <a href="/admin/activity-log" class="btn btn-outline-secondary btn-sm" title="Reset filters">
                            <i class="fas fa-times"></i>
                        </a>
                    </div>

                </div>
            </form>
        </div>
    </div>

    <!-- ── Results card ──────────────────────────────────────────────────────── -->
    <div class="card shadow-sm">
        <div class="card-header bg-white d-flex justify-content-between align-items-center">
            <h5 class="mb-0">
                <i class="fas fa-list me-2"></i>Log Entries
                <span class="badge bg-secondary ms-2"><?= number_format($totalRows) ?></span>
            </h5>
            <?php if ($totalPages > 1): ?>
            <small class="text-muted">Page <?= $currentPage ?> of <?= $totalPages ?></small>
            <?php endif; ?>
        </div>

        <div class="card-body p-0">
            <?php if (empty($logs)): ?>
                <div class="alert alert-info m-3">
                    <i class="fas fa-info-circle me-1"></i>No log entries match the current filters.
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th style="white-space:nowrap">Date / Time</th>
                                <th>User</th>
                                <th>Role</th>
                                <th>Module</th>
                                <th>Action</th>
                                <th>Description</th>
                                <th style="white-space:nowrap">IP Address</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($logs as $row): ?>
                            <?php
                                $actionCls = $actionBadge[$row['action']]   ?? 'bg-secondary';
                                $roleCls   = $roleBadge[$row['actor_role']] ?? 'bg-secondary';
                                $actionLbl = $actionLabels[$row['action']]  ?? $row['action'];
                                $moduleLbl = $moduleLabels[$row['module']]  ?? $row['module'];
                            ?>
                            <tr>
                                <td style="white-space:nowrap">
                                    <small class="text-muted font-monospace">
                                        <?= $e($row['created_at']) ?>
                                    </small>
                                </td>
                                <td>
                                    <code><?= $e($row['actor_username']) ?></code>
                                </td>
                                <td>
                                    <span class="badge <?= $roleCls ?>">
                                        <?php if ($row['actor_role'] === 'super_admin'): ?>
                                            <i class="fas fa-shield-alt me-1"></i>
                                        <?php elseif ($row['actor_role'] === 'teacher'): ?>
                                            <i class="fas fa-chalkboard-teacher me-1"></i>
                                        <?php else: ?>
                                            <i class="fas fa-user-shield me-1"></i>
                                        <?php endif; ?>
                                        <?= $e($row['actor_role']) ?>
                                    </span>
                                </td>
                                <td>
                                    <small><?= $e($moduleLbl) ?></small>
                                </td>
                                <td style="white-space:nowrap">
                                    <span class="badge <?= $actionCls ?>">
                                        <?= $e($actionLbl) ?>
                                    </span>
                                </td>
                                <td class="text-muted small" style="max-width:320px">
                                    <?= $e($row['description'] ?? '') ?>
                                </td>
                                <td>
                                    <small class="text-muted font-monospace">
                                        <?= $e($row['ip_address'] ?? '—') ?>
                                    </small>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <!-- ── Pagination ──────────────────────────────────────────── -->
                <?php if ($totalPages > 1): ?>
                <div class="d-flex justify-content-between align-items-center px-3 py-2 border-top bg-light">
                    <small class="text-muted">
                        Showing <?= number_format(($currentPage - 1) * $perPage + 1) ?>–<?= number_format(min($currentPage * $perPage, $totalRows)) ?>
                        of <?= number_format($totalRows) ?>
                    </small>
                    <nav>
                        <ul class="pagination pagination-sm mb-0">

                            <!-- Prev -->
                            <li class="page-item <?= $currentPage <= 1 ? 'disabled' : '' ?>">
                                <a class="page-link"
                                   href="<?= $currentPage > 1 ? $e(pagLink($filters, $currentPage - 1)) : '#' ?>">
                                    <i class="fas fa-chevron-left"></i>
                                </a>
                            </li>

                            <?php
                            $start = max(1, $currentPage - 3);
                            $end   = min($totalPages, $currentPage + 3);
                            if ($start > 1): ?>
                            <li class="page-item disabled"><span class="page-link">…</span></li>
                            <?php endif;
                            for ($p = $start; $p <= $end; $p++): ?>
                            <li class="page-item <?= $p === $currentPage ? 'active' : '' ?>">
                                <a class="page-link" href="<?= $e(pagLink($filters, $p)) ?>"><?= $p ?></a>
                            </li>
                            <?php endfor;
                            if ($end < $totalPages): ?>
                            <li class="page-item disabled"><span class="page-link">…</span></li>
                            <?php endif; ?>

                            <!-- Next -->
                            <li class="page-item <?= $currentPage >= $totalPages ? 'disabled' : '' ?>">
                                <a class="page-link"
                                   href="<?= $currentPage < $totalPages ? $e(pagLink($filters, $currentPage + 1)) : '#' ?>">
                                    <i class="fas fa-chevron-right"></i>
                                </a>
                            </li>

                        </ul>
                    </nav>
                </div>
                <?php endif; ?>

            <?php endif; ?>
        </div><!-- /.card-body -->
    </div><!-- /.card -->

</div><!-- /.container-fluid -->
