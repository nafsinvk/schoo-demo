<div class="card">
    <div class="card-header">
        Student Fee Management: <?= htmlspecialchars($student['name'] ?? 'N/A'); ?>
    </div>
    <div class="card-body">

        <!-- Flash messages. The controller has always passed these; the view never showed
             them, so every redirect back here — a rejected payment method, an empty
             selection, a failed transaction — arrived silently. -->
        <?php if (!empty($message)): ?>
            <div class="alert alert-success alert-dismissible fade show" role="alert">
                <i class="fas fa-check-circle me-2"></i><?= htmlspecialchars($message); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>
        <?php if (!empty($warning)): ?>
            <div class="alert alert-warning alert-dismissible fade show" role="alert">
                <i class="fas fa-triangle-exclamation me-2"></i><?= htmlspecialchars($warning); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>
        <?php if (!empty($error)): ?>
            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                <i class="fas fa-circle-exclamation me-2"></i><?= htmlspecialchars($error); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <?php
            // This is the screen fees get chased from, so the number to call belongs on it.
            // Both come straight off the parent record via Student::findStudentById().
            $parentPhone    = trim((string)($student['parent_phone'] ?? ''));
            $parentWhatsapp = trim((string)($student['whatsapp'] ?? ''));
            $sameNumber     = preg_replace('/\D/', '', $parentWhatsapp) === preg_replace('/\D/', '', $parentPhone);
        ?>
        <!-- Student Information Section
             One grid for every field, not two rows on different column widths. This was
             three col-md-4 above four col-md-3, so no column in the second row lined up
             with the one above it. Label above value keeps the rows level regardless of
             how long a value is — an email is far wider than a GR number, and inline
             label-then-value made the baselines ragged as soon as one wrapped. -->
        <div class="d-flex align-items-start gap-3 mb-3">
            <?php \App\Core\View::renderComponent('student_photo', [
                'studentId' => (int)$student['idStudent'],
                'canEdit'   => true,
                'hasPhoto'  => !empty($student['photo_file']),
                'size'      => 110,
                'name'      => $student['name'] ?? 'Student',
            ]); ?>
            <div>
                <h4 class="mb-1">Student Information</h4>
                <div class="small text-muted">Use the camera to add or change the photo.</div>
            </div>
        </div>
        <div class="row g-3 mb-4 student-info-fields">
            <?php
            // 'wide' fields take the full width below the large breakpoint. An email has
            // no spaces to wrap on, so in a half-width column on a phone it split
            // mid-address ("someone@example.c / om"); given the row to itself it fits.
            $infoFields = [
                ['GR Number',    htmlspecialchars($student['gRNumber'] ?? 'N/A')],
                ['Student Name', htmlspecialchars($student['name'] ?? 'N/A')],
                ['Parent Name',  htmlspecialchars($student['parent_name'] ?? 'N/A')],
                ['Parent Phone', $parentPhone !== ''
                    ? '<a href="tel:' . htmlspecialchars($parentPhone) . '">' . htmlspecialchars($parentPhone) . '</a>'
                      . ($parentWhatsapp !== '' && !$sameNumber
                          ? '<span class="d-block small text-muted"><i class="fab fa-whatsapp me-1"></i>'
                            . htmlspecialchars($parentWhatsapp) . '</span>'
                          : '')
                    : '<span class="text-muted">N/A</span>'],
                ['Parent Email', htmlspecialchars($student['parent_email'] ?? 'N/A'), 'wide'],
                ['Student ID',   htmlspecialchars((string)($student['idStudent'] ?? 'N/A'))],
                ['Parent ID',    htmlspecialchars((string)($student['idParents'] ?? 'N/A'))],
            ];
            ?>
            <?php foreach ($infoFields as $field): ?>
                <?php [$label, $value] = $field; $wide = ($field[2] ?? '') === 'wide'; ?>
                <div class="<?= $wide ? 'col-12 col-lg-3' : 'col-6 col-lg-3'; ?>">
                    <div class="info-label"><?= htmlspecialchars($label); ?></div>
                    <div class="info-value"><?= $value; ?></div>
                </div>
            <?php endforeach; ?>
        </div>
        <div class="row mb-4">
<div class="col-md-8">
    <strong>Current / Last Class &amp; Year:</strong>
    <?php
        // $activeClassName only covers a class link that is still open. When the enrolment
        // has ended the field used to read "No Class Assigned", which is wrong for a label
        // promising the last class — so fall back to the most recent one on record.
        $showingLastClass = empty($activeClassName) && !empty($lastClass['class_name']);
    ?>
    <?php if (!empty($activeSubscription)): ?>
        <span class="fw-bold <?= $isExpired ? 'text-danger' : 'text-success'; ?>">
            <?= htmlspecialchars($activeClassName ?: ($lastClass['class_name'] ?? 'No Class Assigned')); ?>
            (<?= htmlspecialchars($subscriptionYearRange); ?>)
        </span>
        <?php if ($showingLastClass): ?>
            <small class="text-muted d-block">
                <i class="fas fa-clock-rotate-left me-1"></i>Last class on record<?php
                    if (!empty($lastClass['endDate'])) {
                        echo ', ended ' . htmlspecialchars(date('j M Y', strtotime($lastClass['endDate'])));
                    } elseif (!empty($lastClass['year'])) {
                        echo ' (' . htmlspecialchars((string)$lastClass['year']) . ')';
                    }
                ?> &mdash; not currently enrolled in a class.
            </small>
        <?php endif; ?>
        <?php if ($isExpired && !empty($subscriptionStatusText)): ?>
            <small class="text-danger d-block"><?= htmlspecialchars($subscriptionStatusText); ?></small>
        <?php endif; ?>
    <?php elseif (!empty($lastClass['class_name'])): ?>
        <?php // No subscription row at all, but the student has been in a class before. ?>
        <span class="fw-bold text-danger"><?= htmlspecialchars($lastClass['class_name']); ?></span>
        <small class="text-muted d-block">
            <i class="fas fa-clock-rotate-left me-1"></i>Last class on record. No subscription history found.
        </small>
    <?php else: ?>
        <span class="text-muted">No subscription history found.</span>
    <?php endif; ?>
</div>
            </div>

        <hr class="my-4">

        <!-- Debt written off. The months below are gone from the collectable list, so
             they are stated here rather than leaving the balance looking smaller. -->
        <?php if (!empty($badDebt)): ?>
            <?php $bdTotal = array_sum(array_map(fn($b) => (float)$b['amount'], $badDebt)); ?>
            <div class="alert alert-secondary d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4">
                <div>
                    <i class="fas fa-file-invoice-dollar me-2"></i>
                    <strong><?= APP_CURRENCY_SYMBOL . number_format($bdTotal, 3) ?> written off as bad debt</strong>
                    across <?= count($badDebt) ?> charge(s) &mdash; excluded from the fees below,
                    from reminders and from the pending totals. The parent can still see and pay it.
                </div>
                <?php if (!empty($isSuperAdmin)): ?>
                    <a href="/admin/bad-debt/student/<?= (int)$student['idStudent'] ?>"
                       class="btn btn-sm btn-outline-secondary flex-shrink-0">Review</a>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <?php if (!empty($isSuperAdmin)): ?>

        <?php endif; ?>

        <!-- Cash drawer lock. Shown before the fee list so the admin knows which methods
             are available before selecting anything. -->
        <?php if (!empty($cashDayClosed)): ?>
            <div class="alert alert-danger d-flex align-items-center justify-content-between flex-wrap gap-2 mb-4">
                <div>
                    <i class="fas fa-lock me-2"></i>
                    <strong>Cash is closed for <?= date('j M Y'); ?></strong> &mdash;
                    today's cash has been counted and the report taken, so no further cash
                    payments can be recorded. Benefit Pay and the other methods still work.
                </div>
                <a href="/admin/cash-report" class="btn btn-sm btn-outline-danger">
                    <i class="fas fa-cash-register me-1"></i>Daily Cash Report
                </a>
            </div>
        <?php endif; ?>

        <!-- Termination Status Banner + Action -->
        <?php if (!empty($terminationRequest)): ?>
            <?php if ($terminationRequest['status'] === 'pending'): ?>
            <div class="alert alert-warning d-flex align-items-center justify-content-between flex-wrap gap-2 mb-4">
                <div>
                    <i class="fas fa-hourglass-half me-2"></i>
                    <strong>Termination Requested</strong> &mdash; Effective
                    <strong><?= htmlspecialchars($terminationRequest['effective_end_date'] ?? 'N/A'); ?></strong>
                    (requested <?= htmlspecialchars($terminationRequest['requested_date'] ?? ''); ?>)
                </div>
                <div class="d-flex gap-2 flex-wrap">
                    <a href="/admin/terminations" class="btn btn-sm btn-outline-secondary">
                        <i class="fas fa-list me-1"></i>Review Requests
                    </a>
                </div>
            </div>
            <?php elseif ($terminationRequest['status'] === 'approved'): ?>
            <div class="alert alert-danger d-flex align-items-center justify-content-between flex-wrap gap-2 mb-4">
                <div>
                    <i class="fas fa-ban me-2"></i>
                    <strong>Student Terminated</strong> &mdash; Effective
                    <strong><?= htmlspecialchars($terminationRequest['effective_end_date'] ?? 'N/A'); ?></strong>
                </div>
            </div>
            <?php endif; ?>
        <?php else: ?>
            <?php /* Terminate has moved to the Student record panel at the foot of the
                     page, away from the fee table people click into. The dialog itself is
                     unchanged, and is rendered on the same condition as before. */ ?>
        <?php endif; ?>

        <!-- =================================================================== -->
        <!-- MAIN PAYMENT FORM STARTS HERE                                     -->
        <!-- =================================================================== -->
        <form id="paymentForm" action="/admin/fees/process_payment" method="POST">
        <?= \App\Core\Csrf::field() ?>

