<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reset Teacher Password - <?= APP_NAME; ?></title>
    <link href="/assets/icons/icon.png" rel="icon">
    <link rel="stylesheet" href="<?= asset_url('css/tokens.css') ?>">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="<?= asset_url('css/ui.css') ?>">
    <link rel="stylesheet" href="<?= asset_url('css/style.css') ?>">
    <link rel="stylesheet" href="<?= asset_url('css/teacher-mobile.css') ?>">
    <style>
        body { background-color: var(--background-light); }
        .form-container { max-width: 450px; }
    </style>
</head>
<body class="d-flex align-items-center justify-content-center vh-100">
    <div class="form-container w-100">
        <div class="card p-4 shadow-sm">
            <h3 class="text-center mb-3" style="color: var(--primary-color);">Set New Password</h3>
            <?php if (!empty($email)): ?>
                <p class="text-center text-muted">Setting password for: <strong><?= htmlspecialchars($email); ?></strong></p>
            <?php endif; ?>

            <?php if (!empty($error)): ?>
                <div class="alert alert-danger"><?= htmlspecialchars($error); ?></div>
            <?php endif; ?>

            <form action="/teacher/password/reset" method="POST">
        <?= \App\Core\Csrf::field() ?>
                <input type="hidden" name="token" value="<?= htmlspecialchars($token ?? ''); ?>">
                <div class="mb-3">
                    <label for="password" class="form-label">New Password</label>
                    <input type="password" class="form-control" id="password" name="password" required minlength="8">
                </div>
                <div class="mb-3">
                    <label for="password_confirm" class="form-label">Confirm New Password</label>
                    <input type="password" class="form-control" id="password_confirm" name="password_confirm" required>
                </div>
                <button type="submit" class="btn btn-primary w-100 btn-lg mt-2">Reset Password</button>
            </form>
        </div>
    </div>
</body>
</html>