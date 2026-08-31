<?php

namespace App\Services;

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;
use App\Config\App; // To use APP_NAME and other constants

class EmailService
{
    public function sendEmail(string $to, string $subject, string $body, array $attachments = []): bool
    {
        $mail = new PHPMailer(true);

        try {
            // PHPMailer defaults CharSet to iso-8859-1, and nothing here ever set it, so
            // every UTF-8 character the app sent was labelled Latin-1 and arrived as
            // mojibake — an em dash reaching the parent as "â€”". This affects subjects
            // as well as bodies, and every e-mail this app sends, not just one template.
            //
            // Quoted-printable rather than the 8bit default: an SMTP server that does not
            // advertise 8BITMIME may mangle raw multi-byte bytes in transit.
            $mail->CharSet  = PHPMailer::CHARSET_UTF8;
            $mail->Encoding = PHPMailer::ENCODING_QUOTED_PRINTABLE;

            // Server settings - read from config/env
            $mail->isSMTP();
            $mail->Host       = MAIL_HOST;
            $mail->SMTPAuth   = true;
            $mail->Username   = MAIL_USERNAME;
            $mail->Password   = MAIL_PASSWORD;
            $mail->SMTPSecure = MAIL_ENCRYPTION;
            $mail->Port       = MAIL_PORT;

            // Recipients
            $mail->setFrom(MAIL_FROM_EMAIL, MAIL_FROM_NAME);
            $mail->addAddress($to);

            // Attachments
            foreach ($attachments as $attachmentPath) {
                if (file_exists($attachmentPath)) {
                    $mail->addAttachment($attachmentPath);
                } else {
                    error_log("Attachment not found: {$attachmentPath}");
                }
            }
            // Content
            $mail->isHTML(true);
            $mail->Subject = $subject;
            $mail->Body    = $body;
            $mail->AltBody = strip_tags($body); // Plain text body for non-HTML mail clients

            $mail->send();
            return true;
        } catch (Exception $e) {
            error_log(("Mail Error: Could not send email to {$to}. Mailer Error: {$mail->ErrorInfo} Details "));
            return false;
        }
    }

    /**
     * Send a welcome email to a newly created admin with their temporary credentials.
     */
    public function sendAdminWelcomeEmail(
        string $to,
        string $name,
        string $username,
        string $tempPassword
    ): bool {
        $appName  = defined('APP_NAME') ? APP_NAME : 'Admin Portal';
        $loginUrl = defined('APP_URL')  ? rtrim(APP_URL, '/') . '/admin/login' : '/admin/login';

        $subject = "{$appName} – Your Admin Account Has Been Created";

        $body = "
<div style='font-family:Arial,sans-serif;max-width:560px;margin:auto;border:1px solid #dee2e6;border-radius:8px;overflow:hidden'>
  <div style='background:#003d37;padding:24px 32px'>
    <h2 style='color:#fff;margin:0'>{$appName}</h2>
  </div>
  <div style='padding:32px'>
    <p style='font-size:16px;color:#212529'>Hello <strong>" . htmlspecialchars($name) . "</strong>,</p>
    <p style='color:#495057'>An admin account has been created for you on <strong>{$appName}</strong>.
       Below are your temporary login credentials:</p>
    <table style='width:100%;background:#f8f9fa;border-radius:6px;padding:16px;border-collapse:collapse;margin:16px 0'>
      <tr><td style='padding:6px 12px;color:#6c757d;width:140px'>Login URL</td>
          <td style='padding:6px 12px'><a href='{$loginUrl}'>{$loginUrl}</a></td></tr>
      <tr><td style='padding:6px 12px;color:#6c757d'>Username</td>
          <td style='padding:6px 12px'><strong>" . htmlspecialchars($username) . "</strong></td></tr>
      <tr><td style='padding:6px 12px;color:#6c757d'>Temporary Password</td>
          <td style='padding:6px 12px'><strong style='font-size:18px;letter-spacing:2px'>" . htmlspecialchars($tempPassword) . "</strong></td></tr>
    </table>
    <div style='background:#fff3cd;border:1px solid #ffc107;border-radius:6px;padding:12px 16px;margin-bottom:16px'>
      <strong style='color:#856404'>&#9888; You will be asked to change your password on first login.</strong><br>
      <span style='color:#856404;font-size:13px'>Please keep this email confidential and delete it after logging in.</span>
    </div>
    <p style='color:#6c757d;font-size:13px'>If you did not expect this email, please contact your system administrator immediately.</p>
  </div>
  <div style='background:#f1f3f5;padding:16px 32px;text-align:center;color:#adb5bd;font-size:12px'>
    &copy; " . date('Y') . " {$appName}. This is an automated message, please do not reply.
  </div>
</div>";

        return $this->sendEmail($to, $subject, $body);
    }

