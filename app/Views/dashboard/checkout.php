<!DOCTYPE html>
<html>
<head>
    <title>Proceed to Payment</title>
    <!-- Include the MPGS Checkout script -->
    <script src="https://ap-gateway.mastercard.com/checkout/version/61/checkout.js"
            data-error="errorCallback"
            data-cancel="cancelCallback">
    </script>
    <script type="text/javascript">
        function errorCallback(error) {
            console.log(JSON.stringify(error));
            // Redirect to a failure page
            window.location.href = "/parent/payment/cancel";
        }
        function cancelCallback() {
            console.log('Payment cancelled');
            // Redirect to a cancellation page
            window.location.href = "/parent/payment/cancel";
        }

        // Configure and show the payment lightbox
        Checkout.configure({
            session: {
                id: '<?= htmlspecialchars($sessionId); ?>'
            },
            interaction: {
                merchant: {
                    name: '<?= addslashes(APP_INSTITUTION) ?>'
                },
                displayControl: {
                    billingAddress : "HIDE",
                    customerEmail  : "HIDE"
                }
            }
        });

        // This will automatically show the payment lightbox on page load
        Checkout.showPaymentPage();
    </script>
</head>
<body>
    <h2>Redirecting to secure payment page...</h2>
    <p>Please do not refresh or close this window.</p>
</body>
</html>