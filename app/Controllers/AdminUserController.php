<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\View;
use App\Core\Session;
use App\Middleware\AuthMiddleware;
use App\Models\Admin;
use App\Services\EmailService;
use App\Services\ActivityLogService;
use App\Config\Database;

/**
 * Manages admin-role users (create, list, enable/disable).
 * Deletion is intentionally not supported — accounts are disabled instead,
 * preserving the audit trail of who created payments / records.
 */
class AdminUserController
{
    private Admin $adminModel;
    private EmailService $emailService;

    public function __construct()
    {
        AuthMiddleware::requireSuperAdmin();
        $db = Database::getConnection();
        $this->adminModel   = new Admin($db);
        $this->emailService = new EmailService();
    }

    // ── List ─────────────────────────────────────────────────────────────────

    public function index(): void
    {
        $admins = $this->adminModel->getAllAdmins();

        View::render('admin/admins/index', [
            'admins' => $admins,
        ], 'admin_layout');
    }

    // ── Create form ───────────────────────────────────────────────────────────

    public function create(): void
    {
        $old = $_SESSION['flash_old_input'] ?? [];
        unset($_SESSION['flash_old_input']);
        View::render('admin/admins/create', [
            'old' => $old,
        ], 'admin_layout');
    }

    // ── Store new admin ───────────────────────────────────────────────────────

    public function store(): void
    {
        $name     = trim($_POST['name']     ?? '');
        $username = trim($_POST['username'] ?? '');
        $email    = trim($_POST['email']    ?? '');

        // ── Validation ────────────────────────────────────────────────
        $errors = [];

        if ($name === '') {
            $errors[] = 'Full name is required.';
        }
        if ($username === '') {
            $errors[] = 'Username is required.';
        } elseif (!preg_match('/^[a-z0-9_\-]{3,30}$/', $username)) {
            $errors[] = 'Username must be 3–30 characters and may only contain lowercase letters, numbers, underscores and hyphens.';
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'A valid email address is required.';
        }

        if ($errors) {
            Session::flash('error', implode(' ', $errors));
            $_SESSION['flash_old_input'] = compact('name', 'username', 'email');
            header('Location: /admin/admins/create');
            exit();
        }

        // ── Uniqueness checks ─────────────────────────────────────────
        if ($this->adminModel->usernameExists($username)) {
            Session::flash('error', "Username \"{$username}\" is already taken. Please choose another.");
            $_SESSION['flash_old_input'] = compact('name', 'email');
            header('Location: /admin/admins/create');
            exit();
        }

        // The email column has a UNIQUE constraint across ALL rows in rs_admins
        // (both 'admin' and 'teacher' roles), so the same email cannot be used twice.
        $emailUsedByAdmin   = $this->adminModel->emailExistsForRole($email, 'admin');
        $emailUsedByTeacher = $this->adminModel->emailExistsForRole($email, 'teacher');

        if ($emailUsedByAdmin) {
            Session::flash('error', "An admin account with the email \"{$email}\" already exists.");
            $_SESSION['flash_old_input'] = compact('name', 'username');
            header('Location: /admin/admins/create');
            exit();
        }

        if ($emailUsedByTeacher) {
            Session::flash('error', "The email \"{$email}\" is already linked to a teacher account. The database requires unique emails — please use a different email address for this admin account.");
            $_SESSION['flash_old_input'] = compact('name', 'username');
            header('Location: /admin/admins/create');
            exit();
        }

        // ── Create ────────────────────────────────────────────────────
        $tempPassword = self::generateTempPassword();

        try {
            $this->adminModel->createAdmin([
                'name'     => $name,
                'username' => $username,
                'email'    => $email,
                'password' => $tempPassword,
            ]);
        } catch (\PDOException $e) {
            error_log('AdminUserController::store PDOException: ' . $e->getMessage());
            Session::flash('error', 'A database error occurred while creating the account. Please try again.');
            $_SESSION['flash_old_input'] = compact('name', 'username', 'email');
            header('Location: /admin/admins/create');
            exit();
        }

        // ── Send welcome email ────────────────────────────────────────
        $emailSent = $this->emailService->sendAdminWelcomeEmail($email, $name, $username, $tempPassword);

        $msg = "Admin user \"{$username}\" created successfully. They must change their password on first login.";

        if (!$emailSent) {
            $msg .= ' Warning: the welcome email could not be delivered — share the temporary password manually: ' . $tempPassword;
        }

        ActivityLogService::log(
            'admin_users',
            'create_admin',
            "Created new admin user: '{$username}' ({$name}, {$email})."
        );

        Session::flash('success', $msg);
        header('Location: /admin/admins');
        exit();
    }

