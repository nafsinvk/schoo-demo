<!-- app/Views/parent/history.php -->
<div class="card">
    <div class="card-header">
        Complete Payment History for <?= htmlspecialchars($student['name']); ?>
    </div>
    <div class="card-body">
        <a href="/parent/dashboard" class="btn btn-sm btn-outline-secondary mb-4">
            <i class="fas fa-arrow-left"></i> Back to Dashboard
        </a>

        <?php if (empty($paymentHistory)): ?>
            <p class="text-muted">No payment history found for this student.</p>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-striped table-hover">
                    <thead class="table-light">
                        <tr>
                            <th>Date</th>
                            <th>Particulars</th>
                            <th class="text-end">Amount</th>
                            <th>Method</th>
                            <th>Reference</th>
                            <th class="text-center">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($paymentHistory as $payment): ?>
                            <tr>
                                <td><?= date('Y-m-d', strtotime($payment['payment_date'])); ?></td>
                                <td>
                                    <?php
                                        $paymentType = $payment['payment_type'] ?? 'subscription';
                                        if ($paymentType === 'book_sale') {
                                            echo '<strong>Book Sale</strong>';
                                            if (!empty($payment['misc_fee_details'])) {
                                                echo '<br><small class="text-muted">'
                                                     . htmlspecialchars(\App\Core\ChargeDescription::summary($payment['misc_fee_details'], true))
                                                     . '</small>';
                                            }
                                        } elseif ($paymentType === 'misc_fee') {
                                            echo htmlspecialchars($payment['particular_name'] ?? 'Miscellaneous Fee');
                                        } else {
                                            echo htmlspecialchars($payment['particular_name'] ?? 'Subscription Fee');
                                            echo '<br><small class="text-muted">' . date('F Y', mktime(0, 0, 0, $payment['month'], 1, $payment['year'])) . '</small>';
                                        }
                                    ?>
                                </td>
                                <td class="text-end"><?= APP_CURRENCY_SYMBOL . number_format($payment['amount'], 2); ?></td>
                                <td><?= ucfirst(htmlspecialchars($payment['method'])); ?></td>
                                <td><?= htmlspecialchars($payment['payment_reference']); ?></td>
                                <td class="text-center">
                                    <a href="/parent/fees/download_receipt/<?= $payment['idPayment']; ?>" class="btn btn-sm btn-info" title="Download Receipt">
                                        <i class="fas fa-file-pdf"></i>
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <!-- Pagination Controls -->
            <div class="mt-4">
                <?= $paginator ? $paginator->renderControls() : ''; ?>
            </div>
        <?php endif; ?>
    </div>
</div>