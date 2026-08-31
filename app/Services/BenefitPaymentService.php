<?php

namespace App\Services;

use Exception;

/**
 * Benefit Payment Gateway Service
 * Implements REST API integration as per Benefit Payment Gateway Integration Guide v1.4
 */
class BenefitPaymentService
{
    private $apiUrl;
    private $tranportalId;
    private $tranportalPassword;
    private $resourceKey;
    private $aesIv = 'PGKEYENCDECIVSPC'; // Fixed IV as per Benefit specs

    public function __construct()
    {
        // Load configuration from environment variables
        $this->apiUrl = getenv('BENEFIT_API_URL') ?: 'https://test.benefit-gateway.bh/payment/API/hosted.htm';
        $this->tranportalId = getenv('BENEFIT_TRANPORTAL_ID');
        $this->tranportalPassword = getenv('BENEFIT_TRANPORTAL_PASSWORD');
        $this->resourceKey = getenv('BENEFIT_RESOURCE_KEY');
    }

    /**
     * Check if Benefit Payment Gateway is properly configured
     */
    public function isConfigured()
    {
        return !empty($this->tranportalId) && 
               !empty($this->tranportalPassword) &&
               !empty($this->resourceKey);
    }

    /**
     * Create a payment session with Benefit Payment Gateway
     * Returns Payment ID and Payment URL for redirect
     * 
     * @param array $paymentData Payment information
     * @return array Response containing payment ID and URL or error
     */
    public function createPaymentSession($paymentData)
    {
        if (!$this->isConfigured()) {
            return [
                'success' => false,
                'error' => 'BENEFIT_NOT_CONFIGURED',
                'message' => 'Benefit Payment Gateway is not properly configured'
            ];
        }

        try {
            // Prepare plain trandata JSON
            $plainTrandata = [
                'amt' => number_format((float)$paymentData['amount'], 3, '.', ''),
                'action' => '1', // Purchase
                'password' => $this->tranportalPassword,
                'id' => $this->tranportalId,
                'currencycode' => '048', // BHD
                'trackId' => $paymentData['trackId'],
                'udf1' => '', // Must be empty as per docs
                'udf2' => $paymentData['udf2'] ?? '',
                'udf3' => $paymentData['udf3'] ?? '',
                'udf4' => $paymentData['udf4'] ?? '',
                'udf5' => $paymentData['udf5'] ?? '',
                'responseURL' => $paymentData['responseURL'],
                'errorURL' => $paymentData['errorURL']
            ];

            $plainTrandataJson = json_encode([$plainTrandata]);
            
            // URL encode before encryption
            $urlEncodedData = urlencode($plainTrandataJson);
            
            // Encrypt trandata using AES-256-CBC
            $encryptedTrandata = $this->encryptAES($urlEncodedData, $this->resourceKey);

            if (!$encryptedTrandata) {
                return [
                    'success' => false,
                    'error' => 'ENCRYPTION_FAILED',
                    'message' => 'Failed to encrypt transaction data'
                ];
            }

            // Prepare request payload
            $requestPayload = json_encode([[
                'id' => $this->tranportalId,
                'trandata' => $encryptedTrandata
            ]]);

            // Send request to Benefit Payment Gateway
            $response = $this->sendHttpRequest($this->apiUrl, $requestPayload);

            if (!$response['success']) {
                return $response;
            }

            $responseData = json_decode($response['body'], true);
            
            if (!$responseData || !is_array($responseData) || count($responseData) === 0) {
                return [
                    'success' => false,
                    'error' => 'INVALID_RESPONSE',
                    'message' => 'Invalid response from Benefit Payment Gateway'
                ];
            }

            $pgResponse = $responseData[0];

            // Check response status
            if (isset($pgResponse['status']) && $pgResponse['status'] === '1') {
                // Success - parse Payment ID and URL
                $result = $pgResponse['result'];
                $parts = explode(':', $result);
                
                if (count($parts) === 2) {
                    return [
                        'success' => true,
                        'paymentId' => $parts[0],
                        'paymentUrl' => $parts[1] . '?PaymentID=' . $parts[0]
                    ];
                } else {
                    return [
                        'success' => false,
                        'error' => 'INVALID_RESULT_FORMAT',
                        'message' => 'Unexpected result format from gateway'
                    ];
                }
            } else {
                // Failure
                return [
                    'success' => false,
                    'error' => $pgResponse['error'] ?? 'UNKNOWN_ERROR',
                    'message' => $pgResponse['errorText'] ?? 'Payment session creation failed'
                ];
            }

        } catch (Exception $e) {
            error_log('Benefit Payment Error: ' . $e->getMessage());
            return [
                'success' => false,
                'error' => 'EXCEPTION',
                'message' => $e->getMessage()
            ];
        }
    }

