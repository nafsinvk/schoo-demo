<?php

namespace App\Controllers;

use App\Core\View;
use App\Core\Session;
use App\Services\AuthService;
use App\Services\ActivityLogService;
use App\Models\Admin; // Import Admin model
use App\Config\Database; // Import Database for PDO connection

class AuthController
{
    private AuthService $authService;
    private Admin $adminModel; // Keep AdminModel as a property if other methods need it

    public function __construct()
    {
        // Get the database connection
        $db = Database::getConnection();

        // Instantiate Admin model and pass the DB connection
        $this->adminModel = new Admin($db);

        // Instantiate AuthService and pass the Admin model
        $this->authService = new AuthService($this->adminModel);
    }

    public function redirectToLogin()
    {
        header('Location: /admin/login');
        exit();
    }

    public function showLogin()
    {
        if ($this->authService->isAdminLoggedIn()) {
        Session::set('user_role', 'admin'); // <-- Correct
        Session::set('admin_logged_in', true); // <-- Also important
            header('Location: /admin/fees'); // Redirect to fees page if already logged in
            exit();
        }
        // Render login view without a layout
        View::render('auth/login', ['error' => Session::flash('error')], null);
    }

    public function login()
    {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $username = $_POST['username'] ?? '';
            $password = $_POST['password'] ?? '';

            if ($this->authService->attemptLogin($username, $password)) {
                // Log successful admin login (session vars are set by now)
                ActivityLogService::log(
                    'auth',
                    'login',
                    "Admin login successful for '{$username}'."
                );

                // Redirect to forced password-change before anything else
                if (Session::get('must_change_password')) {
                    header('Location: /admin/change-password');
                    exit();
                }
                header('Location: /admin/fees');
                exit();
            } else {
                // Log the failed attempt (actor not in session — supply explicitly)
                ActivityLogService::log(
                    'auth',
                    'failed_login',
                    "Failed admin login attempt for username '{$username}'.",
                    null,
                    $username,
                    'admin'
                );

                // Login failed, set flash message and redirect back to login
                Session::flash('error', 'Invalid username or password.');
                header('Location: /admin/login');
                exit();
            }
        }
        // If not a POST request, redirect to login page
        header('Location: /admin/login');
        exit();
    }

    public function logout()
    {
        // Log before the session is destroyed
        ActivityLogService::log('auth', 'logout', 'Admin logged out.');
        $this->authService->logout();
        header('Location: /admin/login');
        exit();
    }

    // ── Forced password change on first login ─────────────────────────────────

    public function showChangePassword(): void
    {
        if (!$this->authService->isAdminLoggedIn()) {
            header('Location: /admin/login');
            exit();
        }
        View::render('admin/change_password', [
            'error'   => Session::flash('error'),
            'success' => Session::flash('success'),
        ], 'admin_layout');
    }

    public function changePassword(): void
    {
        if (!$this->authService->isAdminLoggedIn()) {
            header('Location: /admin/login');
            exit();
        }

        $current = $_POST['current_password'] ?? '';
        $new     = $_POST['new_password']     ?? '';
        $confirm = $_POST['confirm_password'] ?? '';

        $adminId = (int) Session::get('admin_id');
        $admin   = $this->adminModel->findById($adminId);

        if (!$admin || !password_verify($current, $admin['password_hash'])) {
            Session::flash('error', 'Current password is incorrect.');
            header('Location: /admin/change-password');
            exit();
        }

        if (strlen($new) < 8) {
            Session::flash('error', 'New password must be at least 8 characters.');
            header('Location: /admin/change-password');
            exit();
        }

        if ($new !== $confirm) {
            Session::flash('error', 'New passwords do not match.');
            header('Location: /admin/change-password');
            exit();
        }

        $this->adminModel->updatePassword($adminId, $new);
        unset($_SESSION['must_change_password']);

        Session::flash('success', 'Password updated successfully.');
        header('Location: /admin/fees');
        exit();
    }
}
