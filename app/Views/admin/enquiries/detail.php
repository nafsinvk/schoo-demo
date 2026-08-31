<?php
// app/Views/admin/enquiries/detail.php
$statusLabels = ['new' => 'New', 'in_progress' => 'In Progress', 'closed' => 'Closed'];
$statusBadge  = ['new' => 'primary', 'in_progress' => 'warning text-dark', 'closed' => 'success'];
?>

<div class="container-fluid py-4" style="max-width:860px">
    <a href="/admin/enquiries" class="btn btn-sm btn-outline-secondary mb-3">
        <i class="fas fa-arrow-left me-1"></i> Back to Enquiries
    </a>

    <?php if (!empty($flash_success)): ?>
        <div class="alert alert-success alert-dismissible fade show"><?= htmlspecialchars($flash_success) ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
    <?php endif; ?>
    <?php if (!empty($flash_error)): ?>
        <div class="alert alert-danger alert-dismissible fade show"><?= htmlspecialchars($flash_error) ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
    <?php endif; ?>

    <div class="card shadow-sm mb-4">
        <div class="card-header d-flex justify-content-between align-items-center">
            <h5 class="mb-0">Enquiry #<?= $enquiry['id'] ?></h5>
            <span class="badge bg-<?= $statusBadge[$enquiry['status']] ?? 'secondary' ?> fs-6">
                <?= $statusLabels[$enquiry['status']] ?? $enquiry['status'] ?>
            </span>
        </div>
        <div class="card-body">
            <dl class="row mb-0">
                <dt class="col-sm-3">Name</dt>
                <dd class="col-sm-9"><?= htmlspecialchars($enquiry['name']) ?></dd>

                <dt class="col-sm-3">Phone</dt>
                <dd class="col-sm-9"><a href="tel:<?= htmlspecialchars($enquiry['phone']) ?>"><?= htmlspecialchars($enquiry['phone']) ?></a></dd>

                <dt class="col-sm-3">Email</dt>
                <dd class="col-sm-9">
                    <?php if ($enquiry['email']): ?>
                        <a href="mailto:<?= htmlspecialchars($enquiry['email']) ?>"><?= htmlspecialchars($enquiry['email']) ?></a>
                    <?php else: ?>—<?php endif; ?>
                </dd>

                <dt class="col-sm-3">Source</dt>
                <dd class="col-sm-9"><span class="badge bg-secondary"><?= htmlspecialchars($enquiry['source']) ?></span></dd>

                <dt class="col-sm-3">Received</dt>
                <dd class="col-sm-9"><?= date('d M Y, H:i', strtotime($enquiry['created_at'])) ?></dd>

                <dt class="col-sm-3">Message</dt>
                <dd class="col-sm-9">
                    <div class="bg-light rounded p-3 border small"><?= nl2br(htmlspecialchars($enquiry['message'])) ?></div>
                </dd>
            </dl>
        </div>
    </div>

    <!-- Comment history -->
    <h6 class="text-muted mb-3"><i class="fas fa-comments me-1"></i>Activity Log</h6>

    <?php if (empty($comments)): ?>
        <p class="text-muted small">No comments yet.</p>
    <?php else: ?>
        <div class="timeline mb-4">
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

    <!-- Add comment form -->
    <?php if ($enquiry['status'] !== 'closed'): ?>
    <div class="card shadow-sm">
        <div class="card-header"><h6 class="mb-0">Add Comment / Update Status</h6></div>
        <div class="card-body">
            <form method="POST" action="/admin/enquiries/<?= $enquiry['id'] ?>/comment">
                <?= \App\Core\Csrf::field() ?>
                <div class="mb-3">
                    <label class="form-label">Comment <span class="text-danger">*</span></label>
                    <textarea name="comment" class="form-control" rows="3" required placeholder="Enter your notes or action taken…"></textarea>
                </div>
                <div class="mb-3">
                    <label class="form-label">Change Status <span class="text-muted small">(optional)</span></label>
                    <select name="new_status" class="form-select">
                        <option value="">— keep current status —</option>
                        <?php foreach ($statusLabels as $val => $lbl): ?>
                            <?php if ($val !== $enquiry['status']): ?>
                                <option value="<?= $val ?>"><?= $lbl ?></option>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </select>
                </div>
                <button class="btn btn-primary" type="submit"><i class="fas fa-paper-plane me-1"></i>Submit</button>
            </form>
        </div>
    </div>
    <?php else: ?>
        <div class="alert alert-secondary">This enquiry is <strong>closed</strong>.</div>
    <?php endif; ?>
</div>
