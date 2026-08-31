<?php
/**
 * Promote students into another class. Title and back live in the shared app bar —
 * see app/Views/layouts/teacher_layout.php.
 */
$appBar = [
    'title'    => 'Promote Students',
    'subtitle' => $class['name'] ?? 'Unknown',
    'back'     => '/teacher/class/' . (int)$classId,
];
?>
<div class="tp-page">
    <?php if (!empty($error)): ?>
      <div class="alert alert-danger"><i class="fas fa-circle-exclamation me-2"></i><?= htmlspecialchars($error); ?></div>
    <?php endif; ?>
    <?php if (!empty($message)): ?>
      <div class="alert alert-success"><i class="fas fa-circle-check me-2"></i><?= htmlspecialchars($message); ?></div>
    <?php endif; ?>

    <?php if (empty($targetClasses)): ?>
      <div class="alert alert-warning">
        <i class="fas fa-triangle-exclamation me-2"></i>
        There is no other active class on this course to promote into. Ask an administrator to
        create one, or to move these students from the admin console.
      </div>
      <a href="/teacher/class/<?= (int)$classId; ?>" class="btn btn-secondary">Back to Class</a>

    <?php elseif (empty($students)): ?>
      <p class="text-muted">There are no students on this roster to promote.</p>
      <a href="/teacher/class/<?= (int)$classId; ?>" class="btn btn-secondary">Back to Class</a>

    <?php else: ?>

      <!-- Seven lines of explanation used to fill the whole first screen ahead of every
           control. It matters the first time and never again, so it folds away. -->
      <details class="promote-help mb-3">
        <summary><i class="fas fa-circle-info me-2"></i><span>How promotion works</span></summary>
        <p class="text-muted small mt-2 mb-0">
          Choose the students to move, the class they are moving to, and the dates of their new
          term. <strong>Each student stays on the subscription they are already on</strong> &mdash;
          only the dates and the class change, so nobody's fee is altered by a promotion.
          Promoted students leave this class straight away: they drop off your attendance sheet,
          and appear on the receiving teacher's roster.
        </p>
      </details>

      <form method="POST" action="/teacher/class/promote" id="promoteForm">
        <?= \App\Core\Csrf::field() ?>
        <input type="hidden" name="source_class_id" value="<?= (int)$classId; ?>">

        <!-- Where they are going -->
        <div class="card bg-light border-0 mb-4">
          <div class="card-body">
            <div class="row g-3">
              <div class="col-12 col-lg-4">
                <label for="target_class_id" class="form-label fw-semibold">
                  <i class="fas fa-school me-1"></i>Promote to class
                </label>
                <select class="form-select" id="target_class_id" name="target_class_id" required>
                  <option value="">Choose a class&hellip;</option>
                  <?php foreach ($targetClasses as $tc): ?>
                    <option value="<?= (int)$tc['idClasses']; ?>">
                      <?= htmlspecialchars($tc['name']); ?>
                      (<?= (int)$tc['active_students']; ?> active)
                    </option>
                  <?php endforeach; ?>
                </select>
                <div class="form-text">
                  Classes on the same course<?= !empty($targetClasses[0]['course_name']) ? ': ' . htmlspecialchars($targetClasses[0]['course_name']) : ''; ?>.
                </div>
              </div>

              <div class="col-6 col-lg-3">
                <label for="start_date" class="form-label fw-semibold">Term starts</label>
                <input type="date" class="form-control" id="start_date" name="start_date"
                       value="<?= htmlspecialchars($defaultStart); ?>" required>
              </div>
              <div class="col-6 col-lg-3">
                <label for="end_date" class="form-label fw-semibold">Term ends</label>
                <input type="date" class="form-control" id="end_date" name="end_date"
                       value="<?= htmlspecialchars($defaultEnd); ?>" required>
              </div>

              <div class="col-12 col-lg-2 d-flex align-items-end">
                <div class="small text-muted">
                  <i class="fas fa-file-invoice-dollar me-1"></i>
                  Each student keeps their current subscription. See the plan per student below.
                </div>
              </div>
            </div>
          </div>
        </div>

        <!-- Who is going -->
        <h6 class="mb-2"><i class="fas fa-user-check me-2"></i>Select students</h6>
        <div class="promote-tools mb-2">
          <input type="search" class="form-control" id="studentSearch"
                 placeholder="Search name or GR&hellip;" aria-label="Search students">
          <button type="button" class="btn btn-outline-secondary" id="selectAllBtn">All</button>
          <button type="button" class="btn btn-outline-secondary" id="clearAllBtn">Clear</button>
        </div>

        <!--
            One list, not a table-plus-cards pair. Rendering both breakpoints would put two
            checkboxes named student_ids[] in the form for every student — hidden inputs
            still submit — and each selected student would be promoted twice. Each row is a
            <label> so the whole row is the tap target, not a 16px checkbox.
        -->
        <div class="promote-list mb-3" id="studentRows">
          <?php foreach ($students as $st): ?>
            <?php
              // Already moved on: promoting again would create a second subscription
              // for the same term and bill the family twice.
              $alreadyMoved = !empty($st['promoted_to_class']);
              $noPlan       = empty($st['current_plan_id']);
            ?>
            <label class="promote-row<?= $alreadyMoved ? ' is-disabled' : ''; ?>"
                   data-search="<?= htmlspecialchars(strtolower(($st['student_name'] ?? '') . ' ' . ($st['gRNumber'] ?? '') . ' ' . ($st['parent_name'] ?? ''))); ?>">
              <input class="form-check-input student-check" type="checkbox"
                     name="student_ids[]" value="<?= (int)$st['idStudent']; ?>"
                     id="st<?= (int)$st['idStudent']; ?>"
                     <?= $alreadyMoved ? 'disabled' : ''; ?>
                     aria-label="Select <?= htmlspecialchars($st['student_name'] ?? ''); ?>">

              <span class="promote-row-body">
                <span class="promote-row-top">
                  <strong class="promote-row-name"><?= htmlspecialchars($st['student_name'] ?? ''); ?></strong>
                  <?php if (!empty($st['is_active'])): ?>
                    <span class="badge bg-success">Active</span>
                  <?php elseif (!empty($st['is_terminated'])): ?>
                    <span class="badge bg-dark">Terminated</span>
                  <?php else: ?>
                    <span class="badge bg-secondary">Expired</span>
                  <?php endif; ?>
                </span>

                <span class="promote-row-sub">
                  <?= htmlspecialchars($st['gRNumber'] ?? ''); ?>
                  <?php if (!empty($st['parent_name'])): ?>
                    &middot; <?= htmlspecialchars($st['parent_name']); ?>
                  <?php endif; ?>
                </span>

                <span class="promote-row-plan<?= $noPlan ? ' text-danger' : ''; ?>">
                  <?php if (!$noPlan): ?>
                    <?= htmlspecialchars($st['last_subscription_name'] ?? ''); ?>
                    &middot; <?= htmlspecialchars(APP_CURRENCY_SYMBOL ?? ''); ?><?= number_format((float)($st['current_plan_fee'] ?? 0), 3); ?>/month
                  <?php else: ?>
                    No plan on record &mdash; cannot promote
                  <?php endif; ?>
                </span>

                <?php if ($alreadyMoved): ?>
                  <span class="promote-row-moved">
                    <i class="fas fa-arrow-right me-1"></i>Already in <?= htmlspecialchars($st['promoted_to_class']); ?>
                  </span>
                <?php endif; ?>
              </span>
            </label>
          <?php endforeach; ?>
        </div>

        <!-- Sticks to the bottom the way the attendance save bar does: with a long roster
             the confirm action would otherwise sit several screens below the selection. -->
        <div class="promote-actions">
          <span class="promote-count"><span id="selectedCount">0</span> of <?= count($students); ?> selected</span>
          <button type="submit" class="btn btn-primary" id="promoteBtn" disabled>
            <i class="fas fa-arrow-trend-up me-2"></i>Promote selected
          </button>
        </div>
      </form>

    <?php endif; ?>
