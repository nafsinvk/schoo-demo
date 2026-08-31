<?php
/**
 * One student's payment history. Title, back and the PDF download live in the shared
 * app bar — see app/Views/layouts/teacher_layout.php.
 */
$appBar = [
    'title'    => 'Payment History',
    'subtitle' => $student['name'] ?? $student['student_name'] ?? 'Student',
    'back'     => '/teacher/class/' . $classId,
    'actions'  => [
        [
            'label'  => 'Download PDF',
            'href'   => '/teacher/class/' . $classId . '/student/' . $student['idStudent'] . '/payments/pdf',
            'icon'   => 'fa-file-pdf',
            'target' => '_blank',
        ],
    ],
];
?>
<div class="tp-page">
        <!-- Student Information Section -->
        <div class="student-info-grid mb-4">
            <div class="info-item">
                <span class="info-label">GR Number:</span>
                <span class="info-value"><?= htmlspecialchars($student['gRNumber'] ?? 'N/A'); ?></span>
            </div>
            <div class="info-item">
                <span class="info-label">Student Name:</span>
                <span class="info-value"><?= htmlspecialchars($student['name'] ?? $student['student_name'] ?? 'N/A'); ?></span>
            </div>
            <div class="info-item">
                <span class="info-label">Parent Name:</span>
                <span class="info-value"><?= htmlspecialchars($student['parent_name'] ?? 'N/A'); ?></span>
            </div>
            <div class="info-item">
                <span class="info-label">Total Paid:</span>
                <span class="badge bg-success fs-6"><?= APP_CURRENCY_SYMBOL . number_format($totalPaid ?? 0, 3); ?></span>
            </div>
        </div>

        <hr class="my-4">

        <!-- Payment History Table -->
        <!-- Payment History Table -->
        <?php if (empty($payments)): ?>
            <div class="text-center text-muted py-5">
                <i class="fas fa-inbox fa-4x mb-3 d-block opacity-50"></i>
                <p class="fs-5">No payment records found for this student.</p>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-hover table-striped align-middle">
                    <thead class="table-dark">
                        <tr>
                            <th style="width: 8%;">Receipt #</th>
                            <th style="width: 12%;">Date</th>
                            <th style="width: 20%;">Particulars</th>
                            <th style="width: 10%;">Month</th>
                            <th style="width: 8%;">Year</th>
                            <th style="width: 15%;">Subscription Period</th>
                            <th style="width: 12%;">Payment Method</th>
                            <th style="width: 10%;" class="text-end">Amount</th>
                        </tr>
                    </thead>
                    <tbody>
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
                                    'online_mpgs' => '<span class="badge bg-info">Online (MPGS)</span>',
                                    'benefit_pay' => '<span class="badge bg-warning text-dark">BenefitPay</span>',
                                    default => '<span class="badge bg-secondary">' . htmlspecialchars($payment['method'] ?? 'N/A') . '</span>'
                                };
                            ?>
                            <tr>
                                <td>
                                    <strong><?= htmlspecialchars($payment['idPayment'] ?? $payment['receipt_number'] ?? 'N/A'); ?></strong>
                                </td>
                                <td>
                                    <small><?= date('d M Y', strtotime($payment['payment_date'] ?? $payment['creation_date'] ?? 'now')); ?></small><br>
                                    <small class="text-muted"><?= date('h:i A', strtotime($payment['payment_date'] ?? $payment['creation_date'] ?? 'now')); ?></small>
                                </td>
                                <td><?= $particulars; ?></td>
                                <td><?= htmlspecialchars($month); ?></td>
                                <td><?= htmlspecialchars($year); ?></td>
                                <td><small><?= $subscriptionPeriod; ?></small></td>
                                <td><?= $methodDisplay; ?></td>
                                <td class="text-end">
                                    <strong><?= APP_CURRENCY_SYMBOL . number_format($payment['amount'] ?? 0, 3); ?></strong>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                    <tfoot class="table-light">
                        <tr>
                            <td colspan="7" class="text-end"><strong>Total Amount Paid:</strong></td>
                            <td class="text-end">
                                <strong class="text-success fs-5">
                                    <?= APP_CURRENCY_SYMBOL . number_format($totalPaid ?? 0, 3); ?>
                                </strong>
                            </td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        <?php endif; ?>
  </div>
