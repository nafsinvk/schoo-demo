<?php
/**
 * Rebuilds class_timetable to match each class's configured day.
 *
 * The anonymised timetable had classes meeting on Friday and Saturday, some starting at
 * four in the morning. Now that a class knows its own start, end, period count and break,
 * the grid is derivable — so this regenerates it rather than leaving the old rows to
 * contradict the class settings.
 *
 * Demo data only. It refuses to run against a database that is not obviously a demo.
 */
require __DIR__ . '/../vendor/autoload.php';
Dotenv\Dotenv::createImmutable(dirname(__DIR__))->load();

use App\Config\Database;
use App\Services\ClassScheduleService;

$db = Database::getConnection();

$name = (string) ($_ENV['DB_NAME'] ?? '');
if (!preg_match('/(demo|test|scratch|anon|staging)/i', $name)) {
    fwrite(STDERR, "Refusing to run against '{$name}' — this rewrites timetable rows.\n");
    exit(1);
}

$subjects = $db->query(
    "SELECT idSubject, name FROM subject ORDER BY idSubject"
)->fetchAll(PDO::FETCH_ASSOC);

$classes = $db->query(
    "SELECT idClasses, name, weekdays, periods_per_day, start_time, end_time,
            break_after_period, break_minutes
       FROM classes WHERE is_active = 1 AND start_time IS NOT NULL"
)->fetchAll(PDO::FETCH_ASSOC);

$teachers = $db->query(
    "SELECT DISTINCT sc.idClasses, sc.idStaff FROM staff_class sc"
)->fetchAll(PDO::FETCH_ASSOC);
$byClass = [];
foreach ($teachers as $t) { $byClass[(int) $t['idClasses']][] = (int) $t['idStaff']; }

$db->beginTransaction();
$db->exec('DELETE FROM class_timetable');

$insert = $db->prepare(
    "INSERT INTO class_timetable
        (idClass, idStaff, day_of_week, period_number, start_time, end_time, subject)
     VALUES (:c, :s, :d, :p, :st, :et, :subj)"
);

$rows = 0;
foreach ($classes as $class) {
    $days    = ClassScheduleService::weekdays($class);
    $periods = array_values(array_filter(
        ClassScheduleService::periods($class),
        static fn(array $p): bool => !$p['is_break']
    ));
    if (!$days || !$periods) {
        continue;
    }

    $staff = $byClass[(int) $class['idClasses']] ?? [];

    foreach ($days as $dayIndex => $day) {
        foreach ($periods as $slotIndex => $slot) {
            // Rotate subjects so a week does not read as the same lesson every day.
            $subject = $subjects[($dayIndex * count($periods) + $slotIndex) % max(1, count($subjects))] ?? null;
            $insert->execute([
                ':c'    => $class['idClasses'],
                ':s'    => $staff ? $staff[$slotIndex % count($staff)] : null,
                ':d'    => $day,
                ':p'    => $slot['period'],
                ':st'   => $slot['start'] . ':00',
                ':et'   => $slot['end'] . ':00',
                ':subj' => $subject['name'] ?? null,
            ]);
            $rows++;
        }
    }
}

$db->commit();
printf("  %d classes, %d timetable rows\n", count($classes), $rows);
