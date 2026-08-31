<?php
/**
 * The class roster. The header card that used to sit here — title, "Back to My Classes",
 * and two action buttons — is now the shared app bar; the actions move into its ⋮ menu.
 */
$appBar = [
    'title'    => 'Class',
    'subtitle' => $class['name'] ?? 'Unknown',
    'back'     => '/teacher/dashboard',
    'actions'  => [
        ['label' => 'Take attendance',    'href' => '/teacher/attendance/' . $classId,      'icon' => 'fa-clipboard-check'],
        ['label' => 'Pending fees',       'href' => '/teacher/class/' . $classId . '/pending', 'icon' => 'fa-clock'],
        ['label' => 'Attendance records', 'href' => '/teacher/attendance-view/' . $classId, 'icon' => 'fa-calendar-check'],
        ['label' => 'Promote students',   'href' => '/teacher/class/' . $classId . '/promote', 'icon' => 'fa-arrow-trend-up'],
    ],
];

/**
 * last_subscription_start/end are DATETIMEs, so printing them raw gave the teacher
 * "2025-09-01 00:00:00 to 2026-06-30 00:00:00" — two wrapped lines of noise for what is
 * really just a pair of dates.
 */
$fmtDate = static function (?string $value): string {
    if (empty($value)) {
        return 'N/A';
    }
    $ts = strtotime($value);
    return $ts ? date('j M Y', $ts) : $value;
};
?>
<div class="tp-page">
                <!-- Roster date range. Defaults to the current academic session, so a
                     student whose subscription ended in June is still listed.

                     Folded into a disclosure: on a phone it used to fill the entire first
                     screen, and it is almost never touched — the default is right. The
                     summary line still states the range in force, so nothing is hidden,
                     and it starts open when a custom range is applied. -->
                <details class="roster-filter mb-3"<?= empty($isDefaultRange) ? ' open' : ''; ?>>
                    <summary>
                        <i class="fas fa-calendar-day me-2"></i>
                        <span><?= !empty($isDefaultRange)
                            ? 'This academic year' . (!empty($defaultRangeLabel) ? ' (' . htmlspecialchars($defaultRangeLabel) . ')' : '')
                            : 'Custom range'; ?></span>
                    </summary>
                <form method="GET" class="card bg-light border-0 mt-2 mb-0">
                    <div class="card-body py-3">
                        <div class="row g-2 align-items-end">
                            <div class="col-12 col-sm-auto">
                                <label for="rangeStart" class="form-label small mb-1 fw-semibold">
                                    <i class="fas fa-calendar-day me-1"></i>Students in this class from
                                </label>
                                <input type="date" class="form-control form-control-sm" id="rangeStart"
                                       name="start_date" value="<?= htmlspecialchars($rangeStart ?? ''); ?>">
                            </div>
                            <div class="col-12 col-sm-auto">
                                <label for="rangeEnd" class="form-label small mb-1 fw-semibold">to</label>
                                <input type="date" class="form-control form-control-sm" id="rangeEnd"
                                       name="end_date" value="<?= htmlspecialchars($rangeEnd ?? ''); ?>">
                            </div>
                            <div class="col-12 col-sm-auto">
                                <button type="submit" class="btn btn-primary btn-sm">
                                    <i class="fas fa-filter me-1"></i>Apply
                                </button>
                                <?php if (empty($isDefaultRange)): ?>
                                    <a href="/teacher/class/<?= $classId; ?>" class="btn btn-outline-secondary btn-sm">
                                        <i class="fas fa-rotate-left me-1"></i>Reset
                                    </a>
                                <?php endif; ?>
                            </div>
                            <div class="col-12 col-sm">
                                <div class="small text-muted text-sm-end">
                                    <?php if (!empty($isDefaultRange)): ?>
                                        Showing this academic year<?= !empty($defaultRangeLabel) ? ' (' . htmlspecialchars($defaultRangeLabel) . ')' : ''; ?>
                                    <?php else: ?>
                                        Custom range. <a href="/teacher/class/<?= $classId; ?>">Back to this academic year</a>
                                    <?php endif; ?>
                                    <br>Attendance always covers active students only.
                                </div>
                            </div>
                        </div>
                    </div>
                </form>
                </details>

                <?php
                    // Students whose last classes were all missed and whom nobody has
                    // followed up. The panel is a component because it now appears on the
                    // roster, the attendance sheet and (as a count) the dashboard — three
                    // copies of this markup would drift apart within a week.
                    \App\Core\View::renderComponent('followup_panel', [
                        'followups' => $followups ?? [],
                        'students'  => $students ?? [],
                        'classId'   => $classId,
                    ]);
                ?>
                <!-- Section 1: Current Student Roster (Tabs: Active / Past)
                     The standalone badge row that used to sit above these tabs repeated the
                     same counts the tabs carry, so it is gone; "Starting soon" and
                     "Terminated" have no tab of their own and stay as chips. -->
                <?php if (!empty($upcomingCount) || !empty($terminatedCount)): ?>
                    <div class="roster-counts mb-2">
                        <?php if (!empty($upcomingCount)): ?>
                            <span class="badge bg-primary me-2">
                                <i class="fas fa-hourglass-start me-1"></i>Starting soon: <?= intval($upcomingCount); ?>
                            </span>
                        <?php endif; ?>
                        <?php if (!empty($terminatedCount)): ?>
                            <span class="badge bg-dark">
                                <i class="fas fa-user-slash me-1"></i>Terminated: <?= intval($terminatedCount); ?>
                            </span>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>

                <ul class="nav nav-tabs mb-3" id="classTabs" role="tablist">
                    <li class="nav-item" role="presentation">
                        <button class="nav-link active" id="active-tab" data-bs-toggle="tab" data-bs-target="#active" type="button" role="tab">
                            <i class="fas fa-check-circle me-2"></i>Active
                            <span class="badge bg-light text-dark ms-1"><?= intval($activeCount ?? 0); ?></span>
                        </button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link" id="expired-tab" data-bs-toggle="tab" data-bs-target="#expired" type="button" role="tab">
                            <i class="fas fa-hourglass-end me-2"></i>Past
                            <?php if (!empty($expiredCount)): ?>
                                <span class="badge bg-secondary ms-1"><?= intval($expiredCount); ?></span>
                            <?php endif; ?>
                        </button>
                    </li>
                </ul>

                <div class="tab-content">
                    <div class="tab-pane fade show active" id="active" role="tabpanel">
                        <?php if (empty($activeStudents)): ?>
                            <p class="text-muted">No active students in this class.</p>
                        <?php else: ?>
                            <!-- Desktop Table View -->
                            <div class="manage-class-table-view d-none d-lg-block">
                                <table class="table table-hover">
                                    <thead class="table-dark">
                                        <tr>
                                            <th><i class="fas fa-user me-2"></i>Student Name</th>
                                            <th><i class="fas fa-id-card me-2"></i>GR</th>
                                            <th><i class="fas fa-user-tie me-2"></i>Parent</th>
                                            <th><i class="fas fa-calendar-check me-2"></i>Subscription</th>
                                            <th class="text-center"><i class="fas fa-ellipsis-h me-2"></i>Action</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($activeStudents as $student): ?>
                                            <?php $phone = preg_replace('/\D/', '', $student['parent_phone'] ?? '');
                                                        if (strlen($phone) >= 8) { $wa = '/teacher/class/' . (int)$classId . '/student/' . (int)$student['idStudent'] . '/remind'; }
                                                        else { $wa = null; }
                                            ?>
                                            <tr>
                                                <td class="align-middle"><strong><?= htmlspecialchars($student['student_name']); ?></strong></td>
                                                <td class="align-middle"><?= htmlspecialchars($student['gRNumber']); ?></td>
                                                <td class="align-middle"><?= htmlspecialchars($student['parent_name'] ?? 'N/A'); ?><br><small class="text-muted"><?= htmlspecialchars($student['parent_phone'] ?? 'N/A'); ?></small></td>
                                                <td class="align-middle">
                                                    <?php if (!empty($student['is_upcoming'])): ?><span class="badge bg-primary">Starts <?= htmlspecialchars(date('j M Y', strtotime($student['last_subscription_start'] ?? 'now'))); ?></span><?php else: ?><span class="badge bg-success">Active</span><?php endif; ?>
                                                    <div class="small text-muted"><?= htmlspecialchars($student['last_subscription_name'] ?? ''); ?></div>
                                                    <?php if (!empty($student['idStudentSubscription'])): ?>
                                                        <div class="small text-muted mt-1">
                                                            <strong>ID:</strong> <?= htmlspecialchars($student['idStudentSubscription']); ?><br>
                                                            <strong>Start:</strong> <?= htmlspecialchars($student['last_subscription_start'] ?? 'N/A'); ?><br>
                                                            <strong>End:</strong> <?= htmlspecialchars($student['last_subscription_end'] ?? 'N/A'); ?>
                                                        </div>
                                                    <?php endif; ?>
                                                </td>
                                                <td class="text-center align-middle">
                                                    <div class="btn-group student-actions">
                                                        <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="dropdown" data-bs-display="static" aria-expanded="false">
                                                            <i class="fas fa-ellipsis-v"></i>
                                                        </button>
                                                        <ul class="dropdown-menu dropdown-menu-end">
                                                            <li><a class="dropdown-item" href="/teacher/class/<?= $classId; ?>/student/<?= $student['idStudent']; ?>/profile">
                                                                <i class="fas fa-id-card me-2"></i>View / edit profile
                                                            </a></li>
                                                            <li><a class="dropdown-item" href="/teacher/class/<?= $classId; ?>/pending">
                                                                <i class="fas fa-clock me-2"></i>View Pending
                                                            </a></li>
                                                            <li><a class="dropdown-item" href="/teacher/class/<?= $classId; ?>/student/<?= $student['idStudent']; ?>/payments">
                                                                <i class="fas fa-money-bill me-2"></i>Payments
                                                            </a></li>
                                                            <li><a class="dropdown-item" href="/teacher/class/<?= $classId; ?>/student/<?= $student['idStudent']; ?>/attendance">
                                                                <i class="fas fa-chart-line me-2"></i>Attendance Report
                                                            </a></li>
                                                            <?php if ($wa): ?><li><a class="dropdown-item" target="_blank" href="<?= $wa; ?>">
                                                                <i class="fab fa-whatsapp me-2"></i>WhatsApp
                                                            </a></li><?php endif; ?>
                                                        </ul>
                                                    </div>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>

                            <!-- Mobile Card View -->
                            <div class="manage-class-card-view d-lg-none">
                                <?php foreach ($activeStudents as $student): ?>
                                    <?php $phone = preg_replace('/\D/', '', $student['parent_phone'] ?? '');
                                                if (strlen($phone) >= 8) { $wa = '/teacher/class/' . (int)$classId . '/student/' . (int)$student['idStudent'] . '/remind'; }
                                                else { $wa = null; }
                                    ?>
                                    <div class="card student-card mb-2 border-success"
                                         data-search="<?= htmlspecialchars(strtolower(($student['student_name'] ?? '') . ' ' . ($student['gRNumber'] ?? '') . ' ' . ($student['parent_name'] ?? ''))); ?>">
                                        <div class="card-body py-2 px-3">
                                            <div class="d-flex align-items-center gap-2">
                                                <div class="flex-grow-1 min-w-0">
                                                    <div class="text-truncate">
                                                        <strong><?= htmlspecialchars($student['student_name']); ?></strong>
                                                    </div>
                                                    <?php $fu = $followups[(int)$student['idStudent']] ?? null; ?>
                                                    <?php if ($fu): ?>
                                                        <div>
                                                            <!-- The badge is the button. Burying the form inside the
                                                                 collapsed row meant a teacher had to know to tap the
                                                                 chevron first, which nothing on screen told them. -->
                                                            <button type="button"
                                                                    class="badge bg-warning text-dark border-0 followup-open"
                                                                    data-bs-toggle="modal"
                                                                    data-bs-target="#followupModal<?= (int)$student['idStudent']; ?>">
                                                                <i class="fas fa-user-clock me-1"></i>Absent <?= (int)$fu['streak']; ?> in a row —
                                                                <span class="text-decoration-underline">tap to log follow-up</span>
                                                            </button>
                                                        </div>
                                                    <?php endif; ?>
                                                    <div class="small text-muted text-truncate">
                                                        <?= htmlspecialchars($student['gRNumber']); ?>
                                                        &middot; <?php if (!empty($student['is_upcoming'])): ?><span class="badge bg-primary">Starts <?= htmlspecialchars(date('j M', strtotime($student['last_subscription_start'] ?? 'now'))); ?></span><?php else: ?><span class="badge bg-success">Active</span><?php endif; ?>
                                                    </div>
                                                </div>
                                                <?php if ($wa): ?>
                                                    <a href="<?= $wa; ?>" target="_blank"
                                                       class="btn btn-success btn-sm flex-shrink-0" style="min-width:44px"
                                                       aria-label="WhatsApp"><i class="fab fa-whatsapp"></i></a>
                                                <?php endif; ?>
                                                <button class="btn btn-outline-secondary btn-sm flex-shrink-0" type="button"
                                                        data-bs-toggle="collapse"
                                                        data-bs-target="#stuA<?= (int)$student['idStudent']; ?>"
                                                        aria-label="Show details"><i class="fas fa-chevron-down"></i></button>
                                            </div>

                                            <div class="collapse mt-2" id="stuA<?= (int)$student['idStudent']; ?>">
                                                <div class="small text-muted mb-2">
                                                    <div><strong>Subscription:</strong> <?= htmlspecialchars($student['last_subscription_name'] ?? 'N/A'); ?></div>
                                                    <?php if (!empty($student['idStudentSubscription'])): ?>
                                                        <div><strong>Period:</strong> <?= htmlspecialchars($fmtDate($student['last_subscription_start'] ?? null)); ?> to <?= htmlspecialchars($fmtDate($student['last_subscription_end'] ?? null)); ?></div>
                                                    <?php endif; ?>
                                                    <div><strong>Parent:</strong> <?= htmlspecialchars($student['parent_name'] ?? 'N/A'); ?></div>
                                                    <?php if (!empty($student['parent_phone'])): ?>
                                                        <div><strong>Contact:</strong> <a href="tel:<?= htmlspecialchars($student['parent_phone']); ?>"><?= htmlspecialchars($student['parent_phone']); ?></a></div>
                                                    <?php endif; ?>
                                                </div>
                                                <div class="student-card-actions">
                                                    <a href="/teacher/class/<?= $classId; ?>/student/<?= $student['idStudent']; ?>/profile" class="btn btn-sm btn-outline-secondary">Profile</a>
                                                    <a href="/teacher/class/<?= $classId; ?>/student/<?= $student['idStudent']; ?>/payments" class="btn btn-sm btn-outline-primary">Payments</a>
                                                    <a href="/teacher/class/<?= $classId; ?>/student/<?= $student['idStudent']; ?>/attendance" class="btn btn-sm btn-outline-info">Attendance</a>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>

                    <div class="tab-pane fade" id="expired" role="tabpanel">
                        <?php if (empty($expiredStudents)): ?>
                            <p class="text-muted">No past students in this date range. Widen the dates above to look further back.</p>
                        <?php else: ?>
                            <!-- Desktop Table View -->
                            <div class="manage-class-table-view d-none d-lg-block">
                                <table class="table table-hover">
                                    <thead class="table-dark">
                                        <tr>
                                            <th><i class="fas fa-user me-2"></i>Student Name</th>
                                            <th><i class="fas fa-id-card me-2"></i>GR</th>
                                            <th><i class="fas fa-user-tie me-2"></i>Parent</th>
                                            <th><i class="fas fa-calendar-times me-2"></i>Last Subscription</th>
                                            <th class="text-center"><i class="fas fa-ellipsis-h me-2"></i>Action</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($expiredStudents as $student): ?>
                                            <?php $phone = preg_replace('/\D/', '', $student['parent_phone'] ?? '');
                                                        if (strlen($phone) >= 8) { $wa = '/teacher/class/' . (int)$classId . '/student/' . (int)$student['idStudent'] . '/remind'; }
                                                        else { $wa = null; }
                                            ?>
                                            <tr>
                                                <td class="align-middle"><strong><?= htmlspecialchars($student['student_name']); ?></strong></td>
                                                <td class="align-middle"><?= htmlspecialchars($student['gRNumber']); ?></td>
                                                <td class="align-middle"><?= htmlspecialchars($student['parent_name'] ?? 'N/A'); ?><br><small class="text-muted"><?= htmlspecialchars($student['parent_phone'] ?? 'N/A'); ?></small></td>
                                                <td class="align-middle">
                                                    <?php if (!empty($student['promoted_to_class'])): ?><span class="badge bg-primary">Promoted</span><span class="d-block small text-muted mt-1"><i class="fas fa-arrow-right me-1"></i>Now in <?= htmlspecialchars($student['promoted_to_class']); ?></span><?php elseif (!empty($student['is_terminated'])): ?><span class="badge bg-dark">Terminated</span><?php else: ?><span class="badge bg-danger">Expired</span><?php endif; ?>
                                                    <div class="small text-muted"><?= htmlspecialchars($student['last_subscription_name'] ?? ''); ?></div>
                                                    <?php if (!empty($student['idStudentSubscription'])): ?>
                                                        <div class="small text-muted mt-1">
                                                            <strong>ID:</strong> <?= htmlspecialchars($student['idStudentSubscription']); ?><br>
                                                            <strong>Start:</strong> <?= htmlspecialchars($student['last_subscription_start'] ?? 'N/A'); ?><br>
                                                            <strong>End:</strong> <?= htmlspecialchars($student['last_subscription_end'] ?? 'N/A'); ?>
                                                        </div>
                                                    <?php endif; ?>
                                                </td>
                                                <td class="text-center align-middle">
                                                    <div class="btn-group student-actions">
                                                        <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="dropdown" data-bs-display="static" aria-expanded="false">
                                                            <i class="fas fa-ellipsis-v"></i>
                                                        </button>
                                                        <ul class="dropdown-menu dropdown-menu-end">
                                                            <li><a class="dropdown-item" href="/teacher/class/<?= $classId; ?>/student/<?= $student['idStudent']; ?>/profile">
                                                                <i class="fas fa-id-card me-2"></i>View / edit profile
                                                            </a></li>
                                                            <li>
                                                                <button type="button" class="dropdown-item add-subscription-btn" data-bs-toggle="modal" data-bs-target="#addSubscriptionModal" data-student-id="<?= $student['idStudent']; ?>" data-student-name="<?= htmlspecialchars($student['student_name']); ?>">
                                                                    <i class="fas fa-plus-circle me-2"></i>Add Subscription
                                                                </button>
                                                            </li>
                                                            <li><a class="dropdown-item" href="/teacher/class/<?= $classId; ?>/student/<?= $student['idStudent']; ?>/payments">
                                                                <i class="fas fa-money-bill me-2"></i>Payments
                                                            </a></li>
                                                            <li><a class="dropdown-item" href="/teacher/class/<?= $classId; ?>/student/<?= $student['idStudent']; ?>/attendance">
                                                                <i class="fas fa-chart-line me-2"></i>Attendance Report
                                                            </a></li>
                                                            <?php if ($wa): ?><li><a class="dropdown-item" target="_blank" href="<?= $wa; ?>">
                                                                <i class="fab fa-whatsapp me-2"></i>WhatsApp
                                                            </a></li><?php endif; ?>
                                                        </ul>
                                                    </div>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>

                            <!-- Mobile Card View
                                 The same compact accordion row the Active tab uses. This list
                                 used to be a header plus six labelled info rows plus three
                                 buttons per student — around 500px each, and a class can have
                                 thirty past students. Name, status and WhatsApp are what a
                                 teacher acts on; the subscription detail sits behind the
                                 chevron. Collapse ids are stuE… so they cannot collide with
                                 the Active tab's stuA… -->
                            <div class="manage-class-card-view d-lg-none">
                                <?php foreach ($expiredStudents as $student): ?>
                                    <?php $phone = preg_replace('/\D/', '', $student['parent_phone'] ?? '');
                                                if (strlen($phone) >= 8) { $wa = '/teacher/class/' . (int)$classId . '/student/' . (int)$student['idStudent'] . '/remind'; }
                                                else { $wa = null; }
                                    ?>
                                    <div class="card student-card mb-2 <?= !empty($student['is_terminated']) ? 'border-dark' : 'border-danger'; ?>"
                                         data-search="<?= htmlspecialchars(strtolower(($student['student_name'] ?? '') . ' ' . ($student['gRNumber'] ?? '') . ' ' . ($student['parent_name'] ?? ''))); ?>">
                                        <div class="card-body py-2 px-3">
                                            <div class="d-flex align-items-center gap-2">
                                                <div class="flex-grow-1 min-w-0">
                                                    <div class="text-truncate">
                                                        <strong><?= htmlspecialchars($student['student_name']); ?></strong>
                                                    </div>
                                                    <?php $fu = $followups[(int)$student['idStudent']] ?? null; ?>
                                                    <?php if ($fu): ?>
                                                        <div>
                                                            <!-- The badge is the button. Burying the form inside the
                                                                 collapsed row meant a teacher had to know to tap the
                                                                 chevron first, which nothing on screen told them. -->
                                                            <button type="button"
                                                                    class="badge bg-warning text-dark border-0 followup-open"
                                                                    data-bs-toggle="modal"
                                                                    data-bs-target="#followupModal<?= (int)$student['idStudent']; ?>">
                                                                <i class="fas fa-user-clock me-1"></i>Absent <?= (int)$fu['streak']; ?> in a row —
                                                                <span class="text-decoration-underline">tap to log follow-up</span>
                                                            </button>
                                                        </div>
                                                    <?php endif; ?>
                                                    <div class="small text-muted text-truncate">
                                                        <?= htmlspecialchars($student['gRNumber']); ?>
                                                        &middot;
                                                        <?php if (!empty($student['promoted_to_class'])): ?>
                                                            <span class="badge bg-primary">Promoted</span>
                                                        <?php elseif (!empty($student['is_terminated'])): ?>
                                                            <span class="badge bg-dark">Terminated</span>
                                                        <?php else: ?>
                                                            <span class="badge bg-danger">Expired</span>
                                                        <?php endif; ?>
                                                    </div>
                                                </div>
                                                <?php if ($wa): ?>
                                                    <a href="<?= $wa; ?>" target="_blank"
                                                       class="btn btn-success btn-sm flex-shrink-0" style="min-width:44px"
                                                       aria-label="WhatsApp"><i class="fab fa-whatsapp"></i></a>
                                                <?php endif; ?>
                                                <button class="btn btn-outline-secondary btn-sm flex-shrink-0" type="button"
                                                        data-bs-toggle="collapse"
                                                        data-bs-target="#stuE<?= (int)$student['idStudent']; ?>"
                                                        aria-label="Show details"><i class="fas fa-chevron-down"></i></button>
                                            </div>

                                            <div class="collapse mt-2" id="stuE<?= (int)$student['idStudent']; ?>">
                                                <div class="small text-muted mb-2">
                                                    <?php if (!empty($student['promoted_to_class'])): ?>
                                                        <div><i class="fas fa-arrow-right me-1"></i>Now in <?= htmlspecialchars($student['promoted_to_class']); ?></div>
                                                    <?php endif; ?>
                                                    <div><strong>Last subscription:</strong> <?= htmlspecialchars($student['last_subscription_name'] ?? 'N/A'); ?></div>
                                                    <?php if (!empty($student['idStudentSubscription'])): ?>
                                                        <div><strong>Period:</strong> <?= htmlspecialchars($fmtDate($student['last_subscription_start'] ?? null)); ?> to <?= htmlspecialchars($fmtDate($student['last_subscription_end'] ?? null)); ?></div>
                                                    <?php endif; ?>
                                                    <div><strong>Parent:</strong> <?= htmlspecialchars($student['parent_name'] ?? 'N/A'); ?></div>
                                                    <?php if (!empty($student['parent_phone'])): ?>
                                                        <div><strong>Contact:</strong> <a href="tel:<?= htmlspecialchars($student['parent_phone']); ?>"><?= htmlspecialchars($student['parent_phone']); ?></a></div>
                                                    <?php endif; ?>
                                                </div>
                                                <div class="student-card-actions">
                                                    <a href="/teacher/class/<?= $classId; ?>/student/<?= $student['idStudent']; ?>/profile" class="btn btn-sm btn-outline-secondary">Profile</a>
                                                    <button type="button" class="btn btn-sm btn-outline-success add-subscription-btn"
                                                            data-bs-toggle="modal" data-bs-target="#addSubscriptionModal"
                                                            data-student-id="<?= $student['idStudent']; ?>"
                                                            data-student-name="<?= htmlspecialchars($student['student_name']); ?>">
                                                        Add Subscription
                                                    </button>
                                                    <a href="/teacher/class/<?= $classId; ?>/student/<?= $student['idStudent']; ?>/payments" class="btn btn-sm btn-outline-primary">Payments</a>
                                                    <a href="/teacher/class/<?= $classId; ?>/student/<?= $student['idStudent']; ?>/attendance" class="btn btn-sm btn-outline-info">Attendance</a>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

        <!-- Section 1b: Terminated Students (collapsible) -->
        <?php if (!empty($terminatedStudents)): ?>
        <div class="mt-4 mb-2">
            <button class="btn btn-outline-dark w-100 text-start d-flex justify-content-between align-items-center"
                    type="button" data-bs-toggle="collapse" data-bs-target="#terminatedSection" aria-expanded="false">
                <span><i class="fas fa-user-slash me-2"></i>Terminated Students</span>
                <span class="badge bg-dark"><?= count($terminatedStudents); ?></span>
            </button>
            <div id="terminatedSection" class="collapse mt-3">
                <!-- Desktop Table -->
                <div class="d-none d-lg-block">
                    <table class="table table-hover table-sm">
                        <thead class="table-dark">
                            <tr>
                                <th><i class="fas fa-user me-2"></i>Student Name</th>
                                <th><i class="fas fa-id-card me-2"></i>GR</th>
                                <th><i class="fas fa-user-tie me-2"></i>Parent</th>
                                <th><i class="fas fa-calendar-times me-2"></i>Effective End</th>
                                <th class="text-center"><i class="fas fa-ellipsis-h me-2"></i>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($terminatedStudents as $ts): ?>
                                <?php
                                    $phone = preg_replace('/\D/', '', $ts['parent_phone'] ?? '');
                                    if (strlen($phone) >= 8) { $wa = '/teacher/class/' . (int)$classId . '/student/' . (int)$ts['idStudent'] . '/remind'; }
                                    else                           { $wa = null; }
                                ?>
                                <tr class="table-secondary">
                                    <td class="align-middle"><strong><?= htmlspecialchars($ts['student_name']); ?></strong></td>
                                    <td class="align-middle"><?= htmlspecialchars($ts['gRNumber']); ?></td>
                                    <td class="align-middle">
                                        <?= htmlspecialchars($ts['parent_name'] ?? 'N/A'); ?><br>
                                        <small class="text-muted"><?= htmlspecialchars($ts['parent_phone'] ?? ''); ?></small>
                                    </td>
                                    <td class="align-middle">
                                        <span class="badge bg-dark">
                                            <i class="fas fa-ban me-1"></i>
                                            <?= htmlspecialchars($ts['effective_end_date'] ?? 'N/A'); ?>
                                        </span>
                                    </td>
                                    <td class="text-center align-middle">
                                        <div class="btn-group">
                                            <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="dropdown" data-bs-display="static" aria-expanded="false">
                                                <i class="fas fa-ellipsis-v"></i>
                                            </button>
                                            <ul class="dropdown-menu dropdown-menu-end">
                                                <li><a class="dropdown-item" href="/teacher/class/<?= $classId; ?>/student/<?= $ts['idStudent']; ?>/profile">
                                                    <i class="fas fa-id-card me-2"></i>View / edit profile
                                                </a></li>
                                                <li><a class="dropdown-item" href="/teacher/class/<?= $classId; ?>/student/<?= $ts['idStudent']; ?>/payments">
                                                    <i class="fas fa-money-bill me-2"></i>Payments
                                                </a></li>
                                                <?php if ($wa): ?>
                                                <li><a class="dropdown-item" target="_blank" href="<?= $wa; ?>">
                                                    <i class="fab fa-whatsapp me-2"></i>WhatsApp
                                                </a></li>
                                                <?php endif; ?>
                                            </ul>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <!-- Mobile Cards -->
                <div class="d-lg-none">
                    <?php foreach ($terminatedStudents as $ts): ?>
                        <?php
                            $phone = preg_replace('/\D/', '', $ts['parent_phone'] ?? '');
                            if (strlen($phone) >= 8) { $wa = '/teacher/class/' . (int)$classId . '/student/' . (int)$ts['idStudent'] . '/remind'; }
                            else                        { $wa = null; }
                        ?>
                        <!-- Same accordion row as the Active and Past lists. Collapse ids are
                             stuT… so they cannot collide with stuA… or stuE… -->
                        <div class="card student-card mb-2 border-dark"
                             data-search="<?= htmlspecialchars(strtolower(($ts['student_name'] ?? '') . ' ' . ($ts['gRNumber'] ?? '') . ' ' . ($ts['parent_name'] ?? ''))); ?>">
                            <div class="card-body py-2 px-3">
                                <div class="d-flex align-items-center gap-2">
                                    <div class="flex-grow-1 min-w-0">
                                        <div class="text-truncate">
                                            <strong><?= htmlspecialchars($ts['student_name']); ?></strong>
                                        </div>
                                        <div class="small text-muted text-truncate">
                                            <?= htmlspecialchars($ts['gRNumber']); ?>
                                            &middot; <span class="badge bg-dark">Terminated</span>
                                        </div>
                                    </div>
                                    <?php if ($wa): ?>
                                        <a href="<?= $wa; ?>" target="_blank"
                                           class="btn btn-success btn-sm flex-shrink-0" style="min-width:44px"
                                           aria-label="WhatsApp"><i class="fab fa-whatsapp"></i></a>
                                    <?php endif; ?>
                                    <button class="btn btn-outline-secondary btn-sm flex-shrink-0" type="button"
                                            data-bs-toggle="collapse"
                                            data-bs-target="#stuT<?= (int)$ts['idStudent']; ?>"
                                            aria-label="Show details"><i class="fas fa-chevron-down"></i></button>
                                </div>

                                <div class="collapse mt-2" id="stuT<?= (int)$ts['idStudent']; ?>">
                                    <div class="small text-muted mb-2">
                                        <div><strong>Effective end:</strong> <?= htmlspecialchars($ts['effective_end_date'] ?? 'N/A'); ?></div>
                                        <div><strong>Parent:</strong> <?= htmlspecialchars($ts['parent_name'] ?? 'N/A'); ?></div>
                                        <?php if (!empty($ts['parent_phone'])): ?>
                                            <div><strong>Contact:</strong> <a href="tel:<?= htmlspecialchars($ts['parent_phone']); ?>"><?= htmlspecialchars($ts['parent_phone']); ?></a></div>
                                        <?php endif; ?>
                                    </div>
                                    <div class="student-card-actions">
                                        <a href="/teacher/class/<?= $classId; ?>/student/<?= $ts['idStudent']; ?>/profile" class="btn btn-sm btn-outline-secondary">Profile</a>
                                        <a href="/teacher/class/<?= $classId; ?>/student/<?= $ts['idStudent']; ?>/payments" class="btn btn-sm btn-outline-primary">Payments</a>
                                        <a href="/teacher/class/<?= $classId; ?>/student/<?= $ts['idStudent']; ?>/attendance" class="btn btn-sm btn-outline-info">Attendance</a>
                                    </div>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <!-- Section 2: Add New Student to this Class -->
        <hr class="my-4">
        <form action="/teacher/class/add-student" method="POST" class="add-student-form row g-3">
        <?= \App\Core\Csrf::field() ?>
            <input type="hidden" name="class_id" value="<?= $classId; ?>">
            <input type="hidden" id="selectedStudentId" name="student_id">

            <div class="col-md-6">
                <label for="studentSearch" class="form-label">Search Student (Name, GR, CPR)</label>
                <input type="text" class="form-control" id="studentSearch" placeholder="Type to search..." autocomplete="off">
                <div id="searchSuggestions" class="list-group mt-1" style="position: absolute; z-index: 100; width: 95%;"></div>
            </div>
            
            <div class="col-md-6">
                 <label for="subscription_id" class="form-label">Assign Subscription</label>
                 <select name="subscription_id" class="form-select" required>
                    <option value="">Select Subscription...</option>
                    <?php foreach ($availableSubscriptions as $sub): ?>
                        <option value="<?= $sub['idSubscription']; ?>"><?= htmlspecialchars($sub['name']); ?></option>
                    <?php endforeach; ?>
                 </select>
            </div>

            <div class="col-md-6">
                <label for="start_date" class="form-label">Start Date</label>
                <input type="date" class="form-control" name="start_date" value="<?= date('Y-m-d'); ?>" required>
            </div>
            <div class="col-md-6">
                <label for="end_date" class="form-label">End Date</label>
                <input type="date" class="form-control" name="end_date" value="<?= date('Y-m-d', strtotime('+1 year')); ?>" required>
            </div>
            
            <div class="col-12">
                <button type="submit" class="btn btn-success" id="addStudentBtn" disabled>
                    <i class="fas fa-user-plus me-2"></i> Add Student to Class
                </button>
            </div>
        </form>
