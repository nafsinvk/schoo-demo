<?php

namespace App\Services;

use App\Core\Session;
use PDO;

/**
 * Who may see a given student's photograph.
 *
 * One place, so the serving route, the upload route and the views cannot disagree. A
 * photograph of a child is the sort of thing that must fail closed: anything not
 * explicitly allowed below is refused.
 */
class StudentPhotoAccess
{
    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    /** May the person in this session view the photo? */
    public function canView(int $studentId): bool
    {
        if ($this->isAdmin()) {
            return true;
        }
        if ($this->isTeacher()) {
            return $this->teachesStudent((int)Session::get('staff_id'), $studentId);
        }
        if ($this->isParent()) {
            return $this->isOwnChild((int)Session::get('parent_id'), $studentId);
        }

        return false;
    }

    /**
     * May they change it?
     *
     * Admins and the student's own teachers, as asked. Parents may look at their child's
     * photograph but not set it — the office and the classroom teacher are the ones who
     * can confirm the face belongs to the child on the roll.
     */
    public function canEdit(int $studentId): bool
    {
        if ($this->isAdmin()) {
            return true;
        }
        if ($this->isTeacher()) {
            return $this->teachesStudent((int)Session::get('staff_id'), $studentId);
        }

        return false;
    }

    public function isAdmin(): bool
    {
        return Session::get('user_role') === 'admin' && Session::has('admin_logged_in');
    }

    public function isTeacher(): bool
    {
        return Session::get('user_role') === 'teacher' && Session::has('staff_id');
    }

    public function isParent(): bool
    {
        return Session::has('parent_id');
    }

    /**
     * Does this teacher take a class the student is on the roll for?
     *
     * Deliberately ignores whether the enrolment has ended: a teacher who taught the
     * child last term still has a legitimate reason to see their profile, and cutting
     * access at the term boundary would break the roster's own "past students" tab.
     */
    public function teachesStudent(int $staffId, int $studentId): bool
    {
        if ($staffId <= 0) {
            return false;
        }

        $stmt = $this->db->prepare("
            SELECT 1
              FROM staff_class sc
              JOIN student_class stc ON stc.idClasses = sc.idClasses
             WHERE sc.idStaff = :staff AND stc.idStudent = :student
             LIMIT 1
        ");
        $stmt->execute([':staff' => $staffId, ':student' => $studentId]);

        return (bool)$stmt->fetchColumn();
    }

    public function isOwnChild(int $parentId, int $studentId): bool
    {
        if ($parentId <= 0) {
            return false;
        }

        $stmt = $this->db->prepare(
            'SELECT 1 FROM student WHERE idStudent = :s AND idParents = :p LIMIT 1'
        );
        $stmt->execute([':s' => $studentId, ':p' => $parentId]);

        return (bool)$stmt->fetchColumn();
    }
}