    // ── Enable / Disable admin portal toggle ─────────────────────────────────

    public function toggle(int $id): void
    {
        $admin = $this->adminModel->findById($id);

        if (!$admin || empty($admin['has_admin_role'])) {
            Session::flash('error', 'Admin user not found.');
            header('Location: /admin/admins');
            exit();
        }

        // Self-disable protection
        if ($id === (int) Session::get('admin_id')) {
            Session::flash('error', 'You cannot disable your own admin account.');
            header('Location: /admin/admins');
            exit();
        }

        $newActive = (int)$admin['is_admin_active'] ? 0 : 1;
        $this->adminModel->setAdminActive($id, (bool) $newActive);

        if (!empty($admin['email'])) {
            $this->emailService->sendAdminStatusEmail(
                $admin['email'],
                $admin['name'],
                (bool) $newActive
            );
        }

        $label = $newActive ? 'enabled' : 'disabled';
        ActivityLogService::log(
            'admin_users',
            $newActive ? 'enable_admin' : 'disable_admin',
            "Admin portal access for '{$admin['name']}' (ID {$id}) {$label}."
        );
        Session::flash('success', "Admin portal access for \"{$admin['name']}\" has been {$label}.");
        header('Location: /admin/admins');
        exit();
    }

    // ── Enable / Disable teacher portal toggle (for dual-role users) ──────────

    public function toggleTeacher(int $id): void
    {
        $admin = $this->adminModel->findById($id);

        if (!$admin || empty($admin['has_admin_role'])) {
            Session::flash('error', 'User not found.');
            header('Location: /admin/admins');
            exit();
        }

        $newActive = (int)$admin['is_teacher_active'] ? 0 : 1;
        $this->adminModel->setTeacherActive($id, (bool) $newActive);

        $label = $newActive ? 'enabled' : 'disabled';
        ActivityLogService::log(
            'admin_users',
            $newActive ? 'enable_teacher' : 'disable_teacher',
            "Teacher portal access for '{$admin['name']}' (ID {$id}) {$label}."
        );
        Session::flash('success', "Teacher portal access for \"{$admin['name']}\" has been {$label}.");
        header('Location: /admin/admins');
        exit();
    }

    // ── Grant / Revoke super-admin privilege ────────────────────────────────

    public function toggleSuperAdmin(int $id): void
    {
        $admin = $this->adminModel->findById($id);

        if (!$admin || empty($admin['has_admin_role'])) {
            Session::flash('error', 'Admin user not found.');
            header('Location: /admin/admins');
            exit();
        }

        // Prevent self-demotion — a super-admin cannot strip their own privilege
        if ($id === (int) Session::get('admin_id')) {
            Session::flash('error', 'You cannot change your own super-admin status.');
            header('Location: /admin/admins');
            exit();
        }

        $newValue = empty($admin['is_super_admin']) ? true : false;

        // Super-admin can only be granted to users with an active admin portal
        if ($newValue && empty($admin['is_admin_active'])) {
            Session::flash('error', "\"{$admin['name']}\" does not have an active admin account. Enable their admin portal access before granting super-admin privileges.");
            header('Location: /admin/admins');
            exit();
        }
        $this->adminModel->setSuperAdmin($id, $newValue);

        // Notify the user — no password is changed, just access level
        if (!empty($admin['email'])) {
            $this->emailService->sendSuperAdminStatusEmail(
                $admin['email'],
                $admin['name'],
                $admin['username'],
                $newValue
            );
        }

        $label = $newValue ? 'granted' : 'revoked';
        ActivityLogService::log(
            'admin_users',
            $newValue ? 'grant_super_admin' : 'revoke_super_admin',
            "Super-admin privilege {$label} for '{$admin['name']}' (ID {$id})."
        );

        Session::flash('success', "Super-admin privilege has been {$label} for \"{$admin['name']}\". A notification email has been sent.");
        header('Location: /admin/admins');
        exit();
    }

