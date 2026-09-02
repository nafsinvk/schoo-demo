<?php
namespace App\Models;

use PDO;

/**
 * Subjects.
 *
 * A subject belongs to one class in this schema (subject.idClasses), so "Mathematics" in
 * Grade 7A and "Mathematics" in Grade 7B are two rows. That is not how it would be
 * modelled from scratch, but it is what every existing query expects, and it has a real
 * upside: the teacher who usually takes a subject differs per class, and this stores that
 * without a join table.
 *
 * `subject.idStaff` is the *usual* teacher. The timetable pre-fills from it and stores its
 * own idStaff per slot, so cover and split classes are an override rather than a special
 * case. A teacher's list of subjects is therefore never stored — it is derived from what
 * they are actually timetabled to teach, and so cannot drift.
 *
 * Nothing is hard-deleted: flag = 0 retires a row, because timetable slots and exam
 * records point at it.
 */
class SubjectModel
{
    private PDO $db;
    private string $table = 'subject';

    public function __construct(PDO $db) { $this->db = $db; }

    /** Active subjects for a class, with the usual teacher resolved. */
    public function getSubjectsForClass(int $classId): array
    {
        $stmt = $this->db->prepare(
            "SELECT s.idSubject, s.name, s.idStaff, st.name AS teacher_name
               FROM {$this->table} s
          LEFT JOIN staff st ON st.idStaff = s.idStaff
              WHERE s.idClasses = :classId AND s.flag = 1
           ORDER BY s.name"
        );
        $stmt->execute([':classId' => $classId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function find(int $subjectId): ?array
    {
        $stmt = $this->db->prepare("SELECT * FROM {$this->table} WHERE idSubject = :id");
        $stmt->execute([':id' => $subjectId]);

        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function create(int $classId, string $name, ?int $staffId): int
    {
        $stmt = $this->db->prepare(
            "INSERT INTO {$this->table} (name, idStaff, idClasses, type, flag, creation_date, update_date)
             VALUES (:n, :st, :c, 1, 1, NOW(), NOW())"
        );
        $stmt->execute([':n' => $name, ':st' => $staffId, ':c' => $classId]);

        // Read on the next line after the INSERT. Any statement in between, including a
        // plain SELECT, resets lastInsertId() to 0.
        return (int) $this->db->lastInsertId();
    }

    public function update(int $subjectId, string $name, ?int $staffId): bool
    {
        $stmt = $this->db->prepare(
            "UPDATE {$this->table} SET name = :n, idStaff = :st, update_date = NOW()
              WHERE idSubject = :id"
        );

        return $stmt->execute([':n' => $name, ':st' => $staffId, ':id' => $subjectId]);
    }

    /** Retires a subject. Timetable slots pointing at it keep their stored subject name. */
    public function retire(int $subjectId): bool
    {
        $stmt = $this->db->prepare(
            "UPDATE {$this->table} SET flag = 0, update_date = NOW() WHERE idSubject = :id"
        );

        return $stmt->execute([':id' => $subjectId]);
    }

    /** How many timetable slots would be left without a subject if this were retired. */
    public function slotCount(int $subjectId): int
    {
        $stmt = $this->db->prepare(
            "SELECT COUNT(*) FROM class_timetable WHERE idSubject = :id"
        );
        $stmt->execute([':id' => $subjectId]);

        return (int) $stmt->fetchColumn();
    }

    /**
     * What a member of staff actually teaches, derived from the timetable.
     *
     * Never stored. A teacher's subjects are whatever they are timetabled for, so this
     * cannot disagree with the timetable the way a separate assignment table would.
     *
     * @return list<array{name: string, classes: int, periods: int}>
     */
    public function taughtBy(int $staffId): array
    {
        $stmt = $this->db->prepare(
            "SELECT sj.name,
                    COUNT(DISTINCT ct.idClass) AS classes,
                    COUNT(*)                   AS periods
               FROM class_timetable ct
               JOIN subject sj ON sj.idSubject = ct.idSubject
              WHERE ct.idStaff = :id
           GROUP BY sj.name
           ORDER BY periods DESC, sj.name"
        );
        $stmt->execute([':id' => $staffId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}
