<?php
use App\Core\View;

// Build redirect URL preserving current filters for reconciled page
$_redirectParams = array_filter([
    'search'        => $filters['search'] ?? '',
    'dateFrom'      => $filters['dateFrom'] ?? '',
    'dateTo'        => $filters['dateTo'] ?? '',
    'dateType'      => $filters['dateType'] ?? 'reconciliation_date',
    'classId'       => ($filters['classId'] ?? 'all') !== 'all' ? ($filters['classId'] ?? '') : '',
    'paymentMethod' => ($filters['paymentMethod'] ?? 'all') !== 'all' ? ($filters['paymentMethod'] ?? '') : '',
], fn($v) => $v !== '');
$_redirectUrl = '/reconciliation/reconciled' . (!empty($_redirectParams) ? '?' . http_build_query($_redirectParams) : '');

$_mColors = [
    'cash'           => 'bg-success',
    'benefit_pay'    => 'bg-primary',
    'online_mpgs'    => 'bg-info text-dark',
    'online_benefit' => 'bg-warning text-dark',
    'bank_transfer'  => 'bg-dark',
    'correction'     => 'bg-secondary',
    'unknown'        => 'bg-light text-dark border',
];
$_mLabels = [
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
        <h2 class="mb-0"><i class="bi bi-check-circle-fill text-success"></i> Bank Reconciliation - Reconciled</h2>
        <div class="d-flex flex-wrap gap-2 flex-shrink-0">
            <a href="/reconciliation" class="btn btn-outline-primary">
                <i class="bi bi-clock-history"></i> View Pending
            </a>
            <a href="/reconciliation/report" class="btn btn-outline-primary">
                <i class="bi bi-file-earmark-bar-graph"></i> View Report
            </a>
        </div>
    </div>

    <?php if (isset($error)): ?>
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            <i class="bi bi-exclamation-triangle"></i> <?= htmlspecialchars($error) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <?php if (isset($message)): ?>
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <i class="bi bi-check-circle"></i> <?= htmlspecialchars($message) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <!-- Statistics Cards -->
    <div class="row g-3 mb-4">
        <div class="col-md-4">
            <div class="card shadow-sm border-success">
                <div class="card-body">
                    <h6 class="text-muted mb-2">Reconciled Transactions</h6>
                    <h3 class="mb-0 text-success"><?= count($payments) ?></h3>
                    <small class="text-muted">In this period</small>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card shadow-sm border-success">
                <div class="card-body">
                    <h6 class="text-muted mb-2">Reconciled Amount</h6>
                    <h3 class="mb-0 text-success">
                        BD <?= number_format(array_sum(array_column($payments, 'amount')), 3) ?>
                    </h3>
                    <small class="text-muted">Total reconciled</small>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card shadow-sm border-warning">
                <div class="card-body">
                    <h6 class="text-muted mb-2">Pending Amount</h6>
                    <h3 class="mb-0 text-warning">
                        BD <?= number_format($stats['pending_amount'] ?? 0, 3) ?>
                    </h3>
                    <small class="text-muted">Still pending</small>
                </div>
            </div>
        </div>
    </div>

    <!-- Filter Form -->
    <div class="card mb-4 shadow-sm">
        <div class="card-header bg-white">
            <h5 class="mb-0"><i class="bi bi-funnel"></i> Search & Filter</h5>
        </div>
        <div class="card-body">
            <form method="GET" action="/reconciliation/reconciled" class="filter-bar filter-bar--wrap">
                <div class="filter-field">
                    <label for="search" class="form-label">Search</label>
                    <input type="text" class="form-control" id="search" name="search" 
                           placeholder="GR, Name, Phone..." 
                           value="<?= htmlspecialchars($filters['search'] ?? '') ?>">
                </div>
                <div class="filter-field">
                    <label for="dateType" class="form-label">Filter Date By</label>
                    <select class="form-select" id="dateType" name="dateType">
                        <option value="reconciliation_date" <?= ($filters['dateType'] ?? 'reconciliation_date') === 'reconciliation_date' ? 'selected' : '' ?>>Reconciliation Date</option>
                        <option value="transaction_date"    <?= ($filters['dateType'] ?? '') === 'transaction_date'    ? 'selected' : '' ?>>Transaction Date</option>
                        <option value="system_date"         <?= ($filters['dateType'] ?? '') === 'system_date'         ? 'selected' : '' ?>>Entry Date (System)</option>
                    </select>
                </div>
                <div class="filter-field">
                    <label for="dateFrom" class="form-label">From</label>
                    <input type="date" class="form-control" id="dateFrom" name="dateFrom" 
                           value="<?= htmlspecialchars($filters['dateFrom'] ?? '') ?>">
                </div>
                <div class="filter-field">
                    <label for="dateTo" class="form-label">To</label>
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
                        <a href="/reconciliation/reconciled" class="btn btn-outline-secondary filter-btn-align" title="Clear all filters">
                            Clear
                        </a>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <!-- Reconciled Payments Table -->
    <div class="card shadow-sm">
        <div class="card-header bg-white d-flex justify-content-between align-items-center">
            <h5 class="mb-0"><i class="bi bi-list-check"></i> Reconciled Transactions (<?= count($payments) ?>)</h5>
            <a href="/reconciliation/export?type=reconciled<?= !empty($_redirectParams) ? '&' . http_build_query($_redirectParams) : '' ?>" 
               class="btn btn-sm btn-success">
                <i class="bi bi-file-earmark-excel"></i> Export to Excel
            </a>
        </div>
        <div class="card-body p-0">
            <?php if (empty($payments)): ?>
                <?php
                    // The page defaults to the last 30 days, so a quiet month looks
                    // identical to a broken page. Say which window is being applied and
                    // offer a way out of it.
                    $_dtLabel = [
                        'reconciliation_date' => 'reconciliation date',
                        'transaction_date'    => 'transaction date',
                        'system_date'         => 'entry date',
                    ][$filters['dateType'] ?? 'reconciliation_date'] ?? 'reconciliation date';
                ?>
                <div class="p-4 text-center text-muted">
                    <i class="bi bi-inbox" style="font-size: 3rem;"></i>
                    <p class="mt-3 mb-1">No reconciled transactions in this period.</p>
                    <p class="small mb-3">
                        Showing <?= htmlspecialchars($_dtLabel); ?> between
                        <strong><?= htmlspecialchars(date('j M Y', strtotime($filters['dateFrom'] ?? 'now'))); ?></strong>
                        and
                        <strong><?= htmlspecialchars(date('j M Y', strtotime($filters['dateTo'] ?? 'now'))); ?></strong>.
                    </p>
                    <a href="/reconciliation/reconciled?dateFrom=2020-01-01&amp;dateTo=<?= date('Y-m-d'); ?>"
                       class="btn btn-sm btn-outline-primary">
                        <i class="bi bi-clock-history"></i> Show all reconciled transactions
                    </a>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>GR Number</th>
                                <th>Student Name</th>
                                <th>Parent Name</th>
                                <th>Parent Phone</th>
                                <th>Class</th>
                                <th>Txn Date</th>
                                <th>System Date</th>
                                <th>Amount</th>
                                <th>Method</th>
                                <th>Reconciled Date</th>
                                <th>Reconciled By</th>
                                <th>Comment</th>
                                <th width="100">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($payments as $payment): ?>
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
                                            <span class="text-muted" title="Entered before Transaction Date feature was added"><em>N/A</em></span>
                                        <?php endif; ?>
                                    </td>
                                    <td><small><?= date('d M Y', strtotime($payment['system_date'])) ?></small></td>
                                    <td class="fw-bold">BD <?= number_format($payment['amount'], 3) ?>
                                        <?php if (!empty($payment['is_online_month'])): ?>
                                            <br><span class="badge bg-info text-dark mt-1" title="Class was online this month — transport fee excluded">
                                                <i class="fas fa-wifi me-1"></i>Online
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php $_m = $payment['payment_method']; ?>
                                        <span class="badge <?= $_mColors[$_m] ?? 'bg-secondary' ?>">
                                            <?= htmlspecialchars($_mLabels[$_m] ?? ucwords(str_replace('_', ' ', $_m))) ?>
                                        </span>
                                    </td>
                                    <td>
                                        <span class="text-success">
                                            <?= date('d M Y H:i', strtotime($payment['reconciliation_date'])) ?>
                                        </span>
                                    </td>
                                    <td>
                                        <small class="text-muted">
                                            <?= htmlspecialchars($payment['reconciled_by_name'] ?? 'Unknown') ?>
                                        </small>
                                    </td>
                                    <td>
                                        <?php
                                        $c = trim($payment['reconciliation_comment'] ?? '');
                                        if ($c !== ''):
                                            $cShort = mb_strlen($c) > 28 ? mb_substr($c, 0, 28) . '\u2026' : $c;
                                        ?>
                                            <span class="text-muted small"
                                                  data-bs-toggle="tooltip" data-bs-placement="left"
                                                  title="<?= htmlspecialchars($c) ?>"
                                                  style="cursor:help;">
                                                <?= htmlspecialchars($cShort) ?>
                                            </span>
                                        <?php else: ?>
                                            <span class="text-muted">&mdash;</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <button type="button" class="btn btn-sm btn-warning unmark-btn" 
                                                data-payment-id="<?= $payment['idPayment'] ?>"
                                                data-student-name="<?= htmlspecialchars($payment['student_name'] ?? 'N/A') ?>">
                                            <i class="bi bi-x-circle"></i> Unmark
                                        </button>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Unmark Confirmation Modal -->
<div class="modal fade" id="unmarkModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST" action="/reconciliation/unmark">
        <?= \App\Core\Csrf::field() ?>
                <div class="modal-header bg-warning">
                    <h5 class="modal-title"><i class="bi bi-exclamation-triangle"></i> Unmark Reconciliation</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="payment_id" id="unmarkPaymentId">
                    <input type="hidden" name="redirect" value="<?= htmlspecialchars($_redirectUrl) ?>">
                    
                    <p>Are you sure you want to unmark this reconciliation?</p>
                    <p><strong>Student:</strong> <span id="unmarkStudentName"></span></p>
                    
                    <div class="alert alert-warning">
                        <i class="bi bi-info-circle"></i> This will move the transaction back to the pending list.
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-warning">
                        <i class="bi bi-x-circle"></i> Unmark Reconciliation
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // Initialize tooltips
    var tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'))
    var tooltipList = tooltipTriggerList.map(function (tooltipTriggerEl) {
        return new bootstrap.Tooltip(tooltipTriggerEl)
    });
    
    const unmarkModal = new bootstrap.Modal(document.getElementById('unmarkModal'));
    
    // Unmark button functionality
    document.querySelectorAll('.unmark-btn').forEach(btn => {
        btn.addEventListener('click', function() {
            document.getElementById('unmarkPaymentId').value = this.dataset.paymentId;
            document.getElementById('unmarkStudentName').textContent = this.dataset.studentName;
            unmarkModal.show();
        });
    });
});
</script>

<style>
.reconciliation-container {
    padding: 20px;
}

.table td, .table th {
    vertical-align: middle;
}

.view-comment-btn {
    cursor: pointer;
}
</style>
