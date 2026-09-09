<div class="card">
    <div class="card-header">
        Confirm Payment Details
    </div>
    <div class="card-body">
        <h4 class="mb-4">Please review the transaction details before confirming.</h4>

        <!-- Student and Payment Method Details -->
        <div class="mb-4">
            <p><strong>Student:</strong> <?= htmlspecialchars($paymentDetails['student']['name']); ?> (GR: <?= htmlspecialchars($paymentDetails['student']['gRNumber']); ?>)</p>
            <p><strong>Payment Method:</strong> <?= ucfirst(htmlspecialchars($paymentDetails['payment_method'])); ?></p>
            <?php if (!empty($paymentDetails['transaction_date'])): ?>
                <p><strong>Transaction Date:</strong> <?= date('d M Y', strtotime($paymentDetails['transaction_date'])); ?></p>
            <?php endif; ?>
            <?php if (!empty($paymentDetails['payment_reference'])): ?>
                <p><strong>Payment Reference:</strong> <?= htmlspecialchars($paymentDetails['payment_reference']); ?></p>
            <?php endif; ?>
        </div>

        <hr>

        <?php $totalAmount = 0; ?>

        <!-- === TABLE FOR SUBSCRIPTION & MISCELLANEOUS FEES === -->
        <?php if (!empty($paymentDetails['fees_to_pay'])): ?>
            <h5 class="mb-3">Fees to be Paid:</h5>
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
                        <?php foreach ($paymentDetails['fees_to_pay'] as $fee): ?>
                            <tr>
                                <td>
                                    <?= htmlspecialchars($fee['month_name']); ?>
                                    <?php if (isset($fee['is_advance']) && $fee['is_advance'] == 1): ?>
                                        <span class="badge bg-info text-white ms-2">ADVANCE</span>
                                    <?php endif; ?>
                                </td>
                                <td><?= htmlspecialchars($fee['year'] ?? '-'); ?></td>
                                <td class="text-end"><?= APP_CURRENCY_SYMBOL . number_format($fee['fee_amount'], 2); ?></td>
                            </tr>
                            <?php $totalAmount += $fee['fee_amount']; ?>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>

        <!-- === TABLE FOR BOOK SALE ITEMS === -->
        <?php if (!empty($paymentDetails['books_to_pay'])): ?>
            <h5 class="mb-3">Books to be Purchased:</h5>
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
                        <?php foreach ($paymentDetails['books_to_pay'] as $book): ?>
                            <?php $lineTotal = $book['quantity'] * $book['price']; ?>
                            <tr>
                                <td><?= htmlspecialchars($book['name']); ?></td>
                                <td class="text-center"><?= htmlspecialchars($book['quantity']); ?></td>
                                <td class="text-end"><?= APP_CURRENCY_SYMBOL . number_format($book['price'], 2); ?></td>
                                <td class="text-end"><?= APP_CURRENCY_SYMBOL . number_format($lineTotal, 2); ?></td>
                            </tr>
                            <?php $totalAmount += $lineTotal; ?>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>

        <!-- === GRAND TOTAL === -->
        <div class="text-end fs-4 fw-bold border-top pt-3">
            Total Amount to be Paid: <span class="text-primary"><?= APP_CURRENCY_SYMBOL . number_format($totalAmount, 2); ?></span>
        </div>

        <?php
            // Where the money actually lands. Shown whenever the collection is anything
            // other than "settle everything in cash", so a part payment or an advance is
            // never recorded without the admin having seen it spelled out.
            $received = $paymentDetails['amount_received'] ?? null;
            $credit   = (float)($paymentDetails['credit_to_apply'] ?? 0);
            $isSplit  = $received !== null || $credit > 0.0005;

            if ($isSplit):
                $funds  = round((float)$received + $credit, 3);
                $books  = 0.0;
                foreach (($paymentDetails['books_to_pay'] ?? []) as $b) {
                    $books += (int)$b['quantity'] * (float)$b['price'];
                }
                // Books are funded first — the stock has left the shelf — but a short
            // amount now part pays them instead of refusing the sale.
            $booksPaid = round(min($funds, $books), 3);
            $remaining = round($funds - $booksPaid, 3);
        ?>
            <div class="card border-primary mt-4">
                <div class="card-header bg-primary text-white">
                    <i class="fas fa-scale-balanced me-2"></i>How this payment will be applied
                </div>
                <div class="card-body">
                    <div class="row g-3 mb-3">
                        <div class="col-6 col-md-3">
                            <div class="small text-muted text-uppercase">Cash received</div>
                            <div class="fs-5 fw-bold"><?= APP_CURRENCY_SYMBOL . number_format((float)$received, 3) ?></div>
                        </div>
                        <?php if ($credit > 0.0005): ?>
                        <div class="col-6 col-md-3">
                            <div class="small text-muted text-uppercase">Advance credit used</div>
                            <div class="fs-5 fw-bold text-info"><?= APP_CURRENCY_SYMBOL . number_format($credit, 3) ?></div>
                        </div>
                        <?php endif; ?>
                        <div class="col-6 col-md-3">
                            <div class="small text-muted text-uppercase">Charges selected</div>
                            <div class="fs-5 fw-bold"><?= APP_CURRENCY_SYMBOL . number_format($totalAmount, 3) ?></div>
                        </div>
                    </div>

                    <table class="table table-sm align-middle mb-0">
                        <thead class="table-light">
                            <tr><th>Charge</th><th class="text-end">Due</th><th class="text-end">Paid now</th><th>Result</th></tr>
                        </thead>
                        <tbody>
                        <?php if ($books > 0): ?>
                            <tr class="<?= $booksPaid < $books - 0.0005 ? 'table-info' : '' ?>">
                                <td>Book sale</td>
                                <td class="text-end"><?= APP_CURRENCY_SYMBOL . number_format($books, 3) ?></td>
                                <td class="text-end"><?= APP_CURRENCY_SYMBOL . number_format($booksPaid, 3) ?></td>
                                <td>
                                    <?php if ($booksPaid < $books - 0.0005): ?>
                                        <span class="badge bg-info text-dark">Part paid —
                                            <?= APP_CURRENCY_SYMBOL . number_format($books - $booksPaid, 3) ?> still owed</span>
                                    <?php else: ?>
                                        <span class="badge bg-success">Paid in full</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endif; ?>
                        <?php
                            // The real allocator, not a restatement of it. This screen used
                            // to carry its own copy of the rule and a third lived in
                            // JavaScript, so a change to how money is split had to be made
                            // in three places or the preview would promise something the
                            // server would not do.
                            $preview   = \App\Services\FeeService::planAllocation(
                                $paymentDetails['fees_to_pay'] ?? [], $remaining
                            );
                            $remaining = $preview['surplus'];
                        ?>
                        <?php foreach ($preview['lines'] as $line):
                            $due   = $line['due'];
                            $take  = $line['allocated'];
                            $label = $line['label'];
                        ?>
                            <tr class="<?= $take < 0.0005 ? 'table-warning' : ($take < $due - 0.0005 ? 'table-info' : '') ?>">
                                <td><?= htmlspecialchars($label) ?></td>
                                <td class="text-end"><?= APP_CURRENCY_SYMBOL . number_format($due, 3) ?></td>
                                <td class="text-end"><?= APP_CURRENCY_SYMBOL . number_format($take, 3) ?></td>
                                <td>
                                    <?php if ($take < 0.0005): ?>
                                        <span class="badge bg-warning text-dark">Not covered — stays owed</span>
                                    <?php elseif ($take < $due - 0.0005): ?>
                                        <span class="badge bg-info text-dark">Part paid —
                                            <?= APP_CURRENCY_SYMBOL . number_format($due - $take, 3) ?> still owed</span>
                                    <?php else: ?>
                                        <span class="badge bg-success">Settled in full</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>

                    <?php if ($remaining > 0.0005): ?>
                        <div class="alert alert-success mt-3 mb-0">
                            <i class="fas fa-piggy-bank me-1"></i>
                            <strong><?= APP_CURRENCY_SYMBOL . number_format($remaining, 3) ?></strong>
                            is left over and will be held as <strong>advance credit</strong>, ready to
                            reduce the next payment.
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>

        <p class="text-danger fw-bold mt-4">Are you sure you want to proceed with this payment?</p>

        <!-- Form and Cancel Button -->
        <div class="d-flex justify-content-start mt-4">
            <form action="/admin/fees/confirm_payment" method="POST">
        <?= \App\Core\Csrf::field() ?>
                <button type="submit" class="btn btn-success btn-lg">Confirm and Record Payment</button>
            </form>
            <a href="/admin/fees/student/<?= $paymentDetails['student']['idStudent']; ?>" class="btn btn-secondary btn-lg ms-2">Cancel</a>
        </div>
    </div>
</div>