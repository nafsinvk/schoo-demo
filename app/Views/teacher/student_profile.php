<?php
/**
 * The teacher's view of one student.
 *
 * Shows the profile and offers only the fields a teacher may correct: the child's name,
 * how to reach the parent, and transport. Fees, GR number and subscriptions belong to
 * the office and are not on this form.
 *
 * @var array $student, $class
 * @var int $classId
 * @var bool|null $planHasTransport
 * @var bool $hasPhoto
 */
$appBar = [
    'title'    => 'Student',
    'subtitle' => $student['name'] ?? '',
    'back'     => '/teacher/class/' . (int)$classId,
    'actions'  => [
        ['label' => 'Payments',   'href' => '/teacher/class/' . (int)$classId . '/student/' . (int)$student['idStudent'] . '/payments',   'icon' => 'fa-money-bill'],
        ['label' => 'Attendance', 'href' => '/teacher/class/' . (int)$classId . '/student/' . (int)$student['idStudent'] . '/attendance', 'icon' => 'fa-chart-line'],
    ],
];

// A transport plan forces the marker on, exactly as on the admin screen.
$lockedOn = ($planHasTransport === true);
$isOn     = $lockedOn || !empty($student['transport']);
?>
<div class="tp-page">

    <?php if (!empty($message)): ?>
        <div class="alert alert-success"><i class="fas fa-check-circle me-2"></i><?= htmlspecialchars($message); ?></div>
    <?php endif; ?>
    <?php if (!empty($error)): ?>
        <div class="alert alert-danger"><i class="fas fa-circle-exclamation me-2"></i><?= htmlspecialchars($error); ?></div>
    <?php endif; ?>

    <div class="card mb-3">
        <div class="card-body d-flex align-items-center gap-3">
            <?php \App\Core\View::renderComponent('student_photo', [
                'studentId' => (int)$student['idStudent'],
                'canEdit'   => true,
                'hasPhoto'  => !empty($hasPhoto),
                'size'      => 96,
                'name'      => $student['name'] ?? 'Student',
            ]); ?>
            <div class="min-w-0">
                <h5 class="mb-1 text-truncate"><?= htmlspecialchars($student['name'] ?? ''); ?></h5>
                <div class="small text-muted">
                    GR <?= htmlspecialchars($student['gRNumber'] ?? '—'); ?>
                    <?php if (!empty($class['name'])): ?>
                        &middot; <?= htmlspecialchars($class['name']); ?>
                    <?php endif; ?>
                </div>
                <div class="small text-muted">Tap the camera to add or change the photo.</div>
            </div>
        </div>
    </div>

    <form method="POST" action="/teacher/class/<?= (int)$classId ?>/student/<?= (int)$student['idStudent'] ?>/profile">
        <?= \App\Core\Csrf::field() ?>

        <div class="card mb-3">
            <div class="card-header"><i class="fas fa-user me-2"></i>Student</div>
            <div class="card-body">
                <label for="student_name" class="form-label fw-semibold">Name</label>
                <input type="text" class="form-control" id="student_name" name="student_name" required
                       value="<?= htmlspecialchars($student['name'] ?? ''); ?>">
            </div>
        </div>

        <div class="card mb-3">
            <div class="card-header"><i class="fas fa-address-book me-2"></i>Parent contact</div>
            <div class="card-body">
                <div class="mb-3">
                    <label for="parent_phone" class="form-label fw-semibold">Phone</label>
                    <input type="tel" class="form-control" id="parent_phone" name="parent_phone"
                           value="<?= htmlspecialchars($student['parent_phone'] ?? ''); ?>">
                </div>
                <div class="mb-3">
                    <label for="parent_whatsapp" class="form-label fw-semibold">WhatsApp</label>
                    <input type="tel" class="form-control" id="parent_whatsapp" name="parent_whatsapp"
                           value="<?= htmlspecialchars($student['whatsapp'] ?? ''); ?>">
                    <div class="form-text">Fee reminders are sent to this number.</div>
                </div>
                <div>
                    <label for="parent_email" class="form-label fw-semibold">E-mail</label>
                    <input type="email" class="form-control" id="parent_email" name="parent_email"
                           value="<?= htmlspecialchars($student['parent_email'] ?? ''); ?>">
                </div>
            </div>
        </div>

        <div class="card mb-3">
            <div class="card-header"><i class="fas fa-bus me-2"></i>Transport</div>
            <div class="card-body">
                <div class="form-check form-switch">
                    <input class="form-check-input" type="checkbox" role="switch"
                           id="student_transport" name="student_transport" value="1"
                           <?= $isOn ? 'checked' : '' ?>
                           <?= $lockedOn ? 'onclick="return false;" aria-readonly="true"' : '' ?>>
                    <label class="form-check-label" for="student_transport">
                        Uses the school bus
                        <?php if ($lockedOn): ?>
                            <i class="fas fa-lock ms-1 text-muted" title="Set by the subscription"></i>
                        <?php endif; ?>
                    </label>
                </div>
                <?php if ($lockedOn): ?>
                    <div class="form-text">
                        <i class="fas fa-circle-info me-1"></i>
                        Their subscription <strong>includes transport</strong>, so this cannot be switched
                        off here. Ask the office to move them to a plan without transport first.
                    </div>
                <?php endif; ?>

                <div class="mt-3">
                    <label for="student_bus_stop" class="form-label fw-semibold">Bus stop</label>
                    <input type="text" class="form-control" id="student_bus_stop" name="student_bus_stop"
                           value="<?= htmlspecialchars($student['bus_stop'] ?? ''); ?>"
                           placeholder="Pick-up point">
                </div>
            </div>
        </div>

        <button type="submit" class="btn btn-primary w-100 mb-4" style="min-height:48px">
            <i class="fas fa-floppy-disk me-2"></i>Save changes
        </button>
    </form>
</div>
