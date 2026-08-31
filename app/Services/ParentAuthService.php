<?php
namespace App\Services;

use App\Models\ParentModel;
use App\Models\Student;
use App\Core\Session;
use DateTime;
use DateInterval;

class ParentAuthService
{
    private ParentModel $parentModel;
    private Student $studentModel;
    private const TOKEN_EXPIRATION_INTERVAL = 'PT1H'; // 1 hour for reset links
    private PasswordResetService $passwordResetService; 

    public function __construct(ParentModel $parentModel, Student $studentModel,
        PasswordResetService $passwordResetService)
    {
        $this->parentModel = $parentModel;
        $this->studentModel = $studentModel;
        $this->passwordResetService = $passwordResetService; 
    }

    /**
     * @param bool $rememberMe Accepted for call-site compatibility and ignored.
     *                         "Remember me" was never implemented — a token was minted
     *                         and stored in plain text but no code path ever read it
     *                         back, so it left long-lived secrets in the database while
     *                         doing nothing. Removed rather than half-built.
     */
    public function attemptLogin(string $email, string $password, bool $rememberMe = false): bool
    {
        $parent = $this->parentModel->findByEmail($email);

        if ($parent && !empty($parent['password_hash']) && password_verify($password, $parent['password_hash'])) {
            // Regenerate session ID for security
            session_regenerate_id(true);

            Session::set('parent_logged_in', true);
            Session::set('parent_id', $parent['idParents']);
            Session::set('parent_name', $parent['name']);

            return true;
        }
        return false;
    }

    public function logout()
    {
        // Clear any token left over from the retired "remember me" feature, and expire
        // the cookie it used to set, so old browsers stop sending it.
        $parentId = Session::get('parent_id');
        if ($parentId) {
            $this->parentModel->clearRememberToken($parentId);
        }
        setcookie('remember_me', '', time() - 3600, '/');

        Session::destroy();
    }

    
/**
 * Validates a parent by their email and confirms their identity by matching
 * either their child's CPR number OR their child's Date of Birth.
 * If successful, it triggers the password reset/setup link email.
 *
 * @param string      $email The parent's email address.
 * @param string|null $childCpr The child's CPR number provided by the parent.
 * @param string|null $childDob The child's Date of Birth provided by the parent (formatted as Y-m-d).
 * @return bool True if validation succeeds and the link-sending process is initiated.
 */
public function validateParentAndChild(string $email, ?string $childCpr, ?string $childDob): bool
{
    // 1. Find the parent by their email address.
    $parent = $this->parentModel->findByEmail($email);
    if (!$parent) { 
        error_log("Parent validation failed: Email not found for {$email}");
        return false;
    }

    $child = $this->studentModel->findChildByParentAndCprOrDob($parent['idParents'], $childCpr, $childDob);
    if (!$child) {
        // Silently fail if no matching child is found.
        error_log("Parent validation failed: No child found for parent ID {$parent['idParents']} matching the provided CPR or DOB.");
        return false;
    }

    
        return $this->passwordResetService->sendResetLink($email, 'parent/password/reset');
}
    // --- Re-use PasswordResetService logic (or duplicate for separation) ---
    public function isTokenValid(string $token): bool
    {
        return $this->passwordResetService->isTokenValid($token);
        return $passwordResetService->isTokenValid($token);
    }

    public function getEmailByToken(string $token): ?string
    {
        $passwordResetService = new PasswordResetService(\App\Config\Database::getConnection());
        $record = $passwordResetService->getTokenRecord($token); // Make getTokenRecord public in PasswordResetService
        return $record['email'] ?? null;
    }

    public function setOrResetPassword(string $token, string $newPassword): bool
    {
        $passwordResetService = new PasswordResetService(
            \App\Config\Database::getConnection(),
            $this->parentModel
        );
        return $passwordResetService->resetPassword($token, $newPassword);
    }

}