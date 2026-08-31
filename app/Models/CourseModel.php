<?php
namespace App\Models;
use PDO;
class CourseModel {
    private PDO $db;
    public function __construct(PDO $db) { $this->db = $db; }
    public function getAllCourses(): array {
        return $this->db->query("SELECT idCourse, name FROM course ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);
    }
}