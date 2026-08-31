<?php
/**
 * Lists subscription months where the amount collected does not match the fee.
 *
 * The pending-fee engine clears a month as soon as ANY payment row exists against it,
 * without comparing amounts, so a part payment reads as fully settled and the shortfall
 * never appears in a pending total.
 *
 * This report surfaces those months rather than changing what anyone is billed. That
 * restraint is deliberate: before the fee snapshot existed (migration section 5), the
 * expected fee was read live from the plan, so a plan whose price changed makes old
 * months look short when nothing was actually underpaid. Reconstruct the true historical
 * fees from this list first; only then is it safe to make the engine amount-aware.
 *
 * Usage:
 *   php tools/payment_shortfall_report.php              # underpaid, worst first
 *   php tools/payment_shortfall_report.php --over       # overpaid instead
 *   php tools/payment_shortfall_report.php --csv        # csv, for a spreadsheet
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit("Not found.\n");
}

require_once __DIR__ . '/../vendor/autoload.php';

$dotenv = Dotenv\Dotenv::createImmutable(dirname(__DIR__));
$dotenv->load();

$db = App\Config\Database::getConnection();

$args    = $argv ?? [];
$wantOver = in_array('--over', $args, true);
$asCsv    = in_array('--csv', $args, true);

$comparison = $wantOver ? 'collected > expected + 0.001' : 'collected < expected - 0.001';

$sql = "
    SELECT * FROM (
        SELECT
            p.idStudentSubscription,
            s.idStudent,
            s.gRNumber,
            s.name    AS student_name,
            par.phone AS parent_phone,
            p.year,
            p.month,
            sub.name  AS plan_name,
            COALESCE(ss.fee_snapshot, sub.fee) AS expected,
            ROUND(SUM(p.amount), 3)            AS collected,
            COUNT(*)  AS payments,
            GROUP_CONCAT(p.idPayment ORDER BY p.idPayment) AS payment_ids,
            MAX(p.creation_date) AS last_payment
        FROM payment p
        JOIN student_subscription ss ON ss.idStudentSubscription = p.idStudentSubscription
        JOIN subscription sub        ON sub.idSubscription = ss.idSubscription
        LEFT JOIN student s          ON s.idStudent = ss.idStudent
        LEFT JOIN parents par        ON par.idParents = s.idParents
        WHERE p.payment_type = 'subscription'
          AND p.flag = 1
          AND p.type = 1
        GROUP BY p.idStudentSubscription, p.year, p.month, s.idStudent, s.gRNumber,
                 s.name, par.phone, sub.name, ss.fee_snapshot, sub.fee
    ) t
    WHERE {$comparison}
    ORDER BY ABS(collected - expected) DESC, last_payment DESC
";

$rows = $db->query($sql)->fetchAll(PDO::FETCH_ASSOC);

if ($asCsv) {
    $out = fopen('php://output', 'w');
    if ($rows) {
        fputcsv($out, array_keys($rows[0]), ',', '"', '\\');
    }
    foreach ($rows as $row) {
        fputcsv($out, $row, ',', '"', '\\');
    }
    fclose($out);
    exit(0);
}

$monthName = static fn(int $m): string => date('M', mktime(0, 0, 0, $m, 1));
$label = $wantOver ? 'Overpaid' : 'Underpaid';
$total = 0.0;

echo "\n{$label} subscription months\n";
echo str_repeat('=', 104), "\n";
printf("%-6s %-9s %-26s %-9s %-10s %-10s %-10s %s\n",
    'SUB', 'GR', 'STUDENT', 'PERIOD', 'EXPECTED', 'COLLECTED', 'DIFF', 'PAYMENT IDS');
echo str_repeat('-', 104), "\n";

foreach ($rows as $r) {
    $diff = (float)$r['collected'] - (float)$r['expected'];
    $total += $diff;
    printf("%-6s %-9s %-26s %-9s %-10s %-10s %-10s %s\n",
        $r['idStudentSubscription'],
        $r['gRNumber'] ?? '-',
        mb_substr((string)$r['student_name'], 0, 26),
        $monthName((int)$r['month']) . ' ' . $r['year'],
        number_format((float)$r['expected'], 3),
        number_format((float)$r['collected'], 3),
        number_format($diff, 3),
        $r['payment_ids']
    );
}

echo str_repeat('=', 104), "\n";
printf("%d months | net BHD %s\n\n", count($rows), number_format($total, 3));

if (!$wantOver) {
    echo "Note: months predating the fee snapshot are compared against the plan's CURRENT price,\n";
    echo "so a plan that has changed price will show apparent shortfalls that were never real.\n";
    echo "Check the plan history before chasing any family listed here.\n\n";
}
