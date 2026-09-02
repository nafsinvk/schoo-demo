<?php
namespace App\Models;
use PDO;

class StaffModel
{
    private PDO $db;
    private string $table = 'staff';

    public function __construct(PDO $db) { $this->db = $db; }


/**
 * Fetches a list of staff members, with filtering and search capabilities.
 *
 * @param array $filters An array containing 'status' and 'query' keys.
 * @return array
 * @throws PDOException
 */
public function getAllStaff(array $filters = []): array
{
    // Default filters
    $statusFilter = $filters['status'] ?? 'active'; // Default to active staff
    $searchQuery = $filters['query'] ?? '';

     $sql = "
        SELECT 
            s.idStaff, s.name, s.email, s.phone, s.status,
            a.id as admin_id, -- <-- CRITICAL: Select the admin ID
            GROUP_CONCAT(DISTINCT c.name ORDER BY c.name SEPARATOR ', ') as assigned_classes,
            -- What they actually teach, derived from the timetable rather than stored.
            -- A separate teacher-subject table would be a second thing to keep in step
            -- with the timetable, and the two would eventually disagree.
            (SELECT GROUP_CONCAT(DISTINCT sj.name ORDER BY sj.name SEPARATOR ', ')
               FROM class_timetable ct
               JOIN subject sj ON sj.idSubject = ct.idSubject
              WHERE ct.idStaff = s.idStaff) as teaches
        FROM {$this->table} s
        LEFT JOIN rs_admins a ON s.idStaff = a.staff_id -- Join to check for a login
        LEFT JOIN staff_class sc ON s.idStaff = sc.idStaff
        LEFT JOIN classes c ON sc.idClasses = c.idClasses
    ";
    $whereClauses = [];
    $params = [];

    // --- Apply Status Filter ---
    if ($statusFilter === 'active') {
        $whereClauses[] = "s.status = 'active'";
    } elseif ($statusFilter === 'terminated') {
        $whereClauses[] = "s.status = 'terminated'";
    }
    // If 'all', no status clause is added.

    // --- Apply Search Filter ---
    if (!empty($searchQuery)) {
        $whereClauses[] = "(s.name LIKE :name_query OR s.email LIKE :email_query OR s.phone LIKE :phone_query OR s.cpr LIKE :cpr_query)";
        $params = [
            ':name_query' => '%' . $searchQuery . '%',
            ':email_query' => '%' . $searchQuery . '%',
            ':phone_query' => '%' . $searchQuery . '%',
            ':cpr_query' => '%' . $searchQuery . '%'
        ];
    }

    if (!empty($whereClauses)) {
        $sql .= " WHERE " . implode(' AND ', $whereClauses);
    }

    $sql .= " GROUP BY s.idStaff ORDER BY s.name";

    $stmt = $this->db->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

public function findById(int $staffId): ?array
{
    // The query already joins rs_admins, which is perfect.
    // We just need to ensure we select a key that tells us if the login exists.
    $stmt = $this->db->prepare("
        SELECT
            s.*,
            a.username,
            a.id as admin_id -- Get the ID from rs_admins to check for existence
        FROM {$this->table} s
        LEFT JOIN rs_admins a ON s.idStaff = a.staff_id
        WHERE s.idStaff = :id
    ");
    $stmt->execute([':id' => $staffId]);
    $staff = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($staff) {
        $classStmt = $this->db->prepare("SELECT idClasses FROM staff_class WHERE idStaff = :id");
        $classStmt->execute([':id' => $staffId]);
        // Use FETCH_COLUMN to get a simple array of IDs, e.g., [1, 5, 12]
        $staff['assigned_classes'] = $classStmt->fetchAll(PDO::FETCH_COLUMN, 0);
    }
    return $staff;
}

public function create(array $data): int|false
{
    // Add new fields to the INSERT statement
    $stmt = $this->db->prepare(
        "INSERT INTO {$this->table} (name, email, phone, cpr, gender, nationality, place, status, date_of_joining)
         VALUES (:name, :email, :phone, :cpr, :gender, :nationality, :place, :status, :date_of_joining)"
    );
    $params = [
        'name' => $data['name'], 'email' => $data['email'], 'phone' => $data['phone'] ?? null,
        'cpr' => $data['cpr'] ?? null, 'gender' => $data['gender'] ?? null, 'nationality' => $data['nationality'] ?? null,
        'place' => $data['place'] ?? null, 'status' => 'active', // New staff are always active
        'date_of_joining' => $data['date_of_joining'] ?: null
    ];
    $success = $stmt->execute($params);
    return $success ? (int)$this->db->lastInsertId() : false;
}

public function update(int $staffId, array $data): bool
{
    // Add new fields to the UPDATE statement
    $stmt = $this->db->prepare(
        "UPDATE {$this->table} SET 
            name = :name, email = :email, phone = :phone, cpr = :cpr, 
            gender = :gender, nationality = :nationality, place = :place, 
            status = :status, date_of_joining = :date_of_joining, 
            termination_date = :termination_date, termination_description = :termination_description
         WHERE idStaff = :idStaff"
    );
    // Prepare params
    $params = [
        'name' => $data['name'], 'email' => $data['email'], 'phone' => $data['phone'] ?? null,
        'cpr' => $data['cpr'] ?? null, 'gender' => $data['gender'] ?? null, 'nationality' => $data['nationality'] ?? null,
        'place' => $data['place'] ?? null, 'status' => $data['status'],
        'date_of_joining' => $data['date_of_joining'] ?: null,
        'termination_date' => $data['termination_date'] ?: null,
        'termination_description' => $data['termination_description'] ?: null, // Add new field
        'idStaff' => $staffId
    ];
    return $stmt->execute($params);
}

    public function updateClassAssignments(int $staffId, array $classIds): void
    {
        // Simple approach: Delete all existing assignments, then insert the new ones.
        $this->db->prepare("DELETE FROM staff_class WHERE idStaff = ?")->execute([$staffId]);

        if (!empty($classIds)) {
            $stmt = $this->db->prepare("INSERT INTO staff_class (idStaff, idClasses) VALUES (?, ?)");
            foreach ($classIds as $classId) {
                $stmt->execute([$staffId, $classId]);
            }
        }
    }
    // In app/Models/StaffModel.php
/**
 * The teacher's classes, each with the two facts they open the app to check:
 * how many students are currently enrolled, and whether attendance is done today.
 *
 * Both are scalar subqueries on an already tiny result set (nobody teaches more than
 * three classes), so this stays one round trip.
 */
public function getAssignedClasses(int $staffId): array
{
    $stmt = $this->db->prepare("
        SELECT c.idClasses, c.name,
               -- The roster for this academic year, not who is enrolled this instant.
               -- CURDATE() reads 0 for every class between terms — in August that is
               -- most of them — which looks broken and matches nothing the teacher sees
               -- when they open the class.
               (SELECT COUNT(DISTINCT scl.idStudent)
                  FROM student_class scl
                  JOIN student_subscription ss ON ss.idStudentSubscription = scl.idStudentSubscription
                 WHERE scl.idClasses = c.idClasses
                   AND ss.flag = 1
                   AND ss.commencingDate <= :year_end
                   AND (ss.endDate IS NULL OR ss.endDate >= :year_start)
               ) AS active_students,
               (SELECT COUNT(*) FROM attendance a
                 WHERE a.idClass = c.idClasses AND a.attendance_date = CURDATE()
               ) AS marked_today,
               (SELECT MAX(a.created_at) FROM attendance a
                 WHERE a.idClass = c.idClasses AND a.attendance_date = CURDATE()
               ) AS marked_at
        FROM staff_class sc
        JOIN classes c ON sc.idClasses = c.idClasses
        WHERE sc.idStaff = :staff_id
        ORDER BY c.name
    ");
    $year = \App\Core\AcademicYear::current();
    $stmt->execute([
        ':staff_id'   => $staffId,
        ':year_start' => $year['start'],
        ':year_end'   => $year['end'],
    ]);

    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

public function getAllActiveStaff(): array
{
    // Fetches staff whose status is 'active' and who are not terminated
    $sql = "
        SELECT idStaff, name FROM {$this->table}
        WHERE status = 'active' AND termination_date IS NULL
        ORDER BY name
    ";
    return $this->db->query($sql)->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * Returns only the active staff members assigned to a specific class via staff_class.
 */
public function getStaffForClass(int $classId): array
{
    $stmt = $this->db->prepare("
        SELECT s.idStaff, s.name
        FROM {$this->table} s
        INNER JOIN staff_class sc ON s.idStaff = sc.idStaff
        WHERE sc.idClasses = :classId AND s.status = 'active'
        ORDER BY s.name
    ");
    $stmt->execute([':classId' => $classId]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}
}