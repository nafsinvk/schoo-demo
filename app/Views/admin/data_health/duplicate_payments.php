<?php
/** @var array $rows */
$cur = APP_CURRENCY_SYMBOL;
$monthName = static fn($m): string => $m ? date('M', mktime(0, 0, 0, (int)$m, 1)) : '—';

$overTotal = 0.0;
foreach ($rows as $r) { $overTotal += max(0, (float)$r['overpaid_by']); }
?>

<div class="container-fluid">
    <div class="card">
        <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-3">
            <h5 class="mb-0"><i class="fas fa-clone me-2"></i>Duplicate Payments</h5>
            <div class="d-flex flex-wrap gap-2 flex-shrink-0">
                <a href="/admin/data-health" class="btn btn-sm btn-outline-light">
                    <i class="fas fa-arrow-left me-1"></i>Data Health
                </a>
                <a href="/admin/data-health/duplicate-payments/download" class="btn btn-sm btn-outline-light">
                    <i class="fas fa-file-csv me-1"></i>Download CSV
                </a>
            </div>
        </div>
        <div class="card-body">

            <div class="row g-3 mb-4">
                <div class="col-6 col-lg-4">
                    <div class="border rounded p-3 h-100">
                        <div class="text-muted small text-uppercase">Months with more than one payment</div>
                        <div class="fs-4 fw-bold"><?= count($rows) ?></div>
                    </div>
                </div>
                <div class="col-6 col-lg-4">
                    <div class="border rounded p-3 h-100">
                        <div class="text-muted small text-uppercase">Collected above the fee</div>
                        <div class="fs-4 fw-bold text-danger"><?= $cur . number_format($overTotal, 3) ?></div>
                    </div>
                </div>
            </div>

            <div class="alert alert-secondary">
                <i class="fas fa-circle-info me-1"></i>
                Sorted by how close together the payments landed. <strong>Seconds apart</strong> is
                almost always a double-click or a gateway callback that arrived twice;
                <strong>weeks apart</strong> is usually a genuine second payment. This money was
                really collected, so resolve each case by hand &mdash; refund it, or void the
                surplus row &mdash; rather than deleting anything.
            </div>

            <?php if (empty($rows)): ?>
                <div class="alert alert-success text-center">
                    <i class="fas fa-check-circle me-2"></i>No month carries more than one payment.
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover table-sm align-middle">
                        <thead class="table-light">
                            <tr>
                                <th>GR</th>
                                <th>Student</th>
                                <th>Parent</th>
                                <th>Month</th>
                                <th class="text-end">Payments</th>
                                <th class="text-end">Collected</th>
                                <th class="text-end">Fee</th>
                                <th class="text-end">Over</th>
                                <th>Apart</th>
                                <th>Breakdown</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($rows as $r): ?>
                            <?php
                                $secs = (int)$r['seconds_apart'];
                                if ($secs < 120)        { $apart = $secs . 's';            $cls = 'table-danger'; }
                                elseif ($secs < 86400)  { $apart = round($secs / 3600) . 'h'; $cls = 'table-warning'; }
                                else                    { $apart = round($secs / 86400) . 'd'; $cls = ''; }
                            ?>
                            <tr class="<?= $cls ?>">
                                <td><strong><?= htmlspecialchars((string)$r['gRNumber']) ?></strong></td>
                                <td><?= htmlspecialchars(trim((string)$r['student_name'])) ?></td>
                                <td>
                                    <?= htmlspecialchars((string)$r['parent_name']) ?>
                                    <?php if (!empty($r['parent_phone'])): ?>
                                        <br><small class="text-muted"><?= htmlspecialchars((string)$r['parent_phone']) ?></small>
                                    <?php endif; ?>
                                </td>
                                <td><?= $monthName($r['month']) . ' ' . (int)$r['year'] ?></td>
                                <td class="text-end"><?= (int)$r['payments'] ?></td>
                                <td class="text-end"><?= $cur . number_format((float)$r['total_collected'], 3) ?></td>
                                <td class="text-end"><?= $cur . number_format((float)$r['expected_fee'], 3) ?></td>
                                <td class="text-end fw-bold <?= (float)$r['overpaid_by'] > 0 ? 'text-danger' : '' ?>">
                                    <?= $cur . number_format((float)$r['overpaid_by'], 3) ?>
                                </td>
                                <td><span class="badge bg-secondary"><?= htmlspecialchars($apart) ?></span></td>
                                <td><small class="text-muted"><?= htmlspecialchars((string)$r['breakdown']) ?></small></td>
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
