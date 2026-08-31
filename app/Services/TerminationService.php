<?php
namespace App\Services;

use PDO;
use App\Models\TerminationModel;
use App\Models\Student;

class TerminationService
{
    private PDO $db;
    private TerminationModel $model;
    private EmailService $email;

    public function __construct(PDO $db)
    {
        $this->db    = $db;
        $this->model = new TerminationModel($db);
        $this->email = new EmailService();
    }

    /**
     * Returns the last day of the month for the given date string.
     * e.g. "2026-04-15" → "2026-04-30"
     */
    public function calculateEffectiveEndDate(string $date): string
    {
        return date('Y-m-t', strtotime($date));
    }

    /**
     * The endDates a termination is about to overwrite.
     *
     * Terminating rewrites student_subscription.endDate and student_class.endDate in
     * place. Without this snapshot the previous values are gone for good and the action
     * cannot be undone, which is exactly what happened to the 40 terminations approved
     * before this existed.
     *
     * Captured with the same WHERE clause the update uses, so it records precisely the
     * rows that are about to change — no more, no less.
     *
     * @return array{subscriptions:array<string,?string>,classes:array<string,?string>}
     */
    private function captureRestorePoint(int $studentId, string $effectiveEnd): array
    {
        // student_subscription has a surrogate key; student_class is keyed on
        // (idStudent, idClasses, year), so its rows are identified by "class:year".
        $subs = $this->db->prepare("
            SELECT idStudentSubscription AS id, endDate
              FROM student_subscription
             WHERE idStudent = :sid AND (endDate IS NULL OR endDate > :end)
        ");
        $subs->execute([':sid' => $studentId, ':end' => $effectiveEnd]);

        $classes = $this->db->prepare("
            SELECT CONCAT(idClasses, ':', year) AS id, endDate
              FROM student_class
             WHERE idStudent = :sid AND (endDate IS NULL OR endDate > :end)
        ");
        $classes->execute([':sid' => $studentId, ':end' => $effectiveEnd]);

        $collect = static function (\PDOStatement $stmt): array {
            $out = [];
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $out[(string)$r['id']] = $r['endDate'];   // NULL means "was open-ended"
            }

            return $out;
        };

        return [
            'subscriptions' => $collect($subs),
            'classes'       => $collect($classes),
        ];
    }

    /**
     * Parent submits a termination request.
     * Min date = today, any future date allowed.
     *
     * @return array ['success' => bool, 'message' => string, 'request_id' => int|null]
     */
    public function submitParentRequest(
        int    $studentId,
        string $requestedDate,
        ?string $reason,
        string $parentEmail,
        string $parentName,
        string $studentName
    ): array {
        // Must not already have an active (pending/approved) request
        $existing = $this->model->getActiveRequestForStudent($studentId);
        if ($existing) {
            $label = $existing['status'] === 'approved' ? 'already been terminated' : 'a pending termination request';
            return ['success' => false, 'message' => "This student already has {$label}.", 'request_id' => null];
        }

        // Date must be >= today
        if (strtotime($requestedDate) < strtotime(date('Y-m-d'))) {
            return ['success' => false, 'message' => 'Termination date cannot be in the past.', 'request_id' => null];
        }

        $effectiveEnd = $this->calculateEffectiveEndDate($requestedDate);

        $id = $this->model->create([
            'idStudent'          => $studentId,
            'requested_by'       => 'parent',
            'requested_date'     => $requestedDate,
            'effective_end_date' => $effectiveEnd,
            'reason'             => $reason,
            'status'             => 'pending',
        ]);

        // Send acknowledgment email to parent
        $this->email->sendTerminationRequestAcknowledgment(
            $parentEmail,
            $parentName,
            $studentName,
            $requestedDate,
            $effectiveEnd
        );
        $this->model->markNotified($id);

        return ['success' => true, 'message' => 'Your termination request has been submitted and is under review.', 'request_id' => $id];
    }

    /**
     * Admin approves a pending termination request.
     * Optionally override the effective date and add an admin comment.
     *
     * @return array ['success' => bool, 'message' => string]
     */
    public function approveRequest(
        int     $requestId,
        int     $adminId,
        ?string $newEffectiveDate = null,
        ?string $adminComment     = null
    ): array {
        $request = $this->model->findById($requestId);
        if (!$request || $request['status'] !== 'pending') {
            return ['success' => false, 'message' => 'Request not found or already processed.'];
        }

        $studentId   = (int) $request['idStudent'];

        // Admin may override the effective date; recalculate to last-of-month if provided
        $effectiveEnd = ($newEffectiveDate !== null && $newEffectiveDate !== '')
            ? $this->calculateEffectiveEndDate($newEffectiveDate)
            : $request['effective_end_date'];

        $this->db->beginTransaction();
        try {
            // Snapshot what is about to be overwritten, so this can be undone later.
            $restorePoint = $this->captureRestorePoint($studentId, $effectiveEnd);

            // Close all subscriptions whose endDate is after the effective date
            // (flag condition intentionally omitted: flag=0 subscriptions must also be updated)
            $this->db->prepare("
                UPDATE student_subscription
                SET endDate = :end, update_date = NOW()
                WHERE idStudent = :sid
                  AND (endDate IS NULL OR endDate > :end2)
            ")->execute([':end' => $effectiveEnd, ':sid' => $studentId, ':end2' => $effectiveEnd]);

            // Close all active class enrollments
            $this->db->prepare("
                UPDATE student_class
                SET endDate = :end, update_date = NOW()
                WHERE idStudent = :sid
                  AND (endDate IS NULL OR endDate > :end2)
            ")->execute([':end' => $effectiveEnd, ':sid' => $studentId, ':end2' => $effectiveEnd]);

            $this->model->approve($requestId, $adminId, false, $effectiveEnd, $adminComment ?? '');

            $this->db->prepare("UPDATE termination_request SET restore_point = :rp WHERE id = :id")
                 ->execute([':rp' => json_encode($restorePoint), ':id' => $requestId]);
            $this->db->commit();
        } catch (\Exception $e) {
            $this->db->rollBack();
            error_log("TerminationService::approveRequest error: " . $e->getMessage());
            return ['success' => false, 'message' => 'A database error occurred. Please try again.'];
        }

        // Build payment portal link
        $portalLink = (defined('APP_URL') ? rtrim(APP_URL, '/') : '') . '/parent/login';

        // Calculate remaining pending fees for the notification
        $pendingFeesSummary = $this->getPendingFeesSummary($studentId);

        // Send success email to parent
        $this->email->sendTerminationApproved(
            $request['parent_email'],
            $request['parent_name'],
            $request['student_name'],
            $effectiveEnd,
            $pendingFeesSummary,
            $portalLink,
            $adminComment
        );
        $this->model->markNotified($requestId);

        return ['success' => true, 'message' => "Termination approved. {$request['student_name']} will be deactivated from {$effectiveEnd}."];
    }

    /**
     * What a reversal would put back, without changing anything.
     *
     * @return array{
     *   ok:bool, reason:?string, request:?array, exact:bool,
     *   subscriptions:array, classes:array
     * }
     */
    public function planReversal(int $requestId): array
    {
        $request = $this->model->findById($requestId);

        if (!$request) {
            return ['ok' => false, 'reason' => 'That termination record does not exist.',
                    'request' => null, 'exact' => false, 'subscriptions' => [], 'classes' => []];
        }
        if ($request['status'] !== 'approved') {
            return ['ok' => false, 'reason' => 'Only an approved termination can be reversed; this one is '
                    . $request['status'] . '.', 'request' => $request, 'exact' => false,
                    'subscriptions' => [], 'classes' => []];
        }

        $studentId = (int)$request['idStudent'];
        $effective = $request['effective_end_date'];
        $snapshot  = $request['restore_point'] ? json_decode($request['restore_point'], true) : null;

        // Rows this termination closed: those now ending exactly on the effective date.
        $subs = $this->db->prepare("
            SELECT idStudentSubscription AS id, endDate, commencingDate
              FROM student_subscription WHERE idStudent = :sid AND DATE(endDate) = :end
        ");
        $subs->execute([':sid' => $studentId, ':end' => $effective]);

        $classes = $this->db->prepare("
            SELECT CONCAT(idClasses, ':', year) AS id, idClasses, year, endDate
              FROM student_class WHERE idStudent = :sid AND DATE(endDate) = :end
        ");
        $classes->execute([':sid' => $studentId, ':end' => $effective]);

        return [
            'ok'            => true,
            'reason'        => null,
            'request'       => $request,
            // Exact means the original dates were captured and will be restored verbatim.
            // Without a snapshot the admin has to say what to restore them to.
            'exact'         => is_array($snapshot),
            'snapshot'      => $snapshot,
            'subscriptions' => $subs->fetchAll(PDO::FETCH_ASSOC),
            'classes'       => $classes->fetchAll(PDO::FETCH_ASSOC),
        ];
    }

    /**
     * Undoes an approved termination.
     *
     * Deliberately silent: no email, no SMS, nothing to the parent. A reversal corrects
     * the centre's own mistake, and telling a family their child was terminated and then
     * un-terminated causes alarm over something that should never have happened. The
     * approval notice they already received is the only message about this episode.
     *
     * Nothing is deleted. The request stays on file as 'reversed', with who did it and
     * why, so the history still shows the termination happened.
     *
     * @param string|null $restoreTo Y-m-d to restore end dates to, or null for open-ended.
     *                               Ignored when an exact snapshot exists.
     * @return array{success:bool,message:string,restored:int}
     */
    public function reverseTermination(
        int     $requestId,
        int     $adminId,
        string  $reason,
        ?string $restoreTo = null
    ): array {
        $plan = $this->planReversal($requestId);

        if (!$plan['ok']) {
            return ['success' => false, 'message' => $plan['reason'], 'restored' => 0];
        }
        if (trim($reason) === '') {
            return ['success' => false, 'message' => 'A reason is required to reverse a termination.', 'restored' => 0];
        }

        $request   = $plan['request'];
        $studentId = (int)$request['idStudent'];
        $effective = $request['effective_end_date'];
        $snapshot  = $plan['snapshot'] ?? null;
        $restored  = 0;

        $this->db->beginTransaction();
        try {
            if (is_array($snapshot)) {
                // Exact restore: every row goes back to the date it actually had.
                foreach (($snapshot['subscriptions'] ?? []) as $id => $endDate) {
                    $stmt = $this->db->prepare("
                        UPDATE student_subscription SET endDate = :end, update_date = NOW()
                         WHERE idStudentSubscription = :id AND idStudent = :sid
                    ");
                    $stmt->execute([':end' => $endDate, ':id' => (int)$id, ':sid' => $studentId]);
                    $restored += $stmt->rowCount();
                }

                foreach (($snapshot['classes'] ?? []) as $key => $endDate) {
                    [$classId, $year] = array_pad(explode(':', (string)$key), 2, null);
                    $stmt = $this->db->prepare("
                        UPDATE student_class SET endDate = :end, update_date = NOW()
                         WHERE idStudent = :sid AND idClasses = :cid AND year = :yr
                    ");
                    $stmt->execute([':end' => $endDate, ':sid' => $studentId, ':cid' => (int)$classId, ':yr' => $year]);
                    $restored += $stmt->rowCount();
                }
            } else {
                // No snapshot — this termination predates the restore point. Only the rows
                // it closed are touched, and they go to the date the admin supplied.
                $stmt = $this->db->prepare("
                    UPDATE student_subscription SET endDate = :end, update_date = NOW()
                     WHERE idStudent = :sid AND DATE(endDate) = :eff
                ");
                $stmt->execute([':end' => $restoreTo, ':sid' => $studentId, ':eff' => $effective]);
                $restored += $stmt->rowCount();

                $stmt = $this->db->prepare("
                    UPDATE student_class SET endDate = :end, update_date = NOW()
                     WHERE idStudent = :sid AND DATE(endDate) = :eff
                ");
                $stmt->execute([':end' => $restoreTo, ':sid' => $studentId, ':eff' => $effective]);
                $restored += $stmt->rowCount();
            }

            $stmt = $this->db->prepare("
                UPDATE termination_request
                   SET status = 'reversed', reversed_at = NOW(), reversed_by = :by,
                       reversal_reason = :reason, updated_at = NOW()
                 WHERE id = :id AND status = 'approved'
            ");
            $stmt->execute([':by' => $adminId ?: null, ':reason' => mb_substr($reason, 0, 255), ':id' => $requestId]);

            if ($stmt->rowCount() === 0) {
                throw new \RuntimeException('The termination was already processed by someone else.');
            }

            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            error_log('TerminationService::reverseTermination error: ' . $e->getMessage());

            return ['success' => false, 'message' => 'Nothing was changed: ' . $e->getMessage(), 'restored' => 0];
        }

        // No notification of any kind. See the note on this method.
        return [
            'success'  => true,
            'restored' => $restored,
            'message'  => sprintf(
                'Termination reversed. %d enrolment record(s) were restored%s. No message was sent to the parent.',
                $restored,
                is_array($snapshot) ? ' to their original dates' : ' to ' . ($restoreTo ?? 'open-ended')
            ),
        ];
    }

    /**
     * Admin rejects a pending request.
     *
     * @return array ['success' => bool, 'message' => string]
     */
    public function rejectRequest(int $requestId, int $adminId, string $rejectionReason): array
    {
        $request = $this->model->findById($requestId);
        if (!$request || $request['status'] !== 'pending') {
            return ['success' => false, 'message' => 'Request not found or already processed.'];
        }

        $this->model->reject($requestId, $adminId, $rejectionReason);

        // Send rejection email to parent
        $this->email->sendTerminationRejected(
            $request['parent_email'],
            $request['parent_name'],
            $request['student_name'],
            $rejectionReason
        );

        return ['success' => true, 'message' => "Termination request for {$request['student_name']} has been rejected."];
    }

    /**
     * Admin directly terminates a student (bypasses request flow, immediately applies).
     * Supports past and future dates.
     *
     * @return array ['success' => bool, 'message' => string, 'overpayment_flagged' => bool]
     */
    public function adminTerminate(
        int    $studentId,
        string $terminationDate,
        ?string $reason,
        int    $adminId,
        string $parentEmail,
        string $parentName,
        string $studentName
    ): array {
        // Must not already have an active request
        $existing = $this->model->getActiveRequestForStudent($studentId);
        if ($existing) {
            $label = $existing['status'] === 'approved' ? 'already been terminated' : 'a pending termination request';
            return ['success' => false, 'message' => "This student has {$label}.", 'overpayment_flagged' => false];
        }

        $effectiveEnd      = $this->calculateEffectiveEndDate($terminationDate);
        $overpaymentFlagged = $this->hasPaymentsAfterDate($studentId, $effectiveEnd);

        $this->db->beginTransaction();
        try {
            // Snapshot what is about to be overwritten, so this can be undone later.
            $restorePoint = $this->captureRestorePoint($studentId, $effectiveEnd);

            // Close all subscriptions whose endDate is after the effective date
            // (flag condition intentionally omitted: flag=0 subscriptions must also be updated)
            $this->db->prepare("
                UPDATE student_subscription
                SET endDate = :end, update_date = NOW()
                WHERE idStudent = :sid
                  AND (endDate IS NULL OR endDate > :end2)
            ")->execute([':end' => $effectiveEnd, ':sid' => $studentId, ':end2' => $effectiveEnd]);

            // Close all active class enrollments
            $this->db->prepare("
                UPDATE student_class
                SET endDate = :end, update_date = NOW()
                WHERE idStudent = :sid
                  AND (endDate IS NULL OR endDate > :end2)
            ")->execute([':end' => $effectiveEnd, ':sid' => $studentId, ':end2' => $effectiveEnd]);

            // Create an approved request record directly (audit trail)
            $id = $this->model->create([
                'idStudent'          => $studentId,
                'requested_by'       => 'admin',
                'requested_date'     => $terminationDate,
                'effective_end_date' => $effectiveEnd,
                'reason'             => $reason,
                'status'             => 'pending', // temporarily; approve below
            ]);
            $this->model->approve($id, $adminId, $overpaymentFlagged);

            $this->db->prepare("UPDATE termination_request SET restore_point = :rp WHERE id = :id")
                 ->execute([':rp' => json_encode($restorePoint), ':id' => $id]);

            $this->db->commit();
        } catch (\Exception $e) {
            $this->db->rollBack();
            error_log("TerminationService::adminTerminate error: " . $e->getMessage());
            return ['success' => false, 'message' => 'A database error occurred. Please try again.', 'overpayment_flagged' => false];
        }

        // Nothing is e-mailed here. The notice is drafted and left for an admin to read,
        // edit and send from /admin/terminations/{id}/notice — so a mistimed or
        // mis-worded termination can be corrected before the parent ever hears about it.
        $portalLink         = (defined('APP_URL') ? rtrim(APP_URL, '/') : '') . '/parent/login';
        $pendingFeesSummary = $this->getPendingFeesSummary($studentId);

        $draft = \App\Services\EmailService::buildTerminationNoticeByAdmin(
            $parentName,
            $studentName,
            $effectiveEnd,
            $pendingFeesSummary,
            $portalLink
        );

        // A failure to draft must not undo a termination that already committed, so this
        // is deliberately outside the transaction and swallowed. The notice page will
        // rebuild the draft on demand if the row is missing.
        try {
            (new \App\Models\TerminationNotice($this->db))->createDraft(
                $id, $studentId, $parentEmail, $parentName,
                $draft['subject'], $draft['body'], $draft['message']
            );
        } catch (\Throwable $e) {
            error_log('TerminationService::adminTerminate could not draft notice: ' . $e->getMessage());
        }

        return [
            'success'             => true,
            'message'             => "Student {$studentName} has been terminated effective {$effectiveEnd}. No e-mail has been sent yet.",
            'overpayment_flagged' => $overpaymentFlagged,
            'termination_id'      => $id,
        ];
    }

    /**
     * Check if any payments on record post-date the effective termination end date.
     */
    private function hasPaymentsAfterDate(int $studentId, string $effectiveEnd): bool
    {
        $endYear  = (int) date('Y', strtotime($effectiveEnd));
        $endMonth = (int) date('n', strtotime($effectiveEnd));

        $stmt = $this->db->prepare("
            SELECT COUNT(*) FROM payment p
            JOIN student_subscription ss ON p.idStudentSubscription = ss.idStudentSubscription
            WHERE ss.idStudent = :sid
              AND p.flag = 1
              AND (p.year > :yr OR (p.year = :yr2 AND p.month > :mo))
        ");
        $stmt->execute([':sid' => $studentId, ':yr' => $endYear, ':yr2' => $endYear, ':mo' => $endMonth]);
        return (int) $stmt->fetchColumn() > 0;
    }

    /**
     * Build a short plain-text summary of outstanding pending fees for emails.
     */
    private function getPendingFeesSummary(int $studentId): string
    {
        $studentModel = new Student($this->db);
        $fees = $studentModel->getStudentPendingFees($studentId, false);
        if (empty($fees)) {
            return 'No outstanding fees at this time.';
        }
        $total = array_sum(array_column($fees, 'fee_amount'));
        $count = count($fees);
        $currency = defined('APP_CURRENCY_SYMBOL') ? APP_CURRENCY_SYMBOL : 'BD ';
        return "{$count} outstanding item(s) totalling {$currency}" . number_format($total, 2) . ".";
    }
}
