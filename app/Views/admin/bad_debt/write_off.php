<?php
/**
 * Write off a student's arrears up to a chosen month.
 *
 * @var array $student, $preview, $existing
 * @var string $upTo
 */
$cur = APP_CURRENCY_SYMBOL;
$live = array_values(array_filter($existing, fn($e) => $e['reversed_at'] === null));
$liveTotal = array_sum(array_map(fn($e) => (float)$e['amount'], $live));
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
        <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-3">
            <h5 class="mb-0"><i class="fas fa-file-invoice-dollar me-2"></i>Write Off Bad Debt</h5>
            <div class="d-flex flex-wrap gap-2 flex-shrink-0">
                <a href="/admin/fees/student/<?= (int)$student['idStudent'] ?>" class="btn btn-sm btn-outline-light">
                    <i class="fas fa-user me-1"></i>Student
                </a>
                <a href="/admin/bad-debt" class="btn btn-sm btn-outline-light">
                    <i class="fas fa-book me-1"></i>Write-off book
                </a>
            </div>
        </div>
        <div class="card-body">

            <div class="row g-3 mb-4">
                <div class="col-12 col-lg-6">
                    <div class="border rounded p-3 h-100">
                        <div class="text-muted small text-uppercase">Student</div>
                        <div class="fs-5 fw-bold">
                            <?= htmlspecialchars(trim((string)$student['name'])) ?>
                            <span class="text-muted">(GR <?= htmlspecialchars((string)$student['gRNumber']) ?>)</span>
                        </div>
                        <div class="small text-muted">
                            Parent: <?= htmlspecialchars((string)($student['parent_name'] ?? '—')) ?>
                        </div>
                    </div>
                </div>
                <div class="col-12 col-lg-6">
                    <div class="border rounded p-3 h-100 <?= $liveTotal > 0 ? 'bg-light' : '' ?>">
                        <div class="text-muted small text-uppercase">Already written off</div>
                        <div class="fs-5 fw-bold"><?= $cur . number_format($liveTotal, 3) ?></div>
                        <div class="small text-muted"><?= count($live) ?> charge(s)</div>
                    </div>
                </div>
            </div>

            <div class="alert alert-secondary">
                <i class="fas fa-circle-info me-1"></i>
                Writing off is an accounting decision, not forgiveness. <strong>No money moves</strong> —
                no payment is recorded and nothing is deleted. The charge simply stops counting
                towards receivables, so it leaves Pending Fees, the dashboard totals, teachers'
                chasing lists and the WhatsApp reminders. <strong>The parent still sees it and can
                still pay it</strong>, and if they do, that month comes back on the books automatically.
            </div>

            <!-- Choose the cut-off -->
            <form method="GET" action="/admin/bad-debt/student/<?= (int)$student['idStudent'] ?>" class="filter-bar">
                <div class="filter-field filter-field--wide">
                    <label for="up_to" class="form-label">Write off everything owed up to and including</label>
                    <input type="month" class="form-control" id="up_to" name="up_to"
                           value="<?= htmlspecialchars($upTo) ?>">
                </div>
                <div class="filter-actions">
                    <button type="submit" class="btn btn-primary filter-btn-align">
                        <i class="fas fa-eye me-1"></i>Preview
                    </button>
                    <a href="/admin/bad-debt/student/<?= (int)$student['idStudent'] ?>" class="btn btn-secondary filter-btn-align">
                        <i class="fas fa-times me-1"></i>Everything owed
                    </a>
                </div>
            </form>
            <div class="small text-muted mt-2 mb-3">
                Leave the month blank to write off the whole outstanding balance. Setting it keeps
                anything more recent collectable &mdash; which is the point for a student who owes
                both old and current money.
            </div>

            <hr>

            <h6>What would be written off</h6>
            <?php if ($preview['count'] === 0): ?>
                <div class="alert alert-info">
                    Nothing is outstanding for this student in that period
                    <?= $upTo !== '' ? '(up to ' . htmlspecialchars($upTo) . ')' : '' ?>.
                </div>
            <?php else: ?>
                <div class="d-flex flex-wrap gap-4 mb-3">
                    <div><span class="text-muted small text-uppercase d-block">Charges</span>
                         <span class="fs-4 fw-bold"><?= (int)$preview['count'] ?></span></div>
                    <div><span class="text-muted small text-uppercase d-block">Amount</span>
                         <span class="fs-4 fw-bold text-danger"><?= $cur . number_format($preview['total'], 3) ?></span></div>
                </div>

                <div class="table-responsive mb-3" style="max-height:320px;overflow-y:auto">
                    <table class="table table-sm align-middle">
                        <thead class="table-light"><tr><th>Charge</th><th>Plan</th><th class="text-end">Amount</th></tr></thead>
                        <tbody>
                        <?php foreach ($preview['months'] as $m): ?>
                            <tr>
                                <td><?= htmlspecialchars($m['month_name'] . ' ' . $m['year']) ?></td>
                                <td><small class="text-muted"><?= htmlspecialchars((string)$m['subscription_name']) ?></small></td>
                                <td class="text-end"><?= $cur . number_format((float)$m['fee_amount'], 3) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        <?php foreach ($preview['misc'] as $m): ?>
                            <tr>
                                <td><?= htmlspecialchars((string)$m['name']) ?></td>
                                <td><small class="text-muted">one-off charge, due <?= htmlspecialchars(substr((string)$m['due_date'],0,10)) ?></small></td>
                                <td class="text-end"><?= $cur . number_format((float)$m['amount'], 3) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <form method="POST" action="/admin/bad-debt/student/<?= (int)$student['idStudent'] ?>/write-off">
                    <?= \App\Core\Csrf::field() ?>
                    <input type="hidden" name="up_to" value="<?= htmlspecialchars($upTo) ?>">
                    <div class="row g-3 align-items-end">
                        <div class="col-12 col-md-6">
                            <label for="reason" class="form-label">Reason <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="reason" name="reason" maxlength="255" required
                                   placeholder="e.g. left the centre in 2024, no contact after three attempts">
                        </div>
                        <div class="col-12 col-md-3">
                            <label for="confirm" class="form-label">Type <code>WRITE OFF</code></label>
                            <input type="text" class="form-control" id="confirm" name="confirm" autocomplete="off" required>
                        </div>
                        <div class="col-12 col-md-3">
                            <button type="submit" class="btn btn-danger w-100" id="writeOffBtn" disabled>
                                <i class="fas fa-file-invoice-dollar me-1"></i>Write off
                                <?= $cur . number_format($preview['total'], 3) ?>
                            </button>
                        </div>
                    </div>
                </form>
            <?php endif; ?>

            <?php if ($existing): ?>
                <hr class="my-4">
                <h6>Already on the write-off book</h6>
                <div class="table-responsive mb-3">
                    <table class="table table-sm align-middle">
                        <thead class="table-light">
                            <tr><th>Charge</th><th class="text-end">Amount</th><th>Written off</th><th>Reason</th><th>Status</th></tr>
                        </thead>
                        <tbody>
                        <?php foreach ($existing as $e): ?>
                            <tr class="<?= $e['reversed_at'] ? 'table-secondary' : '' ?>">
                                <td>
                                    <?php if ($e['month'] !== null): ?>
                                        <?= htmlspecialchars(date('F Y', mktime(0,0,0,(int)$e['month'],1,(int)$e['year']))) ?>
                                        <small class="text-muted d-block"><?= htmlspecialchars((string)$e['plan_name']) ?></small>
                                    <?php else: ?>
                                        One-off charge #<?= (int)$e['idStudentMiscFee'] ?>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end"><?= $cur . number_format((float)$e['amount'], 3) ?></td>
                                <td><small><?= htmlspecialchars(substr((string)$e['written_off_at'],0,10)) ?>
                                    by <?= htmlspecialchars((string)$e['written_off_by_name']) ?></small></td>
                                <td><small class="text-muted"><?= htmlspecialchars((string)$e['reason']) ?></small></td>
                                <td>
                                    <?php if ($e['reversed_at']): ?>
                                        <span class="badge bg-secondary">Reversed</span>
                                    <?php else: ?>
                                        <span class="badge bg-danger">Written off</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <?php if ($live): ?>
                    <form method="POST" action="/admin/bad-debt/student/<?= (int)$student['idStudent'] ?>/reverse"
                          class="row g-3 align-items-end">
                        <?= \App\Core\Csrf::field() ?>
                        <div class="col-12 col-md-6">
                            <label for="rev_reason" class="form-label">Put it back on the books &mdash; reason <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="rev_reason" name="reason" maxlength="255" required
                                   placeholder="e.g. parent made contact and agreed a payment plan">
                        </div>
                        <div class="col-12 col-md-3">
                            <label for="rev_up_to" class="form-label">Only up to (optional)</label>
                            <input type="month" class="form-control" id="rev_up_to" name="up_to">
                        </div>
                        <div class="col-12 col-md-3">
                            <button type="submit" class="btn btn-warning w-100">
                                <i class="fas fa-rotate-left me-1"></i>Reverse write-off
                            </button>
                        </div>
                    </form>
                <?php endif; ?>
            <?php endif; ?>

        </div>
    </div>
</div>

<script>
(function () {
    var c = document.getElementById('confirm');
    var r = document.getElementById('reason');
    var b = document.getElementById('writeOffBtn');
    if (!c || !b) return;
    function refresh() { b.disabled = c.value.trim() !== 'WRITE OFF' || r.value.trim() === ''; }
    c.addEventListener('input', refresh);
    r.addEventListener('input', refresh);
})();
</script>
