<?php

namespace App\Controllers;

use App\Config\Database;
use App\Models\EnquiryModel;

/**
 * Public REST API – Enquiry Endpoint
 *
 * POST /api/v1/enquiry
 * GET  /api/v1/enquiry/ping  (health-check)
 *
 * CORS: allowed for *.the configured APP_DOMAIN
 * Accepts: application/json  OR  application/x-www-form-urlencoded
 */
class ApiEnquiryController
{
    private EnquiryModel $model;

    // Domains allowed to call this endpoint (wildcard sub-domains handled below)
    private const ALLOWED_DOMAIN = APP_DOMAIN;

    public function __construct()
    {
        $this->model = new EnquiryModel(Database::getConnection());
    }

    // ------------------------------------------------------------------ //
    //  CORS helpers                                                        //
    // ------------------------------------------------------------------ //

    private function setCorsHeaders(): void
    {
        $origin = $_SERVER['HTTP_ORIGIN'] ?? '';

        if ($this->isAllowedOrigin($origin)) {
            header("Access-Control-Allow-Origin: $origin");
            header('Access-Control-Allow-Credentials: true');
        }

        header('Access-Control-Allow-Methods: POST, OPTIONS');
        header('Access-Control-Allow-Headers: Content-Type, Accept, X-Requested-With');
        header('Access-Control-Max-Age: 86400');
        header('Vary: Origin');
    }

    private function isAllowedOrigin(string $origin): bool
    {
        if (empty($origin)) {
            return false;
        }
        $host = parse_url($origin, PHP_URL_HOST);
        if ($host === null) {
            return false;
        }
        // Allow *.the configured APP_DOMAIN and the configured APP_DOMAIN itself
        return $host === self::ALLOWED_DOMAIN
            || str_ends_with($host, '.' . self::ALLOWED_DOMAIN);
    }

    private function handlePreflight(): void
    {
        $this->setCorsHeaders();
        http_response_code(204);
        exit;
    }

    // ------------------------------------------------------------------ //
    //  JSON response helper                                                //
    // ------------------------------------------------------------------ //

    private function json(array $payload, int $code = 200): void
    {
        http_response_code($code);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    // ------------------------------------------------------------------ //
    //  Health check                                                        //
    // ------------------------------------------------------------------ //

    public function ping(): void
    {
        $this->setCorsHeaders();
        $this->json(['status' => 'ok', 'service' => 'enquiry-api']);
    }

    // ------------------------------------------------------------------ //
    //  POST /api/v1/enquiry                                                //
    // ------------------------------------------------------------------ //

    public function submit(): void
    {
        if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
            $this->handlePreflight();
        }

        $this->setCorsHeaders();
        header('Content-Type: application/json; charset=utf-8');

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->json(['success' => false, 'message' => 'Method not allowed.'], 405);
        }

        // Parse body (JSON or form-encoded)
        $data = $this->parseRequestBody();

        // Validate
        $errors = $this->validate($data);
        if (!empty($errors)) {
            $this->json(['success' => false, 'errors' => $errors], 422);
        }

        // Sanitize
        $source  = in_array($data['source'] ?? '', ['website', 'app', 'other'], true)
                    ? $data['source'] : 'website';
        $name    = trim(strip_tags($data['name']));
        $phone   = trim(strip_tags($data['phone']));
        $email   = isset($data['email']) && $data['email'] !== ''
                    ? filter_var(trim($data['email']), FILTER_SANITIZE_EMAIL)
                    : null;
        $message = trim(strip_tags($data['message']));

        $id = $this->model->create([
            'source'  => $source,
            'name'    => $name,
            'phone'   => $phone,
            'email'   => $email,
            'message' => $message,
        ]);

        $this->json([
            'success'     => true,
            'message'     => 'Your enquiry has been received. We will contact you shortly.',
            'enquiry_id'  => $id,
        ], 201);
    }

    // ------------------------------------------------------------------ //
    //  Validation                                                          //
    // ------------------------------------------------------------------ //

    private function validate(array $data): array
    {
        $errors = [];

        if (empty(trim($data['name'] ?? ''))) {
            $errors['name'] = 'Name is required.';
        } elseif (mb_strlen(trim($data['name'])) > 100) {
            $errors['name'] = 'Name must not exceed 100 characters.';
        }

        if (empty(trim($data['phone'] ?? ''))) {
            $errors['phone'] = 'Phone number is required.';
        } elseif (!preg_match('/^\+?[0-9\s\-().]{7,20}$/', trim($data['phone']))) {
            $errors['phone'] = 'Please enter a valid phone number.';
        }

        if (!empty($data['email'])) {
            if (!filter_var(trim($data['email']), FILTER_VALIDATE_EMAIL)) {
                $errors['email'] = 'Please enter a valid email address.';
            } elseif (mb_strlen(trim($data['email'])) > 150) {
                $errors['email'] = 'Email must not exceed 150 characters.';
            }
        }

        if (empty(trim($data['message'] ?? ''))) {
            $errors['message'] = 'Message is required.';
        } elseif (mb_strlen(trim($data['message'])) > 2000) {
            $errors['message'] = 'Message must not exceed 2000 characters.';
        }

        return $errors;
    }

    // ------------------------------------------------------------------ //
    //  Body parser                                                         //
    // ------------------------------------------------------------------ //

    private function parseRequestBody(): array
    {
        $contentType = $_SERVER['CONTENT_TYPE'] ?? '';

        if (str_contains($contentType, 'application/json')) {
            $raw = file_get_contents('php://input');
            $decoded = json_decode($raw, true);
            return is_array($decoded) ? $decoded : [];
        }

        // form-encoded or multipart
        return array_map('trim', $_POST);
    }
}
