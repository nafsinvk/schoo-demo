<?php /** School week settings. */ ?>
<div class="container-fluid px-0">
  <div class="d-flex justify-content-between align-items-center mb-4">
    <div>
      <h4 class="mb-1">School week</h4>
      <p class="text-muted mb-0">
        Which days are the weekend. This decides where a register is expected, which
        week patterns a class is offered, and which days are greyed out on the teacher
        attendance calendar.
      </p>
    </div>
  </div>

  <?php if ($msg = \App\Core\Session::flash('message')): ?>
    <div class="alert alert-success"><?= htmlspecialchars($msg) ?></div>
  <?php endif; ?>
  <?php if ($err = \App\Core\Session::flash('error')): ?>
    <div class="alert alert-danger"><?= htmlspecialchars($err) ?></div>
  <?php endif; ?>

  <div class="card">
    <div class="card-body">
      <form method="POST" action="/admin/settings/schedule">
        <?= \App\Core\Csrf::field() ?>

        <label class="form-label">Weekend</label>

        <!-- The three or four answers that cover almost every school, as one click each.
             The individual days stay below for anything unusual. -->
        <div class="mb-3">
          <?php foreach ($presets as $key => $preset): ?>
            <button type="button"
                    class="btn btn-sm me-2 mb-2 <?= $weekendPreset === $key ? 'btn-primary' : 'btn-outline-secondary'; ?> weekend-preset"
                    data-days="<?= implode(',', $preset['days']); ?>"
                    title="<?= htmlspecialchars($preset['note']); ?>">
              <?= htmlspecialchars($preset['label']); ?>
            </button>
          <?php endforeach; ?>
        </div>

        <div class="mb-3" id="weekend-boxes">
          <?php foreach ($week as $num => $name): ?>
            <div class="form-check form-check-inline">
              <input class="form-check-input weekend-box" type="checkbox"
                     name="weekend_days[]" value="<?= $num; ?>" id="wk-<?= $num; ?>"
                     <?= in_array($num, $weekendDays, true) ? 'checked' : ''; ?>>
              <label class="form-check-label" for="wk-<?= $num; ?>"><?= $name; ?></label>
            </div>
          <?php endforeach; ?>
        </div>

        <div class="alert alert-light border">
          <strong>Teaching days:</strong>
          <span id="teaching-preview"><?= htmlspecialchars($describe); ?></span>
        </div>

        <button type="submit" class="btn btn-primary">Save school week</button>
      </form>
    </div>
  </div>

  <p class="text-muted small mt-3 mb-0">
    Changing this does not move any register that has already been taken. It changes what
    the system expects from here on.
  </p>
</div>

<script>
(function () {
  /* An ordered list of [dayNumber, name], NOT an object.
     json_encode of a PHP array keyed 7,1,2,3,4,5,6 produces a JSON object, and JavaScript
     re-orders integer-like object keys numerically — so Sunday-first silently became
     Monday-first and the preview disagreed with the server it was previewing. */
  const WEEK_ORDER = <?= json_encode(
      array_map(static fn($n, $l) => [$n, $l], array_keys($week), $week),
      JSON_UNESCAPED_UNICODE) ?>;
  const boxes = () => [...document.querySelectorAll('.weekend-box')];

  /* Mirrors ClassScheduleService::describeDays — a range when the teaching days run
     consecutively, a list when they do not. A Thursday/Friday weekend leaves a gap, and
     calling that "Sunday to Saturday" would be wrong in a way nobody notices until a
     register fails to appear. */
  function describe(days) {
    const order = WEEK_ORDER.map(([n]) => n);
    const pos = days.map(d => order.indexOf(d)).filter(i => i >= 0).sort((a, b) => a - b);
    if (!pos.length) return 'None — the school would never open.';
    const names = pos.map(p => WEEK_ORDER[p][1]);
    const consecutive = pos.every((p, i) => i === 0 || p === pos[i - 1] + 1);
    if (consecutive && names.length > 2) return `${names[0]} to ${names[names.length - 1]}`;
    const last = names.pop();
    return names.length ? `${names.join(', ')} and ${last}` : last;
  }

  function refresh() {
    const weekend = boxes().filter(b => b.checked).map(b => +b.value);
    const teaching = WEEK_ORDER.map(([n]) => n).filter(d => !weekend.includes(d));
    document.getElementById('teaching-preview').textContent = describe(teaching);

    document.querySelectorAll('.weekend-preset').forEach(btn => {
      const days = btn.dataset.days.split(',').map(Number).sort();
      const same = days.length === weekend.length &&
                   days.every((d, i) => d === [...weekend].sort()[i]);
      btn.classList.toggle('btn-primary', same);
      btn.classList.toggle('btn-outline-secondary', !same);
    });
  }

  document.querySelectorAll('.weekend-preset').forEach(btn => {
    btn.addEventListener('click', () => {
      const days = btn.dataset.days.split(',').map(Number);
      boxes().forEach(b => { b.checked = days.includes(+b.value); });
      refresh();
    });
  });
  boxes().forEach(b => b.addEventListener('change', refresh));
  refresh();
})();
</script>
