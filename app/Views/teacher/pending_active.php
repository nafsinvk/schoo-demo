<?php
/**
 * Pending fees for one class. Title, class name and the way back all live in the
 * shared app bar now — see app/Views/layouts/teacher_layout.php.
 */
$appBar = [
    'title'    => 'Pending Fees',
    'subtitle' => $class['name'] ?? 'Unknown',
    'back'     => '/teacher/class/' . $classId
        . (empty($isDefaultRange)
            ? '?start_date=' . urlencode($rangeStart ?? '') . '&end_date=' . urlencode($rangeEnd ?? '')
            : ''),
];
?>
<div class="tp-page">
    <?php if (!empty($rangeStart) && !empty($rangeEnd)): ?>
      <p class="small text-muted pending-range-note">
        <i class="fas fa-calendar-day me-1"></i><?= htmlspecialchars(date('j M Y', strtotime($rangeStart))); ?>
        &ndash; <?= htmlspecialchars(date('j M Y', strtotime($rangeEnd))); ?>.
        Students who have left are included, because they can still owe fees.
      </p>
    <?php endif; ?>
    <?php if (empty($rows)): ?>
      <div class="text-center text-muted py-5">
        <i class="fas fa-check-circle fa-4x mb-3 d-block opacity-50 text-success"></i>
        <p class="fs-5">No students with pending subscription fees.</p>
        <p class="text-muted">Everyone in this date range is up to date.</p>
      </div>
    <?php else: ?>
      <?php
        $totalStudents = count($rows);
        $totalMonths = 0;
        $totalFees = 0.0;
        foreach ($rows as $rr) {
            $totalMonths += intval($rr['pending_months_count'] ?? 0);
            $totalFees += floatval($rr['pending_fee_total'] ?? 0);
        }
      ?>
      
      <!-- Summary Cards -->
      <div class="pending-summary-grid mb-4">
        <div class="summary-card">
          <div class="summary-icon bg-primary">
            <i class="fas fa-users"></i>
          </div>
          <div class="summary-content">
            <div class="summary-label">Students with Pending</div>
            <div class="summary-value"><?= $totalStudents; ?></div>
          </div>
        </div>
        <div class="summary-card">
          <div class="summary-icon bg-warning">
            <i class="fas fa-calendar-times"></i>
          </div>
          <div class="summary-content">
            <div class="summary-label">Total Pending Months</div>
            <div class="summary-value"><?= $totalMonths; ?></div>
          </div>
        </div>
        <div class="summary-card">
          <div class="summary-icon bg-danger">
            <i class="fas fa-money-bill-wave"></i>
          </div>
          <div class="summary-content">
            <div class="summary-label">Total Amount Due</div>
            <div class="summary-value"><?= htmlspecialchars(APP_CURRENCY_SYMBOL ?? '') . number_format($totalFees, 3); ?></div>
          </div>
        </div>
      </div>

      <!-- Desktop Table View -->
      <div class="pending-table-view d-none d-lg-block">
        <table class="table table-bordered">
          <thead class="table-dark">
            <tr>
              <th><i class="fas fa-user me-2"></i>Student</th>
              <th><i class="fas fa-id-card me-2"></i>GR</th>
              <th><i class="fas fa-user-tie me-2"></i>Parent</th>
              <th><i class="fas fa-phone me-2"></i>Contact</th>
              <th><i class="fas fa-calendar-times me-2"></i>Pending Months</th>
              <th class="text-end"><i class="fas fa-money-bill-wave me-2"></i>Amount Due</th>
              <th class="text-center"><i class="fas fa-comment me-2"></i>Action</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($rows as $r): ?>
              <?php
                // The reminder goes through /remind so the intent is logged and the
                // amount quoted to the parent is built in one place. See FeeReminderService.
                $phone = preg_replace('/\D/', '', $r['parent_phone'] ?? '');
                $wa = strlen($phone) >= 8
                    ? '/teacher/class/' . (int)$classId . '/student/' . (int)$r['idStudent'] . '/remind'
                    : null;
                $monthsCount = intval($r['pending_months_count'] ?? 0);
                $rowClass = '';
                if ($monthsCount > 5) { $rowClass = 'table-danger'; }
                elseif ($monthsCount > 2) { $rowClass = 'table-warning'; }
                
                // Badge color based on months
                $badgeClass = 'bg-secondary';
                if ($monthsCount > 5) {
                    $badgeClass = 'bg-danger';
                } elseif ($monthsCount > 2) {
                    $badgeClass = 'bg-warning text-dark';
                }
              ?>
              <tr class="<?= $rowClass; ?>">
                <td>
                  <strong><?= htmlspecialchars($r['student_name']); ?></strong>
                  <?php if (empty($r['is_active'])): ?>
                    <span class="badge <?= !empty($r['is_terminated']) ? 'bg-dark' : 'bg-secondary'; ?> ms-1">
                      <?= !empty($r['is_terminated']) ? 'Terminated' : 'Left'; ?>
                    </span>
                  <?php endif; ?>
                </td>
                <td><?= htmlspecialchars($r['gRNumber']); ?></td>
                <td><?= htmlspecialchars($r['parent_name'] ?? ''); ?></td>
                <td><small class="text-muted"><?= htmlspecialchars($r['parent_phone'] ?? ''); ?></small></td>
                <td>
                  <span class="badge <?= $badgeClass; ?> me-2"><?= $monthsCount; ?> month<?= $monthsCount !== 1 ? 's' : ''; ?></span>
                  <small class="text-muted">(<?= htmlspecialchars($r['pending_months_list']); ?>)</small>
                </td>
                <td class="text-end"><strong><?= htmlspecialchars(APP_CURRENCY_SYMBOL ?? '') . htmlspecialchars($r['pending_fee_total']); ?></strong></td>
                <td class="text-center">
                  <?php if ($wa): ?>
                    <a target="_blank" href="<?= $wa; ?>" class="btn btn-sm btn-success">
                      <i class="fab fa-whatsapp me-1"></i>WhatsApp
                    </a>
                  <?php else: ?>
                    <span class="text-muted"><i class="fas fa-phone-slash me-1"></i>No phone</span>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>

      <!-- Filtering in the page beats scrolling a class of 25+ on a phone. -->
      <div class="d-lg-none mb-3">
        <input type="search" class="form-control" id="pendingFilter"
               placeholder="Filter by name, GR or parent…" autocomplete="off">
        <div class="form-text" id="pendingFilterCount"></div>
      </div>

      <!-- Mobile Card View -->
      <div class="pending-card-view d-lg-none">
        <?php foreach ($rows as $r): ?>
          <?php
            $phone = preg_replace('/\D/', '', $r['parent_phone'] ?? '');
            $wa = strlen($phone) >= 8
                ? '/teacher/class/' . (int)$classId . '/student/' . (int)$r['idStudent'] . '/remind'
                : null;
            $monthsCount = intval($r['pending_months_count'] ?? 0);
            
            $cardClass = 'border-secondary';
            if ($monthsCount > 5) {
                $cardClass = 'border-danger';
            } elseif ($monthsCount > 2) {
                $cardClass = 'border-warning';
            }
            
            $badgeClass = 'bg-secondary';
            if ($monthsCount > 5) {
                $badgeClass = 'bg-danger';
            } elseif ($monthsCount > 2) {
                $badgeClass = 'bg-warning text-dark';
            }
          ?>
          <!-- One compact row per student. The old card stacked seven labelled rows and a
               full-width button, ~500px each: 25 students ran to fourteen phone screens.
               Name, amount and the WhatsApp button are what a teacher acts on; the months,
               parent and phone sit behind a tap. -->
          <div class="card pending-student-card <?= $cardClass; ?> mb-2"
               data-search="<?= htmlspecialchars(strtolower(($r['student_name'] ?? '') . ' ' . ($r['gRNumber'] ?? '') . ' ' . ($r['parent_name'] ?? ''))); ?>">
            <div class="card-body py-2 px-3">
              <div class="d-flex align-items-center gap-2">
                <div class="flex-grow-1 min-w-0">
                  <div class="text-truncate">
                    <strong><?= htmlspecialchars($r['student_name']); ?></strong>
                    <?php if (empty($r['is_active'])): ?>
                      <span class="badge <?= !empty($r['is_terminated']) ? 'bg-dark' : 'bg-secondary'; ?> ms-1"><?= !empty($r['is_terminated']) ? 'Terminated' : 'Left'; ?></span>
                    <?php endif; ?>
                  </div>
                  <div class="small text-muted">
                    <?= htmlspecialchars($r['gRNumber']); ?>
                    &middot; <span class="badge <?= $badgeClass; ?>"><?= $monthsCount; ?> mo</span>
                  </div>
                </div>
                <div class="text-end flex-shrink-0">
                  <div class="fw-bold"><?= htmlspecialchars(APP_CURRENCY_SYMBOL ?? '') . htmlspecialchars($r['pending_fee_total']); ?></div>
                </div>
                <?php if ($wa): ?>
                  <a href="<?= $wa; ?>" target="_blank"
                     class="btn btn-success btn-sm flex-shrink-0" style="min-width:44px"
                     aria-label="Send WhatsApp reminder to <?= htmlspecialchars($r['student_name']); ?>">
                    <i class="fab fa-whatsapp"></i>
                  </a>
                <?php else: ?>
                  <span class="text-muted small flex-shrink-0" title="No contact on file">
                    <i class="fas fa-phone-slash"></i>
                  </span>
                <?php endif; ?>
                <button class="btn btn-outline-secondary btn-sm flex-shrink-0" type="button"
                        data-bs-toggle="collapse" data-bs-target="#det<?= (int)$r['idStudent']; ?>"
                        aria-label="Show details">
                  <i class="fas fa-chevron-down"></i>
                </button>
              </div>

              <div class="collapse mt-2" id="det<?= (int)$r['idStudent']; ?>">
                <div class="small text-muted">
                  <div><strong>Months:</strong> <?= htmlspecialchars($r['pending_months_list']); ?></div>
                  <div><strong>Parent:</strong> <?= htmlspecialchars($r['parent_name'] ?? 'N/A'); ?></div>
                  <?php if (!empty($r['parent_phone'])): ?>
                    <div><strong>Contact:</strong>
                      <a href="tel:<?= htmlspecialchars($r['parent_phone']); ?>"><?= htmlspecialchars($r['parent_phone']); ?></a>
                    </div>
                  <?php endif; ?>
                </div>
              </div>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
</div>
<script>
(function () {
    // Filters the rows already on the page — no round trip, which matters on a phone
    // with a weak signal in a classroom.
    var box = document.getElementById('pendingFilter');
    if (!box) return;
    var cards = [].slice.call(document.querySelectorAll('.pending-student-card'));
    var count = document.getElementById('pendingFilterCount');

    function apply() {
        var q = box.value.trim().toLowerCase();
        var shown = 0;
        cards.forEach(function (c) {
            var hit = q === '' || (c.dataset.search || '').indexOf(q) !== -1;
            c.classList.toggle('d-none', !hit);
            if (hit) shown++;
        });
        count.textContent = q === '' ? '' : shown + ' of ' + cards.length + ' shown';
    }
    box.addEventListener('input', apply);
})();
</script>