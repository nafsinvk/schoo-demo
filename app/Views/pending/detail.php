<style>
.info-card {
    background: #f8f9fa;
    border-left: 4px solid var(--primary-color);
    padding: 15px;
    margin-bottom: 20px;
}
.info-row {
    display: flex;
    justify-content: space-between;
    padding: 8px 0;
    border-bottom: 1px solid #dee2e6;
}
.info-row:last-child {
    border-bottom: none;
}
.info-label {
    font-weight: 600;
    color: #495057;
}
.info-value {
    color: #212529;
}
.section-header {
    background: linear-gradient(135deg, var(--primary-color) 0%, var(--secondary-color) 100%);
    color: white;
    padding: 12px 20px;
    border-radius: 8px 8px 0 0;
    margin-bottom: 0;
}
.pending-month-card {
    border: 1px solid #dee2e6;
    border-radius: 8px;
    padding: 15px;
    margin-bottom: 10px;
    background: white;
}
.pending-month-card:hover {
    box-shadow: 0 2px 8px rgba(0,0,0,0.1);
}
</style>

<div class="pending-fees-page">
<div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h3><i class="fas fa-user-clock me-2"></i>Student Pending Details</h3>
        <a href="/admin/students/pending" class="btn btn-secondary">
            <i class="fas fa-arrow-left me-1"></i>Back to List
        </a>
    </div>

    <?php if (!empty($error)): ?>
        <div class="alert alert-danger alert-dismissible fade show">
            <?= htmlspecialchars($error); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <div class="row">
        <!-- Student Info Card -->
        <div class="col-md-6 mb-4">
            <div class="card">
                <div class="section-header">
                    <h5 class="mb-0"><i class="fas fa-user me-2"></i>Student Information</h5>
                </div>
                <div class="card-body">
                    <div class="info-card">
                        <div class="info-row">
                            <span class="info-label">Name:</span>
                            <span class="info-value"><?= htmlspecialchars($student['name'] ?? 'N/A'); ?></span>
                        </div>
                        <div class="info-row">
                            <span class="info-label">GR Number:</span>
                            <span class="info-value"><strong><?= htmlspecialchars($student['gRNumber'] ?? 'N/A'); ?></strong></span>
                        </div>
                        <div class="info-row">
                            <span class="info-label">CPR:</span>
                            <span class="info-value"><?= htmlspecialchars($student['cpr'] ?? 'N/A'); ?></span>
                        </div>
                        <div class="info-row">
                            <span class="info-label">Gender:</span>
                            <span class="info-value"><?= htmlspecialchars($student['gender'] ?? 'N/A'); ?></span>
                        </div>
                        <div class="info-row">
                            <span class="info-label">Nationality:</span>
                            <span class="info-value"><?= htmlspecialchars($student['nationality'] ?? 'N/A'); ?></span>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Subscription Info Card -->
        <div class="col-md-6 mb-4">
            <div class="card">
                <div class="section-header">
                    <h5 class="mb-0"><i class="fas fa-calendar-check me-2"></i>Subscription Information</h5>
                </div>
                <div class="card-body">
                    <div class="info-card">
                        <?php if (!empty($subscriptionStatus)): ?>
                            <div class="info-row">
                                <span class="info-label">Subscription:</span>
                                <span class="info-value"><?= htmlspecialchars($subscriptionStatus['subscription_name'] ?? 'N/A'); ?></span>
                            </div>
                            <div class="info-row">
                                <span class="info-label">Class:</span>
                                <span class="info-value"><?= htmlspecialchars($subscriptionStatus['class_name'] ?? 'Not Assigned'); ?></span>
                            </div>
                            <div class="info-row">
                                <span class="info-label">Start Date:</span>
                                <span class="info-value"><?= !empty($subscriptionStatus['commencingDate']) ? date('d M Y', strtotime($subscriptionStatus['commencingDate'])) : 'N/A'; ?></span>
                            </div>
                            <div class="info-row">
                                <span class="info-label">End Date:</span>
                                <span class="info-value"><?= !empty($subscriptionStatus['endDate']) ? date('d M Y', strtotime($subscriptionStatus['endDate'])) : 'Ongoing'; ?></span>
                            </div>
                            <div class="info-row">
                                <span class="info-label">Status:</span>
                                <span class="info-value">
                                    <?php if ($subscriptionStatus['is_expired']): ?>
                                        <span class="badge bg-danger">Expired</span>
                                    <?php else: ?>
                                        <span class="badge bg-success">Active</span>
                                    <?php endif; ?>
                                </span>
                            </div>
                            <div class="info-row">
                                <span class="info-label">Monthly Fee:</span>
                                <span class="info-value"><strong><?= APP_CURRENCY_SYMBOL . number_format($subscriptionStatus['fee'] ?? 0, 2); ?></strong></span>
                            </div>
                        <?php else: ?>
                            <div class="alert alert-warning mb-0">No active subscription found</div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Pending Months Section -->
    <div class="card mb-4">
        <div class="section-header">
            <h5 class="mb-0"><i class="fas fa-exclamation-triangle me-2"></i>Pending Months (<?= count($pendingFees); ?>)</h5>
        </div>
        <div class="card-body">
            <?php if (empty($pendingFees)): ?>
                <div class="alert alert-success">
                    <i class="fas fa-check-circle me-2"></i>No pending fees for this student!
                </div>
            <?php else: ?>
                <?php 
                $totalPending = 0;
                foreach ($pendingFees as $fee) {
                    $totalPending += $fee['fee_amount'];
                }
                ?>
                <div class="alert alert-danger mb-3">
                    <strong>Total Pending Amount: <?= APP_CURRENCY_SYMBOL . number_format($totalPending, 2); ?></strong>
                </div>
                
                <div class="row">
                    <?php foreach ($pendingFees as $fee): ?>
                        <div class="col-md-6 col-lg-4">
                            <div class="pending-month-card <?= !empty($fee['is_online_month']) ? 'border-info' : ''; ?>">
                                <div class="d-flex justify-content-between align-items-center mb-2">
                                    <h6 class="mb-0"><?= htmlspecialchars($fee['month_name']); ?> <?= $fee['year']; ?></h6>
                                    <span class="badge bg-danger"><?= APP_CURRENCY_SYMBOL . number_format($fee['fee_amount'], 2); ?></span>
                                </div>
                                <?php if (!empty($fee['is_online_month'])): ?>
                                    <div class="mb-1">
                                        <span class="badge bg-info text-dark">
                                            <i class="fas fa-wifi me-1"></i>Online Month
                                        </span>
                                        <small class="text-info ms-1">Transport fee excluded</small>
                                    </div>
                                <?php endif; ?>
                                <div>
                                    <small class="text-muted">
                                        <i class="fas fa-tag me-1"></i><?= htmlspecialchars($fee['subscription_name']); ?>
                                    </small>
                                    <small class="text-muted ms-2">
                                        <i class="fas fa-hashtag me-1"></i>Sub #<?= htmlspecialchars($fee['idStudentSubscription']); ?>
                                    </small>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Payment History Section -->
    <div class="card">
        <div class="section-header">
            <h5 class="mb-0"><i class="fas fa-history me-2"></i>Recent Payment History</h5>
        </div>
        <div class="card-body">
            <?php if (empty($paymentHistory)): ?>
                <div class="alert alert-info">
                    <i class="fas fa-info-circle me-2"></i>No payment history found for this student.
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead class="table-light">
                            <tr>
                                <th>Date</th>
                                <th>Type</th>
                                <th>Month/Year</th>
                                <th>Method</th>
                                <th class="text-end">Amount</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($paymentHistory as $payment): ?>
                                <tr>
                                    <td><?= !empty($payment['payment_date']) ? date('d M Y', strtotime($payment['payment_date'])) : 'N/A'; ?></td>
                                    <td>
                                        <?php if ($payment['payment_type'] == 'subscription'): ?>
                                            <span class="badge bg-primary">Subscription</span>
                                        <?php else: ?>
                                            <span class="badge bg-info">Miscellaneous</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($payment['payment_type'] == 'subscription'): ?>
                                            <?= date('M', mktime(0, 0, 0, $payment['month'], 1)); ?> <?= $payment['year']; ?>
                                        <?php else: ?>
                                            -
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <span class="badge bg-secondary">
                                            <?= htmlspecialchars(ucfirst(str_replace('_', ' ', $payment['method']))); ?>
                                        </span>
                                    </td>
                                    <td class="text-end">
                                        <strong><?= APP_CURRENCY_SYMBOL . number_format($payment['amount'], 2); ?></strong>
                                    </td>
                                    <td>
                                        <?php if (($payment['flag'] ?? 1) == 1): ?>
                                            <span class="badge bg-success">Paid</span>
                                        <?php else: ?>
                                            <span class="badge bg-danger">Cancelled</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div> <!-- .pending-fees-page -->
