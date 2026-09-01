<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Parent Login - <?= defined('APP_NAME') ? APP_NAME : 'Admin Panel'; ?></title>
        <link href="/assets/icons/icon.png" rel="icon">
    <link rel="stylesheet" href="<?= asset_url('css/tokens.css') ?>">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="<?= asset_url('css/ui.css') ?>">
    <link rel="stylesheet" href="<?= asset_url('css/style.css') ?>">
</head>
<body>
    <div class="container">

    <div class="row mt-5">
<div class="col-md-6 offset-md-3">
<div class="login-container">
    <img src="<?= APP_URL; ?>assets/brand/mark.svg" width="220" alt="<?= htmlspecialchars(APP_INSTITUTION) ?> Parent Portal">
    <hr>
        <a class="brand-lockup on-light" href="/" style="justify-content:center;display:flex;margin-bottom:1.5rem">
            <img src="<?= APP_URL; ?>assets/brand/mark.svg" alt="" width="36" height="36">
            <span><?= htmlspecialchars(APP_NAME) ?></span>
        </a>
        <h3 class="mt-3">Parent Login</h3>
        <?php if (isset($error)): ?>
            <div class="alert alert-danger" role="alert"><?= htmlspecialchars($error); ?></div>
        <?php endif; ?>
        <form action="/parent/login" method="POST">
        <?= \App\Core\Csrf::field() ?>
            <div class="mb-3">
                <label for="username" class="form-label visually-hidden">Username</label>
                <input type="text" class="form-control" id="username" name="email" placeholder="Username" required>
            </div>
            <div class="mb-3">
                <label for="password" class="form-label visually-hidden">Password</label>
                <input type="password" class="form-control" id="password" name="password" placeholder="Password" required>
            </div>
            <button type="submit" class="btn btn-login btn-primary">Login</button>
        </form>
        
        <div class="text-center mt-3">
            <a href="/parent/register">Forgot Password?</a>
    <a href="/quick-pay" class="btn btn-outline-success">Use Quick Pay</a> 
        </div>
    </div>

</div>

    </div>
    </div>
    
</body>
</html>
