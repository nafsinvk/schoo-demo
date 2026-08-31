<?php
namespace App\Controllers;

use App\Core\View;
use App\Core\Session;
use App\Services\PasswordResetService; // New Service
use App\Config\Database;

class PasswordResetController
{
    private PasswordResetService $passwordResetService;

    public function __construct()
    {
        $db = Database::getConnection();
        // The service will need to interact with different user models,
        // so we can pass them in here or instantiate them inside the service.
        // For now, let's pass them into the service.
        $this->passwordResetService = new PasswordResetService(
            $db,
            new \App\Models\Admin($db), // Pass Admin model
            new \App\Models\ParentModel($db) // Pass Parent model
            // Add other user models here later (e.g., new \App\Models\Student($db))
        );
    }

    /**
     * Shows the "Forgot Password" page.
     */
    public function showForgotPasswordForm()
    {
        View::render('auth/forgot_password', ['message' => Session::flash('message'), 'error' => Session::flash('error')], null);
    }

    /**
     * Handles the submission of the "Forgot Password" form.
     * Generates a token and sends the reset email.
     */
    public function sendResetLink()
    {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $email = filter_input(INPUT_POST, 'email', FILTER_VALIDATE_EMAIL);

            if (!$email) {
                Session::flash('error', 'Please enter a valid email address.');
                header('Location: /password/forgot');
                exit();
            }

            try {
        $this->passwordResetService->sendResetLink($email, 'password/reset'); 
        Session::flash('message', 'If an account with that email exists, a password reset link has been sent.');
        header('Location: /password/forgot');
        exit();
            } catch (\Exception $e) {
                error_log("Password reset error: " . $e->getMessage());
                Session::flash('error', 'An error occurred. Please try again later.');
                header('Location: /password/forgot');
                exit();
            }
        }
        // Redirect if not POST
        header('Location: /password/forgot');
        exit();
    }

    /**
     * Shows the "Reset Password" form if the token is valid.
     */
    public function showResetPasswordForm()
    {
        $token = $_GET['token'] ?? null;
        if (!$token || !$this->passwordResetService->isTokenValid($token)) {
            Session::flash('error', 'This password reset link is invalid or has expired.');
            header('Location: /password/forgot');
            exit();
        }

        View::render('auth/reset_password', ['token' => $token, 'error' => Session::flash('error')], null);
    }

    /**
     * Handles the submission of the new password.
     */
    public function resetPassword()
    {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $token = filter_input(INPUT_POST, 'token');
            $password = $_POST['password'] ?? '';
            $passwordConfirm = $_POST['password_confirm'] ?? '';

            // Basic validation
            if (empty($password) || $password !== $passwordConfirm) {
                Session::flash('error', 'Passwords do not match or are empty.');
                header('Location: /password/reset?token=' . urlencode($token));
                exit();
            }
            if (strlen($password) < 8) { // Example length check
                Session::flash('error', 'Password must be at least 8 characters long.');
                header('Location: /password/reset?token=' . urlencode($token));
                exit();
            }

            try {
                if ($this->passwordResetService->resetPassword($token, $password)) {
                    Session::flash('message', 'Your password has been reset successfully. You can now log in.');
                    // Redirect to the appropriate login page. For now, we'll assume the admin login.
                    header('Location: /admin/login');
                    exit();
                } else {
                    Session::flash('error', 'This password reset link is invalid or has expired.');
                    header('Location: /password/forgot');
                    exit();
                }
            } catch (\Exception $e) {
                error_log("Password reset failed: " . $e->getMessage());
                Session::flash('error', 'An error occurred while resetting your password.');
                header('Location: /password/reset?token=' . urlencode($token));
                exit();
            }
        }
        // Redirect if not POST
        header('Location: /password/forgot');
        exit();
    }
}