<?php
/**
 * @var array $rows
 * @var bool $over
 */
$cur = APP_CURRENCY_SYMBOL;
$monthName = static fn($m): string => $m ? date('M', mktime(0, 0, 0, (int)$m, 1)) : '—';

$total = 0.0;
foreach ($rows as $r) {
    $total += abs((float)$r['collected'] - (float)$r['expected']);
}
?>

<div class="container-fluid">
    <div class="card">
        <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-3">
            <h5 class="mb-0">
                <i class="fas fa-scale-unbalanced me-2"></i>
                <?= $over ? 'Months Collected Above the Fee' : 'Months Collected Below the Fee' ?>
            </h5>
            <div class="d-flex flex-wrap gap-2 flex-shrink-0">
                <a href="/admin/data-health" class="btn btn-sm btn-outline-light">
                    <i class="fas fa-arrow-left me-1"></i>Data Health
                </a>
                <a href="/admin/data-health/shortfalls/download<?= $over ? '?over=1' : '' ?>"
                   class="btn btn-sm btn-outline-light">
                    <i class="fas fa-file-csv me-1"></i>Download CSV
                </a>
            </div>
        </div>
        <div class="card-body">

            <div class="btn-group mb-4" role="group">
                <a href="/admin/data-health/shortfalls"
                   class="btn <?= $over ? 'btn-outline-primary' : 'btn-primary' ?>">Underpaid</a>
                <a href="/admin/data-health/shortfalls?over=1"
                   class="btn <?= $over ? 'btn-primary' : 'btn-outline-primary' ?>">Overpaid</a>
            </div>

            <div class="row g-3 mb-4">
                <div class="col-6 col-lg-4">
                    <div class="border rounded p-3 h-100">
                        <div class="text-muted small text-uppercase">Months</div>
                        <div class="fs-4 fw-bold"><?= count($rows) ?></div>
                    </div>
                </div>
                <div class="col-6 col-lg-4">
                    <div class="border rounded p-3 h-100">
                        <div class="text-muted small text-uppercase">
                            <?= $over ? 'Collected above the fee' : 'Short of the fee' ?>
                        </div>
                        <div class="fs-4 fw-bold <?= $over ? 'text-success' : 'text-danger' ?>">
                            <?= $cur . number_format($total, 3) ?>
                        </div>
                    </div>
                </div>
            </div>

            <div class="alert alert-warning">
                <i class="fas fa-triangle-exclamation me-1"></i>
                <strong>This is not a debt list.</strong> A month clears as soon as any payment
                exists against it, and the centre routinely records negotiated or reduced fees
                that way &mdash; so most of these are deliberate, not owed. Months recorded before
                the fee snapshot existed are also compared against the plan's price
                <em>as it stands today</em>, so a plan whose price changed makes old months look
                short when nothing was underpaid. Investigate before chasing anyone.
            </div>

            <?php if (empty($rows)): ?>
                <div class="alert alert-success text-center">
                    <i class="fas fa-check-circle me-2"></i>Every month matches its fee exactly.
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover table-sm align-middle">
                        <thead class="table-light">
                            <tr>
                                <th>GR</th>
                                <th>Student</th>
                                <th>Phone</th>
                                <th>Plan</th>
                                <th>Month</th>
                                <th class="text-end">Expected</th>
                                <th class="text-end">Collected</th>
                                <th class="text-end">Difference</th>
                                <th class="text-end">Rows</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($rows as $r): ?>
                            <?php $diff = round((float)$r['collected'] - (float)$r['expected'], 3); ?>
                            <tr>
                                <td><strong><?= htmlspecialchars((string)$r['gRNumber']) ?></strong></td>
                                <td><?= htmlspecialchars(trim((string)$r['student_name'])) ?></td>
                                <td><small class="text-muted"><?= htmlspecialchars((string)$r['parent_phone']) ?></small></td>
                                <td><small><?= htmlspecialchars((string)$r['plan_name']) ?></small></td>
                                <td><?= $monthName($r['month']) . ' ' . (int)$r['year'] ?></td>
                                <td class="text-end"><?= $cur . number_format((float)$r['expected'], 3) ?></td>
                                <td class="text-end"><?= $cur . number_format((float)$r['collected'], 3) ?></td>
                                <td class="text-end fw-bold <?= $diff < 0 ? 'text-danger' : 'text-success' ?>">
                                    <?= ($diff > 0 ? '+' : '') . $cur . number_format($diff, 3) ?>
                                </td>
                                <td class="text-end"><?= (int)$r['payments'] ?></td>
                                <td class="text-end">
                                    <a href="/admin/fees/student/<?= (int)$r['idStudent'] ?>"
                                       class="btn btn-sm btn-outline-primary">Open</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>

        </div>
    </div>
</div>
