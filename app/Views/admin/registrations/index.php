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

    <?php
    // Every link and the pager have to carry the whole filter set, and status has to be
    // explicit even when empty — no status parameter at all means "New", so dropping it
    // from a link would silently send an "All" view back to the default.
    $qs = static function (array $over = []) use ($filter_status, $filters, $only_duplicates): string {
        $base = [
            'status'     => $filter_status,
            'q'          => $filters['search'],
            'waiting'    => !empty($filters['waiting']) ? '1' : '',
            'transport'  => $filters['transport'],
            'duplicates' => !empty($only_duplicates) ? '1' : '',
        ];
        $merged = array_merge($base, $over);
        // status survives being empty; everything else drops out when it is.
        $merged = array_filter($merged, static fn($v, $k) => $k === 'status' || ($v !== '' && $v !== null), ARRAY_FILTER_USE_BOTH);

        return '?' . http_build_query($merged);
    };
    $anyFilter = $filters['search'] !== '' || !empty($filters['waiting'])
                 || $filters['transport'] !== '' || !empty($only_duplicates);
    ?>

    <!-- Summary counts — these are the status switcher; the card you are looking at is lit. -->
    <div class="row g-3 mb-3">
        <?php
        $meta = [
            'new'         => ['label'=>'New',         'icon'=>'user-plus',    'accent'=>'accent-primary'],
            'in_progress' => ['label'=>'In Progress',  'icon'=>'clock',        'accent'=>'accent-warning'],
            'onboarded'   => ['label'=>'Onboarded',     'icon'=>'user-check',   'accent'=>'accent-success'],
            'rejected'    => ['label'=>'Rejected',      'icon'=>'user-times',   'accent'=>'accent-danger'],
            ''            => ['label'=>'All',           'icon'=>'list',         'accent'=>'accent-muted'],
        ];
        foreach ($meta as $sKey => $m):
            $isOn  = $filter_status === $sKey;
            $count = $sKey === '' ? array_sum($counts) : ($counts[$sKey] ?? 0);
        ?>
        <div class="col-6 col-md">
            <a href="<?= htmlspecialchars($qs(['status' => $sKey, 'page' => null])) ?>"
               class="admin-stat-card <?= $m['accent'] ?> h-100<?= $isOn ? ' is-active' : '' ?>"
               <?= $isOn ? 'aria-current="true"' : '' ?>>
                <div class="d-flex align-items-center gap-3">
                    <div class="stat-icon">
                        <i class="fas fa-<?= $m['icon'] ?>"></i>
                    </div>
                    <div>
                        <div class="stat-count"><?= $count ?></div>
                        <div class="stat-label"><?= $m['label'] ?></div>
                    </div>
                </div>
            </a>
        </div>
        <?php endforeach; ?>
    </div>

    <?php if (!empty($waiting_count) && empty($filters['waiting'])): ?>
        <div class="alert alert-warning d-flex flex-wrap align-items-center gap-2 py-2">
            <i class="fas fa-hourglass-half"></i>
            <div>
                <strong><?= (int) $waiting_count ?></strong>
                request<?= $waiting_count === 1 ? ' has' : 's have' ?> been waiting more than a week
                without being onboarded or rejected.
            </div>
            <a class="btn btn-sm btn-warning ms-auto"
               href="<?= htmlspecialchars($qs(['status' => '', 'waiting' => '1', 'page' => null])) ?>">Show them</a>
        </div>
    <?php endif; ?>

    <!-- Filter bar -->
    <form method="GET" action="/admin/registrations" class="filter-bar mb-3">
        <?php /* Status lives on the cards above; carry the current one through so
                 searching inside "Onboarded" does not throw you back to "New". */ ?>
        <input type="hidden" name="status" value="<?= htmlspecialchars($filter_status) ?>">
        <div class="filter-field filter-field--wide">
            <label for="regSearch" class="form-label">Search</label>
            <input type="search" class="form-control mb-0" id="regSearch" name="q"
                   value="<?= htmlspecialchars($filters['search']) ?>"
                   placeholder="Student, parent, phone or email">
        </div>
        <div class="filter-field">
            <label for="regTransport" class="form-label">Transport</label>
            <select class="form-select mb-0" id="regTransport" name="transport">
                <option value="">Any</option>
                <option value="1" <?= $filters['transport'] === '1' ? 'selected' : '' ?>>Required</option>
                <option value="0" <?= $filters['transport'] === '0' ? 'selected' : '' ?>>Not required</option>
            </select>
        </div>
        <div class="filter-field">
            <label class="form-label">Show only</label>
            <div class="form-check">
                <input class="form-check-input" type="checkbox" name="waiting" value="1"
                       id="onlyWaiting" <?= !empty($filters['waiting']) ? 'checked' : '' ?>>
                <label class="form-check-label small" for="onlyWaiting">
                    <i class="fas fa-hourglass-half me-1"></i>Waiting over a week
                </label>
            </div>
            <div class="form-check">
                <input class="form-check-input" type="checkbox" name="duplicates" value="1"
                       id="onlyDuplicates" <?= !empty($only_duplicates) ? 'checked' : '' ?>>
                <label class="form-check-label small" for="onlyDuplicates">
                    <i class="fas fa-clone me-1"></i>Potential duplicates
                </label>
            </div>
        </div>
        <div class="filter-actions">
            <button class="btn btn-primary" type="submit"><i class="fas fa-filter me-1"></i>Filter</button>
            <?php if ($anyFilter): ?>
                <a href="<?= htmlspecialchars($qs(['q' => '', 'waiting' => '', 'transport' => '', 'duplicates' => '', 'page' => null])) ?>"
                   class="btn btn-outline-secondary"><i class="fas fa-times me-1"></i>Clear</a>
            <?php endif; ?>
        </div>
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
                            <th>Transport</th>
                            <th>Sibling?</th>
                            <th>Duplicate?</th>
                            <th>Status</th>
                            <th>Received</th>
                            <th>Waiting</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($items)): ?>
                            <tr><td colspan="13" class="text-center text-muted py-4">No registrations match these filters.</td></tr>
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
                                    <?php if (!empty($r['transport_required'])): ?>
                                        <span class="badge bg-primary-subtle text-primary-emphasis border border-primary-subtle">
                                            <i class="fas fa-bus me-1"></i>Yes
                                        </span>
                                        <?php if (!empty($r['bus_stop'])): ?>
                                            <span class="d-block small text-muted text-truncate" style="max-width:150px"
                                                  title="<?= htmlspecialchars($r['bus_stop']) ?>"><?= htmlspecialchars($r['bus_stop']) ?></span>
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
                                <td class="text-nowrap">
                                    <?php
                                        // Only an open request is waiting; one already onboarded or
                                        // rejected is finished, however long it took.
                                        $open = in_array($r['status'], ['new', 'in_progress'], true);
                                        $days = (int) ($r['days_waiting'] ?? 0);
                                    ?>
                                    <?php if (!$open): ?>
                                        <span class="text-muted small">&mdash;</span>
                                    <?php elseif ($days >= 14): ?>
                                        <span class="badge bg-danger"><?= $days ?> days</span>
                                    <?php elseif ($days >= 7): ?>
                                        <span class="badge bg-warning text-dark"><?= $days ?> days</span>
                                    <?php elseif ($days <= 0): ?>
                                        <span class="badge bg-success-subtle text-success-emphasis border border-success-subtle">today</span>
                                    <?php else: ?>
                                        <span class="small text-muted"><?= $days ?> day<?= $days === 1 ? '' : 's' ?></span>
                                    <?php endif; ?>
                                </td>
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
                    <a class="page-link" href="<?= htmlspecialchars($qs(['page' => $p])) ?>"><?= $p ?></a>
                </li>
            <?php endfor; ?>
        </ul>
    </nav>
    <?php endif; ?>
</div>