    /**
     * Welcome a newly provisioned staff (teacher) login.
     *
     * Deliberately does NOT carry a password. The teacher portal has no forced
     * change-password step, so a temporary password mailed in clear text would simply stay
     * valid in an inbox; instead this carries a one-time link that lets them choose their
     * own. The link is a normal password-reset token, so "Forgot password" on the teacher
     * login page is the fallback once it expires.
     */
    public function sendStaffWelcomeEmail(
        string $to,
        string $name,
        string $username,
        string $setPasswordLink,
        string $linkLifetime = '2 hours 30 minutes'
    ): bool {
        $appName  = defined('APP_NAME') ? APP_NAME : 'Teacher Portal';
        $loginUrl = defined('APP_URL')  ? rtrim(APP_URL, '/') . '/teacher/login' : '/teacher/login';

        $subject = "{$appName} \xe2\x80\x93 Your Teacher Portal Account";

        $body = "
<div style='font-family:Arial,sans-serif;max-width:560px;margin:auto;border:1px solid #dee2e6;border-radius:8px;overflow:hidden'>
  <div style='background:#003d37;padding:24px 32px'>
    <h2 style='color:#fff;margin:0'>{$appName}</h2>
  </div>
  <div style='padding:32px'>
    <p style='font-size:16px;color:#212529'>Hello <strong>" . htmlspecialchars($name) . "</strong>,</p>
    <p style='color:#495057'>An account has been created for you on the <strong>{$appName}</strong> teacher portal.
       Choose your password using the button below to get started.</p>
    <p style='text-align:center;margin:28px 0'>
      <a href='{$setPasswordLink}'
         style='background:#003d37;color:#fff;text-decoration:none;padding:14px 32px;border-radius:6px;font-size:16px;display:inline-block'>
        Set your password
      </a>
    </p>
    <table style='width:100%;background:#f8f9fa;border-radius:6px;border-collapse:collapse;margin:16px 0'>
      <tr><td style='padding:10px 12px;color:#6c757d;width:140px'>Login page</td>
          <td style='padding:10px 12px'><a href='{$loginUrl}'>{$loginUrl}</a></td></tr>
      <tr><td style='padding:10px 12px;color:#6c757d'>Your username</td>
          <td style='padding:10px 12px'><strong>" . htmlspecialchars($username) . "</strong></td></tr>
    </table>
    <div style='background:#fff3cd;border:1px solid #ffc107;border-radius:6px;padding:12px 16px;margin-bottom:16px'>
      <span style='color:#856404;font-size:13px'>This link expires in {$linkLifetime}. If it has expired, open the
      login page and use <strong>Forgot password</strong> to request a new one.</span>
    </div>
    <p style='color:#6c757d;font-size:13px;word-break:break-all'>If the button does not work, copy this link into your browser:<br>{$setPasswordLink}</p>
    <p style='color:#6c757d;font-size:13px'>If you were not expecting this email, please contact the administration.</p>
  </div>
  <div style='background:#f1f3f5;padding:16px 32px;text-align:center;color:#adb5bd;font-size:12px'>
    &copy; " . date('Y') . " {$appName}. This is an automated message, please do not reply.
  </div>
</div>";

        return $this->sendEmail($to, $subject, $body);
    }

