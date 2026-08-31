<?php
/**
 * Admin Users — list view.
 * Shows all users with admin portal access (has_admin_role = 1).
 * Dual-role users (teacher promoted to admin) show independent toggles per portal.
 */
$currentAdminId = \App\Core\Session::get('admin_id');
?>

<div class="container-fluid">

    <div class="d-flex justify-content-between align-items-center mb-4">
        <h3><i class="fas fa-user-shield me-2 text-primary"></i>Admin Users</h3>
        <a href="/admin/admins/create" class="btn btn-primary">
            <i class="fas fa-plus me-1"></i> New Admin
        </a>
        <a href="/admin/admins/promote" class="btn btn-outline-primary ms-2">
            <i class="fas fa-user-plus me-1"></i> Promote Teacher to Admin
        </a>
    </div>

    <?php if ($msg = \App\Core\Session::flash('success')): ?>
        <div class="alert alert-success alert-dismissible fade show">
            <i class="fas fa-check-circle me-1"></i><?= htmlspecialchars($msg) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>
    <?php if ($err = \App\Core\Session::flash('error')): ?>
        <div class="alert alert-danger alert-dismissible fade show">
            <i class="fas fa-exclamation-triangle me-1"></i><?= htmlspecialchars($err) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <!-- Info banner -->
    <div class="alert alert-info d-flex align-items-start gap-2 mb-4">
        <i class="fas fa-info-circle mt-1 flex-shrink-0"></i>
        <div class="small">
            <strong>No deletion.</strong> Admin accounts are never deleted — they are <em>disabled</em> instead,
            so every payment, record, and action they created stays traceable.
            A dual-role user (teacher promoted to admin) can have each portal toggled <em>independently</em>;
            the same username and password works for both <code>/admin/login</code> and <code>/teacher/login</code>.
        </div>
    </div>

    <div class="card shadow-sm">
        <div class="card-header bg-white d-flex justify-content-between align-items-center">
            <h5 class="mb-0"><i class="fas fa-list me-2"></i>All Admin Accounts
                <span class="badge bg-secondary ms-2"><?= count($admins) ?></span>
            </h5>
        </div>
        <div class="card-body p-0">
            <?php if (empty($admins)): ?>
                <div class="alert alert-info m-3">No admin users found.</div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Name</th>
                                <th>Username</th>
                                <th>Email</th>
                                <th class="text-center">Roles</th>
                                <th class="text-center">Password</th>
                                <th>Created</th>
                                <th class="text-center">Portal Access</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($admins as $admin): ?>
                                <?php
                                    $isSelf          = (int)$admin['id'] === (int)$currentAdminId;
                                    $isAdminActive   = (int)($admin['is_admin_active']   ?? 0) === 1;
                                    $isTeacherActive = (int)($admin['is_teacher_active'] ?? 0) === 1;
                                    $isDualRole      = ($admin['role'] === 'teacher' || $isTeacherActive);
                                    $mustChange      = (int)($admin['must_change_password'] ?? 0) === 1;
                                    $rowMuted        = !$isAdminActive && !$isTeacherActive;
                                ?>
                                <tr class="<?= $rowMuted ? 'table-light text-muted' : '' ?>">
                                    <td>
                                        <strong><?= htmlspecialchars($admin['name']) ?></strong>
                                        <?php if ($isSelf): ?>
                                            <span class="badge bg-primary ms-1">You</span>
                                        <?php endif; ?>
                                    </td>
                                    <td><code><?= htmlspecialchars($admin['username']) ?></code></td>
                                    <td><?= htmlspecialchars($admin['email'] ?? '—') ?></td>

                                    <!-- Role badges -->
                                    <td class="text-center">
                                        <?php if (!empty($admin['is_super_admin'])): ?>
                                            <span class="badge bg-danger me-1"
                                                  title="Super Admin — can manage admin users" data-bs-toggle="tooltip">
                                                <i class="fas fa-shield-alt"></i> Super
                                            </span>
                                        <?php endif; ?>
                                        <span class="badge bg-primary me-1"
                                              title="Admin portal access" data-bs-toggle="tooltip">
                                            <i class="fas fa-user-shield"></i> Admin
                                        </span>
                                        <?php if ($isDualRole): ?>
                                            <span class="badge bg-info text-dark"
                                                  title="Also has teacher portal access" data-bs-toggle="tooltip">
                                                <i class="fas fa-chalkboard-teacher"></i> Teacher
                                            </span>
                                        <?php endif; ?>
                                    </td>

                                    <!-- Password badge -->
                                    <td class="text-center">
                                        <?php if ($mustChange): ?>
                                            <span class="badge bg-warning text-dark"
                                                  title="Has not yet changed their temporary password"
                                                  data-bs-toggle="tooltip">
                                                <i class="fas fa-key me-1"></i>Temp
                                            </span>
                                        <?php else: ?>
                                            <span class="badge bg-light text-secondary border">Set</span>
                                        <?php endif; ?>
                                    </td>

                                    <td>
                                        <small class="text-muted">
                                            <?= $admin['created_at'] ? date('d M Y', strtotime($admin['created_at'])) : '—' ?>
                                        </small>
                                    </td>

                                    <!-- Per-portal toggle buttons -->
                                    <td class="text-center">
                                        <div class="d-flex flex-column gap-1 align-items-center">

                                            <!-- Admin portal -->
                                            <?php if ($isSelf): ?>
                                                <button class="btn btn-sm btn-outline-secondary" disabled
                                                        title="You cannot disable your own admin account"
                                                        data-bs-toggle="tooltip">
                                                    <i class="fas fa-lock me-1"></i>Admin
                                                </button>
                                            <?php else: ?>
                                                <form action="/admin/admins/toggle/<?= (int)$admin['id'] ?>" method="POST"
                                                      onsubmit="return confirm('<?= $isAdminActive
                                                          ? 'Disable admin portal for ' . htmlspecialchars(addslashes($admin['name'])) . '? They will be notified.'
                                                          : 'Enable admin portal for ' . htmlspecialchars(addslashes($admin['name'])) . '?' ?>')">
                                                    <?= \App\Core\Csrf::field() ?>
                                                    <button type="submit"
                                                            class="btn btn-sm <?= $isAdminActive ? 'btn-outline-danger' : 'btn-outline-success' ?>"
                                                            title="<?= $isAdminActive ? 'Disable admin portal' : 'Enable admin portal' ?>"
                                                            data-bs-toggle="tooltip">
                                                        <i class="fas <?= $isAdminActive ? 'fa-ban' : 'fa-check' ?> me-1"></i>Admin
                                                    </button>
                                                </form>
                                            <?php endif; ?>

                                            <!-- Teacher portal (dual-role only) -->
                                            <?php if ($isDualRole): ?>
                                                <form action="/admin/admins/toggle-teacher/<?= (int)$admin['id'] ?>" method="POST"
                                                      onsubmit="return confirm('<?= $isTeacherActive
                                                          ? 'Disable teacher portal for ' . htmlspecialchars(addslashes($admin['name'])) . '?'
                                                          : 'Enable teacher portal for ' . htmlspecialchars(addslashes($admin['name'])) . '?' ?>')">
                                                    <?= \App\Core\Csrf::field() ?>
                                                    <button type="submit"
                                                            class="btn btn-sm <?= $isTeacherActive ? 'btn-outline-warning' : 'btn-outline-info' ?>"
                                                            title="<?= $isTeacherActive ? 'Disable teacher portal' : 'Enable teacher portal' ?>"
                                                            data-bs-toggle="tooltip">
                                                        <i class="fas <?= $isTeacherActive ? 'fa-ban' : 'fa-check' ?> me-1"></i>Teacher
                                                    </button>
                                                </form>
                                            <?php endif; ?>

                                            <!-- Super-admin privilege -->
                                            <?php if (!$isSelf): ?>
                                                <?php $isSuperAdmin = !empty($admin['is_super_admin']); ?>
                                                <?php $isAdminActive = !empty($admin['is_admin_active']); ?>
                                                <?php if ($isSuperAdmin): ?>
                                                    <!-- Always show Revoke when already super-admin -->
                                                    <form action="/admin/admins/toggle-super/<?= (int)$admin['id'] ?>" method="POST"
                                                          onsubmit="return confirm('Revoke super-admin from <?= htmlspecialchars(addslashes($admin['name'])) ?>? They will lose access to admin user management.')">
                                                        <?= \App\Core\Csrf::field() ?>
                                                        <button type="submit"
                                                                class="btn btn-sm btn-outline-danger"
                                                                title="Revoke super-admin privilege"
                                                                data-bs-toggle="tooltip">
                                                            <i class="fas fa-shield-alt me-1"></i>Revoke Super
                                                        </button>
                                                    </form>
                                                <?php elseif ($isAdminActive): ?>
                                                    <!-- Only show Make Super when admin portal is active -->
                                                    <form action="/admin/admins/toggle-super/<?= (int)$admin['id'] ?>" method="POST"
                                                          onsubmit="return confirm('Grant super-admin to <?= htmlspecialchars(addslashes($admin['name'])) ?>? They will be able to manage admin users and view the activity log.')">
                                                        <?= \App\Core\Csrf::field() ?>
                                                        <button type="submit"
                                                                class="btn btn-sm btn-outline-secondary"
                                                                title="Grant super-admin privilege"
                                                                data-bs-toggle="tooltip">
                                                            <i class="fas fa-shield-alt me-1"></i>Make Super
                                                        </button>
                                                    </form>
                                                <?php else: ?>
                                                    <!-- Admin portal disabled — super-admin cannot be granted -->
                                                    <button class="btn btn-sm btn-outline-secondary" disabled
                                                            title="Enable admin portal access before granting super-admin"
                                                            data-bs-toggle="tooltip">
                                                        <i class="fas fa-shield-alt me-1"></i>Make Super
                                                    </button>
                                                <?php endif; ?>
                                            <?php endif; ?>

                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('[data-bs-toggle="tooltip"]').forEach(function (el) {
        new bootstrap.Tooltip(el);
    });
});
</script>
