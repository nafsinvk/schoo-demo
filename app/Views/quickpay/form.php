<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Quick Pay - <?= APP_NAME; ?></title>
        <link href="/assets/icons/icon.png" rel="icon">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="<?= APP_URL; ?>css/style.css">
    <style>
        body {
            background-color: var(--background-light);
        }
        .quickpay-container {
            max-width: 450px;
            margin-top: 5rem;
        }
    </style>
</head>
<body>
    <div class="container quickpay-container">
        <div class="card p-4">
            <div class="text-center mb-4">
                <img src="<?= LOGO_PATH; ?>" alt="<?= APP_NAME; ?> Logo" style="max-width: 150px;">
                <h3 class="mt-3" style="color: var(--primary-color);">Quick Fee Payment</h3>
                <p class="text-muted">Pay fees without logging in. Please enter the details below to find your child's record.</p>
            </div>

            <?php if (isset($error)): ?>
                <div class="alert alert-danger"><?= htmlspecialchars($error); ?></div>
            <?php endif; ?>

            <form action="/quick-pay" method="POST" novalidate>
        <?= \App\Core\Csrf::field() ?>
                <div class="mb-3">
                    <label for="gr_number" class="form-label">Student GR Number</label>
                    <input type="text" class="form-control" id="gr_number" name="gr_number" required>
                </div>
                <div class="mb-3">
                    <label for="cpr_number" class="form-label">Student CPR Number</label>
                    <input type="text" class="form-control" id="cpr_number" name="cpr_number" required>
                </div>
                <div class="text-center my-3 fw-bold">OR</div>
                <div class="mb-3">
                    <label for="mobile_number" class="form-label">Parent's Registered Mobile Number</label>
                    <input type="tel" class="form-control" id="mobile_number" name="mobile_number" required>
                </div>
                <button type="submit" class="btn btn-primary w-100 btn-lg">Find & Pay Fees</button>
            </form>
            <div class="text-center mt-3">
                <a href="/parent/login">Have an account? Login Here</a>
            </div>
        </div>
    </div>
</body>
</html>
