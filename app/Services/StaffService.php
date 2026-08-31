<?php
namespace App\Services;

use App\Models\StaffModel;
use App\Models\Admin; // Model for rs_admins table
use PDO;

class StaffService
{
    private PDO $db;
    private StaffModel $staffModel;
    private Admin $adminModel;

    public function __construct(PDO $db)
    {
        $this->db = $db;
        $this->staffModel = new StaffModel($db);
        $this->adminModel = new Admin($db);
    }

    public function getAllStaff($filters): array
    {
        return $this->staffModel->getAllStaff($filters);
    }

    public function findStaffById(int $staffId): ?array
    {
        return $this->staffModel->findById($staffId);
    }
/**
 * Creates the staff profile and, when asked for, the portal login that goes with it.
 *
 * Returns what actually happened so the caller can report it and write an audit entry:
 * ['staff_id', 'login_created', 'username', 'email_sent', 'login_error'].
 */
public function createStaff(array $data): array
{
    $this->db->beginTransaction();
    try {
        // 1. Create the staff profile
        $staffData = [
            'name' => $data['name'],
            'email' => $data['email'],
            'phone' => $data['phone'] ?? null,
            'cpr' => $data['cpr'] ?? null,
            'gender' => $data['gender'] ?? null,
            'nationality' => $data['nationality'] ?? null,
            'place' => $data['place'] ?? null,
            'status' => $data['status'] ?? 'active',
            'date_of_joining' => $data['date_of_joining'] ?: null,
        ];
        $newStaffId = $this->staffModel->create($staffData);
        if (!$newStaffId) {
            throw new \Exception("Could not create staff profile.");
        }

        // 2. Handle class assignments
        $this->staffModel->updateClassAssignments($newStaffId, $data['class_ids'] ?? []);

        $this->db->commit();
    } catch (\Exception $e) {
        $this->db->rollBack();
        throw $e;
    }

    $result = [
        'staff_id'      => $newStaffId,
        'login_created' => false,
        'username'      => null,
        'email_sent'    => false,
        'login_error'   => null,
    ];

    // The login is provisioned outside the transaction above: it sends an email, and a
    // profile that saved must not be rolled back because the mail server was unreachable.
    if (!empty($data['create_login'])) {
        try {
            $result = array_merge($result, $this->createLoginForExistingStaff($newStaffId));
        } catch (\Exception $e) {
            $result['login_error'] = $e->getMessage();
        }
    }

    return $result;
}

/**
 * RENAMED: Updates the staff profile and their class assignments.
 * Login details are handled separately.
 */
/**
 * Updates the staff profile, and keeps the linked login's contact details in step.
 *
 * @return array{login_synced:bool,username_changed:bool,sync_error:?string}
 */
public function updateStaff(int $staffId, array $data): array
{
    $this->db->beginTransaction();
    try {
        // ... (your existing validation for termination description) ...

        // Update the staff profile
        
           $staffData = [
            'name' => $data['name'],
            'email' => $data['email'],
            'phone' => $data['phone'] ?? null,
            'cpr' => $data['cpr'] ?? null,
            'gender' => $data['gender'] ?? null,
            'nationality' => $data['nationality'] ?? null,
            'place' => $data['place'] ?? null,
            'status' => $data['status'] ?? 'active',
            'date_of_joining' => $data['date_of_joining'] ?: null,
        ];
        $this->staffModel->update($staffId, $staffData);

        // Update class assignments
        $this->staffModel->updateClassAssignments($staffId, $data['class_ids'] ?? []);
        
        // Optional: If password is passed, update it (though it shouldn't be from this form)
        if (!empty($data['password'])) {
            $this->adminModel->updateAdminLoginByStaffId($staffId, [
                'password'  => $data['password'],
                'email'     => $data['email'],
                'full_name' => $data['name'],
            ]);
        }

        // Correcting a typo in someone's email used to leave their login pointing at the old
        // address, so the welcome mail and every password reset went nowhere.
        $sync = $this->adminModel->syncLoginContactByStaffId(
            $staffId,
            (string)$data['email'],
            (string)$data['name']
        );

        $this->db->commit();
    } catch (\Exception $e) {
        $this->db->rollBack();
        throw $e;
    }

    return [
        'login_synced'     => $sync['updated'],
        'username_changed' => $sync['username_changed'],
        'sync_error'       => $sync['error'],
    ];
}

public function createStaffAndLogin(array $data): void
{
    $this->db->beginTransaction();
    try {
        // 1. Create the staff profile
        $staffData = [
            'name' => $data['name'],
            'email' => $data['email'],
            'phone' => $data['phone'] ?? null,
            'cpr' => $data['cpr'] ?? null,
            'gender' => $data['gender'] ?? null,
            'nationality' => $data['nationality'] ?? null,
            'place' => $data['place'] ?? null,
            'status' => $data['status'], // <-- Use status from the form
            'date_of_joining' => $data['date_of_joining'] ?: null,
        ];
        $newStaffId = $this->staffModel->create($staffData);
        if (!$newStaffId) throw new \Exception("Could not create staff profile.");

        // 2. Create the associated login
        $loginData = [
            'username' => $data['username'],
            'password' => $data['password'],
            'email' => $data['email'],
            'full_name' => $data['name'],
            'role' => 'teacher',
            'staff_id' => $newStaffId
        ];
        $newAdminId = $this->adminModel->createAdminLogin($loginData);
        if (!$newAdminId) throw new \Exception("Could not create login. Username or email may already be in use.");

        // 3. Handle class assignments
        $this->staffModel->updateClassAssignments($newStaffId, $data['class_ids'] ?? []);

        $this->db->commit();
    } catch (\Exception $e) {
        $this->db->rollBack();
        throw $e;
    }
}

public function updateStaffAndLogin(int $staffId, array $data): void
{
    $this->db->beginTransaction();
    try {
        // If terminating, reason is mandatory
        if (($data['status'] === 'terminated') && empty(trim($data['termination_description']))) {
            throw new \Exception("A termination description is mandatory when status is 'Terminated'.");
        }
        
        // Update the staff profile
        $staffData = [
            'name' => $data['name'],
            'email' => $data['email'],
            'phone' => $data['phone'] ?? null,
            'cpr' => $data['cpr'] ?? null,
            'gender' => $data['gender'] ?? null,
            'nationality' => $data['nationality'] ?? null,
            'place' => $data['place'] ?? null,
            'status' => $data['status'], // <-- Use status from the form
            'date_of_joining' => $data['date_of_joining'] ?: null,
            'termination_date' => $data['termination_date'] ?: null,
            'termination_description' => ($data['status'] === 'terminated') ? $data['termination_description'] : null
        ];
        $this->staffModel->update($staffId, $staffData);

        // Update the associated login in rs_admins
        $loginData = ['email' => $data['email'], 'full_name' => $data['name']];
        if (!empty($data['password'])) {
            $loginData['password'] = $data['password'];
        }
        $this->adminModel->updateAdminLoginByStaffId($staffId, $loginData);

        // Update class assignments
        $this->staffModel->updateClassAssignments($staffId, $data['class_ids'] ?? []);

        $this->db->commit();
    } catch (\Exception $e) {
        $this->db->rollBack();
        throw $e;
    }
}
    
/**
 * Creates a login for an existing staff member and emails them a link to set a password.
 *
 * @return array{login_created:bool,username:string,email_sent:bool,admin_id:int}
 * @throws \Exception
 */
public function createLoginForExistingStaff(int $staffId): array
{
    $staff = $this->staffModel->findById($staffId);
    if (!$staff) {
        throw new \Exception("Staff member not found.");
    }
    if (!empty($staff['admin_id'])) {
        throw new \Exception("This staff member already has a login account.");
    }

    $email = trim((string)($staff['email'] ?? ''));
    if ($email === '') {
        // Both the username and the welcome email depend on it, and rs_admins has a unique
        // index on email, so a second blank one could not be stored anyway.
        throw new \Exception("This staff member has no email address. Add one to their profile first.");
    }

    // The teacher never learns this password - it exists only so the row has a valid hash
    // until they set their own through the emailed link.
    $placeholderPassword = bin2hex(random_bytes(16));

    $loginData = [
        'username' => $email,
        'password' => $placeholderPassword,
        'email'    => $email,
        'full_name'=> $staff['name'],
        'role'     => 'teacher',
        'staff_id' => $staffId,
    ];

    try {
        $newAdminId = $this->adminModel->createAdminLogin($loginData);
    } catch (\PDOException $e) {
        // The unique indexes on username / email / staff_id surface as a driver error.
        error_log('StaffService::createLoginForExistingStaff PDOException: ' . $e->getMessage());
        throw new \Exception("Could not create login - the email '{$email}' is already used by another account.");
    }

    if (!$newAdminId) {
        throw new \Exception("Could not create login for '{$email}'.");
    }

    return [
        'login_created' => true,
        'admin_id'      => (int)$newAdminId,
        'username'      => $email,
        'email_sent'    => $this->sendWelcomeEmail($staff['name'], $email),
    ];
}

/**
 * Re-sends the "set your password" email to a staff member who already has a login.
 *
 * The welcome link expires, and mail does get lost, so an admin needs a way to reissue it
 * without deleting and recreating the account.
 */
public function resendWelcomeEmail(int $staffId): array
{
    $staff = $this->staffModel->findById($staffId);
    if (!$staff) {
        throw new \Exception("Staff member not found.");
    }
    if (empty($staff['admin_id'])) {
        throw new \Exception("This staff member does not have a login account yet.");
    }

    $email = trim((string)($staff['email'] ?? ''));
    if ($email === '') {
        throw new \Exception("This staff member has no email address to send to.");
    }

    return [
        'username'   => $email,
        'email_sent' => $this->sendWelcomeEmail($staff['name'], $email),
    ];
}

/**
 * Mints a password-set link and mails it. Never throws - a failed send is reported back so
 * the admin can be told to share the link another way rather than losing the account.
 */
private function sendWelcomeEmail(string $name, string $email): bool
{
    try {
        $resetService = new PasswordResetService($this->db, $this->adminModel);
        $link = $resetService->createResetLink($email, 'teacher/password/reset');

        return (new EmailService())->sendStaffWelcomeEmail($email, $name, $email, $link);
    } catch (\Throwable $e) {
        error_log("StaffService: welcome email to {$email} failed: " . $e->getMessage());
        return false;
    }
}
}
