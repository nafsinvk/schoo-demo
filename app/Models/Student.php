<?php

namespace App\Models;

use PDO;
use App\Config\Database;
use App\Services\PendingService;

class Student
{
    private PDO $db;
    private string $table = 'student';
    private PendingService $pendingService;

    public function __construct(PDO $db)
    {
        $this->db = $db;
        $this->pendingService = new PendingService($db);
    }

    public function findByGRNumber(string $grNumber): ?array
    {
        $stmt = $this->db->prepare("
            SELECT s.*, p.name as parent_name, p.email as parent_email, p.idParents
            FROM {$this->table} s
            LEFT JOIN parents p ON s.idParents = p.idParents
            WHERE s.gRNumber = :gRNumber
        ");
        $stmt->execute(['gRNumber' => $grNumber]);
        $student = $stmt->fetch();
        return $student ?: null;
    }
 public function searchStudentsByNameOrContact(string $query): array
    {
        // Prepare terms for LIKE query
        $searchTermGR = '%' . $query . '%';
        $searchTermName = '%' . $query . '%';
        $searchTermPhone = '%' . $query . '%';

        // Modified query with unique placeholders for each search condition
        $stmt = $this->db->prepare("
            SELECT
                s.idStudent,
                s.gRNumber,
                s.name as student_name,
                p.name as parent_name,
                p.phone as parent_phone
            FROM {$this->table} s
            LEFT JOIN parents p ON s.idParents = p.idParents
            WHERE s.gRNumber LIKE :searchTermGR
               OR s.name LIKE :searchTermName
               OR p.phone LIKE :searchTermPhone -- Searching parent's phone
            ORDER BY s.name
            LIMIT 10
        ");
        // Bind each placeholder with its specific search term
        $stmt->execute([
            ':searchTermGR' => $searchTermGR,
            ':searchTermName' => $searchTermName,
            ':searchTermPhone' => $searchTermPhone
        ]);

        $results = $stmt->fetchAll();

        // Sanitize output data before returning
        return array_map(function($row) {
            return [
                'idStudent' => $row['idStudent'],
                'gRNumber' => htmlspecialchars($row['gRNumber']),
                'name' => htmlspecialchars($row['student_name']),
                'phone' => htmlspecialchars($row['parent_phone'] ?? ($row['student_phone'] ?? 'N/A'))
            ];
        }, $results);
    }


    
 public function getStudentPendingFees(int $studentId, bool $includeFuture = false, array $filters = []): array
{
    
    $rows = $this->pendingService->getStudentPendingFees($studentId, $includeFuture, $filters);
    // ✅ Match return format with old function
    $pendingFees = [];
    foreach ($rows as $row) {
        // Note: Filtering is already done in PendingService based on includeFuture parameter
        $pendingFees[] = [
            'idStudentSubscription' => $row['idStudentSubscription'],
            'month_num'             => (int)$row['month_num'],
            'month_name'            => $row['month_name'],
            'subscription_name'     => $row['subscription_name'],
            'fee_amount'            => $row['fee_amount'],
            'year'                  => (int)$row['year'],
            'is_misc_fee'           => false,
            'is_advance'            => $row['is_advance'] ?? 0,
            'is_online_month'       => (int)($row['is_online_month'] ?? 0),
        ];
    }

        
    $studentMiscFeeModel = new StudentMiscFeeModel($this->db);
    $mode = \App\Models\BadDebt::mode($filters['bad_debt'] ?? null);
    $unpaidMiscFees = $studentMiscFeeModel->getUnpaidMiscFeesForStudent($studentId, $mode);
    foreach ($unpaidMiscFees as $miscFee) {
        $pendingFees[] = [
            'idStudentSubscription' => null, // No subscription ID for these
            'idStudentMiscFee'      => $miscFee['idStudentMiscFee'], // The unique ID for this charge
            'month_num'             => null,
            'month_name'            => $miscFee['fee_name'], // Use fee name as the description
            'subscription_name'     => 'Miscellaneous Fee', // A generic type
            'fee_amount'            => $miscFee['amount'],
            'year'                  => date('Y', strtotime($miscFee['due_date'])),
            'is_misc_fee'           => true
        ];
    }        
    return $pendingFees;
}
// In app/Models/Student.php
public function findStudentByParentId(int $parentId): ?array
{
    // Assuming a parent is linked to a student via the student's idParents column
    $stmt = $this->db->prepare("SELECT * FROM {$this->table} WHERE idParents = :parent_id LIMIT 1");
    $stmt->execute([':parent_id' => $parentId]);
    return $stmt->fetch() ?: null;
}
 /**
 * The most recent class this student was in, whether or not that enrolment has ended.
 *
 * getSubscriptionStatus() only reports a class whose link is still open
 * (endDate IS NULL OR endDate >= CURDATE()), which is right for deciding what to
 * preselect in "Assign to Class" and which books to offer — but it means a student
 * whose enrolment finished shows "No Class Assigned" on a field labelled
 * "Current / Last Class". 34 students read that way. This fills that gap without
 * changing what the other callers rely on.
 *
 * Ordering puts an open link first (COALESCE pushes NULL endDate to the top), then the
 * latest year, then the most recently touched row.
 *
 * @return array{class_id:int,class_name:string,year:int,endDate:?string}|null
 */
public function getLastClass(int $studentId): ?array
{
    $stmt = $this->db->prepare("
        SELECT c.idClasses   AS class_id,
               c.name        AS class_name,
               sc.year       AS year,
               sc.endDate    AS endDate
          FROM student_class sc
          JOIN classes c ON c.idClasses = sc.idClasses
         WHERE sc.idStudent = :student_id
         ORDER BY COALESCE(sc.endDate, '9999-12-31') DESC,
                  sc.year DESC,
                  sc.update_date DESC
         LIMIT 1
    ");
    $stmt->execute([':student_id' => $studentId]);

    return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

/**
 * Turns the transport marker on when the student's current plan includes transport.
 *
 * Called after any change to a student's subscription, so choosing a transport plan
 * cannot leave the marker saying they do not use the bus — the case the office hit when
 * 108 students were being billed for transport while flagged as not using it.
 *
 * Deliberately one-directional. Moving a student to a plan WITHOUT transport does not
 * clear the marker: that could be a genuine arrangement the office recorded by hand, and
 * silently reversing it would lose the decision. The disagreement is surfaced instead —
 * on the student's edit screen, and by the "Marker disagrees with plan" filter on the
 * active students list.
 *
 * @return bool true when the marker was turned on by this call.
 */
public function syncTransportFromSubscription(int $studentId): bool
{
    if ($this->activeSubscriptionHasTransport($studentId) !== true) {
        return false;
    }

    $stmt = $this->db->prepare(
        "UPDATE {$this->table} SET transport = 1, update_date = NOW()
          WHERE idStudent = :id AND COALESCE(transport, 0) <> 1"
    );
    $stmt->execute([':id' => $studentId]);

    return $stmt->rowCount() > 0;
}

/**
 * Does the plan this student is currently billed on include transport?
 *
 * The single answer to that question, so the edit form, the save that follows it and
 * anything changing a subscription all agree. Reads the LATEST active subscription —
 * the same rule the transport backfill uses, so the two can never contradict.
 *
 * @return bool|null null when there is no active subscription to read an answer from.
 */
public function activeSubscriptionHasTransport(int $studentId): ?bool
{
    $stmt = $this->db->prepare("
        SELECT sub.has_transport
          FROM student_subscription ss
          JOIN subscription sub ON sub.idSubscription = ss.idSubscription
         WHERE ss.idStudent = :id AND ss.flag = 1
         ORDER BY ss.commencingDate DESC, ss.idStudentSubscription DESC
         LIMIT 1
    ");
    $stmt->execute([':id' => $studentId]);
    $value = $stmt->fetchColumn();

    return $value === false ? null : (bool)(int)$value;
}

/**
 * Gets the student's latest subscription status (either active or most recently expired)
 * and their currently assigned class, using the DateTime class for all date operations.
 *
 * @param int $studentId
 * @return array|null An array with subscription details and an 'is_expired' flag (1 or 0), or null.
 * @throws PDOException
 */
public function getSubscriptionStatus(int $studentId): ?array
{
    try {
        // Establish the current date using the DateTime class.
        // The default timezone is set in your app/Config/App.php, so this is reliable.
        $now = new \DateTime();
        $currentDateString = $now->format('Y-m-d'); // Format for SQL query

        // Query to find the most recent subscription (active or expired) and current active class
        $sql = "
            SELECT 
                ss.idStudentSubscription, 
                ss.commencingDate, 
                ss.endDate, 
                ss.idSubscription, 
                sub.name AS subscription_name, 
                sub.fee, 
                c.idClasses AS class_id, 
                c.name AS class_name,
                CASE 
                    WHEN ss.endDate IS NOT NULL AND ss.endDate < :current_date THEN 1 
                    ELSE 0 
                END AS is_expired
            FROM 
                student_subscription ss 
                JOIN subscription sub ON ss.idSubscription = sub.idSubscription
                LEFT JOIN student_class sc ON ss.idStudentSubscription = sc.idStudentSubscription
                    AND (sc.endDate IS NULL OR sc.endDate >= CURDATE())
                LEFT JOIN classes c ON sc.idClasses = c.idClasses
            WHERE 
                ss.idStudent = :student_id
            ORDER BY 
                ss.commencingDate DESC, COALESCE(sc.endDate, '9999-12-31') DESC, sc.update_date DESC 
            LIMIT 1
        ";

        $stmt = $this->db->prepare($sql);
        $stmt->execute([
            ':student_id' => $studentId,
            ':current_date' => $currentDateString
        ]);

        // Fetch the result; return null if no rows are found
        $result = $stmt->fetch(PDO::FETCH_ASSOC);

        return $result ?: null;

    } catch (PDOException $e) {
        // Log the error (assuming a logging mechanism exists) and rethrow
        error_log("PDOException in getSubscriptionStatus: " . $e->getMessage());
        throw $e;
    }
}

    /**
     * Marks a subscription as completed by setting its end date.
     * Used when renewing an active subscription.
     *
     * @param int $studentSubscriptionId The ID of the student_subscription to update.
     * @param string $completionDate The date to set as the end date (YYYY-MM-DD).
     * @return bool True on success, false on failure.
     * @throws PDOException If the database update fails.
     */
    public function completeSubscription(int $studentSubscriptionId, string $completionDate): bool
    {
        $stmt = $this->db->prepare("
            UPDATE student_subscription
            SET endDate = :endDate
            WHERE idStudentSubscription = :idStudentSubscription
        ");
        return $stmt->execute([
            ':endDate' => $completionDate,
            ':idStudentSubscription' => $studentSubscriptionId
        ]);
    }

    /**
     * Adds a new subscription entry for a student.
     * This is used for renewals.
     *
     * @param int $studentId
     * @param int $subscriptionTypeId
     * @param string $startDate (YYYY-MM-DD)
     * @param string $endDate (YYYY-MM-DD)
     * @return int|false The ID of the new record, or false on failure.
     * @throws PDOException If database operation fails.
     */
    /**
     * @see syncTransportFromSubscription() — the marker follows the plan chosen here.
     */
    public function addSubscription(int $studentId, int $subscriptionTypeId, string $startDate, string $endDate): int|false
    {
        // INSERT ... SELECT so the plan's price is snapshotted at enrolment in the same
        // statement. Each placeholder appears once — native prepares reject a reused name.
        $stmt = $this->db->prepare("
            INSERT INTO student_subscription
            (idStudent, idSubscription, fee_snapshot, transport_fee_snapshot, commencingDate, endDate, creation_date, update_date)
            SELECT :idStudent, sub.idSubscription, sub.fee, sub.transport_fee, :commencingDate, :endDate, NOW(), NOW()
              FROM subscription sub
             WHERE sub.idSubscription = :idSubscription
        ");
        $executed = $stmt->execute([
            ':idStudent' => $studentId,
            ':idSubscription' => $subscriptionTypeId,
            // Billing runs by whole month, so store the month the admin chose.
            ':commencingDate' => \App\Core\BillingPeriod::startOfMonth($startDate),
            ':endDate' => $endDate,
        ]);

        if (!$executed) {
            return false;
        }

        // Read the new id BEFORE anything else runs on this connection. PDO::lastInsertId()
        // maps to the C API's mysql_insert_id(), which is reset to 0 by the *next* statement
        // on the connection whatever it is - a plain SELECT included. Calling it after the
        // transport sync below therefore returned 0 every time, and onboarding read that as
        // "the subscription could not be created" and rolled the whole admission back.
        $newId = (int) $this->db->lastInsertId();

        // An INSERT ... SELECT against a subscription id that does not exist inserts nothing
        // and still reports success, so confirm a row was actually written.
        if ($stmt->rowCount() < 1 || $newId < 1) {
            return false;
        }

        // The marker follows the plan: a transport subscription cannot leave the
        // student flagged as not using the bus.
        $this->syncTransportFromSubscription($studentId);

        return $newId;
    }

    
    /**
     * Counts new student registrations within a date range.
     * @param string $startDate
     * @param string $endDate
     * @return int
     * @throws PDOException
     */
    public function getNewRegistrationsCount(string $startDate, string $endDate): int
    {
        $stmt = $this->db->prepare("
            SELECT COUNT(*) as total_students
            FROM {$this->table}
            WHERE creation_date BETWEEN :startDate AND :endDate
        ");
        $stmt->execute([':startDate' => $startDate . ' 00:00:00', ':endDate' => $endDate . ' 23:59:59']);
        $result = $stmt->fetch();
        return (int)($result['total_students'] ?? 0);
    }

/**
 * Assigns a student to a class (insert or update if already exists).
 *
 * @param int $studentId
 * @param int $classId
 * @param int $subscriptionId The student subscription ID (idStudentSubscription)
 * @param string $startDate
 * @param string $endDate
 * @return bool True on success, false on failure.
 * @throws PDOException
 */
public function assignToClass(int $studentId, int $classId, int $subscriptionId, string $startDate, string $endDate): bool
{
    $year = date('Y', strtotime($startDate)); // derive year from start date

    $sql = "
        INSERT INTO student_class
        (idStudent, idClasses, idStudentSubscription, commencingDate, endDate, year, creation_date, update_date)
        VALUES (:idStudent, :idClasses, :idStudentSubscription, :commencingDate, :endDate, :year, NOW(), NOW())
        ON DUPLICATE KEY UPDATE
            idStudentSubscription = VALUES(idStudentSubscription),
            commencingDate = VALUES(commencingDate),
            endDate = VALUES(endDate),
            update_date = NOW()
    ";

    $stmt = $this->db->prepare($sql);

    return $stmt->execute([
        ':idStudent' => $studentId,
        ':idClasses' => $classId,
        ':idStudentSubscription' => $subscriptionId,
        ':commencingDate' => $startDate,
        ':endDate' => $endDate,
        ':year' => $year
    ]);
}


/**
 * Returns all subscription records (current and historical) for a student,
 * including the plan name, fee, and the currently active class for each subscription.
 *
 * @param int $studentId
 * @return array
 */
public function getAllSubscriptionsForStudent(int $studentId): array
{
    $sql = "
        SELECT
            ss.idStudentSubscription,
            ss.idSubscription,
            ss.commencingDate,
            ss.endDate,
            -- ss.discount is retired: it was never applied to any fee calculation.
            -- Discounts are expressed by putting the student on a discounted plan.
            ss.fee_snapshot,
            sub.name  AS subscription_name,
            sub.fee   AS plan_fee,
            (SELECT sc.idClasses FROM student_class sc
             WHERE sc.idStudentSubscription = ss.idStudentSubscription
               AND sc.flag = 1 AND (sc.endDate IS NULL OR sc.endDate >= CURDATE())
             ORDER BY COALESCE(sc.endDate, '9999-12-31') DESC, sc.update_date DESC
             LIMIT 1) AS class_id,
            (SELECT cls.name FROM student_class sc2
             JOIN classes cls ON sc2.idClasses = cls.idClasses
             WHERE sc2.idStudentSubscription = ss.idStudentSubscription
               AND sc2.flag = 1 AND (sc2.endDate IS NULL OR sc2.endDate >= CURDATE())
             ORDER BY COALESCE(sc2.endDate, '9999-12-31') DESC, sc2.update_date DESC
             LIMIT 1) AS class_name,
            CASE
                WHEN ss.endDate IS NOT NULL AND ss.endDate < CURDATE() THEN 'expired'
                ELSE 'active'
            END AS status
        FROM student_subscription ss
        JOIN subscription sub ON ss.idSubscription = sub.idSubscription
        WHERE ss.idStudent = :student_id
          AND ss.flag = 1
        ORDER BY ss.commencingDate DESC
    ";
    $stmt = $this->db->prepare($sql);
    $stmt->execute([':student_id' => $studentId]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * Updates an existing student subscription record.
 *
 * @param int $studentSubscriptionId
 * @param int $subscriptionTypeId
 * @param string $startDate
 * @param string $endDate
 * @return bool
 * @throws PDOException
 */
public function updateSubscription(int $studentSubscriptionId, int $subscriptionTypeId, string $startDate, string $endDate): bool
{
    // Moving to a different plan re-snapshots the price, because the agreed fee has
    // genuinely changed. FeeService::correctSubscription() writes the matching
    // adjustment records for months that were already paid at the old price.
    $sql = "
        UPDATE student_subscription ss
          JOIN subscription sub ON sub.idSubscription = :idSubscription
        SET ss.idSubscription         = sub.idSubscription,
            ss.fee_snapshot           = sub.fee,
            ss.transport_fee_snapshot = sub.transport_fee,
            ss.commencingDate         = :commencingDate,
            ss.endDate                = :endDate,
            ss.update_date            = NOW()
        WHERE ss.idStudentSubscription = :idStudentSubscription
    ";
    $stmt = $this->db->prepare($sql);
    $ok = $stmt->execute([
        ':idSubscription' => $subscriptionTypeId,
        // Billing runs by whole month, so store the month the admin chose.
        ':commencingDate' => \App\Core\BillingPeriod::startOfMonth($startDate),
        ':endDate' => $endDate,
        ':idStudentSubscription' => $studentSubscriptionId
    ]);

    // Switching to a transport plan turns the marker on, so the student cannot be left
    // billed for the bus while flagged as not using it.
    if ($ok) {
        $owner = $this->db->prepare(
            'SELECT idStudent FROM student_subscription WHERE idStudentSubscription = :id'
        );
        $owner->execute([':id' => $studentSubscriptionId]);
        $studentId = $owner->fetchColumn();
        if ($studentId !== false) {
            $this->syncTransportFromSubscription((int)$studentId);
        }
    }

    return $ok;
}

    /**
     * Updates a student's class assignment based on their subscription ID.
     *
     * @param int $studentSubscriptionId
     * @param int $classId
     * @return bool
     * @throws PDOException
     */
    public function updateClassAssignment(int $studentSubscriptionId, int $classId): bool
    {
        // Get subscription info (student, year, dates)
        $getSubscription = $this->db->prepare("
            SELECT idStudent, YEAR(commencingDate) as year, commencingDate, endDate
            FROM student_subscription
            WHERE idStudentSubscription = :idStudentSubscription
            LIMIT 1
        ");
        $getSubscription->execute([':idStudentSubscription' => $studentSubscriptionId]);
        $subInfo = $getSubscription->fetch(PDO::FETCH_ASSOC);

        if (!$subInfo) {
            throw new \PDOException("Subscription not found: " . $studentSubscriptionId);
        }

        $studentId = $subInfo['idStudent'];
        $year = $subInfo['year'];

        // Find the current active class row for this subscription
        $checkExisting = $this->db->prepare("
            SELECT idClasses, year
            FROM student_class
            WHERE idStudentSubscription = :idStudentSubscription
              AND (endDate IS NULL OR endDate >= CURDATE())
            ORDER BY creation_date DESC
            LIMIT 1
        ");
        $checkExisting->execute([':idStudentSubscription' => $studentSubscriptionId]);
        $existingRecord = $checkExisting->fetch(PDO::FETCH_ASSOC);

        if ($existingRecord && (int)$existingRecord['idClasses'] === $classId) {
            // Already in the requested class — nothing to do
            return true;
        }

        // Close ALL active class rows for this subscription (set endDate to yesterday
        // so they are immediately excluded from endDate >= CURDATE() filters)
        $closeOld = $this->db->prepare("
            UPDATE student_class
            SET endDate = DATE_SUB(CURDATE(), INTERVAL 1 DAY),
                update_date = NOW()
            WHERE idStudentSubscription = :idStudentSubscription
              AND (endDate IS NULL OR endDate >= CURDATE())
        ");
        $closeOld->execute([':idStudentSubscription' => $studentSubscriptionId]);

        // Delete any conflicting PK row for the target class from a different subscription
        $deleteConflict = $this->db->prepare("
            DELETE FROM student_class
            WHERE idStudent = :idStudent
              AND idClasses = :idClasses
              AND year = :year
              AND (idStudentSubscription IS NULL OR idStudentSubscription != :idStudentSubscription)
        ");
        $deleteConflict->execute([
            ':idStudent' => $studentId,
            ':idClasses' => $classId,
            ':year' => $year,
            ':idStudentSubscription' => $studentSubscriptionId
        ]);

        // Insert the new class assignment
        $sql = "INSERT INTO student_class
                (idStudent, idClasses, idStudentSubscription, commencingDate, endDate, year, creation_date, update_date)
                VALUES (:idStudent, :idClasses, :idStudentSubscription, :commencingDate, :endDate, :year, NOW(), NOW())
                ON DUPLICATE KEY UPDATE
                    idStudentSubscription = VALUES(idStudentSubscription),
                    commencingDate = VALUES(commencingDate),
                    endDate = VALUES(endDate),
                    update_date = NOW()";

        $stmt = $this->db->prepare($sql);
        return $stmt->execute([
            ':idStudent' => $studentId,
            ':idClasses' => $classId,
            ':idStudentSubscription' => $studentSubscriptionId,
            ':commencingDate' => $subInfo['commencingDate'],
            ':endDate' => $subInfo['endDate'],
            ':year' => $year
        ]);
    }
    /**
     * Gets active student counts aggregated by month.
     * This is a complex query and might need significant optimization and refinement.
     * For now, a placeholder returning dummy data.
     *
     * @param string $startDate
     * @param string $endDate
     * @return array
     * @throws PDOException
     */
    public function getActiveStudentsByMonth(string $startDate, string $endDate): array
    {
        // Placeholder: In a real application, this would involve complex date logic
        // to count students who were active in each month within the date range.
        // For example, querying student_subscriptions and checking their active period.
        // This is a simplified dummy return.
        return [
            ['month_num' => 1, 'month_name' => 'January', 'count' => 150],
            ['month_num' => 2, 'month_name' => 'February', 'count' => 160],
            // ... more months ...
        ];
    }
    
    public function updateParentEmail(int $parentId, string $email): bool
    {
        $stmt = $this->db->prepare("UPDATE parents SET email = :email WHERE idParents = :idParents");
        return $stmt->execute(['email' => $email, 'idParents' => $parentId]);
    }

    public function findChildByParentAndDob(int $parentId, string $dob): ?array
{
    // IMPORTANT: The date format in your DB for `dob` must match 'YYYY-MM-DD' for this to work reliably.
    // If it's a VARCHAR like 'DD/MM/YYYY', this query will need to be adjusted.
    $stmt = $this->db->prepare("SELECT * FROM student WHERE idParents = :parent_id AND dob_date = :dob LIMIT 1");
    $stmt->execute([':parent_id' => $parentId, ':dob' => $dob]);
    
            error_log(("child by dob validation error: " . ':parent_id'.$parentId.':dob' .$dob));
    return $stmt->fetch() ?: null;
}
    
/**
 * Finds all children linked to a specific parent ID and gets their current
 * subscription and class status.
 *
 * @param int $parentId
 * @return array A list of student arrays, each with their status.
 * @throws PDOException
 */

public function findChildrenWithStatusByParentId(int $parentId): array
{
    $currentDate = date('Y-m-d');

    // This query now includes a subquery to count pending fees for each child.
    $sql = "
        SELECT
    s.idStudent,
    s.name AS student_name,
    s.gRNumber,
    sub_info.subscription_name,
    sub_info.endDate AS subscription_endDate,
    -- Determine if the latest subscription is expired
    CASE
        WHEN sub_info.endDate >= :current_date_case OR sub_info.endDate IS NULL THEN 0 -- 0 = Active
        ELSE 1 -- 1 = Expired
    END AS is_expired,
    c.name AS class_name,
    -- This entire block calculates the count of all pending fees for the student
    (
        -- Count pending SUBSCRIPTION months
        (
            SELECT COUNT(*)
            FROM (
                -- This sub-subquery generates a series of dates (months)
                SELECT DATE_ADD('2023-01-01', INTERVAL n.n MONTH) AS dt
                FROM (
                    -- This generates numbers from 0-99 to create a multi-year date range
                    SELECT a.N + b.N * 10 AS n
                    FROM (SELECT 0 AS N UNION ALL SELECT 1 UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL SELECT 4 UNION ALL SELECT 5 UNION ALL SELECT 6 UNION ALL SELECT 7 UNION ALL SELECT 8 UNION ALL SELECT 9) a
                    CROSS JOIN (SELECT 0 AS N UNION ALL SELECT 1 UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL SELECT 4 UNION ALL SELECT 5 UNION ALL SELECT 6 UNION ALL SELECT 7 UNION ALL SELECT 8 UNION ALL SELECT 9) b
                ) n
                WHERE DATE_ADD('2023-01-01', INTERVAL n.n MONTH) <= NOW()
            ) d
            JOIN student_subscription ss ON ss.idStudent = s.idStudent AND d.dt BETWEEN ss.commencingDate AND COALESCE(ss.endDate, NOW())
            -- LEFT JOIN to find months that have NOT been paid
            LEFT JOIN payment p ON ss.idStudentSubscription = p.idStudentSubscription AND p.year = YEAR(d.dt) AND p.month = MONTH(d.dt) AND p.flag = 1 AND p.type = 1 AND p.payment_type = 'subscription'
            WHERE
                ss.flag = 1
                AND MONTH(d.dt) NOT IN (7, 8) -- Exclude holiday months
                AND p.idPayment IS NULL -- The core logic: count only where no payment exists
        )
    ) + (
        -- Count pending MISCELLANEOUS fees
        SELECT COUNT(*)
        FROM student_misc_fees smf
        WHERE smf.idStudent = s.idStudent AND smf.payment_id IS NULL
    ) AS pending_fee_count
FROM
    student s
-- Subquery to get the MOST RECENT subscription for the student
LEFT JOIN (
    SELECT
        ss_inner.idStudent,
        ss_inner.idStudentSubscription,
        ss_inner.endDate,
        sub.name AS subscription_name,
        -- Use ROW_NUMBER to pick only the latest subscription if there are multiple
        ROW_NUMBER() OVER(PARTITION BY ss_inner.idStudent ORDER BY ss_inner.commencingDate DESC) as rn
    FROM student_subscription ss_inner
    JOIN subscription sub ON ss_inner.idSubscription = sub.idSubscription
    WHERE ss_inner.commencingDate <= :current_date_sub_start AND (ss_inner.endDate IS NULL OR ss_inner.endDate >= :current_date_sub_end)
) AS sub_info ON s.idStudent = sub_info.idStudent AND sub_info.rn = 1

-- Join class directly using the FK relationship with subscription
LEFT JOIN student_class sc ON sub_info.idStudentSubscription = sc.idStudentSubscription
LEFT JOIN classes c ON sc.idClasses = c.idClasses
WHERE
    s.idParents = :parent_id
ORDER BY
    s.name
    ";

    $stmt = $this->db->prepare($sql);
    $stmt->execute([
        ':parent_id' => $parentId,
        ':current_date_case' => $currentDate,
        ':current_date_sub_start' => $currentDate,
        ':current_date_sub_end' => $currentDate
    ]);

    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}
    // app/Models/Student.php
public function findStudentById(int $studentId): ?array
{
    $stmt = $this->db->prepare("
        SELECT s.*, 
               p.idParents,
               p.name as parent_name, 
               p.email as parent_email, 
               p.phone as parent_phone,
               p.cpr as parent_cpr,
               p.whatsapp,
               p.gender as parent_gender,
               p.nationality as parent_nationality,
               p.occupation,
               p.place as parent_place,
               p.benefit_pay
        FROM {$this->table} s
        LEFT JOIN parents p ON s.idParents = p.idParents
        WHERE s.idStudent = :id
    ");
    $stmt->execute([':id' => $studentId]);
    return $stmt->fetch() ?: null;
}

/**
 * Finds a child linked to a parent that matches either a CPR number or a Date of Birth.
 *
 * @param int $parentId
 * @param string|null $cpr
 * @param string|null $dob (Formatted as YYYY-MM-DD)
 * @return array|null
 * @throws PDOException
 */
public function findChildByParentAndCprOrDob(int $parentId, ?string $cpr, ?string $dob): ?array
{
    // Build the query dynamically based on which identifier is provided
    $sql = "SELECT * FROM {$this->table} WHERE idParents = :parent_id AND (";
    $conditions = [];
    $params = [':parent_id' => $parentId];

    if (!empty($cpr)) {
        $conditions[] = "cpr = :cpr";
        $params[':cpr'] = $cpr;
    }

    if (!empty($dob)) {
        $conditions[] = "dob = :dob";
        $params[':dob'] = $dob;
    }

    // If for some reason both are empty, prevent a SQL error
    if (empty($conditions)) {
        return null;
    }

    $sql .= implode(' OR ', $conditions);
    $sql .= ") LIMIT 1";

    $stmt = $this->db->prepare($sql);
    $stmt->execute($params);
    
    return $stmt->fetch() ?: null;
}
    public function searchStudentsNotInClass(int $classId, string $query): array
{
    $searchTerm = '%' . $query . '%';
    $sql = "
        SELECT idStudent, name, gRNumber, cpr
        FROM student
        WHERE (name LIKE :term_name OR gRNumber LIKE :term_gRNumber OR cpr LIKE :term_cpr)
          AND idStudent NOT IN (SELECT idStudent FROM student_class WHERE idClasses = :class_id)
        LIMIT 10
    ";
    $stmt = $this->db->prepare($sql);
    $stmt->execute([':term_name' => $searchTerm, ':term_gRNumber' => $searchTerm, ':term_cpr' => $searchTerm, ':class_id' => $classId]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * Update student details
 * @param int $studentId
 * @param array $data
 * @return bool
 */
/**
 * The fields a teacher is allowed to change on a student.
 *
 * Deliberately narrow. updateStudentDetails() rewrites GR number, CPR, date of birth and
 * more, none of which appear on the teacher's form — reusing it there would blank them.
 *
 * Transport is accepted, but the caller must first check the same rule the admin form
 * enforces: a student billed on a plan that includes transport cannot be marked as not
 * using it. See Student::activeSubscriptionHasTransport().
 */
public function updateTeacherEditableFields(int $studentId, array $data): bool
{
    $stmt = $this->db->prepare("
        UPDATE {$this->table}
           SET name = :name, transport = :transport, bus_stop = :bus_stop, update_date = NOW()
         WHERE idStudent = :id
    ");

    return $stmt->execute([
        ':name'      => trim((string)($data['name'] ?? '')),
        ':transport' => !empty($data['transport']) ? 1 : 0,
        ':bus_stop'  => trim((string)($data['bus_stop'] ?? '')) ?: null,
        ':id'        => $studentId,
    ]);
}

/**
 * Is this GR number already on another student's record?
 *
 * gRNumber carries a UNIQUE index, so without this check a clash surfaces as a raw
 * driver error and the admin is told only to "try again" - which retyping the same
 * number never fixes.
 */
public function grNumberExists(string $grNumber, ?int $exceptStudentId = null): bool
{
    $grNumber = trim($grNumber);
    if ($grNumber === '') {
        return false;
    }

    $sql    = "SELECT 1 FROM {$this->table} WHERE gRNumber = :gr";
    $params = [':gr' => $grNumber];

    if ($exceptStudentId !== null) {
        $sql .= " AND idStudent <> :id";
        $params[':id'] = $exceptStudentId;
    }

    $stmt = $this->db->prepare($sql . ' LIMIT 1');
    $stmt->execute($params);

    return (bool) $stmt->fetchColumn();
}

public function updateStudentDetails(int $studentId, array $data): bool
{
    $sql = "UPDATE {$this->table} SET 
            name = :name,
            gRNumber = :gRNumber,
            cpr = :cpr,
            dob = :dob,
            gender = :gender,
            nationality = :nationality,
            place = :place,
            transport = :transport,
            bus_stop = :bus_stop,
            update_date = NOW()
            WHERE idStudent = :idStudent";
    
    $stmt = $this->db->prepare($sql);
    return $stmt->execute([
        ':name' => $data['name'],
        ':gRNumber' => $data['gRNumber'],
        ':cpr' => $data['cpr'],
        ':dob' => $data['dob'],
        ':gender' => $data['gender'],
        ':nationality' => $data['nationality'],
        ':place' => $data['place'],
        // Kept as an explicit flag the office can override. The backfill in
        // migrations/2026-08-23_transport_marker_backfill.sql aligns it with the billed
        // plan; a genuine exception set here is not reverted by anything automatic.
        ':transport' => !empty($data['transport']) ? 1 : 0,
        ':bus_stop' => ($data['bus_stop'] ?? '') !== '' ? $data['bus_stop'] : null,
        ':idStudent' => $studentId
    ]);
}

/**
 * Update only the student's class assignment
 */
public function updateStudentClass(int $studentId, ?int $classId): bool
{
    $sql = "UPDATE {$this->table} SET 
            idClass = :idClass,
            update_date = NOW()
            WHERE idStudent = :idStudent";
    
    $stmt = $this->db->prepare($sql);
    return $stmt->execute([
        ':idClass' => $classId,
        ':idStudent' => $studentId
    ]);
}
}
