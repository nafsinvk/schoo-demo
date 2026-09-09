<?php

namespace App\Models;

use PDO;
use PDOException;

class Subscription
{
    private PDO $db;
    private string $table = 'subscription'; // Your subscription table name

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    /**
     * Fetches all available subscription types.
     * @return array An array of subscription types.
     * @throws PDOException If a database error occurs.
     */
    public function getAllSubscriptions(): array
    {
        // has_transport travels with the plan so the onboarding screen can say when the
        // programme chosen disagrees with the transport the family asked for.
        $stmt = $this->db->prepare("SELECT idSubscription, name, fee, has_transport FROM {$this->table} ORDER BY name");
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function getSubscriptionById(int $subscriptionId): ?array
    {
        $stmt = $this->db->prepare("SELECT * FROM {$this->table} WHERE idSubscription = :idSubscription");
        $stmt->execute([':idSubscription' => $subscriptionId]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /**
     * Richer list for admin management — includes course name and payment-locked flag.
     */
    public function getAllSubscriptionsAdmin(): array
    {
        $stmt = $this->db->prepare(
            "SELECT s.*,
                    c.name AS course_name,
                    st.name AS stream_name,
                    EXISTS (
                        SELECT 1 FROM payment p
                        JOIN student_subscription ss ON ss.idStudentSubscription = p.idStudentSubscription
                        WHERE ss.idSubscription = s.idSubscription AND p.flag = 1
                    ) AS has_payments
             FROM subscription s
             LEFT JOIN course c ON c.idCourse = s.idCourse
             LEFT JOIN streams st ON st.idStream = s.idStream
             ORDER BY s.flag DESC, s.idCourse, s.name"
        );
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * All available courses for the course dropdown.
     */
    public function getAllCourses(): array
    {
        $stmt = $this->db->query("SELECT idCourse, name FROM course ORDER BY idCourse");
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Returns true if ANY active payment exists against this subscription plan.
     * Used to lock fee/transport fields in the admin edit form.
     */
    public function hasPaymentsForPlan(int $idSubscription): bool
    {
        $stmt = $this->db->prepare(
            "SELECT EXISTS (
                SELECT 1 FROM payment p
                JOIN student_subscription ss ON ss.idStudentSubscription = p.idStudentSubscription
                WHERE ss.idSubscription = :id AND p.flag = 1
            ) AS has_payments"
        );
        $stmt->execute([':id' => $idSubscription]);
        return (bool) $stmt->fetchColumn();
    }

    /**
     * Create a new subscription plan.
     * @return int The new subscription's ID.
     */
    public function createSubscription(array $data): int
    {
        $stmt = $this->db->prepare(
            "INSERT INTO subscription
                (idCourse, name, fee, has_transport, transport_fee, details,
                 is_taxable, idStream, grade_level, recurrence, flag)
             VALUES
                (:idCourse, :name, :fee, :has_transport, :transport_fee, :details,
                 :is_taxable, :idStream, :grade_level, 'Monthly', 1)"
        );
        $stmt->execute([
            ':idCourse'      => (int)   $data['idCourse'],
            ':name'          =>         $data['name'],
            ':fee'           => (float) $data['fee'],
            ':has_transport' => (int)   $data['has_transport'],
            ':transport_fee' => (float) $data['transport_fee'],
            ':details'       =>         $data['details'],
            ':is_taxable'    => (int)   ($data['is_taxable'] ?? 0),
            // Null, not 0, when the plan applies school-wide — a foreign key to a
            // stream that does not exist would be rejected, and "any" is genuinely
            // an absence of a constraint rather than a stream numbered zero.
            ':idStream'      => ($data['idStream'] ?? null) ?: null,
            ':grade_level'   => ($data['grade_level'] ?? null) !== '' && ($data['grade_level'] ?? null) !== null
                                    ? (int) $data['grade_level'] : null,
        ]);
        return (int) $this->db->lastInsertId();
    }

    /**
     * Update an existing subscription plan.
     */
    public function updateSubscription(int $id, array $data): bool
    {
        $stmt = $this->db->prepare(
            "UPDATE subscription
             SET    idCourse      = :idCourse,
                    name          = :name,
                    fee           = :fee,
                    has_transport = :has_transport,
                    transport_fee = :transport_fee,
                    details       = :details,
                    is_taxable    = :is_taxable,
                    idStream      = :idStream,
                    grade_level   = :grade_level
             WHERE  idSubscription = :id"
        );
        return $stmt->execute([
            ':idCourse'      => (int)   $data['idCourse'],
            ':name'          =>         $data['name'],
            ':fee'           => (float) $data['fee'],
            ':has_transport' => (int)   $data['has_transport'],
            ':transport_fee' => (float) $data['transport_fee'],
            ':details'       =>         $data['details'],
            ':is_taxable'    => (int) ($data['is_taxable'] ?? 0),
            ':idStream'      => ($data['idStream'] ?? null) ?: null,
            ':grade_level'   => ($data['grade_level'] ?? null) !== '' && ($data['grade_level'] ?? null) !== null
                                    ? (int) $data['grade_level'] : null,
            ':id'            => $id,
        ]);
    }

    /**
     * Toggle the active flag (1 = active, 0 = inactive) for a subscription plan.
     */
    public function toggleFlag(int $id, bool $active): bool
    {
        $stmt = $this->db->prepare(
            "UPDATE subscription SET flag = :flag WHERE idSubscription = :id"
        );
        return $stmt->execute([':flag' => $active ? 1 : 0, ':id' => $id]);
    }

    /**
     * Update the class assignment for a student subscription
     */
    public function updateSubscriptionClass(int $studentSubscriptionId, int $newClassId): bool
    {
        $sql = "UPDATE studentsubscriptions SET 
                idClasses = :idClasses
                WHERE idStudentsubscriptions = :idStudentsubscriptions";
        
        $stmt = $this->db->prepare($sql);
        return $stmt->execute([
            ':idClasses' => $newClassId,
            ':idStudentsubscriptions' => $studentSubscriptionId
        ]);
    }

    /**
     * Returns the number of active subscription payments recorded for a given student_subscription.
     */
    public function getPaymentCountForSubscription(int $studentSubId): int
    {
        $stmt = $this->db->prepare(
            "SELECT COUNT(*) FROM payment
             WHERE idStudentSubscription = :id
               AND flag = 1
               AND payment_type = 'subscription'"
        );
        $stmt->execute([':id' => $studentSubId]);
        return (int)$stmt->fetchColumn();
    }

    /**
     * Merges two overlapping subscriptions for the same student.
     *
     * Actions performed atomically:
     *   1. Validates both subs exist (flag=1), belong to the same student.
     *   2. Moves all flag=1 payments from discard → keep.
     *   3. Moves all student_class rows from discard → keep.
     *   4. Deactivates the discard subscription (flag = 0).
     *
     * @throws \Exception on validation failure or DB error.
     * @return array ['keep_sub_id', 'discard_sub_id', 'payments_moved']
     */
    public function mergeSubscriptions(int $keepSubId, int $discardSubId): array
    {
        if ($keepSubId === $discardSubId) {
            throw new \Exception('Keep and discard subscriptions must be different.');
        }

        $this->db->beginTransaction();
        try {
            // 1. Validate both subscriptions exist, are active, and belong to the same student
            $stmt = $this->db->prepare(
                "SELECT idStudentSubscription, idStudent
                 FROM student_subscription
                 WHERE idStudentSubscription IN (:keep, :discard) AND flag = 1"
            );
            $stmt->execute([':keep' => $keepSubId, ':discard' => $discardSubId]);
            $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);

            if (count($rows) !== 2) {
                throw new \Exception('One or both subscriptions were not found or are already inactive.');
            }

            $keepRow = null;
            $discardRow = null;
            foreach ($rows as $row) {
                if ((int)$row['idStudentSubscription'] === $keepSubId)    $keepRow    = $row;
                if ((int)$row['idStudentSubscription'] === $discardSubId) $discardRow = $row;
            }

            if ((int)$keepRow['idStudent'] !== (int)$discardRow['idStudent']) {
                throw new \Exception('Subscriptions belong to different students and cannot be merged.');
            }

            // 2. Count payments that will be moved
            $stmt = $this->db->prepare(
                "SELECT COUNT(*) FROM payment
                 WHERE idStudentSubscription = :id AND flag = 1"
            );
            $stmt->execute([':id' => $discardSubId]);
            $paymentsMoved = (int)$stmt->fetchColumn();

            // 3. Move payments from discard → keep
            $stmt = $this->db->prepare(
                "UPDATE payment
                 SET    idStudentSubscription = :keep,
                        update_date          = NOW()
                 WHERE  idStudentSubscription = :discard
                   AND  flag = 1"
            );
            $stmt->execute([':keep' => $keepSubId, ':discard' => $discardSubId]);

            // 4. Move student_class rows from discard → keep
            $stmt = $this->db->prepare(
                "UPDATE student_class
                 SET    idStudentSubscription = :keep
                 WHERE  idStudentSubscription = :discard"
            );
            $stmt->execute([':keep' => $keepSubId, ':discard' => $discardSubId]);

            // 5. Deactivate the discard subscription
            $stmt = $this->db->prepare(
                "UPDATE student_subscription
                 SET    flag = 0, update_date = NOW()
                 WHERE  idStudentSubscription = :discard"
            );
            $stmt->execute([':discard' => $discardSubId]);

            $this->db->commit();

            return [
                'keep_sub_id'    => $keepSubId,
                'discard_sub_id' => $discardSubId,
                'payments_moved' => $paymentsMoved,
            ];
        } catch (\Exception $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

}