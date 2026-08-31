<div class="container-fluid mt-4">
    <div class="row">
        <div class="col-12">
            <div class="card shadow">
                <div class="card-header bg-primary text-white d-flex justify-content-between align-items-center">
                    <h4 class="mb-0">
                        <i class="fas fa-user-edit me-2"></i>Edit Student Details
                    </h4>
                    <a href="/admin/fees/student/<?= htmlspecialchars($student['idStudent']); ?>" class="btn btn-light btn-sm">
                        <i class="fas fa-arrow-left me-1"></i>Back to Fees
                    </a>
                </div>
                <div class="card-body">
                    <?php if ($error = \App\Core\Session::flash('error')): ?>
                        <div class="alert alert-danger alert-dismissible fade show" role="alert">
                            <i class="fas fa-exclamation-triangle me-2"></i><?= htmlspecialchars($error); ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                    <?php endif; ?>

                    <form id="editStudentForm" method="POST" action="/admin/fees/student/<?= htmlspecialchars($student['idStudent']); ?>/update">
                        <?= \App\Core\Csrf::field() ?>
                        
                        <!-- Student Information Section -->
                        <div class="card mb-4">
                            <div class="card-header custom-bg-light">
                                <h5 class="mb-0"><i class="fas fa-user me-2"></i>Student Information</h5>
                            </div>
                            <div class="card-body">
                                <div class="row g-3">
                                    <div class="col-md-4">
                                        <label for="student_name" class="form-label">Student Name <span class="text-danger">*</span></label>
                                        <input type="text" class="form-control" id="student_name" name="student_name" 
                                               value="<?= htmlspecialchars($student['name'] ?? ''); ?>" required>
                                    </div>
                                    <div class="col-md-4">
                                        <label for="gr_number" class="form-label">GR Number</label>
                                        <input type="text" class="form-control" id="gr_number" name="gr_number" 
                                               value="<?= htmlspecialchars($student['gRNumber'] ?? ''); ?>" readonly style="background-color: #e9ecef; cursor: not-allowed;">
                                        <small class="text-muted">GR Number cannot be modified</small>
                                    </div>
                                    <div class="col-md-4">
                                        <label for="student_cpr" class="form-label">CPR Number<?php if (!empty($student['cpr'])): ?> <span class="text-danger">*</span><?php endif; ?></label>
                                        <input type="text" class="form-control" id="student_cpr" name="student_cpr" 
                                               value="<?= htmlspecialchars($student['cpr'] ?? ''); ?>" <?php if (!empty($student['cpr'])): ?>required<?php endif; ?>>
                                    </div>
                                    <div class="col-md-4">
                                        <label for="student_dob" class="form-label">Date of Birth<?php if (!empty($student['dob'])): ?> <span class="text-danger">*</span><?php endif; ?></label>
                                        <input type="date" class="form-control" id="student_dob" name="student_dob" 
                                               value="<?= htmlspecialchars($student['dob'] ?? ''); ?>" <?php if (!empty($student['dob'])): ?>required<?php endif; ?>>
                                    </div>
                                    <div class="col-md-4">
                                        <label for="student_gender" class="form-label">Gender<?php if (!empty($student['gender'])): ?> <span class="text-danger">*</span><?php endif; ?></label>
                                        <select class="form-select" id="student_gender" name="student_gender" <?php if (!empty($student['gender'])): ?>required<?php endif; ?>>
                                            <option value="">Select Gender</option>
                                            <option value="Male" <?= ($student['gender'] ?? '') === 'Male' ? 'selected' : ''; ?>>Male</option>
                                            <option value="Female" <?= ($student['gender'] ?? '') === 'Female' ? 'selected' : ''; ?>>Female</option>
                                        </select>
                                    </div>
                                    <div class="col-md-4">
                                        <label for="student_nationality" class="form-label">Nationality<?php if (!empty($student['nationality'])): ?> <span class="text-danger">*</span><?php endif; ?></label>
                                        <input type="text" class="form-control" id="student_nationality" name="student_nationality" 
                                               value="<?= htmlspecialchars($student['nationality'] ?? 'India'); ?>" <?php if (!empty($student['nationality'])): ?>required<?php endif; ?>>
                                    </div>
                                    <div class="col-md-12">
                                        <label for="student_place" class="form-label">Place/Address<?php if (!empty($student['place'])): ?> <span class="text-danger">*</span><?php endif; ?></label>
                                        <textarea class="form-control" id="student_place" name="student_place" rows="2" <?php if (!empty($student['place'])): ?>required<?php endif; ?>><?= htmlspecialchars($student['place'] ?? ''); ?></textarea>
                                    </div>
                                    <!--
                                        Transport. Set from the billed subscription by the backfill in
                                        migrations/2026-08-23_transport_marker_backfill.sql, and editable here
                                        for the exceptions — a family on a transport plan who are dropped off
                                        by hand, or the reverse. Nothing automatic overwrites what is set here.
                                    -->
                                    <div class="col-md-6">
                                        <label class="form-label d-block">Transport</label>
                                        <?php
                                            $planTransport = $activeSubscription['has_transport'] ?? null;
                                            // A transport plan forces the marker on. Shown as a locked switch
                                            // rather than a free one that fails on save, so the reason is visible
                                            // before the admin tries. The save enforces the same rule regardless.
                                            $lockedOn = ($planTransport === 1);
                                            $isOn     = $lockedOn || !empty($student['transport']);
                                        ?>
                                        <div class="form-check form-switch pt-1">
                                            <input class="form-check-input" type="checkbox" role="switch"
                                                   id="student_transport" name="student_transport" value="1"
                                                   <?= $isOn ? 'checked' : '' ?>
                                                   <?= $lockedOn ? 'onclick="return false;" aria-readonly="true"' : '' ?>>
                                            <label class="form-check-label" for="student_transport">
                                                Uses the school bus
                                                <?php if ($lockedOn): ?>
                                                    <i class="fas fa-lock ms-1 text-muted" title="Set by the subscription"></i>
                                                <?php endif; ?>
                                            </label>
                                        </div>
                                        <?php if ($lockedOn): ?>
                                            <div class="form-text">
                                                <i class="fas fa-circle-info me-1"></i>
                                                Their subscription <strong>includes transport</strong>, so this cannot be
                                                switched off. Move them to a plan without transport first.
                                            </div>
                                        <?php elseif ($planTransport === 0 && !empty($student['transport'])): ?>
                                            <div class="form-text text-warning-emphasis">
                                                <i class="fas fa-triangle-exclamation me-1"></i>
                                                Their subscription is <strong>without transport</strong>, so the bus is not
                                                being billed for. Left as you set it.
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                    <div class="col-md-6">
                                        <label for="student_bus_stop" class="form-label">Bus stop</label>
                                        <input type="text" class="form-control" id="student_bus_stop" name="student_bus_stop"
                                               value="<?= htmlspecialchars($student['bus_stop'] ?? ''); ?>"
                                               placeholder="Pick-up point">
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Parent Information Section -->
                        <div class="card mb-4">
                            <div class="card-header custom-bg-light">
                                <h5 class="mb-0"><i class="fas fa-user-friends me-2"></i>Parent/Guardian Information</h5>
                            </div>
                            <div class="card-body">
                                <div class="row g-3">
                                    <div class="col-md-4">
                                        <label for="parent_name" class="form-label">Parent Name <span class="text-danger">*</span></label>
                                        <input type="text" class="form-control" id="parent_name" name="parent_name" 
                                               value="<?= htmlspecialchars($student['parent_name'] ?? ''); ?>" required>
                                    </div>
                                    <div class="col-md-4">
                                        <label for="parent_phone" class="form-label">Phone Number <span class="text-danger">*</span></label>
                                        <input type="tel" class="form-control" id="parent_phone" name="parent_phone" 
                                               value="<?= htmlspecialchars($student['parent_phone'] ?? ''); ?>" required>
                                    </div>
                                    <div class="col-md-4">
                                        <label for="parent_whatsapp" class="form-label">WhatsApp Number<?php if (!empty($student['whatsapp'])): ?> <span class="text-danger">*</span><?php endif; ?></label>
                                        <input type="tel" class="form-control" id="parent_whatsapp" name="parent_whatsapp" 
                                               value="<?= htmlspecialchars($student['whatsapp'] ?? ''); ?>" <?php if (!empty($student['whatsapp'])): ?>required<?php endif; ?>>
                                    </div>
                                    <div class="col-md-4">
                                        <label for="parent_email" class="form-label">Email Address<?php if (!empty($student['parent_email'])): ?> <span class="text-danger">*</span><?php endif; ?></label>
                                        <input type="email" class="form-control" id="parent_email" name="parent_email" 
                                               value="<?= htmlspecialchars($student['parent_email'] ?? ''); ?>" <?php if (!empty($student['parent_email'])): ?>required<?php endif; ?>>
                                    </div>
                                    <div class="col-md-4">
                                        <label for="parent_cpr" class="form-label">CPR Number<?php if (!empty($student['parent_cpr'])): ?> <span class="text-danger">*</span><?php endif; ?></label>
                                        <input type="text" class="form-control" id="parent_cpr" name="parent_cpr" 
                                               value="<?= htmlspecialchars($student['parent_cpr'] ?? ''); ?>" <?php if (!empty($student['parent_cpr'])): ?>required<?php endif; ?>>
                                    </div>
                                    <div class="col-md-4">
                                        <label for="parent_gender" class="form-label">Gender<?php if (!empty($student['parent_gender'])): ?> <span class="text-danger">*</span><?php endif; ?></label>
                                        <select class="form-select" id="parent_gender" name="parent_gender" <?php if (!empty($student['parent_gender'])): ?>required<?php endif; ?>>
                                            <option value="">Select Gender</option>
                                            <option value="Male" <?= ($student['parent_gender'] ?? '') === 'Male' ? 'selected' : ''; ?>>Male</option>
                                            <option value="Female" <?= ($student['parent_gender'] ?? '') === 'Female' ? 'selected' : ''; ?>>Female</option>
                                        </select>
                                    </div>
                                    <div class="col-md-4">
                                        <label for="parent_nationality" class="form-label">Nationality<?php if (!empty($student['parent_nationality'])): ?> <span class="text-danger">*</span><?php endif; ?></label>
                                        <input type="text" class="form-control" id="parent_nationality" name="parent_nationality" 
                                               value="<?= htmlspecialchars($student['parent_nationality'] ?? ''); ?>" <?php if (!empty($student['parent_nationality'])): ?>required<?php endif; ?>>
                                    </div>
                                    <div class="col-md-4">
                                        <label for="parent_occupation" class="form-label">Occupation<?php if (!empty($student['occupation'])): ?> <span class="text-danger">*</span><?php endif; ?></label>
                                        <input type="text" class="form-control" id="parent_occupation" name="parent_occupation" 
                                               value="<?= htmlspecialchars($student['occupation'] ?? ''); ?>" <?php if (!empty($student['occupation'])): ?>required<?php endif; ?>>
                                    </div>
                                    <div class="col-md-4">
                                        <label for="parent_benefit_pay" class="form-label">BenefitPay Number<?php if (!empty($student['benefit_pay'])): ?> <span class="text-danger">*</span><?php endif; ?></label>
                                        <input type="text" class="form-control" id="parent_benefit_pay" name="parent_benefit_pay" 
                                               value="<?= htmlspecialchars($student['benefit_pay'] ?? ''); ?>" <?php if (!empty($student['benefit_pay'])): ?>required<?php endif; ?>>
                                    </div>
                                    <div class="col-md-12">
                                        <label for="parent_place" class="form-label">Place/Address<?php if (!empty($student['parent_place'])): ?> <span class="text-danger">*</span><?php endif; ?></label>
                                        <textarea class="form-control" id="parent_place" name="parent_place" rows="2" <?php if (!empty($student['parent_place'])): ?>required<?php endif; ?>><?= htmlspecialchars($student['parent_place'] ?? ''); ?></textarea>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Action Buttons -->
                        <div class="row">
                            <div class="col-12 text-center">
                                <button type="button" class="btn btn-success btn-lg me-2" id="submitBtn">
                                    <i class="fas fa-save me-2"></i>Update Details
                                </button>
                                <a href="/admin/fees/student/<?= htmlspecialchars($student['idStudent']); ?>" class="btn btn-secondary btn-lg">
                                    <i class="fas fa-times me-2"></i>Cancel
                                </a>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Confirmation Modal -->
