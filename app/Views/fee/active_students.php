<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <h5 class="mb-0">Active Subscription Students</h5>
        <a href="/admin/fees" class="btn btn-sm btn-outline-primary">Back to Search</a>
    </div>
    <div class="card-body">
        <!-- Filter Form -->
        <!-- Filters. Column widths sum to 12 per row at every breakpoint: adding fields
             without re-checking that is what made this wrap and squash the buttons. -->
        <form method="GET" action="/admin/students/active" class="row g-3 align-items-end mb-4">
            <div class="col-12 col-xl-3">
                <label for="search" class="form-label">Search</label>
                <input type="text" class="form-control" id="search" name="search"
                       placeholder="Student name, GR, parent name/phone..."
                       value="<?= htmlspecialchars($filters['search'] ?? '') ?>">
            </div>
            <div class="col-12 col-md-4 col-xl-2">
                <label for="course_id" class="form-label">Course</label>
                <select class="form-select" id="course_id" name="course_id">
                    <option value="">All Courses</option>
                    <?php foreach ($courses as $course): ?>
                        <option value="<?= $course['idCourse'] ?>" 
                                <?= ($filters['course_id'] ?? '') == $course['idCourse'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($course['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-12 col-md-4 col-xl-3">
                <label for="subscription_id" class="form-label">Subscription Type</label>
                <select class="form-select" id="subscription_id" name="subscription_id">
                    <option value="">All Subscriptions</option>
                    <?php foreach ($subscriptions as $sub): ?>
                        <option value="<?= $sub['idSubscription'] ?>" 
                                <?= ($filters['subscription_id'] ?? '') == $sub['idSubscription'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($sub['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-12 col-md-4 col-xl-2">
                <label for="class_id" class="form-label">Class</label>
                <select class="form-select" id="class_id" name="class_id">
                    <option value="">All Classes</option>
                    <?php foreach ($classes as $class): ?>
                        <option value="<?= $class['idClasses'] ?>" 
                                <?= ($filters['class_id'] ?? '') == $class['idClasses'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($class['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-12 col-md-4 col-xl-2">
                <label for="end_date" class="form-label">End Date</label>
                <select class="form-select" id="end_date" name="end_date">
                    <option value="">All</option>
                    <option value="no_end_date" <?= ($filters['end_date'] ?? '') === 'no_end_date' ? 'selected' : '' ?>>No End Date</option>
                    <option value="has_end_date" <?= ($filters['end_date'] ?? '') === 'has_end_date' ? 'selected' : '' ?>>Has End Date</option>
                    <option value="multiple_subs" <?= ($filters['end_date'] ?? '') === 'multiple_subs' ? 'selected' : '' ?>>Multiple Subscriptions</option>
                </select>
            </div>
            <!-- Second row: 3 + 3 + 3 + 3 = 12 -->
            <div class="col-12 col-md-4 col-xl-3">
                <label for="transport" class="form-label">Transport</label>
                <?php $tr = $filters['transport'] ?? ''; ?>
                <select class="form-select" id="transport" name="transport">
                    <option value="">Everyone</option>
                    <option value="with"     <?= $tr === 'with'     ? 'selected' : '' ?>>Uses transport</option>
                    <option value="without"  <?= $tr === 'without'  ? 'selected' : '' ?>>No transport</option>
                    <option value="mismatch" <?= $tr === 'mismatch' ? 'selected' : '' ?>>Marker disagrees with plan</option>
                </select>
            </div>
            <div class="col-12 col-md-4 col-xl-3">
                <label for="active_from" class="form-label">Enrolled from</label>
                <input type="date" class="form-control" id="active_from" name="active_from"
                       value="<?= htmlspecialchars($filters['active_from'] ?? '') ?>">
            </div>
            <div class="col-12 col-md-4 col-xl-3">
                <label for="active_to" class="form-label">Enrolled to</label>
                <input type="date" class="form-control" id="active_to" name="active_to"
                       value="<?= htmlspecialchars($filters['active_to'] ?? '') ?>">
            </div>
            <div class="col-12 col-xl-3">
                <div class="d-flex gap-2">
                    <button type="submit" class="btn btn-primary filter-btn-align">
                        <i class="fas fa-filter me-1"></i>Filter
                    </button>
                    <?php
                        // The page's own query string, so the file matches the screen.
                        // No paging parameter to strip — this list is not paginated —
                        // but the export asks the service for the whole result anyway.
                        $exportQuery = $_GET;
                        unset($exportQuery['page']);
                    ?>
                    <a href="/admin/students/active/export?<?= htmlspecialchars(http_build_query($exportQuery)) ?>"
                       class="btn btn-success filter-btn-align"
                       title="Download every student matching these filters">
                        <i class="fas fa-file-excel me-1"></i>Excel
                    </a>
                    <a href="/admin/students/active" class="btn btn-outline-secondary filter-btn-align">
                        <i class="fas fa-times me-1"></i>Clear
                    </a>
                </div>
            </div>
            <div class="col-12">
                <div class="small text-muted">
                    <i class="fas fa-circle-info me-1"></i>
                    <?php if (!empty($filters['active_from']) || !empty($filters['active_to'])): ?>
                        Showing students enrolled at any point between
                        <strong><?= htmlspecialchars(date('j M Y', strtotime($filters['active_from'] ?? '1000-01-01'))) ?></strong>
                        and
                        <strong><?= htmlspecialchars(date('j M Y', strtotime($filters['active_to'] ?? '9999-12-31'))) ?></strong>,
                        <strong>including those whose subscription has since ended</strong>.
                        Clear both dates to see only who is enrolled today.
                    <?php else: ?>
                        Showing students enrolled today. Set a date range to see who was enrolled
                        during an earlier period, including students who have since left.
                    <?php endif; ?>
                </div>
            </div>
        </form>

        <!-- Results Count -->
        <?php
            $uniqueStudentIds = array_unique(array_column($students, 'idStudent'));
            $uniqueCount = count($uniqueStudentIds);
            $totalRows = count($students);
        ?>
        <div class="alert alert-info">
            <strong><?= $uniqueCount ?></strong> student(s) found
            <?php if ($totalRows > $uniqueCount): ?>
                <span class="text-muted ms-2">(<?= $totalRows ?> rows — some students have multiple active subscriptions)</span>
            <?php endif; ?>
        </div>

        <!-- Students Table -->
        <?php if (empty($students)): ?>
            <div class="alert alert-warning">
                No students found with active subscriptions matching your criteria.
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-striped table-hover">
                    <thead>
                        <tr>
                            <th></th>
                            <th>GR Number</th>
                            <th>Student Name</th>
                            <th>Parent Name</th>
                            <th>Course</th>
                            <th>Subscription</th>
                            <th>Class</th>
                            <th>Parent Phone</th>
                            <th>Start Date</th>
                            <th>End Date</th>
                            <th>Transport</th>
                            <th>Bus Stop</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($students as $student): ?>
                            <tr>
                                <td class="avatar-cell">
                                    <?php
                                    // The photograph is served by StudentPhotoController,
                                    // which checks entitlement; it is never a public URL.
                                    // $withPhotos means the page only requests images that
                                    // exist, rather than one 404 per student.
                                    $sid = (int) ($student['idStudent'] ?? 0);
                                    $nm  = trim((string) ($student['student_name'] ?? ''));
                                    $ini = '';
                                    foreach (array_slice(preg_split('/\s+/', $nm), 0, 2) as $w) {
                                        $ini .= mb_strtoupper(mb_substr($w, 0, 1));
                                    }
                                    ?>
                                    <?php if (isset($withPhotos[$sid])): ?>
                                        <span class="disc disc-photo">
                                            <img src="/students/<?= $sid ?>/photo" alt="" loading="lazy">
                                        </span>
                                    <?php else: ?>
                                        <span class="disc"><?= htmlspecialchars($ini ?: '?') ?></span>
                                    <?php endif; ?>
                                </td>
                                <td><?= htmlspecialchars($student['gr_number'] ?? 'N/A') ?></td>
                                <td><?= htmlspecialchars($student['student_name'] ?? 'N/A') ?></td>
                                <td><?= htmlspecialchars($student['parent_name'] ?? 'N/A') ?></td>
                                <td><?= htmlspecialchars($student['course_name'] ?? 'N/A') ?></td>
                                <td>
                                    <span class="badge bg-primary">
                                        <?= htmlspecialchars($student['subscription_name'] ?? 'N/A') ?>
                                    </span>
                                </td>
                                <td><?= htmlspecialchars($student['class_name'] ?? 'Not Assigned') ?></td>
                                <td><?= htmlspecialchars($student['parent_phone'] ?? 'N/A') ?></td>
                                <td>
                                    <?php if (!empty($student['subscription_start_date']) && $student['subscription_start_date'] !== '0000-00-00'): ?>
                                        <?= date('d M Y', strtotime($student['subscription_start_date'])) ?>
                                    <?php else: ?>
                                        <span class="text-muted">N/A</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if (empty($student['subscription_end_date']) || $student['subscription_end_date'] === '0000-00-00' || $student['subscription_end_date'] === '0000-00-00 00:00:00'): ?>
                                        <span class="badge bg-warning text-dark">No End Date</span>
                                    <?php else: ?>
                                        <?= date('d M Y', strtotime($student['subscription_end_date'])) ?>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php
                                        $uses = !empty($student['uses_transport']);
                                        $plan = !empty($student['plan_has_transport']);
                                    ?>
                                    <?php if ($uses): ?>
                                        <span class="badge bg-success"><i class="fas fa-bus me-1"></i>Yes</span>
                                    <?php else: ?>
                                        <span class="text-muted small">&mdash;</span>
                                    <?php endif; ?>
                                    <?php if ($uses !== $plan): ?>
                                        <?php // The marker and the billed plan disagree; say so rather than pick one. ?>
                                        <span class="d-block small text-warning-emphasis" title="The transport marker on the student does not match the subscription they are billed on">
                                            <i class="fas fa-triangle-exclamation me-1"></i>plan says <?= $plan ? 'with' : 'without' ?>
                                        </span>
                                    <?php endif; ?>
                                </td>
                                <td><?= htmlspecialchars($student['bus_stop'] ?? 'N/A') ?></td>
                                <td>
                                    <a href="/admin/fees/student/<?= $student['idStudent'] ?>" 
                                       class="btn btn-sm btn-outline-primary" title="View Details">
                                        <i class="fas fa-eye"></i>
                                    </a>
                                    <button type="button" class="btn btn-sm btn-outline-warning edit-sub-btn"
                                        data-sub-id="<?= $student['idStudentSubscription'] ?>"
                                        data-student-name="<?= htmlspecialchars($student['student_name'] ?? '') ?>"
                                        data-subscription-name="<?= htmlspecialchars($student['subscription_name'] ?? '') ?>"
                                        data-start-date="<?= !empty($student['subscription_start_date']) && $student['subscription_start_date'] !== '0000-00-00' ? date('Y-m-d', strtotime($student['subscription_start_date'])) : '' ?>"
                                        data-end-date="<?= !empty($student['subscription_end_date']) && $student['subscription_end_date'] !== '0000-00-00' && $student['subscription_end_date'] !== '0000-00-00 00:00:00' ? date('Y-m-d', strtotime($student['subscription_end_date'])) : '' ?>"
                                        title="Edit Subscription Dates">
                                        <i class="fas fa-edit"></i>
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

<style>
.table-responsive {
    max-height: 600px;
    overflow-y: auto;
}

.table thead th {
    position: sticky;
    top: 0;
    background-color: #f8f9fa;
    z-index: 10;
    box-shadow: 0 2px 2px -1px rgba(0, 0, 0, 0.4);
}

.badge {
    font-size: 0.85rem;
}
</style>

<!-- Edit Subscription Dates Modal -->
<div class="modal fade" id="editSubDatesModal" tabindex="-1" aria-labelledby="editSubDatesLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="editSubDatesLabel">Edit Subscription Dates</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="editSubId">
                <div class="mb-3">
                    <strong>Student:</strong> <span id="editStudentName"></span>
                </div>
                <div class="mb-3">
                    <strong>Subscription:</strong> <span id="editSubName" class="badge bg-primary"></span>
                </div>
                <div class="mb-3">
                    <label for="editStartDate" class="form-label">Start Date <span class="text-danger">*</span></label>
                    <input type="date" class="form-control" id="editStartDate" required>
                </div>
                <div class="mb-3">
                    <label for="editEndDate" class="form-label">End Date <small class="text-muted">(leave empty for ongoing)</small></label>
                    <input type="date" class="form-control" id="editEndDate">
                </div>
                <div id="editSubAlert" class="alert d-none"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary" id="saveSubDatesBtn">
                    <span class="spinner-border spinner-border-sm d-none" id="saveSubSpinner"></span>
                    Save Changes
                </button>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const modal = new bootstrap.Modal(document.getElementById('editSubDatesModal'));
    const editSubId = document.getElementById('editSubId');
    const editStudentName = document.getElementById('editStudentName');
    const editSubName = document.getElementById('editSubName');
    const editStartDate = document.getElementById('editStartDate');
    const editEndDate = document.getElementById('editEndDate');
    const editSubAlert = document.getElementById('editSubAlert');
    const saveBtn = document.getElementById('saveSubDatesBtn');
    const saveSpinner = document.getElementById('saveSubSpinner');

    // Open modal when edit button clicked
    document.querySelectorAll('.edit-sub-btn').forEach(btn => {
        btn.addEventListener('click', function() {
            editSubId.value = this.dataset.subId;
            editStudentName.textContent = this.dataset.studentName;
            editSubName.textContent = this.dataset.subscriptionName;
            editStartDate.value = this.dataset.startDate || '';
            editEndDate.value = this.dataset.endDate || '';
            editSubAlert.classList.add('d-none');
            modal.show();
        });
    });

    // Save dates
    saveBtn.addEventListener('click', function() {
        const startDate = editStartDate.value;
        const endDate = editEndDate.value;

        if (!startDate) {
            showAlert('Start date is required.', 'danger');
            return;
        }
        if (endDate && endDate < startDate) {
            showAlert('End date cannot be before start date.', 'danger');
            return;
        }

        saveBtn.disabled = true;
        saveSpinner.classList.remove('d-none');
        editSubAlert.classList.add('d-none');

        fetch('/admin/fees/update_subscription_dates', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': document.querySelector('meta[name="csrf-token"]')?.content ?? '' },
            body: JSON.stringify({
                student_subscription_id: parseInt(editSubId.value),
                start_date: startDate,
                end_date: endDate || ''
            })
        })
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                showAlert('Dates updated successfully! Reloading...', 'success');
                setTimeout(() => location.reload(), 1000);
            } else {
                showAlert(data.message || 'Update failed.', 'danger');
            }
        })
        .catch(err => {
            showAlert('Network error. Please try again.', 'danger');
        })
        .finally(() => {
            saveBtn.disabled = false;
            saveSpinner.classList.add('d-none');
        });
    });

    function showAlert(msg, type) {
        editSubAlert.className = 'alert alert-' + type;
        editSubAlert.textContent = msg;
        editSubAlert.classList.remove('d-none');
    }
});
</script>
