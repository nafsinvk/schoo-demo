<?php

namespace App\Controllers;

use App\Config\Database;
use App\Models\AdmissionEnquiryModel;

/**
 * Public REST API – New Student Registration
 *
 * GET  /api/v1/registration/ping
 * GET  /api/v1/registration/sibling-lookup   ?cpr=...&phone=...
 * POST /api/v1/registration
 *
 * CORS: *.the configured APP_DOMAIN
 * Accepts: application/json  OR  application/x-www-form-urlencoded
 */
class ApiRegistrationController
{
    private AdmissionEnquiryModel $model;

    private const ALLOWED_DOMAIN = APP_DOMAIN;

    public function __construct()
    {
        $this->model = new AdmissionEnquiryModel(Database::getConnection());
    }

    // ------------------------------------------------------------------ //
    //  CORS                                                                //
    // ------------------------------------------------------------------ //

    private function setCorsHeaders(): void
    {
        $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
        if ($this->isAllowedOrigin($origin)) {
            header("Access-Control-Allow-Origin: $origin");
            header('Access-Control-Allow-Credentials: true');
        }
        header('Access-Control-Allow-Methods: POST, GET, OPTIONS');
        header('Access-Control-Allow-Headers: Content-Type, Accept, X-Requested-With');
        header('Access-Control-Max-Age: 86400');
        header('Vary: Origin');
    }

    private function isAllowedOrigin(string $origin): bool
    {
        if (empty($origin)) return false;
        $host = parse_url($origin, PHP_URL_HOST);
        return $host !== null && (
            $host === self::ALLOWED_DOMAIN ||
            str_ends_with($host, '.' . self::ALLOWED_DOMAIN)
        );
    }

