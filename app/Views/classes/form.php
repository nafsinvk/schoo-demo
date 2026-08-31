<!-- app/Views/classes/form.php -->
<?php
$isEditMode = $isEditMode ?? false;
$title = $isEditMode ? 'Edit Class' : 'Add New Class';
$formAction = $isEditMode ? '/admin/classes/update' : '/admin/classes/save';
?>
<div class="card">
    <div class="card-header">
        <?= $title; ?>
    </div>
    <div class="card-body">
        <form action="<?= $formAction; ?>" method="POST" class="needs-validation" novalidate>
            <?= \App\Core\Csrf::field() ?>
            <?php if ($isEditMode): ?>
                <input type="hidden" name="idClasses" value="<?= htmlspecialchars($class['idClasses'] ?? ''); ?>">
            <?php endif; ?>

            <div class="row">
                <div class="col-md-4 mb-3">
                    <label for="name" class="form-label">Class Name <span class="text-danger">*</span></label>
                    <input type="text" class="form-control" id="name" name="name" value="<?= htmlspecialchars($class['name'] ?? ''); ?>" required>
                    <div class="invalid-feedback">Class name is required.</div>
                </div>
                <div class="col-md-4 mb-3">
                    <label for="idCourse" class="form-label">Course <span class="text-danger">*</span></label>
                    <select class="form-select" id="idCourse" name="idCourse" required>
                        <option value="">-- Select a Course --</option>
                        <?php foreach ($courses as $course): ?>
                            <option value="<?= $course['idCourse']; ?>" <?= ($class['idCourse'] ?? '') == $course['idCourse'] ? 'selected' : ''; ?>>
                                <?= htmlspecialchars($course['name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- *** NEW: Book Set Dropdown (Optional) *** -->
                <div class="col-md-4 mb-3">
                    <label for="idBookSet" class="form-label">Book Set (Optional)</label>
                    <select class="form-select" id="idBookSet" name="idBookSet">
                        <option value="">-- None --</option>
                        <?php foreach ($bookSets as $set): ?>
                            <option value="<?= $set['idBookSet']; ?>" <?= ($class['idBookSet'] ?? '') == $set['idBookSet'] ? 'selected' : ''; ?>>
                                <?= htmlspecialchars($set['name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-4 mb-3">
                    <label for="periods_per_day" class="form-label">Periods Per Day <span class="text-danger">*</span></label>
                    <input type="number" class="form-control" id="periods_per_day" name="periods_per_day" value="<?= htmlspecialchars($class['periods_per_day'] ?? 8); ?>" min="1" max="15" required>
                    <div class="invalid-feedback">Please enter a number of periods (1-15).</div>
                </div>
                 <div class="col-md-4 mb-3">
        <label for="is_active" class="form-label">Status</label>
        <select class="form-select" id="is_active" name="is_active">
            <option value="1" <?= ($class['is_active'] ?? 1) == 1 ? 'selected' : ''; ?>>Active</option>
            <option value="0" <?= ($class['is_active'] ?? 1) == 0 ? 'selected' : ''; ?>>Inactive</option>
        </select>
        <small class="form-text text-muted">Inactive classes won't appear in most dropdowns.</small>
    </div>
            </div>

            <div class="mb-3">
                <label class="form-label">Active Weekdays <span class="text-danger">*</span></label>
                <?php
                    // Define all possible weekdays
                    $allWeekdays = [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday'];
                    // Get the selected days, defaulting to Mon-Fri for a new class
                    $selectedDays = explode(',', $class['weekdays'] ?? '1,2,3,4,5');
                ?>
                <div>
                    <?php foreach ($allWeekdays as $num => $day): ?>
                        <div class="form-check form-check-inline">
                            <input class="form-check-input" type="checkbox" name="weekdays[]" value="<?= $num; ?>" id="day-<?= $num; ?>" <?= in_array($num, $selectedDays) ? 'checked' : ''; ?>>
                            <label class="form-check-label" for="day-<?= $num; ?>"><?= $day; ?></label>
                        </div>
                    <?php endforeach; ?>
                </div>
                <small class="form-text text-muted">Select the days this class will have periods scheduled.</small>
            </div>

            <!-- Note: You would add dropdowns here to select idCourse and idBookSet -->
            <!-- These would be populated by variables passed from the ClassController -->

            <hr>

            <div class="text-end mt-4">
                <a href="/admin/classes" class="btn btn-secondary">Cancel</a>
                <button type="submit" class="btn btn-primary">Save Class</button>
            </div>
        </form>
    </div>
</div>