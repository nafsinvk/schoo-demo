<?php /** Subjects for a class, and who usually teaches each. */ ?>
<div class="container-fluid px-0">
  <div class="mb-4">
    <h4 class="mb-1">Subjects</h4>
    <p class="text-muted mb-0">
      What each class is taught, and who usually teaches it. The timetable fills the
      teacher in from here, so you only change a slot when somebody is covering.
    </p>
  </div>

  <?php if ($msg = \App\Core\Session::flash('message')): ?>
    <div class="alert alert-success"><?= htmlspecialchars($msg) ?></div>
  <?php endif; ?>
  <?php if ($err = \App\Core\Session::flash('error')): ?>
    <div class="alert alert-danger"><?= htmlspecialchars($err) ?></div>
  <?php endif; ?>

  <div class="card mb-3">
    <div class="card-body">
      <form method="GET" action="/admin/subjects" class="row g-2 align-items-end">
        <div class="col-md-5">
          <label for="class_id" class="form-label">Class</label>
          <select name="class_id" id="class_id" class="form-select" onchange="this.form.submit()">
            <?php foreach ($allClasses as $c): ?>
              <option value="<?= (int) $c['idClasses']; ?>"
                <?= (int) $c['idClasses'] === (int) $selectedClassId ? 'selected' : ''; ?>>
                <?= htmlspecialchars($c['name']); ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
      </form>
    </div>
  </div>

  <?php if (!$selectedClass): ?>
    <div class="alert alert-light border">No classes yet. Add one first.</div>
  <?php else: ?>
    <div class="card">
      <div class="card-body">
        <form method="POST" action="/admin/subjects/save">
          <?= \App\Core\Csrf::field() ?>
          <input type="hidden" name="class_id" value="<?= (int) $selectedClassId; ?>">

          <div class="table-responsive">
            <table class="table align-middle">
              <thead>
                <tr>
                  <th style="min-width:240px;">Subject</th>
                  <th style="min-width:260px;">Usual teacher</th>
                  <th class="text-end" style="width:1%;"></th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($subjects as $s): ?>
                  <tr>
                    <td>
                      <input type="text" class="form-control"
                             name="subject[<?= (int) $s['idSubject']; ?>][name]"
                             value="<?= htmlspecialchars($s['name']); ?>" required>
                    </td>
                    <td>
                      <?php
                          /* A subject can be assigned to somebody who has since left, or
                             whose staff record has no status. They are not in the active
                             list, so without this the dropdown would fall back to "Not
                             set" and simply saving the page would clear the assignment
                             without anyone touching that row. 54 subjects were in that
                             state when this screen was written. */
                          $assigned = (int) ($s['idStaff'] ?? 0);
                          $inList   = false;
                          foreach ($allActiveStaff as $st) {
                              if ((int) $st['idStaff'] === $assigned) { $inList = true; break; }
                          }
                      ?>
                      <select class="form-select" name="subject[<?= (int) $s['idSubject']; ?>][idStaff]">
                        <option value="">— Not set —</option>
                        <?php if ($assigned && !$inList): ?>
                          <option value="<?= $assigned; ?>" selected>
                            <?= htmlspecialchars($s['teacher_name'] ?? 'Staff #' . $assigned); ?> (no longer active)
                          </option>
                        <?php endif; ?>
                        <?php foreach ($allActiveStaff as $st): ?>
                          <option value="<?= (int) $st['idStaff']; ?>"
                            <?= $assigned === (int) $st['idStaff'] ? 'selected' : ''; ?>>
                            <?= htmlspecialchars($st['name']); ?>
                          </option>
                        <?php endforeach; ?>
                      </select>
                    </td>
                    <td class="text-end">
                      <a class="btn btn-sm btn-outline-danger"
                         href="/admin/subjects/retire/<?= (int) $s['idSubject']; ?>"
                         onclick="return confirm('Remove <?= htmlspecialchars(addslashes($s['name'])); ?> from <?= htmlspecialchars(addslashes($selectedClass['name'])); ?>?\n\nTimetable slots already using it keep the name they were saved with.');">
                        Remove
                      </a>
                    </td>
                  </tr>
                <?php endforeach; ?>

                <!-- The blank row, so adding a subject is not a second screen. -->
                <tr class="table-light">
                  <td>
                    <input type="text" class="form-control" name="new_subject[name]"
                           placeholder="Add a subject&hellip;">
                  </td>
                  <td>
                    <select class="form-select" name="new_subject[idStaff]">
                      <option value="">— Not set —</option>
                      <?php foreach ($allActiveStaff as $st): ?>
                        <option value="<?= (int) $st['idStaff']; ?>"><?= htmlspecialchars($st['name']); ?></option>
                      <?php endforeach; ?>
                    </select>
                  </td>
                  <td></td>
                </tr>
              </tbody>
            </table>
          </div>

          <?php if (!$subjects): ?>
            <p class="text-muted small">
              This class has no subjects yet, so its timetable has nothing to choose from.
              Add the first one above.
            </p>
          <?php endif; ?>

          <div class="text-end">
            <a href="/admin/timetable?class_id=<?= (int) $selectedClassId; ?>" class="btn btn-secondary">
              Go to timetable
            </a>
            <button type="submit" class="btn btn-primary">Save subjects</button>
          </div>
        </form>
      </div>
    </div>
  <?php endif; ?>
</div>
