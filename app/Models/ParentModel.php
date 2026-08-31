<?php

namespace App\Models;

use PDO;
use PDOException;

class ParentModel
{
    private PDO $db;
    private string $table = 'parents'; // Assuming your parent table is named 'parents'

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }
public function findById(int $parentId): ?array
{
    $stmt = $this->db->prepare("SELECT * FROM {$this->table} WHERE idParents = :id");
    $stmt->execute([':id' => $parentId]);
    return $stmt->fetch() ?: null;
}
    /**
     * Searches for parents by name or phone number.
     * This is a sample method; adjust based on your needs.
     *
     * @param string $query The search term.
     * @return array
     * @throws PDOException
     */
    public function searchParents(string $query): array
    {
        $searchTerm = '%' . $query . '%';
        $stmt = $this->db->prepare("
            SELECT idParents, name, phone, email
            FROM {$this->table}
            WHERE name LIKE :searchTerm1 OR phone LIKE :searchTerm2 OR email LIKE :searchTerm3
            ORDER BY name
            LIMIT 10
        ");
        $stmt->execute([
            ':searchTerm1' => $searchTerm,
            ':searchTerm2' => $searchTerm,
            ':searchTerm3' => $searchTerm
        ]);
        return $stmt->fetchAll();
    }

    // Add other methods as needed (e.g., getParentById)

    public function findByEmail(string $email): ?array
{
    $stmt = $this->db->prepare("SELECT * FROM parents WHERE email = :email");
    $stmt->execute([':email' => $email]);
    return $stmt->fetch() ?: null;
}

public function updatePasswordByEmail(string $email, string $hashedPassword): bool
{
    $stmt = $this->db->prepare("UPDATE parents SET password_hash = :password WHERE email = :email");
    return $stmt->execute([':password' => $hashedPassword, ':email' => $email]);
}

public function storeRememberToken(int $parentId, string $token, string $expiresAt): bool
{
    $stmt = $this->db->prepare(
        "UPDATE parents SET remember_token = :token, remember_token_expires_at = :expires_at WHERE idParents = :id"
    );
    return $stmt->execute([':token' => $token, ':expires_at' => $expiresAt, ':id' => $parentId]);
}

public function clearRememberToken(int $parentId): bool
{
    $stmt = $this->db->prepare(
        "UPDATE parents SET remember_token = NULL, remember_token_expires_at = NULL WHERE idParents = :id"
    );
    return $stmt->execute([':id' => $parentId]);
}

/**
 * Update parent details
 * @param int $parentId
 * @param array $data
 * @return bool
 */
/**
 * Just the ways of contacting a parent.
 *
 * updateParentDetails() writes every column, which is right for the admin's full edit
 * screen and wrong for the teacher's, where CPR, occupation and the rest are not on the
 * form — submitting it would blank them. This touches only what a teacher can see.
 */
public function updateContactDetails(int $parentId, array $data): bool
{
    $stmt = $this->db->prepare("
        UPDATE {$this->table}
           SET phone = :phone, whatsapp = :whatsapp, email = :email, update_date = NOW()
         WHERE idParents = :id
    ");

    return $stmt->execute([
        ':phone'    => trim((string)($data['phone'] ?? '')) ?: null,
        ':whatsapp' => trim((string)($data['whatsapp'] ?? '')) ?: null,
        ':email'    => trim((string)($data['email'] ?? '')) ?: null,
        ':id'       => $parentId,
    ]);
}

public function updateParentDetails(int $parentId, array $data): bool
{
    $sql = "UPDATE {$this->table} SET 
            name = :name,
            cpr = :cpr,
            phone = :phone,
            whatsapp = :whatsapp,
            email = :email,
            gender = :gender,
            nationality = :nationality,
            occupation = :occupation,
            place = :place,
            benefit_pay = :benefit_pay,
            update_date = NOW()
            WHERE idParents = :idParents";
    
    $stmt = $this->db->prepare($sql);
    return $stmt->execute([
        ':name' => $data['name'],
        ':cpr' => $data['cpr'],
        ':phone' => $data['phone'],
        ':whatsapp' => $data['whatsapp'],
        ':email' => $data['email'],
        ':gender' => $data['gender'],
        ':nationality' => $data['nationality'],
        ':occupation' => $data['occupation'],
        ':place' => $data['place'],
        ':benefit_pay' => $data['benefit_pay'],
        ':idParents' => $parentId
    ]);
}
}