    /**
     * Decrypt response from Benefit Payment Gateway
     * 
     * @param string $encryptedTrandata Encrypted trandata from response
     * @return array Decrypted response data or error
     */
    public function decryptResponse($encryptedTrandata)
    {
        try {
            // Decrypt the trandata
            $decryptedJson = $this->decryptAES($encryptedTrandata, $this->resourceKey);
            
            if (!$decryptedJson) {
                return [
                    'success' => false,
                    'error' => 'DECRYPTION_FAILED',
                    'message' => 'Failed to decrypt response'
                ];
            }

            // URL decode after decryption
            $decodedJson = urldecode($decryptedJson);
            
            // Parse JSON
            $responseData = json_decode($decodedJson, true);
            
            if (!$responseData || !is_array($responseData) || count($responseData) === 0) {
                return [
                    'success' => false,
                    'error' => 'INVALID_JSON',
                    'message' => 'Invalid JSON in decrypted response'
                ];
            }

            return [
                'success' => true,
                'data' => $responseData[0]
            ];

        } catch (Exception $e) {
            error_log('Benefit Decryption Error: ' . $e->getMessage());
            return [
                'success' => false,
                'error' => 'EXCEPTION',
                'message' => $e->getMessage()
            ];
        }
    }

    /**
     * Check if payment was successful based on decrypted response
     * 
     * @param array $responseData Decrypted response data
     * @return bool True if payment was successful
     */
    public function isPaymentSuccessful($responseData)
    {
        if (!isset($responseData['result'])) {
            return false;
        }

        $result = strtoupper($responseData['result']);
        
        // As per Benefit docs, CAPTURED means success
        return $result === 'CAPTURED';
    }

    /**
     * Get transaction result description
     * 
     * @param array $responseData Decrypted response data
     * @return string Result description
     */
    public function getResultDescription($responseData)
    {
        $result = strtoupper($responseData['result'] ?? 'UNKNOWN');
        
        $descriptions = [
            'CAPTURED' => 'Payment successful',
            'NOT CAPTURED' => 'Payment declined',
            'DENIED BY RISK' => 'Payment denied by risk management',
            'HOST TIMEOUT' => 'Connection timeout',
            'VOIDED' => 'Payment voided'
        ];
        
        return $descriptions[$result] ?? 'Unknown result';
    }

    /**
     * Encrypt data using AES-256-CBC
     * As per Benefit specs: AES algorithm with CBC Mode, PKCS5Padding, IV: PGKEYENCDECIVSPC
     * 
     * @param string $plainText Plain text to encrypt
     * @param string $key Encryption key (Resource Key)
     * @return string|false Encrypted hex string or false on failure
     */
    private function encryptAES($plainText, $key)
    {
        try {
            $cipher = 'aes-256-cbc';
            
            // Apply PKCS7 padding
            $plainText = $this->pkcs7Pad($plainText);
            
            // Encrypt
            $encrypted = openssl_encrypt(
                $plainText,
                $cipher,
                $key,
                OPENSSL_RAW_DATA | OPENSSL_ZERO_PADDING,
                $this->aesIv
            );
            
            if ($encrypted === false) {
                error_log('OpenSSL encryption failed: ' . openssl_error_string());
                return false;
            }
            
            // Convert to uppercase hex string
            return strtoupper(bin2hex($encrypted));
            
        } catch (Exception $e) {
            error_log('AES Encryption Error: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Decrypt data using AES-256-CBC
     * 
     * @param string $encryptedHex Encrypted hex string
     * @param string $key Decryption key (Resource Key)
     * @return string|false Decrypted text or false on failure
     */
    private function decryptAES($encryptedHex, $key)
    {
        try {
            $cipher = 'aes-256-cbc';
            
            // Convert hex to binary
            $encrypted = hex2bin($encryptedHex);
            
            if ($encrypted === false) {
                error_log('Invalid hex string for decryption');
                return false;
            }
            
            // Decrypt
            $decrypted = openssl_decrypt(
                $encrypted,
                $cipher,
                $key,
                OPENSSL_RAW_DATA | OPENSSL_ZERO_PADDING,
                $this->aesIv
            );
            
            if ($decrypted === false) {
                error_log('OpenSSL decryption failed: ' . openssl_error_string());
                return false;
            }
            
            // Remove PKCS7 padding
            return $this->pkcs7Unpad($decrypted);
            
        } catch (Exception $e) {
            error_log('AES Decryption Error: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Apply PKCS7 padding
     */
    private function pkcs7Pad($text, $blocksize = 16)
    {
        $pad = $blocksize - (strlen($text) % $blocksize);
        return $text . str_repeat(chr($pad), $pad);
    }

    /**
     * Remove PKCS7 padding
     */
    private function pkcs7Unpad($text)
    {
        $pad = ord($text[strlen($text) - 1]);
        if ($pad > strlen($text)) {
            return false;
        }
        if (strspn($text, chr($pad), strlen($text) - $pad) != $pad) {
            return false;
        }
        return substr($text, 0, -1 * $pad);
    }

    /**
     * Send HTTP POST request to Benefit Payment Gateway
     * 
     * @param string $url API endpoint URL
     * @param string $jsonPayload JSON payload
     * @return array Response with success flag and body
     */
    private function sendHttpRequest($url, $jsonPayload)
    {
        $ch = curl_init();

        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $jsonPayload);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        
        // Set headers
        $headers = [
            'Content-Type: application/json',
            'Content-Length: ' . strlen($jsonPayload)
        ];
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);

        // Execute request
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        
        curl_close($ch);

        if ($error) {
            return [
                'success' => false,
                'error' => 'CURL_ERROR',
                'message' => $error
            ];
        }

        if ($httpCode < 200 || $httpCode >= 300) {
            return [
                'success' => false,
                'error' => 'HTTP_ERROR',
                'message' => 'HTTP ' . $httpCode,
                'body' => $response
            ];
        }

        return [
            'success' => true,
            'body' => $response
        ];
    }
}
