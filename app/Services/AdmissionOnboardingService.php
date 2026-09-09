<?php

namespace App\Services;

use PDO;
use App\Models\AdmissionEnquiryModel;
use App\Models\ParentModel;
use App\Models\Student;
use App\Models\MiscellaneousFeeModel;
use App\Models\StudentMiscFeeModel;
use App\Models\ClassModel;
use App\Models\Subscription;
use App\Services\ActivityLogService;

/**
 * AdmissionOnboardingService
 *
 * Handles the full onboarding flow when admin approves a registration request:
 *   1. Create/re-use parent record
 *   2. Generate GR number
 *   3. Create student record
 *   4. Assign student to class  → student_class
 *   5. Create student subscription → student_subscription
 *   6. Create admission misc fees (admission_fee, book_fee, first_month_fee)
 *   7. Send welcome email with GR number + payment portal link
 *   8. Mark admission_enquiry as onboarded
 */
class AdmissionOnboardingService
{
    private PDO $db;
    private AdmissionEnquiryModel $admissionModel;
    private ParentModel $parentModel;
    private Student $studentModel;
    private MiscellaneousFeeModel $miscFeeModel;
    private StudentMiscFeeModel $studentMiscFeeModel;
    private ClassModel $classModel;
    private Subscription $subscriptionModel;
    private EmailService $emailService;

    public function __construct(PDO $db)
    {
        $this->db                  = $db;
        $this->admissionModel      = new AdmissionEnquiryModel($db);
        $this->parentModel         = new ParentModel($db);
        $this->studentModel        = new Student($db);
        $this->miscFeeModel        = new MiscellaneousFeeModel($db);
        $this->studentMiscFeeModel = new StudentMiscFeeModel($db);
        $this->classModel          = new ClassModel($db);
        $this->subscriptionModel   = new Subscription($db);
        $this->emailService        = new EmailService();
    }

