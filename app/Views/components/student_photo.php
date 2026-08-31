<?php
/**
 * Student photograph: shows it, and (for those allowed) replaces it.
 *
 * Include with:
 *   View::renderComponent('student_photo', [
 *       'studentId' => 123,
 *       'canEdit'   => true,       // admins and the student's own teachers
 *       'size'      => 120,        // rendered px; the file itself is always 512
 *       'name'      => 'Aisha',    // for the alt text
 *   ]);
 *
 * The <img> points at /students/{id}/photo, which is the only route that serves one.
 * The file lives outside the document root, so there is no URL to share with anyone who
 * is not entitled to it — see App\Services\StudentPhotoService.
 *
 * @var int $studentId
 * @var bool $canEdit
 * @var int $size
 * @var string $name
 */
$size      = $size ?? 120;
$canEdit   = $canEdit ?? false;
$name      = $name ?? 'Student';
$widgetId  = 'sp' . $studentId;
// Cache-buster so a replaced photo is not served from the browser's copy of the old one.
$src = '/students/' . (int)$studentId . '/photo?v=' . urlencode((string)($photoVersion ?? time()));
?>
<div class="student-photo" style="--sp-size: <?= (int)$size ?>px">
    <img src="<?= htmlspecialchars($src) ?>"
         alt="Photo of <?= htmlspecialchars($name) ?>"
         class="student-photo-img" width="<?= (int)$size ?>" height="<?= (int)$size ?>">

    <?php if ($canEdit): ?>
        <button type="button" class="student-photo-edit" title="Change photo"
                data-bs-toggle="modal" data-bs-target="#photoModal<?= $widgetId ?>">
            <i class="fas fa-camera"></i>
        </button>

        <!-- Cropper. Kept in a modal so the same widget works on a crowded profile page. -->
        <div class="modal fade" id="photoModal<?= $widgetId ?>" tabindex="-1" aria-hidden="true">
          <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
              <div class="modal-header">
                <h5 class="modal-title"><i class="fas fa-camera me-2"></i>Photo — <?= htmlspecialchars($name) ?></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
              </div>
              <div class="modal-body">
                <!--
                    capture="user" asks a phone for the front camera and is ignored by a
                    desktop browser, which shows the file picker instead. One control
                    covers "take a photo" and "choose a file" without branching.
                -->
                <label class="btn btn-outline-primary w-100 mb-3">
                    <i class="fas fa-camera me-2"></i>Take or choose a photo
                    <input type="file" accept="image/*" capture="user" hidden
                           class="sp-file" data-widget="<?= $widgetId ?>">
                </label>

                <div class="sp-stage d-none" data-widget="<?= $widgetId ?>">
                    <p class="small text-muted mb-2">
                        Drag to reposition, and use the slider to zoom. Only what is inside
                        the circle is saved.
                    </p>
                    <div class="sp-canvas-wrap">
                        <canvas class="sp-canvas" width="320" height="320"></canvas>
                        <div class="sp-mask"></div>
                    </div>
                    <label class="form-label small mt-2 mb-1">Zoom</label>
                    <input type="range" class="form-range sp-zoom" min="1" max="4" step="0.01" value="1">
                </div>

                <div class="alert alert-danger d-none sp-error mt-2 mb-0 py-2 small"></div>
              </div>
              <div class="modal-footer">
                <?php if (!empty($hasPhoto)): ?>
                    <form method="POST" action="/students/<?= (int)$studentId ?>/photo/delete" class="me-auto"
                          onsubmit="return confirm('Remove this photo?');">
                        <?= \App\Core\Csrf::field() ?>
                        <button type="submit" class="btn btn-outline-danger">
                            <i class="fas fa-trash me-1"></i>Remove
                        </button>
                    </form>
                <?php endif; ?>
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <form method="POST" action="/students/<?= (int)$studentId ?>/photo" class="sp-form"
                      data-widget="<?= $widgetId ?>">
                    <?= \App\Core\Csrf::field() ?>
                    <input type="hidden" name="cropped_image" class="sp-data">
                    <button type="submit" class="btn btn-primary sp-save" disabled>
                        <i class="fas fa-check me-1"></i>Save photo
                    </button>
                </form>
              </div>
            </div>
          </div>
        </div>
    <?php endif; ?>
</div>