    /**
     * Notify an admin that their account has been enabled or disabled.
     */
    public function sendAdminStatusEmail(string $to, string $name, bool $isEnabled): bool
    {
        $appName = defined('APP_NAME') ? APP_NAME : 'Admin Portal';
        $action  = $isEnabled ? 'Re-enabled' : 'Disabled';
        $colour  = $isEnabled ? '#198754' : '#dc3545';
        $message = $isEnabled
            ? 'Your admin account has been <strong>re-enabled</strong>. You can now log in.'
            : 'Your admin account has been <strong>disabled</strong>. You will not be able to log in until it is re-enabled by a super-admin. If you believe this is an error, please contact your system administrator.';

        $subject = "{$appName} – Admin Account {$action}";

        $body = "
<div style='font-family:Arial,sans-serif;max-width:560px;margin:auto;border:1px solid #dee2e6;border-radius:8px;overflow:hidden'>
  <div style='background:#003d37;padding:24px 32px'>
    <h2 style='color:#fff;margin:0'>{$appName}</h2>
  </div>
  <div style='padding:32px'>
    <p style='font-size:16px;color:#212529'>Hello <strong>" . htmlspecialchars($name) . "</strong>,</p>
    <div style='border-left:4px solid {$colour};padding:12px 16px;background:#f8f9fa;margin:16px 0;border-radius:0 6px 6px 0'>
      <p style='margin:0;color:#212529'>{$message}</p>
    </div>
    <p style='color:#6c757d;font-size:13px'>This is an automated security notification from {$appName}.</p>
  </div>
  <div style='background:#f1f3f5;padding:16px 32px;text-align:center;color:#adb5bd;font-size:12px'>
    &copy; " . date('Y') . " {$appName}. Do not reply to this email.
  </div>
</div>";

        return $this->sendEmail($to, $subject, $body);
    }

    /**
     * Notify an admin that their super-admin privilege has been granted or revoked.
     * Lists the features that are unlocked (or lost) and confirms login details are unchanged.
     */
    public function sendSuperAdminStatusEmail(
        string $to,
        string $name,
        string $username,
        bool   $isGranted
    ): bool {
        $appName  = defined('APP_NAME') ? APP_NAME : 'Admin Portal';
        $loginUrl = defined('APP_URL')  ? rtrim(APP_URL, '/') . '/admin/login' : '/admin/login';

        $headerBg    = $isGranted ? '#003d37'  : '#6c757d';
        $accentColor = $isGranted ? '#198754'  : '#dc3545';
        $action      = $isGranted ? 'Granted'  : 'Revoked';
        $subject     = "{$appName} \u2013 Super-Admin Privilege {$action}";

        if ($isGranted) {
            $headline = '&#127381; You have been granted Super-Admin access';
            $intro    = 'Your account has been upgraded to <strong>Super-Admin</strong> on <strong>' . htmlspecialchars($appName) . '</strong>. '
                      . 'You now have access to the following additional features:';
            $features = [
                '&#128737; <strong>Admin User Management</strong> &mdash; create new admin accounts, enable or disable admin/teacher portal access for any user, and promote teachers to admin.',
                '&#128274; <strong>Super-Admin Privilege Control</strong> &mdash; grant or revoke super-admin status for other admin users.',
                '&#128203; <strong>Activity Log</strong> &mdash; view a full searchable audit trail of all admin and teacher logins, logouts, and management actions.',
                '&#128274; All existing admin permissions are retained.',
            ];
            $note = 'Your login details have <strong>not changed</strong>. Use your existing username and password to log&nbsp;in.';
            $noteColor = '#0f5132';
            $noteBg    = '#d1e7dd';
            $noteBorder= '#a3cfbb';
        } else {
            $headline = 'Super-Admin Access Has Been Revoked';
            $intro    = 'Your <strong>Super-Admin</strong> privilege on <strong>' . htmlspecialchars($appName) . '</strong> has been removed. '
                      . 'The following features are no longer available to you:';
            $features = [
                '&#128737; Admin User Management (create, enable/disable admin and teacher accounts)',
                '&#128274; Super-Admin Privilege Control',
                '&#128203; Activity Log',
            ];
            $note = 'Your login details have <strong>not changed</strong>. You can still log in with your existing username and password and use all standard admin features.';
            $noteColor = '#664d03';
            $noteBg    = '#fff3cd';
            $noteBorder= '#ffc107';
        }

        $featuresHtml = '';
        foreach ($features as $f) {
            $featuresHtml .= "<li style='margin-bottom:8px'>{$f}</li>";
        }

        $body = "
<div style='font-family:Arial,sans-serif;max-width:600px;margin:auto;border:1px solid #dee2e6;border-radius:8px;overflow:hidden'>
  <div style='background:{$headerBg};padding:24px 32px'>
    <h2 style='color:#fff;margin:0'>{$appName}</h2>
  </div>
  <div style='padding:32px'>
    <p style='font-size:18px;font-weight:bold;color:#212529;margin-top:0'>{$headline}</p>
    <p style='color:#212529'>Hello <strong>" . htmlspecialchars($name) . "</strong>,</p>
    <p style='color:#495057'>{$intro}</p>

    <ul style='color:#212529;line-height:1.7;padding-left:20px'>
      {$featuresHtml}
    </ul>

    <div style='border:1px solid {$noteBorder};background:{$noteBg};border-radius:6px;padding:14px 18px;margin:20px 0'>
      <p style='margin:0;color:{$noteColor}'>
        &#128274; <strong>No password reset required.</strong> {$note}<br>
        <span style='font-size:13px;margin-top:6px;display:inline-block'>
          Login URL: <a href='{$loginUrl}' style='color:{$accentColor}'>{$loginUrl}</a><br>
          Username: <strong>" . htmlspecialchars($username) . "</strong>
        </span>
      </p>
    </div>

    <p style='color:#6c757d;font-size:13px'>If you have questions about this change, please contact your system administrator. This is an automated security notification — do not reply to this email.</p>
  </div>
  <div style='background:#f1f3f5;padding:16px 32px;text-align:center;color:#adb5bd;font-size:12px'>
    &copy; " . date('Y') . " {$appName}. This is an automated message, please do not reply.
  </div>
</div>";

        return $this->sendEmail($to, $subject, $body);
    }

