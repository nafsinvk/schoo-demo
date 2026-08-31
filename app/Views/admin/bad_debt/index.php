<?php
/**
 * The write-off book, one row per student.
 *
 * This used to list every written-off charge, so one student written off for two years
 * took two dozen rows. Students are the unit an admin thinks in; the month-by-month
 * breakdown lives on the student's own page, one click away.
 *
 * @var array $students, $summary, $filtered
 * @var string $scope, $query
 * @var int $current_page, $total_pages, $total
 */
$cur = APP_CURRENCY_SYMBOL;

$scopeLabels = [
    'live'     => 'Currently written off',
    'reversed' => 'Reversed only',
    'all'      => 'All students',
];

/** Keeps the filter when moving between pages. */
$qs = static function (array $extra) use ($scope, $query): string {
    return '?' . http_build_query(array_merge(['scope' => $scope, 'q' => $query], $extra));
};

/** 202409 -> "Sep 2024" */
$period = static function (?int $p) : string {
    if (!$p) {
        return '';
    }
    return date('M Y', mktime(0, 0, 0, $p % 100, 1, intdiv($p, 100)));
};
?>

<div class="container-fluid">

    <?php if (!empty($message)): ?>
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <i class="fas fa-check-circle me-2"></i><?= htmlspecialchars($message); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>
    <?php if (!empty($error)): ?>
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            <i class="fas fa-circle-exclamation me-2"></i><?= htmlspecialchars($error); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <div class="card">
        <div class="card-header">
            <h5 class="mb-0"><i class="fas fa-file-invoice-dollar me-2"></i>Bad Debt</h5>
        </div>
        <div class="card-body">

            <div class="row g-3 mb-4">
                <div class="col-6 col-lg-4">
                    <div class="border rounded p-3 h-100">
                        <div class="text-muted small text-uppercase">Written off</div>
                        <div class="fs-4 fw-bold text-danger"><?= $cur . number_format($summary['amount'], 3) ?></div>
                    </div>
                </div>
                <div class="col-6 col-lg-4">
                    <div class="border rounded p-3 h-100">
                        <div class="text-muted small text-uppercase">Students</div>
                        <div class="fs-4 fw-bold"><?= (int)$summary['students'] ?></div>
                    </div>
                </div>
                <div class="col-6 col-lg-4">
                    <div class="border rounded p-3 h-100">
                        <div class="text-muted small text-uppercase">Charges</div>
                        <div class="fs-4 fw-bold"><?= (int)$summary['rows'] ?></div>
                    </div>
                </div>
            </div>

            <div class="alert alert-secondary">
                <i class="fas fa-circle-info me-1"></i>
                These charges are excluded from Pending Fees, the dashboard totals, teachers'
                chasing lists and fee reminders. They are <strong>not</strong> hidden from parents,
                and no money has moved. To write off a student's arrears, open their fee page and
                use <em>Write off bad debt</em>.
            </div>

            <form method="GET" action="/admin/bad-debt" class="filter-bar mb-3">
                <div class="filter-field">
                    <label for="bdQuery" class="form-label small mb-1">Search</label>
                    <input type="search" class="form-control" id="bdQuery" name="q"
                           value="<?= htmlspecialchars($query) ?>" placeholder="Name or GR number">
                </div>
                <div class="filter-field">
                    <label for="bdScope" class="form-label small mb-1">Show</label>
                    <select class="form-select" id="bdScope" name="scope">
                        <?php foreach ($scopeLabels as $val => $lbl): ?>
                            <option value="<?= $val ?>" <?= $scope === $val ? 'selected' : '' ?>><?= $lbl ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="filter-actions">
                    <button class="btn btn-primary" type="submit"><i class="fas fa-filter me-1"></i>Apply</button>
                    <?php if ($query !== '' || $scope !== 'live'): ?>
                        <a href="/admin/bad-debt" class="btn btn-outline-secondary">
                            <i class="fas fa-rotate-left me-1"></i>Reset
                        </a>
                    <?php endif; ?>
                </div>
            </form>

            <?php if (empty($students)): ?>
                <div class="alert alert-info text-center mb-0">
                    <i class="fas fa-circle-info me-2"></i>
                    <?php if ($query !== '' || $scope !== 'live'): ?>
                        No students match this filter.
                    <?php else: ?>
                        Nothing has been written off yet. Every receivable is still being counted.
                    <?php endif; ?>
                </div>
            <?php else: ?>

                <p class="small text-muted">
                    <?= number_format($filtered['students']) ?> student<?= $filtered['students'] === 1 ? '' : 's' ?>,
                    <?= number_format($filtered['live_rows']) ?> charge<?= $filtered['live_rows'] === 1 ? '' : 's' ?>
                    still written off, totalling
                    <strong class="text-danger"><?= $cur . number_format($filtered['live_amount'], 3) ?></strong>.
                </p>

                <div class="table-responsive">
                    <table class="table table-hover align-middle">
                        <thead class="table-light">
                            <tr>
                                <th>GR</th>
                                <th>Student</th>
                                <th class="text-center">Months</th>
                                <th class="text-center">One-off</th>
                                <th>Period covered</th>
                                <th class="text-end">Written off</th>
                                <th>Last action</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($students as $s): ?>
                            <?php
                                $live  = (int)$s['live_rows'];
                                $from  = $period($s['first_period'] !== null ? (int)$s['first_period'] : null);
                                $to    = $period($s['last_period']  !== null ? (int)$s['last_period']  : null);
                            ?>
                            <tr class="<?= $live === 0 ? 'table-secondary' : '' ?>">
                                <td><strong><?= htmlspecialchars((string)$s['gRNumber']) ?></strong></td>
                                <td>
                                    <?= htmlspecialchars(trim((string)$s['student_name'])) ?>
                                    <?php if ($live === 0): ?>
                                        <span class="badge bg-secondary ms-1">Fully reversed</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-center"><?= (int)$s['live_months'] ?></td>
                                <td class="text-center"><?= (int)$s['live_misc'] ?></td>
                                <td class="small">
                                    <?php if ($from !== '' && $to !== ''): ?>
                                        <?= htmlspecialchars($from === $to ? $from : "$from – $to") ?>
                                    <?php else: ?>
                                        <span class="text-muted">—</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end fw-semibold <?= $live === 0 ? 'text-muted' : 'text-danger' ?>">
                                    <?= $cur . number_format((float)$s['live_amount'], 3) ?>
                                </td>
                                <td class="small text-muted text-nowrap">
                                    <?= htmlspecialchars(substr((string)$s['last_written_at'], 0, 10)) ?>
                                    <?php if ((int)$s['reversed_rows'] > 0): ?>
                                        <span class="d-block"><?= (int)$s['reversed_rows'] ?> reversed</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end">
                                    <a href="/admin/bad-debt/student/<?= (int)$s['idStudent'] ?>"
                                       class="btn btn-sm btn-outline-primary" title="Month-by-month detail">
                                        View months
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <?php if ($total_pages > 1): ?>
                    <nav class="mt-3">
                        <ul class="pagination pagination-sm mb-0 justify-content-center">
                            <li class="page-item <?= $current_page <= 1 ? 'disabled' : '' ?>">
                                <a class="page-link" href="<?= $qs(['page' => $current_page - 1]) ?>">Previous</a>
                            </li>
                            <?php
                                // A window around the current page: a few hundred written-off
                                // students should not print a few hundred page links.
                                $from = max(1, $current_page - 2);
                                $to   = min($total_pages, $current_page + 2);
                            ?>
                            <?php if ($from > 1): ?>
                                <li class="page-item"><a class="page-link" href="<?= $qs(['page' => 1]) ?>">1</a></li>
                                <?php if ($from > 2): ?><li class="page-item disabled"><span class="page-link">…</span></li><?php endif; ?>
                            <?php endif; ?>
                            <?php for ($p = $from; $p <= $to; $p++): ?>
                                <li class="page-item <?= $p === $current_page ? 'active' : '' ?>">
                                    <a class="page-link" href="<?= $qs(['page' => $p]) ?>"><?= $p ?></a>
                                </li>
                            <?php endfor; ?>
                            <?php if ($to < $total_pages): ?>
                                <?php if ($to < $total_pages - 1): ?><li class="page-item disabled"><span class="page-link">…</span></li><?php endif; ?>
                                <li class="page-item"><a class="page-link" href="<?= $qs(['page' => $total_pages]) ?>"><?= $total_pages ?></a></li>
                            <?php endif; ?>
                            <li class="page-item <?= $current_page >= $total_pages ? 'disabled' : '' ?>">
                                <a class="page-link" href="<?= $qs(['page' => $current_page + 1]) ?>">Next</a>
                            </li>
                        </ul>
                        <p class="text-center small text-muted mt-2 mb-0">
                            Page <?= $current_page ?> of <?= $total_pages ?> &middot; <?= number_format($total) ?> students
                        </p>
                    </nav>
                <?php endif; ?>

            <?php endif; ?>

        </div>
    </div>
</div>
