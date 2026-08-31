<?php

namespace App\Services;

use App\Models\Admin; // Ensure this use statement is present
use App\Core\Session;

class AuthService
{
    private Admin $adminModel; // Dependency on Admin model

    // Inject AdminModel into the constructor
    public function __construct(Admin $adminModel)
    {
        $this->adminModel = $adminModel;
    }

    public function attemptLogin(string $username, string $password): bool
    {
        error_log("[AUTH_DEBUG] attemptLogin() called for username='{$username}'");

        $admin = $this->adminModel->findByUsername($username);

        if (!$admin) {
            error_log("[AUTH_DEBUG] username='{$username}' NOT FOUND in rs_admins");
            return false;
        }

        if (!isset($admin['password_hash'])) {
            error_log("[AUTH_DEBUG] username='{$username}' found but password_hash column is missing from result");
            return false;
        }

        error_log("[AUTH_DEBUG] username='{$username}' found — id={$admin['id']} role={$admin['role']} is_active=" . ($admin['is_active'] ?? 'N/A') . " is_admin_active=" . ($admin['is_admin_active'] ?? 'N/A'));

        if (!password_verify($password, $admin['password_hash'])) {
            error_log("[AUTH_DEBUG] username='{$username}' — password_verify() FAILED");
            return false;
        }

        error_log("[AUTH_DEBUG] username='{$username}' — password_verify() passed");

        // Who may use the admin portal.
        //
        // The flag decides, not the role column. `role` holds one value, so it cannot
        // describe somebody who is both a teacher and an office user — and the teacher
        // side already moved to a flag for exactly that reason (see StaffAuthService,
        // "Replaces the old role='teacher' check so that dual-role users work"). This
        // side had been left on the old check, so an account granted admin access while
        // role='teacher' was rejected before its flag was ever read.
        //
        // The role column is still honoured as the fallback for rows the dual-role
        // migration never touched, where the flags are absent entirely.
        $role = $admin['role'] ?? 'admin';
        $isAdminRole = in_array($role, ['admin', 'super_admin'], true);
        $hasFlags = array_key_exists('is_admin_active', $admin);

        $mayUseAdminPortal = $hasFlags
            ? ((int)$admin['is_admin_active'] === 1 || (int)($admin['has_admin_role'] ?? 0) === 1)
            : $isAdminRole;

        if (!$mayUseAdminPortal) {
            error_log("[AUTH_BLOCKED] username='{$username}' — no admin portal access (role='{$role}')");
            return false;
        }

        // Separate question: is the account switched off altogether? A disabled account
        // cannot use either portal, whatever its per-portal flags say.
        $isActive = (int)($admin['is_active'] ?? 1) === 1;

        error_log("[AUTH_DEBUG] username='{$username}' — resolved isActive=" . ($isActive ? '1' : '0') . " role={$role}");

        if (!$isActive) {
            error_log("[AUTH_BLOCKED] username='{$username}' — account is disabled, login rejected");
            return false;
        }

        Session::set('admin_logged_in', true);
        Session::set('admin_id', $admin['id']);
        Session::set('admin_username', $admin['username']);
        // Normalise role: treat super_admin as admin for middleware checks;
        // the is_super_admin session key carries the privilege distinction.
        Session::set('user_role', 'admin');
        Session::set('is_super_admin', !empty($admin['is_super_admin']) || $role === 'super_admin');

        // Signal that the user must set a new password before doing anything else
        if (!empty($admin['must_change_password'])) {
            Session::set('must_change_password', true);
        } else {
            // Session::delete() does not exist — use unset directly
            unset($_SESSION['must_change_password']);
        }

        error_log("[AUTH_DEBUG] username='{$username}' — login SUCCESS, session set");
        return true;
    }

    public function logout(): void
    {
        Session::destroy();
    }

    public function isAdminLoggedIn(): bool
    {
        return Session::has('admin_logged_in') && Session::get('admin_logged_in') === true;
    }
}
