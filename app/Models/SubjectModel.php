<?php
namespace App\Models;

use PDO;

class SubjectModel
{
    private PDO $db;
    private string $table = 'subject';

    public function __construct(PDO $db) { $this->db = $db; }

    /**
     * Returns all active subjects defined for a given class.
     */
    public function getSubjectsForClass(int $classId): array
    {
        $stmt = $this->db->prepare(
            "SELECT idSubject, name FROM {$this->table}
              WHERE idClasses = :classId AND flag = 1
              ORDER BY name"
        );
        $stmt->execute([':classId' => $classId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}