    // ══════════════════════════════════════════════════════════════
    // TERMINATION EMAILS
    // ══════════════════════════════════════════════════════════════

    /**
     * Sent to parent when they submit a termination request (acknowledgment).
     */
    public function sendTerminationRequestAcknowledgment(
        string $to,
        string $parentName,
        string $studentName,
        string $requestedDate,
        string $effectiveEndDate
    ): bool {
        $appName  = defined('APP_NAME') ? APP_NAME : 'Student Portal';
        $subject  = "{$appName} — Termination Request Received for " . $studentName;
        $formatted = date('F j, Y', strtotime($effectiveEndDate));

        $body = "
<div style='font-family:Arial,sans-serif;max-width:560px;margin:auto;border:1px solid #dee2e6;border-radius:8px;overflow:hidden'>
  <div style='background:#003d37;padding:24px 32px'>
    <h2 style='color:#fff;margin:0'>{$appName}</h2>
  </div>
  <div style='padding:32px'>
    <p style='font-size:16px;color:#212529'>Dear <strong>" . htmlspecialchars($parentName) . "</strong>,</p>
    <p style='color:#495057'>We have received your termination request for <strong>" . htmlspecialchars($studentName) . "</strong>.</p>
    <div style='background:#fff3cd;border:1px solid #ffc107;border-radius:6px;padding:14px 18px;margin:16px 0'>
      <p style='margin:0;color:#664d03'><strong>Requested effective date:</strong> {$formatted}<br>
      <small>Fees for the month of " . date('F Y', strtotime($effectiveEndDate)) . " will still apply.</small></p>
    </div>
    <p style='color:#495057'>Your request is currently <strong>under review</strong> by the administration. You will receive a confirmation email once it has been processed.</p>
    <p style='color:#495057'>If you have any questions, please contact us directly.</p>
  </div>
  <div style='background:#f1f3f5;padding:16px 32px;text-align:center;color:#adb5bd;font-size:12px'>
    &copy; " . date('Y') . " {$appName}. This is an automated message, please do not reply.
  </div>
</div>";

        return $this->sendEmail($to, $subject, $body);
    }

