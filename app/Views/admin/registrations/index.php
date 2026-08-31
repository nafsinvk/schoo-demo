<?php
// app/Views/admin/registrations/index.php
$statusLabels = ['new'=>'New','in_progress'=>'In Progress','onboarded'=>'Onboarded','rejected'=>'Rejected'];
$statusBadge  = ['new'=>'primary','in_progress'=>'warning text-dark','onboarded'=>'success','rejected'=>'danger'];
?>

<div class="container-fluid py-4">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h4 class="mb-0"><i class="fas fa-user-plus me-2"></i>Registration Requests</h4>
        <a href="/admin/registrations/fees-config" class="btn btn-sm btn-outline-secondary">
            <i class="fas fa-cog me-1"></i>Default Fee Config
        </a>
    </div>

    <?php if (!empty($flash_success)): ?>
        <div class="alert alert-success alert-dismissible fade show"><?= htmlspecialchars($flash_success) ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
    <?php endif; ?>
    <?php if (!empty($flash_error)): ?>
        <div class="alert alert-danger alert-dismissible fade show"><?= htmlspecialchars($flash_error) ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
    <?php endif; ?>

    <!-- Summary counts -->
    <div class="row g-3 mb-4">
        <?php
        $meta = [
            'new'         => ['label'=>'New',         'icon'=>'user-plus',    'accent'=>'accent-primary'],
            'in_progress' => ['label'=>'In Progress',  'icon'=>'clock',        'accent'=>'accent-warning'],
            'onboarded'   => ['label'=>'Onboarded',     'icon'=>'user-check',   'accent'=>'accent-success'],
            'rejected'    => ['label'=>'Rejected',      'icon'=>'user-times',   'accent'=>'accent-danger'],
        ];
        foreach ($meta as $s => $m): ?>
        <div class="col-6 col-md-3">
            <a href="/admin/registrations?status=<?= $s ?>" class="admin-stat-card <?= $m['accent'] ?> h-100">
                <div class="d-flex align-items-center gap-3">
                    <div class="stat-icon">
                        <i class="fas fa-<?= $m['icon'] ?>"></i>
                    </div>
                    <div>
                        <div class="stat-count"><?= $counts[$s] ?? 0 ?></div>
                        <div class="stat-label"><?= $m['label'] ?></div>
                    </div>
                </div>
            </a>
        </div>
        <?php endforeach; ?>
    </div>

    <!-- Filter bar -->
    <form method="GET" action="/admin/registrations" class="admin-filter-bar">
        <label>Status</label>
        <select name="status" class="form-select w-auto">
            <option value="">All</option>
            <?php foreach ($statusLabels as $val => $lbl): ?>
                <option value="<?= $val ?>" <?= $filter_status === $val ? 'selected' : '' ?>><?= $lbl ?></option>
            <?php endforeach; ?>
        </select>
        <div class="form-check ms-2">
            <input class="form-check-input" type="checkbox" name="duplicates" value="1"
                   id="onlyDuplicates" <?= !empty($only_duplicates) ? 'checked' : '' ?>>
            <label class="form-check-label" for="onlyDuplicates">
                <i class="fas fa-clone me-1"></i>Potential duplicates only
            </label>
        </div>
        <button class="btn btn-primary" type="submit"><i class="fas fa-filter"></i> Filter</button>
        <?php if ($filter_status || !empty($only_duplicates)): ?>
            <a href="/admin/registrations" class="btn btn-outline-secondary"><i class="fas fa-times"></i> Clear</a>
        <?php endif; ?>
    </form>

    <?php if (!empty($only_duplicates)): ?>
        <div class="alert alert-info d-flex align-items-start gap-2">
            <i class="fas fa-circle-info mt-1"></i>
            <div>
                Showing only registrations that look like a child already on the roll, or like
                another registration on this list. Open one to see what was matched.
                <strong>Nothing here is rejected automatically</strong> &mdash; siblings share a
                phone number and a surname, so a match is a prompt to check, not a verdict.
            </div>
        </div>
    <?php endif; ?>

    <!-- Table -->
    <div class="card shadow-sm">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>#</th>
                            <th>Student Name</th>
                            <th>Parent / Guardian</th>
                            <th>Phone</th>
                            <th>Source</th>
                            <th>Campaign</th>
                            <th>Sibling?</th>
                            <th>Duplicate?</th>
                            <th>Status</th>
                            <th>Received</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($items)): ?>
                            <tr><td colspan="11" class="text-center text-muted py-4">No registrations found.</td></tr>
                        <?php else: ?>
                            <?php foreach ($items as $r): ?>
                            <tr>
                                <td><?= $r['id'] ?></td>
                                <td><?= htmlspecialchars($r['student_name']) ?></td>
                                <td><?= htmlspecialchars($r['parent_name']) ?></td>
                                <td><?= htmlspecialchars($r['parent_phone']) ?></td>
                                <td><span class="badge bg-secondary"><?= htmlspecialchars($r['source']) ?></span></td>
                                <td>
                                    <?php
                                        // utm_source is the headline; medium and campaign
                                        // sit underneath so the column stays scannable.
                                        $utmSource   = trim((string)($r['utm_source'] ?? ''));
                                        $utmMedium   = trim((string)($r['utm_medium'] ?? ''));
                                        $utmCampaign = trim((string)($r['utm_campaign'] ?? ''));
                                    ?>
                                    <?php if ($utmSource !== '' || $utmCampaign !== ''): ?>
                                        <span class="badge bg-success-subtle text-success-emphasis border border-success-subtle">
                                            <i class="fas fa-bullhorn me-1"></i><?= htmlspecialchars($utmSource !== '' ? $utmSource : 'campaign') ?>
                                        </span>
                                        <?php if ($utmCampaign !== '' || $utmMedium !== ''): ?>
                                            <span class="d-block small text-muted text-truncate" style="max-width:180px"
                                                  title="<?= htmlspecialchars(trim($utmMedium . ' · ' . $utmCampaign, ' ·')) ?>">
                                                <?= htmlspecialchars(trim($utmMedium . ' · ' . $utmCampaign, ' ·')) ?>
                                            </span>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <span class="text-muted small">&mdash;</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($r['existing_parent_id']): ?>
                                        <span class="badge bg-info text-dark"><i class="fas fa-link me-1"></i>Yes</span>
                                    <?php else: ?>
                                        <span class="text-muted small">—</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php
                                        // Set only when something actually matched; see
                                        // App\Services\RegistrationDuplicateService.
                                        $verdict = $duplicate_verdicts[(int)$r['id']] ?? null;
                                        $vBadge  = ['certain' => 'danger', 'likely' => 'warning text-dark', 'possible' => 'secondary'];
                                    ?>
                                    <?php if ($verdict): ?>
                                        <a href="/admin/registrations/<?= $r['id'] ?>"
                                           class="badge bg-<?= $vBadge[$verdict] ?? 'secondary' ?> text-decoration-none"
                                           title="Open to see what was matched">
                                            <i class="fas fa-clone me-1"></i><?= ucfirst($verdict) ?>
                                        </a>
                                    <?php else: ?>
                                        <span class="text-muted small">&mdash;</span>
                                    <?php endif; ?>
                                </td>
                                <td><span class="badge bg-<?= $statusBadge[$r['status']] ?? 'secondary' ?>"><?= $statusLabels[$r['status']] ?? $r['status'] ?></span></td>
                                <td class="text-nowrap small text-muted"><?= date('d M Y', strtotime($r['created_at'])) ?></td>
                                <td>
                                    <a href="/admin/registrations/<?= $r['id'] ?>" class="btn btn-sm btn-outline-primary">View</a>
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
                    <a class="page-link" href="?page=<?= $p ?><?= $filter_status ? '&status=' . urlencode($filter_status) : '' ?><?= !empty($only_duplicates) ? '&duplicates=1' : '' ?>"><?= $p ?></a>
                </li>
            <?php endfor; ?>
        </ul>
    </nav>
    <?php endif; ?>
</div>
