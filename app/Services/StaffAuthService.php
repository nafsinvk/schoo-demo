<?php

namespace App\Services;
use App\Models\Admin;
use App\Core\Session;
use App\Services\PasswordResetService;

class StaffAuthService
{
    private Admin $adminModel;
    
    private PasswordResetService $passwordResetService; // Add property
        public function __construct(Admin $adminModel) {
        $this->adminModel = $adminModel;
        // Instantiate the generic service, telling it to only operate on the Admin model
        $this->passwordResetService = new PasswordResetService(\App\Config\Database::getConnection(), $this->adminModel);
    }

    public function attemptLogin(string $username, string $password): bool
    {
        // 1. Find the user by their username first.
        $admin = $this->adminModel->findByUsername($username);

        // --- DETAILED FAILURE LOGGING ---

        // Case 1: User does not exist at all.
        if (!$admin) {
            error_log("[AUTH_FAILURE] Login attempt failed for username '{$username}': User not found in rs_admins table.");
            return false;
        }

        // Case 2: the account is switched off altogether.
        //
        // Checked before the per-portal flag, and separately from it. Only is_teacher_active
        // was tested here, so disabling somebody's account locked them out of the admin
        // portal while leaving the teacher portal open to them — a disabled account could
        // still take a register and read parents' contact details.
        if (array_key_exists('is_active', $admin) && (int)$admin['is_active'] !== 1) {
            error_log("[AUTH_FAILURE] Login attempt failed for username '{$username}': account is disabled.");
            return false;
        }

        // Case 3: the account exists and is live, but teacher access is not granted.
        // A flag rather than role='teacher', so somebody can hold both portals at once.
        if (empty($admin['is_teacher_active'])) {
            error_log("[AUTH_FAILURE] Login attempt failed for username '{$username}': teacher portal access not active.");
            return false;
        }

        // Case 4: teacher access is granted but nothing ties the account to a staff
        // record, so there is no roster to show. Without this the session carries a null
        // staff_id and every class query silently returns nothing.
        if (empty($admin['staff_id'])) {
            error_log("[AUTH_FAILURE] Login attempt failed for username '{$username}': no staff record linked to this account.");
            return false;
        }
        
        // Case 5: everything checks out, but the password does not match.
        if (!password_verify($password, $admin['password_hash'])) {
            error_log("[AUTH_FAILURE] Login attempt failed for username '{$username}': Password verification failed.");
            return false;
        }

        // --- SUCCESS ---
        // If all checks pass, the login is successful.
        error_log("[AUTH_SUCCESS] Successful login for teacher '{$username}' (Staff ID: {$admin['staff_id']}).");

        session_regenerate_id(true);
        Session::set('user_role', 'teacher');
        Session::set('staff_id', $admin['staff_id']); // Store staff_id, not admin_id
        Session::set('staff_name', $admin['name']);
        
        return true;
    }

    public function logout() { Session::destroy(); }

    // Methods to proxy to PasswordResetService for teachers
    public function sendResetLink(string $email): bool
    {
        $prService = new PasswordResetService(\App\Config\Database::getConnection(), $this->adminModel);
        return $prService->sendResetLink($email, 'teacher/password/reset');
    }
    
     public function isTokenValid(string $token): bool
    {
        return $this->passwordResetService->isTokenValid($token);
    }
     public function getEmailByToken(string $token): ?string
    {
        // For this to work, getTokenRecord() in PasswordResetService must be public
        $record = $this->passwordResetService->getTokenRecord($token);
        return $record['email'] ?? null;
    }
    public function resetPassword(string $token, string $newPassword): bool
    {
        return $this->passwordResetService->resetPassword($token, $newPassword);
    }
}