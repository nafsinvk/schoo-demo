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
                <?php
                    /* Grade and division are the structured fields; the name is derived
                       from them. It stays editable for the classes that sit outside the
                       grade system — a "Reception", a "CRE" — which would otherwise have
                       no way to be named at all. */
                    $hasGrade = ($class['grade_level'] ?? null) !== null;
                ?>
                <div class="col-md-2 mb-3">
                    <label for="grade_level" class="form-label">Grade</label>
                    <input type="number" class="form-control" id="grade_level" name="grade_level"
                           min="1" max="15" placeholder="7"
                           value="<?= htmlspecialchars((string) ($class['grade_level'] ?? '')); ?>">
                </div>
                <div class="col-md-2 mb-3">
                    <label for="division" class="form-label">Division</label>
                    <input type="text" class="form-control text-uppercase" id="division" name="division"
                           maxlength="2" placeholder="A"
                           value="<?= htmlspecialchars((string) ($class['division'] ?? '')); ?>">
                </div>
                <div class="col-md-4 mb-3">
                    <label for="name" class="form-label">Class name <span class="text-danger">*</span></label>
                    <input type="text" class="form-control" id="name" name="name"
                           value="<?= htmlspecialchars($class['name'] ?? ''); ?>" required>
                    <div class="form-text" id="name-hint">
                        <?= $hasGrade ? 'Set from the grade and division.' : 'Add a grade to have this filled in.'; ?>
                    </div>
                    <div class="invalid-feedback">Class name is required.</div>
                </div>
                <?php if (($streamCount ?? 0) > 1): ?>
                    <?php /* Only asked when the school actually runs more than one. */ ?>
                    <div class="col-md-4 mb-3">
                        <label for="idStream" class="form-label">Stream</label>
                        <select class="form-select" id="idStream" name="idStream">
                            <?php foreach (($streams ?? []) as $st): ?>
                                <option value="<?= (int) $st['idStream']; ?>"
                                    data-short="<?= htmlspecialchars((string) $st['short_name']); ?>"
                                    <?= (int) ($class['idStream'] ?? 0) === (int) $st['idStream'] ? 'selected' : ''; ?>>
                                    <?= htmlspecialchars($st['name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                <?php elseif (!empty($streams)): ?>
                    <input type="hidden" name="idStream" value="<?= (int) $streams[0]['idStream']; ?>">
                <?php endif; ?>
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

            <?php
                /* The week a class runs is offered as patterns first, and those patterns
                   come from the school's configured weekend — see /admin/settings/schedule.
                   A new class defaults to the full teaching week. */
                $weekPresets  = \App\Services\ClassScheduleService::presets();
                $weekNames    = \App\Services\ClassScheduleService::WEEK;
                $defaultDays  = implode(',', \App\Services\SchoolSettings::teachingDays());
                $selectedDays = array_filter(array_map('intval',
                    explode(',', ($class['weekdays'] ?? '') ?: $defaultDays)));
                $activePreset = \App\Services\ClassScheduleService::matchPreset($selectedDays);
            ?>

            <div class="mb-4">
                <label class="form-label">Which days does this class run?</label>

                <!-- The common answer is a whole week, so it is one click. The individual
                     days stay below for a class that genuinely runs on three of them. -->
                <div class="btn-group mb-2 d-block" role="group" aria-label="Week pattern">
                    <?php foreach ($weekPresets as $key => $preset): ?>
                        <button type="button"
                                class="btn btn-sm <?= $activePreset === $key ? 'btn-primary' : 'btn-outline-secondary'; ?> week-preset"
                                data-days="<?= implode(',', $preset['days']); ?>">
                            <?= htmlspecialchars($preset['label']); ?>
                        </button>
                    <?php endforeach; ?>
                </div>

                <div id="weekday-boxes">
                    <?php foreach ($weekNames as $num => $day): ?>
                        <div class="form-check form-check-inline">
                            <input class="form-check-input weekday-box" type="checkbox" name="weekdays[]"
                                   value="<?= $num; ?>" id="day-<?= $num; ?>"
                                   <?= in_array($num, $selectedDays, true) ? 'checked' : ''; ?>>
                            <label class="form-check-label" for="day-<?= $num; ?>"><?= $day; ?></label>
                        </div>
                    <?php endforeach; ?>
                </div>
                <small class="form-text text-muted">The days a register is expected.</small>
            </div>

            <div class="row">
                <div class="col-md-3 mb-3">
                    <label for="start_time" class="form-label">Day starts</label>
                    <input type="time" class="form-control" id="start_time" name="start_time"
                           value="<?= htmlspecialchars(substr((string) ($class['start_time'] ?? '07:45'), 0, 5)); ?>">
                </div>
                <div class="col-md-3 mb-3">
                    <label for="end_time" class="form-label">Day ends</label>
                    <input type="time" class="form-control" id="end_time" name="end_time"
                           value="<?= htmlspecialchars(substr((string) ($class['end_time'] ?? '14:00'), 0, 5)); ?>">
                </div>
                <div class="col-md-3 mb-3">
                    <label for="break_after_period" class="form-label">Break after period</label>
                    <input type="number" class="form-control" id="break_after_period" name="break_after_period"
                           min="0" max="14" placeholder="No break"
                           value="<?= htmlspecialchars((string) ($class['break_after_period'] ?? '')); ?>">
                </div>
                <div class="col-md-3 mb-3">
                    <label for="break_minutes" class="form-label">Break length (min)</label>
                    <input type="number" class="form-control" id="break_minutes" name="break_minutes"
                           min="0" max="180" step="5"
                           value="<?= htmlspecialchars((string) ($class['break_minutes'] ?? 0)); ?>">
                </div>
            </div>

            <!-- Shows the admin what they have actually built before they save it. The
                 same arithmetic runs server-side in ClassScheduleService; this is the
                 preview, not the source of truth. -->
            <div class="alert alert-light border" id="schedule-preview">
                <strong class="d-block mb-2">The day this makes</strong>
                <div id="schedule-preview-body" class="small text-muted">—</div>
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
<script>
(function () {
  const $ = (id) => document.getElementById(id);
  const boxes = () => [...document.querySelectorAll('.weekday-box')];

  /* Mirrors ClassScheduleService::periods(). The server is the source of truth; this
     exists so an admin can see the day they are building before they commit to it. */
  function periods() {
    const n = parseInt($('periods_per_day').value, 10);
    const start = toMin($('start_time').value);
    const end   = toMin($('end_time').value);
    if (!n || n < 1 || start === null || end === null || end <= start) return null;

    let after = parseInt($('break_after_period').value, 10) || 0;
    let len   = parseInt($('break_minutes').value, 10) || 0;
    if (after < 1 || after >= n) { after = 0; len = 0; }

    const teaching = end - start - len;
    if (teaching < n) return null;

    const each = Math.floor(teaching / n);
    const out = [];
    let cursor = start;
    for (let p = 1; p <= n; p++) {
      const slotEnd = p === n ? end : cursor + each;
      out.push({ label: 'Period ' + p, start: cursor, end: slotEnd, isBreak: false });
      cursor = slotEnd;
      if (p === after) {
        out.push({ label: 'Break', start: cursor, end: cursor + len, isBreak: true });
        cursor += len;
      }
    }
    return out;
  }

  const toMin = (v) => {
    if (!v) return null;
    const [h, m] = v.split(':').map(Number);
    return Number.isFinite(h) ? h * 60 + (m || 0) : null;
  };
  const clock = (m) => String(Math.floor(m / 60) % 24).padStart(2, '0') + ':' + String(m % 60).padStart(2, '0');

  function refresh() {
    const rows = periods();
    const body = $('schedule-preview-body');
    if (!rows) {
      body.textContent = 'Set a start time, an end time and a number of periods to see the day.';
      return;
    }
    const mins = rows.find(r => !r.isBreak);
    body.innerHTML =
      '<div class="mb-2">' + (mins.end - mins.start) + '-minute periods</div>' +
      '<div class="d-flex flex-wrap gap-2">' +
      rows.map(r =>
        '<span class="badge ' + (r.isBreak ? 'bg-warning text-dark' : 'bg-light text-dark border') + '">' +
        r.label + ' &middot; ' + clock(r.start) + '–' + clock(r.end) + '</span>'
      ).join('') + '</div>';
  }

  document.querySelectorAll('.week-preset').forEach(btn => {
    btn.addEventListener('click', () => {
      const days = btn.dataset.days.split(',').map(Number);
      boxes().forEach(b => { b.checked = days.includes(+b.value); });
      document.querySelectorAll('.week-preset').forEach(o => {
        const same = o === btn;
        o.classList.toggle('btn-primary', same);
        o.classList.toggle('btn-outline-secondary', !same);
      });
    });
  });

  ['periods_per_day', 'start_time', 'end_time', 'break_after_period', 'break_minutes']
    .forEach(id => { const el = $(id); if (el) el.addEventListener('input', refresh); });
  refresh();
})();
</script>

<script>
(function () {
  /* The name follows the grade and division. Mirrors ClassNaming::label(), which is what
     actually writes it on save — this is the preview.

     It stops following the moment somebody types a name themselves: a class called
     "Reception" has no grade, and overwriting what they typed would make the field
     unusable for exactly the classes that need it. */
  var grade = document.getElementById('grade_level');
  var div   = document.getElementById('division');
  var name  = document.getElementById('name');
  var hint  = document.getElementById('name-hint');
  var stream = document.getElementById('idStream');
  if (!grade || !div || !name) return;

  var manual = false;
  name.addEventListener('input', function () { manual = true; refreshHint(); });

  function label() {
    var g = grade.value.trim();
    if (!g) return '';
    var prefix = '';
    if (stream) {
      var opt = stream.options[stream.selectedIndex];
      if (opt && opt.dataset.short) prefix = opt.dataset.short + ' ';
    }
    return prefix + 'Grade ' + g + div.value.trim().toUpperCase();
  }

  function refreshHint() {
    if (!hint) return;
    hint.textContent = manual ? 'Typed by hand — the grade and division no longer set it.'
      : (grade.value.trim() ? 'Set from the grade and division.' : 'Add a grade to have this filled in.');
  }

  function refresh() {
    if (manual) return;
    var l = label();
    if (l) name.value = l;
    refreshHint();
  }

  [grade, div, stream].forEach(function (el) {
    if (el) el.addEventListener('input', refresh);
    if (el) el.addEventListener('change', refresh);
  });
})();
</script>
