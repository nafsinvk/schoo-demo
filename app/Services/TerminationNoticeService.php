<?php

namespace App\Services;

use App\Core\EmailHtml;
use App\Models\TerminationNotice;
use PDO;

/**
 * Drafting, editing and sending the parent's termination e-mail.
 *
 * Terminating a student and telling the parent about it are two separate decisions here.
 * The termination is applied immediately and silently; the notice sits as a draft until
 * an admin has read it and pressed send. Nothing in this class writes to the termination
 * itself, so a notice can be edited, sent, skipped or left alone without any risk to the
 * enrolment record.
 */
class TerminationNoticeService
{
    private PDO $db;
    private TerminationNotice $notices;
    private EmailService $email;

    public function __construct(PDO $db)
    {
        $this->db      = $db;
        $this->notices = new TerminationNotice($db);
        $this->email   = new EmailService();
    }

    public function model(): TerminationNotice
    {
        return $this->notices;
    }

    /**
     * The notice for a termination, drafting one if it is missing.
     *
     * Terminations approved before this feature existed have no notice row, and a draft
     * that failed to save leaves none either. Rather than showing an empty screen, the
     * draft is built from the same template the send path uses.
     *
     * @return array|null null when the termination itself cannot be found.
     */
    public function forTermination(int $terminationId): ?array
    {
        $existing = $this->notices->findByTermination($terminationId);

        if ($existing && trim((string)($existing['message_html'] ?? '')) !== '') {
            return $existing;
        }

        // The row exists but holds no separate message: either it predates the rich-text
        // editor, or it was drafted before message_html was carried through. Backfill it
        // from the template rather than letting the editor fall back to the whole e-mail —
        // editing that would wrap the branded shell inside itself on the next save.
        if ($existing) {
            $context = $this->context($terminationId);
            if ($context && $existing['status'] !== TerminationNotice::SENT) {
                $message = EmailService::defaultTerminationMessage(
                    $context['parent_name'],
                    $context['student_name'],
                    $context['effective_end_date']
                );
                $this->notices->saveEdit(
                    $terminationId,
                    (string)$existing['subject'],
                    EmailService::wrapTerminationNotice($message, $context['pending_summary'], $context['portal_link']),
                    null,
                    $message
                );

                return $this->notices->findByTermination($terminationId);
            }

            return $existing;
        }

        $context = $this->context($terminationId);
        if (!$context) {
            return null;
        }

        $draft = EmailService::buildTerminationNoticeByAdmin(
            $context['parent_name'],
            $context['student_name'],
            $context['effective_end_date'],
            $context['pending_summary'],
            $context['portal_link']
        );

        $this->notices->createDraft(
            $terminationId,
            (int)$context['idStudent'],
            $context['parent_email'],
            $context['parent_name'],
            $draft['subject'],
            $draft['body'],
            $draft['message']
        );

        return $this->notices->findByTermination($terminationId);
    }

    /**
     * Takes the admin's rich text, cleans it, and rebuilds the e-mail around it.
     *
     * The message is sanitised rather than trusted: it is typed in a contenteditable
     * box, so it can carry whatever the browser or a paste from Word produced, and it
     * ends up in somebody else's mail client. See App\Core\EmailHtml.
     *
     * The branded shell is re-applied here rather than edited, so the dues figure and the
     * payment link cannot be lost by editing, and `body` always stays the exact HTML that
     * will be sent.
     *
     * @return array{message:string,body:string}|null null when the termination is gone.
     */
    public function composeFromMessage(int $terminationId, string $messageHtml): ?array
    {
        $context = $this->context($terminationId);
        if (!$context) {
            return null;
        }

        $clean = EmailHtml::sanitize($messageHtml);

        return [
            'message' => $clean,
            'body'    => EmailService::wrapTerminationNotice(
                $clean,
                $context['pending_summary'],
                $context['portal_link']
            ),
        ];
    }

    /**
     * Rebuilds the draft from the template, discarding any edits.
     *
     * @return bool false once the notice has been sent.
     */
    public function resetToTemplate(int $terminationId, ?int $adminId): bool
    {
        $notice = $this->notices->findByTermination($terminationId);
        if (!$notice || $notice['status'] === TerminationNotice::SENT) {
            return false;
        }

        $context = $this->context($terminationId);
        if (!$context) {
            return false;
        }

        $draft = EmailService::buildTerminationNoticeByAdmin(
            $context['parent_name'],
            $context['student_name'],
            $context['effective_end_date'],
            $context['pending_summary'],
            $context['portal_link']
        );

        return $this->notices->saveEdit(
            $terminationId, $draft['subject'], $draft['body'], $adminId, $draft['message']
        );
    }

