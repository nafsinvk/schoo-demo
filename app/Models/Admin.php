<?php
declare(strict_types=1);

namespace App\Models;

use PDO;
use PDOException;

class Admin
{
    private PDO $db;
    private string $table = 'rs_admins'; // Table name with prefix

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    public function findByUsername(string $username): ?array
    {
        $stmt = $this->db->prepare("SELECT * FROM {$this->table} WHERE username = :username");
        $stmt->execute(['username' => $username]);
        $admin = $stmt->fetch();
        return $admin ?: null;
    }

    public function findById(int $id): ?array
    {
        $stmt = $this->db->prepare("SELECT * FROM {$this->table} WHERE id = :id");
        $stmt->execute([':id' => $id]);
        return $stmt->fetch() ?: null;
    }

    /**
     * Return all users who have ever been granted admin access (has_admin_role = 1).
     * Includes dual-role users who are also teachers.
     */
    public function getAllAdmins(): array
    {
        $stmt = $this->db->query("
            SELECT id, username, name, email, role,
                   is_active, has_admin_role, is_admin_active, is_teacher_active,
                   is_super_admin, must_change_password, created_at
            FROM {$this->table}
            WHERE has_admin_role = 1
            ORDER BY is_super_admin DESC, name ASC
        ");
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Grant or revoke super-admin privilege for an admin user.
     */
    public function setSuperAdmin(int $id, bool $value): bool
    {
        $stmt = $this->db->prepare("
            UPDATE {$this->table} SET is_super_admin = :v WHERE id = :id
        ");
        return $stmt->execute([':v' => (int)$value, ':id' => $id]);
    }

    /**
     * Create a brand-new admin user.
     * Password is bcrypt-hashed. must_change_password = 1 forces a password
     * change on first login.
     *
     * @throws PDOException on duplicate username/email
     */
    public function createAdmin(array $data): int
    {
        $hash = password_hash($data['password'], PASSWORD_BCRYPT);
        $stmt = $this->db->prepare("
            INSERT INTO {$this->table}
                (username, password_hash, email, name, role,
                 is_active, has_admin_role, is_admin_active, must_change_password)
            VALUES
                (:username, :password_hash, :email, :name, 'admin',
                 1, 1, 1, 1)
        ");
        $stmt->execute([
            ':username'      => $data['username'],
            ':password_hash' => $hash,
            ':email'         => $data['email'],
            ':name'          => $data['name'],
        ]);
        return (int) $this->db->lastInsertId();
    }

    /**
     * Enable or disable the admin portal for a user.
     */
    public function setAdminActive(int $id, bool $active): bool
    {
        $stmt = $this->db->prepare("
            UPDATE {$this->table} SET is_admin_active = :active WHERE id = :id
        ");
        return $stmt->execute([':active' => (int)$active, ':id' => $id]);
    }

    /**
     * Enable or disable the teacher portal for a user.
     */
    public function setTeacherActive(int $id, bool $active): bool
    {
        $stmt = $this->db->prepare("
            UPDATE {$this->table} SET is_teacher_active = :active WHERE id = :id
        ");
        return $stmt->execute([':active' => (int)$active, ':id' => $id]);
    }

    /**
     * Legacy wrapper — used by older code paths.
     * @deprecated Use setAdminActive() or setTeacherActive() instead.
     */
    public function setActiveStatus(int $id, bool $active): bool
    {
        return $this->setAdminActive($id, $active);
    }

    /**
     * Grant admin portal access to an existing teacher (or any user) without
     * changing their primary role or username/password.
     * Sets has_admin_role=1, is_admin_active=1, must_change_password=1.
     */
    public function promoteToAdmin(int $id): bool
    {
        $stmt = $this->db->prepare("
            UPDATE {$this->table}
               SET has_admin_role  = 1,
                   is_admin_active = 1,
                   must_change_password = 1
             WHERE id = :id
        ");
        return $stmt->execute([':id' => $id]);
    }

    /**
     * Find a non-admin teacher by username or email — used for the
     * "promote teacher to admin" search.
     * Returns null if not found or if already an admin.
     */
    public function findForPromotion(string $search): ?array
    {
        $stmt = $this->db->prepare("
            SELECT id, username, name, email, role,
                   is_teacher_active, has_admin_role, is_admin_active, staff_id
            FROM {$this->table}
            WHERE (username = :u OR email = :e)
            LIMIT 1
        ");
        $stmt->execute([':u' => $search, ':e' => $search]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /**
     * Update the password and clear the must_change_password flag.
     */
    public function updatePassword(int $id, string $newPassword): bool
    {
        $hash = password_hash($newPassword, PASSWORD_BCRYPT);
        $stmt = $this->db->prepare("
            UPDATE {$this->table}
               SET password_hash = :hash, must_change_password = 0
             WHERE id = :id
        ");
        return $stmt->execute([':hash' => $hash, ':id' => $id]);
    }

    /**
     * Returns true if the given username already exists (any role).
     */
    public function usernameExists(string $username): bool
    {
        $stmt = $this->db->prepare("
            SELECT COUNT(*) FROM {$this->table} WHERE username = :username
        ");
        $stmt->execute([':username' => $username]);
        return (int)$stmt->fetchColumn() > 0;
    }

    /**
     * Returns true if the email is already used by a user with the given role.
     * Used to avoid silent email-ambiguity in password resets.
     */
    public function emailExistsForRole(string $email, string $role): bool
    {
        $stmt = $this->db->prepare("
            SELECT COUNT(*) FROM {$this->table}
             WHERE email = :email AND role = :role
        ");
        $stmt->execute([':email' => $email, ':role' => $role]);
        return (int)$stmt->fetchColumn() > 0;
    }
public function findByEmail(string $email): ?array
{
    $stmt = $this->db->prepare("SELECT * FROM rs_admins WHERE email = :email");
    $stmt->execute([':email' => $email]);
    return $stmt->fetch() ?: null;
}

public function updatePasswordByEmail(string $email, string $hashedPassword): bool
{
    $stmt = $this->db->prepare("UPDATE rs_admins SET password_hash = :password WHERE email = :email");
    return $stmt->execute([':password' => $hashedPassword, ':email' => $email]);
}
    // Function to add an admin, for initial setup or administrative purposes.
    // Changed password_hash column name to match likely schema and used bcrypt
    public function addAdmin(string $username, string $password, string $fullName, ?string $email = null, string $role = 'admin'): int
    {
        $hashedPassword = password_hash($password, PASSWORD_BCRYPT);
        if ($hashedPassword === false) {
            throw new \RuntimeException("Failed to hash password.");
        }
        // Assumes rs_admins has username, password_hash, full_name, email, role, created_at, updated_at
        $stmt = $this->db->prepare("INSERT INTO {$this->table} (username, password, full_name, email, role, created_at, updated_at) VALUES (:username, :password, :full_name, :email, :role, NOW(), NOW())");
        $executed = $stmt->execute([
            'username' => $username,
            'password' => $hashedPassword, // Use 'password' column name if that's your actual column for the hash
            'full_name' => $fullName,
            'email' => $email,
            'role' => $role
        ]);

        if ($executed) {
            return (int)$this->db->lastInsertId();
        }
        return 0; // Indicate failure
    }
    
/**
 * Creates a login for a member of staff.
 *
 * The per-portal flags are set here, from the role. They used to be left out of the
 * INSERT entirely, and every one of them defaults to 0 in the schema — so an account
 * created for a teacher came out with is_teacher_active = 0 and could not log in at all.
 * Older teachers were unaffected only because the dual-role migration had backfilled
 * their flags; everyone created after it was locked out from the moment of creation.
 *
 * Which portal a role implies:
 *   teacher     -> the teacher portal
 *   admin       -> the admin portal
 *   super_admin -> the admin portal, with the extra privilege
 */
public function createAdminLogin(array $data): int|false
{
    $role = $data['role'] ?? 'teacher';
    $isTeacher = ($role === 'teacher');
    $isAdmin   = in_array($role, ['admin', 'super_admin'], true);

    $hashedPassword = password_hash($data['password'], PASSWORD_DEFAULT);
    $sql = "INSERT INTO rs_admins
                (username, password_hash, email, name, role, staff_id,
                 is_active, is_teacher_active, has_admin_role, is_admin_active, is_super_admin)
            VALUES
                (:username, :password, :email, :full_name, :role, :staff_id,
                 1, :is_teacher, :has_admin, :is_admin, :is_super)";
    $stmt = $this->db->prepare($sql);
    $success = $stmt->execute([
        'username'   => $data['username'],
        'password'   => $hashedPassword,
        'email'      => $data['email'],
        'full_name'  => $data['full_name'],
        'role'       => $role,
        'staff_id'   => $data['staff_id'],
        'is_teacher' => $isTeacher ? 1 : 0,
        'has_admin'  => $isAdmin ? 1 : 0,
        'is_admin'   => $isAdmin ? 1 : 0,
        'is_super'   => ($role === 'super_admin') ? 1 : 0,
    ]);

    return $success ? (int)$this->db->lastInsertId() : false;
}

/**
 * Keeps a staff member's login reachable after their profile is edited.
 *
 * rs_admins.email is what password reset matches on and what the welcome mail is sent to,
 * so a login carrying a stale (or blank) address is an account nobody can recover. The
 * username follows the email only when it was derived from it in the first place - an
 * admin whose handle is 'latchaali' must not be renamed out from under themselves.
 *
 * @return array{updated:bool,username_changed:bool,error:?string}
 */
public function syncLoginContactByStaffId(int $staffId, string $email, string $name): array
{
    $email = trim($email);
    $out   = ['updated' => false, 'username_changed' => false, 'error' => null];

    if ($email === '') {
        return $out; // nothing to sync to; leave whatever is there alone
    }

    $stmt = $this->db->prepare("SELECT id, username, email FROM rs_admins WHERE staff_id = :staff_id");
    $stmt->execute(['staff_id' => $staffId]);
    $login = $stmt->fetch();

    if (!$login) {
        return $out; // staff member has no login
    }

    $currentEmail    = trim((string)($login['email'] ?? ''));
    $currentUsername = trim((string)($login['username'] ?? ''));

    // Blank, or still the old address: it was machine-derived, so it may follow.
    $usernameFollows = ($currentUsername === '' || strcasecmp($currentUsername, $currentEmail) === 0);

    if ($currentEmail === $email && (!$usernameFollows || $currentUsername === $email)) {
        return $out; // already in step
    }

    $sql    = "UPDATE rs_admins SET email = :email, name = :name";
    $params = ['email' => $email, 'name' => $name, 'id' => (int)$login['id']];

    if ($usernameFollows) {
        $sql .= ", username = :username";
        $params['username'] = $email;
    }
    $sql .= " WHERE id = :id";

    try {
        $this->db->prepare($sql)->execute($params);
        $out['updated']          = true;
        $out['username_changed'] = $usernameFollows && $currentUsername !== $email;
    } catch (\PDOException $e) {
        // username and email both carry UNIQUE indexes.
        error_log('Admin::syncLoginContactByStaffId PDOException: ' . $e->getMessage());
        $out['error'] = "the email '{$email}' is already used by another login account";
    }

    return $out;
}

public function updateAdminLoginByStaffId(int $staffId, array $data): bool
{
    $sql = "UPDATE rs_admins SET email = :email, name = :full_name";
    $params = ['email' => $data['email'], 'full_name' => $data['full_name'], 'staff_id' => $staffId];

    if (!empty($data['password'])) {
        $sql .= ", password_hash = :password";
        $params['password'] = password_hash($data['password'], PASSWORD_DEFAULT);
    }
    
    $sql .= " WHERE staff_id = :staff_id";
    $stmt = $this->db->prepare($sql);
    return $stmt->execute($params);
}
}