</div>

<script>
(function () {
    var form     = document.getElementById('promoteForm');
    if (!form) { return; }

    var search   = document.getElementById('studentSearch');
    var rows     = Array.prototype.slice.call(document.querySelectorAll('#studentRows .promote-row'));
    var checks   = Array.prototype.slice.call(document.querySelectorAll('.student-check'));
    var counter  = document.getElementById('selectedCount');
    var btn      = document.getElementById('promoteBtn');

    function visibleRows() {
        return rows.filter(function (r) { return r.style.display !== 'none'; });
    }

    // Students already moved on have a disabled checkbox; never count or select them.
    checks = checks.filter(function (c) { return !c.disabled; });

    function refresh() {
        var n = checks.filter(function (c) { return c.checked; }).length;
        counter.textContent = n;
        btn.disabled = (n === 0);
    }

    search.addEventListener('input', function () {
        var q = search.value.trim().toLowerCase();
        rows.forEach(function (r) {
            r.style.display = (q === '' || r.dataset.search.indexOf(q) !== -1) ? '' : 'none';
        });
    });

    document.getElementById('selectAllBtn').addEventListener('click', function () {
        visibleRows().forEach(function (r) {
            var c = r.querySelector('.student-check');
            if (c && !c.disabled) { c.checked = true; }
        });
        refresh();
    });

    document.getElementById('clearAllBtn').addEventListener('click', function () {
        checks.forEach(function (c) { c.checked = false; });
        refresh();
    });

    checks.forEach(function (c) { c.addEventListener('change', refresh); });

    form.addEventListener('submit', function (e) {
        var n      = checks.filter(function (c) { return c.checked; }).length;
        var target = document.getElementById('target_class_id');
        var name   = target.options[target.selectedIndex] ? target.options[target.selectedIndex].text.trim() : '';

        if (!window.confirm(
            'Promote ' + n + ' student' + (n === 1 ? '' : 's') + ' to ' + name + '?\n\n' +
            'They leave this class immediately and start a new term on their existing ' +
            'subscription. Their fee does not change.'
        )) {
            e.preventDefault();
        }
    });

    refresh();
})();
</script>