<?php
                // Split what is due now from what is only scheduled. A month is "advance"
                // when it has not started yet; the office collects those on request, not
                // as a matter of course, so they are folded away rather than listed.
                $dueFees     = [];
                $advanceFees = [];
                foreach ($pendingFees as $f) {
                    if (!empty($f['is_advance'])) { $advanceFees[] = $f; } else { $dueFees[] = $f; }
                }
                $owedNow      = array_sum(array_column($dueFees, 'fee_amount'));
                $advanceTotal = array_sum(array_column($advanceFees, 'fee_amount'));
                $nextDue      = $advanceFees[0] ?? null;
            ?>
            <h4>Pending Fees & Payment Items</h4>

            <?php /* The sentence staff say on the phone, in the order they say it. The page
                    never stated what was owed — you had to read the ADVANCE tags and add the
                    rest by eye. */ ?>
            <div class="d-flex flex-wrap align-items-center gap-4 p-3 mb-3 rounded"
                 style="background: <?= $owedNow > 0.0005 ? '#fdf3e2' : '#e7efed'; ?>;">
                <div>
                    <div class="fs-3 fw-bold lh-1" style="color: <?= $owedNow > 0.0005 ? '#8a5a10' : '#0a5f55'; ?>;">
                        <?= APP_CURRENCY_SYMBOL . number_format($owedNow, 3); ?>
                    </div>
                    <div class="small text-muted">
                        <?= $owedNow > 0.0005 ? 'owed now' : 'nothing owed'; ?><?php if (count($dueFees) > 1): ?> &middot; <?= count($dueFees); ?> items<?php endif; ?>
                    </div>
                </div>
                <?php if (!empty($creditBalance) && $creditBalance > 0.0005): ?>
                    <div>
                        <div class="fs-5 fw-semibold lh-1 text-info"><?= APP_CURRENCY_SYMBOL . number_format($creditBalance, 3); ?></div>
                        <div class="small text-muted">held on account</div>
                    </div>
                <?php endif; ?>
                <?php if ($nextDue): ?>
                    <div class="small text-muted ms-auto">
                        Next: <?= htmlspecialchars($nextDue['month_name'] . ' ' . $nextDue['year']); ?>
                        &middot; <?= APP_CURRENCY_SYMBOL . number_format($nextDue['fee_amount'], 3); ?>
                    </div>
                <?php endif; ?>
            </div>

            <div class="table-responsive">
                <table class="table table-hover align-middle">
                    <thead>
                        <tr>
                            <th style="width: 5%;"><input class="form-check-input " type="checkbox" id="selectAllFees" title="Select All"></th>
                            <th>Particulars / Month</th>
                            <th>Subscription</th>
                            <th>Year</th>
                            <th class="text-end">Amount</th>
                            <th class="text-center" style="width: 5%;">Actions</th>
                        </tr>
                    </thead>
                    <tbody id="fee-table-body">
                        <?php if (empty($pendingFees)): ?>
                            <tr>
                                <td colspan="6" class="text-center text-muted">No pending fees for this student.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($dueFees as $fee): ?>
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
                                               id="fee_<?= htmlspecialchars($checkboxValue); ?>"
                                               data-fee-amount="<?= htmlspecialchars($fee['fee_amount']); ?>">
                                    </td>
                                    <td>
                                        <?= htmlspecialchars($fee['month_name']); ?>
                                        <?php if ($isMiscFee): ?>
                                            <span class="badge bg-secondary ms-1">Misc</span>
                                        <?php endif; ?>
                                        <?php if (isset($fee['is_advance']) && $fee['is_advance'] == 1): ?>
                                            <span class="badge bg-info text-white ms-2">ADVANCE</span>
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
                                    <td class="text-end"><?= APP_CURRENCY_SYMBOL . number_format($fee['fee_amount'], 3); ?></td>
                                    <td class="text-center">
                                        <?php if ($isMiscFee): ?>
                                            <button type="button" class="btn btn-sm btn-outline-danger remove-misc-fee-btn"
                                                    data-charge-id="<?= $fee['idStudentMiscFee']; ?>"
                                                    title="Remove this charged fee">
                                                <i class="fas fa-trash-alt"></i>
                                            </button>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <?php if ($advanceFees): ?>
            <?php /* Months that have not started yet. They were listed in full above, nine rows
                    of ADVANCE tags burying the one month actually due. Paying forward is still
                    one click, in its own table so the checkboxes and select-all keep working. */ ?>
            <div class="mb-3">
                <button class="btn btn-outline-secondary btn-sm" type="button" data-bs-toggle="collapse"
                        data-bs-target="#advanceMonths" aria-expanded="false" aria-controls="advanceMonths">
                    <i class="fas fa-calendar-plus me-1"></i>
                    Pay months ahead &mdash; <?= count($advanceFees); ?> available,
                    <?= APP_CURRENCY_SYMBOL . number_format($advanceTotal, 3); ?>
                </button>
                <div class="collapse mt-2" id="advanceMonths">
                    <div class="table-responsive border rounded">
                        <table class="table table-hover align-middle mb-0">
                            <thead>
                                <tr>
                                    <th style="width: 5%;">
                                        <input class="form-check-input" type="checkbox" id="selectAllAdvance" title="Select all months ahead">
                                    </th>
                                    <th>Month</th>
                                    <th>Subscription</th>
                                    <th class="text-end">Amount</th>
                                </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($advanceFees as $fee): ?>
                                <?php $v = "sub-{$fee['idStudentSubscription']}-{$fee['year']}-{$fee['month_num']}"; ?>
                                <tr>
                                    <td>
                                        <input class="form-check-input fee-checkbox advance-checkbox" type="checkbox"
                                               name="selected_fees[]" value="<?= htmlspecialchars($v); ?>"
                                               id="fee_<?= htmlspecialchars($v); ?>"
                                               data-fee-amount="<?= htmlspecialchars($fee['fee_amount']); ?>">
                                    </td>
                                    <td>
                                        <?= htmlspecialchars($fee['month_name'] . ' ' . $fee['year']); ?>
                                        <?php if (!empty($fee['is_online_month'])): ?>
                                            <span class="badge bg-info text-dark ms-1" title="Class was online this month — transport fee excluded">
                                                <i class="fas fa-wifi me-1"></i>Online
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                    <td><?= htmlspecialchars($fee['subscription_name']); ?></td>
                                    <td class="text-end"><?= APP_CURRENCY_SYMBOL . number_format($fee['fee_amount'], 3); ?></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            <?php endif; ?>

            <!-- === ACCORDION FOR ADDITIONAL FEES & BOOK SALES === -->
            <div class="accordion mt-3" id="additionalActionsAccordion">

                <!-- --- Book Sale Accordion Item --- -->
                <div class="accordion-item">
                    <h2 class="accordion-header" id="headingBookSale">
                        <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#collapseBookSale" aria-expanded="false" aria-controls="collapseBookSale">
                            <i class="fas fa-book me-2"></i> Add Book Sale to Payment
                        </button>
                    </h2>
                    <div id="collapseBookSale" class="accordion-collapse collapse" aria-labelledby="headingBookSale" data-bs-parent="#additionalActionsAccordion">
                        <div class="accordion-body">
                            <?php if (empty($availableBooks)): ?>
                                <p class="text-muted mb-0">No books are assigned to this student's current class.</p>
                            <?php else: ?>
                                <div class="table-responsive">
                                    <table class="table" id="bookSaleTable">
    <thead>
        <tr>
            <th style="width: 5%;">
                <input class="form-check-input" type="checkbox" id="selectAllBooks" title="Select All Books">
            </th>
            <th>Book Name</th>
            <th class="text-end">Price</th>
            <th style="width: 120px;">Quantity</th>
        </tr>
    </thead>
    <tbody>
        <?php foreach ($availableBooks as $book): ?>
            <tr>
                <td>
                    <input class="form-check-input book-checkbox" 
                           type="checkbox" 
                           name="selected_books[<?= $book['idBook']; ?>][checked]" 
                           value="1"
                           data-book-price="<?= $book['price']; ?>"
                           data-book-name="<?= htmlspecialchars($book['name']); ?>">
                    <input type="hidden" name="selected_books[<?= $book['idBook']; ?>][price]" value="<?= $book['price']; ?>">
                    <input type="hidden" name="selected_books[<?= $book['idBook']; ?>][name]" value="<?= htmlspecialchars($book['name']); ?>">
                </td>
                <td><?= htmlspecialchars($book['name']); ?></td>
                <td class="text-end"><?= APP_CURRENCY_SYMBOL . number_format($book['price'], 2); ?></td>
                <td>
                    <input type="number" class="form-control form-control-sm book-quantity" 
                           name="selected_books[<?= $book['idBook']; ?>][quantity]"
                           min="1" value="1" style="width: 70px;" disabled>
                </td>
            </tr>
        <?php endforeach; ?>
    </tbody>
</table>
                                </div>
                            <div class="text-end border-top pt-3">
                            <p class="fs-5 fw-bold">Total to Charge: <span id="bookChargeTotal"><?= APP_CURRENCY_SYMBOL; ?>0.00</span></p>
                            <button type="button" class="btn btn-secondary" id="chargeBooksBtn">
                                <i class="fas fa-file-invoice-dollar me-2"></i> Charge Selected Books to Student
                            </button>
                        </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <!-- --- Ad-hoc Fee Accordion Item --- -->
                <div class="accordion-item">
                    <h2 class="accordion-header" id="headingAdHocFee">
                        <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#collapseAdHocFee" aria-expanded="false" aria-controls="collapseAdHocFee">
                           <i class="fas fa-plus-circle me-2"></i> Charge New Ad-hoc Fee
                        </button>
                    </h2>
                    <div id="collapseAdHocFee" class="accordion-collapse collapse" aria-labelledby="headingAdHocFee" data-bs-parent="#additionalActionsAccordion">
                        <div class="accordion-body">
                            <?php
                                $chargeableMiscFees = array_filter($availableMiscFees, function($fee) use ($pendingMiscFeeIds) {
                                    return !in_array($fee['idMiscFee'], $pendingMiscFeeIds);
                                });
                            ?>
                            <?php if (!empty($chargeableMiscFees)): ?>
                                <div class="row g-3 align-items-end">
        <div class="col-md-6">
        <div class="mb-3">
            <label class="form-label">Fee Particulars</label>
            <select class="form-select misc-fee-select" id="miscFeeSelect">
    <option value="">-- Select Fee --</option>
    <?php foreach ($availableMiscFees as $feeType): ?>
        <?php
            // If this fee type's ID is in the list of already pending fees, disable it
            if (in_array($feeType['idMiscFee'], $pendingMiscFeeIds)) {
                continue; // Or you could show it as disabled: echo '<option ... disabled>...</option>';
            }
        ?>
        <option value="<?= $feeType['idMiscFee']; ?>" data-amount="<?= $feeType['default_amount']; ?>">
            <?= htmlspecialchars($feeType['name']); ?>
        </option>
    <?php endforeach; ?>
