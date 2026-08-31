<?php

namespace App\Controllers;

use App\Config\Database;
use App\Core\Session;
use App\Core\View;
use App\Middleware\AuthMiddleware;
use App\Services\ActivityLogService;
use App\Services\CashReportService;
use App\Services\PdfService;

/**
 * Daily Cash Report — what cash came in today, and the end-of-day close.
 *
 * Closing a day is the point of the section: once an admin has counted the drawer and
 * taken the report, the system refuses further cash entry for that calendar day.
 */
class CashReportController
{
    private CashReportService $cashReport;

    public function __construct()
    {
        AuthMiddleware::requireAdmin();
        $this->cashReport = new CashReportService(Database::getConnection());
    }

    /** A real calendar date, or today when the input is missing or nonsense. */
    private function requestedDate(): string
    {
        $value = trim((string)($_GET['date'] ?? $_POST['date'] ?? ''));

        if ($value === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return CashReportService::today();
        }

        $d = \DateTime::createFromFormat('Y-m-d', $value);

        return ($d && $d->format('Y-m-d') === $value) ? $value : CashReportService::today();
    }

    public function index(): void
    {
        $date = $this->requestedDate();
        $report = $this->cashReport->getDayReport($date);

        View::render('cash_report/index', [
            'report'       => $report,
            'recentDays'   => $this->cashReport->getRecentDays(14),
            'today'        => CashReportService::today(),
            'isToday'      => $date === CashReportService::today(),
            'isSuperAdmin' => (bool)Session::get('is_super_admin'),
            'message'      => Session::flash('message'),
            'error'        => Session::flash('error'),
            'warning'      => Session::flash('warning'),
        ]);
    }

    /**
     * Counts and locks today's cash.
     *
     * The download is deliberately NOT streamed from this request. Closing is the part
     * that must not be lost, so it commits first and redirects; the page then offers the
     * report, which stays downloadable for good. A failed download can never leave the
     * day closed with no way to get the paperwork.
     */
    public function close(): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: /admin/cash-report');
            exit();
        }

        $date = $this->requestedDate();
        $adminId = (int)Session::get('admin_id');

        // The typed confirmation from the modal. It exists so closing cannot happen by
        // reflex — the admin has to state the day they mean.
        $typed = trim((string)($_POST['confirm_date'] ?? ''));
        if ($typed !== $date) {
            Session::flash('error', 'The cash day was not closed: the confirmation did not match ' . $date . '.');
            header('Location: /admin/cash-report?date=' . urlencode($date));
            exit();
        }

        try {
            $result = $this->cashReport->closeDay($date, $adminId);
        } catch (\Throwable $e) {
            error_log('Cash day close failed: ' . $e->getMessage());
            Session::flash('error', 'The cash day could not be closed. Nothing was changed. Please try again.');
            header('Location: /admin/cash-report?date=' . urlencode($date));
            exit();
        }

        if (!$result['ok']) {
            Session::flash('error', $result['reason'] === 'only_today'
                ? 'Only today can be closed. A past day needs no lock, because cash is always recorded against the day it is entered.'
                : 'This day was already closed by another administrator. Nothing was changed.');
            header('Location: /admin/cash-report?date=' . urlencode($date));
            exit();
        }

        ActivityLogService::log(
            'cash_report',
            'close_cash_day',
            sprintf(
                'Closed the cash day for %s: %d cash payment(s) totalling %s. No further cash '
                . 'entry is permitted for this day.',
                $date,
                $result['totals']['count'],
                number_format($result['totals']['total'], 3)
            )
        );

        Session::flash('message', sprintf(
            'Cash for %s is now closed — %d payment(s), %s%s counted. No further cash payments '
            . 'can be recorded for today. Your report is downloading; you can download it again '
            . 'from this page at any time.',
            date('j M Y', strtotime($date)),
            $result['totals']['count'],
            APP_CURRENCY_SYMBOL,
            number_format($result['totals']['total'], 3)
        ));

        // The page picks this up and triggers the download once.
        Session::set('cash_report_autodownload', $date);

        header('Location: /admin/cash-report?date=' . urlencode($date));
        exit();
    }

    /**
     * Lifts the lock. Super-admin only, and always recorded — a reopened day is shown
     * as reopened on the report and in the history panel, never silently restored.
     */
    public function reopen(): void
    {
        AuthMiddleware::requireSuperAdmin();

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: /admin/cash-report');
            exit();
        }

        $date = $this->requestedDate();
        $reason = trim((string)($_POST['reason'] ?? ''));

        if ($reason === '') {
            Session::flash('error', 'A reason is required to reopen a closed cash day.');
            header('Location: /admin/cash-report?date=' . urlencode($date));
            exit();
        }

        $ok = $this->cashReport->reopenDay($date, (int)Session::get('admin_id'), mb_substr($reason, 0, 255));

        if (!$ok) {
            Session::flash('error', 'That day is not currently closed, so there was nothing to reopen.');
        } else {
            ActivityLogService::log(
                'cash_report',
                'reopen_cash_day',
                sprintf('Reopened the cash day for %s. Reason: %s', $date, $reason)
            );
            Session::flash('warning', sprintf(
                'Cash for %s has been reopened. Cash payments can be recorded for this day again, '
                . 'and the day will need closing a second time. This has been recorded in the activity log.',
                date('j M Y', strtotime($date))
            ));
        }

        header('Location: /admin/cash-report?date=' . urlencode($date));
        exit();
    }

    /** The end-of-day sheet as a PDF. Available for any day, closed or not. */
    public function download(): void
    {
        $date = $this->requestedDate();
        $report = $this->cashReport->getDayReport($date);

        try {
            $pdf = (new PdfService())->generateCashDaySheetPdf($report);
        } catch (\Throwable $e) {
            error_log('Cash day PDF failed: ' . $e->getMessage());
            Session::flash('error', 'The report could not be generated. The cash day itself is unaffected.');
            header('Location: /admin/cash-report?date=' . urlencode($date));
            exit();
        }

        $filename = 'cash-report-' . $date . '.pdf';

        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Content-Length: ' . strlen($pdf));
        header('Cache-Control: private, max-age=0, must-revalidate');
        header('Pragma: public');
        echo $pdf;
        exit();
    }
}
