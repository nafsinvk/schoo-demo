<?php
/**
 * Create Subscription Plan — form view (super-admin only).
 */
?>

<div class="container-fluid">

    <div class="d-flex align-items-center gap-3 mb-4">
        <a href="/admin/subscriptions" class="btn btn-outline-secondary btn-sm">
            <i class="fas fa-arrow-left me-1"></i>Back
        </a>
        <h3 class="mb-0"><i class="fas fa-plus-circle me-2 text-primary"></i>New Subscription Plan</h3>
    </div>

    <?php if ($flash_error): ?>
        <div class="alert alert-danger alert-dismissible fade show">
            <i class="fas fa-exclamation-triangle me-1"></i><?= htmlspecialchars($flash_error) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <div class="row justify-content-center">
        <div class="col-lg-7">
            <div class="card shadow-sm">
                <div class="card-header bg-white">
                    <h6 class="mb-0"><i class="fas fa-tag me-2"></i>Plan Details</h6>
                </div>
                <div class="card-body">
                    <form method="POST" action="/admin/subscriptions/store" novalidate>
        <?= \App\Core\Csrf::field() ?>

                        <!-- Plan Name -->
                        <div class="mb-3">
                            <label for="name" class="form-label fw-semibold">Plan Name <span class="text-danger">*</span></label>
                            <input type="text" id="name" name="name" class="form-control"
                                   value="<?= htmlspecialchars($_POST['name'] ?? '') ?>"
                                   maxlength="100" placeholder="e.g. Morning Batch — Standard" required>
                        </div>

                        <!-- Course -->
                        <div class="mb-3">
                            <label for="idCourse" class="form-label fw-semibold">Course / Batch <span class="text-danger">*</span></label>
                            <select id="idCourse" name="idCourse" class="form-select" required>
                                <option value="">— Select a course —</option>
                                <?php foreach ($courses as $course): ?>
                                    <option value="<?= $course['idCourse'] ?>"
                                        <?= ((int)($_POST['idCourse'] ?? 0) === (int)$course['idCourse']) ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($course['name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <!-- Monthly Fee -->
                        <div class="mb-3">
                            <label for="fee" class="form-label fw-semibold">Monthly Fee (BD) <span class="text-danger">*</span></label>
                            <div class="input-group">
                                <span class="input-group-text">BD</span>
                                <input type="number" id="fee" name="fee" class="form-control"
                                       value="<?= htmlspecialchars($_POST['fee'] ?? '') ?>"
                                       min="0" step="0.001" placeholder="0.000" required>
                            </div>
                        </div>

                        <hr class="my-4">

                        <!-- Transport toggle -->
                        <div class="mb-3">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" role="switch"
                                       id="has_transport" name="has_transport" value="1"
                                       <?= isset($_POST['has_transport']) ? 'checked' : '' ?>>
                                <label class="form-check-label fw-semibold" for="has_transport">
                                    <i class="fas fa-bus me-1 text-info"></i>Includes Transport
                                </label>
                            </div>
                        </div>

                        <!-- Transport fee (shown when has_transport is on) -->
                        <div class="mb-3" id="transport_fee_row" style="display:none">
                            <label for="transport_fee" class="form-label fw-semibold">Transport Fee (BD) <span class="text-danger">*</span></label>
                            <div class="input-group">
                                <span class="input-group-text">BD</span>
                                <input type="number" id="transport_fee" name="transport_fee" class="form-control"
                                       value="<?= htmlspecialchars($_POST['transport_fee'] ?? '') ?>"
                                       min="0" step="0.001" placeholder="0.000">
                            </div>
                        </div>

                        <hr class="my-4">

                        <!-- Who the plan applies to. Both blank is the common case: one
                             plan for the whole school. Scoping exists so a school with
                             several streams or a per-grade fee ladder does not have to
                             encode that in the plan name. -->
                        <div class="row g-3 mb-4">
                            <div class="col-md-6">
                                <label for="idStream" class="form-label fw-semibold">Stream</label>
                                <select id="idStream" name="idStream" class="form-select">
                                    <option value="">All streams</option>
                                    <?php foreach ($streams as $st): ?>
                                        <option value="<?= (int) $st['idStream'] ?>"
                                            <?= (string) ($_POST['idStream'] ?? '') === (string) $st['idStream'] ? 'selected' : '' ?>>
                                            <?= htmlspecialchars($st['name']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <div class="form-text">Leave as “All streams” unless the fee differs by stream.</div>
                            </div>
                            <div class="col-md-6">
                                <label for="grade_level" class="form-label fw-semibold">Grade</label>
                                <input type="number" id="grade_level" name="grade_level" class="form-control"
                                       min="1" max="13" value="<?= htmlspecialchars((string) ($_POST['grade_level'] ?? '')) ?>"
                                       placeholder="All grades">
                                <div class="form-text">Leave blank to apply to every grade.</div>
                            </div>
                        </div>

                        <hr class="my-4">

                        <!-- VAT -->
                        <div class="mb-4">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" role="switch"
                                       id="is_taxable" name="is_taxable" value="1" <?= !empty($_POST['is_taxable']) ? 'checked' : '' ?>>
                                <label class="form-check-label fw-semibold" for="is_taxable">
                                    This plan is subject to VAT
                                </label>
                            </div>
                            <div class="form-text">
                                <?php if ($vatOn): ?>
                                    VAT is on at <?= \App\Services\TaxService::formatRate($vatRate) ?>. The fee above is
                                    the amount <strong>before</strong> tax; VAT is added on top and shown separately
                                    on the receipt.
                                <?php else: ?>
                                    VAT is currently switched off school-wide, so nothing is added yet. Set it under
                                    <a href="/admin/settings/tax">Settings → Tax</a>. Marking plans now means the
                                    switch does the right thing the day it is turned on.
                                <?php endif; ?>
                            </div>
                        </div>

                        <hr class="my-4">

                        <!-- Details / Notes -->
                        <div class="mb-4">
                            <label for="details" class="form-label fw-semibold">Description / Notes</label>
                            <input type="text" id="details" name="details" class="form-control"
                                   value="<?= htmlspecialchars($_POST['details'] ?? '') ?>"
                                   maxlength="100" placeholder="Optional short description">
                            <div class="form-text">Internal note visible only to admins. Max 100 characters.</div>
                        </div>

                        <div class="alert alert-secondary small">
                            <i class="fas fa-calendar me-1"></i>
                            All plans use <strong>Monthly</strong> recurrence. Contact your developer to add other billing cycles.
                        </div>

                        <div class="d-flex justify-content-end gap-2">
                            <a href="/admin/subscriptions" class="btn btn-outline-secondary">Cancel</a>
                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-save me-1"></i>Create Plan
                            </button>
                        </div>

                    </form>
                </div>
            </div>
        </div>
    </div>

</div>

<script>
(function () {
    const checkbox   = document.getElementById('has_transport');
    const feeRow     = document.getElementById('transport_fee_row');
    const feeInput   = document.getElementById('transport_fee');

    function syncTransport() {
        const on = checkbox.checked;
        feeRow.style.display = on ? '' : 'none';
        feeInput.required    = on;
    }

    checkbox.addEventListener('change', syncTransport);
    syncTransport(); // run on page load (handles back-button repopulation)
})();
</script>