    /**
     * @param int   $admissionId        admission_enquiries.id
     * @param array $onboardData        Collected from the onboard form:
     *                                  - class_id         (required)
     *                                  - subscription_id  (required)
     *                                  - admission_fee    (decimal|null)
     *                                  - book_items       (array of {idBook,name,quantity,price})
     * @param int   $adminId            rs_admins.id of the acting admin
     * @return array  ['success'=>bool, 'message'=>string, 'student_id'=>int|null]
     */
    public function onboard(int $admissionId, array $onboardData, int $adminId): array
    {
        $enq = $this->admissionModel->findById($admissionId);
        if (!$enq) {
            return ['success' => false, 'message' => 'Registration record not found.'];
        }
        if ($enq['status'] === 'onboarded') {
            return ['success' => false, 'message' => 'This registration has already been onboarded.'];
        }

        $classId        = (int) ($onboardData['class_id'] ?? 0);
        $subscriptionId = (int) ($onboardData['subscription_id'] ?? 0);

        if (!$classId || !$subscriptionId) {
            return ['success' => false, 'message' => 'Class and subscription are required for onboarding.'];
        }

        // Check the two foreign keys up front. Reaching the INSERT with a stale id produced a
        // raw constraint violation that surfaced to the admin as the generic "please contact
        // support", which says nothing about what to change.
        if (!$this->classExists($classId)) {
            return ['success' => false, 'message' => 'The selected class no longer exists. Please pick a class from the list and try again.'];
        }
        if (!$this->subscriptionExists($subscriptionId)) {
            return ['success' => false, 'message' => 'The selected subscription plan no longer exists. Please pick a plan from the list and try again.'];
        }

        $this->db->beginTransaction();
        try {
            // Re-read the registration under a row lock and re-check its status. The check
            // above runs outside the transaction, so a double-clicked submit could otherwise
            // put two students on the register for one registration.
            $locked = $this->lockEnquiry($admissionId);
            if ($locked && $locked['status'] === 'onboarded') {
                $this->db->rollBack();
                return ['success' => false, 'message' => 'This registration has already been onboarded.'];
            }

            // 1. Parent
            $parentId = $this->resolveParent($enq, $adminId);

            // 2. GR Number
            $grNumber = $this->admissionModel->generateGrNumber();

            // 3. Student
            $studentId = $this->createStudent($enq, $parentId, $grNumber, $onboardData);

            // 4 & 5. Subscription first, then the class linked to it — the class row is
            // meaningless without the subscription id, so the order is not incidental.
            $startDate = $onboardData['start_date'] ?? date('Y-m-d');
            $endDate   = $onboardData['end_date']   ?? date('Y-m-d', strtotime('+1 year'));

            $studentSubscriptionId = $this->enrol($studentId, $classId, $subscriptionId, $startDate, $endDate);

            // 6. Admission misc fees
            // admission_fee: from config (admin-overridable)
            // book_items:    individual books from the class book set (pending charge)
            // first_month_fee: from subscription.fee
            $admissionFee = (float) ($onboardData['admission_fee'] ?? $enq['admission_fee'] ?? 0);

            $bookItems     = $onboardData['book_items'] ?? [];
            $bookFeeAmount = 0.0;
            foreach ($bookItems as $item) {
                $bookFeeAmount += (int)$item['quantity'] * (float)$item['price'];
            }

            $subscription  = $this->subscriptionModel->getSubscriptionById($subscriptionId);
            // The monthly fee, shown on the welcome email so the parent knows what the
            // joining month costs. It is billed by the subscription itself, not raised
            // here as a separate charge.
            $firstMonthFee = $subscription ? (float) $subscription['fee'] : 0.0;

            $this->createAdmissionFees($studentId, $admissionFee, $bookItems, $adminId);

            // 7. Mark onboarded
            $this->admissionModel->markOnboarded($admissionId, $studentId, $adminId);

            $this->db->commit();

            // 8. Welcome email (after commit — non-blocking)
            $emailSent   = false;
            $emailTarget = null;
            $parentData  = $this->parentModel->findById($parentId);
            if ($parentData && !empty($parentData['email'])) {
                $emailTarget = $parentData['email'];
                $emailSent   = $this->sendWelcomeEmail($parentData, $enq['student_name'], $grNumber, $admissionFee, $bookFeeAmount, $firstMonthFee);
            }

            $message = "Student {$enq['student_name']} onboarded successfully. GR: {$grNumber}";
            if ($emailTarget === null) {
                $message .= ' No welcome email was sent — the parent has no email address on file.';
            } elseif (!$emailSent) {
                $message .= " The welcome email to {$emailTarget} could NOT be delivered — please pass on the GR number another way.";
            }

            ActivityLogService::log(
                'admissions',
                'onboard_student',
                "Onboarded '{$enq['student_name']}' from registration #{$admissionId} as student "
                . "#{$studentId} (GR {$grNumber}), class {$classId}, plan {$subscriptionId}. "
                . ($emailTarget === null ? 'No parent email on file.' : ($emailSent ? 'Welcome email sent.' : 'Welcome email FAILED.'))
            );

            return [
                'success'    => true,
                'message'    => $message,
                'student_id' => $studentId,
                'gr_number'  => $grNumber,
                'email_sent' => $emailSent,
            ];

        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }

            // A reference the admin can quote. Previously every distinct cause - a stale
            // class id, a duplicate CPR, a dead database - produced one identical sentence,
            // so the log line and the screen could not be tied together.
            $ref = 'ONB-' . $admissionId . '-' . substr(bin2hex(random_bytes(3)), 0, 6);
            error_log("Onboarding error [{$ref}] for admission #{$admissionId}: "
                . get_class($e) . ': ' . $e->getMessage()
                . ' @ ' . $e->getFile() . ':' . $e->getLine());

            ActivityLogService::log(
                'admissions',
                'onboard_failed',
                "Onboarding registration #{$admissionId} ('{$enq['student_name']}') failed [{$ref}]: "
                . get_class($e) . ': ' . $e->getMessage()
            );

            return [
                'success' => false,
                'message' => 'Onboarding failed: ' . $this->explain($e)
                           . " Nothing was saved. Reference {$ref}.",
            ];
        }
    }

    /**
     * Turns an exception into something an admin can act on.
     *
     * Deliberately narrow: anything unrecognised stays generic rather than leaking SQL to
     * the screen, but the reference code in the message ties it to the full log line.
     */
    private function explain(\Throwable $e): string
    {
        $msg = $e->getMessage();

        // PDOException extends RuntimeException, so this order matters: checked the other way
        // round, every database fault fell through the "already written for a human" branch
        // and printed raw SQL onto the admin's screen.
        if ($e instanceof \PDOException) {
            if (str_contains($msg, '1452')) {
                return 'a class or plan that was selected no longer exists.';
            }
            if (str_contains($msg, '1062')) {
                return 'a record with these details already exists (duplicate entry).';
            }
            if (str_contains($msg, '1048')) {
                return 'the registration is missing a detail that is required to create the student.';
            }
            return 'the database rejected the change.';
        }

        if ($e instanceof \RuntimeException) {
            return $msg;                       // our own text, already written for a human
        }

        return 'an unexpected error occurred.';
    }

    private function classExists(int $classId): bool
    {
        $stmt = $this->db->prepare("SELECT 1 FROM classes WHERE idClasses = :id LIMIT 1");
        $stmt->execute([':id' => $classId]);
        return (bool) $stmt->fetchColumn();
    }

    private function subscriptionExists(int $subscriptionId): bool
    {
        $stmt = $this->db->prepare("SELECT 1 FROM subscription WHERE idSubscription = :id LIMIT 1");
        $stmt->execute([':id' => $subscriptionId]);
        return (bool) $stmt->fetchColumn();
    }

    /**
     * Re-reads the registration inside the transaction, holding the row until commit.
     */
    private function lockEnquiry(int $admissionId): ?array
    {
        $stmt = $this->db->prepare("SELECT id, status FROM admission_enquiries WHERE id = :id FOR UPDATE");
        $stmt->execute([':id' => $admissionId]);
        return $stmt->fetch() ?: null;
    }

    // ------------------------------------------------------------------ //
    //  Private helpers                                                     //
    // ------------------------------------------------------------------ //

    /**
     * Returns an existing parent's ID or creates a new parent record.
     */
    private function resolveParent(array $enq, int $adminId): int
    {
        // Use existing parent if already linked (sibling)
        if (!empty($enq['existing_parent_id'])) {
            return (int) $enq['existing_parent_id'];
        }

        // If parent email already in system, re-use
        if (!empty($enq['parent_email'])) {
            $existing = $this->parentModel->findByEmail($enq['parent_email']);
            if ($existing) {
                return (int) $existing['idParents'];
            }
        }

        // Create new parent
        $stmt = $this->db->prepare("
            INSERT INTO parents (name, cpr, gender, nationality, phone, whatsapp, email, occupation, status, creation_date)
            VALUES (:name, :cpr, :gender, :nationality, :phone, :whatsapp, :email, :occupation, 1, NOW())
        ");
        $stmt->execute([
            ':name'        => $enq['parent_name'],
            ':cpr'         => $enq['parent_cpr']        ?? null,
            ':gender'      => $enq['parent_gender']     ?? null,
            ':nationality' => $enq['parent_nationality']?? null,
            ':phone'       => $enq['parent_phone'],
            ':whatsapp'    => $enq['parent_whatsapp']   ?? null,
            ':email'       => $enq['parent_email']      ?? null,
            ':occupation'  => $enq['parent_occupation'] ?? null,
        ]);
        return (int) $this->db->lastInsertId();
    }

    /**
     * @param array $onboardData the admin's confirmed values, which win over the
     *        registration where they were reviewed on the onboarding screen. A family can
     *        change its mind at the desk, and the desk is the later answer.
     */
    private function createStudent(array $enq, int $parentId, string $grNumber, array $onboardData = []): int
    {
        // Transport and the stop are shown on the onboarding form pre-filled from the
        // registration, so what is saved is what the admin confirmed. Falling back to the
        // registration keeps any caller that does not pass them working as before.
        $transport = array_key_exists('transport', $onboardData)
            ? (int) $onboardData['transport']
            : (int) ($enq['transport_required'] ?? 0);
        // The stop is kept even when the switch is off. addSubscription() syncs the marker
        // up from the plan, so a student onboarded onto a transport programme ends up
        // riding whatever the switch said, and clearing the stop here would leave them
        // riding from nowhere. A stop on a non-rider is inert: every transport view filters
        // on transport = 1 first.
        $busStop = array_key_exists('bus_stop', $onboardData)
            ? (string) $onboardData['bus_stop']
            : (string) ($enq['bus_stop'] ?? '');

        $stmt = $this->db->prepare("
            INSERT INTO student
              (gRNumber, name, cpr, gender, nationality, place, dob, dob_date,
               idParents, transport, bus_stop, class_type, class_shift, status, flag)
            VALUES
              (:gRNumber, :name, :cpr, :gender, :nationality, :place, :dob, :dob_date,
               :idParents, :transport, :bus_stop, :class_type, :class_shift, '0', 1)
        ");
        $stmt->execute([
            ':gRNumber'    => $grNumber,
            ':name'        => $enq['student_name'],
            ':cpr'         => $enq['student_cpr']          ?? null,
            ':gender'      => $enq['student_gender']        ?? null,
            ':nationality' => $enq['student_nationality']   ?? 'India',
            ':place'       => $enq['student_place']         ?? null,
            ':dob'         => $enq['student_dob']           ?? null,
            ':dob_date'    => $enq['student_dob']           ?? null,
            ':idParents'   => $parentId,
            ':transport'   => $transport,
            ':bus_stop'    => $busStop,
            ':class_type'  => $enq['class_type']            ?? 1,
            ':class_shift' => $enq['class_shift']           ?? 0,
        ]);
        return (int) $this->db->lastInsertId();
    }

    /**
     * Enrols the student on a plan and puts them in a class for that term.
     *
     * This used to be two hand-written inserts that diverged from the rest of the app:
     * the subscription was created with NOW() and no end date, and the class row carried
     * no idStudentSubscription at all. Since the fee engine and every roster join through
     * that column, the student appeared in no class and billed forever. It now uses the
     * same Student model methods as the fee screen's "Add Subscription", so onboarding and
     * manual enrolment produce identical rows.
     *
     * @return int the new student_subscription id
     */
    private function enrol(int $studentId, int $classId, int $subscriptionId, string $startDate, string $endDate): int
    {
        $studentModel = new \App\Models\Student($this->db);

        $studentSubscriptionId = $studentModel->addSubscription($studentId, $subscriptionId, $startDate, $endDate);
        if (!$studentSubscriptionId) {
            throw new \RuntimeException('Could not create the subscription for this student.');
        }

        // The class must be linked to the subscription that pays for it.
        if (!$studentModel->assignToClass($studentId, $classId, $studentSubscriptionId, $startDate, $endDate)) {
            throw new \RuntimeException('Could not assign the student to the selected class.');
        }

        return $studentSubscriptionId;
    }

    /** Raises only the genuinely one-off joining costs. The first month bills itself. */
    private function createAdmissionFees(int $studentId, float $admissionFee, array $bookItems, int $adminId): void
    {
        $dueDate = date('Y-m-d');

        // Admission fee
        if ($admissionFee > 0) {
            $miscFeeId = $this->miscFeeModel->createOrGetFee('Admission Fee', $admissionFee);
            $this->studentMiscFeeModel->createCharge(
                $studentId, $miscFeeId, $admissionFee, $dueDate, $adminId, 'Admission charge — Admission Fee'
            );
        }

        // Book fee — create a pending "Book Sale" charge with JSON item details
        if (!empty($bookItems)) {
            $totalBookAmount    = 0.0;
            $bookDetailsForJson = [];
            foreach ($bookItems as $item) {
                $lineTotal           = (int)$item['quantity'] * (float)$item['price'];
                $totalBookAmount    += $lineTotal;
                $bookDetailsForJson[] = [
                    'name'     => $item['name'],
                    'quantity' => (int)   $item['quantity'],
                    'price'    => (float) $item['price'],
                ];
            }
            if ($totalBookAmount > 0) {
                $bookSaleFeeId = $this->miscFeeModel->createOrGetFee('Book Sale', 0.00);
                $this->studentMiscFeeModel->createCharge(
                    $studentId, $bookSaleFeeId, $totalBookAmount, $dueDate, $adminId,
                    json_encode($bookDetailsForJson)
                );
            }
        }

        // The first month is NOT raised as a separate charge.
        //
        // It used to be, as a "First Month Fee" alongside the admission and book fees,
        // and the subscription was left to start on the joining day. Billing runs by
        // whole month, so that first month then sat outside its own subscription and was
        // never billed — the charge was covering for a gap rather than representing
        // anything real. Two names for one month is how a parent ends up paying twice,
        // or not at all.
        //
        // The subscription now starts on the first of the joining month, so the month
        // bills itself. Only the genuinely one-off joining costs are raised here.
    }

    private function sendWelcomeEmail(array $parent, string $studentName, string $grNumber, float $admissionFee, float $bookFee, float $firstMonthFee): bool
    {
        $appName     = defined('APP_NAME') ? APP_NAME : 'Schoo';
        $portalUrl   = defined('APP_URL')  ? rtrim(APP_URL, '/') . '/parent/login' : '/parent/login';
        $currSymbol  = defined('APP_CURRENCY_SYMBOL') ? APP_CURRENCY_SYMBOL : 'BHD ';

        $totalFees = $admissionFee + $bookFee + $firstMonthFee;
        $feeRows   = '';

        if ($admissionFee > 0) {
            $feeRows .= "<tr><td style='padding:6px 12px;color:#6c757d'>Admission Fee</td><td style='padding:6px 12px'><strong>{$currSymbol}" . number_format($admissionFee, 3) . "</strong></td></tr>";
        }
        if ($bookFee > 0) {
            $feeRows .= "<tr><td style='padding:6px 12px;color:#6c757d'>Book / Material Fee</td><td style='padding:6px 12px'><strong>{$currSymbol}" . number_format($bookFee, 3) . "</strong></td></tr>";
        }
        if ($firstMonthFee > 0) {
            $feeRows .= "<tr><td style='padding:6px 12px;color:#6c757d'>Monthly fee for the joining month</td><td style='padding:6px 12px'><strong>{$currSymbol}" . number_format($firstMonthFee, 3) . "</strong></td></tr>";
        }
        if ($totalFees > 0) {
            $feeRows .= "<tr style='border-top:2px solid #dee2e6'><td style='padding:6px 12px'><strong>Total Due</strong></td><td style='padding:6px 12px'><strong>{$currSymbol}" . number_format($totalFees, 3) . "</strong></td></tr>";
        }

        $feeSection = $totalFees > 0 ? "
        <h3 style='color:#2A46E0;margin-top:24px'>Fees Due</h3>
        <p style='color:#495057;font-size:14px'>You can pay all or any of the following fees from your parent portal. Partial payment is accepted.</p>
        <table style='width:100%;background:#f8f9fa;border-radius:6px;padding:16px;border-collapse:collapse;margin:16px 0'>
          {$feeRows}
        </table>" : '';

        $subject = "{$appName} – Welcome! GR Number: {$grNumber}";

        $body = "
<div style='font-family:Arial,sans-serif;max-width:600px;margin:auto;border:1px solid #dee2e6;border-radius:8px;overflow:hidden'>
  <div style='background:#2A46E0;padding:24px 32px'>
    <h2 style='color:#fff;margin:0'>{$appName}</h2>
  </div>
  <div style='padding:32px'>
    <p style='font-size:16px;color:#212529'>Dear <strong>" . htmlspecialchars($parent['name']) . "</strong>,</p>
    <p style='color:#495057'>Welcome to <strong>{$appName}</strong>! We are delighted to confirm the enrolment of
       <strong>" . htmlspecialchars($studentName) . "</strong>.</p>

    <table style='width:100%;background:#f8f9fa;border-radius:6px;padding:16px;border-collapse:collapse;margin:16px 0'>
      <tr>
        <td style='padding:6px 12px;color:#6c757d;width:160px'>Student Name</td>
        <td style='padding:6px 12px'><strong>" . htmlspecialchars($studentName) . "</strong></td>
      </tr>
      <tr>
        <td style='padding:6px 12px;color:#6c757d'>GR Number</td>
        <td style='padding:6px 12px'><strong style='font-size:18px;letter-spacing:2px'>{$grNumber}</strong></td>
      </tr>
    </table>

    {$feeSection}

    <p style='color:#495057;margin-top:24px'>Please log in to the Parent Portal to view fee details and make payments:</p>
    <p style='text-align:center;margin:24px 0'>
      <a href='{$portalUrl}'
         style='background:#2A46E0;color:#fff;padding:14px 28px;border-radius:6px;text-decoration:none;font-weight:bold;display:inline-block'>
        Access Parent Portal
      </a>
    </p>
    <p style='color:#6c757d;font-size:13px'>If you do not have a password yet, use the <em>Register / Forgot Password</em>
       option on the login page to set one up using your registered email address.</p>

    <hr style='border:none;border-top:1px solid #dee2e6;margin:24px 0'>
    <p style='color:#6c757d;font-size:12px'>If you have questions, please contact us directly. This email was sent from
       {$appName}. Please do not reply to this email.</p>
  </div>
</div>";

        return $this->emailService->sendEmail($parent['email'], $subject, $body);
    }
}
