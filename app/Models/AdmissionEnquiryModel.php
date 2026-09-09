<?php

namespace App\Models;

use App\Core\AcademicYear;

use PDO;

class AdmissionEnquiryModel
{
    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    // ------------------------------------------------------------------ //
    //  Sibling / parent lookup (by CPR or phone)                          //
    // ------------------------------------------------------------------ //

    /**
     * Returns minimal parent info + list of their active children.
     * Used by the frontend sibling-search step.
     *
     * @param string $phone      Stripped phone value (no spaces).
     *                           If $phoneLast8=true, this should already be the 8-digit suffix.
     * @param bool   $phoneLast8 When true, match last 8 digits of stored phone instead of full value.
     */
    public function findExistingParent(string $cpr = '', string $phone = '', bool $phoneLast8 = false): ?array
    {
        if (empty($cpr) && empty($phone)) {
            return null;
        }

        $conditions = [];
        $params     = [];

        if (!empty($cpr)) {
            $conditions[] = 'p.cpr = :cpr';
            $params[':cpr'] = $cpr;
        }
        if (!empty($phone)) {
            // Always strip stored spaces; optionally compare only last-8 digits
            if ($phoneLast8) {
                $conditions[] = 'RIGHT(REPLACE(p.phone, \' \', \'\'), 8) = :phone';
            } else {
                $conditions[] = 'REPLACE(p.phone, \' \', \'\') = :phone';
            }
            $params[':phone'] = $phone;
        }

        $where = implode(' OR ', $conditions);

        $stmt = $this->db->prepare("
            SELECT p.idParents, p.name, p.phone, p.email, p.cpr
            FROM parents p
            WHERE $where
            LIMIT 1
        ");
        $stmt->execute($params);
        $parent = $stmt->fetch();
        if (!$parent) {
            return null;
        }

        // Fetch active children
        $cStmt = $this->db->prepare("
            SELECT s.idStudent, s.gRNumber, s.name, s.class_type, s.status
            FROM student s
            WHERE s.idParents = :pid AND s.flag = 1
            ORDER BY s.name
        ");
        $cStmt->execute([':pid' => $parent['idParents']]);
        $parent['children'] = $cStmt->fetchAll();

        return $parent;
    }

    // ------------------------------------------------------------------ //
    //  Admission fees config                                               //
    // ------------------------------------------------------------------ //

    public function getAdmissionFeesConfig(): array
    {
        $stmt = $this->db->query("
            SELECT fee_key, label, default_amount FROM admission_fees_config WHERE is_active = 1
        ");
        $rows   = $stmt->fetchAll();
        $config = [];
        foreach ($rows as $r) {
            $config[$r['fee_key']] = $r;
        }
        return $config;
    }

    public function updateFeeConfig(string $feeKey, float $amount, int $adminId): bool
    {
        $stmt = $this->db->prepare("
            UPDATE admission_fees_config
            SET default_amount = :amount, updated_by = :admin_id
            WHERE fee_key = :fee_key
        ");
        return $stmt->execute([':amount' => $amount, ':admin_id' => $adminId, ':fee_key' => $feeKey]);
    }

    // ------------------------------------------------------------------ //
    //  Create                                                              //
    // ------------------------------------------------------------------ //

    public function create(array $d): int
    {
        // Load default fee amounts if not supplied
        $feeConfig = $this->getAdmissionFeesConfig();

        $admissionFee   = $d['admission_fee']   ?? $feeConfig['admission_fee']['default_amount']   ?? 0;
        $bookFee        = $d['book_fee']         ?? $feeConfig['book_fee']['default_amount']        ?? 0;
        $firstMonthFee  = $d['first_month_fee']  ?? $feeConfig['first_month_fee']['default_amount'] ?? 0;

        $stmt = $this->db->prepare("
            INSERT INTO admission_enquiries
              (source, utm_source, utm_medium, utm_campaign,
               student_name, student_cpr, student_gender, student_nationality,
               student_dob, student_place, class_type, class_shift,
               transport_required, bus_stop,
               parent_name, parent_cpr, parent_phone, parent_whatsapp,
               parent_email, parent_occupation, parent_nationality, parent_gender,
               existing_parent_id, preferred_subscription_id,
               admission_fee, book_fee, first_month_fee)
            VALUES
              (:source, :utm_source, :utm_medium, :utm_campaign,
               :student_name, :student_cpr, :student_gender, :student_nationality,
               :student_dob, :student_place, :class_type, :class_shift,
               :transport_required, :bus_stop,
               :parent_name, :parent_cpr, :parent_phone, :parent_whatsapp,
               :parent_email, :parent_occupation, :parent_nationality, :parent_gender,
               :existing_parent_id, :preferred_subscription_id,
               :admission_fee, :book_fee, :first_month_fee)
        ");

        $stmt->execute([
            ':source'                  => $d['source']                  ?? 'website',
            // Campaign attribution; null whenever the visitor arrived without one.
            ':utm_source'              => $d['utm_source']              ?? null,
            ':utm_medium'              => $d['utm_medium']              ?? null,
            ':utm_campaign'            => $d['utm_campaign']            ?? null,
            ':student_name'            => $d['student_name'],
            ':student_cpr'             => $d['student_cpr']             ?? null,
            ':student_gender'          => $d['student_gender']          ?? null,
            ':student_nationality'     => $d['student_nationality']     ?? 'India',
            ':student_dob'             => $d['student_dob']             ?? null,
            ':student_place'           => $d['student_place']           ?? null,
            ':class_type'              => $d['class_type']              ?? 1,
            ':class_shift'             => $d['class_shift']             ?? 0,
            ':transport_required'      => $d['transport_required']      ?? 0,
            ':bus_stop'                => $d['bus_stop']                ?? null,
            ':parent_name'             => $d['parent_name'],
            ':parent_cpr'              => $d['parent_cpr']              ?? null,
            ':parent_phone'            => $d['parent_phone'],
            ':parent_whatsapp'         => $d['parent_whatsapp']         ?? null,
            ':parent_email'            => $d['parent_email']            ?? null,
            ':parent_occupation'       => $d['parent_occupation']       ?? null,
            ':parent_nationality'      => $d['parent_nationality']      ?? null,
            ':parent_gender'           => $d['parent_gender']           ?? null,
            ':existing_parent_id'      => $d['existing_parent_id']      ?? null,
            ':preferred_subscription_id'=> $d['preferred_subscription_id'] ?? null,
            ':admission_fee'           => $admissionFee,
            ':book_fee'                => $bookFee,
            ':first_month_fee'         => $firstMonthFee,
        ]);

        return (int) $this->db->lastInsertId();
    }

    // ------------------------------------------------------------------ //
    //  Read                                                                //
    // ------------------------------------------------------------------ //

    public function findById(int $id): ?array
    {
        $stmt = $this->db->prepare("
            SELECT ae.*,
                   p.name  AS existing_parent_name,
                   p.phone AS existing_parent_phone,
                   s.name  AS subscription_name
            FROM admission_enquiries ae
            LEFT JOIN parents p      ON ae.existing_parent_id = p.idParents
            LEFT JOIN subscription s ON ae.preferred_subscription_id = s.idSubscription
            WHERE ae.id = :id
        ");
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /**
     * Paginated list with optional status filter.
     */
    /**
     * The registration queue.
     *
     * @param array{search?:string, waiting?:bool, transport?:string} $filters
     *        search    – student name, parent name, phone or email
     *        waiting   – only requests still open and older than a week
     *        transport – '1' or '0'; anything else means no transport filter
     */
    public function list(string $status = '', int $page = 1, int $perPage = 20, array $filters = []): array
    {
        $offset = ($page - 1) * $perPage;
        $where  = [];
        $params = [];

        if ($status !== '') {
            $where[] = "ae.status = :status";
            $params[':status'] = $status;
        }

        if (!empty($filters['search'])) {
            // One box over the four fields someone would actually search by. Phone is
            // matched with the punctuation stripped, so "+973 3847 5606" finds the row
            // stored as +97338475606.
            // A named placeholder may appear only once when emulated prepares are off,
            // so each field gets its own even though they carry the same value.
            $where[] = "(ae.student_name LIKE :q1
                      OR ae.parent_name  LIKE :q2
                      OR ae.parent_email LIKE :q3
                      OR REPLACE(REPLACE(REPLACE(ae.parent_phone,' ',''),'-',''),'+','') LIKE :qphone)";
            $like = '%' . $filters['search'] . '%';
            $params[':q1'] = $like;
            $params[':q2'] = $like;
            $params[':q3'] = $like;
            // Digits only, so "+973 3847 5606" finds the row stored as +97338475606. A
            // search with no digits at all would become a bare % and match every row, so
            // it is given something that cannot match instead.
            $digits = preg_replace('/[^0-9]/', '', $filters['search']);
            $params[':qphone'] = $digits === '' ? "\0no-phone-match" : '%' . $digits . '%';
        }

        if (!empty($filters['waiting'])) {
            // Only a request nobody has finished with can be said to be waiting; an
            // onboarded or rejected one is done, however old it is.
            $where[] = "ae.status IN ('new','in_progress') AND ae.created_at < (CURDATE() - INTERVAL 7 DAY)";
        }

        if (isset($filters['transport']) && $filters['transport'] !== '') {
            $where[] = "ae.transport_required = :transport";
            $params[':transport'] = (int) $filters['transport'];
        }

        $whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

        $countSql = "SELECT COUNT(*) FROM admission_enquiries ae $whereSql";
        $dataSql  = "
            SELECT ae.id, ae.student_name, ae.parent_name, ae.parent_phone, ae.parent_email,
                   ae.source, ae.status, ae.created_at, ae.existing_parent_id,
                   ae.utm_source, ae.utm_medium, ae.utm_campaign,
                   ae.transport_required, ae.bus_stop,
                   DATEDIFF(CURDATE(), ae.created_at) AS days_waiting
            FROM admission_enquiries ae
            $whereSql
            ORDER BY ae.created_at DESC
            LIMIT :limit OFFSET :offset
        ";

        $countStmt = $this->db->prepare($countSql);
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();

        $dataStmt = $this->db->prepare($dataSql);
        foreach ($params as $k => $v) {
            $dataStmt->bindValue($k, $v);
        }
        $dataStmt->bindValue(':limit',  $perPage, PDO::PARAM_INT);
        $dataStmt->bindValue(':offset', $offset,  PDO::PARAM_INT);
        $dataStmt->execute();

        return [
            'items'       => $dataStmt->fetchAll(),
            'total'       => $total,
            'page'        => $page,
            'per_page'    => $perPage,
            'total_pages' => (int) ceil($total / $perPage),
        ];
    }

    /**
     * Requests still open and older than a week — the number worth acting on.
     */
    public function countWaiting(int $days = 7): int
    {
        $stmt = $this->db->prepare(
            "SELECT COUNT(*) FROM admission_enquiries
              WHERE status IN ('new','in_progress')
                AND created_at < (CURDATE() - INTERVAL :d DAY)"
        );
        $stmt->bindValue(':d', $days, PDO::PARAM_INT);
        $stmt->execute();

        return (int) $stmt->fetchColumn();
    }

    public function updateStatus(int $id, string $status): bool
    {
        $allowed = ['new', 'in_progress', 'onboarded', 'rejected'];
        if (!in_array($status, $allowed, true)) {
            return false;
        }
        $stmt = $this->db->prepare("UPDATE admission_enquiries SET status = :status WHERE id = :id");
        return $stmt->execute([':status' => $status, ':id' => $id]);
    }

    public function updateFeeOverrides(int $id, ?float $admissionFee, ?float $bookFee, ?float $firstMonthFee): bool
    {
        $stmt = $this->db->prepare("
            UPDATE admission_enquiries
            SET admission_fee = :af, book_fee = :bf, first_month_fee = :fmf
            WHERE id = :id
        ");
        return $stmt->execute([
            ':af'  => $admissionFee,
            ':bf'  => $bookFee,
            ':fmf' => $firstMonthFee,
            ':id'  => $id,
        ]);
    }

    // ------------------------------------------------------------------ //
    //  Comments                                                            //
    // ------------------------------------------------------------------ //

    public function addComment(int $enquiryId, int $adminId, string $adminName, string $comment, ?string $newStatus = null): int
    {
        if ($newStatus !== null) {
            $this->updateStatus($enquiryId, $newStatus);
        }

        $stmt = $this->db->prepare("
            INSERT INTO admission_enquiry_comments
              (admission_enquiry_id, admin_id, admin_name, comment, status_changed_to)
            VALUES (:enq_id, :admin_id, :admin_name, :comment, :status_changed_to)
        ");
        $stmt->execute([
            ':enq_id'           => $enquiryId,
            ':admin_id'         => $adminId,
            ':admin_name'       => $adminName,
            ':comment'          => $comment,
            ':status_changed_to'=> $newStatus,
        ]);
        return (int) $this->db->lastInsertId();
    }

    public function getComments(int $enquiryId): array
    {
        $stmt = $this->db->prepare("
            SELECT * FROM admission_enquiry_comments
            WHERE admission_enquiry_id = :id
            ORDER BY created_at ASC
        ");
        $stmt->execute([':id' => $enquiryId]);
        return $stmt->fetchAll();
    }

    public function countNew(): int
    {
        return (int) $this->db->query("SELECT COUNT(*) FROM admission_enquiries WHERE status = 'new'")->fetchColumn();
    }

    public function countByStatus(): array
    {
        $stmt = $this->db->query("
            SELECT status, COUNT(*) AS cnt FROM admission_enquiries GROUP BY status
        ");
        $rows = $stmt->fetchAll();
        $counts = ['new' => 0, 'in_progress' => 0, 'onboarded' => 0, 'rejected' => 0];
        foreach ($rows as $r) {
            $counts[$r['status']] = (int) $r['cnt'];
        }
        return $counts;
    }

    // ------------------------------------------------------------------ //
    //  GR Number generation                                                //
    // ------------------------------------------------------------------ //

    /**
     * Atomically generates the next GR number for the current year.
     * Format: RSC-YYYY-NNN (e.g. RSC-2026-001)
     */
    /**
     * Issues the next GR number for the current admission session, e.g. RSC-2627-001.
     *
     * Keyed to the ACADEMIC session, not the calendar year: a child joining in September
     * and their classmate joining the following January are one cohort and belong in one
     * number series. See AcademicYear::admissionYearCode() for why that is a different
     * question from AcademicYear::current().
     *
     * The sequence is three digits by choice. Passing 999 simply widens the number to
     * RSC-2627-1000 rather than wrapping or truncating, and more than a thousand
     * admissions in one session is not a case worth padding every number for.
     *
     * @param int $yearCode override the session code (2627); 0 uses today's.
     */
    public function generateGrNumber(int $yearCode = 0): string
    {
        if (!$yearCode) {
            $yearCode = AcademicYear::admissionYearCode();
        }

        // Upsert w/ INCREMENT to get next sequence atomically. The row lock this takes is
        // what makes two simultaneous onboardings safe: the second blocks here until the
        // first commits, so they cannot draw the same number.
        $this->db->prepare("
            INSERT INTO gr_number_sequence (year, last_seq) VALUES (:year, 1)
            ON DUPLICATE KEY UPDATE last_seq = last_seq + 1
        ")->execute([':year' => $yearCode]);

        $stmt = $this->db->prepare("SELECT last_seq FROM gr_number_sequence WHERE year = :year");
        $stmt->execute([':year' => $yearCode]);
        $seq = (int) $stmt->fetchColumn();

        return sprintf('RSC-%04d-%03d', $yearCode, $seq);
    }

    // ------------------------------------------------------------------ //
    //  Mark onboarded                                                      //
    // ------------------------------------------------------------------ //

    public function markOnboarded(int $id, int $studentId, int $adminId): bool
    {
        $stmt = $this->db->prepare("
            UPDATE admission_enquiries
            SET status = 'onboarded',
                onboarded_student_id  = :student_id,
                onboarded_at          = NOW(),
                onboarded_by_admin_id = :admin_id
            WHERE id = :id
        ");
        return $stmt->execute([':student_id' => $studentId, ':admin_id' => $adminId, ':id' => $id]);
    }
}
