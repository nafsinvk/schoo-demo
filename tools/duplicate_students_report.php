<?php
/**
 * Duplicate student records — command line.
 *
 * The same report is available in the app at /admin/data-health/duplicate-students
 * (super-admin only), which is where the office should read it. This exists for use
 * over SSH and in cron; it cannot be opened in a browser, because .htaccess 404s the
 * whole /tools directory on purpose — the output carries names, CPR numbers and parent
 * links, and a raw PHP file has no login in front of it.
 *
 * Read-only. It changes nothing.
 *
 *     php tools/duplicate_students_report.php
 *     php tools/duplicate_students_report.php --csv > duplicates.csv
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit("Not found.\n");
}

chdir(dirname(__DIR__));
require 'vendor/autoload.php';
Dotenv\Dotenv::createImmutable(getcwd())->load();
require_once 'app/Config/App.php';

use App\Config\Database;
use App\Services\DuplicateStudentService;

$asCsv   = in_array('--csv', $argv ?? [], true);
$service = new DuplicateStudentService(Database::getConnection());
$report  = $service->findGroups();
$summary = $service->summarise($report);

if ($asCsv) {
    $out = fopen('php://output', 'w');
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
    exit(0);
}

printf("\n  Duplicate student records — %d group(s), %d record(s)\n", $summary['groups'], $summary['records']);
printf("  %s\n\n", str_repeat('=', 92));

foreach ($report as $i => $g) {
    printf("  Group %d  (%s)  names: %s\n", $i + 1, $g['reason'], strtoupper($g['agreement']));

    foreach ($g['records'] as $r) {
        $isKeep = (int)$r['idStudent'] === $g['keep'];
        $verdict = $isKeep ? 'KEEP' : ($r['rows_total'] === 0 ? 'retire — carries nothing' : 'MERGE — carries data');

        printf("    #%-4d GR %-8s %-34s created %s\n",
            $r['idStudent'], $r['gRNumber'], mb_substr(trim((string)$r['name']), 0, 34),
            substr((string)$r['creation_date'], 0, 10));
        printf("          %-12s paid %9s   live subs: %d   %s\n",
            $r['rows_total'] . ' rows', number_format((float)$r['paid'], 3), $r['live_subs'],
            $r['counts']
                ? implode(', ', array_map(
                    static fn($t, $n) => "$t:$n",
                    array_keys($r['counts']),
                    $r['counts']))
                : '—');
        printf("          => %s\n", $verdict);
    }
    echo "\n";
}

printf("  %s\n", str_repeat('=', 92));
printf("  %d group(s) where the extra copies are empty — safe to retire\n", $summary['retire']);
printf("  %d group(s) where more than one copy carries data — these need a real merge\n", $summary['needs_merge']);
printf("\n  Nothing has been changed. Also at /admin/data-health/duplicate-students in the app.\n\n");
