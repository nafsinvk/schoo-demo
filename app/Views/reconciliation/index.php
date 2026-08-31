<?php
use App\Core\View;

// Build redirect URL preserving current filters
$_redirectParams = array_filter([
    'search'        => $filters['search'] ?? '',
    'dateFrom'      => $filters['dateFrom'] ?? '',
    'dateTo'        => $filters['dateTo'] ?? '',
    'classId'       => ($filters['classId'] ?? 'all') !== 'all' ? ($filters['classId'] ?? '') : '',
    'paymentMethod' => ($filters['paymentMethod'] ?? 'all') !== 'all' ? ($filters['paymentMethod'] ?? '') : '',
], fn($v) => $v !== '');
$_redirectUrl = '/reconciliation' . (!empty($_redirectParams) ? '?' . http_build_query($_redirectParams) : '');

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
        <h2 class="mb-0"><i class="bi bi-bank"></i> Bank Reconciliation - Pending</h2>
        <div class="d-flex flex-wrap gap-2 flex-shrink-0">
            <a href="/reconciliation/reconciled" class="btn btn-outline-primary">
                <i class="bi bi-check-circle"></i> View Reconciled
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

    <?php if (isset($warning)): ?>
        <div class="alert alert-warning alert-dismissible fade show" role="alert">
            <i class="bi bi-info-circle"></i> <?= htmlspecialchars($warning) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <!-- Statistics Cards -->
    <div class="row g-3 mb-4">
        <div class="col-md-4">
            <div class="card shadow-sm border-warning">
                <div class="card-body">
                    <h6 class="text-muted mb-2">Pending Reconciliation</h6>
                    <h3 class="mb-0 text-warning"><?= count($payments) ?></h3>
                    <small class="text-muted">Transactions</small>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card shadow-sm border-danger">
                <div class="card-body">
                    <h6 class="text-muted mb-2">Pending Amount</h6>
                    <h3 class="mb-0 text-danger">
                        BD <?= number_format($stats['pending_amount'] ?? 0, 3) ?>
                    </h3>
                    <small class="text-muted">To be reconciled</small>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card shadow-sm border-success">
                <div class="card-body">
                    <h6 class="text-muted mb-2">Reconciled Amount</h6>
                    <h3 class="mb-0 text-success">
                        BD <?= number_format($stats['reconciled_amount'] ?? 0, 3) ?>
                    </h3>
                    <small class="text-muted">Already reconciled</small>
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
            <form method="GET" action="/reconciliation" class="filter-bar">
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
                        <a href="/reconciliation" class="btn btn-outline-secondary filter-btn-align" title="Clear all filters">
                            Clear
                        </a>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <!-- Bulk Actions Form -->
    <form id="bulkForm" method="POST" action="/reconciliation/bulk-mark" class="mb-4">
        <?= \App\Core\Csrf::field() ?>
        <div class="card shadow-sm">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" id="selectAll">
                        <label class="form-check-label fw-bold" for="selectAll">
                            Select All (<span id="selectedCount">0</span> selected)
                        </label>
                    </div>
                    <div>
                        <button type="button" class="btn btn-success" id="bulkReconcileBtn" disabled>
                            <i class="bi bi-check-all"></i> Bulk Reconcile
                        </button>
                    </div>
                </div>
                <input type="hidden" name="bulk_comment" id="bulkCommentField">
                <input type="hidden" name="redirect" value="<?= htmlspecialchars($_redirectUrl) ?>">
            </div>
        </div>

        <!-- Payments Table -->
        <div class="card mt-3 shadow-sm">
            <div class="card-header bg-white">
                <h5 class="mb-0"><i class="bi bi-list-ul"></i> Pending Transactions (<?= count($payments) ?>)</h5>
            </div>
            <div class="card-body p-0">
                <?php if (empty($payments)): ?>
                    <div class="p-4 text-center text-muted">
                        <i class="bi bi-inbox" style="font-size: 3rem;"></i>
                        <p class="mt-3">No pending transactions found.</p>
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-hover mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th width="40"><input type="checkbox" id="selectAllTable"></th>
                                    <th>GR Number</th>
                                    <th>Student Name</th>
                                    <th>Parent Name</th>
                                    <th>Parent Phone</th>
                                    <th>Class</th>
                                    <th>Txn Date</th>
                                    <th>System Date</th>
                                    <th>Amount</th>
                                    <th>Method</th>
                                    <th>Ref/Comments</th>
                                    <th width="100">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($payments as $payment): ?>
                                    <tr>
                                        <td>
                                            <input type="checkbox" class="payment-checkbox" 
                                                   name="payment_ids[]" 
                                                   value="<?= $payment['idPayment'] ?>">
                                        </td>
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
                                            <small class="text-muted">
                                                <?= htmlspecialchars($payment['transaction_ref'] ?: $payment['description']) ?>
                                            </small>
                                        </td>
                                        <td>
                                            <button type="button" class="btn btn-sm btn-success reconcile-btn" 
                                                    data-payment-id="<?= $payment['idPayment'] ?>"
                                                    data-student-name="<?= htmlspecialchars($payment['student_name'] ?? 'N/A') ?>"
                                                    data-amount="<?= $payment['amount'] ?>">
                                                <i class="bi bi-check-circle"></i> Reconcile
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
    </form>
