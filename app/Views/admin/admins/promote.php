<?php
/**
 * Promote an existing teacher to admin access.
 * Step 1: Search by username or email.
 * Step 2: Confirm and grant admin access.
 *
 * @var array|null $found   Found user row (or null)
 * @var string     $search  The search term submitted
 */
?>

<div class="container-fluid">

    <div class="d-flex align-items-center mb-4 gap-3">
        <a href="/admin/admins" class="btn btn-sm btn-outline-secondary">
            <i class="fas fa-arrow-left me-1"></i> Back
        </a>
        <h3 class="mb-0"><i class="fas fa-user-plus me-2 text-primary"></i>Promote Teacher to Admin</h3>
    </div>

    <?php if ($err = \App\Core\Session::flash('error')): ?>
        <div class="alert alert-danger alert-dismissible fade show">
            <i class="fas fa-exclamation-triangle me-1"></i><?= htmlspecialchars($err) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <!-- Context card -->
    <div class="alert alert-info d-flex align-items-start gap-2 mb-4">
        <i class="fas fa-info-circle mt-1 flex-shrink-0"></i>
        <div class="small">
            <strong>How this works:</strong> Promoting a teacher grants them access to the admin portal
            (<code>/admin/login</code>) while keeping their teacher portal access intact.
            They use the <strong>same username and password</strong> for both portals.
            A new temporary password will be set and emailed to them; they must change it on first admin login.
            Each portal can be disabled independently from the Admin Users page.
        </div>
    </div>

    <div class="row g-4">

        <!-- Search panel -->
        <div class="col-lg-5">
            <div class="card shadow-sm">
                <div class="card-header bg-primary text-white">
                    <h5 class="mb-0"><i class="fas fa-search me-2"></i>Find Teacher</h5>
                </div>
                <div class="card-body">
                    <form action="/admin/admins/promote" method="GET">
                        <div class="mb-3">
                            <label for="q" class="form-label fw-semibold">
                                Username or Email <span class="text-danger">*</span>
                            </label>
                            <input type="text" id="q" name="q"
                                   class="form-control"
                                   value="<?= htmlspecialchars($search) ?>"
                                   placeholder="e.g. jsmith or jsmith@school.com"
                                   required autocomplete="off">
                            <div class="form-text">Enter the teacher's exact username or email address.</div>
                        </div>
                        <button type="submit" class="btn btn-primary w-100">
                            <i class="fas fa-search me-1"></i> Search
                        </button>
                    </form>
                </div>
            </div>
        </div>

        <!-- Result / Confirm panel -->
        <?php if ($search !== '' && $found): ?>
            <div class="col-lg-7">
                <?php if (!empty($found['has_admin_role'])): ?>
                    <!-- Already an admin -->
                    <div class="card shadow-sm border-warning">
                        <div class="card-header bg-warning text-dark">
                            <h5 class="mb-0"><i class="fas fa-exclamation-triangle me-2"></i>Already an Admin</h5>
                        </div>
                        <div class="card-body">
                            <p>
                                <strong><?= htmlspecialchars($found['name']) ?></strong>
                                (<code><?= htmlspecialchars($found['username']) ?></code>)
                                already has admin portal access.
                            </p>
                            <a href="/admin/admins" class="btn btn-secondary">View Admin Users</a>
                        </div>
                    </div>
                <?php else: ?>
                    <!-- Confirm promotion -->
                    <div class="card shadow-sm border-success">
                        <div class="card-header bg-success text-white">
                            <h5 class="mb-0"><i class="fas fa-user-check me-2"></i>Confirm Promotion</h5>
                        </div>
                        <div class="card-body">
                            <table class="table table-sm mb-3">
                                <tr>
                                    <th class="text-muted fw-normal" style="width:120px">Name</th>
                                    <td><strong><?= htmlspecialchars($found['name']) ?></strong></td>
                                </tr>
                                <tr>
                                    <th class="text-muted fw-normal">Username</th>
                                    <td><code><?= htmlspecialchars($found['username']) ?></code></td>
                                </tr>
                                <tr>
                                    <th class="text-muted fw-normal">Email</th>
                                    <td><?= htmlspecialchars($found['email'] ?? '—') ?></td>
                                </tr>
                                <tr>
                                    <th class="text-muted fw-normal">Current Role</th>
                                    <td>
                                        <span class="badge bg-info text-dark">
                                            <i class="fas fa-chalkboard-teacher me-1"></i>
                                            <?= htmlspecialchars(ucfirst($found['role'])) ?>
                                        </span>
                                    </td>
                                </tr>
                                <tr>
                                    <th class="text-muted fw-normal">After promotion</th>
                                    <td>
                                        <span class="badge bg-primary me-1">
                                            <i class="fas fa-user-shield me-1"></i>Admin
                                        </span>
                                        <span class="badge bg-info text-dark">
                                            <i class="fas fa-chalkboard-teacher me-1"></i>Teacher
                                        </span>
                                    </td>
                                </tr>
                            </table>

                            <div class="alert alert-warning small">
                                <i class="fas fa-key me-1"></i>
                                A new temporary password will be generated and emailed to
                                <strong><?= htmlspecialchars($found['email'] ?? 'their address') ?></strong>.
                                Their teacher portal password will also change — make sure they are aware.
                            </div>

                            <form action="/admin/admins/promote/confirm" method="POST"
                                  onsubmit="return confirm('Grant admin access to <?= htmlspecialchars(addslashes($found['name'])) ?>? A new temporary password will be set.')">
                                <?= \App\Core\Csrf::field() ?>
                                <input type="hidden" name="user_id" value="<?= (int)$found['id'] ?>">
                                <div class="d-flex gap-2">
                                    <button type="submit" class="btn btn-success">
                                        <i class="fas fa-check me-1"></i> Grant Admin Access
                                    </button>
                                    <a href="/admin/admins/promote" class="btn btn-outline-secondary">Cancel</a>
                                </div>
                            </form>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        <?php elseif ($search !== '' && !$found): ?>
            <div class="col-lg-7">
                <div class="card shadow-sm border-danger">
                    <div class="card-header bg-danger text-white">
                        <h5 class="mb-0"><i class="fas fa-times-circle me-2"></i>Not Found</h5>
                    </div>
                    <div class="card-body">
                        <p>No user was found with the username or email
                            <strong>&ldquo;<?= htmlspecialchars($search) ?>&rdquo;</strong>.</p>
                        <p class="small text-muted">Make sure the teacher has a login account set up
                            (Staff Management → Create Login) before attempting to promote them.</p>
                    </div>
                </div>
            </div>
        <?php endif; ?>

    </div>
</div>
