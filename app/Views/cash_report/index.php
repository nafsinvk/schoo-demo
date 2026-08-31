<?php
/**
 * Daily Cash Report.
 *
 * @var array $report      from CashReportService::getDayReport()
 * @var array $recentDays
 * @var string $today
 * @var bool $isToday, $isSuperAdmin
 */
$date      = $report['date'];
$payments  = $report['payments'];
$totals    = $report['totals'];
$breakdown = $report['breakdown'];
$closure   = $report['closure'];
$isClosed  = $report['is_closed'];
$wasReopened = $closure && $closure['reopened_at'];
$cur       = APP_CURRENCY_SYMBOL;

$autoDownload = \App\Core\Session::flash('cash_report_autodownload');
?>

<div class="container-fluid">

    <?php if (!empty($message)): ?>
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <i class="fas fa-check-circle me-2"></i><?= htmlspecialchars($message); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>
    <?php if (!empty($warning)): ?>
        <div class="alert alert-warning alert-dismissible fade show" role="alert">
            <i class="fas fa-triangle-exclamation me-2"></i><?= htmlspecialchars($warning); ?>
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
        <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-3">
            <h5 class="mb-0"><i class="fas fa-cash-register me-2"></i>Daily Cash Report</h5>
            <div class="d-flex flex-wrap gap-2 flex-shrink-0">
                <a href="/admin/cash-report/download?date=<?= urlencode($date) ?>" class="btn btn-sm btn-outline-light">
                    <i class="fas fa-file-pdf me-1"></i>Download report
                </a>
            </div>
        </div>
        <div class="card-body">

            <!-- Day picker -->
            <form method="GET" action="/admin/cash-report" class="filter-bar">
                <div class="filter-field">
                    <label for="date" class="form-label">Cash day</label>
                    <input type="date" class="form-control" id="date" name="date"
                           max="<?= htmlspecialchars($today) ?>"
                           value="<?= htmlspecialchars($date) ?>">
                </div>
                <div class="filter-actions">
                    <button type="submit" class="btn btn-primary filter-btn-align">
                        <i class="fas fa-search me-1"></i>View
                    </button>
                    <a href="/admin/cash-report" class="btn btn-secondary filter-btn-align">
                        <i class="fas fa-calendar-day me-1"></i>Today
                    </a>
                </div>
            </form>
            <div class="small text-muted mt-2 mb-3">
                <i class="fas fa-circle-info me-1"></i>
                Cash is counted against the day it was entered into the system. Only today can be
                closed &mdash; earlier days need no lock, because a payment always lands on the day
                it is recorded.
            </div>

            <hr>

            <!-- Status banner: the single most important thing on this page -->
            <?php if ($isClosed): ?>
                <div class="alert alert-success d-flex flex-wrap align-items-center justify-content-between gap-3">
                    <div>
                        <i class="fas fa-lock me-2"></i>
                        <strong>Cash for <?= htmlspecialchars(date('j M Y', strtotime($date))) ?> is closed.</strong>
                        Counted and closed by <strong><?= htmlspecialchars($closure['closed_by_name']) ?></strong>
                        on <?= htmlspecialchars(date('j M Y \a\t g:i a', strtotime($closure['closed_at']))) ?>
                        &mdash; <?= (int)$closure['payment_count'] ?> payment(s),
                        <?= $cur . number_format((float)$closure['total_amount'], 3) ?> counted.
                        <?php if ($isToday): ?>
                            <br><span class="small">No further cash payments can be recorded today. Benefit Pay and the other methods are unaffected.</span>
                        <?php endif; ?>
                    </div>
                    <?php if ($isSuperAdmin): ?>
                        <button type="button" class="btn btn-sm btn-warning flex-shrink-0"
                                data-bs-toggle="modal" data-bs-target="#reopenModal">
                            <i class="fas fa-lock-open me-1"></i>Reopen this day
                        </button>
                    <?php endif; ?>
                </div>
            <?php elseif ($wasReopened): ?>
                <div class="alert alert-warning">
                    <i class="fas fa-lock-open me-2"></i>
                    <strong>This day was closed and then reopened.</strong>
                    Closed by <?= htmlspecialchars($closure['closed_by_name']) ?>, reopened by
                    <strong><?= htmlspecialchars($closure['reopened_by_name']) ?></strong>
                    on <?= htmlspecialchars(date('j M Y \a\t g:i a', strtotime($closure['reopened_at']))) ?>.
                    <?php if (!empty($closure['reopen_reason'])): ?>
                        Reason: <em><?= htmlspecialchars($closure['reopen_reason']) ?></em>.
                    <?php endif; ?>
                    <?php if ($isToday): ?>
                        Cash payments are being accepted again and the day needs closing a second time.
                    <?php endif; ?>
                </div>
            <?php elseif ($isToday): ?>
                <div class="alert alert-info">
                    <i class="fas fa-unlock me-2"></i>
                    <strong>Today's cash is open.</strong> Cash payments can still be recorded.
                    Count the drawer, check it against the total below, then close the day.
                </div>
            <?php else: ?>
                <div class="alert alert-secondary">
                    <i class="fas fa-clock-rotate-left me-2"></i>
                    <?= htmlspecialchars(date('j M Y', strtotime($date))) ?> was never closed.
                    That is harmless &mdash; no new cash can be recorded against a day that has
                    already passed. Only today can be closed.
                </div>
            <?php endif; ?>

            <!-- Totals -->
            <div class="row g-3 mb-4">
                <div class="col-6 col-lg-3">
                    <div class="border rounded p-3 h-100">
                        <div class="text-muted small text-uppercase">Cash Payments</div>
                        <div class="fs-4 fw-bold"><?= (int)$totals['count'] ?></div>
                    </div>
                </div>
                <div class="col-6 col-lg-3">
                    <div class="border rounded p-3 h-100">
                        <div class="text-muted small text-uppercase">Students</div>
                        <div class="fs-4 fw-bold"><?= (int)$totals['students'] ?></div>
                    </div>
                </div>
                <div class="col-6 col-lg-3">
                    <div class="border rounded p-3 h-100">
                        <div class="text-muted small text-uppercase">First &ndash; Last</div>
                        <div class="fs-6 fw-bold">
                            <?= $totals['first_at']
                                ? htmlspecialchars(date('g:i a', strtotime($totals['first_at'])) . ' – ' . date('g:i a', strtotime($totals['last_at'])))
                                : '&mdash;' ?>
                        </div>
                    </div>
                </div>
                <div class="col-6 col-lg-3">
                    <div class="border rounded p-3 h-100 bg-light">
                        <div class="text-muted small text-uppercase">Total Cash</div>
                        <div class="fs-4 fw-bold text-success"><?= $cur . number_format((float)$totals['total'], 3) ?></div>
                        <?php
                            // Only worth showing when the drawer and the charges differ.
                            $adv  = (float)($totals['advance_taken'] ?? 0);
                            $used = (float)($totals['credit_used'] ?? 0);
                        ?>
                        <?php if ($adv > 0.0005 || $used > 0.0005): ?>
                            <div class="small text-muted mt-1" style="line-height:1.5">
                                Charges <?= $cur . number_format((float)($totals['payments_total'] ?? 0), 3) ?>
                                <?php if ($adv > 0.0005): ?>
                                    <span class="d-block text-success">+ <?= $cur . number_format($adv, 3) ?> taken as advance</span>
                                <?php endif; ?>
                                <?php if ($used > 0.0005): ?>
                                    <span class="d-block text-warning-emphasis">&minus; <?= $cur . number_format($used, 3) ?> paid from credit</span>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <?php if (!empty($breakdown)): ?>
                <div class="mb-4">
                    <?php foreach ($breakdown as $b): ?>
                        <span class="badge bg-light text-dark border me-2 mb-2 p-2">
                            <?= htmlspecialchars($b['label']) ?>:
                            <strong><?= $cur . number_format($b['total'], 3) ?></strong>
                            <span class="text-muted">(<?= (int)$b['count'] ?>)</span>
                        </span>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <!-- The close action -->
            <?php if ($isToday && !$isClosed): ?>
                <div class="d-flex flex-wrap gap-2 align-items-center mb-4">
                    <button type="button" class="btn btn-danger btn-lg"
                            data-bs-toggle="modal" data-bs-target="#closeCashModal"
                            <?= $totals['count'] === 0 ? 'disabled' : '' ?>>
                        <i class="fas fa-lock me-2"></i>Close cash and download report
                    </button>
                    <?php if ($totals['count'] === 0): ?>
                        <span class="text-muted small">
                            No cash has been received today yet, so there is nothing to close.
                        </span>
                    <?php else: ?>
                        <span class="text-muted small">
                            This cannot be undone by a regular administrator.
                        </span>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            <!-- The day's cash -->
            <h6 class="mb-2">Cash received on <?= htmlspecialchars(date('l, j M Y', strtotime($date))) ?></h6>
            <?php if (empty($payments)): ?>
                <div class="alert alert-light border text-center text-muted">
                    No cash was received on this day.
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover align-middle">
                        <thead class="table-light">
                            <tr>
                                <th>Time</th>
                                <th>Ref #</th>
                                <th>GR</th>
                                <th>Student</th>
                                <th>Parent</th>
                                <th>Collected for</th>
                                <th>Period</th>
                                <th>Received by</th>
                                <th class="text-end">Cash received</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($payments as $p): ?>
                                <?php
                                    $paidFor = $p['payment_type'] === 'subscription'
                                        ? ($p['subscription_name'] ?? 'Subscription')
                                        : ($p['misc_fee_name'] ?: ($p['misc_fee_description'] ?: ucfirst(str_replace('_', ' ', (string)$p['payment_type']))));

                                    $period = $p['month']
                                        ? date('M', mktime(0, 0, 0, (int)$p['month'], 10)) . ' ' . $p['year']
                                        : ($p['year'] ?: '—');
                                ?>
                                <tr>
                                    <td><?= htmlspecialchars(date('g:i a', strtotime($p['creation_date']))) ?></td>
                                    <td><?= (int)$p['idPayment'] ?></td>
                                    <td><strong><?= htmlspecialchars($p['gRNumber'] ?? '') ?></strong></td>
                                    <td><?= htmlspecialchars($p['student_name'] ?? '') ?></td>
                                    <td><?= htmlspecialchars($p['parent_name'] ?? '') ?></td>
                                    <td><?= htmlspecialchars($paidFor) ?></td>
                                    <td><?= htmlspecialchars($period) ?></td>
                                    <td><?= htmlspecialchars($p['recorded_by'] ?? '—') ?></td>
                                    <td class="text-end">
                                        <span class="fw-bold"><?= $cur . number_format((float)($p['cash_in'] ?? $p['amount']), 3) ?></span>
                                        <?php if (($p['advance_taken'] ?? 0) > 0.0005): ?>
                                            <span class="d-block small text-success">
                                                incl. <?= $cur . number_format((float)$p['advance_taken'], 3) ?> advance credit
                                            </span>
                                            <span class="d-block small text-muted">
                                                charge <?= $cur . number_format((float)$p['amount'], 3) ?>
                                            </span>
                                        <?php elseif (($p['credit_used'] ?? 0) > 0.0005): ?>
                                            <span class="d-block small text-warning-emphasis">
                                                <?= $cur . number_format((float)$p['credit_used'], 3) ?> paid from credit
                                            </span>
                                            <span class="d-block small text-muted">
                                                charge <?= $cur . number_format((float)$p['amount'], 3) ?>
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                        <tfoot>
                            <tr class="table-light">
                                <th colspan="8" class="text-end">Total</th>
                                <th class="text-end"><?= $cur . number_format((float)$totals['total'], 3) ?></th>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            <?php endif; ?>

            <!-- Recent days -->
            <h6 class="mt-4 mb-2">Last 14 days</h6>
            <div class="table-responsive">
                <table class="table table-sm align-middle">
                    <thead class="table-light">
                        <tr>
                            <th>Day</th>
                            <th class="text-end">Payments</th>
                            <th class="text-end">Cash</th>
                            <th>Status</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($recentDays as $d): ?>
                            <tr class="<?= $d['date'] === $date ? 'table-active' : '' ?>">
                                <td><?= htmlspecialchars(date('D, j M Y', strtotime($d['date']))) ?></td>
                                <td class="text-end"><?= (int)$d['count'] ?></td>
                                <td class="text-end"><?= $cur . number_format($d['total'], 3) ?></td>
                                <td>
                                    <?php if ($d['is_closed']): ?>
                                        <span class="badge bg-success"><i class="fas fa-lock me-1"></i>Closed</span>
                                        <span class="text-muted small ms-1"><?= htmlspecialchars($d['closed_by_name'] ?? '') ?></span>
                                    <?php elseif ($d['was_reopened']): ?>
                                        <span class="badge bg-warning text-dark"><i class="fas fa-lock-open me-1"></i>Reopened</span>
                                    <?php elseif ($d['date'] === $today): ?>
                                        <span class="badge bg-info text-dark">Open</span>
                                    <?php else: ?>
                                        <span class="badge bg-secondary">Not closed</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end">
                                    <a href="/admin/cash-report?date=<?= urlencode($d['date']) ?>" class="btn btn-sm btn-outline-primary">View</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

        </div>
    </div>