</select>
        </div>
        </div>
        <div class="col-md-3">
        <div class="mb-3">
            <label class="form-label">Amount</label>
            <input type="number" class="form-control misc-fee-amount" step="0.01" id="miscFeeAmount" placeholder="Amount">
        </div>
        </div>
        <div class="col-md-3">
        <div class="mb-3 d-flex align-items-end" style="height: 100%;">
            <button type="button" class="btn btn-secondary w-100" id="chargeFeeBtn">Charge to Student</button>
        </div>
        </div>
    </div>
                            <?php else: ?>
                                <p class="text-muted mb-0">All available ad-hoc fees have already been charged.</p>
                            <?php endif; ?>

                            <!-- === Custom One-off Charge === -->
                            <hr class="my-3">
                            <h6 class="text-secondary mb-2">
                                <i class="fas fa-pen-square me-1"></i> Custom One-off Charge
                            </h6>
                            <p class="text-muted small mb-2">Use this for any ad-hoc, case-by-case payment received from a parent that does not fit a pre-defined fee category (e.g. trip contribution, miscellaneous materials, sponsorship).</p>
                            <div class="row g-2 align-items-end">
                                <div class="col-md-4">
                                    <label class="form-label form-label-sm">Item Label <span class="text-danger">*</span></label>
                                    <input type="text" id="customFeeName" class="form-control form-control-sm"
                                           placeholder="e.g. Trip contribution, Extra materials..." maxlength="255">
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label form-label-sm">Notes <span class="text-muted">(optional)</span></label>
                                    <input type="text" id="customFeeDescription" class="form-control form-control-sm"
                                           placeholder="Additional details shown on receipt..." maxlength="512">
                                </div>
                                <div class="col-md-2">
                                    <label class="form-label form-label-sm">Amount</label>
                                    <input type="number" id="customFeeAmount" class="form-control form-control-sm"
                                           step="0.001" min="0.001" placeholder="0.000">
                                </div>
                                <div class="col-md-2">
                                    <button type="button" class="btn btn-outline-secondary btn-sm w-100" id="chargeCustomFeeBtn">
                                        <i class="fas fa-plus me-1"></i>Add & Charge
                                    </button>
                                </div>
                            </div>
                            <small class="text-muted">The charge is added to the pending fees table above and can be collected with the next payment.</small>

                        </div>
                    </div>
                </div>
            </div>
            <!-- === END ACCORDION === -->

            <hr class="my-4">

            <!-- Payment Details & Submit -->
            <div class="row g-3 align-items-end">
                <div class="col-md-3">
                    <label for="payment_method" class="form-label">Payment Method</label>
                    <select class="form-select" id="payment_method" name="payment_method" required>
                        <option value="">-- Select Method --</option>
                        <?php if (empty($cashDayClosed)): ?>
                            <option value="cash">Cash</option>
                        <?php else: ?>
                            <option value="cash" disabled>Cash &mdash; closed for today</option>
                        <?php endif; ?>
                        <option value="benefit_pay">Benefit Pay</option>
                    </select>
                    <?php if (!empty($cashDayClosed)): ?>
                        <div class="form-text text-danger">
                            <i class="fas fa-lock me-1"></i>Today's cash has been counted and closed.
                        </div>
                    <?php endif; ?>
                </div>
                <div class="col-md-3">
                    <label for="transaction_date" class="form-label">Transaction Date</label>
                    <input type="date" class="form-control" id="transaction_date" name="transaction_date" value="<?= date('Y-m-d') ?>" required>
                </div>
                <div class="col-md-3">
                    <label for="amount_received" class="form-label">
                        Amount Received
                        <i class="fas fa-circle-info text-muted ms-1" data-bs-toggle="tooltip"
                           title="Leave blank to settle everything selected. Enter what the parent actually handed over to take a part payment or an advance."></i>
                    </label>
                    <div class="input-group">
                        <span class="input-group-text"><?= APP_CURRENCY_SYMBOL ?></span>
                        <input type="number" step="0.001" min="0" class="form-control"
                               id="amount_received" name="amount_received" placeholder="Full amount">
                    </div>
                </div>
                <div class="col-md-3" id="payment_reference_field" style="display: none;">
                    <label for="payment_reference" class="form-label">Payment Reference</label>
                    <input type="text" class="form-control" id="payment_reference" name="payment_reference" placeholder="Enter reference...">
                </div>
            </div>

            <?php if (!empty($creditBalance) && $creditBalance > 0): ?>
                <div class="alert alert-info d-flex flex-wrap align-items-center justify-content-between gap-3 mt-3">
                    <div>
                        <i class="fas fa-piggy-bank me-2"></i>
                        <strong>Advance credit on account:
                            <?= APP_CURRENCY_SYMBOL . number_format($creditBalance, 3) ?></strong>
                        <div class="small">Paid ahead previously. Applying it reduces what needs collecting now.</div>
                    </div>
                    <div class="form-check form-switch flex-shrink-0">
                        <input class="form-check-input" type="checkbox" role="switch"
                               id="apply_credit" name="apply_credit" value="1" checked>
                        <label class="form-check-label" for="apply_credit">Apply credit to this payment</label>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Live summary of how the money will be split, so nothing is a surprise
                 on the confirmation screen. -->
            <div id="allocationSummary" class="alert alert-secondary mt-3 d-none">
                <div class="d-flex justify-content-between"><span>Selected charges</span><strong id="allocSelected">—</strong></div>
                <div class="d-flex justify-content-between" id="allocCreditRow" hidden>
                    <span>Less advance credit</span><strong id="allocCredit">—</strong>
                </div>
                <div class="d-flex justify-content-between"><span>To collect now</span><strong id="allocToCollect">—</strong></div>
                <hr class="my-2">
                <div id="allocOutcome" class="small mb-0"></div>
            </div>

            <div class="mt-5 d-flex justify-content-between align-items-center">
                <div>
                    <p class="fs-4 fw-bold mb-0">Selected for payment: <span id="totalAmountDue" class="text-primary"><?= APP_CURRENCY_SYMBOL; ?>0.000</span></p>
                    <p class="small text-muted mb-0">Tick the months and charges above to build a payment.</p>
                </div>
                <div>
                    <button type="submit" class="btn btn-primary btn-lg" id="processPaymentBtn" disabled>Proceed to Confirmation</button>
                </div>
            </div>
        </form>
        <!-- =================================================================== -->
        <!-- MAIN PAYMENT FORM ENDS HERE                                       -->
        <!-- =================================================================== -->

        <!-- Subscription Management Form -->
        <hr class="my-4">
        <h4 class="mt-4">Manage Subscription</h4>
        <?php
            $isEditMode = !$isExpired && !empty($activeSubscription);
            $formAction = $isEditMode ? '/admin/fees/update_subscription' : '/admin/fees/renew_subscription';
            $buttonText = $isEditMode ? 'Update Subscription' : 'Add New Subscription';
        ?>
        <?php if ($isEditMode): ?>
            <div class="alert alert-info">
                <p class="mb-1"><strong>Editing Active Subscription:</strong> <?= htmlspecialchars($activeSubscription['subscription_name']); ?></p>
            </div>
        <?php elseif ($isExpired): ?>
            <div class="alert alert-warning">This student's last subscription has expired. Use the form below to add a new one.</div>
        <?php else: ?>
            <p>This student has no subscription history. Use the form below to add a new one.</p>
        <?php endif; ?>

        <form id="subscriptionForm" action="<?= $formAction; ?>" method="POST" class="row g-3 needs-validation" novalidate>
            <?= \App\Core\Csrf::field() ?>
    <input type="hidden" name="student_id" value="<?= $student['idStudent']; ?>">
    <?php if ($isEditMode): ?>
        <!-- If editing, we need the ID of the student_subscription record -->
        <input type="hidden" name="student_subscription_id" value="<?= $activeSubscription['idStudentSubscription']; ?>">
    <?php endif; ?>

    <!-- Subscription Type Dropdown -->
    <div class="col-md-6">
        <label for="subscription_type" class="form-label">Subscription Type</label>
        <select class="form-select" id="subscription_type" name="subscription_type_id" required>
            <option value="">-- Select Subscription --</option>
            <?php foreach ($availableSubscriptions as $subType): ?>
                <?php $isSelected = $isEditMode && $subType['idSubscription'] == $activeSubscription['idSubscription']; ?>
                <option value="<?= $subType['idSubscription']; ?>" <?= $isSelected ? 'selected' : ''; ?>>
                    <?= htmlspecialchars($subType['name']); ?> (<?= APP_CURRENCY_SYMBOL . number_format($subType['fee'], 2); ?>)
                </option>
            <?php endforeach; ?>
        </select>
        <div class="invalid-feedback">Please select a subscription type.</div>
    </div>

    <!-- Class Selection Dropdown -->
    <div class="col-md-6">
        <label for="class_selection" class="form-label">Assign to Class</label>
        <select class="form-select" id="class_selection" name="class_id" required>
            <option value="">-- Select a Class --</option>
            <?php 
            // DEBUG: Show what we have
            if (empty($availableClasses)) {
                echo "<!-- DEBUG: No classes available! -->";
            }
            ?>
            <?php foreach ($availableClasses as $class): ?>
                 <?php
                    // Check if the current class in the loop is the student's active class
                     $isSelected = $isEditMode && !empty($activeSubscription['class_id']) && $class['idClasses'] == $activeSubscription['class_id'];
                     $isInactive = isset($class['_is_inactive']) && $class['_is_inactive'];
                     $displayName = htmlspecialchars($class['name']);
                     if ($isInactive) {
                         $displayName .= ' (Inactive)';
                     }
                 ?>
                <option value="<?= $class['idClasses']; ?>" <?= $isSelected ? 'selected' : ''; ?>
                        <?= $isInactive ? 'style="color: #999; font-style: italic;"' : ''; ?>>
                    <?= $displayName; ?>
                </option>
            <?php endforeach; ?>
        </select>
        <!-- DEBUG INFO -->
        <?php if ($isEditMode && !empty($activeSubscription['class_id'])): ?>
            <small class="text-muted d-block mt-1">
                DEBUG: Looking for class_id = <?= $activeSubscription['class_id']; ?> 
                (Total classes loaded: <?= count($availableClasses); ?>)
            </small>
        <?php endif; ?>
        <div class="invalid-feedback">Please assign the student to a class.</div>
    </div>

    <!-- Start and End Date Pickers -->
    <div class="col-md-6">
        <label for="startDatePicker" class="form-label">Start Date</label>
        <input type="date" class="form-control" id="startDatePicker" name="start_date"
               value="<?= ($isEditMode && !empty($activeSubscription['commencingDate']) && $activeSubscription['commencingDate'] !== '0000-00-00 00:00:00') ? date('Y-m-d', strtotime($activeSubscription['commencingDate'])) : ''; ?>" required>
        <div class="invalid-feedback">Please enter a start date.</div>
    </div>
    <div class="col-md-6">
        <label for="endDatePicker" class="form-label">End Date</label>
        <input type="date" class="form-control" id="endDatePicker" name="end_date"
               value="<?= $isEditMode && $activeSubscription['endDate'] ? date('Y-m-d', strtotime($activeSubscription['endDate'])) : ''; ?>" required>
        <div class="invalid-feedback">Please enter an end date.</div>
    </div>

    <div class="col-12 text-end">
        <button type="submit" class="btn btn-success"><?= $buttonText; ?></button>
    </div>
