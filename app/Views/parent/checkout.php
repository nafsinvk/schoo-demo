<?php
// This view receives $sessionId and $merchantId from the ParentPaymentController
if (empty($sessionId) || empty($merchantId)) {
    // Basic check to ensure required data is present
    echo "<h1>Configuration Error</h1><p>Could not initialize the payment gateway. Missing session or merchant ID.</p>";
    exit();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Proceeding to Secure Payment - <?= APP_NAME; ?></title>

    <!--
    This is the official MPGS Checkout script.
    It's loaded from the Mastercard Gateway server.
    The version number (e.g., /version/61/) should be kept up-to-date
    based on the latest MPGS documentation.
    -->
<script src="https://afs.gateway.mastercard.com/static/checkout/checkout.min.js" data-error="errorCallback" data-cancel="cancelCallback"></script>
    </script>

    <script type="text/javascript">
        // This function is called by checkout.js if a fatal error occurs (e.g., session invalid).
        function errorCallback(error) {
            // Log the error for debugging.
            console.error("MPGS Error:", JSON.stringify(error));
            
            // Redirect the user to a generic error or back to the dashboard with an error message.
            // It's better to redirect than to leave them on a broken page.
            alert('A payment gateway error occurred. You will be returned to the dashboard.');
            window.location.href = "/parent/dashboard";
        }

        // This function is called by checkout.js if the user closes the payment lightbox.
        function cancelCallback() {
            // Log the cancellation.
            console.log('Payment was cancelled by the user.');
            
            // Redirect the user back to the dashboard.
            window.location.href = "/parent/dashboard";
        }


        Checkout.configure({
              session: {
            	id: '<?= htmlspecialchars($sessionId); ?>'
       			}
            });
        
    </script>
    <style>
        /* Simple styling for the brief moment the page is visible */
        body {
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
            display: flex;
            justify-content: center;
            align-items: center;
            text-align: center;
            min-height: 100vh;
            background-color: #f8f9fa;
            color: #6c757d;
        }
        .container {
            max-width: 500px;
        }
        .spinner {
            width: 3rem;
            height: 3rem;
            margin-bottom: 1.5rem;
        }
    </style>
</head>
<body>
    <div class="container">
        <!-- Spinner from Bootstrap to indicate loading -->
        <div class="spinner-border text-primary spinner" role="status">
            <span class="visually-hidden">Loading...</span>
        </div>
        <h2>Redirecting to Secure Payment...</h2>
        <p>Please do not refresh or close this window. The secure payment form will appear shortly.</p>
    </div>

    <script type="text/javascript">
        // This function call is what triggers the MPGS payment lightbox to appear.
        // It should be called after Checkout.configure().
        Checkout.showPaymentPage();
    </script>
</body>
</html>