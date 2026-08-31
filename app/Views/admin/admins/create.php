<?php
/**
 * Admin Users — create form.
 * $old = previously submitted values (re-populated on validation failure).
 */
$old = $old ?? [];
?>

<div class="container-fluid">

    <div class="d-flex justify-content-between align-items-center mb-4">
        <h3><i class="fas fa-user-plus me-2 text-primary"></i>Create Admin User</h3>
        <a href="/admin/admins" class="btn btn-outline-secondary">
            <i class="fas fa-arrow-left me-1"></i> Back to Admin Users
        </a>
    </div>

    <?php if ($error = \App\Core\Session::flash('error')): ?>
        <div class="alert alert-danger alert-dismissible fade show">
            <i class="fas fa-exclamation-triangle me-1"></i><?= htmlspecialchars($error) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <div class="row">
        <div class="col-lg-7">
            <div class="card shadow-sm">
                <div class="card-header bg-primary text-white">
                    <h5 class="mb-0"><i class="fas fa-user-shield me-2"></i>New Admin Account</h5>
                </div>
                <div class="card-body">
                    <form action="/admin/admins/store" method="POST" novalidate>
        <?= \App\Core\Csrf::field() ?>

                        <div class="mb-3">
                            <label for="name" class="form-label fw-semibold">
                                Full Name <span class="text-danger">*</span>
                            </label>
                            <input type="text" id="name" name="name" class="form-control"
                                   value="<?= htmlspecialchars($old['name'] ?? '') ?>"
                                   placeholder="e.g. Sarah Al-Hassan" required autofocus>
                        </div>

                        <div class="mb-3">
                            <label for="username" class="form-label fw-semibold">
                                Username <span class="text-danger">*</span>
                            </label>
                            <input type="text" id="username" name="username" class="form-control"
                                   value="<?= htmlspecialchars($old['username'] ?? '') ?>"
                                   placeholder="e.g. sarah.admin" required
                                   pattern="[a-z0-9_\-]{3,30}"
                                   title="3–30 characters: lowercase letters, numbers, underscores, hyphens">
                            <div class="form-text">
                                3–30 characters. Lowercase letters, numbers, <code>_</code> and <code>-</code> only.
                                This is used to log in; it cannot be changed later.
                            </div>
                        </div>

                        <div class="mb-4">
                            <label for="email" class="form-label fw-semibold">
                                Email Address <span class="text-danger">*</span>
                            </label>
                            <input type="email" id="email" name="email" class="form-control"
                                   value="<?= htmlspecialchars($old['email'] ?? '') ?>"
                                   placeholder="sarah@example.com" required>
                            <div class="form-text">
                                Used for welcome email, password-reset links, and account notifications.
                            </div>
                        </div>

                        <div class="alert alert-warning d-flex align-items-start gap-2 mb-4">
                            <i class="fas fa-key mt-1 flex-shrink-0"></i>
                            <div class="small">
                                A <strong>secure temporary password</strong> will be auto-generated and emailed to the
                                address above. The new admin will be required to change it on their first login.
                            </div>
                        </div>

                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-user-plus me-1"></i> Create Admin &amp; Send Welcome Email
                        </button>
                    </form>
                </div>
            </div>
        </div>

        <!-- Side hints -->
        <div class="col-lg-5">
            <div class="card border-info mb-3">
                <div class="card-body py-3">
                    <h6 class="text-info mb-2"><i class="fas fa-shield-alt me-1"></i>Security Notes</h6>
                    <ul class="small mb-0">
                        <li>The temporary password meets complexity requirements (uppercase, lowercase, digits, symbol).</li>
                        <li>Admin must change the password before accessing any page.</li>
                        <li>Accounts are <strong>never deleted</strong> — disable them to revoke access while preserving records.</li>
                        <li>The admin will receive an email notification whenever their account is enabled or disabled.</li>
                    </ul>
                </div>
            </div>
            <div class="card border-warning">
                <div class="card-body py-3">
                    <h6 class="text-warning mb-2"><i class="fas fa-exclamation-triangle me-1"></i>Teacher Email Re-use</h6>
                    <p class="small mb-0">
                        If this email belongs to a teacher account (same login table), the admin account will be created
                        successfully. However, <strong>both accounts receive password-reset emails</strong> when either
                        requests a reset — because the reset lookup is email-based. To avoid ambiguity, consider using a
                        separate email for admin access.
                    </p>
                </div>
            </div>
        </div>
    </div>
</div>