</form>

        <!-- =================================================================== -->
        <!-- SUBSCRIPTION HISTORY & CORRECTION                                 -->
        <!-- =================================================================== -->
        <hr class="my-4">
        <h4 class="mt-4">Subscription History</h4>
        <?php
            // Build a lookup so rows can find their overlap partner's details
            $subsById = [];
            foreach ($allSubscriptions as $s) {
                $subsById[(int)$s['idStudentSubscription']] = $s;
            }
        ?>
        <?php if (!empty($overlappingPairs)): ?>
        <div class="alert alert-warning d-flex align-items-start mt-2 mb-3" role="alert">
            <i class="fas fa-exclamation-triangle fa-lg me-3 mt-1 flex-shrink-0"></i>
            <div>
                <strong>Overlapping subscriptions detected.</strong>
                <?= count($overlappingPairs); ?> pair(s) share the same plan and overlapping date ranges —
                this causes duplicate pending fee months.
                Use the <strong class="text-danger">Fix Overlap</strong> button on any highlighted row to merge them.
            </div>
        </div>
        <?php endif; ?>
        <?php if (empty($allSubscriptions)): ?>
            <p class="text-muted">No subscription history found.</p>
        <?php else: ?>
        <div class="table-responsive">
            <table class="table table-bordered table-sm align-middle">
                <thead class="table-light">
                    <tr>
                        <th>#</th>
                        <th>Plan</th>
                        <th>Fee / Month</th>
                        <th>Class</th>
                        <th>Start Date</th>
                        <th>End Date</th>
                        <th>Status</th>
                        <th class="text-center">Action</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($allSubscriptions as $idx => $sub): ?>
                    <?php
                        $thisId     = (int)$sub['idStudentSubscription'];
                        $isOverlap  = !empty($overlappingSubIds) && array_key_exists($thisId, $overlappingSubIds);
                        $partnerId  = $isOverlap ? (int)$overlappingSubIds[$thisId] : null;
                        $partnerSub = ($partnerId && isset($subsById[$partnerId])) ? $subsById[$partnerId] : null;
                    ?>
                    <tr class="<?= $isOverlap ? 'table-warning' : ''; ?>">
                        <td><?= $idx + 1; ?></td>
                        <td><?= htmlspecialchars($sub['subscription_name']); ?></td>
                        <td><?= APP_CURRENCY_SYMBOL . number_format((float)$sub['plan_fee'], 3); ?></td>
                        <td><?= htmlspecialchars($sub['class_name'] ?? '—'); ?></td>
                        <td><?= $sub['commencingDate'] ? date('d M Y', strtotime($sub['commencingDate'])) : '—'; ?></td>
                        <td><?= $sub['endDate']        ? date('d M Y', strtotime($sub['endDate']))        : 'Ongoing'; ?></td>
                        <td>
                            <?php if ($sub['status'] === 'active'): ?>
                                <span class="badge bg-success">Active</span>
                            <?php else: ?>
                                <span class="badge bg-secondary">Expired</span>
                            <?php endif; ?>
                        </td>
                        <td class="text-center">
                            <button type="button"
                                    class="btn btn-sm btn-outline-warning correct-sub-btn"
                                    data-sub-id="<?= (int)$sub['idStudentSubscription']; ?>"
                                    data-sub-type="<?= (int)$sub['idSubscription']; ?>"
                                    data-class-id="<?= (int)($sub['class_id'] ?? 0); ?>"
                                    data-start="<?= $sub['commencingDate'] ? date('Y-m-d', strtotime($sub['commencingDate'])) : ''; ?>"
                                    data-end="<?= $sub['endDate'] ? date('Y-m-d', strtotime($sub['endDate'])) : ''; ?>"
                                    data-plan-name="<?= htmlspecialchars($sub['subscription_name']); ?>"
                                    data-old-fee="<?= number_format((float)$sub['plan_fee'], 3); ?>"
                                    title="Correct this subscription">
                                <i class="fas fa-edit"></i> Correct
                            </button>
                            <?php if ($isOverlap && $partnerSub): ?>
                            <button type="button"
                                    class="btn btn-sm btn-danger fix-overlap-btn ms-1"
                                    data-sub-a-id="<?= $thisId; ?>"
                                    data-sub-a-start="<?= $sub['commencingDate'] ? date('Y-m-d', strtotime($sub['commencingDate'])) : ''; ?>"
                                    data-sub-a-end="<?= $sub['endDate'] ? date('Y-m-d', strtotime($sub['endDate'])) : ''; ?>"
                                    data-sub-a-payments="<?= $subPaymentCounts[$thisId] ?? 0; ?>"
                                    data-sub-b-id="<?= $partnerId; ?>"
                                    data-sub-b-start="<?= $partnerSub['commencingDate'] ? date('Y-m-d', strtotime($partnerSub['commencingDate'])) : ''; ?>"
                                    data-sub-b-end="<?= $partnerSub['endDate'] ? date('Y-m-d', strtotime($partnerSub['endDate'])) : ''; ?>"
                                    data-sub-b-payments="<?= $subPaymentCounts[$partnerId] ?? 0; ?>"
                                    data-plan-name="<?= htmlspecialchars($sub['subscription_name']); ?>"
                                    title="This subscription overlaps with another — click to merge">
                                <i class="fas fa-code-merge me-1"></i>Fix Overlap
                            </button>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <small class="text-muted">
            <i class="fas fa-info-circle me-1"></i>
            "Correct" fixes the plan/dates/class and auto-inserts adjustment records for every already-paid month where the fee changed.
        </small>
        <?php endif; ?>

    </div><!-- /card-body -->
</div><!-- /card -->

