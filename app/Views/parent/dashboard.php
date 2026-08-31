<div class="card">
    <div class="card-header">
        Parent Dashboard
    </div>
    <div class="card-body">
        <?php if (isset($error)): ?>
            <div class="alert alert-danger"><?= htmlspecialchars($error); ?></div>
        <?php endif; ?>
        <?php if (isset($message)): ?>
            <div class="alert alert-success"><?= htmlspecialchars($message); ?></div>
        <?php endif; ?>

        <?php if (empty($children)): ?>
            <p class="text-muted">No students are currently linked to your account.</p>
        <?php else: ?>
            <h4 class="mb-4">Your Children's Overview</h4>
            <div class="accordion" id="childrenAccordion">
                <?php foreach ($children as $index => $child): ?>
                    <?php
                        // Determine the state for this child
                        $hasPendingFees = ($child['pending_fee_count'] ?? 0) > 0;
                        
                        // Accordion should be expanded ('') if there are pending fees, otherwise 'collapsed'
                        $buttonClass = $hasPendingFees ? '' : 'collapsed';
                        $contentClass = $hasPendingFees ? 'show' : '';
                    ?>
                    <div class="accordion-item">
                        <h2 class="accordion-header" id="heading-<?= $child['idStudent']; ?>">
                            <button class="accordion-button <?= $buttonClass; ?>" type="button" data-bs-toggle="collapse" data-bs-target="#collapse-<?= $child['idStudent']; ?>" aria-expanded="<?= $hasPendingFees ? 'true' : 'false'; ?>">
                                <div class="d-flex justify-content-between align-items-center w-100 pe-3">
                                    <span class="d-flex align-items-center gap-2">
                                        <?php // Parents may see their own child's photo, but not change it. ?>
                                        <?php \App\Core\View::renderComponent('student_photo', [
                                            'studentId' => (int)$child['idStudent'],
                                            'canEdit'   => false,
                                            'size'      => 44,
                                            'name'      => $child['student_name'] ?? 'Student',
                                        ]); ?>
                                        <span>
                                        <strong><?= htmlspecialchars($child['student_name']); ?></strong>
                                        <small class="text-muted">(GR: <?= htmlspecialchars($child['gRNumber']); ?>)</small>
                                        </span>
                                    </span>
                                    <span class="text-end">
                                        <!-- Subscription Status -->
                                        <?php if ($child['is_expired'] == 1 && $child['subscription_endDate']): ?>
                                            <span class="badge bg-danger rounded-pill">Subscription Expired</span>
                                        <?php elseif($child['subscription_name']): ?>
                                            <span class="badge bg-success rounded-pill">Subscription Active</span>
                                        <?php else: ?>
                                             <span class="badge bg-secondary rounded-pill">No Subscription</span>
                                        <?php endif; ?>
                                        
                                        <!-- Dues Status -->
                                        <?php if ($hasPendingFees): ?>
                                            <span class="badge bg-warning text-dark ms-md-2"><?= $child['pending_fee_count']; ?> Pending Item(s)</span>
                                        <?php else: ?>
                                            <span class="badge bg-success ms-md-2">No Dues</span>
                                        <?php endif; ?>
                                    </span>
                                </div>
                            </button>
                        </h2>
                        <div id="collapse-<?= $child['idStudent']; ?>" class="accordion-collapse collapse <?= $contentClass; ?>" data-bs-parent="#childrenAccordion">
                            <div class="accordion-body">
                                <p>
                                    <strong>Class:</strong> <?= htmlspecialchars($child['class_name'] ?? 'Not Assigned'); ?>
                                </p>
                                
                                <!-- Action Buttons -->
                                <div class="mt-3">
                                    <?php if ($hasPendingFees): ?>
                                        <a href="/parent/fees/<?= $child['idStudent']; ?>" class="btn btn-primary">
                                            <i class="fas fa-money-bill-wave me-md-2"></i> Pay Pending Fees
                                        </a>
                                    <?php else: ?>
                                        <p class="text-success fw-bold mb-0">
                                            <i class="fas fa-check-circle me-md-2"></i> All fees are paid up to date.
                                        </p>
                                    <?php endif; ?>
                                    
                                    <a href="/parent/history/<?= $child['idStudent']; ?>" class="btn btn-outline-secondary ms-md-2">
                                        <i class="fas fa-history me-md-2"></i> View Full Payment History
                                    </a>

                                    <?php
                                        $tr = $child['termination_request'] ?? null;
                                    ?>
                                    <?php if ($tr && $tr['status'] === 'approved'): ?>
                                        <span class="badge bg-dark ms-md-2"><i class="fas fa-ban me-1"></i>Terminated <?= htmlspecialchars($tr['effective_end_date']); ?></span>
                                    <?php elseif ($tr && $tr['status'] === 'pending'): ?>
                                        <span class="badge bg-warning text-dark ms-md-2"><i class="fas fa-hourglass-half me-1"></i>Termination Pending</span>
                                    <?php else: ?>
                                        <a href="/parent/termination/<?= $child['idStudent']; ?>" class="btn btn-outline-danger btn-sm ms-md-2">
                                            <i class="fas fa-user-slash me-1"></i>Request Termination
                                        </a>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</div>