</div>
<div class="modal fade" id="addSubscriptionModal" tabindex="-1" aria-labelledby="addSubscriptionModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="addSubscriptionModalLabel">Add Subscription for <span id="modalStudentName"></span></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form action="/teacher/class/add-student" method="POST">
        <?= \App\Core\Csrf::field() ?>
                <div class="modal-body">
                    <input type="hidden" name="class_id" value="<?= $classId; ?>">
                    <input type="hidden" id="modalStudentId" name="student_id">
                    
                    <div class="mb-3">
                         <label for="modal_subscription_id" class="form-label">Assign Subscription</label>
                         <select name="subscription_id" id="modal_subscription_id" class="form-select" required>
                            <option value="">Select Subscription...</option>
                            <?php foreach ($availableSubscriptions as $sub): ?>
                                <option value="<?= $sub['idSubscription']; ?>"><?= htmlspecialchars($sub['name']); ?></option>
                            <?php endforeach; ?>
                         </select>
                    </div>

                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="modal_start_date" class="form-label">Start Date</label>
                            <input type="date" class="form-control" id="modal_start_date" name="start_date" value="<?= date('Y-m-d'); ?>" required>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label for="modal_end_date" class="form-label">End Date</label>
                            <input type="date" class="form-control" id="modal_end_date" name="end_date" value="<?= date('Y-m-d', strtotime('+1 year')); ?>" required>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                    <button type="submit" class="btn btn-success">Save Subscription</button>
                </div>
            </form>
        </div>
    </div>