<!-- ===== SUBSCRIPTION MERGE MODAL ===== -->
<div class="modal fade" id="mergeSubModal" tabindex="-1" aria-labelledby="mergeSubModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header bg-danger text-white">
                <h5 class="modal-title" id="mergeSubModalLabel">
                    <i class="fas fa-code-merge me-2"></i>Fix Overlapping Subscriptions
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="alert alert-danger mb-3">
                    <strong>Warning:</strong> Two subscriptions share the same plan and overlapping dates.
                    Select which one to <strong>keep</strong>. All payments from the discarded subscription
                    will be moved to the kept one, and the discarded subscription will be deactivated.
                    <strong>This cannot be undone.</strong>
                </div>

                <p class="fw-semibold mb-3">Plan: <span id="msmPlanName"></span></p>

                <div class="row g-3">
                    <!-- Option A -->
                    <div class="col-md-6">
                        <div class="card h-100" id="msmCardA">
                            <div class="card-body">
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="mergeKeepChoice"
                                           id="msmKeepA" value="a">
                                    <label class="form-check-label fw-bold" for="msmKeepA">Keep this subscription</label>
                                </div>
                                <ul class="list-unstyled mt-2 small mb-0">
                                    <li><i class="fas fa-calendar-alt me-1 text-muted"></i>Start: <span id="msmAStart"></span></li>
                                    <li><i class="fas fa-calendar-check me-1 text-muted"></i>End: <span id="msmAEnd"></span></li>
                                    <li><i class="fas fa-receipt me-1 text-muted"></i>Payments: <strong id="msmAPayments"></strong></li>
                                </ul>
                                <small class="text-muted">Sub ID #<span id="msmAId"></span></small>
                            </div>
                        </div>
                    </div>
                    <!-- Option B -->
                    <div class="col-md-6">
                        <div class="card h-100" id="msmCardB">
                            <div class="card-body">
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="mergeKeepChoice"
                                           id="msmKeepB" value="b">
                                    <label class="form-check-label fw-bold" for="msmKeepB">Keep this subscription</label>
                                </div>
                                <ul class="list-unstyled mt-2 small mb-0">
                                    <li><i class="fas fa-calendar-alt me-1 text-muted"></i>Start: <span id="msmBStart"></span></li>
                                    <li><i class="fas fa-calendar-check me-1 text-muted"></i>End: <span id="msmBEnd"></span></li>
                                    <li><i class="fas fa-receipt me-1 text-muted"></i>Payments: <strong id="msmBPayments"></strong></li>
                                </ul>
                                <small class="text-muted">Sub ID #<span id="msmBId"></span></small>
                            </div>
                        </div>
                    </div>
                </div>

                <div id="msmPreview" class="alert alert-info mt-3 d-none"></div>
            </div>
            <div class="modal-footer flex-column align-items-stretch gap-2">
                <div id="msmResult" class="d-none alert mb-0 py-2 text-start w-100 small" role="alert"></div>
                <div class="d-flex justify-content-end w-100 gap-2">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-danger" id="msmSubmitBtn" disabled>
                        <i class="fas fa-code-merge me-1"></i> Merge Subscriptions
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- ===== SUBSCRIPTION CORRECTION MODAL ===== -->
<div class="modal fade" id="correctSubModal" tabindex="-1" aria-labelledby="correctSubModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header bg-warning text-dark">
                <h5 class="modal-title" id="correctSubModalLabel">
                    <i class="fas fa-edit me-2"></i>Correct Subscription
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="alert alert-warning mb-3">
                    <strong>Important:</strong> Changing the plan will insert adjustment records for every month that has already been paid at the old rate. Existing payment records are <strong>never modified</strong>.
                </div>

                <!-- Current plan info -->
                <p class="mb-3">
                    Correcting: <strong id="csmPlanName"></strong>
                    &nbsp;·&nbsp; Current fee: <strong id="csmOldFee"></strong>
                </p>

                <input type="hidden" id="csmSubId">

                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label">Correct Plan</label>
                        <select class="form-select" id="csmSubType">
                            <option value="">— Select Plan —</option>
                            <?php foreach ($availableSubscriptions as $subType): ?>
                                <option value="<?= (int)$subType['idSubscription']; ?>"
                                        data-fee="<?= number_format((float)$subType['fee'], 3); ?>">
                                    <?= htmlspecialchars($subType['name']); ?>
                                    (<?= APP_CURRENCY_SYMBOL . number_format((float)$subType['fee'], 3); ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Correct Class</label>
                        <select class="form-select" id="csmClassId">
                            <option value="">— Select Class —</option>
                            <?php foreach ($availableClasses as $class): ?>
                                <option value="<?= (int)$class['idClasses']; ?>">
                                    <?= htmlspecialchars($class['name']); ?>
                                    <?= (isset($class['_is_inactive']) && $class['_is_inactive']) ? ' (Inactive)' : ''; ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Start Date</label>
                        <input type="date" class="form-control" id="csmStartDate">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">End Date</label>
                        <input type="date" class="form-control" id="csmEndDate">
                    </div>
                    <div class="col-12">
                        <label class="form-label">Reason for Correction <span class="text-danger">*</span></label>
                        <textarea class="form-control" id="csmReason" rows="2"
                                  placeholder="e.g., Student was wrongly assigned transport plan — should be no-transport."></textarea>
                    </div>
                </div>

                <!-- Fee delta preview -->
                <div id="csmDeltaPreview" class="alert mt-3 d-none"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-warning" id="csmSubmitBtn">
                    <i class="fas fa-save me-1"></i> Apply Correction
                </button>
            </div>
        </div>
    </div>
</div>


<script>
document.addEventListener('DOMContentLoaded', function() {
    // --- 1. DEFINE ALL ELEMENTS ---
    // Forms
    const paymentForm = document.getElementById('paymentForm');
    const subscriptionForm = document.getElementById('subscriptionForm');
    
    // Payment Elements
    const feeTableBody = document.getElementById('fee-table-body');
    const bookTable = document.getElementById('bookSaleTable');
    const paymentMethodSelect = document.getElementById('payment_method');
    const paymentReferenceField = document.getElementById('payment_reference_field');
    const paymentReferenceInput = document.getElementById('payment_reference'); // The actual input
    const paymentReferenceLabel = paymentReferenceField ? paymentReferenceField.querySelector('label') : null; // The label
    const totalAmountDueSpan = document.getElementById('totalAmountDue');
    const amountReceivedInput = document.getElementById('amount_received');
    if (amountReceivedInput) {
        amountReceivedInput.addEventListener('input', function () { this.dataset.touched = '1'; });
    }
    const processPaymentBtn = document.getElementById('processPaymentBtn');
    
    // Ad-hoc Fee Charging Elements
    const chargeFeeBtn = document.getElementById('chargeFeeBtn');
    const miscFeeSelect = document.getElementById('miscFeeSelect');
    const miscFeeAmountInput = document.getElementById('miscFeeAmount');
    
    // Add/Edit Subscription Elements
    const isEditMode = <?= $isEditMode ? 'true' : 'false'; ?>;
    const startDatePicker = document.getElementById('startDatePicker');
    const endDatePicker = document.getElementById('endDatePicker');
    const selectAllBooksCheckbox = document.getElementById('selectAllBooks');
    const selectAllFeesCheckbox = document.getElementById('selectAllFees');
        if (selectAllBooksCheckbox && bookTable) {
        selectAllBooksCheckbox.addEventListener('change', function() {
            // Find all individual book checkboxes within the book table
            const bookCheckboxes = bookTable.querySelectorAll('.book-checkbox');
            
            // Loop through each book checkbox
            bookCheckboxes.forEach(checkbox => {
                // Set its checked status to match the "Select All" checkbox
                checkbox.checked = this.checked;

                // Also enable or disable the quantity input accordingly
                const row = checkbox.closest('tr');
                const quantityInput = row.querySelector('.book-quantity');
                if (quantityInput) {
                    quantityInput.disabled = !this.checked;
                }
            });

            // After changing all checkboxes, recalculate the total
            updateTotalAndButtonState();
        });
    }
        const selectAllAdvance = document.getElementById('selectAllAdvance');
        if (selectAllAdvance) {
            selectAllAdvance.addEventListener('change', function () {
                document.querySelectorAll('.advance-checkbox').forEach(cb => { cb.checked = this.checked; });
                updateTotalAndButtonState();
            });
        }

        if (selectAllFeesCheckbox && feeTableBody) {
        selectAllFeesCheckbox.addEventListener('change', function() {
            // Find all individual fee checkboxes within the fee table body
            const feeCheckboxes = feeTableBody.querySelectorAll('.fee-checkbox');
            
            // Loop through each fee checkbox and set its state
            feeCheckboxes.forEach(checkbox => {
                checkbox.checked = this.checked;
            });

            // After changing all checkboxes, recalculate the total and update the button
            updateTotalAndButtonState();
        });
    }

    
function addPendingFeeRowToTable(feeData) {
        const isMiscFee = feeData.is_misc_fee ?? false;
        const checkboxValue = isMiscFee
            ? `misc-${feeData.idStudentMiscFee}`
            : `sub-${feeData.idStudentSubscription}-${feeData.year}-${feeData.month_num}`;
        
        const newRow = document.createElement('tr');
        
        let removeButtonHtml = '';
        if (isMiscFee) {
            removeButtonHtml = `
                <button type="button" class="btn btn-sm btn-outline-danger remove-misc-fee-btn"
                        data-charge-id="${feeData.idStudentMiscFee}"
                        title="Remove this charged fee">
                    <i class="fas fa-trash-alt"></i>
                </button>
            `;
        }

        newRow.innerHTML = `
            <td>
                <input class="form-check-input fee-checkbox" type="checkbox"
                       name="selected_fees[]"
                       value="${htmlspecialchars(checkboxValue)}"
                       data-fee-amount="${htmlspecialchars(feeData.fee_amount)}">
            </td>
            <td>
                ${htmlspecialchars(feeData.month_name)}
                ${!isMiscFee ? `(${htmlspecialchars(feeData.subscription_name)})` : ''}
            </td>
            <td>${htmlspecialchars(feeData.year)}</td>
            <td class="text-end">${'<?= APP_CURRENCY_SYMBOL; ?>' + parseFloat(feeData.fee_amount).toFixed(2)}</td>
            <td class="text-center">${removeButtonHtml}</td>`;
        
        feeTableBody.appendChild(newRow);
    }
// Helper to prevent XSS - simple version
    function htmlspecialchars(str) {
        return str.toString().replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#039;');
    }
    // --- 2. CORE FUNCTION: UPDATE TOTAL & BUTTON STATE ---
    function updateTotalAndButtonState() {
        if (!totalAmountDueSpan || !processPaymentBtn) return;

        let total = 0;
        let itemsSelected = false;

        // Sum selected subscription & misc fees
        document.querySelectorAll('.fee-checkbox:checked').forEach(checkbox => {
            itemsSelected = true;
            total += parseFloat(checkbox.getAttribute('data-fee-amount') || 0);
        });
        
        // Sum selected books
        if (bookTable) {
         
        
            document.querySelectorAll('.book-checkbox:checked').forEach(checkbox => {
        
        const target = event.target;
            if (target.classList.contains('book-checkbox')) {
                // If an individual book checkbox is unchecked, uncheck the "Select All" checkbox
                if (!target.checked) {
                    selectAllBooksCheckbox.checked = false;
                }
                // Check if all individual boxes are now checked
                else {
                    const allBookCheckboxes = bookTable.querySelectorAll('.book-checkbox');
                    const allChecked = Array.from(allBookCheckboxes).every(cb => cb.checked);
                    selectAllBooksCheckbox.checked = allChecked;
                }
            }
        
        
                itemsSelected = true;
                const row = checkbox.closest('tr');
                const quantity = parseInt(row.querySelector('.book-quantity').value, 10) || 0;
                const price = parseFloat(row.querySelector('[data-book-price]').dataset.bookPrice) || 0;
                total += quantity * price;
            });
        }

        // Update display
        totalAmountDueSpan.textContent = '<?= APP_CURRENCY_SYMBOL; ?>' + total.toFixed(3);

        // Pre-fill what is being collected with what has been selected. Left empty the
        // field means "settle everything", and empty looks identical to a short amount
        // until the receipt prints — which is how 27 against 28 went unnoticed. Once the
        // cashier types their own figure it is theirs, and this stops overwriting it.
        if (amountReceivedInput && amountReceivedInput.dataset.touched !== '1') {
            amountReceivedInput.value = total > 0 ? total.toFixed(3) : '';
        }

        updateAllocationSummary(total);

        // Update button state
        const paymentMethodChosen = paymentMethodSelect && paymentMethodSelect.value !== '';
        processPaymentBtn.disabled = !itemsSelected || !paymentMethodChosen;
    }

    // Mirrors FeeService::planAllocation so the admin sees the outcome before
    // committing. The server does the real arithmetic; this only previews it.
    const CUR = '<?= APP_CURRENCY_SYMBOL; ?>';
    const CREDIT_BALANCE = <?= json_encode((float)($creditBalance ?? 0)) ?>;

    function money(n) { return CUR + (Math.round(n * 1000) / 1000).toFixed(3); }

    function updateAllocationSummary(selectedTotal) {
        const box = document.getElementById('allocationSummary');
        if (!box) return;

        const amountInput = document.getElementById('amount_received');
        const applyCredit = document.getElementById('apply_credit');
        const raw = amountInput ? amountInput.value.trim() : '';
        const usingCredit = !!(applyCredit && applyCredit.checked && CREDIT_BALANCE > 0);

        if (selectedTotal <= 0 || (raw === '' && !usingCredit)) {
            // Nothing unusual to preview. Blank the figures as well as hiding the box,
            // so a later re-show can never flash the previous payment's numbers.
            box.classList.add('d-none');
            document.getElementById('allocSelected').textContent = '—';
            document.getElementById('allocToCollect').textContent = '—';
            document.getElementById('allocCredit').textContent = '—';
            document.getElementById('allocCreditRow').hidden = true;
            document.getElementById('allocOutcome').textContent = '';
            return;
        }
        box.classList.remove('d-none');

        const credit = usingCredit ? Math.min(CREDIT_BALANCE, selectedTotal) : 0;
        const cash = raw === '' ? Math.max(0, selectedTotal - credit) : (parseFloat(raw) || 0);
        const funds = cash + credit;

        document.getElementById('allocSelected').textContent = money(selectedTotal);
        document.getElementById('allocCreditRow').hidden = credit <= 0;
        document.getElementById('allocCredit').textContent = '-' + money(credit);
        document.getElementById('allocToCollect').textContent = money(cash);

        const out = document.getElementById('allocOutcome');
        const diff = Math.round((funds - selectedTotal) * 1000) / 1000;

        if (diff > 0.0005) {
            out.innerHTML = '<i class="fas fa-piggy-bank me-1"></i>' + money(diff) +
                ' will be held as <strong>advance credit</strong> for the next payment.';
            out.className = 'small mb-0 text-success';
        } else if (diff < -0.0005) {
            out.innerHTML = '<i class="fas fa-triangle-exclamation me-1"></i>' + money(-diff) +
                ' short — the oldest charges are settled first and the remainder <strong>stays owed</strong>.';
            out.className = 'small mb-0 text-danger';
        } else {
            out.innerHTML = '<i class="fas fa-check me-1"></i>Settles the selected charges exactly.';
            out.className = 'small mb-0 text-muted';
        }
    }

    // --- 3. EVENT LISTENERS ---

    // Main Payment Form Listener (handles fees, books, and payment method)
    if (paymentForm) {
        // The amount box and the credit switch both change the outcome without
        // changing what is selected, so they need their own listeners.
        const amountInput = document.getElementById('amount_received');
        const creditSwitch = document.getElementById('apply_credit');
        if (amountInput) amountInput.addEventListener('input', updateTotalAndButtonState);
        if (creditSwitch) creditSwitch.addEventListener('change', updateTotalAndButtonState);

        paymentForm.addEventListener('change', function(event) {
            const target = event.target;
// Handle individual fee checkboxes

            if (target.classList.contains('fee-checkbox')) {
                // If an individual fee checkbox is unchecked, uncheck the "Select All"
                if (!target.checked) {
                    if (selectAllFeesCheckbox) selectAllFeesCheckbox.checked = false;
                }
                // Check if all individual fee boxes are now checked
                else {
                    const allFeeCheckboxes = feeTableBody.querySelectorAll('.fee-checkbox');
                    const allChecked = Array.from(allFeeCheckboxes).every(cb => cb.checked);
                    if (selectAllFeesCheckbox) selectAllFeesCheckbox.checked = allChecked;
                }
        }
            // For any checkbox or quantity input that changes
            if (target.matches('.fee-checkbox, .book-checkbox, .book-quantity')) {
                // If it's a book checkbox, toggle its quantity input
                if (target.classList.contains('book-checkbox')) {
                    const quantityInput = target.closest('tr')?.querySelector('.book-quantity');
                    if (quantityInput) {
                        quantityInput.disabled = !target.checked;
                    }
                }
                updateTotalAndButtonState();
            }

            // For the payment method dropdown
            if (target.id === 'payment_method') {
                if (paymentReferenceField) {
                     if (target.value === 'benefit_pay') {
                    paymentReferenceField.style.display = 'block';
                    if (paymentReferenceLabel) {
                        paymentReferenceLabel.textContent = 'Payment Reference';
                    }
                    paymentReferenceInput.placeholder = 'Enter reference for Benefit Pay';
                } 
                else if (target.value === 'cash') {
                    paymentReferenceField.style.display = 'block'; // Also show for cash
                    if (paymentReferenceLabel) {
                        paymentReferenceLabel.textContent = 'Notes (Optional)'; // Change the label
                    }
                    paymentReferenceInput.placeholder = 'Enter any notes for this cash payment...';
                }
                else {
                    paymentReferenceField.style.display = 'none';
                    paymentReferenceInput.value = ''; 
                }   
                }
                updateTotalAndButtonState();
            }
        });
    }

    // Listener for Removing Misc Fees (uses event delegation)
    if (feeTableBody) {
        feeTableBody.addEventListener('click', function(event) {
            const removeButton = event.target.closest('.remove-misc-fee-btn');
            if (removeButton) {
                const chargeId = removeButton.dataset.chargeId;
                const row = removeButton.closest('tr');
                const feeDescription = row.cells[1].textContent.trim();

                if (confirm(`Are you sure you want to remove the charge for "${feeDescription}"?`)) {
                    fetch('/admin/fees/remove-misc-charge', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': document.querySelector('meta[name="csrf-token"]')?.content ?? '' },
                        body: JSON.stringify({ charge_id: chargeId })
                    })
                    .then(response => response.json())
                    .then(data => {
                        if (data.success) {
                            const feeName = row.cells[1].textContent.trim();
                            const chargeId = removeButton.dataset.chargeId;

                            row.remove();
                            updateTotalAndButtonState();
                            alert('Fee charge removed successfully.');
                            // Optional: Reload to refresh the "Charge Ad-hoc Fee" dropdown
                            window.location.reload();
                        } else {
                            alert('Error: ' + (data.message || 'Could not remove fee.'));
                        }
                    })
                    .catch(error => console.error('Remove Fee Error:', error));
                }
            }
        });
    }

    // --- 4. MODULE-SPECIFIC LOGIC ---

    // Logic for Custom One-off Charge
    const chargeCustomFeeBtn = document.getElementById('chargeCustomFeeBtn');
    if (chargeCustomFeeBtn) {
        chargeCustomFeeBtn.addEventListener('click', function () {
            const nameInput   = document.getElementById('customFeeName');
            const notesInput  = document.getElementById('customFeeDescription');
            const amountInput = document.getElementById('customFeeAmount');
            const studentId   = <?= $student['idStudent']; ?>;
            const name        = nameInput.value.trim();
            const notes       = notesInput.value.trim();
            const amount      = parseFloat(amountInput.value);
            const symbol      = '<?= APP_CURRENCY_SYMBOL; ?>';

            if (!name) {
                alert('Please enter an item label before charging.');
                nameInput.focus();
                return;
            }
            if (!amount || amount <= 0) {
                alert('Please enter a valid, positive amount.');
                amountInput.focus();
                return;
            }

            const confirmMsg = notes
                ? `Charge "${name}" (${notes}) for ${symbol}${amount.toFixed(3)} to this student?`
                : `Charge "${name}" for ${symbol}${amount.toFixed(3)} to this student?`;

            if (confirm(confirmMsg)) {
                chargeCustomFeeBtn.disabled = true;
                chargeCustomFeeBtn.textContent = 'Saving...';

                fetch('/admin/fees/charge-misc-fee', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': document.querySelector('meta[name="csrf-token"]')?.content ?? '' },
                    body: JSON.stringify({
                        student_id:  studentId,
                        custom_name: name,
                        description: notes,
                        amount:      amount,
                        due_date:    new Date().toISOString().split('T')[0]
                    })
                })
                .then(r => r.json())
                .then(data => {
                    chargeCustomFeeBtn.disabled = false;
                    chargeCustomFeeBtn.innerHTML = '<i class="fas fa-plus me-1"></i>Add & Charge';

                    if (data.success && data.newCharge) {
                        const nc = data.newCharge;
                        const displayLabel = nc.description ? `${nc.fee_name} — ${nc.description}` : nc.fee_name;
                        addPendingFeeRowToTable({
                            is_misc_fee:          true,
                            idStudentMiscFee:     nc.idStudentMiscFee,
                            month_name:           displayLabel,
                            subscription_name:    'Custom Charge',
                            fee_amount:           nc.amount,
                            year:                 new Date(nc.due_date + 'T00:00:00').getFullYear()
                        });
                        nameInput.value   = '';
                        notesInput.value  = '';
                        amountInput.value = '';
                        alert('Custom charge added successfully! Select it in the table above to collect payment.');
                    } else {
                        alert('Error: ' + (data.message || 'Could not add the custom charge.'));
                    }
                })
                .catch(err => {
                    chargeCustomFeeBtn.disabled = false;
                    chargeCustomFeeBtn.innerHTML = '<i class="fas fa-plus me-1"></i>Add & Charge';
                    console.error('Custom charge error:', err);
                    alert('A network error occurred. Please try again.');
                });
            }
        });
    }

    // Logic for Charging Ad-hoc Fees
    if (chargeFeeBtn) {
        miscFeeSelect.addEventListener('change', function() {
            const selectedOption = this.options[this.selectedIndex];
            miscFeeAmountInput.value = selectedOption.dataset.amount || '';
        });

        chargeFeeBtn.addEventListener('click', function() {
            const studentId = <?= $student['idStudent']; ?>;
            const miscFeeId = miscFeeSelect.value;
            const amount = miscFeeAmountInput.value;
            const feeName = miscFeeSelect.options[miscFeeSelect.selectedIndex].text;

            if (!miscFeeId || !amount || parseFloat(amount) <= 0) {
                alert('Please select a fee and enter a valid, positive amount.');
                return;
            }

            if (confirm(`Charge "${feeName}" with amount ${'<?= APP_CURRENCY_SYMBOL; ?>' + parseFloat(amount).toFixed(2)}?`)) {
                fetch('/admin/fees/charge-misc-fee', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': document.querySelector('meta[name="csrf-token"]')?.content ?? '' },
                    body: JSON.stringify({
                        student_id: studentId,
                        misc_fee_id: miscFeeId,
                        amount: amount,
                        due_date: new Date().toISOString().split('T')[0]
                    })
                })
                .then(response => response.json())
                .then(data => {
                    
                if (data.success && data.newCharge) {
                    // --- INSTEAD OF RELOADING ---
                    // 1. Create the new row data from the server's response
                    const newFeeData = {
                        is_misc_fee: true,
                        idStudentMiscFee: data.newCharge.idStudentMiscFee,
                        month_name: data.newCharge.fee_name,
                        subscription_name: 'Miscellaneous Fee',
                        fee_amount: data.newCharge.amount,
                        year: new Date(data.newCharge.due_date).getFullYear()
                    };
                    
                    // 2. Add the new row to the table
                    addPendingFeeRowToTable(newFeeData);
                    
                    // 3. Remove the charged option from the dropdown
                    miscFeeSelect.querySelector(`option[value="${miscFeeId}"]`).remove();
                    
                    // 4. Reset the input fields
                    miscFeeSelect.value = '';
                    miscFeeAmountInput.value = '';
                    
                    alert('Fee charged successfully!');
                    // --- NO window.location.reload(); ---
                } else {
                    alert('Error: ' + (data.message || 'Could not charge the fee.'));
                }
                })
                .catch(error => console.error('Charge Fee Error:', error));
            }
        });
    }
    
    // Logic for Add/Edit Subscription Form
    if (subscriptionForm) {
        // Set default dates only if in "Add" mode
        if (!isEditMode) {
            const today = new Date();
            const defaultStartDate = today.toISOString().split('T')[0];
            today.setFullYear(today.getFullYear() + 1);
            const defaultEndDate = today.toISOString().split('T')[0];
            if (startDatePicker) startDatePicker.value = defaultStartDate;
            if (endDatePicker) endDatePicker.value = defaultEndDate;
        }

        // Confirmation on submit
        subscriptionForm.addEventListener('submit', function(event) {
            if (!subscriptionForm.checkValidity()) {
                event.preventDefault();
                event.stopPropagation();
                subscriptionForm.classList.add('was-validated');
                return;
            }
            
            event.preventDefault();
            const message = isEditMode ? "Update this subscription?" : "Add this new subscription?";
            if (confirm(message)) {
                subscriptionForm.submit();
            }
        });
    }

    // --- 5. INITIALIZE PAGE STATE ---
    updateTotalAndButtonState();
    