</div>

<!-- ===================== Close confirmation ===================== -->
<?php if ($isToday && !$isClosed): ?>
<div class="modal fade" id="closeCashModal" tabindex="-1" aria-labelledby="closeCashLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header bg-danger text-white">
                <h5 class="modal-title" id="closeCashLabel">
                    <i class="fas fa-lock me-2"></i>Close cash for <?= htmlspecialchars(date('j M Y', strtotime($date))) ?>
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form method="POST" action="/admin/cash-report/close">
                <?= \App\Core\Csrf::field() ?>
                <input type="hidden" name="date" value="<?= htmlspecialchars($date) ?>">
                <div class="modal-body">

                    <p class="mb-3">You are about to close the cash drawer for
                        <strong><?= htmlspecialchars(date('l, j F Y', strtotime($date))) ?></strong>.</p>

                    <div class="alert alert-secondary mb-3">
                        <div class="d-flex justify-content-between">
                            <span>Cash payments counted</span>
                            <strong><?= (int)$totals['count'] ?></strong>
                        </div>
                        <div class="d-flex justify-content-between">
                            <span>Total cash to hand over</span>
                            <strong class="fs-5"><?= $cur . number_format((float)$totals['total'], 3) ?></strong>
                        </div>
                    </div>

                    <p class="fw-semibold mb-1">What happens when you close:</p>
                    <ul class="mb-3">
                        <li><strong>No more cash can be recorded today.</strong> The Cash option
                            disappears from the payment screen for every administrator until midnight.</li>
                        <li>Benefit Pay, bank transfer and online payments are <strong>not</strong> affected.</li>
                        <li>The totals above are saved as the day's official figures, so a later
                            correction cannot quietly change what you signed off on.</li>
                        <li>Your report downloads immediately, and stays downloadable from this page.</li>
                        <li>A regular administrator <strong>cannot undo this</strong>. Only a super-admin
                            can reopen the day, and doing so is recorded in the activity log.</li>
                    </ul>

                    <div class="alert alert-warning mb-3">
                        <i class="fas fa-triangle-exclamation me-1"></i>
                        Count the physical cash first. If it does not match
                        <strong><?= $cur . number_format((float)$totals['total'], 3) ?></strong>,
                        resolve the difference <em>before</em> closing.
                    </div>

                    <label for="confirm_date" class="form-label">
                        Type <code><?= htmlspecialchars($date) ?></code> to confirm:
                    </label>
                    <input type="text" class="form-control" id="confirm_date" name="confirm_date"
                           placeholder="YYYY-MM-DD" autocomplete="off" required>
                    <div class="form-text">This is here so the day cannot be closed by a stray click.</div>

                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-danger" id="confirmCloseBtn" disabled>
                        <i class="fas fa-lock me-1"></i>Close cash and download report
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- ===================== Reopen (super-admin) ===================== -->
<?php if ($isClosed && $isSuperAdmin): ?>
<div class="modal fade" id="reopenModal" tabindex="-1" aria-labelledby="reopenLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header bg-warning">
                <h5 class="modal-title" id="reopenLabel">
                    <i class="fas fa-lock-open me-2"></i>Reopen <?= htmlspecialchars(date('j M Y', strtotime($date))) ?>
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form method="POST" action="/admin/cash-report/reopen">
                <?= \App\Core\Csrf::field() ?>
                <input type="hidden" name="date" value="<?= htmlspecialchars($date) ?>">
                <div class="modal-body">
                    <p>Reopening lets cash be recorded against this day again. The original closing
                       figures are kept, and the day will show as reopened on the report and in the
                       activity log.</p>
                    <label for="reason" class="form-label">Reason <span class="text-danger">*</span></label>
                    <input type="text" class="form-control" id="reason" name="reason" maxlength="255"
                           placeholder="e.g. closed by mistake before the last payment was entered" required>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-warning"><i class="fas fa-lock-open me-1"></i>Reopen day</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<script>
(function () {
    // The confirm button stays disabled until the typed date matches exactly.
    var input = document.getElementById('confirm_date');
    var btn   = document.getElementById('confirmCloseBtn');
    if (input && btn) {
        var expected = <?= json_encode($date) ?>;
        input.addEventListener('input', function () {
            btn.disabled = input.value.trim() !== expected;
        });
    }

    <?php if ($autoDownload): ?>
    // The day has just been closed. Fetch the report once, without navigating away
    // from the confirmation the admin needs to read.
    window.setTimeout(function () {
        var f = document.createElement('iframe');
        f.style.display = 'none';
        f.src = '/admin/cash-report/download?date=<?= urlencode($autoDownload) ?>';
        document.body.appendChild(f);
    }, 400);
    <?php endif; ?>
})();
</script>
