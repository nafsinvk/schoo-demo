<?php
/**
 * The attendance sheet. Title and the way back live in the shared app bar —
 * see app/Views/layouts/teacher_layout.php.
 */
$appBar = [
    'title'    => 'Attendance',
    'subtitle' => $class['name'] ?? null,
    'back'     => '/teacher/dashboard',
    'actions'  => [
        ['label' => 'Class roster',       'href' => '/teacher/class/' . $classId,                 'icon' => 'fa-users'],
        ['label' => 'Attendance records', 'href' => '/teacher/attendance-view/' . $classId,       'icon' => 'fa-calendar-check'],
    ],
];
?>
<div class="attendance-page">
    <div class="tp-page">
        <!--
            One date strip. There used to be a "Select Date" card and, right underneath it,
            a banner repeating the same date in words — together roughly a third of the
            first screen, before a single student appeared. Previous/next arrows are the
            common case (yesterday's sheet); the picker handles the rest.
        -->
        <?php
            $prevDate = date('Y-m-d', strtotime($currentDate . ' -1 day'));
            $nextDate = date('Y-m-d', strtotime($currentDate . ' +1 day'));
            $isToday  = $currentDate === date('Y-m-d');
        ?>
        <?php
            // Same component as the roster: marking a register is when a teacher
            // notices somebody has stopped coming.
            \App\Core\View::renderComponent('followup_panel', [
                'followups' => $followups ?? [],
                'students'  => $attendanceData ?? [],
                'classId'   => $classId,
            ]);
        ?>

        <div class="date-strip mb-3">
            <a class="date-step" href="/teacher/attendance/<?= $classId; ?>?date=<?= $prevDate; ?>"
               aria-label="Previous day"><i class="fas fa-chevron-left"></i></a>

            <label class="date-strip-label" for="attendanceDate">
                <span class="date-strip-main"><?= date('D, j M Y', strtotime($currentDate)); ?></span>
                <span class="date-strip-sub"><?= $isToday ? 'Today' : 'Tap to change'; ?></span>
                <!-- Overlays the label so the whole strip opens the native date picker. -->
                <form action="/teacher/attendance/<?= $classId; ?>" method="GET">
                    <input type="date" id="attendanceDate" name="date"
                           value="<?= htmlspecialchars($currentDate); ?>" onchange="this.form.submit()">
                </form>
            </label>

            <a class="date-step <?= $isToday ? 'is-disabled' : ''; ?>"
               href="<?= $isToday ? '#' : '/teacher/attendance/' . $classId . '?date=' . $nextDate; ?>"
               aria-label="Next day"><i class="fas fa-chevron-right"></i></a>
        </div>

        <form action="/teacher/attendance/save" method="POST" id="attendanceForm">
        <?= \App\Core\Csrf::field() ?>
            <input type="hidden" name="class_id" value="<?= $classId; ?>">
            <input type="hidden" name="date" value="<?= htmlspecialchars($currentDate); ?>">

            <?php if (empty($attendanceData)): ?>
                <div class="text-center text-muted py-5">
                    <i class="fas fa-users-slash fa-4x mb-3 d-block opacity-50"></i>
                    <p class="fs-5">No students in this class.</p>
                </div>
            <?php else: ?>
                <?php if (!empty($alreadyMarked)): ?>
                    <div class="alert alert-info d-flex align-items-center gap-2">
                        <i class="fas fa-circle-check"></i>
                        <div>
                            <strong>Already taken for this date</strong>
                            <?= !empty($markedAt) ? ' at ' . htmlspecialchars(date('g:i a', strtotime($markedAt))) : ''; ?>
                            &mdash; <?= (int)$alreadyMarked; ?> student<?= (int)$alreadyMarked === 1 ? '' : 's'; ?> marked.
                            <div class="small">Saving again replaces what is already recorded.</div>
                        </div>
                    </div>
                <?php endif; ?>

                <!-- A class of 78 is a long scroll on a phone. Search and the two bulk
                     actions share one row: they are used together, in that order, and the
                     "Quick Actions:" label they used to sit under said nothing. -->
                <div class="sheet-tools mb-3">
                    <input type="search" class="form-control" id="attendanceFilter"
                           placeholder="Find a student…" autocomplete="off">
                    <button type="button" class="bulk-btn bulk-present" onclick="markAllAs('present')"
                            aria-label="Mark all present"><i class="fas fa-check"></i></button>
                    <button type="button" class="bulk-btn bulk-absent" onclick="markAllAs('absent')"
                            aria-label="Mark all absent"><i class="fas fa-xmark"></i></button>
                </div>
                <div class="form-text mb-3" id="attendanceFilterCount"></div>

                <!-- Unified Attendance List -->
                <div class="attendance-list">
                    <?php foreach ($attendanceData as $index => $student): ?>
                        <div class="attendance-row" data-student-id="<?= $student['idStudent']; ?>"
                             data-search="<?= htmlspecialchars(strtolower(($student['name'] ?? '') . ' ' . ($student['gRNumber'] ?? ''))); ?>">
                            <!-- Desktop View -->
                            <div class="desktop-row d-none d-lg-flex">
                                <div class="student-info-cell">
                                    <strong><?= htmlspecialchars($student['name']); ?></strong>
                                </div>
                                <div class="gr-cell">
                                    <?= htmlspecialchars($student['gRNumber']); ?>
                                </div>
                                <div class="status-cell">
                                    <input class="form-check-input" type="radio" name="status[<?= $student['idStudent']; ?>]" value="present" <?= ($student['status'] ?? 'present') === 'present' ? 'checked' : ''; ?> id="present_<?= $student['idStudent']; ?>">
                                    <label for="present_<?= $student['idStudent']; ?>" class="ms-1">Present</label>
                                </div>
                                <div class="status-cell">
                                    <input class="form-check-input" type="radio" name="status[<?= $student['idStudent']; ?>]" value="absent" <?= ($student['status'] ?? '') === 'absent' ? 'checked' : ''; ?> id="absent_<?= $student['idStudent']; ?>">
                                    <label for="absent_<?= $student['idStudent']; ?>" class="ms-1">Absent</label>
                                </div>
                                <div class="status-cell">
                                    <input class="form-check-input" type="radio" name="status[<?= $student['idStudent']; ?>]" value="late" <?= ($student['status'] ?? '') === 'late' ? 'checked' : ''; ?> id="late_<?= $student['idStudent']; ?>">
                                    <label for="late_<?= $student['idStudent']; ?>" class="ms-1">Late</label>
                                </div>
                                <div class="remarks-cell">
                                    <input type="text" class="form-control form-control-sm" name="remarks[<?= $student['idStudent']; ?>]" value="<?= htmlspecialchars($student['remarks'] ?? ''); ?>" placeholder="Optional notes...">
                                </div>
                            </div>

                            <!-- Mobile View -->
                            <div class="mobile-row d-lg-none">
                                <div class="student-card-header">
                                    <div class="student-info">
                                        <div class="student-number">#<?= $index + 1; ?></div>
                                        <div class="student-details">
                                            <div class="student-name">
                                                <i class="fas fa-user me-2"></i>
                                                <strong><?= htmlspecialchars($student['name']); ?></strong>
                                            </div>
                                            <div class="student-gr">
                                                <i class="fas fa-id-card me-1"></i>
                                                GR: <?= htmlspecialchars($student['gRNumber']); ?>
                                            </div>
                                            <?php $fu = ($followups ?? [])[(int)$student['idStudent']] ?? null; ?>
                                            <?php if ($fu): ?>
                                                <?php // Marking the register is the moment this matters most. ?>
                                                <div class="mt-1">
                                                    <button type="button" class="badge bg-warning text-dark border-0 followup-open"
                                                            data-bs-toggle="modal" data-bs-target="#followupModal<?= (int)$student['idStudent']; ?>">
                                                        <i class="fas fa-user-clock me-1"></i>Missed <?= (int)$fu['streak']; ?> in a row —
                                                        <span class="text-decoration-underline">log follow-up</span>
                                                    </button>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                                
                                <div class="student-card-body">
                                    <!-- Status Selection -->
                                    <div class="attendance-status-buttons">
                                        <label class="status-button status-present <?= ($student['status'] ?? 'present') === 'present' ? 'active' : ''; ?>" for="present_<?= $student['idStudent']; ?>">
                                            <i class="fas fa-check-circle"></i>
                                            <span>Present</span>
                                        </label>
                                        <label class="status-button status-absent <?= ($student['status'] ?? '') === 'absent' ? 'active' : ''; ?>" for="absent_<?= $student['idStudent']; ?>">
                                            <i class="fas fa-times-circle"></i>
                                            <span>Absent</span>
                                        </label>
                                        <label class="status-button status-late <?= ($student['status'] ?? '') === 'late' ? 'active' : ''; ?>" for="late_<?= $student['idStudent']; ?>">
                                            <i class="fas fa-clock"></i>
                                            <span>Late</span>
                                        </label>
                                    </div>

                                    <!-- Remarks -->
                                    <div class="attendance-remarks">
                                        <label class="form-label">
                                            <i class="fas fa-comment-dots me-1"></i>Remarks (Optional)
                                        </label>
                                        <input type="text" class="form-control" name="remarks[<?= $student['idStudent']; ?>]" value="<?= htmlspecialchars($student['remarks'] ?? ''); ?>" placeholder="Add notes...">
                                    </div>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>

                <!-- Summary Stats -->
                <div class="attendance-summary mb-4">
                    <div class="summary-item">
                        <i class="fas fa-users"></i>
                        <span>Total: <strong id="totalCount"><?= count($attendanceData); ?></strong></span>
                    </div>
                    <div class="summary-item text-success">
                        <i class="fas fa-check-circle"></i>
                        <span>Present: <strong id="presentCount">0</strong></span>
                    </div>
                    <div class="summary-item text-danger">
                        <i class="fas fa-times-circle"></i>
                        <span>Absent: <strong id="absentCount">0</strong></span>
                    </div>
                    <div class="summary-item text-warning">
                        <i class="fas fa-clock"></i>
                        <span>Late: <strong id="lateCount">0</strong></span>
                    </div>
                </div>

                <!-- Save Button -->
                <div class="attendance-save-section">
                    <button type="submit" class="btn btn-primary btn-lg attendance-save-btn">
                        <i class="fas fa-save me-2"></i>Save Attendance
                    </button>
                </div>
            <?php endif; ?>
        </form>
    </div>

<script>
// Update summary counts
function updateSummary() {
    const present = document.querySelectorAll('input[type="radio"][name^="status["][value="present"]:checked').length;
    const absent = document.querySelectorAll('input[type="radio"][name^="status["][value="absent"]:checked').length;
    const late = document.querySelectorAll('input[type="radio"][name^="status["][value="late"]:checked').length;
    
    document.getElementById('presentCount').textContent = present;
    document.getElementById('absentCount').textContent = absent;
    document.getElementById('lateCount').textContent = late;
}

// Quick mark all function
function markAllAs(status) {
    var allStatusRadios = document.querySelectorAll('input[type="radio"][name^="status["][value="' + status + '"]');
    
    allStatusRadios.forEach(function(radio) {
        radio.checked = true;
    });

    // Update all mobile buttons to reflect the bulk change
    document.querySelectorAll('.mobile-row .attendance-status-buttons').forEach(function(group) {
        group.querySelectorAll('.status-button').forEach(function(btn) {
            btn.classList.remove('active');
        });
        var activeBtn = group.querySelector('.status-button.status-' + status);
        if (activeBtn) activeBtn.classList.add('active');
    });

    updateSummary();
}

// Handle status changes and mobile UI updates
document.addEventListener('DOMContentLoaded', function() {
    // Update summary on load
    updateSummary();
    
    // Listen for all radio changes (desktop)
    document.querySelectorAll('input[type="radio"][name^="status["]').forEach(function(radio) {
        radio.addEventListener('change', function() {
            updateSummary();
            
            // Update mobile button appearance based on the checked radio
            var row = this.closest('.attendance-row');
            if (row) {
                var mobileStatusButtons = row.querySelector('.mobile-row .attendance-status-buttons');
                if (mobileStatusButtons) {
                    mobileStatusButtons.querySelectorAll('.status-button').forEach(function(btn) {
                        btn.classList.remove('active');
                    });
                    var activeBtn = mobileStatusButtons.querySelector('.status-button.status-' + this.value);
                    if (activeBtn) {
                        activeBtn.classList.add('active');
                    }
                }
            }
        });
    });

    // Direct click handlers on mobile status buttons
    // Needed because <label for="..."> targeting a radio inside display:none
    // does not work reliably on mobile browsers (especially iOS Safari)
    document.querySelectorAll('.mobile-row .status-button').forEach(function(btn) {
        btn.addEventListener('click', function(e) {
            e.preventDefault();

            var row = this.closest('.attendance-row');
            if (!row) return;

            // Determine which status was tapped
            var status = 'present';
            if (this.classList.contains('status-absent')) status = 'absent';
            else if (this.classList.contains('status-late')) status = 'late';

            // Check the corresponding radio in the desktop row
            var radio = row.querySelector('input[type="radio"][value="' + status + '"]');
            if (radio) {
                radio.checked = true;
            }

            // Update active class on all mobile buttons in this row
            var buttons = row.querySelectorAll('.mobile-row .status-button');
            buttons.forEach(function(b) { b.classList.remove('active'); });
            this.classList.add('active');

            updateSummary();
        });
    });
});

// Filters rows in place — no reload, which matters on a classroom connection.
(function () {
    var box = document.getElementById('attendanceFilter');
    if (!box) return;
    var rows = [].slice.call(document.querySelectorAll('.attendance-row'));
    var out = document.getElementById('attendanceFilterCount');
    box.addEventListener('input', function () {
        var q = box.value.trim().toLowerCase(), shown = 0;
        rows.forEach(function (r) {
            var hit = q === '' || (r.dataset.search || '').indexOf(q) !== -1;
            r.classList.toggle('d-none', !hit);
            if (hit) shown++;
        });
        out.textContent = q === '' ? '' : shown + ' of ' + rows.length + ' shown';
    });
})();
</script>
</div> <!-- .attendance-page -->