// --- BOOK SALE FUNCTIONALITY ---
const bookSaleTable = document.getElementById('bookSaleTable');
const chargeBooksBtn = document.getElementById('chargeBooksBtn');
const bookChargeTotalSpan = document.getElementById('bookChargeTotal');

// Function to calculate book charge total
function updateBookChargeTotal() {
    if (!bookSaleTable || !bookChargeTotalSpan) return;

    let total = 0;
    const selectedBookCheckboxes = bookSaleTable.querySelectorAll('.book-checkbox:checked');

    selectedBookCheckboxes.forEach(checkbox => {
        const row = checkbox.closest('tr');
        const quantityInput = row.querySelector('.book-quantity');
        const quantity = parseInt(quantityInput?.value, 10) || 0;
        const price = parseFloat(checkbox.dataset.bookPrice) || 0;
        total += quantity * price;
    });

    bookChargeTotalSpan.textContent = '<?= APP_CURRENCY_SYMBOL; ?>' + total.toFixed(2);
}

// Function to handle book checkbox changes
function handleBookCheckboxChange(event) {
    const target = event.target;
    
    if (target.classList.contains('book-checkbox')) {
        // Enable/disable quantity input
        const quantityInput = target.closest('tr').querySelector('.book-quantity');
        if (quantityInput) {
            quantityInput.disabled = !target.checked;
        }
        
        // Update "Select All" state
        if (selectAllBooksCheckbox) {
            const allBookCheckboxes = bookSaleTable.querySelectorAll('.book-checkbox');
            const allChecked = Array.from(allBookCheckboxes).every(cb => cb.checked);
            selectAllBooksCheckbox.checked = allChecked;
        }
        
        // Update totals
        updateBookChargeTotal();
        updateTotalAndButtonState();
    }
}

