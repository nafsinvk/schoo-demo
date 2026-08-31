<?php

namespace App\Services;

use App\Models\Admin;
use App\Models\ParentModel;
use PDO;
use Exception;
use DateTime;       // <-- Add this
use DateInterval;   // <-- Add this

class PasswordResetService
{
    private PDO $db;
    private array $userModels;

    // Token expiration time in seconds (e.g., 1 hour)
    private const TOKEN_EXPIRATION_INTERVAL = 'PT2H30M';

    public function __construct(PDO $db, ...$userModels)
    {
        $this->db = $db;
        $this->userModels = $userModels;
    }

    /**
     * Generates a secure token, stores it, and sends the reset link email.
     */
    public function sendResetLink(string $email, string $resetUrlBase   ): bool
    {
        // A blank address must never reach the lookup below. rs_admins holds rows whose
        // email is '' (legacy accounts created without one), so findByEmail('') matches a
        // real user and the flow would happily mint a token filed under an empty address
        // and then try to mail it into the void.
        $email = trim($email);
        if ($email === '') {
            error_log('Password reset requested with an empty email address; ignoring.');
            return true; // same generic answer as an unknown address
        }

        // Check if the user exists in any of the user models
        $userFound = false;
        foreach ($this->userModels as $model) {
            if (method_exists($model, 'findByEmail') && $model->findByEmail($email)) {
                $userFound = true;
                break;
            }
        }

        // To prevent user enumeration, we proceed as if successful even if the user isn't found.
        // The success message in the controller will be generic.
        if (!$userFound) {
        error_log("Password reset requested for non-existent email: " . $email);
        return true; // Pretend success to prevent user enumeration
        }

    $resetLink = $this->createResetLink($email, $resetUrlBase);

    $subject = APP_NAME . " - Password Reset Request";
    $body = "You are receiving this email because we received a password reset request for your account.<br><br>";
    $body .= "Click the link below to set or reset your password:<br>";
    $body .= "<a href='{$resetLink}'>{$resetLink}</a><br><br>";
    $body .= "This link will expire in " . self::TOKEN_EXPIRATION_INTERVAL . ".<br><br>"; // Example: 'PT1H'
    $body .= "If you did not request a password reset, no further action is required."; 

        // Assuming you have an EmailService
        $emailService = new EmailService();
        return $emailService->sendEmail($email, $subject, $body);
    }

    /**
     * Mints a reset token for an address and returns the link, without sending anything.
     *
     * Split out of sendResetLink() so that other flows - notably provisioning a login for
     * a new staff member - can put a "set your password" link into their own email rather
     * than mailing a temporary password in clear text.
     */
    public function createResetLink(string $email, string $resetUrlBase): string
    {
        $token       = bin2hex(random_bytes(32));
        $currentTime = new \DateTime('now', new \DateTimeZone('UTC'));
        $this->storeToken($email, $token, $currentTime->format('Y-m-d H:i:s'));

        return APP_URL . $resetUrlBase . '?token=' . urlencode($token);
    }

    /**
     * Checks if a token is valid and not expired using DateTime for robust comparison.
     */
    public function isTokenValid(string $token): bool
    {
        $record = $this->getTokenRecord($token);

        if (!$record) {
            error_log("Token validation failed: Token ($token) not found in database.");
            return false;
        }

        try {
           $tokenCreatedAt = new \DateTime($record['created_at'], new \DateTimeZone('UTC'));
           $now = new \DateTime('now', new \DateTimeZone('UTC'));

            // 3. Define the expiration interval.
            $expirationInterval = new DateInterval(self::TOKEN_EXPIRATION_INTERVAL);

            $expirationTime = (clone $tokenCreatedAt)->add($expirationInterval);

            if ($now > $expirationTime) {
                error_log("Token validation failed: Token for email '" . $record['email'] . "' has expired. Created at: " . $record['created_at']);
                // It's good practice to clean up expired tokens.
                $this->deleteToken($record['email']);
                return false;
            }

        } catch (\Exception $e) {
            
                error_log("trying to debug error--: Token for email '" . $record['email'] . "' has expired. Created at: " . $record['created_at']);
            error_log("DateTime error during token validation: " . $e->getMessage());
            return false;
        }

        // If we reach here, the token is valid and has not expired.
        return true;
    }

   /**
 * Resets the password for any user type associated with the token's email.
 * This method will attempt to update the password in ALL provided user models
 * that match the email, accommodating users with multiple roles.
 */
public function resetPassword(string $token, string $newPassword): bool
{
    $record = $this->getTokenRecord($token);

    // 1. Validate the token first.
    if (!$this->isTokenValid($token) || !$record) {
        return false;
    }

    $email = $record['email'];
    $atLeastOneUserUpdated = false; // Use a more descriptive variable name

    // 2. Hash the new password once.
    $hashedPassword = password_hash($newPassword, PASSWORD_DEFAULT);

    // 3. Iterate through ALL user models without breaking after the first success.
    foreach ($this->userModels as $model) {
        // Check if the model has the required method and if an update is successful.
        if (method_exists($model, 'updatePasswordByEmail') && $model->updatePasswordByEmail($email, $hashedPassword)) {
            // The updatePasswordByEmail method itself will only update if the email exists in its table.
            // If it returns true, it means an update occurred for this user type.
            $atLeastOneUserUpdated = true;
            
            // --- DO NOT 'break' HERE ---
        }
    }

    // 4. If at least one user account was updated, the process is considered a success.
    if ($atLeastOneUserUpdated) {
        // Invalidate the token after all potential updates are done.
        $this->deleteToken($email);
        return true;
    }

    // Return false only if no user accounts were updated at all.
    return false;
}


  public function storeToken(string $email, string $token, string $currentTime): void
    {
        // No changes needed here. The database will store the timestamp correctly.
        $sql = "REPLACE INTO password_resets (email, token, created_at) VALUES (:email, :token, :current_time)";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':email' => $email, ':token' => $token, 'current_time' => $currentTime]);
    }

    public function getTokenRecord(string $token): ?array
    {
        // No changes needed here.
        $sql = "SELECT * FROM password_resets WHERE token = :token";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':token' => $token]);
        return $stmt->fetch() ?: null;
    }

    public function deleteToken(string $email): void
    {
        // No changes needed here.
        $sql = "DELETE FROM password_resets WHERE email = :email";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':email' => $email]);
    }
}