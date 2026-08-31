<!-- This file is essentially the same as your parent/dashboard.php, but it's for a single child's fees -->
<div class="card">
    <div class="card-header">
        Pay Fees for <?= htmlspecialchars($student['name']); ?>
    </div>
    <div class="card-body">
        <?php if (!$is_quickpay):?>
         <a href="/parent/dashboard" class="btn btn-sm btn-outline-secondary mb-3">
            <i class="fas fa-arrow-left"></i> Back to Dashboard
        </a>
        <?php endif;?>
        <?php if (!empty($creditBalance) && $creditBalance > 0): ?>
            <div class="alert alert-success d-flex align-items-center gap-2">
                <i class="fas fa-piggy-bank fa-lg"></i>
                <div>
                    <strong>Advance credit: <?= APP_CURRENCY_SYMBOL . number_format($creditBalance, 3); ?></strong>
                    <div class="small mb-0">
                        You have paid ahead. This is held on your child's account and will be
                        taken off your next fee &mdash; please mention it at the centre when you pay.
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <h4 class="mb-3">Pending Fees</h4>

        <form id="parentPaymentForm" action="/parent/payment/process" method="POST">
        <?= \App\Core\Csrf::field() ?>
            <div class="table-responsive">
                <table class="table table-hover align-middle">
                        <thead>
                                <tr>
                                    <th style="width: 5%;"><input class="form-check-input" type="checkbox" id="selectAllFees" title="Select All"></th>
                                    <th>Particulars</th>
                                    <th>Subscription</th>
                                    <th>Year</th>
                                    <th class="text-end">Amount</th>
                                </tr>
                            </thead>
                    <tbody id="fee-table-body">
                            <?php foreach ($pendingFees as $fee): ?>
                                    <?php
                                        $isMiscFee = $fee['is_misc_fee'] ?? false;
                                        $checkboxValue = $isMiscFee 
                                            ? "misc-{$fee['idStudentMiscFee']}" 
                                            : "sub-{$fee['idStudentSubscription']}-{$fee['year']}-{$fee['month_num']}";
                                    ?>
                                    <tr>
                                        <td>
                                            <input class="form-check-input fee-checkbox" type="checkbox"
                                                   name="selected_fees[]"
                                                   value="<?= htmlspecialchars($checkboxValue); ?>" 
                                                   data-fee-amount="<?= htmlspecialchars($fee['fee_amount']); ?>"
                                                   data-sub-id="<?= $isMiscFee ? 'misc' : htmlspecialchars($fee['idStudentSubscription']); ?>">
                                        </td>
                                        <td>
                                            <?= htmlspecialchars($fee['month_name']); ?>
                                            <?php if ($isMiscFee): ?>
                                                <span class="badge bg-secondary ms-1">Misc</span>
                                            <?php endif; ?>
                                            <?php if (!empty($fee['is_online_month'])): ?>
                                                <span class="badge bg-info text-dark ms-1" title="Class was online this month — transport fee excluded">
                                                    <i class="fas fa-wifi me-1"></i>Online
                                                </span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if (!$isMiscFee): ?>
                                                <?= htmlspecialchars($fee['subscription_name']); ?>
                                            <?php else: ?>
                                                <span class="text-muted">&mdash;</span>
                                            <?php endif; ?>
                                        </td>
                                        <td><?= htmlspecialchars($fee['year']); ?></td>
                                        <td class="text-end"><?= APP_CURRENCY_SYMBOL . number_format($fee['fee_amount'], 2); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <div class="mt-4 d-flex justify-content-end align-items-center flex-wrap">
                <p class="fs-4 fw-bold mb-0 me-3">Total Selected: <span id="totalAmountDue" class="text-primary"><?= APP_CURRENCY_SYMBOL; ?>0.00</span></p>
                
                <?php if (isset($showBenefitGateway) && $showBenefitGateway): ?>
                    <!-- Gateway Selection Dropdown -->
                    <div class="me-3">
                        <label for="gatewaySelect" class="form-label small fw-bold mb-1">Payment Method:</label>
                        <select name="gateway_type" id="gatewaySelect" class="form-select form-select-sm" style="width: auto;">
                            <option value="mpgs" selected>Credit Card (Visa/Mastercard)</option>
                            <option value="benefit">Debit Card (Benefit - Bahrain/GCC)</option>
                        </select>
                        <small class="text-muted d-block mt-1" id="gatewayInfo">
                            International credit cards accepted
                        </small>
                    </div>
                <?php else: ?>
                    <!-- Hidden input for MPGS when Benefit is not shown -->
                    <input type="hidden" name="gateway_type" value="mpgs">
                <?php endif; ?>
                
                <button type="submit" class="btn btn-success btn-lg" id="proceedToPaymentBtn" disabled>
                    <i class="fas fa-lock me-2"></i> Proceed to Secure Payment
                </button>
            </div>
        </form>
    </div>