// Function to handle book quantity changes
function handleBookQuantityChange(event) {
    if (event.target.classList.contains('book-quantity')) {
        updateBookChargeTotal();
        updateTotalAndButtonState();
    }
}

// Function to handle "Select All Books" checkbox
function handleSelectAllBooks() {
    if (!selectAllBooksCheckbox || !bookSaleTable) return;
    
    const bookCheckboxes = bookSaleTable.querySelectorAll('.book-checkbox');
    const quantityInputs = bookSaleTable.querySelectorAll('.book-quantity');
    
    bookCheckboxes.forEach(checkbox => {
        checkbox.checked = selectAllBooksCheckbox.checked;
    });
    
    quantityInputs.forEach(input => {
        input.disabled = !selectAllBooksCheckbox.checked;
    });
    
    updateBookChargeTotal();
    updateTotalAndButtonState();
}

// Initialize book sale functionality
function initializeBookSale() {
    if (!bookSaleTable) return;
    
    // Add event listeners
    bookSaleTable.addEventListener('change', handleBookCheckboxChange);
    bookSaleTable.addEventListener('input', handleBookQuantityChange);
    
    if (selectAllBooksCheckbox) {
        selectAllBooksCheckbox.addEventListener('change', handleSelectAllBooks);
    }
    
    if (chargeBooksBtn) {
        chargeBooksBtn.addEventListener('click', function() {
            const studentId = <?= $student['idStudent']; ?>;
            const selectedBooks = [];
            const chargeTotal = parseFloat(bookChargeTotalSpan.textContent.replace('<?= APP_CURRENCY_SYMBOL; ?>', '')) || 0;
            
            bookSaleTable.querySelectorAll('.book-checkbox:checked').forEach(checkbox => {
                const row = checkbox.closest('tr');
                const quantityInput = row.querySelector('.book-quantity');
                selectedBooks.push({
                    book_id: checkbox.name.match(/\[(\d+)\]/)[1], // Extract book ID from name
                    name: checkbox.dataset.bookName,
                    quantity: parseInt(quantityInput.value, 10) || 1,
                    price: parseFloat(checkbox.dataset.bookPrice)
                });
            });

            if (selectedBooks.length === 0) {
                alert('Please select at least one book to charge.');
                return;
            }

            if (!confirm(`Are you sure you want to charge ${'<?= APP_CURRENCY_SYMBOL; ?>' + chargeTotal.toFixed(2)} for ${selectedBooks.length} book item(s) to this student?`)) {
                return;
            }

            // Send to backend endpoint
            fetch('/admin/fees/charge-book-sale', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': document.querySelector('meta[name="csrf-token"]')?.content ?? '' },
                body: JSON.stringify({
                    student_id: studentId,
                    books: selectedBooks,
                    total_amount: chargeTotal
                })
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    alert('Books charged successfully!');
                    window.location.reload(); // Reload to show the new charges
                } else {
                    alert('Error: ' + (data.message || 'Could not charge books.'));
                }
            })
            .catch(error => {
                console.error('Charge Books Error:', error);
                alert('An error occurred while charging books.');
            });
        });
    }
    
    // Initial calculation
    updateBookChargeTotal();
}

// Call this function in your DOMContentLoaded event
initializeBookSale();

// ===== SUBSCRIPTION CORRECTION MODAL =====
(function () {
    const modal        = document.getElementById('correctSubModal');
    if (!modal) return;

    const bsModal      = new bootstrap.Modal(modal);
    const subIdInput   = document.getElementById('csmSubId');
    const subTypeEl    = document.getElementById('csmSubType');
    const classIdEl    = document.getElementById('csmClassId');
    const startEl      = document.getElementById('csmStartDate');
    const endEl        = document.getElementById('csmEndDate');
    const reasonEl     = document.getElementById('csmReason');
    const planNameEl   = document.getElementById('csmPlanName');
    const oldFeeEl     = document.getElementById('csmOldFee');
    const deltaPreview = document.getElementById('csmDeltaPreview');
    const submitBtn    = document.getElementById('csmSubmitBtn');
    const currSym      = '<?= APP_CURRENCY_SYMBOL; ?>';

    // Populate modal when "Correct" button is clicked
    document.querySelectorAll('.correct-sub-btn').forEach(btn => {
        btn.addEventListener('click', function () {
            const subId    = this.dataset.subId;
            const subType  = this.dataset.subType;
            const classId  = this.dataset.classId;
            const start    = this.dataset.start;
            const end      = this.dataset.end;
            const planName = this.dataset.planName;
            const oldFee   = this.dataset.oldFee;

            subIdInput.value  = subId;
            startEl.value     = start;
            endEl.value       = end;
            reasonEl.value    = '';
            planNameEl.textContent = planName;
            oldFeeEl.textContent   = currSym + oldFee;

            // Pre-select current plan
            Array.from(subTypeEl.options).forEach(opt => {
                opt.selected = opt.value == subType;
            });

            // Pre-select current class
            Array.from(classIdEl.options).forEach(opt => {
                opt.selected = opt.value == classId;
            });

            deltaPreview.className = 'alert mt-3 d-none';
            deltaPreview.textContent = '';

            updateDeltaPreview(parseFloat(oldFee));
            bsModal.show();
        });
    });

    // Update delta preview when plan changes
    function updateDeltaPreview(oldFee) {
        const selectedOpt = subTypeEl.options[subTypeEl.selectedIndex];
        if (!selectedOpt || !selectedOpt.value) {
            deltaPreview.className = 'alert mt-3 d-none';
            return;
        }
        const newFee = parseFloat(selectedOpt.dataset.fee || 0);
        const delta  = newFee - oldFee;

        deltaPreview.classList.remove('d-none', 'alert-info', 'alert-success', 'alert-danger');
        if (Math.abs(delta) < 0.001) {
            deltaPreview.classList.add('alert-info');
            deltaPreview.innerHTML = '<i class="fas fa-equals me-1"></i> Fee unchanged — no adjustment records will be inserted.';
        } else if (delta < 0) {
            deltaPreview.classList.add('alert-success');
            deltaPreview.innerHTML =
                '<i class="fas fa-arrow-down me-1"></i> <strong>Credit ' + currSym + Math.abs(delta).toFixed(3) + ' / month.</strong> ' +
                'For each already-paid month, a CREDIT adjustment record will be inserted.';
        } else {
            deltaPreview.classList.add('alert-danger');
            deltaPreview.innerHTML =
                '<i class="fas fa-arrow-up me-1"></i> <strong>Debit ' + currSym + delta.toFixed(3) + ' / month.</strong> ' +
                'For each already-paid month, a DEBIT adjustment record will be inserted.';
        }
    }

    subTypeEl.addEventListener('change', function () {
        const oldFeeText = oldFeeEl.textContent.replace(currSym, '').trim();
        updateDeltaPreview(parseFloat(oldFeeText) || 0);
    });

    // Submit correction via AJAX
    submitBtn.addEventListener('click', function () {
        const subId       = subIdInput.value;
        const subTypeId   = subTypeEl.value;
        const classId     = classIdEl.value;
        const startDate   = startEl.value;
        const endDate     = endEl.value;
        const reason      = reasonEl.value.trim();

        if (!subTypeId || !classId || !startDate || !endDate) {
            alert('Please fill in all fields before applying the correction.');
            return;
        }
        if (!reason) {
            alert('A reason is required for the correction.');
            return;
        }
        if (endDate < startDate) {
            alert('End date cannot be before start date.');
            return;
        }

        if (!confirm('Apply this subscription correction? Adjustment records will be inserted for affected paid months.')) {
            return;
        }

        submitBtn.disabled = true;
        submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Applying…';

        fetch('/admin/fees/correct_subscription', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': document.querySelector('meta[name="csrf-token"]')?.content ?? '' },
            body: JSON.stringify({
                student_subscription_id: parseInt(subId, 10),
                subscription_type_id:    parseInt(subTypeId, 10),
                class_id:                parseInt(classId, 10),
                start_date:              startDate,
                end_date:                endDate,
                reason:                  reason,
            })
        })
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                const d = data.data;
                let msg = 'Correction applied successfully!\n';
                if (d.adjustments_created > 0) {
                    const dir = d.direction === 'credit' ? 'credit' : 'debit';
                    msg += d.adjustments_created + ' adjustment record(s) inserted (' + dir + ' ' + currSym + Math.abs(d.total_delta).toFixed(3) + ' total).';
                } else {
                    msg += 'No fee change — subscription plan and dates updated only.';
                }
                alert(msg);
                bsModal.hide();
                window.location.reload();
            } else {
                alert('Error: ' + (data.message || 'Unknown error.'));
                submitBtn.disabled = false;
                submitBtn.innerHTML = '<i class="fas fa-save me-1"></i> Apply Correction';
            }
        })
        .catch(err => {
            console.error('Correction error:', err);
            alert('Network error. Please try again.');
            submitBtn.disabled = false;
            submitBtn.innerHTML = '<i class="fas fa-save me-1"></i> Apply Correction';
        });
    });
})();

