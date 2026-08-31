<?php
/**
 * Lists every subscription month that carries more than one payment.
 *
 * These are real collected money, so nothing here changes any data — resolve each
 * group by hand (refund, or void the surplus row with flag = 0), then uncomment
 * section 7 of migrations/2026-08-10_integrity_fixes.sql to make the database
 * refuse new duplicates outright.
 *
 * Usage:
 *   php tools/duplicate_payments_report.php            # readable table
 *   php tools/duplicate_payments_report.php --csv      # csv, for a spreadsheet
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit("Not found.\n");
}

require_once __DIR__ . '/../vendor/autoload.php';

$dotenv = Dotenv\Dotenv::createImmutable(dirname(__DIR__));
$dotenv->load();

$db = App\Config\Database::getConnection();

$sql = "
    SELECT
        p.idStudentSubscription,
        s.idStudent,
        s.gRNumber,
        s.name          AS student_name,
        par.name        AS parent_name,
        par.phone       AS parent_phone,
        p.year,
        p.month,
        COUNT(*)        AS payments,
        ROUND(SUM(p.amount), 3) AS total_collected,
        sub.fee         AS expected_fee,
        ROUND(SUM(p.amount) - sub.fee, 3) AS overpaid_by,
        GROUP_CONCAT(p.idPayment ORDER BY p.idPayment)                       AS payment_ids,
        GROUP_CONCAT(CONCAT(p.method, ' ', p.amount) ORDER BY p.idPayment SEPARATOR ' | ') AS breakdown,
        GROUP_CONCAT(DATE(p.creation_date) ORDER BY p.idPayment SEPARATOR ' | ')           AS recorded_on,
        MIN(p.creation_date) AS first_seen,
        MAX(p.creation_date) AS last_seen,
        TIMESTAMPDIFF(SECOND, MIN(p.creation_date), MAX(p.creation_date)) AS seconds_apart
    FROM payment p
    JOIN student_subscription ss ON ss.idStudentSubscription = p.idStudentSubscription
    JOIN subscription sub        ON sub.idSubscription = ss.idSubscription
    LEFT JOIN student s          ON s.idStudent = ss.idStudent
    LEFT JOIN parents par        ON par.idParents = s.idParents
    WHERE p.payment_type = 'subscription'
      AND p.flag = 1
      AND p.type = 1
      AND p.idStudentSubscription > 0
    GROUP BY p.idStudentSubscription, p.year, p.month, s.idStudent, s.gRNumber,
             s.name, par.name, par.phone, sub.fee
    HAVING COUNT(*) > 1
    ORDER BY seconds_apart ASC, last_seen DESC
";

$rows = $db->query($sql)->fetchAll(PDO::FETCH_ASSOC);

if (in_array('--csv', $argv ?? [], true)) {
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

// A pair recorded within a minute of each other, for the same amount, is a machine
// double-submit rather than money collected twice from the family.
$likelyDoubleSubmit = 0;
$totalOverpaid = 0.0;

echo "\nDuplicate subscription payments\n";
echo str_repeat('=', 118), "\n";
printf("%-6s %-9s %-24s %-9s %-4s %-9s %-9s %-9s %s\n",
    'SUB', 'GR', 'STUDENT', 'PERIOD', 'N', 'COLLECTED', 'EXPECTED', 'OVER', 'PAYMENT IDS');
echo str_repeat('-', 118), "\n";

foreach ($rows as $r) {
    $isDoubleSubmit = (int)$r['seconds_apart'] <= 60;
    if ($isDoubleSubmit) {
        $likelyDoubleSubmit++;
    }
    $totalOverpaid += (float)$r['overpaid_by'];

    printf("%-6s %-9s %-24s %-9s %-4s %-9s %-9s %-9s %s%s\n",
        $r['idStudentSubscription'],
        $r['gRNumber'] ?? '-',
        mb_substr((string)$r['student_name'], 0, 24),
        $monthName((int)$r['month']) . ' ' . $r['year'],
        $r['payments'],
        number_format((float)$r['total_collected'], 3),
        number_format((float)$r['expected_fee'], 3),
        number_format((float)$r['overpaid_by'], 3),
        $r['payment_ids'],
        $isDoubleSubmit ? '   <- same minute, likely a double-submit' : ''
    );
    printf("%-6s %s\n", '', '   ' . $r['breakdown'] . '   recorded ' . $r['recorded_on']);
}

echo str_repeat('=', 118), "\n";
printf("%d duplicate groups | %d look like same-minute double-submits | BHD %s collected above the expected fee\n\n",
    count($rows), $likelyDoubleSubmit, number_format($totalOverpaid, 3));

echo "To void a surplus row once you have decided:\n";
echo "    UPDATE payment SET flag = 0, status = 'cancelled' WHERE idPayment = <id>;\n\n";
echo "When no groups remain, uncomment section 7 of migrations/2026-08-10_integrity_fixes.sql\n";
echo "to add the UNIQUE key that prevents this at the database level.\n\n";