    /**
     * Sent to parent when admin approves their termination request.
     */
    public function sendTerminationApproved(
        string  $to,
        string  $parentName,
        string  $studentName,
        string  $effectiveEndDate,
        string  $pendingFeesSummary,
        string  $portalLink,
        ?string $adminComment = null
    ): bool {
        $appName   = defined('APP_NAME') ? APP_NAME : 'Student Portal';
        $subject   = "{$appName} — Termination Confirmed for " . $studentName;
        $formatted = date('F j, Y', strtotime($effectiveEndDate));

        $adminNoteBlock = '';
        if (!empty($adminComment)) {
            $adminNoteBlock = "
    <div style='background:#e8f4fd;border:1px solid #bee5eb;border-radius:6px;padding:14px 18px;margin:16px 0'>
      <p style='margin:0;color:#0c5460'><strong>Note from Administration:</strong></p>
      <p style='margin:8px 0 0;color:#0c5460'>" . nl2br(htmlspecialchars($adminComment)) . "</p>
    </div>";
        }

        $body = "
<div style='font-family:Arial,sans-serif;max-width:560px;margin:auto;border:1px solid #dee2e6;border-radius:8px;overflow:hidden'>
  <div style='background:#003d37;padding:24px 32px'>
    <h2 style='color:#fff;margin:0'>{$appName}</h2>
  </div>
  <div style='padding:32px'>
    <p style='font-size:16px;color:#212529'>Dear <strong>" . htmlspecialchars($parentName) . "</strong>,</p>
    <p style='color:#495057'>We would like to sincerely thank you for your trust and support. The enrollment of <strong>" . htmlspecialchars($studentName) . "</strong> has been officially terminated effective <strong>{$formatted}</strong>.</p>
    <p style='color:#495057'>We truly appreciate the time your child spent with us and wish them all the best in their future endeavours.</p>
    {$adminNoteBlock}
    <div style='background:#f8d7da;border:1px solid #f5c2c7;border-radius:6px;padding:14px 18px;margin:16px 0'>
      <p style='margin:0;color:#842029'><strong>Outstanding Dues:</strong> {$pendingFeesSummary}</p>
      <p style='margin:8px 0 0'>Please settle any outstanding fees at your earliest convenience.</p>
    </div>
    <div style='text-align:center;margin:24px 0'>
      <a href='" . htmlspecialchars($portalLink) . "' style='background:#003d37;color:#fff;padding:12px 28px;border-radius:6px;text-decoration:none;font-weight:bold;display:inline-block'>Pay via Parent Portal</a>
    </div>
    <p style='color:#6c757d;font-size:13px'>You may also use the Quick Pay option on our website to settle dues without logging in.</p>
  </div>
  <div style='background:#f1f3f5;padding:16px 32px;text-align:center;color:#adb5bd;font-size:12px'>
    &copy; " . date('Y') . " {$appName}. This is an automated message, please do not reply.
  </div>
</div>";

        return $this->sendEmail($to, $subject, $body);
    }

    /**
     * Sent to parent when admin rejects their termination request.
     */
    public function sendTerminationRejected(
        string $to,
        string $parentName,
        string $studentName,
        string $rejectionReason
    ): bool {
        $appName = defined('APP_NAME') ? APP_NAME : 'Student Portal';
        $subject = "{$appName} — Termination Request Update for " . $studentName;

        $body = "
<div style='font-family:Arial,sans-serif;max-width:560px;margin:auto;border:1px solid #dee2e6;border-radius:8px;overflow:hidden'>
  <div style='background:#003d37;padding:24px 32px'>
    <h2 style='color:#fff;margin:0'>{$appName}</h2>
  </div>
  <div style='padding:32px'>
    <p style='font-size:16px;color:#212529'>Dear <strong>" . htmlspecialchars($parentName) . "</strong>,</p>
    <p style='color:#495057'>After review, your termination request for <strong>" . htmlspecialchars($studentName) . "</strong> could not be processed at this time.</p>
    <div style='background:#fff3cd;border:1px solid #ffc107;border-radius:6px;padding:14px 18px;margin:16px 0'>
      <p style='margin:0;color:#664d03'><strong>Reason:</strong> " . htmlspecialchars($rejectionReason) . "</p>
    </div>
    <p style='color:#495057'>If you have questions or would like to discuss further, please contact the administration directly.</p>
  </div>
  <div style='background:#f1f3f5;padding:16px 32px;text-align:center;color:#adb5bd;font-size:12px'>
    &copy; " . date('Y') . " {$appName}. This is an automated message, please do not reply.
  </div>
</div>";

        return $this->sendEmail($to, $subject, $body);
    }

    /**
     * Sent to parent when an admin directly terminates the student (no prior request).
     */
    public function sendTerminationNoticeByAdmin(
        string $to,
        string $parentName,
        string $studentName,
        string $effectiveEndDate,
        string $pendingFeesSummary,
        string $portalLink
    ): bool {
        $draft = self::buildTerminationNoticeByAdmin(
            $parentName, $studentName, $effectiveEndDate, $pendingFeesSummary, $portalLink
        );

        return $this->sendEmail($to, $draft['subject'], $draft['body']);
    }