    // ── Promote teacher to admin search form ─────────────────────────────────

    public function promote(): void
    {
        $found = null;
        $search = trim($_GET['q'] ?? '');

        if ($search !== '') {
            $found = $this->adminModel->findForPromotion($search);
            if (!$found) {
                Session::flash('error', "No user found matching \"" . htmlspecialchars($search) . "\".");
            }
        }

        View::render('admin/admins/promote', [
            'found'  => $found,
            'search' => $search,
        ], 'admin_layout');
    }

    // ── Process promotion ────────────────────────────────────────────────────

    public function promoteStore(): void
    {
        $id = (int) ($_POST['user_id'] ?? 0);

        if ($id <= 0) {
            Session::flash('error', 'Invalid user selected.');
            header('Location: /admin/admins/promote');
            exit();
        }

        $user = $this->adminModel->findById($id);

        if (!$user) {
            Session::flash('error', 'User not found.');
            header('Location: /admin/admins/promote');
            exit();
        }

        if (!empty($user['has_admin_role'])) {
            Session::flash('error', "\"{$user['name']}\" already has admin access.");
            header('Location: /admin/admins');
            exit();
        }

        $this->adminModel->promoteToAdmin($id);

        // Send welcome email with their existing username and a new temp password
        $tempPassword = self::generateTempPassword();
        $this->adminModel->updatePassword($id, $tempPassword);

        $emailSent = false;
        if (!empty($user['email'])) {
            $emailSent = $this->emailService->sendAdminWelcomeEmail(
                $user['email'],
                $user['name'],
                $user['username'],
                $tempPassword
            );
        }

        $msg = "\"{$user['name']}\" has been granted admin access. They can now log in at /admin/login using their existing username. A new temporary password has been set and they must change it on first admin login.";

        if (!$emailSent) {
            $msg .= " Warning: welcome email could not be delivered — share the temporary password manually: {$tempPassword}";
        }

        ActivityLogService::log(
            'admin_users',
            'promote_to_admin',
            "Teacher '{$user['username']}' ({$user['name']}, ID {$id}) promoted to admin."
        );

        Session::flash('success', $msg);
        header('Location: /admin/admins');
        exit();
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    /**
     * Generate a strong, readable temporary password.
     * Guarantees at least one uppercase, one lowercase, one digit and one symbol.
     */
    private static function generateTempPassword(): string
    {
        $lower   = 'abcdefghjkmnpqrstuvwxyz'; // exclude confusable chars: i, l, o
        $upper   = 'ABCDEFGHJKMNPQRSTUVWXYZ'; // exclude I, O
        $digits  = '23456789';                 // exclude 0, 1
        $special = '@!#$';

        $chars = [
            $upper[random_int(0, strlen($upper) - 1)],
            $upper[random_int(0, strlen($upper) - 1)],
            $lower[random_int(0, strlen($lower) - 1)],
            $lower[random_int(0, strlen($lower) - 1)],
            $lower[random_int(0, strlen($lower) - 1)],
            $digits[random_int(0, strlen($digits) - 1)],
            $digits[random_int(0, strlen($digits) - 1)],
            $special[random_int(0, strlen($special) - 1)],
        ];

        shuffle($chars);
        return implode('', $chars);
    }
}
