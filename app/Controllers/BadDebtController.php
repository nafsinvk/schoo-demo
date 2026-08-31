<?php

namespace App\Controllers;

use App\Config\Database;
use App\Core\Session;
use App\Core\View;
use App\Middleware\AuthMiddleware;
use App\Models\BadDebt;
use App\Models\Student;
use App\Services\ActivityLogService;
use App\Services\BadDebtService;

/**
 * Writing receivables off as bad debt.
 *
 * Super-admin only: this decides that thousands of dinars will not be collected, which is
 * a finance decision rather than counter work. Every write-off and reversal is logged.
 */
class BadDebtController
{
    private BadDebtService $service;
    private Student $students;

    public function __construct()
    {
        AuthMiddleware::requireSuperAdmin();

        $db = Database::getConnection();
        $this->service = new BadDebtService($db);
        $this->students = new Student($db);
    }

    /** The write-off book, and the totals it represents. */
    /** Students rather than individual charges; the month-by-month detail is one click on. */
    public function index(): void
    {
        $perPage = 25;
        $scope   = in_array($_GET['scope'] ?? '', ['live', 'reversed', 'all'], true) ? $_GET['scope'] : 'live';
        $query   = trim((string)($_GET['q'] ?? ''));
        $page    = max(1, (int)($_GET['page'] ?? 1));

        $ledger = $this->service->ledger();
        $total  = $ledger->countStudentTotals($scope, $query);
        $pages  = max(1, (int)ceil($total / $perPage));
        $page   = min($page, $pages);

        View::render('admin/bad_debt/index', [
            'students'     => $ledger->studentTotals($scope, $query, $perPage, ($page - 1) * $perPage),
            'summary'      => $ledger->summary(),
            // Describes the current filter, so the figure above the table matches the rows.
            'filtered'     => $ledger->filteredSummary($scope, $query),
            'scope'        => $scope,
            'query'        => $query,
            'current_page' => $page,
            'total_pages'  => $pages,
            'total'        => $total,
            'message'      => Session::flash('message'),
            'error'        => Session::flash('error'),
        ]);
    }

    /** The dry run: what writing off up to a month would cover. Writes nothing. */
    public function form(int $studentId): void
    {
        $student = $this->students->findStudentById($studentId);
        if (!$student) {
            Session::flash('error', 'That student could not be found.');
            header('Location: /admin/students/pending');
            exit();
        }

        $upTo = trim((string)($_GET['up_to'] ?? ''));

        View::render('admin/bad_debt/write_off', [
            'student'  => $student,
            'upTo'     => $upTo,
            'preview'  => $this->service->preview($studentId, $upTo !== '' ? $upTo : null),
            'existing' => $this->service->ledger()->forStudent($studentId, false),
            'message'  => Session::flash('message'),
            'error'    => Session::flash('error'),
        ]);
    }

    public function writeOff(int $studentId): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: /admin/bad-debt/student/' . $studentId);
            exit();
        }

        $upTo    = trim((string)($_POST['up_to'] ?? ''));
        $reason  = trim((string)($_POST['reason'] ?? ''));
        $confirm = trim((string)($_POST['confirm'] ?? ''));
        $back    = '/admin/bad-debt/student/' . $studentId . ($upTo !== '' ? '?up_to=' . urlencode($upTo) : '');

        if ($confirm !== 'WRITE OFF') {
            Session::flash('error', 'Nothing was written off: the confirmation did not match.');
            header('Location: ' . $back);
            exit();
        }

        try {
            $result = $this->service->writeOff($studentId, $upTo !== '' ? $upTo : null, $reason, (int)Session::get('admin_id'));
        } catch (\Throwable $e) {
            Session::flash('error', 'Nothing was written off. ' . $e->getMessage());
            header('Location: ' . $back);
            exit();
        }

        $student = $this->students->findStudentById($studentId);

        ActivityLogService::log(
            'bad_debt',
            'write_off',
            sprintf(
                'Wrote off %s%s across %d charge(s) for %s (GR %s), up to %s. Reason: %s',
                APP_CURRENCY_SYMBOL,
                number_format($result['total'], 3),
                $result['written'],
                trim((string)($student['name'] ?? '#' . $studentId)),
                (string)($student['gRNumber'] ?? '?'),
                $upTo !== '' ? $upTo : 'everything owed',
                $reason
            )
        );

        Session::flash('message', sprintf(
            '%s%s written off across %d charge(s). It no longer appears in pending fees, reminders or '
            . 'the dashboard totals. The parent can still see and pay it, and it can be reversed.',
            APP_CURRENCY_SYMBOL,
            number_format($result['total'], 3),
            $result['written']
        ));

        header('Location: /admin/bad-debt/student/' . $studentId);
        exit();
    }

    public function reverse(int $studentId): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: /admin/bad-debt/student/' . $studentId);
            exit();
        }

        $reason = trim((string)($_POST['reason'] ?? ''));
        $upTo   = trim((string)($_POST['up_to'] ?? ''));

        try {
            $n = $this->service->reverse($studentId, $upTo !== '' ? $upTo : null, $reason, (int)Session::get('admin_id'));
        } catch (\Throwable $e) {
            Session::flash('error', 'Nothing was reversed. ' . $e->getMessage());
            header('Location: /admin/bad-debt/student/' . $studentId);
            exit();
        }

        if ($n === 0) {
            Session::flash('error', 'There was nothing written off to reverse.');
        } else {
            ActivityLogService::log(
                'bad_debt',
                'reverse_write_off',
                sprintf('Restored %d written-off charge(s) for student #%d. Reason: %s', $n, $studentId, $reason)
            );
            Session::flash('message', sprintf(
                '%d charge(s) put back on the books. They are collectable again and will reappear in pending fees.',
                $n
            ));
        }

        header('Location: /admin/bad-debt/student/' . $studentId);
        exit();
    }
}
