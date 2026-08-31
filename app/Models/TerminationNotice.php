<?php

namespace App\Models;

use PDO;

/**
 * The parent e-mail belonging to one termination.
 *
 * A row is a draft until somebody sends it. What is stored is the wording that was
 * actually used, not a template — an admin who rewrites the notice before sending
 * changes this row, so the file later shows what the parent really received.
 */
class TerminationNotice
{
    public const DRAFT   = 'draft';
    public const SENT    = 'sent';
    public const SKIPPED = 'skipped';
    public const FAILED  = 'failed';

    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    /**
     * Stores the freshly built draft.
     *
     * ON DUPLICATE KEY keeps the flow idempotent: terminating is one action, and a retry
     * after a half-failed request should not be blocked by a leftover draft. A notice
     * that has already gone out is never overwritten — see send().
     */
    public function createDraft(
        int $terminationId,
        int $studentId,
        ?string $recipientEmail,
        ?string $recipientName,
        string $subject,
        string $body,
        string $messageHtml = ''
    ): int {
        $stmt = $this->db->prepare("
            INSERT INTO termination_notice
                (termination_id, idStudent, recipient_email, recipient_name, subject, message_html, body, status)
            VALUES (:t, :s, :email, :name, :subject, :message, :body, 'draft')
            ON DUPLICATE KEY UPDATE
                recipient_email = VALUES(recipient_email),
                recipient_name  = VALUES(recipient_name),
                subject         = IF(status = 'sent', subject, VALUES(subject)),
                message_html    = IF(status = 'sent', message_html, VALUES(message_html)),
                body            = IF(status = 'sent', body,    VALUES(body)),
                status          = IF(status = 'sent', status,  'draft')
        ");
        $stmt->execute([
            ':t' => $terminationId, ':s' => $studentId,
            ':email' => $recipientEmail ?: null, ':name' => $recipientName ?: null,
            ':subject' => mb_substr($subject, 0, 255), ':message' => $messageHtml, ':body' => $body,
        ]);

        $id = (int)$this->db->lastInsertId();

        return $id ?: (int)$this->findByTermination($terminationId)['id'];
    }

    public function findByTermination(int $terminationId): ?array
    {
        $stmt = $this->db->prepare("
            SELECT n.*,
                   COALESCE(a.name, a.username) AS sent_by_name,
                   COALESCE(e.name, e.username) AS edited_by_name
              FROM termination_notice n
              LEFT JOIN rs_admins a ON a.id = n.sent_by
              LEFT JOIN rs_admins e ON e.id = n.edited_by
             WHERE n.termination_id = :t
        ");
        $stmt->execute([':t' => $terminationId]);

        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /**
     * Saves an admin's rewrite. Refuses once the notice has gone out, because editing
     * then would leave the record disagreeing with the e-mail the parent is holding.
     *
     * @return bool false if the notice was already sent.
     */
    public function saveEdit(int $terminationId, string $subject, string $body, ?int $adminId, ?string $messageHtml = null): bool
    {
        $stmt = $this->db->prepare("
            UPDATE termination_notice
               SET subject = :subject, body = :body, message_html = :message,
                   edited_at = NOW(), edited_by = :by
             WHERE termination_id = :t AND status <> 'sent'
        ");
        $stmt->execute([
            ':subject' => mb_substr($subject, 0, 255), ':body' => $body, ':message' => $messageHtml,
            ':by' => $adminId ?: null, ':t' => $terminationId,
        ]);

        return $stmt->rowCount() > 0;
    }

    /** Marks a notice delivered. */
    public function markSent(int $terminationId, ?int $adminId): void
    {
        $this->db->prepare("
            UPDATE termination_notice
               SET status = 'sent', sent_at = NOW(), sent_by = :by, send_error = NULL
             WHERE termination_id = :t
        ")->execute([':by' => $adminId ?: null, ':t' => $terminationId]);
    }

    /** Records a refusal from the mailer so the admin can retry rather than guess. */
    public function markFailed(int $terminationId, string $error): void
    {
        $this->db->prepare("
            UPDATE termination_notice
               SET status = 'failed', send_error = :err
             WHERE termination_id = :t AND status <> 'sent'
        ")->execute([':err' => mb_substr($error, 0, 255), ':t' => $terminationId]);
    }

    /** The admin decided this parent should not be e-mailed at all. */
    public function markSkipped(int $terminationId, ?int $adminId, string $reason = ''): void
    {
        $this->db->prepare("
            UPDATE termination_notice
               SET status = 'skipped', skipped_reason = :reason, sent_by = :by
             WHERE termination_id = :t AND status <> 'sent'
        ")->execute([
            ':reason' => mb_substr($reason, 0, 255) ?: null,
            ':by' => $adminId ?: null, ':t' => $terminationId,
        ]);
    }

    /**
     * Notice status for a page of terminations, keyed by termination id, so the list can
     * show which parents are still waiting to hear without a query per row.
     *
     * @param array<int,int> $terminationIds
     * @return array<int,array{status:string,sent_at:?string}>
     */
    public function statusFor(array $terminationIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $terminationIds))));
        if (!$ids) {
            return [];
        }

        $in   = implode(',', $ids);   // integers only, cast above
        $rows = $this->db->query("
            SELECT termination_id, status, sent_at
              FROM termination_notice
             WHERE termination_id IN ($in)
        ")->fetchAll(PDO::FETCH_ASSOC);

        $out = [];
        foreach ($rows as $r) {
            $out[(int)$r['termination_id']] = ['status' => $r['status'], 'sent_at' => $r['sent_at']];
        }

        return $out;
    }
}
