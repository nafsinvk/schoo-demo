<div class="card">
    <div class="card-header">
        Payment Receipt
    </div>
    <div class="card-body">
        <?php if (!empty($payments)): ?>
            <div id="printableReceipt">
                <?php $firstPayment = $payments[0]; // Use the first payment for common details ?>

                <!-- === HEADER & STUDENT/PAYMENT INFO === -->
                <div class="receipt-header text-center mb-4 pb-3 border-bottom">
                    <img src="<?= htmlspecialchars($logoPath); ?>" alt="<?= APP_NAME; ?> Logo" class="img-fluid mb-2" style="max-width: 150px;">
                    <h2 class="mb-1">Payment Receipt</h2>
                </div>

                <div class="row mb-4">
                    <div class="col-md-6 mb-3">
                        <h5>Student Information</h5>
                        <p class="mb-1"><strong>Name:</strong> <?= htmlspecialchars($firstPayment['student_name'] ?? 'N/A'); ?></p>
                        <p class="mb-1"><strong>GR Number:</strong> <?= htmlspecialchars($firstPayment['gRNumber'] ?? 'N/A'); ?></p>
                    </div>
                    <div class="col-md-6">
                        <h5>Transaction Details</h5>
                        <p class="mb-1"><strong>Receipt ID(s):</strong> <?= htmlspecialchars(implode(', ', array_column($payments, 'idPayment'))); ?></p>
                        <p class="mb-1"><strong>Date:</strong> <?= date('Y-m-d H:i:s', strtotime($firstPayment['creation_date'] ?? 'now')); ?></p>
                        <p class="mb-1"><strong>Method:</strong> <?= ucfirst(htmlspecialchars($firstPayment['method'] ?? 'N/A')); ?></p>
                        <?php if (!empty($firstPayment['payment_reference'])): ?>
                            <p class="mb-1"><strong>Reference:</strong> <?= htmlspecialchars($firstPayment['payment_reference']); ?></p>
                        <?php endif; ?>
                        <p class="mb-1"><strong>Processed By:</strong> <?= htmlspecialchars($firstPayment['admin_full_name'] ?? 'N/A'); ?></p>
                    </div>
                </div>

                <hr>
                
                <?php
                    // Separate payments by type for clear display
                    $subscription_and_misc_fees = [];
                    $book_sale_payments = [];
                    $grandTotal = 0;
                    // Read off the payment rows, never recomputed from current settings: a receipt
                    // reprinted after a rate change must still show the rate that was charged.
                    $totalNet = 0.0;
                    $totalTax = 0.0;
                    $taxRates = [];
                    // What actually crossed the counter, which is not the same as what was applied
                    // to charges. Cash banked as advance credit is money the parent handed over;
                    // a charge settled from credit took no cash today. The cash report has always
                    // read it this way, and the receipt now agrees with it.
                    $advanceTaken = 0.0;
                    $creditUsed = 0.0;

                    foreach ($payments as $payment) {
                        // Itemised charges are listed in the Books Purchased table whatever
                        // payment_type says — onboarding raises book charges as 'misc_fee'.
                        $isItemised = \App\Core\ChargeDescription::isItemised($payment['misc_fee_details'] ?? null);

                        if (($payment['payment_type'] ?? 'subscription') === 'book_sale' || $isItemised) {
                            $book_sale_payments[] = $payment;
                        } else {
                            $subscription_and_misc_fees[] = $payment;
                        }
                        $grandTotal += $payment['amount'];
                        $advanceTaken += (float) ($payment['advance_taken'] ?? 0);
                        $creditUsed   += (float) ($payment['credit_used'] ?? 0);

                        $lineTax   = (float) ($payment['tax_amount'] ?? 0);
                        $totalTax += $lineTax;
                        // net_amount is null on payments taken before VAT existed; wholly net by definition.
                        $totalNet += ($payment['net_amount'] ?? null) !== null
                            ? (float) $payment['net_amount']
                            : (float) $payment['amount'];
                        if ($lineTax > 0) {
                            $taxRates[(string) (float) ($payment['tax_rate'] ?? 0)] = true;
                        }
                    }
                ?>

                <!-- === TABLE FOR SUBSCRIPTION & MISCELLANEOUS FEES === -->
                <?php if (!empty($subscription_and_misc_fees)): ?>
                    <h5 class="mb-3">Fee Payments</h5>
                    <div class="table-responsive mb-4">
                        <table class="table table-striped">
                            <thead>
                                <tr>
                                    <th>Particulars</th>
                                    <th>Year</th>
                                    <th class="text-end">Amount</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($subscription_and_misc_fees as $fee): ?>
                                    <tr>
                                        <td>
                                            <?php if (!empty($fee['misc_fee_name'])): ?>
                                                <?= htmlspecialchars($fee['misc_fee_name']); ?>
                                            <?php else: ?>
                                                Subscription Fee for <?= date('F', mktime(0, 0, 0, $fee['month'], 10)); ?>
                                                <?php if (isset($fee['is_advance']) && $fee['is_advance'] == 1): ?>
                                                    <span class="badge bg-info text-white ms-2">ADVANCE</span>
                                                <?php endif; ?>
                                            <?php endif; ?>
                                        </td>
                                        <td><?= htmlspecialchars($fee['year'] ?? '-'); ?></td>
                                        <td class="text-end"><?= APP_CURRENCY_SYMBOL . number_format($fee['amount'], 3); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>

                <!-- === TABLE FOR BOOK SALE ITEMS === -->
                <?php if (!empty($book_sale_payments)): ?>
                    <h5 class="mb-3">Books Purchased</h5>
                    <div class="table-responsive mb-4">
                        <table class="table table-striped">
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
                                        <tr>
                                            <td><?= htmlspecialchars($payment['misc_fee_name'] ?: 'Book Sale'); ?></td>
                                            <td class="text-center">&mdash;</td>
                                            <td class="text-end">&mdash;</td>
                                            <td class="text-end"><?= APP_CURRENCY_SYMBOL . number_format((float)$payment['amount'], 3); ?></td>
                                        </tr>
                                    <?php endif; ?>
                                    <?php
                                        // A book sale may now be part paid. The items above are
                                        // what was bought; this says how much of it this payment
                                        // covered, so the lines still add up to the total below.
                                        $itemsTotal = 0.0;
                                        foreach ($items as $b) { $itemsTotal += (float) $b['total']; }
                                        $paidForBooks = (float) $payment['amount'];
                                    ?>
                                    <?php if ($items && $paidForBooks < $itemsTotal - 0.0005): ?>
                                        <tr>
                                            <td colspan="3" class="text-end fst-italic">Paid towards these books</td>
                                            <td class="text-end fw-bold"><?= APP_CURRENCY_SYMBOL . number_format($paidForBooks, 3); ?></td>
                                        </tr>
                                        <tr class="table-warning">
                                            <td colspan="3" class="text-end fst-italic">Balance still owed on books</td>
                                            <td class="text-end fw-bold"><?= APP_CURRENCY_SYMBOL . number_format($itemsTotal - $paidForBooks, 3); ?></td>
                                        </tr>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>

                <!-- === GRAND TOTAL === -->
                <?php if ($totalTax > 0): ?>
                    <?php
                        // A receipt spanning a rate change says only "VAT", rather than naming a
                        // rate that is not true of every line printed on it.
                        $rateLabel = count($taxRates) === 1
                            ? ' (' . \App\Services\TaxService::formatRate((float) array_key_first($taxRates)) . ')'
                            : '';
                    ?>
                    <div class="text-end border-top pt-3">
                        <div>Subtotal (excl. VAT):
                            <span class="ms-2"><?= APP_CURRENCY_SYMBOL . number_format($totalNet, 3); ?></span></div>
                        <div>VAT<?= $rateLabel; ?>:
                            <span class="ms-2"><?= APP_CURRENCY_SYMBOL . number_format($totalTax, 3); ?></span></div>
                    </div>
                <?php endif; ?>

                <?php if ($advanceTaken > 0.0005 || $creditUsed > 0.0005): ?>
                    <div class="text-end border-top pt-3">
                        <div>Applied to the charges above:
                            <span class="ms-2"><?= APP_CURRENCY_SYMBOL . number_format($grandTotal, 3); ?></span></div>
                        <?php if ($advanceTaken > 0.0005): ?>
                            <div>Held on account for future fees:
                                <span class="ms-2"><?= APP_CURRENCY_SYMBOL . number_format($advanceTaken, 3); ?></span></div>
                        <?php endif; ?>
                        <?php if ($creditUsed > 0.0005): ?>
                            <div>Paid from advance credit held on account:
                                <span class="ms-2">&minus;<?= APP_CURRENCY_SYMBOL . number_format($creditUsed, 3); ?></span></div>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>

                <div class="text-end fs-4 fw-bold border-top pt-3">
                    <?php $cashReceived = round($grandTotal + $advanceTaken - $creditUsed, 3); ?>
                    Total received: <span class="text-primary"><?= APP_CURRENCY_SYMBOL . number_format($cashReceived, 3); ?></span>
                </div>

                <?php $vatNumber = \App\Services\TaxService::registrationNumber(); ?>
                <?php if ($totalTax > 0 && $vatNumber !== ''): ?>
                    <!-- A tax invoice is only a tax invoice if it carries the number. -->
                    <div class="text-end text-muted small mt-1">
                        VAT registration no. <?= htmlspecialchars($vatNumber); ?>
                    </div>
                <?php endif; ?>
            </div><!-- End #printableReceipt -->

            <hr class="my-4">

            <!-- === ACTIONS SECTION (Kept as is) === -->
            <?php if (isset($awaitingEmailUpdate) && $awaitingEmailUpdate): ?>
                <div class="alert alert-warning mt-3 mb-4">
                    Parent's email is missing. Update it below to send the e-receipt.
                </div>
                <form action="/admin/fees/update_parent_email" method="POST" class="row g-3 justify-content-center mb-4">
        <?= \App\Core\Csrf::field() ?>
                    <input type="hidden" name="payment_ids" value="<?= htmlspecialchars(implode('-', array_column($payments, 'idPayment'))); ?>">
                    <input type="hidden" name="parent_id" value="<?= htmlspecialchars($firstPayment['idParents']); ?>">
                    <div class="col-md-6">
                        <input type="email" class="form-control" name="new_parent_email" placeholder="Enter parent's email" required>
                    </div>
                    <div class="col-md-3">
                        <button type="submit" class="btn btn-info w-100">Update & Send E-Receipt</button>
                    </div>
                </form>
            <?php endif; ?>
            
            <!-- Flash Messages -->
            <?php if (isset($message)): ?><div class="alert alert-success"><?= htmlspecialchars($message); ?></div><?php endif; ?>
            <?php if (isset($error)): ?><div class="alert alert-danger"><?= htmlspecialchars($error); ?></div><?php endif; ?>
            <?php if (isset($warning)): ?><div class="alert alert-warning"><?= htmlspecialchars($warning); ?></div><?php endif; ?>

            <!-- Buttons -->
            <div class="mt-4 text-center d-flex justify-content-center gap-2">
                <button onclick="window.print();" class="btn btn-primary btn-lg">Print Receipt</button>
                <a href="/admin/fees/download_receipt/<?= htmlspecialchars(implode('-', array_column($payments, 'idPayment'))); ?>" class="btn btn-secondary btn-lg">Download PDF</a>
                <a href="/admin/fees" class="btn btn-outline-secondary btn-lg">Dashboard / Search</a>
            </div>

        <?php else: ?>
            <p class="text-danger">Receipt details could not be loaded.</p>
            <a href="/admin/fees" class="btn btn-secondary btn-lg">Back to Dashboard</a>
        <?php endif; ?>
    </div>
</div>