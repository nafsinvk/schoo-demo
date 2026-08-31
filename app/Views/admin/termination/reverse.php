<?php
/**
 * Reverse a termination.
 *
 * @var array $plan
 * @var int $id
 */
$r = $plan['request'] ?? null;
$exact = !empty($plan['exact']);
$snapshot = $plan['snapshot'] ?? null;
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
            <h5 class="mb-0"><i class="fas fa-rotate-left me-2"></i>Reverse a Termination</h5>
            <a href="/admin/terminations" class="btn btn-sm btn-outline-light">
                <i class="fas fa-arrow-left me-1"></i>Back
            </a>
        </div>
        <div class="card-body">

            <?php if (empty($plan['ok'])): ?>
                <div class="alert alert-danger">
                    <i class="fas fa-ban me-1"></i><?= htmlspecialchars((string)$plan['reason']) ?>
                </div>
            <?php else: ?>

                <div class="row g-3 mb-4">
                    <div class="col-12 col-lg-6">
                        <div class="border rounded p-3 h-100">
                            <div class="text-muted small text-uppercase">Student</div>
                            <div class="fs-5 fw-bold">
                                <?= htmlspecialchars(trim((string)$r['student_name'])) ?>
                                <span class="text-muted">(GR <?= htmlspecialchars((string)$r['gRNumber']) ?>)</span>
                            </div>
                            <div class="small text-muted mt-1">
                                Parent: <?= htmlspecialchars((string)($r['parent_name'] ?? '—')) ?>
                            </div>
                        </div>
                    </div>
                    <div class="col-12 col-lg-6">
                        <div class="border rounded p-3 h-100">
                            <div class="text-muted small text-uppercase">Termination being undone</div>
                            <div class="fs-5 fw-bold">
                                Effective <?= htmlspecialchars(date('j M Y', strtotime((string)$r['effective_end_date']))) ?>
                            </div>
                            <div class="small text-muted mt-1">
                                Requested by <?= htmlspecialchars((string)$r['requested_by']) ?>,
                                approved <?= htmlspecialchars(substr((string)$r['reviewed_at'], 0, 10)) ?>
                                <?php if (!empty($r['parent_notified'])): ?>
                                    &middot; <span class="text-warning">parent was notified at the time</span>
                                <?php else: ?>
                                    &middot; parent was never notified
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="alert alert-success">
                    <i class="fas fa-comment-slash me-1"></i>
                    <strong>No message will be sent to the parent.</strong> A reversal corrects our own
                    mistake; telling a family their child was terminated and then un-terminated causes
                    alarm about something that should never have happened.
                </div>

                <?php if ($exact): ?>
                    <div class="alert alert-info">
                        <i class="fas fa-clock-rotate-left me-1"></i>
                        <strong>Exact restore available.</strong> The dates this termination overwrote were
                        saved, so every enrolment goes back precisely as it was. Nothing is guessed.
                    </div>

                    <?php if (!empty($snapshot['subscriptions']) || !empty($snapshot['classes'])): ?>
                        <div class="table-responsive mb-3">
                            <table class="table table-sm align-middle">
                                <thead class="table-light">
                                    <tr><th>Record</th><th>Will be restored to</th></tr>
                                </thead>
                                <tbody>
                                <?php foreach (($snapshot['subscriptions'] ?? []) as $sid => $end): ?>
                                    <tr>
                                        <td>Subscription #<?= htmlspecialchars((string)$sid) ?></td>
                                        <td><?= $end ? htmlspecialchars(date('j M Y', strtotime((string)$end)))
                                                     : '<span class="text-muted">open-ended</span>' ?></td>
                                    </tr>
                                <?php endforeach; ?>
                                <?php foreach (($snapshot['classes'] ?? []) as $key => $end): ?>
                                    <tr>
                                        <td>Class enrolment <?= htmlspecialchars((string)$key) ?></td>
                                        <td><?= $end ? htmlspecialchars(date('j M Y', strtotime((string)$end)))
                                                     : '<span class="text-muted">open-ended</span>' ?></td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                <?php else: ?>
                    <div class="alert alert-warning">
                        <i class="fas fa-triangle-exclamation me-1"></i>
                        <strong>No saved restore point.</strong> This termination was applied before the
                        system started recording what it overwrote, so the original end dates are not
                        recoverable from the database. Tell it what the enrolment should run to instead
                        &mdash; usually the end of the academic year.
                    </div>
                <?php endif; ?>

                <h6>What this termination closed</h6>
                <?php if (empty($plan['subscriptions']) && empty($plan['classes'])): ?>
                    <div class="alert alert-secondary">
                        Nothing. This student had no open subscription or class enrolment when the
                        termination was applied, so reversing it only clears the termination record.
                    </div>
                <?php else: ?>
                    <div class="table-responsive mb-3">
                        <table class="table table-sm align-middle">
                            <thead class="table-light"><tr><th>Record</th><th>Currently ends</th></tr></thead>
                            <tbody>
                            <?php foreach ($plan['subscriptions'] as $s): ?>
                                <tr><td>Subscription #<?= (int)$s['id'] ?></td>
                                    <td><?= htmlspecialchars(date('j M Y', strtotime((string)$s['endDate']))) ?></td></tr>
                            <?php endforeach; ?>
                            <?php foreach ($plan['classes'] as $c): ?>
                                <tr><td>Class <?= (int)$c['idClasses'] ?> (<?= htmlspecialchars((string)$c['year']) ?>)</td>
                                    <td><?= htmlspecialchars(date('j M Y', strtotime((string)$c['endDate']))) ?></td></tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>

                <div class="alert alert-secondary">
                    <strong>What happens:</strong>
                    <ul class="mb-0 mt-2">
                        <li>Enrolments reopen, so the student starts being billed again from the
                            reopened period. <strong>No payment or receipt is touched.</strong></li>
                        <li>The termination record is kept and marked <em>reversed</em>, with your name
                            and reason. Nothing is deleted.</li>
                        <li>It happens in one transaction: either everything is restored, or nothing is.</li>
                        <li>The parent is not contacted.</li>
                    </ul>
                </div>

                <form method="POST" action="/admin/terminations/<?= (int)$id ?>/reverse" class="mt-4">
                    <?= \App\Core\Csrf::field() ?>

                    <div class="row g-3">
                        <?php if (!$exact): ?>
                            <div class="col-12 col-md-4">
                                <label for="restore_to" class="form-label">Restore enrolment end date to</label>
                                <input type="date" class="form-control" id="restore_to" name="restore_to">
                            </div>
                            <div class="col-12 col-md-3 d-flex align-items-end">
                                <div class="form-check mb-2">
                                    <input class="form-check-input" type="checkbox" id="open_ended" name="open_ended" value="1">
                                    <label class="form-check-label" for="open_ended">Leave open-ended</label>
                                </div>
                            </div>
                        <?php endif; ?>

                        <div class="col-12 col-md-5">
                            <label for="reversal_reason" class="form-label">
                                Reason <span class="text-danger">*</span>
                            </label>
                            <input type="text" class="form-control" id="reversal_reason" name="reversal_reason"
                                   maxlength="255" required
                                   placeholder="e.g. terminated on the wrong record — duplicate GR">
                        </div>

                        <div class="col-12 col-md-4">
                            <label for="confirm" class="form-label">Type <code>REVERSE</code> to confirm</label>
                            <input type="text" class="form-control" id="confirm" name="confirm"
                                   autocomplete="off" placeholder="REVERSE" required>
                        </div>

                        <div class="col-12">
                            <button type="submit" class="btn btn-danger" id="reverseBtn" disabled>
                                <i class="fas fa-rotate-left me-1"></i>Reverse this termination
                            </button>
                        </div>
                    </div>
                </form>

            <?php endif; ?>

        </div>
    </div>
</div>

<script>
(function () {
    var confirmBox = document.getElementById('confirm');
    var reason     = document.getElementById('reversal_reason');
    var btn        = document.getElementById('reverseBtn');
    if (!confirmBox || !btn) return;

    function refresh() {
        btn.disabled = confirmBox.value.trim() !== 'REVERSE' || reason.value.trim() === '';
    }
    confirmBox.addEventListener('input', refresh);
    reason.addEventListener('input', refresh);

    // Ticking "leave open-ended" clears the date, so the two cannot disagree.
    var openEnded = document.getElementById('open_ended');
    var restoreTo = document.getElementById('restore_to');
    if (openEnded && restoreTo) {
        openEnded.addEventListener('change', function () {
            restoreTo.disabled = openEnded.checked;
            if (openEnded.checked) restoreTo.value = '';
        });
    }
})();
</script>
