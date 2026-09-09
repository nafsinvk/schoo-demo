<?php
// This component is rendered by PdfService into a PDF document.
use App\Config\App; // Access constants like APP_NAME, LOGO_PATH
?>
<?php
// app/Views/components/receipt_template.php

// This template now receives an array called $payments
$firstPayment = $payments[0] ?? null; // Use first payment for common details
if (!$firstPayment) {
    echo "Error: No payment details found.";
    exit();
}
?>
<style>
    body { font-family: 'Helvetica', 'Arial', sans-serif; font-size: 12px; margin: 0; padding: 0; }
    .receipt-container {
        width: 100%;
        max-width: 660px; /* Wider for better PDF view */
        margin: 20px auto;
        padding: 30px;
       /* border: 1px solid #ccc;*/
        box-shadow: 0 0 10px rgba(0,0,0,0.05);
        background-color: #fff;
    }
    .header {
        text-align: center;
        margin-bottom: 30px;
        border-bottom: 2px solid #2A46E0; /* Blue separator */
        padding-bottom: 15px;
    }
    .header img {
        max-width: 180px; /* Larger logo for PDF */
        margin-bottom: 10px;
    }
    .header h1 {
        margin: 0;
        font-size: 32px;
        color: #333;
        font-weight: bold;
    }
    .header p.subtitle {
        margin: 0;
        font-size: 16px;
        color: #555;
        font-style: italic;
    }
    .details-section {
        display: grid;
        grid-template-columns: repeat(2, 1fr); /* Two columns for details */
        gap: 20px;
        margin-bottom: 35px;
        border-bottom: 1px solid #eee;
        padding-bottom: 20px;
    }
    .details-section h4 {
        border-bottom: 1px solid #2A46E0;
        padding-bottom: 8px;
        margin-bottom: 15px;
        font-size: 18px;
        color: #2A46E0;
        font-weight: bold;
    }
    .details-section p {
        margin: 5px 0;
        font-size: 13px;
        line-height: 1.5;
    }
    .details-section p strong {
        color: #555;
        display: inline-block;
        width: 120px; /* Align labels */
    }

    .fees-table {
        width: 100%;
        border-collapse: collapse;
        margin-bottom: 30px;
    }
    .fees-table th, .fees-table td {
        border: 1px solid #ddd;
        padding: 10px 12px;
        text-align: left;
        font-size: 13px;
    }
    .fees-table th {
        background-color: #f2f2f2;
        color: #333;
        font-weight: bold;
        font-size: 14px;
    }
    .fees-table td.text-end {
        text-align: right;
    }
    .fees-table tbody tr:nth-child(even) {
        background-color: #f9f9f9;
    }

    .total-section {
        text-align: right;
        margin-top: 25px;
        padding-top: 15px;
        border-top: 1px dashed #ccc;
    }
    .total-section p {
        margin: 8px 0;
        font-size: 18px;
        font-weight: bold;
        color: #2c3e50;
    }
    .footer {
        text-align: center;
        margin-top: 50px;
        padding-top: 20px;
        border-top: 1px solid #eee;
        font-size: 11px;
        color: #777;
        line-height: 1.6;
    }
    .footer p { margin: 5px 0; }
</style>

