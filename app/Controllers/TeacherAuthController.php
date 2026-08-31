<?php
namespace App\Controllers;
use App\Core\View;
use App\Core\Session;
use App\Services\StaffAuthService;
use App\Services\ActivityLogService;
use App\Config\Database;
use App\Models\Admin;

class TeacherAuthController
{
    private StaffAuthService $authService;
    public function __construct() {
        $db = Database::getConnection();
        $this->authService = new StaffAuthService(new Admin($db));
    }

    public function showLoginForm() {
        View::render('teacher/login', ['error' => Session::flash('error'), 'message' => Session::flash('message')], null);
    }

    public function login() {
        $username = $_POST['username'] ?? '';
        $password = $_POST['password'] ?? '';
        if ($this->authService->attemptLogin($username, $password)) {
            // Log after session is populated by StaffAuthService
            ActivityLogService::log(
                'auth',
                'login',
                "Teacher login successful for '{$username}'.",
                null,
                $username,
                'teacher'
            );
            header('Location: /teacher/dashboard');
            exit();
        }
        ActivityLogService::log(
            'auth',
            'failed_login',
            "Failed teacher login attempt for username '{$username}'.",
            null,
            $username,
            'teacher'
        );
        Session::flash('error', 'Invalid username, password, or you are not a teacher.');
        header('Location: /teacher/login');
        exit();
    }

    public function logout() {
        // If impersonating, go back to admin instead of destroying session
        if (Session::has('is_impersonating')) {
            header('Location: /teacher/return-to-admin');
            exit();
        }
        // Log before session is destroyed
        ActivityLogService::log(
            'auth',
            'logout',
            'Teacher logged out.',
            null,
            null,
            'teacher'
        );
        $this->authService->logout();
        header('Location: /teacher/login');
        exit();
    }

    /**
     * Return to admin session after impersonating a teacher.
     */
    public function returnToAdmin()
    {
        if (!Session::has('is_impersonating')) {
            header('Location: /teacher/login');
            exit();
        }

        $adminUsername = Session::get('impersonating_admin_username');
        $teacherName = Session::get('staff_name');

        // Restore admin session
        $adminId = Session::get('impersonating_admin_id');
        $adminRole = Session::get('impersonating_admin_role');

        // Clean up impersonation and teacher vars
        Session::remove('is_impersonating');
        Session::remove('impersonating_admin_id');
        Session::remove('impersonating_admin_username');
        Session::remove('impersonating_admin_role');
        Session::remove('staff_id');
        Session::remove('staff_name');

        // Restore admin session
        Session::set('admin_logged_in', true);
        Session::set('admin_id', $adminId);
        Session::set('admin_username', $adminUsername);
        Session::set('user_role', $adminRole);

        // Log end of impersonation
        ActivityLogService::log(
            'admin',
            'end_impersonation',
            "Admin '{$adminUsername}' stopped impersonating teacher '{$teacherName}'.",
            $adminId,
            $adminUsername,
            'super_admin'
        );

        Session::flash('message', 'Returned to admin session.');
        header('Location: /admin/staff');
        exit();
    }

    public function showForgotPasswordForm() {
        View::render('teacher/forgot_password', [], null);
    }
    
    public function sendResetLink() {
        $email = filter_input(INPUT_POST, 'email', FILTER_VALIDATE_EMAIL);

        // This branch used to be empty, so an invalid address fell straight through as
        // boolean false and reached the reset service as ''. rs_admins holds accounts with a
        // blank email, so that matched a real user and filed a token under no address at all.
        if (!$email) {
            Session::flash('error', 'Please enter a valid email address.');
            header('Location: /teacher/forgot-password');
            exit();
        }

        $this->authService->sendResetLink($email);
        Session::flash('message', 'If an account with that email exists, a reset link has been sent.');
        header('Location: /teacher/forgot-password');
        exit();
    }
    /**
     * Shows the "Reset Password" form if the token from the email link is valid.
     */
    public function showResetPasswordForm()
    {
        $token = filter_input(INPUT_GET, 'token', FILTER_SANITIZE_SPECIAL_CHARS);

        // We need to proxy the call to the auth service
        if (!$token || !$this->authService->isTokenValid($token)) {
            Session::flash('error', 'This password reset link is invalid or has expired. Please try again.');
            header('Location: /teacher/forgot-password');
            exit();
        }

        // Get the email associated with the token to show it to the user for context
        $email = $this->authService->getEmailByToken($token);

        View::render('teacher/reset_password', [
            'token' => $token,
            'email' => $email, // For displaying "Resetting password for teacher@example.com"
            'error' => Session::flash('error')
        ], null); // Render without a layout
    }

    /**
     * Handles the submission of the new password from the reset form.
     */
    public function resetPassword()
    {
        $token = filter_input(INPUT_POST, 'token');
        $password = $_POST['password'] ?? '';
        $passwordConfirm = $_POST['password_confirm'] ?? '';

        // Validate passwords
        if (empty($password) || $password !== $passwordConfirm || strlen($password) < 8) {
            Session::flash('error', 'Passwords must match and be at least 8 characters long.');
            header('Location: /teacher/password/reset?token=' . urlencode($token));
            exit();
        }

        try {
            if ($this->authService->resetPassword($token, $password)) {
                Session::flash('message', 'Your password has been reset successfully. You can now log in.');
                header('Location: /teacher/login');
                exit();
            } else {
                // This can happen if the token expires between loading the form and submitting it
                Session::flash('error', 'This password reset link is invalid or has expired. Please request a new one.');
                header('Location: /teacher/forgot-password');
                exit();
            }
        } catch (\Exception $e) {
            error_log("Teacher Password Reset Error: " . $e->getMessage());
            Session::flash('error', 'An unexpected server error occurred while resetting your password.');
            header('Location: /teacher/password/reset?token=' . urlencode($token));
            exit();
        }
    }
}