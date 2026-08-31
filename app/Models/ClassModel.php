<?php
namespace App\Models; // Use backslash for namespace

use PDO;
use PDOException;

class ClassModel
{
    private PDO $db;
    private string $table = 'classes';

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }
    public function findById(int $classId): ?array {
        $stmt = $this->db->prepare("
            SELECT c.*, s.name AS class_teacher_name
            FROM {$this->table} c
            LEFT JOIN staff s ON c.idStaff = s.idStaff
            WHERE c.idClasses = ?
        ");
        $stmt->execute([$classId]);
        return $stmt->fetch() ?: null;
    }

    public function getAllClasses(string $statusFilter = 'active'): array
    {
        $sql = "SELECT c.idClasses, c.name, c.periods_per_day, c.weekdays, c.is_active 
                FROM {$this->table} c";
            if ($statusFilter === 'active') {
            $sql .= " WHERE c.is_active = 1";
        } elseif ($statusFilter === 'inactive') {
            $sql .= " WHERE c.is_active = 0";
        }
        
        $sql .= " ORDER BY c.name";
        $stmt = $this->db->prepare($sql);
        $stmt->execute();
        return $stmt->fetchAll();
    }
    public function create(array $data): bool {
        $data['weekdays'] = implode(',', $data['weekdays'] ?? []); // Convert array to string
        $sql = "INSERT INTO {$this->table} (name, is_active, periods_per_day, weekdays, idBookSet, idCourse) 
                VALUES (:name, :is_active, :periods_per_day, :weekdays, :idBookSet, :idCourse)";
        $stmt = $this->db->prepare($sql);
        return $stmt->execute([
            ':name' => $data['name'],
            ':is_active' => $data['is_active'],
            ':periods_per_day' => $data['periods_per_day'],
            ':weekdays' => $data['weekdays'],
            ':idBookSet' => $data['idBookSet'] ?: null,
            ':idCourse' => $data['idCourse'] ?: null,
        ]);
    }   
    public function update(int $classId, array $data): bool {
        $data['weekdays'] = implode(',', $data['weekdays'] ?? []);
        $sql = "UPDATE {$this->table} SET name = :name, is_active = :is_active, periods_per_day = :periods_per_day, 
                weekdays = :weekdays, idBookSet = :idBookSet, idCourse = :idCourse 
                WHERE idClasses = :idClasses";
        $stmt = $this->db->prepare($sql);
        return $stmt->execute([
            ':name' => $data['name'],
            ':is_active' => $data['is_active'], 
            ':periods_per_day' => $data['periods_per_day'],
            ':weekdays' => $data['weekdays'],
            ':idBookSet' => $data['idBookSet'] ?: null,
            ':idCourse' => $data['idCourse'] ?: null,
            ':idClasses' => $classId
        ]);
    }
}