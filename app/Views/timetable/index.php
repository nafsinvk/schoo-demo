<div class="card">
    <div class="card-header">
        Class Timetable Management
    </div>
    <div class="card-body">
        <!-- Flash Messages -->
        <?php if ($message = \App\Core\Session::flash('message')): ?>
            <div class="alert alert-success"><?= htmlspecialchars($message); ?></div>
        <?php endif; ?>
        <?php if ($error = \App\Core\Session::flash('error')): ?>
            <div class="alert alert-danger"><?= htmlspecialchars($error); ?></div>
        <?php endif; ?>

        <!-- Staff conflict warnings (array stored directly in session) -->
        <?php if (!empty($_SESSION['flash_timetable_conflicts'])): ?>
            <?php $ttConflicts = $_SESSION['flash_timetable_conflicts']; unset($_SESSION['flash_timetable_conflicts']); ?>
            <div class="alert alert-warning">
                <strong><i class="fas fa-exclamation-triangle me-1"></i>Staff Scheduling Conflicts (<?= count($ttConflicts); ?>):</strong>
                <ul class="mb-0 mt-1">
                    <?php foreach ($ttConflicts as $c): ?>
                        <li><?= htmlspecialchars($c); ?></li>
                    <?php endforeach; ?>
                </ul>
                <small class="text-muted">The timetable was saved — please review these conflicts.</small>
            </div>
        <?php endif; ?>

        <!-- Class Selector -->
        <form action="/admin/timetable" method="GET" class="row g-3 align-items-end mb-3">
            <div class="col-md-4">
                <label for="class_id_selector" class="form-label">Select Class to Manage</label>
                <select id="class_id_selector" name="class_id" class="form-select" onchange="this.form.submit()">
                    <?php foreach ($allClasses as $class): ?>
                        <option value="<?= $class['idClasses']; ?>" <?= ($selectedClassId == $class['idClasses']) ? 'selected' : ''; ?>>
                            <?= htmlspecialchars($class['name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        </form>

        <?php if ($selectedClass): ?>
            <div class="mb-3">
                <span class="fw-semibold">Class Teacher:</span>
                <?php if (!empty($selectedClass['class_teacher_name'])): ?>
                    <span class="badge bg-secondary fs-6"><?= htmlspecialchars($selectedClass['class_teacher_name']); ?></span>
                <?php else: ?>
                    <span class="text-muted fst-italic">Not assigned</span>
                <?php endif; ?>
            </div>
        <?php endif; ?>
        <?php if ($selectedClass && empty($classSubjects)): ?>
            <div class="alert alert-info py-2">
                <i class="fas fa-info-circle me-1"></i>
                No subjects are defined for this class. You can use custom names below, or add subjects to this class first.
            </div>
        <?php endif; ?>

<?php if ($selectedClass): ?>
    <form action="/admin/timetable/save" method="POST">
        <?= \App\Core\Csrf::field() ?>
        <input type="hidden" name="class_id" value="<?= $selectedClassId; ?>">
        <?php
            /* Derived once, above everything that reads it. Ordered by the school's week
               rather than by the raw weekdays column, so a Sunday-start week does not
               list Sunday last. */
            $classWeekdays = $classDays;
            $bySlot = [];
            foreach ($periodSlots as $ps) {
                if (!$ps['is_break']) { $bySlot[$ps['period']] = $ps; }
            }
            $breakAfter = null;
            $breakSlot  = null;
            foreach ($periodSlots as $i => $ps) {
                if ($ps['is_break'] && $i > 0) {
                    $breakAfter = $periodSlots[$i - 1]['period'];
                    $breakSlot  = $ps;
                }
            }
        ?>
        <?php if ($selectedClass): ?>
            <p class="text-muted small mb-2">
                <?php if ($periodSlots): ?>
                    Times come from this class's day —
                    <strong><?= htmlspecialchars(substr((string) $selectedClass['start_time'], 0, 5)); ?></strong>
                    to <strong><?= htmlspecialchars(substr((string) $selectedClass['end_time'], 0, 5)); ?></strong>,
                    <?= (int) $selectedClass['periods_per_day']; ?> periods<?php if ($breakAfter): ?>,
                    with a <?= (int) $selectedClass['break_minutes']; ?>-minute break after period <?= $breakAfter; ?><?php endif; ?>.
                    <a href="/admin/classes/edit/<?= (int) $selectedClassId; ?>">Change the day</a>
                <?php else: ?>
                    This class has no start or end time set, so period times are whatever was
                    entered here previously.
                    <a href="/admin/classes/edit/<?= (int) $selectedClassId; ?>">Set the class day</a>
                    to have them filled in automatically.
                <?php endif; ?>
            </p>
        <?php endif; ?>
        <div class="table-responsive">
            <table class="table table-bordered text-center align-middle" style="min-width:600px;">
                <thead class="table-dark">
                    <tr>
                        <th style="min-width:80px;">Period</th>
                        <th style="min-width:150px;">Time</th>
                        <?php foreach ($classWeekdays as $dayNum): ?>
                            <th style="min-width:210px;"><?= htmlspecialchars($weekNames[$dayNum] ?? 'Day '.$dayNum); ?></th>
                        <?php endforeach; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php $periodsPerDay = $selectedClass['periods_per_day'] ?? 0; ?>
                    <?php for ($period = 1; $period <= $periodsPerDay; $period++): ?>
                        <tr>
                            <td><strong>Period <?= $period; ?></strong></td>
                            <td>
                                <?php
                                    /* Prefer the times the class's own day implies. Fall
                                       back to whatever is stored on the slots for a class
                                       that has no start/end set yet, so nothing that
                                       already worked stops working. */
                                    $startTime = $bySlot[$period]['start'] ?? '';
                                    $endTime   = $bySlot[$period]['end']   ?? '';
                                    if ($startTime === '') {
                                        foreach ($classWeekdays as $d) {
                                            if (!empty($timetable[$d][$period]['start_time'])) { $startTime = substr($timetable[$d][$period]['start_time'], 0, 5); break; }
                                        }
                                        foreach ($classWeekdays as $d) {
                                            if (!empty($timetable[$d][$period]['end_time'])) { $endTime = substr($timetable[$d][$period]['end_time'], 0, 5); break; }
                                        }
                                    }
                                ?>
                                <?php if ($startTime !== ''): ?>
                                    <span class="fw-semibold d-block"><?= htmlspecialchars($startTime); ?></span>
                                    <span class="text-muted small">to <?= htmlspecialchars($endTime); ?></span>
                                <?php else: ?>
                                    <span class="text-muted small">Set the class day<br>to fill these in</span>
                                <?php endif; ?>
                                <input type="hidden" name="timetable_meta[<?= $period; ?>][start_time]" value="<?= htmlspecialchars($startTime); ?>">
                                <input type="hidden" name="timetable_meta[<?= $period; ?>][end_time]"   value="<?= htmlspecialchars($endTime); ?>">
                            </td>

                            <?php foreach ($classWeekdays as $dayNum): ?>
                                <?php $slot = $timetable[$dayNum][$period] ?? []; ?>
                                <?php $hasCustomSubject = empty($slot['idSubject']) && !empty($slot['subject']); ?>
                                <td>
                                    <!-- Propagated time hidden inputs -->
                                    <input type="hidden" class="start-time-period-<?= $period; ?>" name="timetable[<?= $dayNum; ?>][<?= $period; ?>][start_time]" value="<?= htmlspecialchars($slot['start_time'] ?? $startTime); ?>">
                                    <input type="hidden" class="end-time-period-<?= $period; ?>"   name="timetable[<?= $dayNum; ?>][<?= $period; ?>][end_time]"   value="<?= htmlspecialchars($slot['end_time'] ?? $endTime); ?>">

                                    <!-- Subject dropdown -->
                                    <select name="timetable[<?= $dayNum; ?>][<?= $period; ?>][idSubject]"
                                            class="form-select form-select-sm mb-1 subject-select"
                                            data-period="<?= $period; ?>" data-day="<?= $dayNum; ?>">
                                        <option value="">-- Subject --</option>
                                        <?php foreach ($classSubjects as $sub): ?>
                                            <option value="<?= $sub['idSubject']; ?>"
                                                data-teacher="<?= (int) ($sub['idStaff'] ?? 0); ?>"
                                                <?= ($slot['idSubject'] ?? null) == $sub['idSubject'] ? 'selected' : ''; ?>>
                                                <?= htmlspecialchars($sub['name']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                        <option value="custom" <?= $hasCustomSubject ? 'selected' : ''; ?>>&#9998; Custom</option>
                                    </select>

                                    <!-- Custom subject text (visible only when "Custom" is selected) -->
                                    <input type="text"
                                           name="timetable[<?= $dayNum; ?>][<?= $period; ?>][subject]"
                                           class="form-control form-control-sm mb-1 custom-subject-input"
                                           placeholder="Enter subject name..."
                                           value="<?= htmlspecialchars($slot['subject'] ?? ''); ?>"
                                           style="<?= $hasCustomSubject ? '' : 'display:none;'; ?>">

                                    <!-- Subject Teacher: any active staff member can be assigned -->  
                                    <select name="timetable[<?= $dayNum; ?>][<?= $period; ?>][staff_id]" class="form-select form-select-sm slot-teacher">
                                        <option value="">-- Subject Teacher --</option>
                                        <?php foreach ($allActiveStaff as $teacher): ?>
                                            <option value="<?= $teacher['idStaff']; ?>"
                                                <?= ($slot['idStaff'] ?? null) == $teacher['idStaff'] ? 'selected' : ''; ?>>
                                                <?= htmlspecialchars($teacher['name']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </td>
                            <?php endforeach; ?>
                            </tr>
                            <?php if ($breakAfter === $period && $breakSlot): ?>
                                <!-- The break, shown in the grid so the day reads as the
                                     day it actually is. Nothing is scheduled against it. -->
                                <tr class="table-warning">
                                    <td><strong>Break</strong></td>
                                    <td>
                                        <span class="fw-semibold d-block"><?= htmlspecialchars($breakSlot['start']); ?></span>
                                        <span class="text-muted small">to <?= htmlspecialchars($breakSlot['end']); ?></span>
                                    </td>
                                    <td colspan="<?= max(1, count($classWeekdays)); ?>" class="text-muted small">
                                        No lessons scheduled
                                    </td>
                                </tr>
                            <?php endif; ?>
                        <?php endfor; ?>
                </tbody>
            </table>
        </div>
        <div class="text-end mt-4">
            <button type="submit" class="btn btn-primary btn-lg">
                <i class="fas fa-save me-1"></i>Save Timetable
            </button>
        </div>
    </form>
<?php endif; ?>

<script>
    // Sync the shared start/end time inputs across every slot in the same row
    document.querySelectorAll('.time-input').forEach(function(input) {
        input.addEventListener('change', function() {
            const period = this.dataset.period;
            const type   = this.dataset.type;
            document.querySelectorAll('.' + type + '-time-period-' + period).forEach(function(h) {
                h.value = input.value;
            });
        });
    });

    // Show/hide the custom subject text input based on dropdown selection
    document.querySelectorAll('.subject-select').forEach(function(select) {
        select.addEventListener('change', function() {
            const td          = this.closest('td');
            const customInput = td.querySelector('.custom-subject-input');
            if (this.value === 'custom') {
                customInput.style.display = '';
                customInput.focus();
            } else {
                customInput.style.display = 'none';
                customInput.value = '';
            }
        });
    });
</script>
<script>
(function () {
  /* Choosing a subject fills in the teacher who usually takes it — set once per class on
     the Subjects screen — so a full week is a subject per cell rather than two.
     It only fills a cell that is still empty: an override put in for cover is not undone
     by re-picking the same subject. */
  document.querySelectorAll('.subject-select').forEach(function (select) {
    select.addEventListener('change', function () {
      var cell = select.closest('td');
      if (!cell) return;
      var teacher = cell.querySelector('.slot-teacher');
      if (!teacher || teacher.value) return;

      var opt = select.options[select.selectedIndex];
      var id  = opt && opt.dataset ? opt.dataset.teacher : '';
      if (id && id !== '0') teacher.value = id;
    });
  });
})();
</script>
