<?php
/**
 * Collapses duplicate subject rows created by re-running the seed.
 *
 * seed-demo-subjects.php retired the previous rows (flag = 0) and inserted fresh ones,
 * which is right for a live system where timetable slots point at the old rows — but
 * wrong for a seed, which should be safe to run twice. Three runs left three generations
 * of every subject.
 *
 * For each (class, subject name) this keeps the lowest id, repoints every timetable slot
 * at it, and deletes the rest. Deleting only after repointing, so the foreign key from
 * class_timetable is never violated.
 */
require __DIR__ . '/../vendor/autoload.php';
Dotenv\Dotenv::createImmutable(dirname(__DIR__))->load();

use App\Config\Database;

$db   = Database::getConnection();
$name = (string) ($_ENV['DB_NAME'] ?? '');
if (!preg_match('/(demo|test|scratch|anon|staging)/i', $name)) {
    fwrite(STDERR, "Refusing to run against '{$name}'.\n");
    exit(1);
}

$groups = $db->query(
    "SELECT idClasses, name,
            MIN(idSubject) AS keep_id,
            GROUP_CONCAT(idSubject) AS all_ids,
            COUNT(*) AS n
       FROM subject
   GROUP BY idClasses, name
     HAVING n > 1"
)->fetchAll(PDO::FETCH_ASSOC);

$db->beginTransaction();
$repoint = $db->prepare("UPDATE class_timetable SET idSubject = :keep WHERE idSubject = :old");
$remove  = $db->prepare("DELETE FROM subject WHERE idSubject = :old");
$revive  = $db->prepare("UPDATE subject SET flag = 1 WHERE idSubject = :keep");

$slots = $removed = 0;
foreach ($groups as $g) {
    $keep = (int) $g['keep_id'];
    foreach (array_map('intval', explode(',', $g['all_ids'])) as $id) {
        if ($id === $keep) {
            continue;
        }
        $repoint->execute([':keep' => $keep, ':old' => $id]);
        $slots += $repoint->rowCount();
        $remove->execute([':old' => $id]);
        $removed++;
    }
    // The survivor is the oldest row, which earlier runs had retired.
    $revive->execute([':keep' => $keep]);
}
$db->commit();

printf("  %d duplicate groups · %d rows removed · %d timetable slots repointed\n",
    count($groups), $removed, $slots);
