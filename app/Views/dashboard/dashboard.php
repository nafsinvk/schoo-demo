<div class="card">
    <div class="card-header">
        Fee Payment Dashboard
    </div>
    <div class="card-body">
        <?php if (empty($student)): ?>
            <div class="alert alert-warning">No student information is linked to your account. Please contact administration.</div>
        <?php else: ?>
            <h4>Welcome, Parent of <?= htmlspecialchars($student['name']); ?></h4>
            <p>Below is the list of pending fees for your child. Please select the items you wish to pay.</p>

            <hr>

            <?php if (empty($pendingFees)): ?>
                <div class="alert alert-success">
                    <h5 class="alert-heading">All Clear!</h5>
                    <p>There are no pending fees for your child at this time. Thank you!</p>
                </div>
            <?php else: ?>
                <form id="parentPaymentForm" action="/parent/payment/process" method="POST">
        <?= \App\Core\Csrf::field() ?>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle">
                            <thead>
                                <tr>
                                    <th style="width: 5%;"><input class="form-check-input" type="checkbox" id="selectAllFees" title="Select All"></th>
                                    <th>Particulars</th>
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
                                                   data-fee-amount="<?= htmlspecialchars($fee['fee_amount']); ?>">
                                        </td>
                                        <td>
                                            <?= htmlspecialchars($fee['month_name']); ?>
                                            <?php if (!$isMiscFee): ?>
                                                (<?= htmlspecialchars($fee['subscription_name']); ?>)
                                            <?php endif; ?>
                                        </td>
                                        <td><?= htmlspecialchars($fee['year']); ?></td>
                                        <td class="text-end"><?= APP_CURRENCY_SYMBOL . number_format($fee['fee_amount'], 2); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <div class="mt-4 d-flex justify-content-end align-items-center">
                        <p class="fs-4 fw-bold mb-0 me-3">Total Selected: <span id="totalAmountDue" class="text-primary"><?= APP_CURRENCY_SYMBOL; ?>0.00</span></p>
                        <button type="submit" class="btn btn-success btn-lg" id="proceedToPaymentBtn" disabled>
                            <i class="fas fa-lock me-2"></i> Proceed to Secure Payment
                        </button>
                    </div>
                </form>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // --- Element Selections ---
    const selectAllCheckbox = document.getElementById('selectAllFees');
    const feeTableBody = document.getElementById('fee-table-body');
    const totalAmountSpan = document.getElementById('totalAmountDue');
    const paymentBtn = document.getElementById('proceedToPaymentBtn');

    // --- Core Function to Update Total and Button State ---
    function updateTotalAndButton() {
        if (!totalAmountSpan || !paymentBtn) return;

        let total = 0;
        const selectedCheckboxes = feeTableBody.querySelectorAll('.fee-checkbox:checked');
        
        selectedCheckboxes.forEach(checkbox => {
            total += parseFloat(checkbox.getAttribute('data-fee-amount') || 0);
        });

        totalAmountSpan.textContent = '<?= APP_CURRENCY_SYMBOL; ?>' + total.toFixed(2);
        paymentBtn.disabled = selectedCheckboxes.length === 0;
    }

    // --- Event Listeners ---
    // Use event delegation for checkboxes
    if (feeTableBody) {
        feeTableBody.addEventListener('change', function(event) {
            if (event.target.classList.contains('fee-checkbox')) {
                if (!event.target.checked) {
                    selectAllCheckbox.checked = false;
                } else {
                    const allCheckboxes = feeTableBody.querySelectorAll('.fee-checkbox');
                    const allChecked = Array.from(allCheckboxes).every(cb => cb.checked);
                    selectAllCheckbox.checked = allChecked;
                }
                updateTotalAndButton();
            }
        });
    }

    // Listener for "Select All"
    if (selectAllCheckbox) {
        selectAllCheckbox.addEventListener('change', function() {
            const feeCheckboxes = feeTableBody.querySelectorAll('.fee-checkbox');
            feeCheckboxes.forEach(checkbox => {
                checkbox.checked = this.checked;
            });
            updateTotalAndButton();
        });
    }

    // --- Initial State ---
    updateTotalAndButton();
});
</script>