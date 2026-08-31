<?php
/**
 * Data Health landing page.
 *
 * @var array $studentSummary, $money
 */
$cur = APP_CURRENCY_SYMBOL;
?>

<div class="container-fluid">

    <?php if (!empty($error)): ?>
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            <i class="fas fa-circle-exclamation me-2"></i><?= htmlspecialchars($error); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <div class="card">
        <div class="card-header">
            <h5 class="mb-0"><i class="fas fa-stethoscope me-2"></i>Data Health</h5>
        </div>
        <div class="card-body">

            <div class="alert alert-secondary">
                <i class="fas fa-circle-info me-1"></i>
                These three reports look for records that contradict each other. They are
                <strong>read-only</strong> &mdash; nothing on any of these pages changes a
                student, a payment or a balance. Every figure is money that was really
                collected or really billed, so each case is resolved by hand.
            </div>

            <div class="row g-3">

                <div class="col-12 col-lg-4">
                    <div class="card h-100 border-primary">
                        <div class="card-body d-flex flex-column">
                            <h6 class="card-title">
                                <i class="fas fa-user-group me-2 text-primary"></i>Duplicate students
                            </h6>
                            <p class="text-muted small">
                                The same child entered twice, usually on re-registration &mdash; two GR
                                numbers, two sets of fees.
                            </p>
                            <div class="row g-2 mb-3">
                                <div class="col-6">
                                    <div class="border rounded p-2 text-center">
                                        <div class="fs-4 fw-bold"><?= (int)$studentSummary['groups'] ?></div>
                                        <div class="small text-muted">groups</div>
                                    </div>
                                </div>
                                <div class="col-6">
                                    <div class="border rounded p-2 text-center">
                                        <div class="fs-4 fw-bold text-danger"><?= (int)$studentSummary['needs_merge'] ?></div>
                                        <div class="small text-muted">need merging</div>
                                    </div>
                                </div>
                            </div>
                            <a href="/admin/data-health/duplicate-students" class="btn btn-primary mt-auto">
                                Open report
                            </a>
                        </div>
                    </div>
                </div>

                <div class="col-12 col-lg-4">
                    <div class="card h-100 border-warning">
                        <div class="card-body d-flex flex-column">
                            <h6 class="card-title">
                                <i class="fas fa-clone me-2 text-warning"></i>Duplicate payments
                            </h6>
                            <p class="text-muted small">
                                One subscription month carrying more than one payment &mdash; a
                                double-click, or a gateway callback that arrived twice.
                            </p>
                            <div class="row g-2 mb-3">
                                <div class="col-6">
                                    <div class="border rounded p-2 text-center">
                                        <div class="fs-4 fw-bold"><?= (int)$money['duplicate_payment_groups'] ?></div>
                                        <div class="small text-muted">months</div>
                                    </div>
                                </div>
                                <div class="col-6">
                                    <div class="border rounded p-2 text-center">
                                        <div class="fs-5 fw-bold text-danger"><?= $cur . number_format((float)$money['duplicate_payment_value'], 3) ?></div>
                                        <div class="small text-muted">over the fee</div>
                                    </div>
                                </div>
                            </div>
                            <a href="/admin/data-health/duplicate-payments" class="btn btn-warning mt-auto">
                                Open report
                            </a>
                        </div>
                    </div>
                </div>

                <div class="col-12 col-lg-4">
                    <div class="card h-100 border-info">
                        <div class="card-body d-flex flex-column">
                            <h6 class="card-title">
                                <i class="fas fa-scale-unbalanced me-2 text-info"></i>Amount vs fee
                            </h6>
                            <p class="text-muted small">
                                Months where what was collected does not match the fee. A month clears
                                on any payment, so these never reach a pending total.
                            </p>
                            <div class="row g-2 mb-3">
                                <div class="col-6">
                                    <div class="border rounded p-2 text-center">
                                        <div class="fs-4 fw-bold"><?= (int)$money['underpaid_months'] ?></div>
                                        <div class="small text-muted">underpaid</div>
                                    </div>
                                </div>
                                <div class="col-6">
                                    <div class="border rounded p-2 text-center">
                                        <div class="fs-4 fw-bold"><?= (int)$money['overpaid_months'] ?></div>
                                        <div class="small text-muted">overpaid</div>
                                    </div>
                                </div>
                            </div>
                            <a href="/admin/data-health/shortfalls" class="btn btn-info mt-auto">
                                Open report
                            </a>
                        </div>
                    </div>
                </div>

            </div>

            <div class="alert alert-warning mt-4 mb-0">
                <i class="fas fa-triangle-exclamation me-1"></i>
                <strong>Read the "amount vs fee" report carefully.</strong> Months recorded before
                the fee snapshot existed are compared against the plan's price <em>as it stands
                today</em>, so a plan whose price has changed makes old months look short when
                nothing was underpaid. Treat that list as somewhere to investigate, not as a debt
                to chase.
            </div>

        </div>
    </div>
</div>
