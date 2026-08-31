<?php
/**
 * Students who have missed several classes in a row and whom nobody has followed up.
 *
 * Rendered on the class roster and on the attendance sheet, so a teacher meets it
 * wherever they are working rather than only in one place.
 *
 *   View::renderComponent('followup_panel', [
 *       'followups' => $followups,   // keyed by student id, from AttendanceFollowupService
 *       'students'  => $students,    // any list carrying idStudent + student_name
 *       'classId'   => $classId,
 *   ]);
 *
 * Renders nothing when there is nothing to chase.
 *
 * @var array $followups, $students
 * @var int $classId
 */
$followups = $followups ?? [];
if (!$followups) {
    return;
}

// The service carries the name on each row. The host page's roster is used only as a
// fallback: on the attendance sheet it holds currently-enrolled students only, so a
// flagged student whose enrolment has ended would otherwise have no name.
$followupNames = [];
foreach (($students ?? []) as $s_) {
    $sid = (int)($s_['idStudent'] ?? 0);
    if ($sid) {
        $followupNames[$sid] = $s_['student_name'] ?? ($s_['name'] ?? 'Student');
    }
}
foreach ($followups as $sid => $row) {
    if (!empty($row['student_name'])) {
        $followupNames[(int)$sid] = $row['student_name'];
    }
}

// The collapse target must be unique: the roster and the attendance sheet can both be
// open in a browser's back/forward cache, and duplicate ids break both toggles.
$panelId = 'followupList' . (int)$classId;
?>
<!--
    Self-contained on purpose. The shared .card-header in css/teacher-mobile.css forces a
    dark gradient and color:#fff, so building this from .card + a Bootstrap tint utility
    changed the background and left white text on pale yellow.
-->
<section class="followup-panel mb-3">
    <button class="followup-head" type="button" data-bs-toggle="collapse"
            data-bs-target="#<?= $panelId ?>" aria-expanded="true" aria-controls="<?= $panelId ?>">
        <span class="followup-head-icon"><i class="fas fa-user-clock"></i></span>
        <span class="followup-head-text">
            <span class="followup-head-title">Needs following up</span>
            <span class="followup-head-sub">
                <?= count($followups); ?> student<?= count($followups) === 1 ? '' : 's'; ?>
                absent several classes in a row
            </span>
        </span>
        <span class="followup-count"><?= count($followups); ?></span>
        <i class="fas fa-chevron-up followup-chevron"></i>
    </button>

    <div class="collapse show" id="<?= $panelId ?>">
        <ul class="followup-items">
            <?php foreach ($followups as $sid => $fuRow): ?>
                <li>
                    <button type="button" class="followup-item"
                            data-bs-toggle="modal" data-bs-target="#followupModal<?= (int)$sid; ?>">
                        <span class="followup-item-body">
                            <span class="followup-item-name">
                                <?= htmlspecialchars($followupNames[(int)$sid] ?? ('Student #' . $sid)); ?>
                            </span>
                            <span class="followup-item-meta">
                                <span class="followup-streak"><?= (int)$fuRow['streak']; ?> missed</span>
                                <?= htmlspecialchars(date('j M', strtotime($fuRow['first_absent_date']))); ?>
                                &ndash; <?= htmlspecialchars(date('j M', strtotime($fuRow['last_absent_date']))); ?>
                            </span>
                        </span>
                        <span class="followup-item-cta"><i class="fas fa-pen"></i><span>Log</span></span>
                    </button>
                </li>
            <?php endforeach; ?>
        </ul>
        <p class="followup-note">
            Write what you did &mdash; a call, a word at the gate. The badge clears once you
            have, and the office can see the note.
        </p>
    </div>
</section>

<?php // One dialog per student, outside any collapsed row so every entry point can open it. ?>
<?php foreach ($followups as $sid => $fuRow): ?>
    <div class="modal fade" id="followupModal<?= (int)$sid; ?>" tabindex="-1" aria-hidden="true">
      <div class="modal-dialog modal-dialog-centered">
        <form class="modal-content" method="POST"
              action="/teacher/class/<?= (int)$classId; ?>/student/<?= (int)$sid; ?>/followup">
          <?= \App\Core\Csrf::field() ?>
          <div class="modal-header">
            <h5 class="modal-title">
                <i class="fas fa-user-clock me-2"></i><?= htmlspecialchars($followupNames[(int)$sid] ?? 'Student'); ?>
            </h5>
            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
          </div>
          <div class="modal-body">
            <p class="small text-muted">
                Absent for <strong><?= (int)$fuRow['streak']; ?></strong> classes in a row,
                <?= htmlspecialchars(date('j M Y', strtotime($fuRow['first_absent_date']))); ?>
                to <?= htmlspecialchars(date('j M Y', strtotime($fuRow['last_absent_date']))); ?>.
            </p>
            <label for="fuComment<?= (int)$sid; ?>" class="form-label fw-semibold">What did you do?</label>
            <textarea class="form-control" id="fuComment<?= (int)$sid; ?>" name="comment"
                      rows="4" required autocomplete="off"
                      placeholder="e.g. Called the mother — he has been unwell and returns next week."></textarea>
            <div class="form-text">This is what the office will see against this student.</div>
          </div>
          <div class="modal-footer">
            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
            <button type="submit" class="btn btn-warning">
                <i class="fas fa-check me-1"></i>Save and clear badge
            </button>
          </div>
        </form>
      </div>
    </div>
<?php endforeach; ?>