// ===== SUBSCRIPTION MERGE MODAL =====
(function () {
    const modal = document.getElementById('mergeSubModal');
    if (!modal) return;

    const bsModal    = new bootstrap.Modal(modal);
    const planNameEl = document.getElementById('msmPlanName');
    const aIdEl      = document.getElementById('msmAId');
    const aStartEl   = document.getElementById('msmAStart');
    const aEndEl     = document.getElementById('msmAEnd');
    const aPayEl     = document.getElementById('msmAPayments');
    const bIdEl      = document.getElementById('msmBId');
    const bStartEl   = document.getElementById('msmBStart');
    const bEndEl     = document.getElementById('msmBEnd');
    const bPayEl     = document.getElementById('msmBPayments');
    const keepARadio = document.getElementById('msmKeepA');
    const keepBRadio = document.getElementById('msmKeepB');
    const previewEl  = document.getElementById('msmPreview');
    const resultEl   = document.getElementById('msmResult');
    const submitBtn  = document.getElementById('msmSubmitBtn');

    let subAData = {}, subBData = {};

    function fmtDate(d) {
        if (!d) return 'Ongoing';
        const dt = new Date(d + 'T00:00:00');
        return dt.toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric' });
    }

    function showResult(type, msg) {
        resultEl.className = 'alert alert-' + type + ' mb-0 py-2 text-start w-100 small';
        resultEl.textContent = msg;
        resultEl.classList.remove('d-none');
    }

    function clearResult() {
        resultEl.classList.add('d-none');
        resultEl.textContent = '';
    }

    function updatePreview() {
        const choice = document.querySelector('input[name="mergeKeepChoice"]:checked');
        if (!choice) {
            previewEl.classList.add('d-none');
            submitBtn.disabled = true;
            return;
        }
        const keep    = choice.value === 'a' ? subAData : subBData;
        const discard = choice.value === 'a' ? subBData : subAData;
        const moved   = parseInt(discard.payments, 10);
        previewEl.classList.remove('d-none');
        previewEl.innerHTML =
            `<strong>Merge preview:</strong> Sub #${discard.id} will be deactivated. ` +
            `<strong>${moved}</strong> payment(s) from Sub #${discard.id} will be moved to Sub #${keep.id}. ` +
            `Sub #${keep.id} remains active.`;
        submitBtn.disabled = false;
    }

    // Reset result banner whenever modal opens
    modal.addEventListener('show.bs.modal', clearResult);

    document.querySelectorAll('.fix-overlap-btn').forEach(btn => {
        btn.addEventListener('click', function () {
            subAData = {
                id:       this.dataset.subAId,
                start:    this.dataset.subAStart,
                end:      this.dataset.subAEnd,
                payments: this.dataset.subAPayments,
            };
            subBData = {
                id:       this.dataset.subBId,
                start:    this.dataset.subBStart,
                end:      this.dataset.subBEnd,
                payments: this.dataset.subBPayments,
            };

            planNameEl.textContent = this.dataset.planName;
            aIdEl.textContent      = subAData.id;
            aStartEl.textContent   = fmtDate(subAData.start);
            aEndEl.textContent     = fmtDate(subAData.end);
            aPayEl.textContent     = subAData.payments;
            bIdEl.textContent      = subBData.id;
            bStartEl.textContent   = fmtDate(subBData.start);
            bEndEl.textContent     = fmtDate(subBData.end);
            bPayEl.textContent     = subBData.payments;

            keepARadio.checked = false;
            keepBRadio.checked = false;
            previewEl.classList.add('d-none');
            submitBtn.disabled = true;
            clearResult();

            // Auto-select the sub with more payments as the default "keep"
            if (parseInt(subAData.payments, 10) >= parseInt(subBData.payments, 10)) {
                keepARadio.checked = true;
            } else {
                keepBRadio.checked = true;
            }
            updatePreview();
            bsModal.show();
        });
    });

    keepARadio.addEventListener('change', updatePreview);
    keepBRadio.addEventListener('change', updatePreview);

    submitBtn.addEventListener('click', function () {
        const choice = document.querySelector('input[name="mergeKeepChoice"]:checked');
        if (!choice) return;

        const keep    = choice.value === 'a' ? subAData : subBData;
        const discard = choice.value === 'a' ? subBData : subAData;

        if (!confirm(
            `Confirm merge?\n\n` +
            `Keep:       Sub #${keep.id} (${fmtDate(keep.start)} – ${fmtDate(keep.end)})\n` +
            `Deactivate: Sub #${discard.id} (${fmtDate(discard.start)} – ${fmtDate(discard.end)})\n\n` +
            `${discard.payments} payment(s) will be moved to Sub #${keep.id}.\n\n` +
            `This cannot be undone.`
        )) return;

        clearResult();
        submitBtn.disabled = true;
        submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Merging…';

        fetch('/admin/fees/merge-subscriptions', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': document.querySelector('meta[name="csrf-token"]')?.content ?? '' },
            body: JSON.stringify({
                keep_sub_id:    parseInt(keep.id, 10),
                discard_sub_id: parseInt(discard.id, 10),
            })
        })
        .then(function (r) {
            // Always read the raw text first so we can diagnose non-JSON responses
            return r.text().then(function (text) {
                let data;
                try {
                    data = JSON.parse(text);
                } catch (e) {
                    throw new Error(
                        'Server returned non-JSON (HTTP ' + r.status + '): ' +
                        text.substring(0, 400)
                    );
                }
                return data;
            });
        })
        .then(function (data) {
            if (data.success) {
                showResult('success',
                    'Merge successful! ' +
                    data.data.payments_moved + ' payment(s) moved to Sub #' + data.data.keep_sub_id + '. ' +
                    'Sub #' + data.data.discard_sub_id + ' has been deactivated. Reloading…'
                );
                setTimeout(function () { bsModal.hide(); window.location.reload(); }, 2000);
            } else {
                showResult('danger', 'Error: ' + (data.message || 'Unknown error.'));
                submitBtn.disabled = false;
                submitBtn.innerHTML = '<i class="fas fa-code-merge me-1"></i> Merge Subscriptions';
            }
        })
        .catch(function (err) {
            console.error('Merge error:', err);
            showResult('danger', err.message || 'An unexpected error occurred.');
            submitBtn.disabled = false;
            submitBtn.innerHTML = '<i class="fas fa-code-merge me-1"></i> Merge Subscriptions';
        });
    });
})();

});
</script>

<!-- Terminate Student Modal -->
<?php if (empty($terminationRequest)): ?>
<div class="modal fade" id="terminateStudentModal" tabindex="-1" aria-labelledby="terminateStudentModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header bg-danger text-white">
                <h5 class="modal-title" id="terminateStudentModalLabel">
                    <i class="fas fa-user-slash me-2"></i>Terminate Student
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form action="/admin/fees/student/<?= htmlspecialchars($student['idStudent']); ?>/terminate" method="POST">
                <?= \App\Core\Csrf::field() ?>
                <div class="modal-body">
                    <p>You are about to terminate <strong><?= htmlspecialchars($student['name'] ?? 'this student'); ?></strong>. This will close all active subscriptions and remove them from class attendance.</p>
                    <div class="mb-3">
                        <label for="terminationDate" class="form-label fw-bold">Termination Month</label>
                        <input type="date" class="form-control" id="terminationDate" name="termination_date"
                               value="<?= date('Y-m-d'); ?>" required>
                        <div class="form-text" id="effectiveEndDisplay">
                            Effective end date: <strong id="effectiveEndText">&mdash;</strong>
                            <span id="backdateWarn" class="text-danger d-none"> &mdash; Past date: will flag for overpayment review.</span>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label for="terminationReason" class="form-label">Reason <span class="text-muted">(optional)</span></label>
                        <textarea class="form-control" id="terminationReason" name="reason" rows="3" placeholder="Enter reason for termination..."></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-danger" id="confirmTerminateBtn">
                        <i class="fas fa-user-slash me-2"></i>Confirm Termination
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
<script>
(function() {
    const dateInput   = document.getElementById('terminationDate');
    const endText     = document.getElementById('effectiveEndText');
    const backdateWarn = document.getElementById('backdateWarn');
    function updateEffectiveEnd() {
        const val = dateInput.value;
        if (!val) { endText.textContent = '—'; return; }
        const d = new Date(val + 'T00:00:00');
        const lastDay = new Date(d.getFullYear(), d.getMonth() + 1, 0);
        const opts = { year: 'numeric', month: 'long', day: 'numeric' };
        endText.textContent = lastDay.toLocaleDateString('en-GB', opts);
        const today = new Date(); today.setHours(0,0,0,0);
        if (lastDay < today) { backdateWarn.classList.remove('d-none'); }
        else                 { backdateWarn.classList.add('d-none'); }
    }
    if (dateInput) { dateInput.addEventListener('change', updateEffectiveEnd); updateEffectiveEnd(); }
})();
</script>
<?php endif; ?>

<?php /* Everything that acts on the student rather than on a payment, in one place at
         the end. The two irreversible ones used to float above the fee table, which is
         exactly where people are clicking. Same actions, same dialogs. */ ?>
<div class="card mt-4">
    <div class="card-header bg-light">
        <i class="fas fa-user-gear me-2"></i>Student record
    </div>
    <div class="card-body d-flex flex-wrap gap-2">
        <a href="/admin/fees/student/<?= htmlspecialchars($student['idStudent']); ?>/edit"
           class="btn btn-outline-secondary">
            <i class="fas fa-user-edit me-2"></i>Edit details
        </a>
        <a href="/admin/fees/student/<?= htmlspecialchars($student['idStudent']); ?>/payment-history"
           class="btn btn-outline-secondary">
            <i class="fas fa-history me-2"></i>Payment history
        </a>

        <span class="ms-auto d-flex flex-wrap gap-2">
            <a href="/admin/bad-debt/student/<?= (int)$student['idStudent'] ?>"
               class="btn btn-outline-danger">
                <i class="fas fa-file-invoice-dollar me-2"></i>Write off bad debt
            </a>
            <?php if (empty($terminationRequest)): ?>
                <button type="button" class="btn btn-outline-danger"
                        data-bs-toggle="modal" data-bs-target="#terminateStudentModal">
                    <i class="fas fa-user-slash me-2"></i>Terminate student
                </button>
            <?php endif; ?>
        </span>
    </div>
    <div class="card-footer bg-white small text-muted">
        Writing off and terminating cannot be undone from here.
    </div>
</div>