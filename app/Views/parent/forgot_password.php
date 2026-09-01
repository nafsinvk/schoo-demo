<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Forgot Password - <?= APP_NAME; ?></title>
    <link href="/assets/icons/icon.png" rel="icon">
    <link rel="stylesheet" href="<?= asset_url('css/tokens.css') ?>">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="<?= asset_url('css/ui.css') ?>">
    <link rel="stylesheet" href="<?= APP_URL; ?>/css/style.css">
    <style> /* Inline styles for simplicity, move to style.css if preferred */
        .form-container { max-width: 450px; }
    </style>
</head>
<body class="d-flex align-items-center justify-content-center vh-100 bg-light">
    <div class="form-container card p-4">
        <h3 class="text-center mb-4" style="color: var(--primary-color);">Forgot Your Password?</h3>
        <p class="text-muted text-center mb-4">Enter your email address and we will send you a link to reset your password.</p>

        <?php if (isset($message)): ?>
            <div class="alert alert-success"><?= htmlspecialchars($message); ?></div>
        <?php endif; ?>
        <?php if (isset($error)): ?>
            <div class="alert alert-danger"><?= htmlspecialchars($error); ?></div>
        <?php endif; ?>

        <form action="/parent/password/forgot" method="POST">
        <?= \App\Core\Csrf::field() ?>
            <div class="mb-3">
                <label for="email" class="form-label">Email address</label>
                <input type="email" class="form-control" id="email" name="email" required>
            </div>
            <button type="submit" class="btn btn-primary w-100">Send Reset Link</button>
        </form>
        <div class="text-center mt-3">
            <a href="/parent/login">Back to Login</a>
        </div>
    </div>
</body>
</html>