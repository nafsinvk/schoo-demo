<?php
namespace App\Services;

class MPGSService
{
    private string $apiUrl;
    private string $merchantId;
    private string $apiPassword;

    /**
     * The card gateway is optional. A deployment that does not take card payments —
     * a demo, a school collecting only cash and bank transfer — has no MPGS credentials,
     * and reading them unguarded threw a TypeError from the constructor. Because the
     * controller builds this service up front, that fatal took the whole parent portal
     * down: the dashboard, the fee list and the payment history, none of which need a
     * gateway at all.
     */
    public function __construct()
    {
        $this->apiUrl      = (string) ($_ENV['MPGS_API_URL']      ?? '');
        $this->merchantId  = (string) ($_ENV['MPGS_MERCHANT_ID']  ?? '');
        $this->apiPassword = (string) ($_ENV['MPGS_API_PASSWORD'] ?? '');
    }

    /** Is the gateway configured well enough to be offered? */
    public function isConfigured(): bool
    {
        return $this->apiUrl !== '' && $this->merchantId !== '' && $this->apiPassword !== '';
    }

    /**
     * Creates an AFS Hosted Checkout session with MPGS.
     *
     * @param string $orderId Your unique order ID.
     * @param float $amount The total amount.
     * @param string $currency The currency code (e.g., 'BHD').
     * @param string $description A brief description of the order.
     * @return array The JSON response from MPGS, including the session ID.
     * @throws \Exception
     */
    public function createCheckoutSession(string $orderId, float $amount, string $currency, string $description = ''): array
    {
        if (!$this->isConfigured()) {
            throw new \RuntimeException(
                'Online card payment is not configured on this deployment. '
                . 'Set MPGS_API_URL, MPGS_MERCHANT_ID and MPGS_API_PASSWORD to enable it.'
            );
        }

        // The API version (e.g., '100') should be part of the URL
        // It's better to construct this from your .env file
        $url = "{$this->apiUrl}/{$this->merchantId}/session";
        
      /*  $requestData = [
            'apiOperation' => 'INITIATE_CHECKOUT',
            'order' => [
                'id' => $orderId,
                'amount' => $amount,
                'currency' => $currency
            ],
            'interaction' => [
                'operation' => 'PURCHASE',
                'returnUrl' => APP_URL . '/parent/payment/callback', // Your callback URL
                'cancelUrl' => APP_URL . '/parent/payment/cancel'  // Your cancel URL
            ]
        ];*/
         $requestData = [
            "apiOperation" => "INITIATE_CHECKOUT",
            "checkoutMode" => "WEBSITE", // As per documentation
            "interaction" => [
                "operation" => "PURCHASE",
                "merchant" => [
                    "name" => APP_NAME, // Your business name
                    "url"  => APP_URL   // Your website's base URL
                ],
                // This is the URL MPGS will redirect the user to after payment.
                // The order reference travels in the URL so the callback does not have
                // to depend on the browser session still holding it.
                "returnUrl" => rtrim(APP_URL, '/') . '/parent/payment/callback?order=' . urlencode($orderId)
            ],
            "order" => [
                "currency" => $currency,
                // The amount must be a string with 2 decimal places
                "amount" => number_format($amount, 3, '.', ''), 
                "id" => $orderId,
                "description" => $description
            ]
        ];

        return $this->sendApiRequest($url, json_encode($requestData));
    }

    /**
     * Retrieves the final status of an order from MPGS.
     *
     * @param string $orderId The order ID to verify.
     * @return array The JSON response from MPGS.
     * @throws \Exception
     */
    public function retrieveOrder(string $orderId): array
    {
        $url = "{$this->apiUrl}/{$this->merchantId}/order/{$orderId}";
        return $this->sendApiRequest($url, null, 'GET');
    }

    /**
     * A generic method to send API requests to MPGS.
     */
    private function sendApiRequest(string $url, ?string $data, string $method = 'POST'): array
    {
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_USERPWD, "merchant.{$this->merchantId}:{$this->apiPassword}");
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);

        if ($method === 'POST') {
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $data);
            curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
        }

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if ($error) {
            throw new \Exception("cURL Error: " . $error);
        }
        if ($httpCode >= 400) {
             throw new \Exception("MPGS API Error - HTTP {$httpCode}: " . $response);
        }

        return json_decode($response, true);
    }
}