</div>
<script>
 document.addEventListener('DOMContentLoaded', function() {
    const selectAllCheckbox = document.getElementById('selectAllFees');
    const enableReverseUncheck = document.getElementById('enableReverseUncheck');
    const feeTableBody = document.getElementById('fee-table-body');
    const totalAmountSpan = document.getElementById('totalAmountDue');
    const paymentBtn = document.getElementById('proceedToPaymentBtn');
    const gatewaySelect = document.getElementById('gatewaySelect');
    const gatewayInfo = document.getElementById('gatewayInfo');

    // Update gateway info text when selection changes
    if (gatewaySelect && gatewayInfo) {
        gatewaySelect.addEventListener('change', function() {
            if (this.value === 'benefit') {
                gatewayInfo.textContent = 'Debit cards issued in Bahrain or GCC countries';
            } else {
                gatewayInfo.textContent = 'International credit cards accepted';
            }
        });
    }

    // --- Helpers ---
    function getMonthNumFromValue(value) {
        const parts = value.split('-');
        return parts.length >= 4 ? parseInt(parts[3], 10) : null; // sub-{id}-{year}-{month_num}
    }

    function getYearFromValue(value) {
        const parts = value.split('-');
        return parts.length >= 3 ? parseInt(parts[2], 10) : null;
    }

    function getSubIdFromCheckbox(cb) {
        return cb.dataset.subId || 'misc';
    }

    function getSortedSubscriptionCheckboxes() {
        const all = Array.from(feeTableBody.querySelectorAll('.fee-checkbox'));
        const subs = all.filter(cb => cb.value.startsWith('sub-'));
        return subs.sort((a, b) => {
            const yearA = getYearFromValue(a.value);
            const yearB = getYearFromValue(b.value);
            if (yearA !== yearB) return yearA - yearB;
            return getMonthNumFromValue(a.value) - getMonthNumFromValue(b.value);
        });
    }

    // Group subscription checkboxes by their subscription ID for per-subscription chronological enforcement
    function getSubscriptionGroups() {
        const all = Array.from(feeTableBody.querySelectorAll('.fee-checkbox'));
        const subs = all.filter(cb => cb.value.startsWith('sub-'));
        const groups = {};
        subs.forEach(cb => {
            const subId = getSubIdFromCheckbox(cb);
            if (!groups[subId]) groups[subId] = [];
            groups[subId].push(cb);
        });
        // Sort each group by year then month
        Object.keys(groups).forEach(subId => {
            groups[subId].sort((a, b) => {
                const yearA = getYearFromValue(a.value);
                const yearB = getYearFromValue(b.value);
                if (yearA !== yearB) return yearA - yearB;
                return getMonthNumFromValue(a.value) - getMonthNumFromValue(b.value);
            });
        });
        return groups;
    }

    // --- Update total and button state ---
    function updateTotalAndButton() {
        let total = 0;
        const selected = feeTableBody.querySelectorAll('.fee-checkbox:checked');
        selected.forEach(cb => total += parseFloat(cb.dataset.feeAmount || 0));
        totalAmountSpan.textContent = '<?= APP_CURRENCY_SYMBOL; ?>' + total.toFixed(2);
        paymentBtn.disabled = selected.length === 0;
    }

    // --- Enforce chronological + reverse uncheck rule (per-subscription) ---
    function enforceChronologicalRules() {
        if (selectAllCheckbox && selectAllCheckbox.checked) return; // Skip if Select All is active

        const groups = getSubscriptionGroups();
        const isReverseUncheckEnabled = enableReverseUncheck && enableReverseUncheck.checked;

        // Apply chronological enforcement independently per subscription
        Object.keys(groups).forEach(subId => {
            const subs = groups[subId];
            if (subs.length === 0) return;

            // Find the last checked month in this subscription group
            let lastCheckedIndex = -1;
            subs.forEach((cb, index) => {
                if (cb.checked) lastCheckedIndex = index;
            });

            subs.forEach((cb, index) => {
                cb.disabled = true; // Lock all by default

                // Allow checking the next month only if all previous months in THIS subscription are checked
                if (index === 0 || (index > 0 && subs[index - 1].checked)) {
                    cb.disabled = false;
                }

                // Allow unchecking only the last checked month if reverse uncheck is enabled
                if (isReverseUncheckEnabled && cb.checked && index === lastCheckedIndex) {
                    cb.disabled = false;
                }
            });
        });

        // Always allow miscellaneous fees
        const misc = feeTableBody.querySelectorAll('.fee-checkbox[value^="misc-"]');
        misc.forEach(cb => cb.disabled = false);
    }

    // --- Initialize: only first month of each subscription + misc enabled ---
    function initializeCheckboxStates() {
        const groups = getSubscriptionGroups();
        Object.keys(groups).forEach(subId => {
            const subs = groups[subId];
            subs.forEach((cb, index) => cb.disabled = index !== 0);
        });
        const misc = feeTableBody.querySelectorAll('.fee-checkbox[value^="misc-"]');
        misc.forEach(cb => cb.disabled = false);
    }

    // --- Event handling for individual checkboxes ---
    if (feeTableBody) {
        feeTableBody.addEventListener('change', function(event) {
            const target = event.target;
            if (!target.classList.contains('fee-checkbox')) return;

            if (target.value.startsWith('misc-')) {
                updateTotalAndButton();
                enforceChronologicalRules();
                return;
            }

            // Get the subscription group for this checkbox
            const targetSubId = getSubIdFromCheckbox(target);
            const groups = getSubscriptionGroups();
            const subsInGroup = groups[targetSubId] || [];

            // If unchecking a subscription and reverse uncheck is enabled, ensure it's the last checked month in its group
            if (!target.checked && enableReverseUncheck && enableReverseUncheck.checked) {
                const lastCheckedIndex = subsInGroup.findIndex((cb, i) => cb.checked && subsInGroup.slice(i + 1).every(c => !c.checked));
                const targetIndex = subsInGroup.indexOf(target);
                if (lastCheckedIndex !== targetIndex) {
                    target.checked = true; // Revert uncheck if not the last checked month in this subscription
                }
            }

            // If unchecking a subscription and reverse uncheck is disabled, ensure chronological order within group
            if (!target.checked && (!enableReverseUncheck || !enableReverseUncheck.checked)) {
                const targetIndex = subsInGroup.indexOf(target);
                const hasLaterChecked = subsInGroup.slice(targetIndex + 1).some(cb => cb.checked);
                if (hasLaterChecked) {
                    target.checked = true; // Revert uncheck if later months in this subscription are still checked
                }
            }

            enforceChronologicalRules();
            updateTotalAndButton();
        });
    }

    // --- Select All logic ---
    if (selectAllCheckbox) {
        selectAllCheckbox.addEventListener('change', function() {
            const feeCheckboxes = feeTableBody.querySelectorAll('.fee-checkbox');
            if (this.checked) {
                feeCheckboxes.forEach(cb => {
                    cb.checked = true;
                    cb.disabled = false;
                });
            } else {
                feeCheckboxes.forEach(cb => cb.checked = false);
                initializeCheckboxStates();
            }
            updateTotalAndButton();
        });
    }

    // --- Reverse uncheck toggle logic ---
    if (enableReverseUncheck) {
        enableReverseUncheck.addEventListener('change', function() {
            enforceChronologicalRules();
            updateTotalAndButton();
        });
    }

    // --- Initialize ---
    initializeCheckboxStates();
    updateTotalAndButton();
});
</script>