    private function handlePreflight(): void
    {
        $this->setCorsHeaders();
        http_response_code(204);
        exit;
    }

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
        $this->json(['status' => 'ok', 'service' => 'registration-api']);
    }

    // ------------------------------------------------------------------ //
    //  GET /api/v1/registration/sibling-lookup                            //
    // ------------------------------------------------------------------ //

    public function siblingLookup(): void
    {
        if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
            $this->handlePreflight();
        }

        $this->setCorsHeaders();

        if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
            $this->json(['success' => false, 'message' => 'Method not allowed.'], 405);
        }

        $cpr   = trim($_GET['cpr']   ?? '');
        $rawPhone = trim($_GET['phone'] ?? '');

        if (empty($cpr) && empty($rawPhone)) {
            $this->json(['success' => false, 'message' => 'Provide at least one of: cpr, phone.'], 422);
        }

        // Normalize phone: strip all spaces first
        $phone     = str_replace(' ', '', $rawPhone);
        $phoneLast8 = false;
        if (!empty($phone)) {
            // Strip BH country code prefixes (00973 / +973 / 973) → compare last 8 digits only
            if (preg_match('/^(00973|\+973|973)/', $phone)) {
                $phoneLast8 = true;
                $phone = substr($phone, -8); // last 8 digits after prefix
            }
        }

        $parent = $this->model->findExistingParent($cpr, $phone, $phoneLast8);

        if (!$parent) {
            $this->json(['success' => true, 'found' => false, 'message' => 'No existing parent account found.']);
        }

        // Return safe fields only — no passwords, tokens
        $this->json([
            'success'   => true,
            'found'     => true,
            'parent'    => [
                'id'       => $parent['idParents'],
                'name'     => $parent['name'],
                'phone'    => $parent['phone'],
                'email'    => $parent['email'],
                'children' => array_map(fn($c) => [
                    'id'       => $c['idStudent'],
                    'gr_number'=> $c['gRNumber'],
                    'name'     => $c['name'],
                    'status'   => $c['status'],
                ], $parent['children']),
            ],
        ]);
    }

    // ------------------------------------------------------------------ //
    //  POST /api/v1/registration                                           //
    // ------------------------------------------------------------------ //

    public function submit(): void
    {
        if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
            $this->handlePreflight();
        }

        $this->setCorsHeaders();

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->json(['success' => false, 'message' => 'Method not allowed.'], 405);
        }

        $data = $this->parseRequestBody();

        $errors = $this->validate($data);
        if (!empty($errors)) {
            $this->json(['success' => false, 'errors' => $errors], 422);
        }

        // Sanitize all inputs
        $clean = $this->sanitize($data);

        $id = $this->model->create($clean);

        $this->json([
            'success'          => true,
            'message'          => 'Registration request received. We will contact you to confirm enrolment.',
            'registration_id'  => $id,
        ], 201);
    }

    // ------------------------------------------------------------------ //
    //  Validation                                                          //
    // ------------------------------------------------------------------ //

    private function validate(array $d): array
    {
        $errors = [];

        // ------- Student -------
        if (empty(trim($d['student_name'] ?? ''))) {
            $errors['student_name'] = 'Student name is required.';
        } elseif (mb_strlen(trim($d['student_name'])) > 100) {
            $errors['student_name'] = 'Student name must not exceed 100 characters.';
        }

        if (empty(trim($d['student_cpr'] ?? ''))) {
            $errors['student_cpr'] = 'Student CPR / ID number is required.';
        } elseif (!preg_match('/^[0-9A-Za-z\-]{5,20}$/', trim($d['student_cpr']))) {
            $errors['student_cpr'] = 'Invalid CPR / ID format (5–20 alphanumeric characters).';
        }

        if (empty(trim($d['student_gender'] ?? ''))) {
            $errors['student_gender'] = 'Student gender is required.';
        } elseif (!in_array($d['student_gender'], ['Male', 'Female', 'Other'], true)) {
            $errors['student_gender'] = 'Gender must be Male, Female, or Other.';
        }

        if (empty(trim($d['student_nationality'] ?? ''))) {
            $errors['student_nationality'] = 'Student nationality is required.';
        }

        if (empty(trim($d['student_dob'] ?? ''))) {
            $errors['student_dob'] = 'Student date of birth is required.';
        } else {
            $dob = \DateTime::createFromFormat('Y-m-d', trim($d['student_dob']));
            if (!$dob || $dob->format('Y-m-d') !== trim($d['student_dob'])) {
                $errors['student_dob'] = 'Date of birth must be in YYYY-MM-DD format.';
            } elseif ($dob >= new \DateTime('today')) {
                $errors['student_dob'] = 'Date of birth must be in the past.';
            }
        }

        if (empty(trim($d['student_place'] ?? ''))) {
            $errors['student_place'] = 'Student residential area / place is required.';
        }

        if (!isset($d['class_type']) || $d['class_type'] === '') {
            $errors['class_type'] = 'Class type is required.';
        } elseif (!in_array((int) $d['class_type'], [1, 2, 3], true)) {
            $errors['class_type'] = 'Class type must be 1 (Morning), 2 (Evening), or 3 (Online).';
        }

        if (!isset($d['class_shift']) || $d['class_shift'] === '') {
            $errors['class_shift'] = 'Class shift is required.';
        } elseif (!ctype_digit((string) $d['class_shift'])) {
            $errors['class_shift'] = 'Class shift must be a non-negative integer.';
        }

        // ------- Parent -------
        if (empty(trim($d['parent_name'] ?? ''))) {
            $errors['parent_name'] = 'Parent / guardian name is required.';
        }

        if (empty(trim($d['parent_phone'] ?? ''))) {
            $errors['parent_phone'] = 'Parent phone number is required.';
        } elseif (!preg_match('/^\+?[0-9\s\-().]{7,20}$/', trim($d['parent_phone']))) {
            $errors['parent_phone'] = 'Please enter a valid phone number.';
        }

        if (empty(trim($d['parent_email'] ?? ''))) {
            $errors['parent_email'] = 'Parent email address is required.';
        } elseif (!filter_var(trim($d['parent_email']), FILTER_VALIDATE_EMAIL)) {
            $errors['parent_email'] = 'Please enter a valid email address.';
        } elseif (mb_strlen(trim($d['parent_email'])) > 150) {
            $errors['parent_email'] = 'Email must not exceed 150 characters.';
        }

        if (empty(trim($d['parent_whatsapp'] ?? ''))) {
            $errors['parent_whatsapp'] = 'Parent WhatsApp number is required.';
        } elseif (!preg_match('/^\+?[0-9\s\-().]{7,20}$/', trim($d['parent_whatsapp']))) {
            $errors['parent_whatsapp'] = 'Please enter a valid WhatsApp number.';
        }

        if (!empty($d['parent_gender']) && !in_array($d['parent_gender'], ['Male', 'Female', 'Other'], true)) {
            $errors['parent_gender'] = 'Parent gender must be Male, Female, or Other.';
        }

        // If existing_parent_id supplied it must be numeric
        if (!empty($d['existing_parent_id']) && !ctype_digit((string) $d['existing_parent_id'])) {
            $errors['existing_parent_id'] = 'Invalid existing parent ID.';
        }

        return $errors;
    }

    // ------------------------------------------------------------------ //
    //  Sanitize                                                            //
    // ------------------------------------------------------------------ //

    private function sanitize(array $d): array
    {
        $s = fn(string $v) => trim(strip_tags($v));
        $email = fn(?string $v) => $v !== null && $v !== ''
                    ? filter_var(trim($v), FILTER_SANITIZE_EMAIL)
                    : null;

        return [
            'source'                    => in_array($d['source'] ?? '', ['website','app','other'], true) ? $d['source'] : 'website',
            'student_name'              => $s($d['student_name']),
            'student_cpr'               => !empty($d['student_cpr'])          ? $s($d['student_cpr'])         : null,
            'student_gender'            => !empty($d['student_gender'])        ? $s($d['student_gender'])      : null,
            'student_nationality'       => $s($d['student_nationality']),
            'student_dob'               => $s($d['student_dob']),
            'student_place'             => $s($d['student_place']),
            'class_type'                => (int) $d['class_type'],
            'class_shift'               => (int) $d['class_shift'],
            'transport_required'        => !empty($d['transport_required']) ? 1 : 0,
            'bus_stop'                  => !empty($d['bus_stop'])               ? $s($d['bus_stop'])            : null,
            'parent_name'               => $s($d['parent_name']),
            'parent_cpr'                => !empty($d['parent_cpr'])            ? $s($d['parent_cpr'])          : null,
            'parent_phone'              => $s($d['parent_phone']),
            'parent_whatsapp'           => $s($d['parent_whatsapp']),
            'parent_email'              => $email($d['parent_email']),
            'parent_occupation'         => !empty($d['parent_occupation'])     ? $s($d['parent_occupation'])   : null,
            'parent_nationality'        => !empty($d['parent_nationality'])    ? $s($d['parent_nationality'])  : null,
            'parent_gender'             => !empty($d['parent_gender'])         ? $s($d['parent_gender'])       : null,
            'existing_parent_id'        => !empty($d['existing_parent_id'])    ? (int) $d['existing_parent_id'] : null,
            'preferred_subscription_id' => !empty($d['preferred_subscription_id']) ? (int) $d['preferred_subscription_id'] : null,

            // Campaign attribution. These come straight off a public URL, so they are
            // treated as hostile input: never validated against a list (campaign names
            // change constantly and a rejected UTM must not cost us a registration), but
            // always stripped and length-capped. See utm() below.
            'utm_source'                => self::utm($d['utm_source']   ?? null, 120),
            'utm_medium'                => self::utm($d['utm_medium']   ?? null, 120),
            'utm_campaign'              => self::utm($d['utm_campaign'] ?? null, 180),
        ];
    }

    /**
     * A single UTM value, cleaned.
     *
     * Anyone can put anything in a query string, and these end up rendered in the admin
     * console, so control characters and markup go, and the value is truncated to what
     * the column holds rather than letting a long one error the insert away.
     */
    private static function utm($value, int $max): ?string
    {
        if (!is_scalar($value)) {
            return null;   // ?utm_source[]=x arrives as an array
        }

        $clean = trim(strip_tags((string) $value));
        $clean = preg_replace('/[\x00-\x1F\x7F]/u', '', $clean) ?? $clean;

        return $clean === '' ? null : mb_substr($clean, 0, $max);
    }

    // ------------------------------------------------------------------ //
    //  Body parser                                                         //
    // ------------------------------------------------------------------ //

    private function parseRequestBody(): array
    {
        $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
        if (str_contains($contentType, 'application/json')) {
            $decoded = json_decode(file_get_contents('php://input'), true);
            return is_array($decoded) ? $decoded : [];
        }
        return array_map('trim', $_POST);
    }
}
