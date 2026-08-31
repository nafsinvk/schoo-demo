<?php
// Set up variables for the view's logic
$isEditMode = $isEditMode ?? false;
$hasLogin   = $hasLogin ?? false; // This is passed from the controller
$title      = $isEditMode ? 'Edit Staff Profile' : 'Add New Staff Member';
$formAction = $isEditMode ? '/admin/staff/update' : '/admin/staff/save';
?>
<div class="card">
    <div class="card-header">
        <h4 class="mb-0"><?= $title; ?></h4>
    </div>
    <div class="card-body">
        
        <!-- Main Form for Add/Update -->
        <form id="staffForm" action="<?= $formAction; ?>" method="POST" class="needs-validation" novalidate>
            <?= \App\Core\Csrf::field() ?>
            <?php if ($isEditMode): ?>
                <input type="hidden" name="idStaff" value="<?= htmlspecialchars($staff['idStaff'] ?? ''); ?>">
            <?php endif; ?>

            <!-- ======================= -->
            <!--   PERSONAL DETAILS    -->
            <!-- ======================= -->
            <h5 class="mb-3">Personal Details</h5>
            <div class="row">
                <div class="col-md-6 mb-3">
                    <label for="name" class="form-label">Full Name <span class="text-danger">*</span></label>
                    <input type="text" class="form-control" id="name" name="name" value="<?= htmlspecialchars($staff['name'] ?? ''); ?>" required>
                    <div class="invalid-feedback">Full name is required.</div>
                </div>
                <div class="col-md-6 mb-3">
                    <label for="email" class="form-label">Email <span class="text-danger">*</span></label>
                    <input type="email" class="form-control" id="email" name="email" value="<?= htmlspecialchars($staff['email'] ?? ''); ?>" required>
                    <div class="invalid-feedback">Please provide a valid email address.</div>
                </div>
            </div>
            <div class="row">
                <div class="col-md-4 mb-3">
                    <label for="phone" class="form-label">Phone Number</label>
                    <input type="tel" class="form-control" id="phone" name="phone" value="<?= htmlspecialchars($staff['phone'] ?? ''); ?>">
                </div>
                 <div class="col-md-4 mb-3">
                    <label for="cpr" class="form-label">CPR Number</label>
                    <input type="text" class="form-control" id="cpr" name="cpr" value="<?= htmlspecialchars($staff['cpr'] ?? ''); ?>">
                </div>
                <div class="col-md-4 mb-3">
                    <label for="gender" class="form-label">Gender</label>
                    <select id="gender" name="gender" class="form-select">
                        <option value="">-- Select --</option>
                        <option value="Male" <?= ($staff['gender'] ?? '') === 'Male' ? 'selected' : ''; ?>>Male</option>
                        <option value="Female" <?= ($staff['gender'] ?? '') === 'Female' ? 'selected' : ''; ?>>Female</option>
                    </select>
                </div>
            </div>
            <div class="row">
                <div class="col-md-6 mb-3">
                    <label for="nationality" class="form-label">Nationality</label>
                    <input type="text" class="form-control" id="nationality" name="nationality" value="<?= htmlspecialchars($staff['nationality'] ?? ''); ?>">
                </div>
                <div class="col-md-6 mb-3">
                    <label for="place" class="form-label">Place / Address</label>
                    <input type="text" class="form-control" id="place" name="place" value="<?= htmlspecialchars($staff['place'] ?? ''); ?>">
                </div>
            </div>

            <hr class="my-4">

            <!-- ======================= -->
            <!--  PORTAL ACCESS          -->
            <!-- ======================= -->
            <?php if (!$isEditMode): ?>
                <h5 class="mb-3">Portal Access</h5>
                <div class="form-check mb-2">
                    <input class="form-check-input" type="checkbox" id="create_login" name="create_login" value="1" checked>
                    <label class="form-check-label" for="create_login">
                        <strong>Create a teacher portal login for this staff member</strong>
                    </label>
                </div>
                <p class="form-text text-muted mb-0">
                    Their email address becomes the username, and a welcome email with a link to set
                    their own password is sent to it. Untick this to create the profile only &mdash; a
                    login can be added later from the staff list.
                </p>
            <?php elseif (!$hasLogin): ?>
                <h5 class="mb-3">Portal Access</h5>
                <p class="form-text text-muted mb-0">
                    This staff member has no portal login. Use <strong>Create Login</strong> from the
                    staff list to create one and email them a password setup link.
                </p>
            <?php endif; ?>

            <hr class="my-4">

            <!-- ======================= -->
            <!-- EMPLOYMENT & ASSIGNMENTS -->
            <!-- ======================= -->
            <h5 class="mb-3">Employment & Assignments</h5>
            <div class="row">
                 <div class="col-md-4 mb-3">
                    <label for="date_of_joining" class="form-label">Date of Joining</label>
                    <input type="date" class="form-control" id="date_of_joining" name="date_of_joining" value="<?= htmlspecialchars($staff['date_of_joining'] ?? ''); ?>">
                </div>
                <div class="col-md-4 mb-3">
                    <label for="status" class="form-label">Profile Status</label>
                    <select name="status" id="status" class="form-select">
                        <option value="active" <?= ($staff['status'] ?? 'active') === 'active' ? 'selected' : ''; ?>>Active / Enabled</option>
                        <option value="terminated" <?= ($staff['status'] ?? '') === 'terminated' ? 'selected' : ''; ?>>Terminated / Disabled</option>
                    </select>
                </div>
                 <div class="col-md-4 mb-3">
                    <label for="termination_date" class="form-label">Termination Date</label>
                    <input type="date" class="form-control" id="termination_date" name="termination_date" value="<?= htmlspecialchars($staff['termination_date'] ?? ''); ?>">
                </div>
            </div>
            
            <!-- Termination Description (Conditionally visible) -->
            <div class="row" id="termination-details-container" style="display: none;">
                <div class="col-12 mb-3">
                    <label for="termination_description" class="form-label">Termination Reason <span class="text-danger">*</span></label>
                    <textarea class="form-control" id="termination_description" name="termination_description" rows="3"><?= htmlspecialchars($staff['termination_description'] ?? ''); ?></textarea>
                    <div class="invalid-feedback">A reason is required when status is 'Terminated'.</div>
                </div>
            </div>

            <!-- Class Assignments -->
            <div class="row">
                <div class="col-md-12 mb-3">
                    <label for="class_ids" class="form-label">Assign to Classes</label>
                    <select name="class_ids[]" id="class_ids" class="form-select" multiple size="5">
                        <?php foreach($allClasses as $class): ?>
                            <option value="<?= $class['idClasses']; ?>" <?= in_array($class['idClasses'], $assigned_classes ?? []) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($class['name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <small class="form-text text-muted">Hold Ctrl/Cmd on your keyboard to select multiple classes.</small>
                </div>
            </div>

            <div class="mt-4 text-end">
                <a href="/admin/staff" class="btn btn-secondary">Cancel</a>
                <button type="submit" class="btn btn-primary"><?= $isEditMode ? 'Update Staff Profile' : 'Save Staff'; ?></button>
            </div>
        </form>

    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // --- Logic for Termination Fields ---
    const statusSelect = document.getElementById('status');
    const terminationDetailsContainer = document.getElementById('termination-details-container');
    const terminationDescriptionInput = document.getElementById('termination_description');

    function toggleTerminationFields() {
        if (statusSelect && terminationDetailsContainer && terminationDescriptionInput) {
            if (statusSelect.value === 'terminated') {
                terminationDetailsContainer.style.display = 'block';
                terminationDescriptionInput.required = true;
            } else {
                terminationDetailsContainer.style.display = 'none';
                terminationDescriptionInput.required = false;
            }
        }
    }

    if (statusSelect) {
        statusSelect.addEventListener('change', toggleTerminationFields);
    }
    // Run on page load to set initial state
    toggleTerminationFields();

    // --- Bootstrap Form Validation ---
    const form = document.querySelector('.needs-validation');
    if (form) {
        form.addEventListener('submit', function(event) {
            // Re-run our custom validation before submitting
            toggleTerminationFields();

            if (!form.checkValidity()) {
                event.preventDefault();
                event.stopPropagation();
            }
            form.classList.add('was-validated');
        }, false);
    }
});
</script>