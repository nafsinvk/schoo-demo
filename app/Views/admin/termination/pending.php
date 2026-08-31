<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span><i class="fas fa-user-times me-2"></i>Pending Termination Requests</span>
        <span class="badge bg-warning text-dark"><?= count($pending); ?> Pending</span>
    </div>
    <div class="card-body">

        <?php if (isset($message)): ?>
            <div class="alert alert-success alert-dismissible fade show">
                <?= htmlspecialchars($message); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>
        <?php if (isset($error)): ?>
            <div class="alert alert-danger alert-dismissible fade show">
                <?= htmlspecialchars($error); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>
        <?php if (isset($warning)): ?>
            <div class="alert alert-warning alert-dismissible fade show">
                <?= htmlspecialchars($warning); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <?php if (empty($pending)): ?>
            <p class="text-muted"><i class="fas fa-check-circle me-2 text-success"></i>No pending termination requests.</p>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-hover align-middle">
                    <thead class="table-dark">
                        <tr>
                            <th>Student</th>
                            <th>Parent</th>
                            <th>Requested Date</th>
                            <th>Effective End</th>
                            <th>Reason</th>
                            <th>Submitted</th>
                            <th class="text-center">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($pending as $req): ?>
                            <tr>
                                <td>
                                    <strong><?= htmlspecialchars($req['student_name']); ?></strong><br>
                                    <small class="text-muted">GR: <?= htmlspecialchars($req['gRNumber']); ?></small>
                                    <div>
                                        <a href="/admin/fees/student/<?= $req['idStudent']; ?>" class="btn btn-link btn-sm p-0">
                                            <small>View Fees</small>
                                        </a>
                                    </div>
                                </td>
                                <td>
                                    <?= htmlspecialchars($req['parent_name'] ?? 'N/A'); ?><br>
                                    <small class="text-muted"><?= htmlspecialchars($req['parent_email'] ?? ''); ?></small>
                                </td>
                                <td><?= htmlspecialchars(date('d M Y', strtotime($req['requested_date']))); ?></td>
                                <td>
                                    <strong class="text-danger"><?= htmlspecialchars(date('d M Y', strtotime($req['effective_end_date']))); ?></strong><br>
                                    <small class="text-muted">Last day of <?= date('F Y', strtotime($req['effective_end_date'])); ?></small>
                                </td>
                                <td>
                                    <?php if (!empty($req['reason'])): ?>
                                        <span class="text-muted" style="max-width:200px;display:inline-block"><?= nl2br(htmlspecialchars($req['reason'])); ?></span>
                                    <?php else: ?>
                                        <span class="text-muted">—</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <small><?= htmlspecialchars(date('d M Y', strtotime($req['created_at']))); ?></small>
                                </td>
                                <td class="text-center">
                                    <!-- Approve (opens modal) -->
                                    <button type="button" class="btn btn-success btn-sm mb-1"
                                            data-bs-toggle="modal"
                                            data-bs-target="#approveModal"
                                            data-req-id="<?= $req['id']; ?>"
                                            data-student="<?= htmlspecialchars($req['student_name']); ?>"
                                            data-effective="<?= htmlspecialchars($req['effective_end_date']); ?>">
                                        <i class="fas fa-check me-1"></i>Approve
                                    </button>
                                    <!-- Reject (opens modal) -->
                                    <button type="button" class="btn btn-danger btn-sm"
                                            data-bs-toggle="modal"
                                            data-bs-target="#rejectModal"
                                            data-req-id="<?= $req['id']; ?>"
                                            data-student="<?= htmlspecialchars($req['student_name']); ?>">
                                        <i class="fas fa-times me-1"></i>Reject
                                    </button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- Approve Modal -->
<div class="modal fade" id="approveModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST" id="approveForm">
        <?= \App\Core\Csrf::field() ?>
                <div class="modal-header bg-success text-white">
                    <h5 class="modal-title"><i class="fas fa-check-circle me-2"></i>Approve Termination</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <p>Approving termination for <strong id="approveStudentName"></strong>.</p>

                    <div class="mb-3">
                        <label for="approve_effective_date" class="form-label fw-bold">
                            Effective End Date
                            <small class="text-muted fw-normal">(last day of selected month)</small>
                        </label>
                        <input type="date" class="form-control" id="approve_effective_date"
                               name="effective_end_date" required>
                        <div class="form-text" id="approveEffectiveDisplay">
                            Subscriptions will be closed on: <strong id="approveEffectiveText">—</strong>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label for="approve_admin_comment" class="form-label">
                            Admin Comment <span class="text-muted">(optional — included in parent email)</span>
                        </label>
                        <textarea class="form-control" id="approve_admin_comment" name="admin_comment"
                                  rows="3" placeholder="e.g. Please ensure all outstanding fees are settled by end of month."></textarea>
                    </div>

                    <div class="alert alert-warning py-2 mb-0">
                        <i class="fas fa-exclamation-triangle me-2"></i>
                        This will close all active subscriptions and class assignments for this student.
                        The parent will be notified by email.
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-success">
                        <i class="fas fa-check me-1"></i>Confirm Approval
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Reject Modal -->
<div class="modal fade" id="rejectModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST" id="rejectForm">
        <?= \App\Core\Csrf::field() ?>
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fas fa-times-circle me-2 text-danger"></i>Reject Termination Request</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <p>Rejecting termination request for <strong id="rejectStudentName"></strong>.</p>
                    <div class="mb-3">
                        <label for="rejection_reason" class="form-label">Reason for rejection <span class="text-danger">*</span></label>
                        <textarea class="form-control" id="rejection_reason" name="rejection_reason" rows="3"
                                  placeholder="e.g. Outstanding dues must be settled before termination can be processed." required></textarea>
                    </div>
                    <p class="text-muted small">The parent will be notified by email with this reason.</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-danger"><i class="fas fa-times me-1"></i>Reject Request</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Terminations already applied. This is where a wrongful one is undone; without it
     there was no way to reach an approved termination at all. -->
