<?php
namespace App\Models;
use PDO;

class MiscellaneousFeeModel
{
    private PDO $db;
    private string $table = 'miscellaneous_fees';

    public function __construct(PDO $db) { $this->db = $db; }

    public function getAllActiveFees(): array
    {
        $stmt = $this->db->prepare("SELECT * FROM {$this->table} WHERE is_active = 1 and default_amount <> 0 ORDER BY name");
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getFeeById(int $id): ?array
    {
        $stmt = $this->db->prepare("SELECT * FROM {$this->table} WHERE idMiscFee = :id LIMIT 1");
        $stmt->execute([':id' => $id]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }
    
    public function createOrGetFee(string $name, float $defaultAmount = 0.00): int
    {
        // First, try to find an existing fee with this name
        $stmt = $this->db->prepare("SELECT idMiscFee FROM {$this->table} WHERE name = :name LIMIT 1");
        $stmt->execute([':name' => $name]);
        $id = $stmt->fetchColumn();
        if ($id) {
            return (int)$id;
        }
        // If not found, create it
        $stmt = $this->db->prepare("INSERT INTO {$this->table} (name, default_amount, is_active) VALUES (:name, :amount, 1)");
        $stmt->execute([':name' => $name, ':amount' => $defaultAmount]);
        return (int)$this->db->lastInsertId();
    }
}