<?php
/**
 * Merge preview.
 *
 * @var array $plan
 * @var int $source, $target
 * @var array $history
 */
$cur = APP_CURRENCY_SYMBOL;
$s = $plan['source'];
$t = $plan['target'];
$canMerge = empty($plan['blockers']) && !empty($s) && !empty($t);

$monthName = static fn($m): string => $m ? date('M', mktime(0, 0, 0, (int)$m, 1)) : '—';
$swapUrl = '/admin/data-health/merge?source=' . (int)$target . '&target=' . (int)$source;
?>

<div class="container-fluid">

    <?php if (!empty($error)): ?>
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            <i class="fas fa-circle-exclamation me-2"></i><?= htmlspecialchars($error); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <div class="card">
        <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-3">
            <h5 class="mb-0"><i class="fas fa-code-merge me-2"></i>Merge Student Records</h5>
            <div class="d-flex flex-wrap gap-2 flex-shrink-0">
                <a href="/admin/data-health/duplicate-students" class="btn btn-sm btn-outline-light">
                    <i class="fas fa-arrow-left me-1"></i>Back to duplicates
                </a>
            </div>
        </div>
        <div class="card-body">

            <?php if (empty($s) || empty($t)): ?>
                <div class="alert alert-danger">One of these records could not be found.</div>
            <?php else: ?>

            <div class="row g-3 mb-4">
                <div class="col-12 col-lg-5">
                    <div class="card border-danger h-100">
                        <div class="card-header bg-danger text-white">
                            <i class="fas fa-box-archive me-1"></i>Will be retired
                        </div>
                        <div class="card-body">
                            <div class="fs-4 fw-bold">GR <?= htmlspecialchars((string)$s['gRNumber']) ?></div>
                            <div><?= htmlspecialchars(trim((string)$s['name'])) ?></div>
                            <div class="small text-muted mt-2">
                                Student #<?= (int)$s['idStudent'] ?> &middot;
                                CPR <?= htmlspecialchars((string)$s['cpr']) ?><br>
                                Parent: <?= htmlspecialchars((string)($s['parent_name'] ?? '—')) ?>
                                (#<?= (int)$s['idParents'] ?>)<br>
                                Created <?= htmlspecialchars(substr((string)$s['creation_date'], 0, 10)) ?>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-12 col-lg-2 d-flex align-items-center justify-content-center">
                    <div class="text-center">
                        <i class="fas fa-arrow-right fa-2x text-muted d-none d-lg-block"></i>
                        <i class="fas fa-arrow-down fa-2x text-muted d-lg-none"></i>
                        <div class="mt-2">
                            <a href="<?= htmlspecialchars($swapUrl) ?>" class="btn btn-sm btn-outline-secondary">
                                <i class="fas fa-right-left me-1"></i>Swap
                            </a>
                        </div>
                    </div>
                </div>

                <div class="col-12 col-lg-5">
                    <div class="card border-success h-100">
                        <div class="card-header bg-success text-white">
                            <i class="fas fa-user-check me-1"></i>Will survive
                        </div>
                        <div class="card-body">
                            <div class="fs-4 fw-bold">GR <?= htmlspecialchars((string)$t['gRNumber']) ?></div>
                            <div><?= htmlspecialchars(trim((string)$t['name'])) ?></div>
                            <div class="small text-muted mt-2">
                                Student #<?= (int)$t['idStudent'] ?> &middot;
                                CPR <?= htmlspecialchars((string)$t['cpr']) ?><br>
                                Parent: <?= htmlspecialchars((string)($t['parent_name'] ?? '—')) ?>
                                (#<?= (int)$t['idParents'] ?>)<br>
                                Created <?= htmlspecialchars(substr((string)$t['creation_date'], 0, 10)) ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <?php foreach ($plan['blockers'] as $b): ?>
                <div class="alert alert-danger">
                    <i class="fas fa-ban me-1"></i><strong>Cannot merge.</strong> <?= htmlspecialchars($b) ?>
                </div>
            <?php endforeach; ?>

            <?php foreach ($plan['warnings'] as $w): ?>
                <div class="alert alert-warning">
                    <i class="fas fa-triangle-exclamation me-1"></i><?= htmlspecialchars($w) ?>
                </div>
            <?php endforeach; ?>

            <?php if (!empty($plan['collisions'])): ?>
                <div class="card border-danger mb-4">
                    <div class="card-header bg-danger text-white">
                        Months paid on <em>both</em> records
                    </div>
                    <div class="table-responsive">
                        <table class="table table-sm mb-0">
                            <thead class="table-light">
                                <tr><th>Plan</th><th>Month</th>
                                    <th class="text-end">Paid on GR <?= htmlspecialchars((string)$s['gRNumber']) ?></th>
                                    <th class="text-end">Paid on GR <?= htmlspecialchars((string)$t['gRNumber']) ?></th></tr>
                            </thead>
                            <tbody>
                            <?php foreach ($plan['collisions'] as $c): ?>
                                <tr>
                                    <td><?= htmlspecialchars((string)$c['plan_name']) ?></td>
                                    <td><?= $monthName($c['month']) . ' ' . (int)$c['year'] ?></td>
                                    <td class="text-end"><?= $cur . number_format((float)$c['source_paid'], 3) ?></td>
                                    <td class="text-end"><?= $cur . number_format((float)$c['target_paid'], 3) ?></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <div class="card-body">
                        <p class="mb-0 small">
                            Both records hold a payment for these months. Merging would put two payments
                            on one month, which is the duplicate the fee engine cannot represent. Settle
                            these first &mdash; refund the surplus, or void the extra payment row &mdash;
                            then come back.
                        </p>
                    </div>
                </div>
            <?php endif; ?>

            <?php $billTwice = array_filter($plan['overlaps'] ?? [], fn($o) => $o['same_plan'] === 0); ?>
            <?php if ($billTwice): ?>
                <div class="card border-danger mb-4">
                    <div class="card-header bg-danger text-white">
                        Subscriptions covering the same months on different plans
                    </div>
                    <div class="table-responsive">
                        <table class="table table-sm mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>On GR <?= htmlspecialchars((string)$s['gRNumber']) ?></th>
                                    <th>On GR <?= htmlspecialchars((string)$t['gRNumber']) ?></th>
                                    <th class="text-end">Months double-billed</th>
                                </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($billTwice as $o): ?>
                                <tr>
                                    <td>
                                        <?= htmlspecialchars((string)$o['source_plan']) ?>
                                        <div class="small text-muted">
                                            <?= htmlspecialchars(substr((string)$o['source_from'], 0, 10)) ?> &rarr;
                                            <?= htmlspecialchars(substr((string)$o['source_to'], 0, 10) ?: 'open') ?>
                                            (sub #<?= (int)$o['source_sub'] ?>)
                                        </div>
                                    </td>
                                    <td>
                                        <?= htmlspecialchars((string)$o['target_plan']) ?>
                                        <div class="small text-muted">
                                            <?= htmlspecialchars(substr((string)$o['target_from'], 0, 10)) ?> &rarr;
                                            <?= htmlspecialchars(substr((string)$o['target_to'], 0, 10) ?: 'open') ?>
                                            (sub #<?= (int)$o['target_sub'] ?>)
                                        </div>
                                    </td>
                                    <td class="text-end fw-bold"><?= (int)$o['overlap_months'] ?></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <div class="card-body">
                        <p class="mb-0 small">
                            Fees are charged per plan per month, so once one child holds both of
                            these they are billed twice for every month the two overlap &mdash; the
                            merge would appear to invent pending months out of nowhere. Open the
                            surviving student, end or deactivate whichever subscription is wrong,
                            then come back. Two subscriptions on the <em>same</em> plan are fine;
                            those are already charged once.
                        </p>
                    </div>
                </div>
            <?php endif; ?>

            <h6>What would move</h6>
            <?php if (empty($plan['moves'])): ?>
                <div class="alert alert-info">
                    GR <?= htmlspecialchars((string)$s['gRNumber']) ?> carries no records at all. Merging
                    simply retires it and points it at GR <?= htmlspecialchars((string)$t['gRNumber']) ?>.
                </div>
            <?php else: ?>
                <div class="table-responsive mb-3">
                    <table class="table table-sm align-middle">
                        <thead class="table-light"><tr><th>Table</th><th class="text-end">Rows repointed</th></tr></thead>
                        <tbody>
                        <?php foreach ($plan['moves'] as $table => $n): ?>
                            <tr><td><code><?= htmlspecialchars($table) ?></code></td>
                                <td class="text-end"><?= (int)$n ?></td></tr>
                        <?php endforeach; ?>
                        </tbody>
                        <tfoot><tr class="table-light">
                            <th>Total</th><th class="text-end"><?= (int)$plan['total'] ?></th>
                        </tr></tfoot>
                    </table>
                </div>
            <?php endif; ?>

            <div class="alert alert-secondary">
                <strong>What happens:</strong>
                <ul class="mb-0 mt-2">
                    <li>Every record above is repointed to GR <?= htmlspecialchars((string)$t['gRNumber']) ?>
                        &mdash; payments, subscriptions, attendance, credit and all.</li>
                    <li>GR <?= htmlspecialchars((string)$s['gRNumber']) ?> is <strong>retired, not deleted</strong>.
                        Opening it will redirect here rather than saying "student not found".</li>
                    <li>The surviving record keeps its own name, CPR and parent. Nothing is overwritten.</li>
                    <li>It all happens in one transaction: either everything moves, or nothing does.</li>
                    <li>There is <strong>no undo button</strong>. What moved is recorded, so it could be
                        unpicked by hand, but the app will not do it for you.</li>
                </ul>
            </div>

            <?php if ($canMerge): ?>
                <form method="POST" action="/admin/data-health/merge" class="mt-4">
                    <?= \App\Core\Csrf::field() ?>
                    <input type="hidden" name="source" value="<?= (int)$s['idStudent'] ?>">
                    <input type="hidden" name="target" value="<?= (int)$t['idStudent'] ?>">

                    <div class="row g-3 align-items-end">
                        <div class="col-12 col-md-4">
                            <label for="confirm_gr" class="form-label">
                                Type <code><?= htmlspecialchars((string)$s['gRNumber']) ?></code>
                                &mdash; the GR being retired
                            </label>
                            <input type="text" class="form-control" id="confirm_gr" name="confirm_gr"
                                   placeholder="GR number" autocomplete="off" required>
                        </div>
                        <div class="col-12 col-md-5">
                            <label for="note" class="form-label">Note (optional)</label>
                            <input type="text" class="form-control" id="note" name="note" maxlength="255"
                                   placeholder="e.g. confirmed with the parent on the phone">
                        </div>
                        <div class="col-12 col-md-3">
                            <button type="submit" class="btn btn-danger w-100" id="mergeBtn" disabled>
                                <i class="fas fa-code-merge me-1"></i>Merge records
                            </button>
                        </div>
                    </div>
                </form>
            <?php endif; ?>

            <?php endif; ?>

            <?php if (!empty($history)): ?>
                <hr class="my-4">
                <h6>Merges already done</h6>
                <div class="table-responsive">
                    <table class="table table-sm align-middle">
                        <thead class="table-light">
                            <tr><th>When</th><th>Retired</th><th>Into</th><th>Rows</th><th>By</th><th>Note</th></tr>
                        </thead>
                        <tbody>
                        <?php foreach ($history as $h): ?>
                            <?php $mv = json_decode((string)$h['moved'], true) ?: []; ?>
                            <tr>
                                <td><small><?= htmlspecialchars(substr((string)$h['performed_at'], 0, 16)) ?></small></td>
                                <td>GR <?= htmlspecialchars((string)$h['source_gr']) ?></td>
                                <td>GR <?= htmlspecialchars((string)$h['target_gr']) ?></td>
                                <td><?= array_sum($mv) ?></td>
                                <td><small><?= htmlspecialchars((string)$h['performed_by_name']) ?></small></td>
                                <td><small class="text-muted"><?= htmlspecialchars((string)$h['note']) ?></small></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>

        </div>
    </div>
</div>

<script>
(function () {
    // The button stays disabled until the retired GR is typed exactly.
    var input = document.getElementById('confirm_gr');
    var btn   = document.getElementById('mergeBtn');
    if (!input || !btn) return;
    var expected = <?= json_encode((string)($s['gRNumber'] ?? '')) ?>;
    input.addEventListener('input', function () {
        btn.disabled = input.value.trim() !== expected;
    });
})();
</script>