<div class="container-fluid mt-4">
    <div class="card">
        <div class="card-header">
            <h5 class="mb-0"><i class="fas fa-user-slash me-2"></i>Terminations Already Applied</h5>
        </div>
        <div class="card-body">
            <?php if (empty($processed)): ?>
                <div class="alert alert-info mb-0">No terminations have been applied yet.</div>
            <?php else: ?>
                <div class="small text-muted mb-3">
                    <i class="fas fa-circle-info me-1"></i>
                    Reversing puts the student's enrolment back and starts billing again from the
                    reopened period. Payments and receipts are never touched, and
                    <strong>the parent is not contacted</strong>.
                </div>
                <div class="table-responsive">
                    <table class="table table-hover table-sm align-middle">
                        <thead class="table-light">
                            <tr>
                                <th>GR</th><th>Student</th><th>Parent</th>
                                <th>Effective</th><th>Approved</th><th>By</th><th>Status</th><th></th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($processed as $p): ?>
                            <?php $isReversed = ($p['status'] ?? '') === 'reversed'; ?>
                            <tr class="<?= $isReversed ? 'table-secondary' : '' ?>">
                                <td><strong><?= htmlspecialchars((string)$p['gRNumber']) ?></strong></td>
                                <td><?= htmlspecialchars(trim((string)$p['student_name'])) ?></td>
                                <td><small><?= htmlspecialchars((string)($p['parent_name'] ?? '—')) ?></small></td>
                                <td><?= htmlspecialchars(date('j M Y', strtotime((string)$p['effective_end_date']))) ?></td>
                                <td><small><?= htmlspecialchars(substr((string)$p['reviewed_at'], 0, 10)) ?></small></td>
                                <td><small><?= htmlspecialchars((string)($p['reviewed_by_name'] ?? '—')) ?></small></td>
                                <td>
                                    <?php if ($isReversed): ?>
                                        <span class="badge bg-secondary">Reversed</span>
                                        <div class="small text-muted">
                                            by <?= htmlspecialchars((string)($p['reversed_by_name'] ?? '—')) ?>
                                            <?php if (!empty($p['reversal_reason'])): ?>
                                                &mdash; <?= htmlspecialchars((string)$p['reversal_reason']) ?>
                                            <?php endif; ?>
                                        </div>
                                    <?php else: ?>
                                        <span class="badge bg-danger">Terminated</span>
                                        <?php if (empty($p['restore_point'])): ?>
                                            <span class="badge bg-warning text-dark"
                                                  title="Applied before restore points were recorded — an exact undo is not possible">
                                                no restore point
                                            </span>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end text-nowrap">
                                    <a href="/admin/fees/student/<?= (int)$p['idStudent'] ?>"
                                       class="btn btn-sm btn-outline-primary">Open</a>
                                    <?php if (!$isReversed): ?>
                                        <a href="/admin/terminations/<?= (int)$p['id'] ?>/reverse"
                                           class="btn btn-sm btn-outline-danger">
                                            <i class="fas fa-rotate-left"></i> Reverse
                                        </a>
                                    <?php endif; ?>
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

<script>
// --- Approve Modal ---
document.getElementById('approveModal').addEventListener('show.bs.modal', function(e) {
    const btn        = e.relatedTarget;
    const studentName = btn.dataset.student;
    const effectiveDate = btn.dataset.effective; // e.g. "2026-04-30"

    document.getElementById('approveStudentName').textContent = studentName;
    document.getElementById('approveForm').action = '/admin/terminations/' + btn.dataset.reqId + '/approve';

    // Pre-fill the date input with the raw first-of-month equivalent so admin can see the month
    // We keep the stored effective_end_date as the initial value
    const dateInput = document.getElementById('approve_effective_date');
    dateInput.value = effectiveDate;
    updateApproveEffectiveText(effectiveDate);
});

document.getElementById('approve_effective_date').addEventListener('change', function() {
    updateApproveEffectiveText(this.value);
});

function updateApproveEffectiveText(val) {
    const out = document.getElementById('approveEffectiveText');
    if (!val) { out.textContent = '—'; return; }
    const d = new Date(val + 'T00:00:00');
    const lastDay = new Date(d.getFullYear(), d.getMonth() + 1, 0);
    out.textContent = lastDay.toLocaleDateString('en-GB', { day: 'numeric', month: 'long', year: 'numeric' });
}

// --- Reject Modal ---
document.getElementById('rejectModal').addEventListener('show.bs.modal', function(e) {
    const btn = e.relatedTarget;
    document.getElementById('rejectStudentName').textContent = btn.dataset.student;
    document.getElementById('rejectForm').action = '/admin/terminations/' + btn.dataset.reqId + '/reject';
});
</script>
