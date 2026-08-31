<?php

namespace App\Controllers;

use App\Config\Database;
use App\Core\Session;
use App\Core\View;
use App\Middleware\AuthMiddleware;
use App\Services\ActivityLogService;
use App\Services\DataHealthService;
use App\Services\DuplicateStudentService;
use App\Services\StudentMergeService;

/**
 * Data Health — the three investigative reports, behind the admin login.
 *
 * These began as command-line tools in /tools. They cannot be opened in a browser from
 * there: .htaccess 404s that directory on purpose, and a raw PHP file has no login in
 * front of it. Every one of these reports carries names, CPR numbers, phone numbers and
 * payment detail, so they belong behind an authenticated route rather than a URL anyone
 * could guess.
 *
 * Super-admin only. Read-only throughout — nothing here writes to any table.
 */
class DataHealthController
{
    private DuplicateStudentService $students;
    private DataHealthService $money;
    private StudentMergeService $merger;

    public function __construct()
    {
        // Not requireAdmin: these expose whole-school personal and financial data, and
        // the decisions they lead to (merging records, voiding payments) are not
        // day-to-day counter work.
        AuthMiddleware::requireSuperAdmin();

        $db = Database::getConnection();
        $this->students = new DuplicateStudentService($db);
        $this->money    = new DataHealthService($db);
        $this->merger   = new StudentMergeService($db);
    }

    // ------------------------------------------------------------------- merge

    /** The dry run. Nothing is written by this route. */
    public function mergePreview(): void
    {
        $source = (int)($_GET['source'] ?? 0);
        $target = (int)($_GET['target'] ?? 0);

        if ($source <= 0 || $target <= 0) {
            Session::flash('error', 'Pick both records to merge.');
            header('Location: /admin/data-health/duplicate-students');
            exit();
        }

        View::render('admin/data_health/merge', [
            'plan'    => $this->merger->plan($source, $target),
            'source'  => $source,
            'target'  => $target,
            'history' => $this->merger->history(10),
            'message' => Session::flash('message'),
            'error'   => Session::flash('error'),
        ]);
    }

