<?php
$monthNames = [
    1 => 'January', 2 => 'February', 3 => 'March',     4 => 'April',
    5 => 'May',     6 => 'June',     7 => 'July',       8 => 'August',
    9 => 'September', 10 => 'October', 11 => 'November', 12 => 'December',
];
$currentYear = (int)date('Y');

// Build list of distinct years from loaded data (for filter dropdown)
$dataYears = array_values(array_unique(array_column($onlineMonths, 'year')));
rsort($dataYears);
if (!in_array($currentYear, $dataYears)) {
    array_unshift($dataYears, $currentYear);
}

// Group entries by year-month for the accordion
$grouped = [];
foreach ($onlineMonths as $entry) {
    $key = $entry['year'] . '-' . str_pad($entry['month'], 2, '0', STR_PAD_LEFT);
    if (!isset($grouped[$key])) {
        $grouped[$key] = [
            'label'   => ($monthNames[(int)$entry['month']] ?? $entry['month']) . ' ' . $entry['year'],
            'entries' => [],
        ];
    }
    $grouped[$key]['entries'][] = $entry;
}
?>

<div class="container-fluid">

    <div class="d-flex justify-content-between align-items-center mb-4">
        <h3><i class="fas fa-wifi me-2 text-primary"></i>Online Month Management</h3>
        <small class="text-muted">
            When a class month is marked online, transport fees are automatically removed for students on transport-inclusive plans.
        </small>
    </div>

    <?php if ($message = \App\Core\Session::flash('success')): ?>
        <div class="alert alert-success alert-dismissible fade show">
            <i class="fas fa-check-circle me-1"></i><?= htmlspecialchars($message); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>
    <?php if ($error = \App\Core\Session::flash('error')): ?>
        <div class="alert alert-danger alert-dismissible fade show">
            <i class="fas fa-exclamation-triangle me-1"></i><?= htmlspecialchars($error); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <div class="row">

        <!-- ── Left column: Add Form + How It Works ── -->
        <div class="col-md-4 mb-4">
            <div class="card">
                <div class="card-header bg-primary text-white">
                    <h5 class="mb-0"><i class="fas fa-plus-circle me-2"></i>Mark Month as Online</h5>
                </div>
                <div class="card-body">
                    <form action="/admin/online-months/create" method="POST">
        <?= \App\Core\Csrf::field() ?>

                        <div class="mb-3">
                            <label class="form-label fw-semibold">Class <span class="text-danger">*</span></label>
                            <select name="class_id" class="form-select" required>
                                <option value="">Select class...</option>
                                <?php foreach ($classes as $class): ?>
                                    <option value="<?= (int)$class['idClasses']; ?>">
                                        <?= htmlspecialchars($class['name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="mb-3">
                            <label class="form-label fw-semibold">Month <span class="text-danger">*</span></label>
                            <select name="month" class="form-select" required>
                                <option value="">Select month...</option>
                                <?php foreach ($monthNames as $num => $name): ?>
                                    <?php if (in_array($num, [7, 8])) continue; // Skip summer vacation months ?>
                                    <option value="<?= $num; ?>"><?= $name; ?></option>
                                <?php endforeach; ?>
                            </select>
                            <small class="text-muted">July & August are already excluded (vacation).</small>
                        </div>

                        <div class="mb-3">
                            <label class="form-label fw-semibold">Year <span class="text-danger">*</span></label>
                            <select name="year" class="form-select" required>
                                <?php for ($y = $currentYear - 3; $y <= $currentYear + 1; $y++): ?>
                                    <option value="<?= $y; ?>" <?= $y === $currentYear ? 'selected' : ''; ?>>
                                        <?= $y; ?>
                                    </option>
                                <?php endfor; ?>
                            </select>
                        </div>

                        <div class="mb-3">
                            <label class="form-label fw-semibold">Note <span class="text-muted">(optional)</span></label>
                            <input type="text" name="note" class="form-control"
                                   placeholder="e.g. COVID restrictions, bad weather..."
                                   maxlength="512">
                        </div>

                        <div class="alert alert-info py-2 small mb-3">
                            <i class="fas fa-info-circle me-1"></i>
                            Only students on <strong>transport-inclusive</strong> subscriptions will have their fee reduced.
                            Students already on "without transport" plans are unaffected.
                        </div>

                        <button type="submit" class="btn btn-primary w-100">
                            <i class="fas fa-save me-1"></i>Mark as Online
                        </button>
                    </form>
                </div>
            </div>

            <!-- How it works -->
            <div class="card mt-3 border-warning">
                <div class="card-body py-2">
                    <h6 class="text-warning mb-2"><i class="fas fa-lightbulb me-1"></i>How it works</h6>
                    <ul class="mb-0 small">
                        <li>Mark a class + month + year as online here.</li>
                        <li>The pending fees page will automatically show the reduced fee for that month and display an <span class="badge bg-info text-dark">Online</span> badge.</li>
                        <li>When an admin records payment for that month, the payment form pre-fills the <em>reduced</em> amount.</li>
                        <li>The reconciliation view flags online-month payments so auditors know the lower amount is intentional.</li>
                        <li>Students on plans <strong>without</strong> transport (e.g. "Fee Without Transportation") are <strong>not</strong> affected.</li>
                        <li>Entries locked with <i class="fas fa-lock text-secondary"></i> have recorded payments and <strong>cannot be deleted</strong> to protect fee history.</li>
                    </ul>
                </div>
            </div>
        </div>

        <!-- ── Right column: Filter + Accordion ── -->
        <div class="col-md-8 mb-4">

            <!-- Filter bar -->
            <div class="card mb-4 shadow-sm">
                <div class="card-header bg-white">
                    <h5 class="mb-0"><i class="bi bi-funnel"></i> Filter Online Months</h5>
                </div>
                <div class="card-body">
                    <form method="GET" action="/admin/online-months" class="row g-3">
                        <div class="col-md-4">
                            <label class="form-label">Month</label>
                            <select name="filter_month" class="form-select">
                                <option value="">All Months</option>
                                <?php foreach ($monthNames as $num => $name): ?>
                                    <option value="<?= $num ?>" <?= ($filterMonth ?? null) === $num ? 'selected' : '' ?>>
                                        <?= $name ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Year</label>
                            <select name="filter_year" class="form-select">
                                <option value="">All Years</option>
                                <?php foreach ($dataYears as $y): ?>
                                    <option value="<?= $y ?>" <?= ($filterYear ?? null) === $y ? 'selected' : '' ?>>
                                        <?= $y ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label d-block">&nbsp;</label>
                            <button type="submit" class="btn btn-primary me-2">
                                <i class="bi bi-search"></i> Filter
                            </button>
                            <a href="/admin/online-months" class="btn btn-outline-secondary">
                                <i class="bi bi-x-circle"></i> Clear
                            </a>
                            <?php if ($filterMonth || $filterYear): ?>
                                <span class="badge bg-info text-dark ms-2 align-middle">Filtered</span>
                            <?php endif; ?>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Accordion grouped by Month + Year -->
            <?php if (empty($grouped)): ?>
                <div class="alert alert-info">
                    <i class="fas fa-info-circle me-2"></i>
                    <?= ($filterMonth || $filterYear) ? 'No entries match the selected filter.' : 'No online months marked yet.' ?>
                </div>
            <?php else: ?>
                <div class="accordion" id="onlineMonthsAccordion">
                    <?php $idx = 0; foreach ($grouped as $groupKey => $group): ?>
                        <?php
                            $collapseId   = 'omCollapse_' . $idx;
                            $isFirst      = $idx === 0;
                            $totalEntries = count($group['entries']);
                            $lockedCount  = count(array_filter($group['entries'], fn($e) => (int)$e['has_payments'] === 1));
                        ?>
                        <div class="accordion-item">
                            <h2 class="accordion-header">
                                <button class="accordion-button <?= $isFirst ? '' : 'collapsed' ?>"
                                        type="button"
                                        data-bs-toggle="collapse"
                                        data-bs-target="#<?= $collapseId ?>"
                                        aria-expanded="<?= $isFirst ? 'true' : 'false' ?>">
                                    <i class="fas fa-calendar-alt me-2 text-primary"></i>
                                    <strong><?= htmlspecialchars($group['label']) ?></strong>
                                    <span class="badge bg-primary ms-2">
                                        <?= $totalEntries ?> class<?= $totalEntries !== 1 ? 'es' : '' ?>
                                    </span>
                                    <?php if ($lockedCount > 0): ?>
                                        <span class="badge bg-warning text-dark ms-1"
                                              title="<?= $lockedCount ?> entr<?= $lockedCount === 1 ? 'y has' : 'ies have' ?> recorded payments — cannot be deleted"
                                              data-bs-toggle="tooltip">
                                            <i class="fas fa-lock"></i> <?= $lockedCount ?>
                                        </span>
                                    <?php endif; ?>
                                </button>
                            </h2>
                            <div id="<?= $collapseId ?>"
                                 class="accordion-collapse collapse <?= $isFirst ? 'show' : '' ?>">
                                <div class="accordion-body p-0">
                                    <div class="table-responsive">
                                        <table class="table table-hover align-middle mb-0">
                                            <thead class="table-light">
                                                <tr>
                                                    <th>Class</th>
                                                    <th>Note</th>
                                                    <th>Marked By</th>
                                                    <th>Date Added</th>
                                                    <th class="text-center">Delete</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php foreach ($group['entries'] as $entry): ?>
                                                    <?php $locked = (int)$entry['has_payments'] === 1; ?>
                                                    <tr class="<?= $locked ? 'table-light text-muted' : '' ?>">
                                                        <td><strong><?= htmlspecialchars($entry['class_name']) ?></strong></td>
                                                        <td>
                                                            <?= $entry['note']
                                                                ? htmlspecialchars($entry['note'])
                                                                : '<em class="text-muted">—</em>'; ?>
                                                        </td>
                                                        <td><?= htmlspecialchars($entry['created_by_name'] ?? 'System') ?></td>
                                                        <td>
                                                            <small><?= date('d M Y', strtotime($entry['creation_date'])) ?></small>
                                                        </td>
                                                        <td class="text-center">
                                                            <?php if ($locked): ?>
                                                                <button type="button"
                                                                        class="btn btn-sm btn-outline-secondary"
                                                                        disabled
                                                                        title="Payments have been recorded for this class/month — deletion not allowed"
                                                                        data-bs-toggle="tooltip"
                                                                        data-bs-placement="left">
                                                                    <i class="fas fa-lock"></i>
                                                                </button>
                                                            <?php else: ?>
                                                                <form action="/admin/online-months/delete/<?= (int)$entry['id'] ?>"
                                                                      method="POST"
                                                                      onsubmit="return confirm('Remove this online month entry?\n\nFees for this class/month will revert to normal amounts.');">
                                                                    <button type="submit"
                                                                            class="btn btn-sm btn-outline-danger"
                                                                            title="Remove this online month entry">
                                                                        <i class="fas fa-trash"></i>
                                                                    </button>
                                                                </form>
                                                            <?php endif; ?>
                                                        </td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>
                        </div>
                    <?php $idx++; endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    // Activate Bootstrap tooltips on locked delete buttons
    document.querySelectorAll('[data-bs-toggle="tooltip"]').forEach(function (el) {
        new bootstrap.Tooltip(el);
    });
});
</script>
