<?php
/**
 * The teacher's home screen.
 *
 * Built as a stack of self-contained tiles rather than Bootstrap list items: the shared
 * .list-group-item styling turns any <h5> into a full-bleed dark banner, which fell apart
 * the moment a status chip was put beside the title. This markup owns its own classes
 * (see css/teacher-mobile.css, "Class tiles") so it lays out predictably on a phone.
 *
 * @var array $classes
 */
$appBar = ['title' => 'My Classes'];   // home screen: the bar shows the brand lockup
?>

<div class="teacher-home">

    <!-- The app bar carries the logo on this screen, so the page names itself here. -->
    <h1 class="teacher-home-head">My Classes</h1>

    <?php if (empty($classes)): ?>
        <div class="alert alert-info">
            <i class="fas fa-info-circle me-2"></i>You are not currently assigned to any classes.
        </div>
    <?php else: ?>
        <?php foreach ($classes as $class): ?>
            <?php
                $marked   = (int)($class['marked_today'] ?? 0);
                $heads    = (int)($class['active_students'] ?? 0);
                $markedAt = $class['marked_at'] ?? null;
                $id       = (int)$class['idClasses'];
            ?>
            <section class="class-tile">
                <!-- The name gets the whole line. Sharing it with the status chip left
                     a two-word column that wrapped mid-name on any real class title. -->
                <h2 class="class-tile-name"><?= htmlspecialchars($class['name']); ?></h2>

                <?php $fuCount = (int)($class['followup_count'] ?? 0); ?>
                <?php if ($fuCount > 0): ?>
                    <?php // Surfaced on the home screen so a teacher does not have to open
                          // each class to discover somebody has stopped coming. ?>
                    <a class="class-followup-chip" href="/teacher/class/<?= $id; ?>">
                        <i class="fas fa-user-clock"></i>
                        <?= $fuCount; ?> need<?= $fuCount === 1 ? 's' : ''; ?> following up
                    </a>
                <?php endif; ?>

                <div class="class-tile-meta">
                    <span class="class-tile-count">
                        <i class="fas fa-users"></i>
                        <?= $heads; ?> student<?= $heads === 1 ? '' : 's'; ?>
                    </span>
                    <?php if ($marked > 0): ?>
                        <span class="class-chip class-chip-done">
                            <i class="fas fa-check"></i>
                            <?= $markedAt
                                ? 'Done ' . htmlspecialchars(date('g:i a', strtotime($markedAt)))
                                : 'Done'; ?>
                        </span>
                    <?php else: ?>
                        <span class="class-chip class-chip-todo">
                            <i class="fas fa-clock"></i>Not taken today
                        </span>
                    <?php endif; ?>
                </div>

                <a href="/teacher/attendance/<?= $id; ?>" class="class-primary-btn">
                    <i class="fas fa-clipboard-check"></i>
                    <?= $marked > 0 ? 'Update attendance' : 'Take attendance'; ?>
                </a>

                <div class="class-quick-row">
                    <a href="/teacher/class/<?= $id; ?>">
                        <i class="fas fa-users"></i><span>Students</span>
                    </a>
                    <a href="/teacher/class/<?= $id; ?>/pending">
                        <i class="fas fa-clock"></i><span>Fees</span>
                    </a>
                    <a href="/teacher/attendance-view/<?= $id; ?>">
                        <i class="fas fa-calendar-check"></i><span>Records</span>
                    </a>
                </div>
            </section>
        <?php endforeach; ?>
    <?php endif; ?>

</div>
