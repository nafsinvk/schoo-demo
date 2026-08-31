<?php
/**
 * Change Password — shown on first login (must_change_password = 1)
 * or accessible any time from profile.
 */
$isMandatory = \App\Core\Session::get('must_change_password');
?>

<div class="container-fluid">
    <div class="row justify-content-center">
        <div class="col-lg-5 col-md-7">

            <?php if ($isMandatory): ?>
                <div class="alert alert-warning d-flex align-items-start gap-2 mb-4">
                    <i class="fas fa-key mt-1 flex-shrink-0"></i>
                    <div>
                        <strong>Action required.</strong> You are using a temporary password.
                        Please set a personal password before continuing.
                    </div>
                </div>
            <?php else: ?>
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <h3><i class="fas fa-lock me-2 text-primary"></i>Change Password</h3>
                </div>
            <?php endif; ?>

            <?php if ($error = \App\Core\Session::flash('error')): ?>
                <div class="alert alert-danger alert-dismissible fade show">
                    <i class="fas fa-exclamation-triangle me-1"></i><?= htmlspecialchars($error) ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <div class="card shadow-sm">
                <div class="card-header bg-primary text-white">
                    <h5 class="mb-0">
                        <i class="fas fa-lock me-2"></i>
                        <?= $isMandatory ? 'Set Your New Password' : 'Change Password' ?>
                    </h5>
                </div>
                <div class="card-body">
                    <form action="/admin/change-password" method="POST" novalidate id="cpForm">
        <?= \App\Core\Csrf::field() ?>

                        <div class="mb-3">
                            <label for="current_password" class="form-label fw-semibold">
                                Current / Temporary Password <span class="text-danger">*</span>
                            </label>
                            <input type="password" id="current_password" name="current_password"
                                   class="form-control" required autocomplete="current-password">
                        </div>

                        <div class="mb-3">
                            <label for="new_password" class="form-label fw-semibold">
                                New Password <span class="text-danger">*</span>
                            </label>
                            <input type="password" id="new_password" name="new_password"
                                   class="form-control" required minlength="8"
                                   autocomplete="new-password"
                                   oninput="checkStrength(this.value)">
                            <!-- Strength bar -->
                            <div class="progress mt-2" style="height:6px">
                                <div id="strengthBar" class="progress-bar" role="progressbar"
                                     style="width:0%;transition:width .3s,background-color .3s"></div>
                            </div>
                            <div id="strengthLabel" class="form-text mt-1"></div>
                        </div>

                        <div class="mb-4">
                            <label for="confirm_password" class="form-label fw-semibold">
                                Confirm New Password <span class="text-danger">*</span>
                            </label>
                            <input type="password" id="confirm_password" name="confirm_password"
                                   class="form-control" required autocomplete="new-password">
                            <div id="matchMsg" class="form-text"></div>
                        </div>

                        <div class="alert alert-light border small mb-3">
                            Password must be <strong>at least 8 characters</strong> and ideally mix
                            uppercase, lowercase, digits, and symbols.
                        </div>

                        <button type="submit" class="btn btn-primary w-100" id="submitBtn">
                            <i class="fas fa-save me-1"></i> Save New Password
                        </button>
                    </form>
                </div>
            </div>

        </div>
    </div>
</div>

<script>
function checkStrength(pwd) {
    const bar   = document.getElementById('strengthBar');
    const label = document.getElementById('strengthLabel');
    let score   = 0;
    if (pwd.length >= 8)  score++;
    if (/[A-Z]/.test(pwd)) score++;
    if (/[0-9]/.test(pwd)) score++;
    if (/[^A-Za-z0-9]/.test(pwd)) score++;

    const levels = [
        { pct: 0,   cls: '',           text: '' },
        { pct: 25,  cls: 'bg-danger',  text: 'Weak' },
        { pct: 50,  cls: 'bg-warning', text: 'Fair' },
        { pct: 75,  cls: 'bg-info',    text: 'Good' },
        { pct: 100, cls: 'bg-success', text: 'Strong' },
    ];
    const lvl = levels[score] ?? levels[0];
    bar.style.width          = lvl.pct + '%';
    bar.className            = 'progress-bar ' + lvl.cls;
    label.textContent        = lvl.text;
    label.className          = 'form-text mt-1 ' + (lvl.cls.replace('bg-', 'text-') || 'text-muted');
}

// Live match check
document.getElementById('confirm_password').addEventListener('input', function () {
    const np  = document.getElementById('new_password').value;
    const msg = document.getElementById('matchMsg');
    if (this.value === '') {
        msg.textContent = ''; return;
    }
    if (np === this.value) {
        msg.textContent = '✓ Passwords match';
        msg.className   = 'form-text text-success';
    } else {
        msg.textContent = 'Passwords do not match';
        msg.className   = 'form-text text-danger';
    }
});

// Block submit if passwords don't match
document.getElementById('cpForm').addEventListener('submit', function (e) {
    const np = document.getElementById('new_password').value;
    const cp = document.getElementById('confirm_password').value;
    if (np !== cp) {
        e.preventDefault();
        document.getElementById('matchMsg').textContent = 'Passwords do not match.';
        document.getElementById('matchMsg').className   = 'form-text text-danger';
    }
});
</script>
