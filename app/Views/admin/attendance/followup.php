<?php
/**
 * Continuous absences, and whether anyone acted on them.
 *
 * @var array $rows, $classes
 * @var int $threshold
 * @var int|null $classId
 * @var string $status
 * @var int $notFollowedUp
 */
?>
<div class="container-fluid py-4">

    <div class="d-flex justify-content-between align-items-center mb-3">
        <h4 class="mb-0"><i class="fas fa-user-clock me-2"></i>Absence Follow-up</h4>
    </div>

    <?php if (!empty($message)): ?>
        <div class="alert alert-success"><?= htmlspecialchars($message); ?></div>
    <?php endif; ?>

    <div class="alert alert-secondary d-flex align-items-start gap-2">
        <i class="fas fa-circle-info mt-1"></i>
        <div>
            Students whose most recent classes were <strong>all absences</strong>, counted back
            from the last register their teacher marked. Teachers see the same students badged
            on their roster and clear the badge by writing what they did &mdash; that note is
            the <em>Follow-up</em> column here. A run counts again from scratch the moment the
            child attends.
        </div>
    </div>

    <form method="GET" action="/admin/attendance/follow-up" class="filter-bar mb-3">
        <div class="filter-field">
            <label for="streak" class="form-label">Absent in a row</label>
            <select class="form-select mb-0" id="streak" name="streak">
                <?php foreach ([2, 3, 4, 5, 6, 8, 10] as $n): ?>
                    <option value="<?= $n ?>" <?= $threshold === $n ? 'selected' : '' ?>><?= $n ?> or more</option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="filter-field">
            <label for="class_id" class="form-label">Class</label>
            <select class="form-select mb-0" id="class_id" name="class_id">
                <option value="">All classes</option>
                <?php foreach ($classes as $c): ?>
                    <option value="<?= (int)$c['idClasses'] ?>" <?= $classId === (int)$c['idClasses'] ? 'selected' : '' ?>>
                        <?= htmlspecialchars($c['name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="filter-field">
            <label for="status" class="form-label">Follow-up</label>
            <select class="form-select mb-0" id="status" name="status">
                <option value="">Everyone</option>
                <option value="pending" <?= $status === 'pending' ? 'selected' : '' ?>>Not followed up</option>
                <option value="done"    <?= $status === 'done'    ? 'selected' : '' ?>>Followed up</option>
            </select>
        </div>
        <div class="filter-actions">
            <button class="btn btn-primary" type="submit"><i class="fas fa-filter me-1"></i>Apply</button>
            <a href="/admin/attendance/follow-up" class="btn btn-outline-secondary">
                <i class="fas fa-rotate-left me-1"></i>Reset
            </a>
        </div>
    </form>

    <?php if (empty($rows)): ?>
        <div class="alert alert-success text-center mb-0">
            <i class="fas fa-circle-check me-2"></i>
            No student has missed <?= (int)$threshold ?> classes in a row under this filter.
        </div>
    <?php else: ?>

        <p class="small text-muted">
            <?= count($rows) ?> student<?= count($rows) === 1 ? '' : 's' ?> listed.
            <?php if ($notFollowedUp > 0): ?>
                <strong class="text-danger"><?= $notFollowedUp ?></strong> with no follow-up recorded.
            <?php endif; ?>
        </p>

        <div class="card shadow-sm">
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>GR</th>
                                <th>Student</th>
                                <th>Class</th>
                                <th class="text-center">Absent in a row</th>
                                <th>Period missed</th>
                                <th>Parent</th>
                                <th>Follow-up</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($rows as $r): ?>
                            <tr class="<?= $r['followed_up'] ? '' : 'table-warning' ?>">
                                <td class="text-nowrap"><strong><?= htmlspecialchars((string)$r['gRNumber']) ?></strong></td>
                                <td><?= htmlspecialchars((string)$r['student_name']) ?></td>
                                <td class="small">
                                    <?= htmlspecialchars((string)$r['class_name']) ?>
                                    <?php if (!empty($r['teacher_names'])): ?>
                                        <span class="d-block text-muted"><?= htmlspecialchars((string)$r['teacher_names']) ?></span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-center">
                                    <span class="badge <?= $r['streak'] >= 5 ? 'bg-danger' : 'bg-warning text-dark' ?>">
                                        <?= (int)$r['streak'] ?>
                                    </span>
                                </td>
                                <td class="small text-nowrap">
                                    <?= htmlspecialchars(date('j M Y', strtotime($r['first_absent_date']))) ?>
                                    &ndash; <?= htmlspecialchars(date('j M Y', strtotime($r['last_absent_date']))) ?>
                                </td>
                                <td class="small">
                                    <?= htmlspecialchars((string)$r['parent_name']) ?>
                                    <?php if (!empty($r['parent_phone'])): ?>
                                        <a class="d-block" href="tel:<?= htmlspecialchars((string)$r['parent_phone']) ?>">
                                            <?= htmlspecialchars((string)$r['parent_phone']) ?>
                                        </a>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($r['followed_up']): ?>
                                        <div class="small"><?= nl2br(htmlspecialchars((string)$r['comment'])) ?></div>
                                        <div class="small text-muted mt-1">
                                            <i class="fas fa-user-check me-1"></i>
                                            <?= htmlspecialchars((string)($r['closed_by_name'] ?? 'a teacher')) ?>
                                            <?php if (!empty($r['closed_at'])): ?>
                                                &middot; <?= htmlspecialchars(date('j M Y', strtotime($r['closed_at']))) ?>
                                            <?php endif; ?>
                                        </div>
                                    <?php else: ?>
                                        <span class="badge bg-danger">
                                            <i class="fas fa-triangle-exclamation me-1"></i>Teacher did not follow up
                                        </span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    <?php endif; ?>
</div>
