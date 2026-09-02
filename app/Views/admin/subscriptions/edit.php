<?php
/**
 * Edit Subscription Plan — form view (super-admin only).
 *
 * $subscription — full row from DB
 * $hasPayments  — bool: fee/transport fields locked when true
 * $courses      — array of [idCourse, name]
 */

$locked = $hasPayments; // alias for readability
?>

<div class="container-fluid">

    <div class="d-flex align-items-center gap-3 mb-4">
        <a href="/admin/subscriptions" class="btn btn-outline-secondary btn-sm">
            <i class="fas fa-arrow-left me-1"></i>Back
        </a>
        <h3 class="mb-0">
            <i class="fas fa-edit me-2 text-primary"></i>Edit Subscription Plan
        </h3>
    </div>

    <?php if ($flash_error): ?>
        <div class="alert alert-danger alert-dismissible fade show">
            <i class="fas fa-exclamation-triangle me-1"></i><?= htmlspecialchars($flash_error) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <?php if ($locked): ?>
        <div class="alert alert-warning d-flex align-items-start gap-2 mb-4">
            <i class="fas fa-lock mt-1 flex-shrink-0"></i>
            <div>
                <strong>Fee fields are read-only.</strong>
                Payment records already exist for this subscription plan. Changing the monthly fee or
                transport fee would create discrepancies in the existing payment history.
                You can still update the <em>plan name</em>, <em>course</em>, and <em>description</em>.
            </div>
        </div>
    <?php endif; ?>

    <div class="row justify-content-center">
        <div class="col-lg-7">
            <div class="card shadow-sm">
                <div class="card-header bg-white d-flex justify-content-between align-items-center">
                    <h6 class="mb-0"><i class="fas fa-tag me-2"></i>Plan Details</h6>
                    <span class="badge bg-secondary">ID #<?= $subscription['idSubscription'] ?></span>
                </div>
                <div class="card-body">
                    <form method="POST" action="/admin/subscriptions/<?= $subscription['idSubscription'] ?>/update" novalidate>
                        <?= \App\Core\Csrf::field() ?>

                        <!-- Plan Name — always editable -->
                        <div class="mb-3">
                            <label for="name" class="form-label fw-semibold">Plan Name <span class="text-danger">*</span></label>
                            <input type="text" id="name" name="name" class="form-control"
                                   value="<?= htmlspecialchars($_POST['name'] ?? $subscription['name']) ?>"
                                   maxlength="100" required>
                        </div>

                        <!-- Course — always editable -->
                        <div class="mb-3">
                            <label for="idCourse" class="form-label fw-semibold">Course / Batch <span class="text-danger">*</span></label>
                            <select id="idCourse" name="idCourse" class="form-select" required>
                                <option value="">— Select a course —</option>
                                <?php foreach ($courses as $course): ?>
                                    <?php
                                        $selected = ((int)($_POST['idCourse'] ?? $subscription['idCourse']) === (int)$course['idCourse'])
                                            ? 'selected'
                                            : '';
                                    ?>
                                    <option value="<?= $course['idCourse'] ?>" <?= $selected ?>>
                                        <?= htmlspecialchars($course['name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <!-- Monthly Fee — locked if payments exist -->
                        <div class="mb-3">
                            <label for="fee" class="form-label fw-semibold">
                                Monthly Fee (BD)
                                <?php if (!$locked): ?><span class="text-danger">*</span><?php endif; ?>
                                <?php if ($locked): ?>
                                    <span class="badge bg-warning text-dark ms-1">
                                        <i class="fas fa-lock me-1"></i>Locked
                                    </span>
                                <?php endif; ?>
                            </label>
                            <div class="input-group">
                                <span class="input-group-text">BD</span>
                                <input type="number" id="fee" name="fee" class="form-control <?= $locked ? 'bg-light' : '' ?>"
                                       value="<?= htmlspecialchars(number_format((float)($locked ? $subscription['fee'] : ($_POST['fee'] ?? $subscription['fee'])), 3)) ?>"
                                       min="0" step="0.001"
                                       <?= $locked ? 'readonly tabindex="-1"' : 'required' ?>>
                            </div>
                            <?php if ($locked): ?>
                                <div class="form-text text-warning">
                                    <i class="fas fa-info-circle me-1"></i>
                                    Fee cannot be changed because payment records exist for this plan.
                                </div>
                            <?php endif; ?>
                        </div>

                        <hr class="my-4">

                        <!-- Transport toggle — locked if payments exist -->
                        <div class="mb-3">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" role="switch"
                                       id="has_transport" name="has_transport" value="1"
                                       <?= (bool)(int)($locked ? $subscription['has_transport'] : ($_POST['has_transport'] ?? $subscription['has_transport'])) ? 'checked' : '' ?>
                                       <?= $locked ? 'disabled' : '' ?>>
                                <label class="form-check-label fw-semibold" for="has_transport">
                                    <i class="fas fa-bus me-1 text-info"></i>Includes Transport
                                    <?php if ($locked): ?>
                                        <span class="badge bg-warning text-dark ms-1">
                                            <i class="fas fa-lock me-1"></i>Locked
                                        </span>
                                    <?php endif; ?>
                                </label>
                            </div>
                        </div>

                        <!-- Transport fee — locked if payments exist -->
                        <div class="mb-3" id="transport_fee_row"
                             style="display:<?= (bool)(int)($subscription['has_transport']) ? '' : 'none' ?>">
                            <label for="transport_fee" class="form-label fw-semibold">
                                Transport Fee (BD)
                                <?php if ($locked): ?>
                                    <span class="badge bg-warning text-dark ms-1">
                                        <i class="fas fa-lock me-1"></i>Locked
                                    </span>
                                <?php endif; ?>
                            </label>
                            <div class="input-group">
                                <span class="input-group-text">BD</span>
                                <input type="number" id="transport_fee" name="transport_fee"
                                       class="form-control <?= $locked ? 'bg-light' : '' ?>"
                                       value="<?= htmlspecialchars(number_format((float)($locked ? $subscription['transport_fee'] : ($_POST['transport_fee'] ?? $subscription['transport_fee'])), 3)) ?>"
                                       min="0" step="0.001"
                                       <?= $locked ? 'readonly tabindex="-1"' : '' ?>>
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
                                            <?= (string) ($_POST['idStream'] ?? $subscription['idStream'] ?? '') === (string) $st['idStream'] ? 'selected' : '' ?>>
                                            <?= htmlspecialchars($st['name']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <div class="form-text">Leave as “All streams” unless the fee differs by stream.</div>
                            </div>
                            <div class="col-md-6">
                                <label for="grade_level" class="form-label fw-semibold">Grade</label>
                                <input type="number" id="grade_level" name="grade_level" class="form-control"
                                       min="1" max="13" value="<?= htmlspecialchars((string) ($_POST['grade_level'] ?? $subscription['grade_level'] ?? '')) ?>"
                                       placeholder="All grades">
                                <div class="form-text">Leave blank to apply to every grade.</div>
                            </div>
                        </div>

                        <hr class="my-4">

                        <!-- VAT -->
                        <div class="mb-4">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" role="switch"
                                       id="is_taxable" name="is_taxable" value="1" <?= (isset($_POST['name']) ? !empty($_POST['is_taxable']) : (int) ($subscription['is_taxable'] ?? 0) === 1) ? 'checked' : '' ?>>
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

                        <!-- Details — always editable -->
                        <div class="mb-4">
                            <label for="details" class="form-label fw-semibold">Description / Notes</label>
                            <input type="text" id="details" name="details" class="form-control"
                                   value="<?= htmlspecialchars($_POST['details'] ?? $subscription['details'] ?? '') ?>"
                                   maxlength="100" placeholder="Optional short description">
                            <div class="form-text">Internal note visible only to admins. Max 100 characters.</div>
                        </div>

                        <div class="d-flex justify-content-end gap-2">
                            <a href="/admin/subscriptions" class="btn btn-outline-secondary">Cancel</a>
                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-save me-1"></i>Save Changes
                            </button>
                        </div>

                    </form>
                </div>
            </div>
        </div>
    </div>

</div>

<?php if (!$locked): ?>
<script>
(function () {
    const checkbox = document.getElementById('has_transport');
    const feeRow   = document.getElementById('transport_fee_row');
    const feeInput = document.getElementById('transport_fee');

    function syncTransport() {
        const on = checkbox.checked;
        feeRow.style.display = on ? '' : 'none';
        feeInput.required    = on;
    }

    checkbox.addEventListener('change', syncTransport);
    syncTransport();
})();
</script>
<?php endif; ?>
