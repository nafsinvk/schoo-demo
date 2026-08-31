<?php
// This view receives $sessionId and $merchantId from the ParentPaymentController
if (empty($sessionId) || empty($merchantId)) {
    echo "<h1>Configuration Error</h1><p>Could not initialize the payment gateway. Missing session or merchant ID.</p>";
    exit();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Benefit Payment Gateway - <?= APP_NAME; ?></title>

    <!-- Benefit Payment Gateway Checkout Script -->
    <script src="<?= $_ENV['BENEFIT_CHECKOUT_JS_URL'] ?? 'https://checkout.benefit.bh/checkout.min.js' ?>" 
            data-error="errorCallback" 
            data-cancel="cancelCallback">
    </script>

    <script type="text/javascript">
        // Error callback - called if fatal error occurs
        function errorCallback(error) {
            console.error("Benefit Gateway Error:", JSON.stringify(error));
            alert('A payment gateway error occurred. You will be returned to the dashboard.');
            window.location.href = "/parent/dashboard";
        }

        // Cancel callback - called if user closes payment lightbox
        function cancelCallback() {
            console.log('Payment was cancelled by the user.');
            window.location.href = "/parent/payment/benefit/cancel";
        }

        // Configure the Benefit checkout with session ID
        Checkout.configure({
            session: {
                id: '<?= htmlspecialchars($sessionId); ?>'
            },
            interaction: {
                merchant: {
                    name: '<?= APP_NAME; ?>',
                    address: {
                        line1: '<?= $_ENV['MERCHANT_ADDRESS'] ?? '' ?>'
                    }
                }
            }
        });
    </script>

    <style>
        body {
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
            display: flex;
            justify-content: center;
            align-items: center;
            text-align: center;
            min-height: 100vh;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: #fff;
            margin: 0;
            padding: 20px;
        }
        .container {
            max-width: 500px;
            background: rgba(255, 255, 255, 0.95);
            padding: 3rem 2rem;
            border-radius: 20px;
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3);
        }
        .logo {
            width: 120px;
            height: 120px;
            margin: 0 auto 2rem;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 48px;
        }
        .spinner {
            width: 3rem;
            height: 3rem;
            border: 4px solid #f3f3f3;
            border-top: 4px solid #667eea;
            border-radius: 50%;
            animation: spin 1s linear infinite;
            margin: 0 auto 1.5rem;
        }
        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }
        h2 {
            color: #333;
            margin-bottom: 1rem;
            font-weight: 600;
        }
        p {
            color: #666;
            line-height: 1.6;
        }
        .info-box {
            background: #f8f9fa;
            padding: 1rem;
            border-radius: 10px;
            margin-top: 1.5rem;
            color: #555;
            font-size: 0.9rem;
        }
        .secure-badge {
            display: inline-block;
            background: #28a745;
            color: white;
            padding: 0.5rem 1rem;
            border-radius: 20px;
            font-size: 0.85rem;
            margin-top: 1rem;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="logo">🔒</div>
        
        <div class="spinner"></div>
        
        <h2>Connecting to Benefit Payment Gateway...</h2>
        <p>Please wait while we securely connect to the payment gateway.</p>
        <p><strong>Do not refresh or close this window.</strong></p>
        
        <div class="info-box">
            <strong>💳 Debit Card Payment</strong><br>
            This gateway accepts debit cards issued in Bahrain and GCC countries.
        </div>
        
        <div class="secure-badge">
            🔐 Secure Payment
        </div>
    </div>

    <script type="text/javascript">
        // Trigger the Benefit payment lightbox
        // Small delay to ensure everything is loaded
        setTimeout(function() {
            Checkout.showPaymentPage();
        }, 500);
    </script>
</body>
</html>
