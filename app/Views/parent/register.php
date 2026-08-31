<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Parent Account Setup / Forgot Password - <?= APP_NAME; ?></title>
        <link href="/assets/icons/icon.png" rel="icon">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="<?= APP_URL; ?>css/style.css">
    <style>
        body {
            display: flex;
            justify-content: center;
            align-items: center;
            min-height: 100vh;
            background-color: var(--background-light);
        }
        .form-container {
            width: 100%;
            max-width: 480px;
            padding: 40px;
            background-color: #fff;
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
        <div class="text-center">
            <img src="<?= LOGO_PATH; ?>" alt="<?= APP_NAME; ?> Logo" class="logo">
            <h3 class="mb-3">Parent Account Setup</h3>
            <p class="text-muted mb-4">To set up or reset your password, please validate your identity using your registered email and your child's date of birth.</p>
        </div>

        <!-- Display Success or Error Messages -->
        <?php if (!empty($message)): ?>
            <div class="alert alert-success" role="alert">
                <?= htmlspecialchars($message); ?>
            </div>
        <?php endif; ?>
        <?php if (!empty($error)): ?>
            <div class="alert alert-danger" role="alert">
                <?= htmlspecialchars($error); ?>
            </div>
        <?php endif; ?>

        <form action="/parent/register" method="POST" novalidate>
        <?= \App\Core\Csrf::field() ?>
            <div class="mb-3">
                <label for="email" class="form-label">Your Registered Email Address</label>
                <input type="email" class="form-control" id="email" name="email" placeholder="e.g., parent@example.com" required>
            </div>
            <div class="mb-3">
                    <label for="child_cpr" class="form-label">Your Child's CPR Number</label>
                    <input type="text" class="form-control" id="child_cpr" name="child_cpr" placeholder="Enter CPR Number">
                </div>

                <div class="text-center my-3 fw-bold">OR</div>
            <div class="mb-3">
                <label for="child_dob" class="form-label">Your Child's Date of Birth</label>
                <input type="date" class="form-control" id="child_dob" name="child_dob" required>
                <div class="form-text">Please use the same date of birth provided during admission.</div>
            </div>
            <button type="submit" class="btn btn-primary w-100 btn-lg mt-3">Validate and Send Link</button>
        </form>
        

        <div class="text-center mt-4">
            <a href="/parent/login">Already have a password? Login here</a>
        </div>
    </div>
</body>
</html>