<!-- Termination Section -->
<div class="card mt-4">
    <div class="card-header">
        <i class="fas fa-user-slash me-2"></i>Enrollment Termination
    </div>
    <div class="card-body">
        <?php $tr = $terminationRequest ?? null; ?>
        <?php if ($tr && $tr['status'] === 'approved'): ?>
            <div class="alert alert-danger mb-0">
                <i class="fas fa-ban me-2"></i>
                <strong>This student's enrollment has been terminated</strong>, effective
                <strong><?= htmlspecialchars($tr['effective_end_date'] ?? 'N/A'); ?></strong>.
                Please contact the school if you have any questions.
            </div>
        <?php elseif ($tr && $tr['status'] === 'pending'): ?>
            <div class="alert alert-warning mb-0">
                <i class="fas fa-hourglass-half me-2"></i>
                <strong>Termination request submitted</strong> on <?= htmlspecialchars($tr['requested_date'] ?? ''); ?>.
                Effective end date: <strong><?= htmlspecialchars($tr['effective_end_date'] ?? 'N/A'); ?></strong>.
                Your request is under review by the administration.
            </div>
        <?php else: ?>
            <p class="text-muted mb-3">If you wish to withdraw your child from the program, you may submit a termination request below. The full fee for the selected month will still be due.</p>
            <a href="/parent/termination/<?= htmlspecialchars($student['idStudent'] ?? ''); ?>" class="btn btn-outline-danger">
                <i class="fas fa-user-slash me-2"></i>Request Termination
            </a>
        <?php endif; ?>
    </div>
</div>