<div class="receipt-container">
    <div class="header">
        <img src="<?= LOGO_PDF_SRC; ?>" alt="<?= APP_NAME; ?> Logo">
        <h1>Payment Receipt</h1>
    </div>

    <!-- Common Details from the first payment -->
    <div class="details-section">
        <div>
            <h4>Payment Details</h4>
            <p><strong>Receipt ID(s):</strong> <?= htmlspecialchars(implode(', ', array_column($payments, 'idPayment'))); ?></p>
            <?php
                // A receipt goes to a parent, so it must not be able to print a PHP
                // warning or "1970-01-01" if a key is missing from the row.
                $receiptDate = $firstPayment['creation_date']
                            ?? $firstPayment['payment_date']
                            ?? $firstPayment['transaction_date']
                            ?? null;
            ?>
            <p><strong>Date:</strong> <?= $receiptDate ? date('Y-m-d H:i:s', strtotime((string)$receiptDate)) : '—'; ?></p>
            <p><strong>Method:</strong> <?= ucfirst($firstPayment['method']); ?></p>
            <?php if (!empty($firstPayment['payment_reference'])): ?>
                <p><strong>Reference:</strong> <?= htmlspecialchars($firstPayment['payment_reference']); ?></p>
            <?php endif; ?>
        </div>
        <div>
            <h4>Student Information</h4>
            <p><strong>Name:</strong> <?= htmlspecialchars($firstPayment['student_name']); ?></p>
            <p><strong>GR Number:</strong> <?= htmlspecialchars($firstPayment['gRNumber']); ?></p>
            <p><strong>Processed By:</strong> <?= htmlspecialchars($firstPayment['admin_full_name'] ?? 'N/A'); ?></p>
        </div>
    </div>

    <!-- Table of all payments -->
    
    <?php
        // Separate payments by type for clear display
        $subscription_and_misc_fees = [];
        $book_sale_payments = [];
        $grandTotal = 0;
        // Cash banked as advance credit is money the parent handed over; a charge
        // settled from credit took no cash today. Read the same way the cash report
        // reads it, so the receipt and the drawer agree.
        $advanceTaken = 0.0;
        $creditUsed = 0.0;
        // Tax is read off the payment rows, never recomputed from today's settings —
        // a receipt reprinted after a rate change must still show the rate charged.
        $totalNet = 0.0;
        $totalTax = 0.0;
        $taxRates = [];

        foreach ($payments as $payment) {
            // A charge is itemised or it is not; payment_type is not consulted. Book
            // charges raised at admission onboarding are tagged 'misc_fee', and keying on
            // the tag is what printed their raw JSON on the parent's receipt.
            $isItemised = \App\Core\ChargeDescription::isItemised($payment['misc_fee_details'] ?? null);

            if (($payment['payment_type'] ?? 'subscription') === 'book_sale' || $isItemised) {
                $book_sale_payments[] = $payment;
            } else {
                $subscription_and_misc_fees[] = $payment;
            }
            $grandTotal += $payment['amount'];
            $advanceTaken += (float) ($payment['advance_taken'] ?? 0);
            $creditUsed   += (float) ($payment['credit_used'] ?? 0);

            $lineTax = (float) ($payment['tax_amount'] ?? 0);
            $totalTax += $lineTax;
            // net_amount is null on every payment taken before VAT existed; those rows
            // are wholly net by definition.
            $totalNet += $payment['net_amount'] !== null
                ? (float) $payment['net_amount']
                : (float) $payment['amount'];
            if ($lineTax > 0) {
                $taxRates[(string) (float) ($payment['tax_rate'] ?? 0)] = true;
            }
        }
        $hasTax = $totalTax > 0;
    ?>

    <!-- === TABLE FOR SUBSCRIPTION & MISCELLANEOUS FEES === -->
    <?php if (!empty($subscription_and_misc_fees)): ?>
        <h4 style="font-size: 12pt; color: #2A46E0;">Fee Payments</h4>
        <table class="fees-table">
            <thead>
                <tr>
                    <th>Particulars</th>
                    <th class="text-end">Amount</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($subscription_and_misc_fees as $fee): ?>
                    <tr>
                        <td>
                            <?php
                                if (!empty($fee['misc_fee_name'])) {
                                    echo htmlspecialchars($fee['misc_fee_name']);
                                    // The admin's note, when there is one. Itemised charges
                                    // never reach here — they are listed in their own table.
                                    $note = $fee['misc_fee_details'] ?? '';
                                    if (trim((string)$note) !== '' && !\App\Core\ChargeDescription::isItemised($note)) {
                                        echo '<br><span style="font-size:9pt;color:#555;font-style:italic;">'
                                            . htmlspecialchars($note)
                                            . '</span>';
                                    }
                                } else {
                                    echo "Subscription Fee for " . date('F Y', mktime(0, 0, 0, $fee['month'], 1, $fee['year']));
                                    // Add ADVANCE marker for future months
                                    if (isset($fee['is_advance']) && $fee['is_advance'] == 1) {
                                        echo ' <span style="background-color: #17a2b8; color: white; padding: 3px 8px; border-radius: 3px; font-size: 10px; font-weight: bold;">ADVANCE</span>';
                                    }
                                }
                            ?>
                        </td>
                        <td class="text-end"><?= APP_CURRENCY_SYMBOL . number_format($fee['amount'], 3); ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>

    <!-- === TABLE FOR BOOK SALE ITEMS === -->
    <?php if (!empty($book_sale_payments)): ?>
        <h4 style="font-size: 12pt; color: #2A46E0;">Books Purchased</h4>
        <table class="fees-table">
            <thead>
                <tr>
                    <th>Book Name</th>
                    <th class="text-center">Quantity</th>
                    <th class="text-end">Unit Price</th>
                    <th class="text-end">Total</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($book_sale_payments as $payment): ?>
                    <?php $items = \App\Core\ChargeDescription::items($payment['misc_fee_details'] ?? null); ?>
                    <?php if ($items): ?>
                        <?php foreach ($items as $book): ?>
                            <tr>
                                <td><?= htmlspecialchars($book['name']); ?></td>
                                <td class="text-center"><?= (int)$book['quantity']; ?></td>
                                <td class="text-end"><?= APP_CURRENCY_SYMBOL . number_format($book['price'], 3); ?></td>
                                <td class="text-end"><?= APP_CURRENCY_SYMBOL . number_format($book['total'], 3); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <?php /* A book payment with no item detail still has to show something. */ ?>
                        <tr>
                            <td><?= htmlspecialchars($payment['misc_fee_name'] ?: 'Book Sale'); ?></td>
                            <td class="text-center">—</td>
                            <td class="text-end">—</td>
                            <td class="text-end"><?= APP_CURRENCY_SYMBOL . number_format((float)$payment['amount'], 3); ?></td>
                        </tr>
                    <?php endif; ?>
                    <?php
                        // A book sale may now be part paid. The items above are what was
                        // bought; this says how much of it this payment covered, so the
                        // lines still add up to the total below.
                        $itemsTotal = 0.0;
                        foreach ($items as $b) { $itemsTotal += (float) $b['total']; }
                        $paidForBooks = (float) $payment['amount'];
                    ?>
                    <?php if ($items && $paidForBooks < $itemsTotal - 0.0005): ?>
                        <tr>
                            <td colspan="3" style="text-align:right;font-style:italic;">Paid towards these books</td>
                            <td class="text-end"><strong><?= APP_CURRENCY_SYMBOL . number_format($paidForBooks, 3); ?></strong></td>
                        </tr>
                        <tr>
                            <td colspan="3" style="text-align:right;font-style:italic;">Balance still owed on books</td>
                            <td class="text-end"><strong><?= APP_CURRENCY_SYMBOL . number_format($itemsTotal - $paidForBooks, 3); ?></strong></td>
                        </tr>
                    <?php endif; ?>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>

    <!-- === GRAND TOTAL === -->
    <?php if ($hasTax): ?>
        <?php
            // One rate on the receipt gets named; a receipt spanning a rate change just
            // says "VAT" rather than claiming a single rate that is not true of every line.
            $rateLabel = count($taxRates) === 1
                ? ' (' . \App\Services\TaxService::formatRate((float) array_key_first($taxRates)) . ')'
                : '';
        ?>
        <table class="fees-table" style="margin-left:auto;width:auto;min-width:260px;">
            <tbody>
                <tr>
                    <td>Subtotal (excl. VAT)</td>
                    <td class="text-end"><?= APP_CURRENCY_SYMBOL . number_format($totalNet, 3); ?></td>
                </tr>
                <tr>
                    <td>VAT<?= $rateLabel; ?></td>
                    <td class="text-end"><?= APP_CURRENCY_SYMBOL . number_format($totalTax, 3); ?></td>
                </tr>
            </tbody>
        </table>
    <?php endif; ?>

    <?php if ($advanceTaken > 0.0005 || $creditUsed > 0.0005): ?>
        <table class="fees-table" style="margin-left:auto;width:auto;min-width:300px;">
            <tbody>
                <tr><td>Applied to the charges above</td>
                    <td class="text-end"><?= APP_CURRENCY_SYMBOL . number_format($grandTotal, 3); ?></td></tr>
                <?php if ($advanceTaken > 0.0005): ?>
                <tr><td>Held on account for future fees</td>
                    <td class="text-end"><?= APP_CURRENCY_SYMBOL . number_format($advanceTaken, 3); ?></td></tr>
                <?php endif; ?>
                <?php if ($creditUsed > 0.0005): ?>
                <tr><td>Paid from advance credit held on account</td>
                    <td class="text-end">-<?= APP_CURRENCY_SYMBOL . number_format($creditUsed, 3); ?></td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    <?php endif; ?>

    <div class="grand-total">
        <?php $cashReceived = round($grandTotal + $advanceTaken - $creditUsed, 3); ?>
        Total received: <span><?= APP_CURRENCY_SYMBOL . number_format($cashReceived, 3); ?></span>
    </div>

    <?php $vatNumber = \App\Services\TaxService::registrationNumber(); ?>
    <?php if ($hasTax && $vatNumber !== ''): ?>
        <!-- A tax invoice is only a tax invoice if it carries the registration number. -->
        <div style="font-size:9pt;color:#555;margin-top:6px;text-align:right;">
            VAT registration no. <?= htmlspecialchars($vatNumber); ?>
        </div>
    <?php endif; ?>

    <div class="footer">
        <p>This is a computer-generated receipt and does not require a physical signature.</p>
        <p>Thank you for your payment!</p>
        <p><?= APP_NAME; ?></p>
    </div>
</div>