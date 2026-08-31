<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <h4 class="mb-0">
            <i class="fas fa-history me-2"></i>Payment History - <?= htmlspecialchars($student['name'] ?? 'N/A'); ?>
        </h4>
        <div>
            <a href="/admin/fees/student/<?= htmlspecialchars($student['idStudent']); ?>/payment-history/pdf" 
               class="btn btn-danger" target="_blank">
                <i class="fas fa-file-pdf me-2"></i>Download PDF
            </a>
            <a href="/admin/fees/student/<?= htmlspecialchars($student['idStudent']); ?>" 
               class="btn btn-secondary">
                <i class="fas fa-arrow-left me-2"></i>Back to Fees
            </a>
        </div>
    </div>
    <div class="card-body">
        <!-- Student Information Section -->
        <div class="row mb-4">
            <div class="col-md-3">
                <strong>GR Number:</strong> <?= htmlspecialchars($student['gRNumber'] ?? 'N/A'); ?>
            </div>
            <div class="col-md-3">
                <strong>Student Name:</strong> <?= htmlspecialchars($student['name'] ?? 'N/A'); ?>
            </div>
            <div class="col-md-3">
                <strong>Parent Name:</strong> <?= htmlspecialchars($student['parent_name'] ?? 'N/A'); ?>
            </div>
            <div class="col-md-3">
                <strong>Total Paid:</strong> 
                <span class="badge bg-success fs-6"><?= APP_CURRENCY_SYMBOL . number_format($totalPaid, 3); ?></span>
            </div>
        </div>

        <hr class="my-4">

        <!-- Payment History Table -->
        <div class="table-responsive">
            <table class="table table-hover table-striped align-middle" id="paymentHistoryTable">
                <thead class="table-dark">
                    <tr>
                        <th style="width: 8%;">Receipt #</th>
                        <th style="width: 12%;">Date</th>
                        <th style="width: 15%;">Particulars</th>
                        <th style="width: 10%;">Month</th>
                        <th style="width: 8%;">Year</th>
                        <th style="width: 15%;">Subscription Period</th>
                        <th style="width: 12%;">Payment Method</th>
                        <th style="width: 10%;" class="text-end">Amount</th>
                        <th style="width: 10%;" class="text-center">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($payments)): ?>
                        <tr>
                            <td colspan="9" class="text-center text-muted py-4">
                                <i class="fas fa-inbox fa-3x mb-3 d-block"></i>
                                No payment records found for this student.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($payments as $payment): ?>
                            <?php
                                // Determine payment type and display name
                                $particulars = 'N/A';
                                $month = '';
                                $year = $payment['year'] ?? '';
                                $subscriptionPeriod = '';
                                
                                if (!empty($payment['subscription_name'])) {
                                    $particulars = htmlspecialchars($payment['subscription_name']);
                                    if (!empty($payment['month'])) {
                                        $month = date('F', mktime(0, 0, 0, $payment['month'], 10));
                                    }
                                    // Format subscription period
                                    if (!empty($payment['particular_name'])) {
                                        $subscriptionPeriod = htmlspecialchars($payment['particular_name']);
                                    }
                                } elseif (!empty($payment['misc_fee_name'])) {
                                    $particulars = htmlspecialchars($payment['misc_fee_name']);
                                    if (!empty($payment['misc_fee_details'])) {
                                        // Book charges store their line items as JSON; show them readably.
                                        $particulars .= ' - ' . htmlspecialchars(
                                            \App\Core\ChargeDescription::summary($payment['misc_fee_details'])
                                        );
                                    }
                                } elseif (!empty($payment['books_purchased'])) {
                                    $particulars = 'Book Sale: ' . htmlspecialchars($payment['books_purchased']);
                                }
                                
                                // Payment method display
                                $methodDisplay = match($payment['method'] ?? '') {
                                    'cash' => '<span class="badge bg-success">Cash</span>',
                                    'card' => '<span class="badge bg-primary">Card</span>',
                                    'online' => '<span class="badge bg-info">Online</span>',
                                    'online_mpgs' => '<span class="badge bg-info">Credit Card (MPGS)</span>',
                                    'online_benefit' => '<span class="badge bg-purple" style="background-color: #6f42c1;">Debit Card (Benefit)</span>',
                                    'benefit_pay' => '<span class="badge bg-warning text-dark">BenefitPay</span>',
                                    default => '<span class="badge bg-secondary">' . htmlspecialchars($payment['method'] ?? 'N/A') . '</span>'
                                };
                            ?>
                            <tr>
                                <td>
                                    <strong><?= htmlspecialchars($payment['idPayment']); ?></strong>
                                </td>
                                <td>
                                    <small><?= date('d M Y', strtotime($payment['payment_date'])); ?></small><br>
                                    <small class="text-muted"><?= date('h:i A', strtotime($payment['payment_date'])); ?></small>
                                </td>
                                <td><?= $particulars; ?></td>
                                <td><?= htmlspecialchars($month); ?></td>
                                <td><?= htmlspecialchars($year); ?></td>
                                <td><small><?= $subscriptionPeriod; ?></small></td>
                                <td><?= $methodDisplay; ?></td>
                                <td class="text-end">
                                    <strong><?= APP_CURRENCY_SYMBOL . number_format($payment['amount'], 3); ?></strong>
                                </td>
                                <td class="text-center">
                                    <a href="/admin/fees/receipt/<?= $payment['idPayment']; ?>" 
                                       class="btn btn-sm btn-outline-primary" 
                                       target="_blank"
                                       title="View Receipt">
                                        <i class="fas fa-receipt"></i>
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
                <?php if (!empty($payments)): ?>
                <tfoot class="table-light">
                    <tr>
                        <td colspan="7" class="text-end"><strong>Total Amount Paid:</strong></td>
                        <td class="text-end">
                            <strong class="text-success fs-5">
                                <?= APP_CURRENCY_SYMBOL . number_format($totalPaid, 3); ?>
                            </strong>
                        </td>
                        <td></td>
                    </tr>
                </tfoot>
                <?php endif; ?>
            </table>
        </div>
    </div>
</div>

<script>
// Optional: Add DataTables for better sorting/filtering if you have many payments
document.addEventListener('DOMContentLoaded', function() {
    // You can initialize DataTables here if needed
    // Example: $('#paymentHistoryTable').DataTable();
});
</script>
