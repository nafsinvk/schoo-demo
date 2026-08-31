<!-- app/Views/parent/success.php -->
<div class="card">
    <div class="card-header bg-success text-white">
        <i class="fas fa-check-circle me-2"></i> Payment Successful
    </div>
    <div class="card-body">
        <?php if (isset($message)): ?>
            <div class="alert alert-success"><?= htmlspecialchars($message); ?></div>
        <?php endif; ?>

        <p class="lead">Thank you! Your payment has been processed successfully. A confirmation email with the receipt has been sent to your registered email address.</p>
        <p>You can view and download a copy of your receipt below.</p>

        <hr class="my-4">

        <!-- This is the receipt display section, mirroring your other receipt views -->
        <div id="printableReceipt">
            <?php if (!empty($payments)): ?>
                <?php
                    $firstPayment = $payments[0];
                    $grandTotal = 0;
                    
                    // Separate payments by type for clear display
                    $subscription_and_misc_fees = [];
                    $book_sale_payments = [];
                    foreach ($payments as $p) {
                        if (($p['payment_type'] ?? 'subscription') === 'book_sale') {
                            $book_sale_payments[] = $p;
                        } else {
                            $subscription_and_misc_fees[] = $p;
                        }
                        $grandTotal += $p['amount'];
                    }
                ?>

                <!-- Header & Student/Payment Info -->
                <div class="row mb-4">
                    <div class="col-md-6">
                        <h5>Student Information</h5>
                        <p class="mb-1"><strong>Name:</strong> <?= htmlspecialchars($firstPayment['student_name'] ?? 'N/A'); ?></p>
                        <p class="mb-1"><strong>GR Number:</strong> <?= htmlspecialchars($firstPayment['gRNumber'] ?? 'N/A'); ?></p>
                    </div>
                    <div class="col-md-6">
                        <h5>Transaction Details</h5>
                        <p class="mb-1"><strong>Receipt ID(s):</strong> <?= htmlspecialchars(implode(', ', array_column($payments, 'idPayment'))); ?></p>
                        <p class="mb-1"><strong>Date:</strong> <?= date('Y-m-d H:i:s', strtotime($firstPayment['creation_date'] ?? 'now')); ?></p>
                        <p class="mb-1"><strong>Method:</strong> <?= ucfirst(htmlspecialchars($firstPayment['method'] ?? 'N/A')); ?></p>
                    </div>
                </div>

                <!-- TABLE FOR SUBSCRIPTION & MISCELLANEOUS FEES -->
                <?php if (!empty($subscription_and_misc_fees)): ?>
                    <h5 class="mb-3">Fee Payments</h5>
                    <div class="table-responsive mb-4">
                        <table class="table table-bordered">
                            <thead><tr><th>Particulars</th><th class="text-end">Amount</th></tr></thead>
                            <tbody>
                                <?php foreach ($subscription_and_misc_fees as $fee): ?>
                                    <tr>
                                        <td>
                                            <?php if (!empty($fee['misc_fee_name'])): echo htmlspecialchars($fee['misc_fee_name']); else: ?>
                                                Subscription Fee for <?= date('F Y', mktime(0, 0, 0, $fee['month'], 1, $fee['year'])); ?>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-end"><?= APP_CURRENCY_SYMBOL . number_format($fee['amount'], 2); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>

                <!-- TABLE FOR BOOK SALE ITEMS -->
                <?php if (!empty($book_sale_payments)): ?>
                    <h5 class="mb-3">Books Purchased</h5>
                    <div class="table-responsive mb-4">
                        <table class="table table-bordered">
                            <thead><tr><th>Book Name</th><th class="text-center">Qty</th><th class="text-end">Unit Price</th><th class="text-end">Total</th></tr></thead>
                            <tbody>
                                <?php foreach ($book_sale_payments as $payment): ?>
                                    <?php $items = \App\Core\ChargeDescription::items($payment['misc_fee_details'] ?? null); ?>
                                    <?php foreach ($items as $book): ?>
                                        <tr>
                                            <td><?= htmlspecialchars($book['name']); ?></td>
                                            <td class="text-center"><?= (int)$book['quantity']; ?></td>
                                            <td class="text-end"><?= APP_CURRENCY_SYMBOL . number_format($book['price'], 3); ?></td>
                                            <td class="text-end"><?= APP_CURRENCY_SYMBOL . number_format($book['total'], 3); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>

                <!-- GRAND TOTAL -->
                <div class="text-end fs-4 fw-bold border-top pt-2">
                    Grand Total Paid: <span class="text-primary"><?= APP_CURRENCY_SYMBOL . number_format($grandTotal, 2); ?></span>
                </div>

            <?php endif; ?>
        </div>

        <!-- Action Buttons -->
        <hr class="my-4">
        <div class="text-center d-flex justify-content-center gap-2">
            <button onclick="window.print();" class="btn btn-primary btn-lg">
                <i class="fas fa-print me-2"></i>Print Receipt
            </button>
             <a href="/parent/fees/download_receipt/<?= htmlspecialchars($receiptIdentifier); ?>" class="btn btn-secondary btn-lg">
        <i class="fas fa-file-pdf me-2"></i>Download PDF
    </a>
            <a href="/parent/dashboard" class="btn btn-outline-secondary btn-lg">
                <i class="fas fa-arrow-left me-2"></i>Back to Dashboard
            </a>
        </div>
    </div>
</div>

<!-- Add print styles here for a self-contained page, or ensure your main print.css is loaded -->