    /**
     * Saves the admin's wording without sending anything.
     *
     * @return bool false once the notice has been sent.
     */
    public function saveMessage(int $terminationId, string $subject, string $messageHtml, ?int $adminId): bool
    {
        $composed = $this->composeFromMessage($terminationId, $messageHtml);
        if (!$composed) {
            return false;
        }

        return $this->notices->saveEdit(
            $terminationId, $subject, $composed['body'], $adminId, $composed['message']
        );
    }

    /**
     * Saves the admin's wording, then sends it.
     *
     * The edit is persisted before the send is attempted on purpose: if the mail server
     * refuses the message, the admin's rewrite is still on file and they can retry
     * without typing it again.
     *
     * @return array{success:bool,message:string}
     */
    public function send(int $terminationId, string $subject, string $messageHtml, ?int $adminId): array
    {
        $notice = $this->notices->findByTermination($terminationId);
        if (!$notice) {
            return ['success' => false, 'message' => 'There is no notice for this termination.'];
        }
        if ($notice['status'] === TerminationNotice::SENT) {
            return ['success' => false, 'message' => 'This notice has already been sent.'];
        }

        $subject  = trim($subject);
        $composed = $this->composeFromMessage($terminationId, $messageHtml);

        if ($composed === null) {
            return ['success' => false, 'message' => 'That termination could not be found.'];
        }
        // Checked on the cleaned text: markup alone is not a message, and an admin who
        // deleted everything should be told rather than sending an empty e-mail.
        if ($subject === '' || EmailHtml::toText($composed['message']) === '') {
            return ['success' => false, 'message' => 'The subject and the message cannot be empty.'];
        }

        $body = $composed['body'];
        $this->notices->saveEdit($terminationId, $subject, $body, $adminId, $composed['message']);

        $to = trim((string)$notice['recipient_email']);
        if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
            $this->notices->markFailed($terminationId, 'No usable e-mail address on file for this parent.');
            return ['success' => false, 'message' => 'No usable e-mail address is on file for this parent. Nothing was sent.'];
        }

        try {
            $ok = $this->email->sendEmail($to, $subject, $body);
        } catch (\Throwable $e) {
            $ok = false;
            error_log('TerminationNoticeService::send failed: ' . $e->getMessage());
        }

        if (!$ok) {
            $this->notices->markFailed($terminationId, 'The mail server rejected the message.');
            return ['success' => false, 'message' => 'The e-mail could not be sent. Your wording has been saved — you can try again.'];
        }

        $this->notices->markSent($terminationId, $adminId);
        $this->db->prepare("UPDATE termination_request SET parent_notified = 1 WHERE id = :id")
                 ->execute([':id' => $terminationId]);

        return ['success' => true, 'message' => "Termination notice sent to {$to}."];
    }

    /**
     * Everything the template needs, read back from the termination itself rather than
     * from whatever the caller happens to hold.
     */
    private function context(int $terminationId): ?array
    {
        $stmt = $this->db->prepare("
            SELECT t.id, t.idStudent, t.effective_end_date, t.reason,
                   s.name AS student_name,
                   p.name AS parent_name, p.email AS parent_email
              FROM termination_request t
              JOIN student s  ON s.idStudent = t.idStudent
              LEFT JOIN parents p ON p.idParents = s.idParents
             WHERE t.id = :id
        ");
        $stmt->execute([':id' => $terminationId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$row) {
            return null;
        }

        $row['parent_name']     = trim((string)($row['parent_name'] ?? '')) ?: 'Parent';
        $row['parent_email']    = trim((string)($row['parent_email'] ?? ''));
        $row['student_name']    = trim((string)($row['student_name'] ?? '')) ?: 'Student';
        $row['portal_link']     = (defined('APP_URL') ? rtrim(APP_URL, '/') : '') . '/parent/login';
        $row['pending_summary'] = $this->pendingSummary((int)$row['idStudent']);

        return $row;
    }

    /**
     * The outstanding-dues line. Mirrors TerminationService::getPendingFeesSummary(),
     * which is private there and reads from the same engine every other pending surface
     * uses, so the figure quoted to the parent matches the fee page.
     */
    private function pendingSummary(int $studentId): string
    {
        try {
            $pending = (new PendingService($this->db))->getStudentPendingFees($studentId);
        } catch (\Throwable $e) {
            error_log('TerminationNoticeService::pendingSummary failed: ' . $e->getMessage());
            return 'Please contact the office for your current balance.';
        }

        $total  = 0.0;
        $months = 0;
        foreach ($pending as $row) {
            if (!empty($row['is_advance'])) {
                continue;
            }
            $total += (float)($row['fee_amount'] ?? 0);
            $months++;
        }

        if ($months === 0 || $total <= 0) {
            return 'No outstanding dues. Thank you.';
        }

        $cur = defined('APP_CURRENCY_SYMBOL') ? APP_CURRENCY_SYMBOL : '';

        return $cur . number_format($total, 3) . ' across ' . $months . ' month' . ($months === 1 ? '' : 's') . '.';
    }
}
