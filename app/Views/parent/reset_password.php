<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reset Password - <?= APP_NAME; ?></title>
    <link href="/assets/icons/icon.png" rel="icon">
    <link rel="stylesheet" href="<?= asset_url('css/tokens.css') ?>">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="<?= asset_url('css/ui.css') ?>">
    <link rel="stylesheet" href="<?= asset_url('css/style.css') ?>">
    <style> .form-container { max-width: 450px; } </style>
</head>
<body class="d-flex align-items-center justify-content-center vh-100 bg-light">
    <div class="form-container card p-4">
        <h3 class="text-center mb-4" style="color: var(--primary-color);">Reset Your Password</h3>

        <?php if (isset($error)): ?>
            <div class="alert alert-danger"><?= htmlspecialchars($error); ?></div>
        <?php endif; ?>

        <form action="/parent/password/reset" method="POST">
        <?= \App\Core\Csrf::field() ?>
            <input type="hidden" name="token" value="<?= htmlspecialchars($token ?? ''); ?>">

            <div class="mb-3">
                <label for="password" class="form-label">New Password</label>
                <input type="password" class="form-control" id="password" name="password" required>
            </div>
            <div class="mb-3">
                <label for="password_confirm" class="form-label">Confirm New Password</label>
                <input type="password" class="form-control" id="password_confirm" name="password_confirm" required>
            </div>
            <button type="submit" class="btn btn-primary w-100">Reset Password</button>
        </form>
    </div>
</body>
</html>