</div>
<script>
document.addEventListener('DOMContentLoaded', function() {
    const searchInput = document.getElementById('studentSearch');
    const suggestionsContainer = document.getElementById('searchSuggestions');
    const selectedStudentIdInput = document.getElementById('selectedStudentId');
    const addStudentBtn = document.getElementById('addStudentBtn');
    let searchTimeout;

    searchInput.addEventListener('input', function() {
        const query = this.value;
        addStudentBtn.disabled = true; // Disable button while searching
        selectedStudentIdInput.value = '';

        clearTimeout(searchTimeout);
        if (query.length < 2) {
            suggestionsContainer.innerHTML = '';
            return;
        }

        searchTimeout = setTimeout(() => {
            fetch(`/teacher/students/search?q=${encodeURIComponent(query)}&class_id=<?= $classId; ?>`)
                .then(response => response.json())
                .then(data => {
                    suggestionsContainer.innerHTML = '';
                    data.forEach(student => {
                        const item = document.createElement('a');
                        item.href = '#';
                        item.className = 'list-group-item list-group-item-action';
                        item.textContent = `${student.name} (GR: ${student.gRNumber})`;
                        item.dataset.studentId = student.idStudent;
                        
                        item.addEventListener('click', function(e) {
                            e.preventDefault();
                            searchInput.value = this.textContent;
                            selectedStudentIdInput.value = this.dataset.studentId;
                            addStudentBtn.disabled = false; // Enable button
                            suggestionsContainer.innerHTML = '';
                        });
                        suggestionsContainer.appendChild(item);
                    });
                });
        }, 300);
    });

      const addSubscriptionModal = document.getElementById('addSubscriptionModal');
    if (addSubscriptionModal) {
        addSubscriptionModal.addEventListener('show.bs.modal', function (event) {
            // Button that triggered the modal
            const button = event.relatedTarget;
            
            // Extract info from data-* attributes
            const studentId = button.getAttribute('data-student-id');
            const studentName = button.getAttribute('data-student-name');
            
            // Update the modal's content
            const modalTitle = addSubscriptionModal.querySelector('#modalStudentName');
            const modalStudentIdInput = addSubscriptionModal.querySelector('#modalStudentId');
            
            modalTitle.textContent = studentName;
            modalStudentIdInput.value = studentId;
        });
    }
});
</script>