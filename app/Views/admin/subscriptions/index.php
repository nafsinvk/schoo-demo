<?php
/**
 * Subscription Plans — admin list view (super-admin only).
 */
?>

<div class="container-fluid">

    <div class="d-flex justify-content-between align-items-center mb-4">
        <h3><i class="fas fa-tags me-2 text-primary"></i>Subscription Plans</h3>
        <a href="/admin/subscriptions/create" class="btn btn-primary">
            <i class="fas fa-plus me-1"></i> New Plan
        </a>
    </div>

    <?php if ($flash_success): ?>
        <div class="alert alert-success alert-dismissible fade show">
            <i class="fas fa-check-circle me-1"></i><?= htmlspecialchars($flash_success) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>
    <?php if ($flash_error): ?>
        <div class="alert alert-danger alert-dismissible fade show">
            <i class="fas fa-exclamation-triangle me-1"></i><?= htmlspecialchars($flash_error) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <div class="alert alert-info d-flex align-items-start gap-2 mb-4">
        <i class="fas fa-info-circle mt-1 flex-shrink-0"></i>
        <div class="small">
            <strong>Fee locking:</strong> Once payments have been recorded against a plan, the
            <em>fee</em> and <em>transport fee</em> fields become read-only to prevent discrepancies in
            payment history. You can still edit the plan name, course, and description at any time.
            Deactivated plans are hidden from student-assignment dropdowns but are never deleted.
        </div>
    </div>

    <div class="card shadow-sm">
        <div class="card-header bg-white d-flex justify-content-between align-items-center">
            <h5 class="mb-0">
                <i class="fas fa-list me-2"></i>All Plans
                <span class="badge bg-secondary ms-2"><?= count($subscriptions) ?></span>
            </h5>
        </div>

        <div class="card-body p-0">
            <?php if (empty($subscriptions)): ?>
                <p class="text-muted text-center py-4">No subscription plans found. Create one to get started.</p>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>#</th>
                                <th>Plan Name</th>
                                <th>Course / Batch</th>
                                <th>Applies to</th>
                                <th>Monthly Fee</th>
                                <th>Transport</th>
                                <th>Status</th>
                                <th class="text-end">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($subscriptions as $sub): ?>
                                <?php
                                    $active      = (int) $sub['flag'] === 1;
                                    $locked      = (bool) $sub['has_payments'];
                                    $hasTransport= (int) $sub['has_transport'] === 1;
                                    $rowClass    = $active ? '' : 'table-secondary text-muted';
                                ?>
                                <tr class="<?= $rowClass ?>">
                                    <td class="text-muted small"><?= $sub['idSubscription'] ?></td>
                                    <td>
                                        <strong><?= htmlspecialchars($sub['name']) ?></strong>
                                        <?php if ((int) ($sub['is_taxable'] ?? 0) === 1): ?>
                                            <span class="badge bg-primary-subtle text-primary-emphasis ms-1"
                                                  title="VAT is added on top of this plan's fee when tax is enabled">VAT</span>
                                        <?php endif; ?>
                                        <?php if ($locked): ?>
                                            <span class="badge bg-warning text-dark ms-1" title="Fee is locked because payments exist">
                                                <i class="fas fa-lock me-1"></i>Fee Locked
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                    <td><?= htmlspecialchars($sub['course_name'] ?? '—') ?></td>
                                    <td class="small">
                                        <?php
                                            // Blank on both means the plan is school-wide, which
                                            // is the common case — say so rather than showing two
                                            // dashes that read like missing data.
                                            $scope = [];
                                            if (!empty($sub['stream_name'])) { $scope[] = htmlspecialchars($sub['stream_name']); }
                                            if (!empty($sub['grade_level']))  { $scope[] = 'Grade ' . (int) $sub['grade_level']; }
                                        ?>
                                        <?= $scope ? implode(' · ', $scope) : '<span class="text-muted">All students</span>'; ?>
                                    </td>
                                    <td>
                                        BD <?= number_format((float) $sub['fee'], 3) ?>
                                    </td>
                                    <td>
                                        <?php if ($hasTransport): ?>
                                            <span class="badge bg-info text-dark">
                                                <i class="fas fa-bus me-1"></i>BD <?= number_format((float) $sub['transport_fee'], 3) ?>
                                            </span>
                                        <?php else: ?>
                                            <span class="text-muted">—</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($active): ?>
                                            <span class="badge bg-success">Active</span>
                                        <?php else: ?>
                                            <span class="badge bg-danger">Inactive</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-end">
                                        <div class="d-flex justify-content-end gap-2 flex-wrap">
                                            <a href="/admin/subscriptions/<?= $sub['idSubscription'] ?>/edit"
                                               class="btn btn-sm btn-outline-primary"
                                               title="Edit">
                                                <i class="fas fa-edit me-1"></i>Edit
                                            </a>

                                            <?php if ($active): ?>
                                                <form method="POST"
                                                      action="/admin/subscriptions/<?= $sub['idSubscription'] ?>/toggle"
                                                      class="d-inline"
                                                      onsubmit="return confirm('Deactivate \'<?= htmlspecialchars(addslashes($sub['name'])) ?>\'? It will be hidden from student-assignment dropdowns.')">
                                                    <?= \App\Core\Csrf::field() ?>
                                                    <button class="btn btn-sm btn-outline-warning" type="submit">
                                                        <i class="fas fa-ban me-1"></i>Deactivate
                                                    </button>
                                                </form>
                                            <?php else: ?>
                                                <form method="POST"
                                                      action="/admin/subscriptions/<?= $sub['idSubscription'] ?>/toggle"
                                                      class="d-inline"
                                                      onsubmit="return confirm('Reactivate \'<?= htmlspecialchars(addslashes($sub['name'])) ?>\'?')">
                                                    <?= \App\Core\Csrf::field() ?>
                                                    <button class="btn btn-sm btn-outline-success" type="submit">
                                                        <i class="fas fa-check-circle me-1"></i>Reactivate
                                                    </button>
                                                </form>
                                            <?php endif; ?>
                                        </div>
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
