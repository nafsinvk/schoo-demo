<?php
namespace App\Models;
use PDO;
class BookSetModel {
    private PDO $db;
    public function __construct(PDO $db) { $this->db = $db; }
    public function getAllBookSets(): array {
        return $this->db->query("SELECT idBookSet, name FROM book_sets WHERE is_active = 1 ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);
    }
}