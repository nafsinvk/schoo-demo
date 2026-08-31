<?php

namespace App\Middleware;

use App\Core\Session;


class AuthMiddleware
{
    /**
     * Ensures that a logged-in ADMIN is accessing the page.
     * If not, redirects to the admin login page.
     */
    public static function requireAdmin()
    {
        // Accept both 'admin' and 'super_admin' roles (super_admin is normalised
        // to 'admin' in the session by AuthService, but guard both just in case).
        $role = Session::get('user_role');
        $isAdmin = Session::has('admin_logged_in') && in_array($role, ['admin', 'super_admin'], true);

        if (!$isAdmin) {
            error_log("[AUTH_MIDDLEWARE] requireAdmin FAILED — admin_logged_in=" . (Session::has('admin_logged_in') ? 'yes' : 'NOT SET') . " user_role=" . ($role ?? 'NOT SET'));
            Session::flash('error', 'You must be logged in as an administrator to access this page.');
            header('Location: /admin/login');
            exit();
        }
    }

    /**
     * Ensures the logged-in admin has super-admin privilege.
     *
     * Super admins pass the regular admin check AND have is_super_admin=true
     * in their session (set by AuthService on login from the is_super_admin DB flag).
     *
     * Usage in a controller constructor:
     *   AuthMiddleware::requireSuperAdmin();
     *
     * To gate a future feature, add a column and call:
     *   AuthMiddleware::requirePermission('is_finance_admin', '/admin/login');
     */
    public static function requireSuperAdmin(): void
    {
        self::requireAdmin(); // must be logged in as admin first

        if (!Session::get('is_super_admin')) {
            Session::flash('error', 'This area requires super-admin privileges.');
            header('Location: /admin/fees');
            exit();
        }
    }

    /**
     * Generic privilege gate.
     * $permissionKey must be a session key set to true for permitted users.
     * Pass a custom redirect if needed (defaults to admin dashboard).
     *
     * Example future use:
     *   AuthMiddleware::requirePermission('is_finance_admin');
     */
    public static function requirePermission(string $permissionKey, string $redirect = '/admin/fees'): void
    {
        self::requireAdmin();

        if (!Session::get($permissionKey)) {
            Session::flash('error', 'You do not have permission to access this area.');
            header("Location: {$redirect}");
            exit();
        }
    }

    /**
     * Ensures that a logged-in PARENT is accessing the page.
     * If not, redirects to the parent login page.
     */
    public static function requireParent()
    {

        // Check for the specific parent session variables
        if (!Session::has('parent_logged_in') || Session::get('user_role') !== 'parent') {
            Session::flash('error', 'You must be logged in to view this page.');
            header('Location: /parent/login');
            exit();
        }

        // A Quick Pay session was granted on a GR number plus one identifier, which is not
        // proof of identity the way a password is. Confine it to paying for the single
        // student that was validated; everything else needs a real login.
        if (Session::get('is_quick_pay')) {
            self::confineQuickPaySession();
        }
    }

    /**
     * Routes a Quick Pay session is allowed to reach. Anything else redirects to that
     * session's own fee page, or to the login form if the session has lost its student.
     */
    private static function confineQuickPaySession(): void
    {
        $studentId = (int)Session::get('quick_pay_student_id');
        $path      = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?? '/';

        if ($studentId <= 0) {
            Session::destroy();
            Session::start();
            Session::flash('error', 'Your Quick Pay session has expired. Please start again.');
            header('Location: /quick-pay');
            exit();
        }

        $allowed = [
            '/parent/fees/' . $studentId,
            '/parent/payment/process',
            '/parent/payment/checkout',
            '/parent/payment/callback',
            '/parent/payment/cancel',
            '/parent/payment/success',
            '/parent/payment/benefit/callback',
            '/parent/payment/benefit/result',
            '/parent/payment/benefit/error',
        ];

        // Receipt downloads are allowed, but ParentPaymentController::downloadReceipt()
        // still verifies the receipt belongs to this parent.
        if (in_array($path, $allowed, true) || str_starts_with($path, '/parent/fees/download_receipt/')) {
            return;
        }

        Session::flash('error', 'Please log in to your parent account to use that page.');
        header('Location: /parent/fees/' . $studentId);
        exit();
    }
}
