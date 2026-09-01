


<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Forgot Password - Teacher Portal - <?= APP_NAME; ?></title>
    <link href="/assets/icons/icon.png" rel="icon">
    <link rel="stylesheet" href="<?= asset_url('css/tokens.css') ?>">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="<?= asset_url('css/ui.css') ?>">
    <link rel="stylesheet" href="<?= asset_url('css/style.css') ?>">
    <link rel="stylesheet" href="<?= asset_url('css/teacher-mobile.css') ?>">
    <style>
        /* Styles specific to simple auth pages */
        body {
            display: flex;
            justify-content: center;
            align-items: center;
            min-height: 100vh;
            background-color: var(--background-light);
        }
        .form-container {
            width: 100%;
            max-width: 450px;
        }
        .card {
            padding: 40px;
            border-radius: 12px;
            box-shadow: 0 8px 25px rgba(0,0,0,0.1);
        }
        .form-container .logo {
            max-width: 150px;
            margin-bottom: 20px;
        }
        .form-container h3 {
            color: var(--primary-color);
            font-weight: 600;
        }
    </style>
</head>
<body>
    <div class="form-container">
        <div class="card">
            <div class="text-center">
                <img src="<?= LOGO_PATH; ?>" alt="<?= APP_NAME; ?> Logo" class="logo">
                <h3 class="mb-3">Teacher Password Reset</h3>
                <p class="text-muted mb-4">
                    Enter your registered email address below. If an account is found, we will send you a link to reset your password.
                </p>
            </div>

            <!-- Display Success or Error Messages -->
            <?php if ($message = \App\Core\Session::flash('message')): ?>
                <div class="alert alert-success" role="alert">
                    <?= htmlspecialchars($message); ?>
                </div>
            <?php endif; ?>
            <?php if ($error = \App\Core\Session::flash('error')): ?>
                <div class="alert alert-danger" role="alert">
                    <?= htmlspecialchars($error); ?>
                </div>
            <?php endif; ?>

            <form action="/teacher/forgot-password" method="POST" novalidate>
        <?= \App\Core\Csrf::field() ?>
                <div class="mb-3">
                    <label for="email" class="form-label">Your Teacher Email Address</label>
                    <input type="email" class="form-control" id="email" name="email" placeholder="e.g., teacher@example.com" required>
                </div>
                <button type="submit" class="btn btn-primary w-100 btn-lg mt-3">Send Reset Link</button>
            </form>

            <div class="text-center mt-4">
                <a href="/teacher/login">Remember your password? Login</a>
            </div>
        </div>
    </div>
</body>
</html>
