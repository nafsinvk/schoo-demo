<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Teacher Login - <?= APP_NAME; ?></title>
    <link href="/assets/icons/icon.png" rel="icon">
    <link rel="stylesheet" href="<?= asset_url('css/tokens.css') ?>">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="<?= asset_url('css/ui.css') ?>">
    <link rel="stylesheet" href="<?= asset_url('css/style.css') ?>">
    <link rel="stylesheet" href="<?= asset_url('css/teacher-mobile.css') ?>">
    <style>
        body { 
            background-color: var(--background-light);
            min-height: 100vh;
        }
        .login-container { 
            max-width: 420px; 
            margin: 0 auto;
        }
    </style>
</head>
<body class="d-flex align-items-center justify-content-center vh-100">
    <div class="login-container w-100">
        <div class="card p-4 shadow-sm">
            <div class="text-center mb-4">
                <img src="<?= LOGO_PATH; ?>" alt="Logo" style="max-width: 150px;">
        <a class="brand-lockup on-light" href="/" style="justify-content:center;display:flex;margin-bottom:1.5rem">
            <img src="<?= APP_URL; ?>assets/brand/mark.svg" alt="" width="36" height="36">
            <span><?= htmlspecialchars(APP_NAME) ?></span>
        </a>
                <h3 class="mt-3" style="color: var(--primary-color);">Teacher Portal Login</h3>
            </div>

            <?php if (!empty($message)): ?>
                <div class="alert alert-success"><?= htmlspecialchars($message); ?></div>
            <?php endif; ?>
            <?php if (!empty($error)): ?>
                <div class="alert alert-danger"><?= htmlspecialchars($error); ?></div>
            <?php endif; ?>

            <form action="/teacher/login" method="POST">
        <?= \App\Core\Csrf::field() ?>
                <div class="mb-3">
                    <label for="username" class="form-label">Username</label>
                    <input type="text" class="form-control" id="username" name="username" required>
                </div>
                <div class="mb-3">
                    <label for="password" class="form-label">Password</label>
                    <input type="password" class="form-control" id="password" name="password" required>
                </div>
                <button type="submit" class="btn btn-primary w-100 btn-lg">Login</button>
            </form>
            <div class="text-center mt-3">
                <a href="/teacher/forgot-password">Forgot your password?</a>
            </div>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>