<?php
use App\Core\View;
?>


<?php
$_reportMethodLabels = [
    'cash'           => 'Cash',
    'benefit_pay'    => 'Benefit Pay',
    'online_mpgs'    => 'Online (Card)',
    'online_benefit' => 'Online (Benefit)',
    'bank_transfer'  => 'Bank Transfer',
    'correction'     => 'Correction',
    'unknown'        => 'Not recorded',
];
?>
<div class="reconciliation-container">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <h2 class="mb-0"><i class="bi bi-file-earmark-bar-graph"></i> Bank Reconciliation Report</h2>
        <div class="d-flex flex-wrap gap-2 flex-shrink-0">
            <a href="/reconciliation" class="btn btn-outline-primary">
                <i class="bi bi-clock-history"></i> View Pending
            </a>
            <a href="/reconciliation/reconciled" class="btn btn-outline-primary">
                <i class="bi bi-check-circle"></i> View Reconciled
            </a>
            <button onclick="window.print()" class="btn btn-primary">
                <i class="bi bi-printer"></i> Print Report
            </button>
        </div>
    </div>

    <?php if (isset($error)): ?>
        <div class="alert alert-danger alert-dismissible fade show no-print" role="alert">
            <i class="bi bi-exclamation-triangle"></i> <?= htmlspecialchars($error) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <?php if (isset($message)): ?>
        <div class="alert alert-success alert-dismissible fade show no-print" role="alert">
            <i class="bi bi-check-circle"></i> <?= htmlspecialchars($message) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <!-- Filter Form -->
    <div class="card mb-4 shadow-sm no-print">
        <div class="card-header bg-white">
            <h5 class="mb-0"><i class="bi bi-funnel"></i> Report Filters</h5>
        </div>
        <div class="card-body">
            <form method="GET" action="/reconciliation/report" class="filter-bar">
                <div class="filter-field">
                    <label for="search" class="form-label">Search</label>
                    <input type="text" class="form-control" id="search" name="search" 
                           placeholder="GR, Name, Phone..." 
                           value="<?= htmlspecialchars($filters['search'] ?? '') ?>">
                </div>
                <div class="filter-field">
                    <label for="dateFrom" class="form-label">From Date</label>
                    <input type="date" class="form-control" id="dateFrom" name="dateFrom" 
                           value="<?= htmlspecialchars($filters['dateFrom'] ?? '') ?>">
                </div>
                <div class="filter-field">
                    <label for="dateTo" class="form-label">To Date</label>
                    <input type="date" class="form-control" id="dateTo" name="dateTo" 
                           value="<?= htmlspecialchars($filters['dateTo'] ?? '') ?>">
                </div>
                <div class="filter-field">
                    <label for="classId" class="form-label">Class</label>
                    <select class="form-select" id="classId" name="classId">
                        <option value="all">All Classes</option>
                        <?php foreach ($classes as $class): ?>
                            <option value="<?= $class['idClasses'] ?>" 
                                    <?= ($filters['classId'] ?? '') == $class['idClasses'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars($class['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="filter-field">
                    <label for="paymentMethod" class="form-label">Payment Method</label>
                    <select class="form-select" id="paymentMethod" name="paymentMethod">
                        <option value="all">All Methods</option>
                        <option value="cash" <?= ($filters['paymentMethod'] ?? '') === 'cash' ? 'selected' : '' ?>>Cash</option>
                        <option value="benefit_pay" <?= ($filters['paymentMethod'] ?? '') === 'benefit_pay' ? 'selected' : '' ?>>Benefit Pay</option>
                        <option value="online_mpgs" <?= ($filters['paymentMethod'] ?? '') === 'online_mpgs' ? 'selected' : '' ?>>Online (Card)</option>
                        <option value="online_benefit" <?= ($filters['paymentMethod'] ?? '') === 'online_benefit' ? 'selected' : '' ?>>Online (Benefit)</option>
                        <option value="bank_transfer" <?= ($filters['paymentMethod'] ?? '') === 'bank_transfer' ? 'selected' : '' ?>>Bank Transfer</option>
                        <option value="correction" <?= ($filters['paymentMethod'] ?? '') === 'correction' ? 'selected' : '' ?>>Correction</option>
                        <option value="unknown" <?= ($filters['paymentMethod'] ?? '') === 'unknown' ? 'selected' : '' ?>>Not recorded</option>
                    </select>
                </div>
                <div class="filter-actions">
                    <div class="d-flex gap-2">
                        <button type="submit" class="btn btn-primary filter-btn-align">
                            Filter
                        </button>
                        <a href="/reconciliation/report" class="btn btn-outline-secondary filter-btn-align" title="Clear all filters">
                            Clear
                        </a>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <!-- Report Header -->
    <div class="card mb-4 shadow-sm print-header">
        <div class="card-body text-center">
            <h3 class="mb-1"><?= htmlspecialchars(APP_INSTITUTION) ?></h3>
            <h5 class="text-muted mb-2">Bank Reconciliation Report</h5>
            <p class="mb-0">
                <strong>Period:</strong> <?= date('d M Y', strtotime($filters['dateFrom'])) ?> to <?= date('d M Y', strtotime($filters['dateTo'])) ?>
            </p>
            <p class="mb-0">
                <strong>Generated:</strong> <?= date('d M Y H:i:s') ?>
            </p>
        </div>
    </div>

    <!-- Summary Statistics -->
    <div class="row g-3 mb-4">
        <div class="col-md-3">
            <div class="card shadow-sm h-100 border-primary">
                <div class="card-body text-center">
                    <h6 class="text-muted mb-2">Total Transactions</h6>
                    <h3 class="mb-0 text-primary"><?= $stats['total_payments'] ?? 0 ?></h3>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card shadow-sm h-100 border-success">
                <div class="card-body text-center">
                    <h6 class="text-muted mb-2">Reconciled</h6>
                    <h3 class="mb-0 text-success"><?= $stats['reconciled_count'] ?? 0 ?></h3>
                    <small class="text-muted">BD <?= number_format($stats['reconciled_amount'] ?? 0, 3) ?></small>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card shadow-sm h-100 border-warning">
                <div class="card-body text-center">
                    <h6 class="text-muted mb-2">Pending</h6>
                    <h3 class="mb-0 text-warning"><?= $stats['pending_count'] ?? 0 ?></h3>
                    <small class="text-muted">BD <?= number_format($stats['pending_amount'] ?? 0, 3) ?></small>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card shadow-sm h-100 border-info">
                <div class="card-body text-center">
                    <h6 class="text-muted mb-2">Reconciliation Rate</h6>
                    <h3 class="mb-0 text-info">
                        <?php 
                        $total = $stats['total_payments'] ?? 0;
                        $reconciled = $stats['reconciled_count'] ?? 0;
                        $rate = $total > 0 ? ($reconciled / $total) * 100 : 0;
                        echo number_format($rate, 1);
                        ?>%
                    </h3>
                </div>
            </div>
        </div>
    </div>

    <!-- Export Buttons -->
    <div class="mb-3 no-print">
        <div class="btn-group" role="group">
            <a href="/reconciliation/export?type=all<?= '&dateFrom=' . urlencode($filters['dateFrom'] ?? '') . '&dateTo=' . urlencode($filters['dateTo'] ?? '') ?>" 
               class="btn btn-success">
                <i class="bi bi-file-earmark-excel"></i> Export All
            </a>
            <a href="/reconciliation/export?type=reconciled<?= '&dateFrom=' . urlencode($filters['dateFrom'] ?? '') . '&dateTo=' . urlencode($filters['dateTo'] ?? '') ?>" 
               class="btn btn-outline-primary">
                <i class="bi bi-check-circle"></i> Export Reconciled Only
            </a>
            <a href="/reconciliation/export?type=unreconciled<?= '&dateFrom=' . urlencode($filters['dateFrom'] ?? '') . '&dateTo=' . urlencode($filters['dateTo'] ?? '') ?>" 
               class="btn btn-outline-primary">
                <i class="bi bi-clock-history"></i> Export Pending Only
            </a>
        </div>
    </div>

    <!-- Reconciled Transactions -->
    <?php if (!empty($reconciledPayments)): ?>
    <div class="card mb-4 shadow-sm">
        <div class="card-header bg-success text-white">
            <h5 class="mb-0"><i class="bi bi-check-circle-fill"></i> Reconciled Transactions (<?= count($reconciledPayments) ?>)</h5>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover mb-0 report-table">
                    <thead class="table-light">
                        <tr>
                            <th>GR#</th>
                            <th>Student Name</th>
                            <th>Parent Name</th>
                            <th>Parent Phone</th>
                            <th>Class</th>
                            <th>Txn Date</th>
                            <th>System Date</th>
                            <th>Amount</th>
                            <th class="no-print">Method</th>
                            <th class="no-print">Reconciled Date</th>
                            <th class="no-print">Reconciled By</th>
                            <th class="no-print">Comment</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php 
                        $reconciledTotal = 0;
                        foreach ($reconciledPayments as $payment): 
                            $reconciledTotal += $payment['amount'];
                        ?>
                            <tr>
                                <td><?= htmlspecialchars($payment['gRNumber'] ?? 'N/A') ?></td>
                                <td><?= htmlspecialchars($payment['student_name'] ?? 'N/A') ?></td>
                                <td><?= htmlspecialchars($payment['parent_name'] ?? 'N/A') ?></td>
                                <td><?= htmlspecialchars($payment['parent_phone'] ?? 'N/A') ?></td>
                                <td><?= htmlspecialchars($payment['class_name'] ?? 'N/A') ?></td>
                                <td>
                                    <?php if (!empty($payment['transaction_date'])): ?>
                                        <?= date('d M Y', strtotime($payment['transaction_date'])) ?>
                                    <?php else: ?>
                                        <span class="text-muted"><em>N/A</em></span>
                                    <?php endif; ?>
                                </td>
                                <td><small><?= date('d M Y', strtotime($payment['system_date'])) ?></small></td>
                                <td class="fw-bold">BD <?= number_format($payment['amount'], 3) ?></td>
                                <td class="no-print">
                                    <span class="badge bg-secondary">
                                        <?= htmlspecialchars($_reportMethodLabels[$payment['payment_method'] ?? ''] ?? ucfirst(str_replace('_', ' ', $payment['payment_method'] ?? ''))) ?>
                                    </span>
                                </td>
                                <td class="no-print">
                                    <?= date('d M Y', strtotime($payment['reconciliation_date'])) ?>
                                </td>
                                <td class="no-print">
                                    <small><?= htmlspecialchars($payment['reconciled_by_name'] ?? 'Unknown') ?></small>
                                </td>
                                <td class="no-print">
                                    <small><?= htmlspecialchars(substr($payment['reconciliation_comment'] ?? '-', 0, 30)) ?></small>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <tr class="table-success fw-bold">
                            <td colspan="6" class="text-end">Reconciled Subtotal:</td>
                            <td>BD <?= number_format($reconciledTotal, 3) ?></td>
                            <td colspan="4" class="no-print"></td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- Pending Transactions -->
    <?php if (!empty($unreconciledPayments)): ?>
    <div class="card mb-4 shadow-sm">
        <div class="card-header bg-warning">
            <h5 class="mb-0"><i class="bi bi-clock-history"></i> Pending Reconciliation (<?= count($unreconciledPayments) ?>)</h5>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover mb-0 report-table">
                    <thead class="table-light">
                        <tr>
                            <th>GR#</th>
                            <th>Student Name</th>
                            <th>Parent Name</th>
                            <th>Parent Phone</th>
                            <th>Class</th>
                            <th>Txn Date</th>
                            <th>System Date</th>
                            <th>Amount</th>
                            <th class="no-print">Method</th>
                            <th class="no-print">Transaction Ref</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php 
                        $pendingTotal = 0;
                        foreach ($unreconciledPayments as $payment): 
                            $pendingTotal += $payment['amount'];
                        ?>
                            <tr>
                                <td><?= htmlspecialchars($payment['gRNumber'] ?? 'N/A') ?></td>
                                <td><?= htmlspecialchars($payment['student_name'] ?? 'N/A') ?></td>
                                <td><?= htmlspecialchars($payment['parent_name'] ?? 'N/A') ?></td>
                                <td><?= htmlspecialchars($payment['parent_phone'] ?? 'N/A') ?></td>
                                <td><?= htmlspecialchars($payment['class_name'] ?? 'N/A') ?></td>
                                <td>
                                    <?php if (!empty($payment['transaction_date'])): ?>
                                        <?= date('d M Y', strtotime($payment['transaction_date'])) ?>
                                    <?php else: ?>
                                        <span class="text-muted"><em>N/A</em></span>
                                    <?php endif; ?>
                                </td>
                                <td><small><?= date('d M Y', strtotime($payment['system_date'])) ?></small></td>
                                <td class="fw-bold">BD <?= number_format($payment['amount'], 3) ?></td>
                                <td class="no-print">
                                    <span class="badge bg-secondary">
                                        <?= htmlspecialchars($_reportMethodLabels[$payment['payment_method'] ?? ''] ?? ucfirst(str_replace('_', ' ', $payment['payment_method'] ?? ''))) ?>
                                    </span>
                                </td>
                                <td class="no-print">
                                    <small><?= htmlspecialchars(substr($payment['transaction_ref'], 0, 30)) ?></small>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <tr class="table-warning fw-bold">
                            <td colspan="6" class="text-end">Pending Subtotal:</td>
                            <td>BD <?= number_format($pendingTotal, 3) ?></td>
                            <td colspan="2" class="no-print"></td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <?php if (empty($reconciledPayments) && empty($unreconciledPayments)): ?>
        <div class="card shadow-sm">
            <div class="card-body text-center p-5 text-muted">
                <i class="bi bi-inbox" style="font-size: 3rem;"></i>
                <p class="mt-3">No transactions found for the selected criteria.</p>
            </div>
        </div>
    <?php endif; ?>

    <!-- Report Footer -->
    <div class="card mt-4 shadow-sm print-footer">
        <div class="card-body">
            <div class="row">
                <div class="col-md-6">
                    <p class="mb-1"><strong>Total Transactions:</strong> <?= $stats['total_payments'] ?? 0 ?></p>
                    <p class="mb-1"><strong>Reconciled:</strong> <?= $stats['reconciled_count'] ?? 0 ?> transactions</p>
                    <p class="mb-1"><strong>Pending:</strong> <?= $stats['pending_count'] ?? 0 ?> transactions</p>
                </div>
                <div class="col-md-6 text-end">
                    <p class="mb-1"><strong>Total Amount:</strong> BD <?= number_format(($stats['reconciled_amount'] ?? 0) + ($stats['pending_amount'] ?? 0), 3) ?></p>
                    <p class="mb-1 text-success"><strong>Reconciled:</strong> BD <?= number_format($stats['reconciled_amount'] ?? 0, 3) ?></p>
                    <p class="mb-1 text-warning"><strong>Pending:</strong> BD <?= number_format($stats['pending_amount'] ?? 0, 3) ?></p>
                </div>
            </div>
        </div>
    </div>
</div>

<style>
.reconciliation-container {
    padding: 20px;
}

.report-table td, .report-table th {
    vertical-align: middle;
    font-size: 0.9rem;
}

@media print {
    .no-print {
        display: none !important;
    }
    
    .card {
        border: 1px solid #dee2e6;
        page-break-inside: avoid;
    }
    
    .print-header {
        margin-bottom: 20px;
    }
    
    .print-footer {
        margin-top: 20px;
    }
    
    .report-table {
        font-size: 0.8rem;
    }
    
    body {
        background: white;
    }
}
</style>