</div>

<!-- Reconcile Modal -->
<div class="modal fade" id="reconcileModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST" action="/reconciliation/mark">
        <?= \App\Core\Csrf::field() ?>
                <div class="modal-header bg-success text-white">
                    <h5 class="modal-title"><i class="bi bi-check-circle"></i> Mark as Reconciled</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="payment_id" id="modalPaymentId">
                    <input type="hidden" name="redirect" value="<?= htmlspecialchars($_redirectUrl) ?>">
                    
                    <div class="mb-3">
                        <p class="mb-2"><strong>Student:</strong> <span id="modalStudentName"></span></p>
                        <p class="mb-2"><strong>Amount:</strong> BD <span id="modalAmount"></span></p>
                    </div>
                    
                    <div class="mb-3">
                        <label for="comment" class="form-label">Reconciliation Comment (Optional)</label>
                        <textarea class="form-control" id="comment" name="comment" rows="3" 
                                  placeholder="Add any notes about this reconciliation..."></textarea>
                        <small class="text-muted">You can add details like bank statement reference, verification notes, etc.</small>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-success">
                        <i class="bi bi-check-circle"></i> Confirm Reconciliation
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Bulk Reconcile Modal -->
<div class="modal fade" id="bulkReconcileModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header bg-success text-white">
                <h5 class="modal-title"><i class="bi bi-check-all"></i> Bulk Reconcile</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p>You are about to reconcile <strong><span id="bulkCount">0</span> transaction(s)</strong>.</p>
                
                <div class="mb-3">
                    <label for="bulkComment" class="form-label">Reconciliation Comment (Optional)</label>
                    <textarea class="form-control" id="bulkComment" rows="3" 
                              placeholder="Add any notes for these reconciliations..."></textarea>
                </div>
                
                <div class="alert alert-info">
                    <i class="bi bi-info-circle"></i> This comment will be applied to all selected transactions.
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-success" id="confirmBulkBtn">
                    <i class="bi bi-check-all"></i> Confirm Bulk Reconciliation
                </button>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const checkboxes = document.querySelectorAll('.payment-checkbox');
    const selectAll = document.getElementById('selectAll');
    const selectAllTable = document.getElementById('selectAllTable');
    const selectedCount = document.getElementById('selectedCount');
    const bulkReconcileBtn = document.getElementById('bulkReconcileBtn');
    const reconcileModal = new bootstrap.Modal(document.getElementById('reconcileModal'));
    const bulkReconcileModal = new bootstrap.Modal(document.getElementById('bulkReconcileModal'));
    
    // Update selected count
    function updateSelectedCount() {
        const checked = document.querySelectorAll('.payment-checkbox:checked').length;
        selectedCount.textContent = checked;
        bulkReconcileBtn.disabled = checked === 0;
    }
    
    // Select all functionality
    selectAll.addEventListener('change', function() {
        checkboxes.forEach(cb => cb.checked = this.checked);
        selectAllTable.checked = this.checked;
        updateSelectedCount();
    });
    
    selectAllTable.addEventListener('change', function() {
        checkboxes.forEach(cb => cb.checked = this.checked);
        selectAll.checked = this.checked;
        updateSelectedCount();
    });
    
    checkboxes.forEach(cb => {
        cb.addEventListener('change', updateSelectedCount);
    });
    
    // Individual reconcile button
    document.querySelectorAll('.reconcile-btn').forEach(btn => {
        btn.addEventListener('click', function() {
            document.getElementById('modalPaymentId').value = this.dataset.paymentId;
            document.getElementById('modalStudentName').textContent = this.dataset.studentName;
            document.getElementById('modalAmount').textContent = parseFloat(this.dataset.amount).toFixed(3);
            document.getElementById('comment').value = '';
            reconcileModal.show();
        });
    });
    
    // Bulk reconcile
    bulkReconcileBtn.addEventListener('click', function() {
        const count = document.querySelectorAll('.payment-checkbox:checked').length;
        document.getElementById('bulkCount').textContent = count;
        document.getElementById('bulkComment').value = '';
        bulkReconcileModal.show();
    });
    
    document.getElementById('confirmBulkBtn').addEventListener('click', function() {
        const comment = document.getElementById('bulkComment').value;
        document.getElementById('bulkCommentField').value = comment;
        document.getElementById('bulkForm').submit();
    });
});
</script>

<style>
.reconciliation-container {
    padding: 20px;
}

.stat-icon {
    width: 50px;
    height: 50px;
    border-radius: 10px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 24px;
    color: white;
}

.table td, .table th {
    vertical-align: middle;
}

.payment-checkbox {
    cursor: pointer;
}

.reconcile-btn {
    white-space: nowrap;
}
</style>