<div class="modal fade" id="confirmModal" tabindex="-1" aria-labelledby="confirmModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header bg-warning text-dark">
                <h5 class="modal-title" id="confirmModalLabel">
                    <i class="fas fa-exclamation-triangle me-2"></i>Confirm Update
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p class="mb-3">Are you sure you want to update the following details?</p>
                <div class="alert alert-info">
                    <strong>Student:</strong> <span id="confirm_student_name"></span><br>
                    <strong>GR Number:</strong> <span id="confirm_gr_number"></span><br>
                    <strong>Parent:</strong> <span id="confirm_parent_name"></span><br>
                    <strong>Phone:</strong> <span id="confirm_parent_phone"></span>
                </div>
                <p class="text-muted small">This action will update the student and parent records in the database.</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                    <i class="fas fa-times me-1"></i>Cancel
                </button>
                <button type="button" class="btn btn-primary" id="confirmUpdateBtn">
                    <i class="fas fa-check me-1"></i>Yes, Update
                </button>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const form = document.getElementById('editStudentForm');
    const submitBtn = document.getElementById('submitBtn');
    const confirmModal = new bootstrap.Modal(document.getElementById('confirmModal'));
    const confirmUpdateBtn = document.getElementById('confirmUpdateBtn');

    // Show confirmation modal
    submitBtn.addEventListener('click', function(e) {
        e.preventDefault();
        
        // Validate form
        if (!form.checkValidity()) {
            form.reportValidity();
            return;
        }

        // Populate confirmation modal
        document.getElementById('confirm_student_name').textContent = document.getElementById('student_name').value;
        document.getElementById('confirm_gr_number').textContent = document.getElementById('gr_number').value;
        document.getElementById('confirm_parent_name').textContent = document.getElementById('parent_name').value;
        document.getElementById('confirm_parent_phone').textContent = document.getElementById('parent_phone').value;

        // Show modal
        confirmModal.show();
    });

    // Handle confirmation
    confirmUpdateBtn.addEventListener('click', function() {
        // Disable button to prevent double submission
        confirmUpdateBtn.disabled = true;
        confirmUpdateBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i>Updating...';
        
        // Submit form
        form.submit();
    });
});
</script>
