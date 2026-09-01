<?php

namespace App\Core;

/**
 * Cross-site request forgery protection.
 *
 * Every state-changing POST needs a token that only a page served by this
 * application could know. Without it, any site a logged-in admin, teacher or
 * parent visits can silently post to this one — recording a payment, saving
 * attendance, approving a termination or creating an admin user.
 */
class Csrf
{
    private const SESSION_KEY = '_csrf_token';
    public const FIELD_NAME   = '_token';
    private const HEADER_NAME = 'HTTP_X_CSRF_TOKEN';

    /**
     * Endpoints that legitimately receive a POST from somewhere other than one of
     * our own pages, and so cannot carry a token:
     *   - the Benefit gateway's server-to-server merchant notification;
     *   - the public enquiry and registration APIs, which are posted to from the
     *     static marketing pages and are rate-limited and validated on their own.
     */
    private const EXEMPT_PATHS = [
        '/parent/payment/benefit/callback',
        '/api/v1/enquiry',
        '/api/v1/registration',
    ];

    /** The token for this session, minted on first use. */
    public static function token(): string
    {
        $token = Session::get(self::SESSION_KEY);

        if (!is_string($token) || $token === '') {
            $token = bin2hex(random_bytes(32));
            Session::set(self::SESSION_KEY, $token);
        }

        return $token;
    }

    /** Hidden input to drop inside every <form method="POST">. */
    public static function field(): string
    {
        return '<input type="hidden" name="' . self::FIELD_NAME . '" value="'
             . htmlspecialchars(self::token(), ENT_QUOTES, 'UTF-8') . '">';
    }

    /** <meta> tag for the layouts, so scripts can read the token for fetch/XHR. */
    public static function metaTag(): string
    {
        return '<meta name="csrf-token" content="'
             . htmlspecialchars(self::token(), ENT_QUOTES, 'UTF-8') . '">';
    }

    /**
     * Verifies the current request, or stops it.
     * Called once from the front controller so no route can forget it.
     */
    public static function verifyRequest(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            return;
        }

        $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?? '/';
        if (in_array($path, self::EXEMPT_PATHS, true)) {
            return;
        }

        // The JSON API authenticates with a bearer token in the Authorization header,
        // which a browser never attaches to a cross-origin request on its own. There is
        // therefore no request to forge: CSRF protection assumes an ambient credential
        // (a cookie) and this API deliberately has none. Cookie-authenticated routes are
        // unaffected — this exemption is scoped to /api/.
        if (str_starts_with($path, '/api/')) {
            return;
        }

        $supplied = $_POST[self::FIELD_NAME] ?? $_SERVER[self::HEADER_NAME] ?? '';

        // JSON bodies (the merge/correct subscription endpoints) send the header instead.
        if (!is_string($supplied)) {
            $supplied = '';
        }

        $expected = Session::get(self::SESSION_KEY);

        if (!is_string($expected) || $expected === '' || !hash_equals($expected, $supplied)) {
            self::reject($path);
        }
    }

    private static function reject(string $path): void
    {
        error_log("[CSRF] Rejected POST to {$path} from " . ($_SERVER['REMOTE_ADDR'] ?? '?'));

        http_response_code(419);

        // The JSON endpoints must not get an HTML page back.
        $wantsJson = str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json')
                  || str_contains($_SERVER['CONTENT_TYPE'] ?? '', 'application/json')
                  || !empty($_SERVER['HTTP_X_REQUESTED_WITH']);

        if ($wantsJson) {
            header('Content-Type: application/json');
            echo json_encode([
                'success' => false,
                'message' => 'Your session has expired. Please refresh the page and try again.',
            ]);
            exit();
        }

        header('Content-Type: text/html; charset=UTF-8');
        echo '<!doctype html><meta charset="utf-8"><title>Session expired</title>'
           . '<div style="font:16px/1.6 system-ui;max-width:34rem;margin:15vh auto;padding:0 1.5rem">'
           . '<h1 style="font-size:1.4rem">Your session has expired</h1>'
           . '<p>For your security this request was not processed. Please go back, refresh the page, '
           . 'and submit it again.</p>'
           . '<p><a href="javascript:history.back()">Go back</a></p></div>';
        exit();
    }
}
