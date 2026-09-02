<?php /** Curriculum streams. */ ?>
<div class="container-fluid px-0">
  <div class="mb-4">
    <h4 class="mb-1">Streams</h4>
    <p class="text-muted mb-0">
      The curricula this school runs. Most schools have one and can ignore this page —
      the class form only asks which stream a class belongs to when there is more than one.
    </p>
  </div>

  <?php if ($msg = \App\Core\Session::flash('message')): ?>
    <div class="alert alert-success"><?= htmlspecialchars($msg) ?></div>
  <?php endif; ?>
  <?php if ($err = \App\Core\Session::flash('error')): ?>
    <div class="alert alert-danger"><?= htmlspecialchars($err) ?></div>
  <?php endif; ?>

  <div class="card">
    <div class="card-body">
      <form method="POST" action="/admin/streams/save">
        <?= \App\Core\Csrf::field() ?>
        <div class="table-responsive">
          <table class="table align-middle">
            <thead>
              <tr>
                <th style="min-width:240px;">Stream</th>
                <th style="min-width:150px;">Short name</th>
                <th style="width:1%;" class="text-nowrap">Classes</th>
                <th style="width:1%;"></th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($streams as $s): ?>
                <tr<?= $s['is_active'] ? '' : ' class="text-muted"'; ?>>
                  <td>
                    <input type="text" class="form-control"
                           name="stream[<?= (int) $s['idStream']; ?>][name]"
                           value="<?= htmlspecialchars($s['name']); ?>" required>
                  </td>
                  <td>
                    <input type="text" class="form-control"
                           name="stream[<?= (int) $s['idStream']; ?>][short_name]"
                           value="<?= htmlspecialchars((string) $s['short_name']); ?>"
                           placeholder="e.g. CBSE" maxlength="12">
                  </td>
                  <td class="text-center"><?= (int) $s['class_count']; ?></td>
                  <td class="text-end">
                    <?php if ($s['is_active']): ?>
                      <a class="btn btn-sm btn-outline-danger"
                         href="/admin/streams/retire/<?= (int) $s['idStream']; ?>"
                         onclick="return confirm('Remove <?= htmlspecialchars(addslashes($s['name'])); ?>?');">
                        Remove
                      </a>
                    <?php else: ?>
                      <span class="badge bg-secondary">Retired</span>
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; ?>

              <tr class="table-light">
                <td><input type="text" class="form-control" name="new_stream[name]" placeholder="Add a stream&hellip;"></td>
                <td><input type="text" class="form-control" name="new_stream[short_name]" placeholder="Short name" maxlength="12"></td>
                <td></td><td></td>
              </tr>
            </tbody>
          </table>
        </div>

        <p class="text-muted small">
          The short name is only used as a prefix on class names when a school runs more
          than one stream, so “Grade 7A” becomes “CBSE Grade 7A” and stays unambiguous.
        </p>

        <div class="text-end">
          <button type="submit" class="btn btn-primary">Save streams</button>
        </div>
      </form>
    </div>
  </div>
</div>
