<?php
/**
 * @var array $report, $summary
 * @var string $filter
 * @var bool $onlyMerge
 */
$badge = [
    'identical' => ['bg-danger',            'Same name'],
    'likely'    => ['bg-warning text-dark', 'Almost certainly'],
    'possible'  => ['bg-info text-dark',    'Possibly'],
    'different' => ['bg-secondary',         'Names differ — check'],
];
?>

<div class="container-fluid">
    <div class="card">
        <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-3">
            <h5 class="mb-0"><i class="fas fa-user-group me-2"></i>Duplicate Student Records</h5>
            <div class="d-flex flex-wrap gap-2 flex-shrink-0">
                <a href="/admin/data-health" class="btn btn-sm btn-outline-light">
                    <i class="fas fa-arrow-left me-1"></i>Data Health
                </a>
                <a href="/admin/data-health/duplicate-students/download" class="btn btn-sm btn-outline-light">
                    <i class="fas fa-file-csv me-1"></i>Download CSV
                </a>
            </div>
        </div>
        <div class="card-body">

            <div class="row g-3 mb-4">
                <div class="col-6 col-lg-3">
                    <div class="border rounded p-3 h-100">
                        <div class="text-muted small text-uppercase">Duplicate groups</div>
                        <div class="fs-4 fw-bold"><?= (int)$summary['groups'] ?></div>
                    </div>
                </div>
                <div class="col-6 col-lg-3">
                    <div class="border rounded p-3 h-100">
                        <div class="text-muted small text-uppercase">Records involved</div>
                        <div class="fs-4 fw-bold"><?= (int)$summary['records'] ?></div>
                    </div>
                </div>
                <div class="col-6 col-lg-3">
                    <div class="border rounded p-3 h-100">
                        <div class="text-muted small text-uppercase">Need a real merge</div>
                        <div class="fs-4 fw-bold text-danger"><?= (int)$summary['needs_merge'] ?></div>
                    </div>
                </div>
                <div class="col-6 col-lg-3">
                    <div class="border rounded p-3 h-100">
                        <div class="text-muted small text-uppercase">Extra copy is empty</div>
                        <div class="fs-4 fw-bold text-success"><?= (int)$summary['retire'] ?></div>
                    </div>
                </div>
            </div>

            <form method="GET" action="/admin/data-health/duplicate-students" class="filter-bar">
                <div class="filter-field filter-field--wide">
                    <label for="confidence" class="form-label">How sure the names match</label>
                    <select class="form-select" id="confidence" name="confidence">
                        <option value="">All groups</option>
                        <?php foreach ($badge as $k => [$cls, $label]): ?>
                            <option value="<?= $k ?>" <?= $filter === $k ? 'selected' : '' ?>>
                                <?= htmlspecialchars($label) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="filter-field filter-field--wide">
                    <label class="form-label">Show</label>
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" role="switch"
                               id="needs_merge" name="needs_merge" value="1" <?= $onlyMerge ? 'checked' : '' ?>>
                        <label class="form-check-label" for="needs_merge">Only ones needing a merge</label>
                    </div>
                </div>
                <div class="filter-actions">
                    <button type="submit" class="btn btn-primary filter-btn-align">
                        <i class="fas fa-filter me-1"></i>Apply
                    </button>
                    <a href="/admin/data-health/duplicate-students" class="btn btn-secondary filter-btn-align">
                        <i class="fas fa-times me-1"></i>Clear
                    </a>
                </div>
            </form>

            <div class="small text-muted mt-2 mb-3">
                <i class="fas fa-circle-info me-1"></i>
                Nothing here changes any record. A shared CPR is not proof on its own &mdash;
                siblings are often entered under one parent's number &mdash; so check the names
                before merging. Billing follows the <strong>subscription</strong>, not the student
                record: a duplicate with a live subscription keeps generating arrears even after
                the student record is deactivated.
            </div>

            <hr>

            <?php if (empty($report)): ?>
                <div class="alert alert-success text-center">
                    <i class="fas fa-check-circle me-2"></i>No duplicate student records match this filter.
                </div>
            <?php else: ?>
                <?php foreach ($report as $i => $g): ?>
                    <?php [$cls, $label] = $badge[$g['agreement']] ?? ['bg-secondary', $g['agreement']]; ?>
                    <div class="card mb-3">
                        <div class="card-header bg-light d-flex flex-wrap justify-content-between align-items-center gap-2">
                            <div>
                                <strong>Group <?= $i + 1 ?></strong>
                                <span class="text-muted ms-2"><?= htmlspecialchars($g['reason']) ?></span>
                            </div>
                            <div class="d-flex gap-2">
                                <span class="badge <?= $cls ?>"><?= htmlspecialchars($label) ?></span>
                                <?php if ($g['needs_merge']): ?>
                                    <span class="badge bg-danger">Needs a merge</span>
                                <?php else: ?>
                                    <span class="badge bg-success">Extra copy is empty</span>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="table-responsive">
                            <table class="table table-sm align-middle mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th>GR</th>
                                        <th>Name</th>
                                        <th>Created</th>
                                        <th class="text-end">Live subs</th>
                                        <th class="text-end">Rows</th>
                                        <th class="text-end">Paid</th>
                                        <th>Carries</th>
                                        <th>Verdict</th>
                                        <th></th>
                                    </tr>
                                </thead>
                                <tbody>
                                <?php foreach ($g['records'] as $r): ?>
                                    <?php $isKeep = (int)$r['idStudent'] === $g['keep']; ?>
                                    <tr class="<?= $isKeep ? 'table-success' : '' ?>">
                                        <td><strong><?= htmlspecialchars((string)$r['gRNumber']) ?></strong></td>
                                        <td>
                                            <?= htmlspecialchars(trim((string)$r['name'])) ?>
                                            <?php if (!empty($r['archived'])): ?>
                                                <span class="badge bg-secondary ms-1" title="Parked by an earlier cleanup">archived</span>
                                            <?php endif; ?>
                                        </td>
                                        <td><small><?= htmlspecialchars(substr((string)$r['creation_date'], 0, 10)) ?></small></td>
                                        <td class="text-end <?= ((int)$r['live_subs'] > 0 && !$isKeep) ? 'text-danger fw-bold' : '' ?>">
                                            <?= (int)$r['live_subs'] ?>
                                        </td>
                                        <td class="text-end"><?= (int)$r['rows_total'] ?></td>
                                        <td class="text-end"><?= APP_CURRENCY_SYMBOL . number_format((float)$r['paid'], 3) ?></td>
                                        <td>
                                            <small class="text-muted">
                                                <?php if ($r['counts']): ?>
                                                    <?= htmlspecialchars(implode(', ', array_map(
                                                        static fn($t, $n) => "$t: $n",
                                                        array_keys($r['counts']),
                                                        $r['counts']))) ?>
                                                <?php else: ?>&mdash;<?php endif; ?>
                                            </small>
                                        </td>
                                        <td>
                                            <?php if ($isKeep): ?>
                                                <span class="badge bg-success">Keep</span>
                                            <?php elseif ((int)$r['rows_total'] === 0): ?>
                                                <span class="badge bg-secondary">Retire &mdash; carries nothing</span>
                                            <?php else: ?>
                                                <span class="badge bg-warning text-dark">Merge &mdash; carries data</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-end text-nowrap">
                                            <a href="/admin/fees/student/<?= (int)$r['idStudent'] ?>"
                                               class="btn btn-sm btn-outline-primary">Open</a>
                                            <?php if (!$isKeep): ?>
                                                <a href="/admin/data-health/merge?source=<?= (int)$r['idStudent'] ?>&amp;target=<?= (int)$g['keep'] ?>"
                                                   class="btn btn-sm btn-outline-danger"
                                                   title="Merge this record into the one marked Keep">
                                                    <i class="fas fa-code-merge"></i> Merge
                                                </a>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>

        </div>
    </div>
</div>
