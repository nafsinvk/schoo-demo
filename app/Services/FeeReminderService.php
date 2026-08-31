<?php

namespace App\Services;

use App\Models\Student;
use PDO;

/**
 * The fee reminder a teacher sends a parent over WhatsApp.
 *
 * One place builds the text and the figure in it. It used to be assembled inline in the
 * views — sixteen copies across two files — which is how the amount drifted: the pages
 * summed subscription months only and silently dropped miscellaneous charges, so 27
 * parents would have been told a balance BHD 125.000 lower than they actually owed, and
 * three who owed nothing but misc charges were never listed at all.
 */
class FeeReminderService
{
    /**
     * Appended to every reminder, in WhatsApp's bold markup.
     *
     * Reminders are generated from a balance that may be a day or two stale, and a parent
     * who paid yesterday should not be made to feel chased. This is not optional
     * decoration — buildMessage() will not return text without it.
     */
    public const FOOTER = 'Please ignore this message if you have already made the payment.';

    private PDO $db;
    private Student $students;

    public function __construct(PDO $db)
    {
        $this->db = $db;
        $this->students = new Student($db);
    }

    /**
     * Everything owed right now — subscription months AND miscellaneous charges.
     *
     * Future months are excluded: a reminder is about what is overdue, not about fees
     * that have not fallen due yet.
     *
     * @return array{total:float,months:array<int,string>,months_count:int,misc:array<int,string>,misc_total:float}
     */
    public function balance(int $studentId): array
    {
        $items = $this->students->getStudentPendingFees($studentId);   // includeFuture = false

        $total = 0.0;
        $miscTotal = 0.0;
        $months = [];
        $misc = [];

        foreach ($items as $p) {
            $amount = (float)($p['fee_amount'] ?? 0);
            $total += $amount;

            if (empty($p['is_misc_fee'])) {
                $label = trim((string)($p['month_name'] ?? ''));
                if ($label === '' && !empty($p['month_num'])) {
                    $label = date('F', mktime(0, 0, 0, (int)$p['month_num'], 10));
                }
                if (!empty($p['year'])) {
                    $label .= ' ' . $p['year'];
                }
                if (trim($label) !== '') {
                    $months[] = trim($label);
                }
            } else {
                $miscTotal += $amount;
                $misc[] = trim((string)($p['month_name'] ?? 'Other charge'));
            }
        }

        return [
            'total'        => round($total, 3),
            'months'       => $months,
            'months_count' => count($months),
            'misc'         => $misc,
            'misc_total'   => round($miscTotal, 3),
        ];
    }

    /**
     * The reminder text.
     *
     * WhatsApp reads *asterisks* as bold, so the footer arrives emphasised.
     *
     * @return string plain text with real newlines
     */
    /**
     * @throws \RuntimeException when nothing is owed.
     *
     * A chasing message for a zero balance is not a thing worth sending: it read
     * "has an outstanding balance. Total due: BHD 0.000". balance() excludes
     * written-off charges, so this is precisely what a student whose arrears were
     * just written off produced. Callers check first — see
     * TeacherController::sendReminder() — and this refuses as a second line of
     * defence, so a new caller cannot reintroduce it quietly.
     */
    public function buildMessage(string $studentName, array $balance): string
    {
        if (round((float)($balance['total'] ?? 0), 3) <= 0.0005) {
            throw new \RuntimeException('There is nothing outstanding for ' . $studentName . '.');
        }

        $currency = defined('APP_CURRENCY_SYMBOL') ? APP_CURRENCY_SYMBOL : '';

        $lines = ['السلام عليكم،'];

        if ($balance['months']) {
            $lines[] = 'This is a reminder that ' . $studentName . ' has pending fees for '
                     . implode(', ', $balance['months']) . '.';
        } else {
            $lines[] = 'This is a reminder that ' . $studentName . ' has an outstanding balance.';
        }

        // Named separately so a parent can see why the total is more than the months.
        if ($balance['misc_total'] > 0.0005) {
            $lines[] = 'Other charges: ' . implode(', ', $balance['misc']) . ' — '
                     . $currency . number_format($balance['misc_total'], 3) . '.';
        }

        $lines[] = 'Total due: ' . $currency . number_format($balance['total'], 3) . '.';
        $lines[] = 'Please contact ' . APP_INSTITUTION . ' or pay online on '
                 . rtrim(APP_URL, '/') . '/quick-pay.';
        $lines[] = '';
        $lines[] = '*' . self::FOOTER . '*';

        return implode("\n", $lines);
    }

    /**
     * The wa.me address for a Bahraini or international number, or null if unusable.
     */
    public function whatsappNumber(?string $phone): ?string
    {
        $digits = preg_replace('/\D/', '', (string)$phone);

        if (strlen($digits) === 8) {
            return '973' . $digits;      // local number, add the country code
        }

        return strlen($digits) > 8 ? $digits : null;
    }

    /**
     * The full wa.me link, message and all.
     *
     * @return string|null null when the parent has no usable phone number.
     */
    public function whatsappUrl(?string $phone, string $message): ?string
    {
        $number = $this->whatsappNumber($phone);

        return $number === null
            ? null
            : 'https://wa.me/' . $number . '?text=' . rawurlencode($message);
    }

    /**
     * Records that someone set out to remind this parent.
     *
     * This is an intent, not a delivery: the link opens WhatsApp on the sender's own
     * device, and nothing here can tell whether the message was actually sent, let alone
     * read. The log says who chased whom, when, and for how much — which is what the
     * office needs when a parent says nobody ever told them.
     */
    public function logIntent(int $studentId, array $student, array $balance, string $channel = 'whatsapp'): void
    {
        ActivityLogService::log(
            'reminder',
            $channel . '_intent',
            sprintf(
                'Opened a %s fee reminder for %s (GR %s), parent %s on %s. Balance quoted: %s%s across %d month(s)%s.',
                $channel,
                trim((string)($student['name'] ?? $student['student_name'] ?? 'student #' . $studentId)),
                (string)($student['gRNumber'] ?? '?'),
                trim((string)($student['parent_name'] ?? 'unknown')),
                (string)($student['parent_phone'] ?? 'no number'),
                defined('APP_CURRENCY_SYMBOL') ? APP_CURRENCY_SYMBOL : '',
                number_format($balance['total'], 3),
                $balance['months_count'],
                $balance['misc_total'] > 0.0005
                    ? ' plus other charges of ' . number_format($balance['misc_total'], 3)
                    : ''
            )
        );
    }
}