    public function mergeExecute(): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: /admin/data-health/duplicate-students');
            exit();
        }

        $source = (int)($_POST['source'] ?? 0);
        $target = (int)($_POST['target'] ?? 0);
        $typed  = trim((string)($_POST['confirm_gr'] ?? ''));
        $note   = trim((string)($_POST['note'] ?? ''));

        $plan = $this->merger->plan($source, $target);
        $back = '/admin/data-health/merge?source=' . $source . '&target=' . $target;

        // The GR being retired has to be typed out. Merging is irreversible, and the two
        // records on screen look almost identical by definition.
        if ($typed !== (string)($plan['source']['gRNumber'] ?? '')) {
            Session::flash('error', 'Nothing was merged: the GR number you typed did not match the record being retired.');
            header('Location: ' . $back);
            exit();
        }

        try {
            $result = $this->merger->execute($source, $target, (int)Session::get('admin_id'), $note);
        } catch (\Throwable $e) {
            error_log('Student merge failed: ' . $e->getMessage());
            Session::flash('error', 'The merge did not happen and nothing was changed. ' . $e->getMessage());
            header('Location: ' . $back);
            exit();
        }

        ActivityLogService::log(
            'data_health',
            'merge_students',
            sprintf(
                'Merged student #%d (GR %s) into #%d (GR %s). Rows repointed: %s. Note: %s',
                $source, $plan['source']['gRNumber'] ?? '?',
                $target, $plan['target']['gRNumber'] ?? '?',
                json_encode($result['moved']),
                $note !== '' ? $note : '(none)'
            )
        );

        Session::flash('message', sprintf(
            'GR %s has been merged into GR %s. %d record(s) were moved across, and GR %s now '
            . 'redirects here instead of showing "student not found". This is recorded in the activity log.',
            $plan['source']['gRNumber'] ?? '?',
            $plan['target']['gRNumber'] ?? '?',
            $result['total'],
            $plan['source']['gRNumber'] ?? '?'
        ));

        header('Location: /admin/fees/student/' . $target);
        exit();
    }

    /** Landing page: what each report has found, so it can be triaged. */
    public function index(): void
    {
        $groups = $this->students->findGroups();

        View::render('admin/data_health/index', [
            'studentSummary' => $this->students->summarise($groups),
            'money'          => $this->money->headline(),
            'message'        => Session::flash('message'),
            'error'          => Session::flash('error'),
        ]);
    }

    // ---------------------------------------------------------------- students

    public function duplicateStudents(): void
    {
        $report = $this->students->findGroups();
        $summary = $this->students->summarise($report);

        $filter = $_GET['confidence'] ?? '';
        if (in_array($filter, ['identical', 'likely', 'possible', 'different'], true)) {
            $report = array_values(array_filter($report, fn($g) => $g['agreement'] === $filter));
        }

        $onlyMerge = !empty($_GET['needs_merge']);
        if ($onlyMerge) {
            $report = array_values(array_filter($report, fn($g) => $g['needs_merge']));
        }

        View::render('admin/data_health/duplicate_students', [
            'report'    => $report,
            'summary'   => $summary,
            'filter'    => $filter,
            'onlyMerge' => $onlyMerge,
        ]);
    }

    public function duplicateStudentsCsv(): void
    {
        $report = $this->students->findGroups();

        $this->streamCsv('duplicate-students', function ($out) use ($report) {
            fputcsv($out, ['group', 'why', 'same_person', 'student_id', 'gr_number', 'name', 'cpr',
                           'parent_id', 'created', 'live_subscriptions', 'linked_rows', 'amount_paid',
                           'carries', 'suggestion']);

            foreach ($report as $i => $g) {
                foreach ($g['records'] as $r) {
                    $isKeep = (int)$r['idStudent'] === $g['keep'];
                    fputcsv($out, [
                        $i + 1, $g['reason'], $g['agreement'], $r['idStudent'], $r['gRNumber'],
                        trim((string)$r['name']), $r['cpr'], $r['idParents'], $r['creation_date'],
                        $r['live_subs'], $r['rows_total'], $r['paid'],
                        implode(' ', array_map(
                            static fn($t, $n) => "$t=$n",
                            array_keys($r['counts']),
                            $r['counts']
                        )),
                        $isKeep ? 'KEEP' : ($r['rows_total'] === 0 ? 'retire (empty)' : 'MERGE NEEDED'),
                    ]);
                }
            }
        });
    }

    // ---------------------------------------------------------------- payments

    public function duplicatePayments(): void
    {
        View::render('admin/data_health/duplicate_payments', [
            'rows' => $this->money->duplicatePayments(),
        ]);
    }

    public function duplicatePaymentsCsv(): void
    {
        $rows = $this->money->duplicatePayments();
        $this->streamCsv('duplicate-payments', function ($out) use ($rows) {
            $this->writeRows($out, $rows);
        });
    }

    // --------------------------------------------------------------- shortfall

    public function shortfalls(): void
    {
        $over = !empty($_GET['over']);

        View::render('admin/data_health/shortfalls', [
            'rows' => $this->money->paymentShortfalls($over),
            'over' => $over,
        ]);
    }

    public function shortfallsCsv(): void
    {
        $over = !empty($_GET['over']);
        $rows = $this->money->paymentShortfalls($over);

        $this->streamCsv($over ? 'overpaid-months' : 'underpaid-months', function ($out) use ($rows) {
            $this->writeRows($out, $rows);
        });
    }

    // ----------------------------------------------------------------- helpers

    /** @param callable(resource):void $write */
    private function streamCsv(string $name, callable $write): void
    {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename=' . $name . '-' . date('Y-m-d') . '.csv');
        header('Pragma: no-cache');
        header('Expires: 0');

        $out = fopen('php://output', 'w');
        fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF));   // BOM, so Excel reads UTF-8
        $write($out);
        fclose($out);
        exit();
    }

    /** @param resource $out */
    private function writeRows($out, array $rows): void
    {
        if ($rows) {
            fputcsv($out, array_keys($rows[0]));
        }
        foreach ($rows as $row) {
            fputcsv($out, $row);
        }
    }
}