    /**
     * The termination notice as subject + body, without sending it.
     *
     * Split out so the admin can be shown exactly what will go to the parent, edit it,
     * and only then send. Preview and delivery therefore render from one place: there is
     * no second template that could drift away from what is actually mailed.
     *
     * Static because it touches nothing on the instance — the write-off preview screen
     * builds drafts without needing a configured mailer.
     *
     * @return array{subject:string,body:string}
     */
    public static function buildTerminationNoticeByAdmin(
        string $parentName,
        string $studentName,
        string $effectiveEndDate,
        string $pendingFeesSummary,
        string $portalLink
    ): array {
        $appName = defined('APP_NAME') ? APP_NAME : 'Student Portal';
        $message = self::defaultTerminationMessage($parentName, $studentName, $effectiveEndDate);

        return [
            'subject' => "{$appName} — Important: Enrollment Update for " . $studentName,
            'message' => $message,
            'body'    => self::wrapTerminationNotice($message, $pendingFeesSummary, $portalLink),
        ];
    }

    /**
     * The part of the notice an admin actually writes.
     *
     * Kept separate from the wrapper below so the editor can offer plain rich text — a
     * greeting and a few paragraphs — rather than asking a non-technical admin to edit a
     * page of inline-styled markup.
     */
    public static function defaultTerminationMessage(
        string $parentName,
        string $studentName,
        string $effectiveEndDate
    ): string {
        $formatted = date('F j, Y', strtotime($effectiveEndDate));
        $parent    = htmlspecialchars($parentName);
        $student   = htmlspecialchars($studentName);
        $p         = 'margin:0 0 12px;color:#495057;font-size:15px;line-height:1.6';
        $b         = 'font-weight:bold';

        return "<p style=\"{$p}\">Dear <strong style=\"{$b}\">{$parent}</strong>,</p>"
             . "<p style=\"{$p}\">We are writing to inform you that the enrollment of "
             . "<strong style=\"{$b}\">{$student}</strong> has been terminated effective "
             . "<strong style=\"{$b}\">{$formatted}</strong>.</p>"
             . "<p style=\"{$p}\">We appreciate your continued trust and support, and we wish "
             . "your child the very best going forward.</p>";
    }

    /**
     * Wraps an admin's message in the branded shell.
     *
     * The header, the outstanding-dues box, the pay button and the footer are generated
     * rather than typed: they carry the branding, the balance owed and the payment link,
     * and an admin editing them by hand is how a notice ends up quoting the wrong figure
     * or losing the link entirely. Only the message between them is theirs to change.
     */
    public static function wrapTerminationNotice(
        string $messageHtml,
        string $pendingFeesSummary,
        string $portalLink
    ): string {
        $appName = defined('APP_NAME') ? APP_NAME : 'Student Portal';

        return "
<div style='font-family:Arial,sans-serif;max-width:560px;margin:auto;border:1px solid #dee2e6;border-radius:8px;overflow:hidden'>
  <div style='background:#003d37;padding:24px 32px'>
    <h2 style='color:#fff;margin:0'>{$appName}</h2>
  </div>
  <div style='padding:32px'>
    {$messageHtml}
    <div style='background:#f8d7da;border:1px solid #f5c2c7;border-radius:6px;padding:14px 18px;margin:16px 0'>
      <p style='margin:0;color:#842029'><strong>Outstanding Dues:</strong> " . htmlspecialchars($pendingFeesSummary) . "</p>
      <p style='margin:8px 0 0'>We kindly request you to settle any outstanding fees. You may visit us in person or use the payment portal below.</p>
    </div>
    <div style='text-align:center;margin:24px 0'>
      <a href='" . htmlspecialchars($portalLink) . "' style='background:#003d37;color:#fff;padding:12px 28px;border-radius:6px;text-decoration:none;font-weight:bold;display:inline-block'>Pay via Parent Portal</a>
    </div>
    <p style='color:#6c757d;font-size:13px'>You may also use the Quick Pay option on our website without logging in.</p>
  </div>
  <div style='background:#f1f3f5;padding:16px 32px;text-align:center;color:#adb5bd;font-size:12px'>
    &copy; " . date('Y') . " {$appName}. This is an automated message, please do not reply.
  </div>
</div>";
    }
}
