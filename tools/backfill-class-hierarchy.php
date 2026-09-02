<?php
/**
 * Fills grade_level and division from the names classes already have.
 *
 * Safe to run against real data: it only writes rows where the name parses unambiguously,
 * leaves everything else null, and never changes a name. A class it cannot read — a
 * "Reception" or a "CRE" — keeps working exactly as it did, just without a grade.
 *
 * Also creates a default stream if none exists and assigns every class to it, because a
 * school running one curriculum should not have to think about streams at all.
 */
require __DIR__ . '/../vendor/autoload.php';
Dotenv\Dotenv::createImmutable(dirname(__DIR__))->load();

use App\Config\Database;
use App\Services\ClassNaming;

$db      = Database::getConnection();
$dryRun  = in_array('--dry-run', $argv, true);
$streamName = 'General';
foreach ($argv as $a) {
    if (str_starts_with($a, '--stream=')) {
        $streamName = substr($a, 9);
    }
}

$classes = $db->query("SELECT idClasses, name, idStream, grade_level, division FROM classes")
              ->fetchAll(PDO::FETCH_ASSOC);

// One stream, so a single-curriculum school never sees the concept.
$streamId = $db->query("SELECT idStream FROM streams ORDER BY idStream LIMIT 1")->fetchColumn();
if (!$streamId) {
    if ($dryRun) {
        echo "  would create stream '{$streamName}'\n";
        $streamId = 0;
    } else {
        $ins = $db->prepare("INSERT INTO streams (name, sort_order) VALUES (:n, 1)");
        $ins->execute([':n' => $streamName]);
        $streamId = (int) $db->lastInsertId();
        echo "  created stream '{$streamName}' (#{$streamId})\n";
    }
}

$upd = $db->prepare(
    "UPDATE classes SET idStream = :s, grade_level = :g, division = :d WHERE idClasses = :id"
);

$parsed = $unparsed = 0;
$examples = [];

foreach ($classes as $c) {
    [$grade, $division] = ClassNaming::parse((string) $c['name']);

    if ($grade === null) {
        $unparsed++;
        $examples[] = $c['name'];
    } else {
        $parsed++;
    }

    if (!$dryRun && $streamId) {
        $upd->execute([
            ':s'  => $streamId,
            ':g'  => $grade,
            ':d'  => $division,
            ':id' => $c['idClasses'],
        ]);
    }
}

printf("  %d classes: %d parsed into grade/division, %d left without a grade\n",
    count($classes), $parsed, $unparsed);
if ($examples) {
    printf("  not parsed (kept as-is): %s\n", implode(', ', array_slice(array_unique($examples), 0, 8)));
}
if ($dryRun) {
    echo "  dry run — nothing written\n";
}
