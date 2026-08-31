<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span><i class="fas fa-user-times me-2"></i>Termination Request — <?= htmlspecialchars($student['name'] ?? ''); ?></span>
        <a href="/parent/dashboard" class="btn btn-sm btn-outline-light">
            <i class="fas fa-arrow-left me-1"></i>Back to Dashboard
        </a>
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

        <?php if ($existing && $existing['status'] === 'approved'): ?>
            <!-- Already terminated -->
            <div class="alert alert-secondary">
                <i class="fas fa-user-slash me-2"></i>
                <strong><?= htmlspecialchars($student['name']); ?></strong> has been officially terminated
                effective <strong><?= htmlspecialchars(date('d F Y', strtotime($existing['effective_end_date']))); ?></strong>.
            </div>

        <?php elseif ($existing && $existing['status'] === 'pending'): ?>
            <!-- Pending request already submitted -->
            <div class="alert alert-warning">
                <i class="fas fa-hourglass-half me-2"></i>
                A termination request is already <strong>pending review</strong> for this student.
            </div>
            <table class="table table-sm table-bordered mt-3" style="max-width:480px">
                <tr>
                    <th>Requested Date</th>
                    <td><?= htmlspecialchars(date('d F Y', strtotime($existing['requested_date']))); ?></td>
                </tr>
                <tr>
                    <th>Effective End Date</th>
                    <td><?= htmlspecialchars(date('d F Y', strtotime($existing['effective_end_date']))); ?></td>
                </tr>
                <tr>
                    <th>Submitted</th>
                    <td><?= htmlspecialchars(date('d F Y, H:i', strtotime($existing['created_at']))); ?></td>
                </tr>
                <tr>
                    <th>Status</th>
                    <td><span class="badge bg-warning text-dark">Pending Review</span></td>
                </tr>
            </table>
            <p class="text-muted">You will receive an email once the request has been processed by the administration.</p>

        <?php else: ?>
            <!-- Form to submit new request -->
            <div class="alert alert-info">
                <i class="fas fa-info-circle me-2"></i>
                Use this form to request termination of your child's enrollment.
                <strong>The fee for the termination month will still be applicable.</strong>
                You will receive an email confirmation once the request is reviewed.
            </div>

            <form method="POST" action="/parent/termination/<?= (int)$student['idStudent']; ?>"
                  onsubmit="return confirmSubmit();">
                <?= \App\Core\Csrf::field() ?>
                <div class="row g-3" style="max-width:560px">
                    <div class="col-12">
                        <label class="form-label fw-bold">Student</label>
                        <p class="form-control-plaintext"><?= htmlspecialchars($student['name'] ?? ''); ?>
                            (GR: <?= htmlspecialchars($student['gRNumber'] ?? ''); ?>)
                        </p>
                    </div>
                    <div class="col-md-6">
                        <label for="requested_date" class="form-label fw-bold">
                            Requested Termination Date <span class="text-danger">*</span>
                        </label>
                        <input type="date" class="form-control" id="requested_date" name="requested_date"
                               min="<?= htmlspecialchars($today); ?>"
                               required>
                        <div class="form-text">Minimum date is today. Fees up to end of this month will apply.</div>
                    </div>
                    <div class="col-12">
                        <label for="reason" class="form-label fw-bold">Reason <span class="text-muted">(optional)</span></label>
                        <textarea class="form-control" id="reason" name="reason" rows="3"
                                  placeholder="Relocation, schedule change, etc."></textarea>
                    </div>
                    <div class="col-12">
                        <div class="d-none alert alert-warning" id="effectiveDateNote"></div>
                    </div>
                    <div class="col-12 d-flex gap-2">
                        <button type="submit" class="btn btn-danger">
                            <i class="fas fa-user-times me-2"></i>Submit Termination Request
                        </button>
                        <a href="/parent/dashboard" class="btn btn-outline-secondary">Cancel</a>
                    </div>
                </div>
            </form>

            <script>
            document.getElementById('requested_date').addEventListener('change', function() {
                var date = new Date(this.value);
                if (!this.value) { document.getElementById('effectiveDateNote').classList.add('d-none'); return; }
                // Last day of selected month
                var lastDay = new Date(date.getFullYear(), date.getMonth() + 1, 0);
                var options = { day: 'numeric', month: 'long', year: 'numeric' };
                var formatted = lastDay.toLocaleDateString('en-GB', options);
                var monthName = date.toLocaleDateString('en-GB', { month: 'long', year: 'numeric' });
                var note = document.getElementById('effectiveDateNote');
                note.classList.remove('d-none');
                note.innerHTML = '<i class="fas fa-calendar-check me-2"></i>Effective end date will be <strong>' + formatted + '</strong>. The fee for <strong>' + monthName + '</strong> will still be charged.';
            });

            function confirmSubmit() {
                var date = document.getElementById('requested_date').value;
                if (!date) return false;
                var d = new Date(date);
                var lastDay = new Date(d.getFullYear(), d.getMonth() + 1, 0);
                var options = { day: 'numeric', month: 'long', year: 'numeric' };
                return confirm('Are you sure you want to request termination effective ' + lastDay.toLocaleDateString('en-GB', options) + '?\n\nFees for ' + d.toLocaleDateString('en-GB', { month: 'long', year: 'numeric' }) + ' will still apply.');
            }
            </script>
        <?php endif; ?>
    </div>
</div>
