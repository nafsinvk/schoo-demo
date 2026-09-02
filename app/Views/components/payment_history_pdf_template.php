<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Payment History</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        body {
            font-family: 'Helvetica', 'Arial', sans-serif;
            font-size: 12px;
            line-height: 1.4;
            color: #333;
            margin: 0;
            padding: 0;
        }
        .document-container {
            width: 100%;
            max-width: 660px;
            margin: 20px auto;
            padding: 30px;
            background-color: #fff;
        }
        .header {
            text-align: center;
            margin-bottom: 20px;
            padding-bottom: 15px;
            border-bottom: 2px solid #2A46E0;
        }
        .logo {
            max-width: 180px;
            margin-bottom: 10px;
        }
        .header h1 {
            font-size: 32px;
            color: #333;
            margin: 10px 0 5px 0;
            font-weight: bold;
        }
        .header h2 {
            font-size: 16px;
            color: #555;
            font-weight: normal;
            font-style: italic;
        }
        .student-info {
            background-color: #f9f9f9;
            padding: 15px;
            margin-bottom: 20px;
            border: 1px solid #ddd;
        }
        .student-info table {
            width: 100%;
        }
        .student-info td {
            padding: 5px;
            font-size: 13px;
        }
        .student-info strong {
            color: #555;
            display: inline-block;
            min-width: 120px;
        }
        .summary-box {
            background-color: #2A46E0;
            color: white;
            padding: 15px;
            text-align: center;
            margin-bottom: 20px;
        }
        .summary-box h3 {
            font-size: 14px;
            margin-bottom: 5px;
        }
        .summary-box .amount {
            font-size: 24px;
            font-weight: bold;
        }
        table.payment-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 20px;
        }
        table.payment-table thead {
            background-color: #f2f2f2;
            color: #333;
        }
        table.payment-table th {
            padding: 10px 5px;
            text-align: left;
            font-size: 11px;
            font-weight: bold;
            border: 1px solid #ddd;
        }
        table.payment-table td {
            padding: 8px 5px;
            border: 1px solid #ddd;
            font-size: 11px;
        }
        table.payment-table tbody tr:nth-child(even) {
            background-color: #f9f9f9;
        }
        .text-right {
            text-align: right;
        }
        .text-center {
            text-align: center;
        }
        .total-row {
            background-color: #f9f9f9 !important;
            font-weight: bold;
            border-top: 2px solid #2A46E0;
        }
        .total-row td {
            padding: 12px 5px;
            font-size: 13px;
        }
        .badge {
            display: inline-block;
            padding: 3px 8px;
            border-radius: 3px;
            font-size: 9px;
            font-weight: bold;
        }
        .badge-success { background-color: #27ae60; color: white; }
        .badge-primary { background-color: #3498db; color: white; }
        .badge-info { background-color: #17a2b8; color: white; }
        .badge-warning { background-color: #f39c12; color: white; }
        .badge-secondary { background-color: #95a5a6; color: white; }
        .footer {
            margin-top: 30px;
            padding-top: 15px;
            border-top: 1px solid #eee;
            text-align: center;
            font-size: 11px;
            color: #777;
            line-height: 1.6;
        }
        .footer p {
            margin: 5px 0;
        }
        .page-break {
            page-break-after: always;
        }
    </style>
</head>
<body>
<div class="document-container">
    <!-- Header -->
    <div class="header">
        <img src="<?= LOGO_PDF_SRC; ?>" alt="<?= APP_NAME; ?> Logo" class="logo">
        <h1>Payment History</h1>
    </div>

    <!-- Student Information -->
    <div class="student-info">
        <table>
            <tr>
                <td><strong>Student Name:</strong> <?= htmlspecialchars(ucwords(strtolower($student['name'] ?? 'N/A'))); ?></td>
                <td><strong>GR Number:</strong> <?= htmlspecialchars($student['gRNumber'] ?? 'N/A'); ?></td>
            </tr>
            <tr>
                <td><strong>Parent Name:</strong> <?= htmlspecialchars(ucwords(strtolower($student['parent_name'] ?? 'N/A'))); ?></td>
                <td><strong>Report Date:</strong> <?= date('d F Y'); ?></td>
            </tr>
        </table>
    </div>

    <!-- Total Summary -->
    <div class="summary-box">
        <h3>Total Amount Paid</h3>
        <div class="amount"><?= APP_CURRENCY_SYMBOL . number_format($totalPaid, 3); ?></div>
    </div>

    <!-- Payment Table -->
    <table class="payment-table">
        <thead>
            <tr>
                <th style="width: 8%;">Receipt #</th>
                <th style="width: 12%;">Date</th>
                <th style="width: 25%;">Particulars</th>
                <th style="width: 10%;">Month</th>
                <th style="width: 8%;">Year</th>
                <th style="width: 15%;">Subscription Period</th>
                <th style="width: 12%;">Method</th>
                <th style="width: 10%;" class="text-right">Amount</th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($payments)): ?>
                <tr>
                    <td colspan="8" class="text-center" style="padding: 30px;">
                        No payment records found.
                    </td>
                </tr>
            <?php else: ?>
                <?php foreach ($payments as $payment): ?>
                    <?php
                        // Determine payment type
                        $particulars = 'N/A';
                        $month = '';
                        $year = $payment['year'] ?? '';
                        $period = '';
                        
                        if (!empty($payment['subscription_name'])) {
                            $particulars = htmlspecialchars($payment['subscription_name']);
                            if (!empty($payment['month'])) {
                                $month = date('M', mktime(0, 0, 0, $payment['month'], 10));
                            }
                            if (!empty($payment['particular_name'])) {
                                $period = htmlspecialchars($payment['particular_name']);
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
                            $particulars = 'Books: ' . htmlspecialchars($payment['books_purchased']);
                        }
                        
                        // Payment method
                        $method = match($payment['method'] ?? '') {
                            'cash' => 'Cash',
                            'card' => 'Card',
                            'online' => 'Online',
                            'online_mpgs' => 'Credit Card',
                            'online_benefit' => 'Debit Card (Benefit)',
                            'benefit_pay' => 'BenefitPay',
                            default => htmlspecialchars($payment['method'] ?? 'N/A')
                        };
                    ?>
                    <tr>
                        <td><?= htmlspecialchars($payment['idPayment']); ?></td>
                        <td><?= date('d/m/Y', strtotime($payment['payment_date'])); ?></td>
                        <?php /* $particulars is built above and already escaped. The cell
                                 used to print the parent's name on every row, which made the
                                 column useless — the same parent, repeated, instead of what
                                 was paid for. */ ?>
                        <td><?= $particulars; ?></td>
                        <td><?= $month; ?></td>
                        <td><?= $year; ?></td>
                        <td style="font-size: 9px;"><?= $period; ?></td>
                        <td><?= $method; ?></td>
                        <td class="text-right"><strong><?= APP_CURRENCY_SYMBOL . number_format($payment['amount'], 3); ?></strong></td>
                    </tr>
                <?php endforeach; ?>
                
                <!-- Total Row -->
                <tr class="total-row">
                    <td colspan="7" class="text-right"><strong>TOTAL PAID:</strong></td>
                    <td class="text-right"><strong><?= APP_CURRENCY_SYMBOL . number_format($totalPaid, 3); ?></strong></td>
                </tr>
            <?php endif; ?>
        </tbody>
    </table>

    <!-- Footer -->
    <div class="footer">
        <p>This is a computer-generated document and does not require a physical signature.</p>
        <p>Thank you for your payment!</p>
        <p><?= APP_NAME; ?></p>
        <p>Generated on <?= date('d F Y \a\t h:i A'); ?></p>
    </div>
</div>
</body>
</html>
