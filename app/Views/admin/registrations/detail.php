<?php
// app/Views/admin/registrations/detail.php
$statusLabels = ['new'=>'New','in_progress'=>'In Progress','onboarded'=>'Onboarded','rejected'=>'Rejected'];
$statusBadge  = ['new'=>'primary','in_progress'=>'warning text-dark','onboarded'=>'success','rejected'=>'danger'];
$statusIcons  = ['new'=>'bi-person-plus','in_progress'=>'bi-clock','onboarded'=>'bi-person-check','rejected'=>'bi-person-x'];
$currSymbol   = defined('APP_CURRENCY_SYMBOL') ? APP_CURRENCY_SYMBOL : 'BHD ';
$isOnboarded  = $enq['status'] === 'onboarded';
$isRejected   = $enq['status'] === 'rejected';
?>

<?php // Full width, like every other admin screen. The 1000px cap this used to carry
      // predated the duplicate-check and onboarding tables, which need the room. ?>
<div class="container-fluid py-4">

    <!-- Page header -->
    <div class="d-flex align-items-center justify-content-between mb-3 flex-wrap gap-2">
        <div class="d-flex align-items-center gap-3">
            <a href="/admin/registrations" class="btn btn-sm btn-outline-secondary">
                <i class="fas fa-arrow-left me-1"></i>Back
            </a>
            <h4 class="mb-0">Registration #<?= $enq['id'] ?></h4>
            <span class="badge bg-<?= $statusBadge[$enq['status']] ?? 'secondary' ?> fs-6">
                <i class="bi <?= $statusIcons[$enq['status']] ?? 'bi-circle' ?> me-1"></i>
                <?= $statusLabels[$enq['status']] ?? $enq['status'] ?>
            </span>
        </div>
        <?php if ($isOnboarded && $enq['onboarded_student_id']): ?>
            <a href="/admin/fees/student/<?= $enq['onboarded_student_id'] ?>"
               class="btn btn-sm btn-success">
                <i class="fas fa-user-check me-1"></i>View Student Record
            </a>
        <?php endif; ?>
    </div>

    <?php if (!empty($flash_success)): ?>
        <div class="alert alert-success alert-dismissible fade show"><i class="bi bi-check-circle me-2"></i><?= htmlspecialchars($flash_success) ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
    <?php endif; ?>
    <?php if (!empty($flash_error)): ?>
        <div class="alert alert-danger alert-dismissible fade show"><i class="bi bi-exclamation-triangle me-2"></i><?= htmlspecialchars($flash_error) ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
    <?php endif; ?>

    <?php
    /**
     * Possible-duplicate warning.
     *
     * Placed above everything else because the mistake it prevents is irreversible in
     * practice: onboarding a child who is already on the roll issues a second GR number
     * and a second set of subscriptions, and the two then have to be merged by hand.
     *
     * It never blocks onboarding. Siblings legitimately share a phone, an email and a
     * surname, so this states what matched and leaves the judgement to the admin.
     * See App\Services\RegistrationDuplicateService.
     */
    $dupStudents = $duplicateStudents ?? [];
    $dupForms    = $duplicateRegistrations ?? [];
    $strongest   = null;
    foreach (array_merge($dupStudents, $dupForms) as $d) {
        $rank = ['certain' => 3, 'likely' => 2, 'possible' => 1];
        if ($strongest === null || $rank[$d['confidence']] > $rank[$strongest]) {
            $strongest = $d['confidence'];
        }
    }
    $panelClass = ['certain' => 'border-danger', 'likely' => 'border-warning', 'possible' => 'border-secondary'];
    $badgeClass = ['certain' => 'bg-danger', 'likely' => 'bg-warning text-dark', 'possible' => 'bg-secondary'];
    ?>
    <?php if ($strongest !== null): ?>
        <div class="card shadow-sm mb-4 <?= $panelClass[$strongest] ?? 'border-secondary' ?>">
            <div class="card-header d-flex align-items-center gap-2">
                <i class="fas fa-clone"></i>
                <strong>Possible duplicate &mdash; check before onboarding</strong>
                <span class="badge <?= $badgeClass[$strongest] ?? 'bg-secondary' ?> ms-auto"><?= ucfirst($strongest) ?></span>
            </div>
            <div class="card-body">
                <?php if ($dupStudents): ?>
                    <p class="small text-muted mb-2">
                        <i class="fas fa-user-check me-1"></i>Already on the roll &mdash; onboarding this
                        form would create a <strong>second record</strong> for the same child.
                    </p>
                    <div class="table-responsive mb-3">
                        <table class="table table-sm align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>GR</th><th>Student</th><th>Parent</th>
                                    <th>Last class</th><th>Matched on</th><th></th>
                                </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($dupStudents as $d): ?>
                                <tr>
                                    <td class="text-nowrap"><?= htmlspecialchars((string)$d['gRNumber']) ?></td>
                                    <td><?= htmlspecialchars((string)$d['name']) ?></td>
                                    <td class="small"><?= htmlspecialchars((string)($d['parent_name'] ?? '')) ?><br>
                                        <span class="text-muted"><?= htmlspecialchars((string)($d['parent_phone'] ?? '')) ?></span></td>
                                    <td class="small"><?= htmlspecialchars((string)($d['class_name'] ?? '—')) ?></td>
                                    <td class="small">
                                        <span class="badge <?= $badgeClass[$d['confidence']] ?? 'bg-secondary' ?> mb-1"><?= ucfirst($d['confidence']) ?></span><br>
                                        <?= htmlspecialchars(implode('; ', $d['signals'])) ?>
                                    </td>
                                    <td class="text-nowrap">
                                        <a href="/admin/fees/student/<?= (int)$d['idStudent'] ?>"
                                           class="btn btn-sm btn-outline-primary" target="_blank">Open</a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>

                <?php if ($dupForms): ?>
                    <p class="small text-muted mb-2">
                        <i class="fas fa-file-lines me-1"></i>Other registration forms for what looks like
                        the same child. Onboard <strong>one</strong> of them, then reject the rest.
                    </p>
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0">
                            <thead class="table-light">
                                <tr><th>#</th><th>Student</th><th>Parent</th><th>Status</th><th>Matched on</th><th></th></tr>
                            </thead>
                            <tbody>
                            <?php foreach ($dupForms as $d): ?>
                                <tr>
                                    <td><?= (int)$d['id'] ?></td>
                                    <td><?= htmlspecialchars((string)$d['student_name']) ?></td>
                                    <td class="small"><?= htmlspecialchars((string)($d['parent_name'] ?? '')) ?><br>
                                        <span class="text-muted"><?= htmlspecialchars((string)($d['parent_phone'] ?? '')) ?></span></td>
                                    <td>
                                        <span class="badge bg-<?= $statusBadge[$d['status']] ?? 'secondary' ?>">
                                            <?= $statusLabels[$d['status']] ?? htmlspecialchars((string)$d['status']) ?>
                                        </span>
                                        <?php if (!empty($d['onboarded_student_id'])): ?>
                                            <a class="d-block small" target="_blank"
                                               href="/admin/fees/student/<?= (int)$d['onboarded_student_id'] ?>">view student</a>
                                        <?php endif; ?>
                                    </td>
                                    <td class="small">
                                        <span class="badge <?= $badgeClass[$d['confidence']] ?? 'bg-secondary' ?> mb-1"><?= ucfirst($d['confidence']) ?></span><br>
                                        <?= htmlspecialchars(implode('; ', $d['signals'])) ?>
                                    </td>
                                    <td class="text-nowrap">
                                        <a href="/admin/registrations/<?= (int)$d['id'] ?>" class="btn btn-sm btn-outline-secondary">Open</a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>

                <p class="small text-muted mb-0 mt-3">
                    <i class="fas fa-circle-info me-1"></i>Siblings share a phone number, an email and a
                    surname, so a match is a prompt to check rather than a verdict. Onboarding is not blocked.
                </p>
            </div>
        </div>
    <?php endif; ?>

    <!-- Meta info bar -->
    <div class="card shadow-sm mb-4 border-0 bg-light">
        <div class="card-body py-2 d-flex flex-wrap gap-3 small text-muted">
            <span><i class="bi bi-calendar-event me-1"></i><strong>Received:</strong> <?= date('d M Y, H:i', strtotime($enq['created_at'])) ?></span>
            <span><i class="bi bi-globe me-1"></i><strong>Source:</strong> <?= htmlspecialchars(ucfirst($enq['source'])) ?></span>
            <?php if ($enq['existing_parent_id']): ?>
                <span class="text-info"><i class="bi bi-link-45deg me-1"></i><strong>Sibling registration</strong> — linked to existing parent (ID: <?= $enq['existing_parent_id'] ?>)</span>
            <?php endif; ?>
            <?php
                // Campaign attribution, captured from the landing URL at submission.
                $utm = array_filter([
                    'Source'   => $enq['utm_source']   ?? null,
                    'Medium'   => $enq['utm_medium']   ?? null,
                    'Campaign' => $enq['utm_campaign'] ?? null,
                ], static fn($v) => trim((string)$v) !== '');
            ?>
            <?php if ($utm): ?>
                <span class="text-success">
                    <i class="bi bi-megaphone me-1"></i><strong>Campaign:</strong>
                    <?php foreach ($utm as $label => $value): ?>
                        <?= htmlspecialchars($label) ?>
                        <code><?= htmlspecialchars($value) ?></code><?= $label === array_key_last($utm) ? '' : ' ·' ?>
                    <?php endforeach; ?>
                </span>
            <?php else: ?>
                <span class="text-muted"><i class="bi bi-megaphone me-1"></i>No campaign tracking on this registration</span>
            <?php endif; ?>
        </div>
    </div>

    <div class="row g-4 mb-4">
        <!-- Student details -->
        <div class="col-md-6">
            <div class="card h-100 shadow-sm">
                <div class="card-header bg-light"><h6 class="mb-0"><i class="fas fa-child me-2 text-primary"></i>Student Information</h6></div>
                <div class="card-body">
                    <dl class="row mb-0 small">
                        <dt class="col-5">Name</dt>           <dd class="col-7"><?= htmlspecialchars($enq['student_name']) ?></dd>
                        <dt class="col-5">CPR / ID</dt>        <dd class="col-7"><?= htmlspecialchars($enq['student_cpr'] ?? '—') ?></dd>
                        <dt class="col-5">Gender</dt>          <dd class="col-7"><?= htmlspecialchars($enq['student_gender'] ?? '—') ?></dd>
                        <dt class="col-5">Nationality</dt>     <dd class="col-7"><?= htmlspecialchars($enq['student_nationality'] ?? '—') ?></dd>
                        <dt class="col-5">Date of Birth</dt>   <dd class="col-7"><?= $enq['student_dob'] ? date('d M Y', strtotime($enq['student_dob'])) : '—' ?></dd>
                        <dt class="col-5">Place</dt>            <dd class="col-7"><?= htmlspecialchars($enq['student_place'] ?? '—') ?></dd>
                        <dt class="col-5">Class Type</dt>      <dd class="col-7"><?= $enq['class_type'] == 2 ? 'Evening' : ($enq['class_type'] == 3 ? 'Online' : 'Morning') ?></dd>
                        <dt class="col-5">Transport</dt>        <dd class="col-7"><?= $enq['transport_required'] ? 'Yes — ' . htmlspecialchars($enq['bus_stop'] ?? '') : 'No' ?></dd>
                    </dl>
                </div>
            </div>
        </div>

        <!-- Parent details -->
        <div class="col-md-6">
            <div class="card h-100 shadow-sm">
                <div class="card-header bg-light"><h6 class="mb-0"><i class="fas fa-user me-2 text-info"></i>Parent / Guardian</h6></div>
                <div class="card-body">
                    <?php if ($enq['existing_parent_id']): ?>
                    <div class="alert alert-info py-2 mb-3 small">
                        <i class="fas fa-link me-1"></i>
                        Linked to existing parent account — <strong><?= htmlspecialchars($enq['existing_parent_name'] ?? '') ?></strong>
                        (ID: <?= $enq['existing_parent_id'] ?>)
                    </div>
                    <?php endif; ?>
                    <dl class="row mb-0 small">
                        <dt class="col-5">Name</dt>          <dd class="col-7"><?= htmlspecialchars($enq['parent_name']) ?></dd>
                        <dt class="col-5">CPR / ID</dt>       <dd class="col-7"><?= htmlspecialchars($enq['parent_cpr'] ?? '—') ?></dd>
                        <dt class="col-5">Gender</dt>         <dd class="col-7"><?= htmlspecialchars($enq['parent_gender'] ?? '—') ?></dd>
                        <dt class="col-5">Nationality</dt>    <dd class="col-7"><?= htmlspecialchars($enq['parent_nationality'] ?? '—') ?></dd>
                        <dt class="col-5">Phone</dt>          <dd class="col-7"><a href="tel:<?= htmlspecialchars($enq['parent_phone']) ?>"><?= htmlspecialchars($enq['parent_phone']) ?></a></dd>
                        <dt class="col-5">WhatsApp</dt>       <dd class="col-7"><?= htmlspecialchars($enq['parent_whatsapp'] ?? '—') ?></dd>
                        <dt class="col-5">Email</dt>          <dd class="col-7"><?= $enq['parent_email'] ? '<a href="mailto:' . htmlspecialchars($enq['parent_email']) . '">' . htmlspecialchars($enq['parent_email']) . '</a>' : '—' ?></dd>
                        <dt class="col-5">Occupation</dt>     <dd class="col-7"><?= htmlspecialchars($enq['parent_occupation'] ?? '—') ?></dd>
                    </dl>
                </div>
            </div>
        </div>
    </div>

    <!-- Preferred programme -->
    <?php if ($enq['subscription_name']): ?>
    <div class="card shadow-sm mb-4">
        <div class="card-body small">
            <i class="fas fa-graduation-cap me-2 text-secondary"></i>
            Preferred programme: <strong><?= htmlspecialchars($enq['subscription_name']) ?></strong>
        </div>
    </div>
    <?php endif; ?>

    <!-- ---------------------------------------------------------- -->
    <!-- Onboard form (only shown when not yet onboarded/rejected)  -->
    <!-- ---------------------------------------------------------- -->
    <?php if (!$isOnboarded && !$isRejected): ?>
    <div class="card shadow-sm mb-4 border-success">
        <div class="card-header bg-success text-white">
            <h6 class="mb-0"><i class="fas fa-user-graduate me-2"></i>Onboard Student</h6>
        </div>
        <div class="card-body">
            <form method="POST" action="/admin/registrations/<?= $enq['id'] ?>/onboard"
                  id="onboard-form"
                  onsubmit="return confirmOnboard()">
                <?= \App\Core\Csrf::field() ?>

                <!-- Row 1: Class + Subscription -->
                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Class <span class="text-danger">*</span></label>
                        <select name="class_id" id="class_id" class="form-select" required>
                            <option value="">— select class —</option>
                            <?php foreach ($classes as $c): ?>
                                <option value="<?= $c['idClasses'] ?>"
                                    <?= ($enq['class_type'] == 2 && str_contains(strtolower($c['name'] ?? ''), 'evening'))
                                        || ($enq['class_type'] == 3 && str_contains(strtolower($c['name'] ?? ''), 'online'))
                                        ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($c['name'] ?? 'Class #' . $c['idClasses']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Subscription / Programme <span class="text-danger">*</span></label>
                        <select name="subscription_id" id="subscription_id" class="form-select" required>
                            <option value="">— select programme —</option>
                            <?php foreach ($subscriptions as $s): ?>
                                <option value="<?= $s['idSubscription'] ?>"
                                    data-fee="<?= number_format((float)$s['fee'], 3, '.', '') ?>"
                                    data-transport="<?= !empty($s['has_transport']) ? '1' : '0' ?>"
                                    <?= ((int)$enq['preferred_subscription_id'] === (int)$s['idSubscription']) ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($s['name']) ?> (<?= APP_CURRENCY_SYMBOL ?><?= number_format($s['fee'], 3) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <!-- Row 1b: the subscription term.
                     These used to be absent entirely, so every onboarded student got a
                     subscription starting today with no end date, and a class row that was
                     never linked to it. -->
                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Enrolment Starts <span class="text-danger">*</span></label>
                        <input type="date" name="start_date" id="start_date" class="form-control"
                               value="<?= htmlspecialchars($defaultStartDate ?? date('Y-m-d')) ?>" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Enrolment Ends <span class="text-danger">*</span></label>
                        <input type="date" name="end_date" id="end_date" class="form-control"
                               value="<?= htmlspecialchars($defaultEndDate ?? '') ?>" required>
                        <div class="form-text">Defaults to the end of the current academic year.</div>
                    </div>
                </div>

                <!-- Row 1c: transport, carried over from the registration for the admin to
                     confirm. It used to be copied silently from the registration and shown
                     only as read-only text further up, so nobody reviewed it and nothing
                     noticed when the programme chosen billed the opposite. -->
                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Transport</label>
                        <div class="form-check form-switch mt-1">
                            <input class="form-check-input" type="checkbox" role="switch"
                                   name="transport" value="1" id="transport"
                                   <?= !empty($enq['transport_required']) ? 'checked' : '' ?>>
                            <label class="form-check-label" for="transport">
                                This student needs school transport
                            </label>
                        </div>
                        <div class="form-text">
                            <?= !empty($enq['transport_required'])
                                    ? 'The family asked for transport on the registration form.'
                                    : 'The family did not ask for transport.' ?>
                        </div>
                    </div>
                    <div class="col-md-6" id="bus_stop_wrap">
                        <label class="form-label fw-semibold" for="bus_stop">Bus stop</label>
                        <input type="text" name="bus_stop" id="bus_stop" class="form-control"
                               maxlength="100"
                               value="<?= htmlspecialchars($enq['bus_stop'] ?? '') ?>"
                               placeholder="Where the child boards">
                        <div class="form-text">
                            As given on the registration. The bus itself is assigned later by the
                            transport team.
                        </div>
                    </div>
                </div>

                <div class="alert alert-warning py-2 small d-none" id="transport_plan_mismatch">
                    <i class="fas fa-triangle-exclamation me-1"></i>
                    <span id="transport_plan_mismatch_text"></span>
                </div>

                <hr class="my-3">

                <!-- Row 2: Admission Fee + First Month Fee (auto) -->
                <div class="row g-3 mb-3">
                    <div class="col-md-5">
                        <label class="form-label fw-semibold">Admission Fee (<?= htmlspecialchars(trim($currSymbol)) ?>)</label>
                        <div class="input-group">
                            <span class="input-group-text bg-light"><?= htmlspecialchars(trim($currSymbol)) ?></span>
                            <input type="number" name="admission_fee" id="admission_fee" class="form-control"
                                   value="<?= number_format((float)$default_admission_fee, 3, '.', '') ?>"
                                   min="0" step="0.001">
                        </div>
                        <div class="form-text">Pre-filled from default config — override if needed</div>
                    </div>
                    <div class="col-md-5">
                        <label class="form-label fw-semibold">
                            First Month Fee (<?= htmlspecialchars(trim($currSymbol)) ?>)
                            <small class="fw-normal text-muted">— auto from subscription</small>
                        </label>
                        <div class="input-group">
                            <span class="input-group-text bg-light"><?= htmlspecialchars(trim($currSymbol)) ?></span>
                            <input type="text" id="first_month_fee_display" class="form-control bg-light"
                                   readonly placeholder="Select a subscription above">
                        </div>
                    </div>
                </div>

                <hr class="my-3">

                <!-- Book selection panel -->
                <div class="mb-3">
                    <label class="form-label fw-semibold"><i class="bi bi-book me-1"></i>Books to Assign</label>
                    <div id="books-panel" class="border rounded p-3 bg-light">
                        <p class="text-muted small mb-0" id="books-placeholder">
                            <i class="bi bi-arrow-up me-1"></i>Select a class above to see the assigned book set.
                        </p>
                        <div id="books-list" class="d-none"></div>
                        <div id="books-no-set" class="d-none">
                            <span class="text-muted small"><i class="bi bi-info-circle me-1"></i>No book set assigned to the selected class.</span>
                        </div>
                    </div>
                </div>

                <!-- Running fee summary -->
                <div id="fee-summary" class="mb-3 d-none">
                    <div class="card border-0 bg-white shadow-sm">
                        <div class="card-body py-2 px-3 d-flex flex-wrap gap-3 small align-items-center">
                            <span>Admission: <strong id="sum-admission"></strong></span>
                            <span>Books: <strong id="sum-books"></strong></span>
                            <span>First Month: <strong id="sum-first-month"></strong></span>
                            <span class="ms-auto fw-bold text-success">Total: <strong id="sum-total"></strong></span>
                        </div>
                    </div>
                </div>

                <div class="mt-3">
                    <button class="btn btn-success px-4" type="submit">
                        <i class="bi bi-person-check me-1"></i>Confirm Onboarding &amp; Send Welcome Email
                    </button>
                </div>
            </form>
        </div>
    </div>

    <script>
    (function () {
        const booksByClass     = <?= json_encode($booksByClass) ?>;
        const currSymbol       = <?= json_encode(trim($currSymbol)) ?>;
        const classSel         = document.getElementById('class_id');
        const subSel           = document.getElementById('subscription_id');
        const admissionInput   = document.getElementById('admission_fee');
        const firstMonthDisp   = document.getElementById('first_month_fee_display');
        const booksList        = document.getElementById('books-list');
        const booksNone        = document.getElementById('books-no-set');
        const booksPlaceholder = document.getElementById('books-placeholder');
        const feeSummary       = document.getElementById('fee-summary');
        const sumAdmission     = document.getElementById('sum-admission');
        const sumBooks         = document.getElementById('sum-books');
        const sumFirstMonth    = document.getElementById('sum-first-month');
        const sumTotal         = document.getElementById('sum-total');

        function fmt(n) { return currSymbol + ' ' + parseFloat(n).toFixed(3); }
        function escHtml(s) {
            return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
        }

        /* ---- Subscription → first month fee display ---- */
        function updateFirstMonth() {
            const opt = subSel.options[subSel.selectedIndex];
            firstMonthDisp.value = (opt && opt.dataset.fee) ? parseFloat(opt.dataset.fee).toFixed(3) : '';
            updateSummary();
        }

        /* ---- Transport: the stop only matters for a rider, and the programme has to
               agree with the switch. This warns and never blocks — a family can change
               its mind at the desk, and the desk is the later answer. ---- */
        const transportChk   = document.getElementById('transport');
        const busStopInput   = document.getElementById('bus_stop');
        const busStopWrap    = document.getElementById('bus_stop_wrap');
        const mismatchBox    = document.getElementById('transport_plan_mismatch');
        const mismatchText   = document.getElementById('transport_plan_mismatch_text');

        function updateTransport() {
            const rides = transportChk.checked;
            busStopWrap.classList.toggle('d-none', !rides);
            // Deliberately not required: a rider whose stop is not settled yet must still
            // be admittable, and the transport team fills the gap when they plan routes.

            const opt = subSel.options[subSel.selectedIndex];
            // Absent until a programme is chosen — say nothing rather than guessing.
            const planTransport = (opt && opt.dataset.transport !== undefined)
                ? opt.dataset.transport === '1' : null;

            let msg = '';
            if (planTransport === true && !rides) {
                msg = 'This programme includes transport, but this student is not marked as needing it. '
                    + 'They will be billed for transport they are not down to use.';
            } else if (planTransport === false && rides) {
                msg = 'This student needs transport, but this programme does not include it. '
                    + 'They will ride without being billed for it.';
            }
            mismatchText.textContent = msg;
            mismatchBox.classList.toggle('d-none', msg === '');
        }

        transportChk.addEventListener('change', updateTransport);
        subSel.addEventListener('change', updateTransport);

        /* ---- Class → books list ---- */
        function updateBooks() {
            const classId = parseInt(classSel.value, 10);
            booksList.innerHTML = '';
            booksList.classList.add('d-none');
            booksNone.classList.add('d-none');
            booksPlaceholder.classList.add('d-none');

            if (!classId) {
                booksPlaceholder.classList.remove('d-none');
                updateSummary();
                return;
            }

            const books = booksByClass[classId];
            if (!books || books.length === 0) {
                booksNone.classList.remove('d-none');
                updateSummary();
                return;
            }

            let html = '<table class="table table-sm mb-2 align-middle">'
                     + '<thead class="table-light"><tr>'
                     + '<th style="width:36px"></th>'
                     + '<th>Book</th>'
                     + '<th class="text-end" style="width:110px">Unit Price</th>'
                     + '<th class="text-center" style="width:80px">Qty</th>'
                     + '<th class="text-end" style="width:110px">Subtotal</th>'
                     + '</tr></thead><tbody>';

            books.forEach(function (b) {
                const price = parseFloat(b.price).toFixed(3);
                html += '<tr>'
                     + '<td><input type="checkbox" class="form-check-input book-chk" '
                     +     'name="selected_books[' + b.idBook + '][checked]" value="1" checked '
                     +     'data-book-id="' + b.idBook + '" onchange="recalcBooks()"></td>'
                     + '<td>' + escHtml(b.name)
                     +     '<input type="hidden" name="selected_books[' + b.idBook + '][name]"  value="' + escHtml(b.name) + '">'
                     +     '<input type="hidden" name="selected_books[' + b.idBook + '][price]" value="' + price + '">'
                     + '</td>'
                     + '<td class="text-end">' + currSymbol + ' ' + price + '</td>'
                     + '<td class="text-center">'
                     +     '<input type="number" class="form-control form-control-sm text-center book-qty" '
                     +     'style="width:70px;margin:auto" '
                     +     'name="selected_books[' + b.idBook + '][quantity]" value="1" min="1" max="10" '
                     +     'data-price="' + price + '" data-book-id="' + b.idBook + '" oninput="recalcBooks()">'
                     + '</td>'
                     + '<td class="text-end book-subtotal" id="sub-' + b.idBook + '">' + currSymbol + ' ' + price + '</td>'
                     + '</tr>';
            });

            html += '</tbody></table>'
                 + '<div class="text-end small">'
                 + 'Book subtotal: <strong id="book-subtotal-row">' + currSymbol + ' 0.000</strong>'
                 + '</div>';

            booksList.innerHTML = html;
            booksList.classList.remove('d-none');
            recalcBooks();
        }

        /* ---- Recalc book rows + subtotal ---- */
        window.recalcBooks = function () {
            let total = 0;
            document.querySelectorAll('.book-chk').forEach(function (chk) {
                const id   = chk.dataset.bookId;
                const qty  = document.querySelector('.book-qty[data-book-id="' + id + '"]');
                const cell = document.getElementById('sub-' + id);
                if (chk.checked && qty) {
                    const line = parseFloat(qty.dataset.price) * Math.max(1, parseInt(qty.value || '1', 10));
                    total += line;
                    if (cell) cell.textContent = currSymbol + ' ' + line.toFixed(3);
                } else {
                    if (cell) cell.textContent = '—';
                }
            });
            const el = document.getElementById('book-subtotal-row');
            if (el) el.textContent = currSymbol + ' ' + total.toFixed(3);
            updateSummary();
        };

        /* ---- Combined fee summary ---- */
        function updateSummary() {
            const admissionVal  = parseFloat(admissionInput.value  || '0') || 0;
            const firstMonthVal = parseFloat(firstMonthDisp.value  || '0') || 0;
            let   bookTotal     = 0;

            document.querySelectorAll('.book-chk:checked').forEach(function (chk) {
                const qty = document.querySelector('.book-qty[data-book-id="' + chk.dataset.bookId + '"]');
                if (qty) bookTotal += parseFloat(qty.dataset.price) * Math.max(1, parseInt(qty.value || '1', 10));
            });

            const hasAny = admissionVal > 0 || bookTotal > 0 || firstMonthVal > 0 || document.querySelectorAll('.book-chk').length > 0;
            feeSummary.classList.toggle('d-none', !hasAny);

            sumAdmission.textContent  = fmt(admissionVal);
            sumBooks.textContent      = fmt(bookTotal);
            sumFirstMonth.textContent = firstMonthDisp.value ? fmt(firstMonthVal) : '—';
            sumTotal.textContent      = hasAny ? fmt(admissionVal + bookTotal + firstMonthVal) : '—';
        }

        /* ---- Confirm dialog ---- */
        window.confirmOnboard = function () {
            return confirm('Confirm onboarding of <?= addslashes(htmlspecialchars($enq['student_name'])) ?>?\n\nAll selected fees will be created as pending charges on the student account. You will be redirected to the student page to collect payment.');
        };

        /* ---- Wire events & initialise ---- */
        classSel.addEventListener('change', updateBooks);
        subSel.addEventListener('change', updateFirstMonth);
        admissionInput.addEventListener('input', updateSummary);

        updateFirstMonth();
        updateTransport();
        if (classSel.value) updateBooks();
    })();
    </script>

    <?php elseif ($isOnboarded): ?>
    <div class="alert alert-success">
        <i class="fas fa-check-circle me-2"></i>
        Student onboarded at <?= $enq['onboarded_at'] ? date('d M Y H:i', strtotime($enq['onboarded_at'])) : '' ?>.
        <?php if ($enq['onboarded_student_id']): ?>
            <a href="/admin/fees/student/<?= $enq['onboarded_student_id'] ?>" class="alert-link ms-2">View Student</a>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <!-- Activity log -->
    <h6 class="text-muted mb-3 mt-2"><i class="fas fa-comments me-1"></i>Activity Log</h6>
    <?php if (empty($comments)): ?>
        <p class="text-muted small">No comments yet.</p>
    <?php else: ?>
        <div class="mb-4">
            <?php foreach ($comments as $c): ?>
            <div class="d-flex gap-3 mb-3">
                <div class="rounded-circle bg-secondary d-flex align-items-center justify-content-center flex-shrink-0"
                     style="width:36px;height:36px;color:#fff;font-size:14px">
                    <i class="fas fa-user-tie"></i>
                </div>
                <div class="flex-grow-1">
                    <div class="card border-0 shadow-sm">
                        <div class="card-body py-2 px-3">
                            <div class="d-flex justify-content-between">
                                <strong class="small"><?= htmlspecialchars($c['admin_name']) ?></strong>
                                <span class="text-muted small"><?= date('d M Y, H:i', strtotime($c['created_at'])) ?></span>
                            </div>
                            <?php if ($c['status_changed_to']): ?>
                                <div class="mb-1">
                                    <span class="badge bg-info text-dark small">
                                        Status → <?= $statusLabels[$c['status_changed_to']] ?? $c['status_changed_to'] ?>
                                    </span>
                                </div>
                            <?php endif; ?>
                            <p class="mb-0 small"><?= nl2br(htmlspecialchars($c['comment'])) ?></p>
                        </div>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <!-- Add comment -->
    <?php if (!$isOnboarded): ?>
    <div class="card shadow-sm">
        <div class="card-header"><h6 class="mb-0">Add Comment / Update Status</h6></div>
        <div class="card-body">
            <form method="POST" action="/admin/registrations/<?= $enq['id'] ?>/comment">
                <?= \App\Core\Csrf::field() ?>
                <div class="mb-3">
                    <label class="form-label">Comment <span class="text-danger">*</span></label>
                    <textarea name="comment" class="form-control" rows="3" required></textarea>
                </div>
                <div class="mb-3">
                    <label class="form-label">Change Status <span class="text-muted small">(optional)</span></label>
                    <select name="new_status" class="form-select">
                        <option value="">— keep current status —</option>
                        <?php foreach (['new'=>'New','in_progress'=>'In Progress','rejected'=>'Rejected'] as $val=>$lbl): ?>
                            <?php if ($val !== $enq['status']): ?>
                                <option value="<?= $val ?>"><?= $lbl ?></option>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </select>
                </div>
                <button class="btn btn-primary" type="submit"><i class="fas fa-paper-plane me-1"></i>Submit</button>
            </form>
        </div>
    </div>
    <?php endif; ?>
</div>
