<?php
/**
 * Gives every active class a normal set of subjects, and rebuilds the timetable to use
 * them.
 *
 * The anonymised data had subjects on two classes out of twenty-nine, so every timetable
 * cell fell back to a free-text "Custom" entry and the subject dropdown was empty. A
 * school looking at the demo would reasonably conclude the feature does not work.
 *
 * Subjects belong to one class in this schema (subject.idClasses), so each class gets its
 * own rows rather than sharing a catalogue.
 *
 * Demo data only — refuses to run against anything not obviously a demo database.
 */
require __DIR__ . '/../vendor/autoload.php';
Dotenv\Dotenv::createImmutable(dirname(__DIR__))->load();

use App\Config\Database;
use App\Services\ClassScheduleService;

$db   = Database::getConnection();
$name = (string) ($_ENV['DB_NAME'] ?? '');
if (!preg_match('/(demo|test|scratch|anon|staging)/i', $name)) {
    fwrite(STDERR, "Refusing to run against '{$name}'.\n");
    exit(1);
}

/* Two lists, because a Grade 1 timetable and a Grade 9 timetable should not be identical
   — and showing that they differ is part of the point of a demo. */
const PRIMARY = ['English', 'Arabic', 'Mathematics', 'Science',
                 'Islamic Studies', 'Social Studies', 'Art', 'Physical Education'];
const SENIOR  = ['English', 'Arabic', 'Mathematics', 'Physics', 'Chemistry',
                 'Islamic Studies', 'Social Studies', 'Computer Science', 'Physical Education'];

$classes = $db->query(
    "SELECT idClasses, name, weekdays, periods_per_day, start_time, end_time,
            break_after_period, break_minutes
       FROM classes WHERE is_active = 1 AND start_time IS NOT NULL ORDER BY name"
)->fetchAll(PDO::FETCH_ASSOC);

$staffByClass = [];
foreach ($db->query("SELECT idClasses, idStaff FROM staff_class")->fetchAll(PDO::FETCH_ASSOC) as $r) {
    $staffByClass[(int) $r['idClasses']][] = (int) $r['idStaff'];
}
$anyStaff = $db->query("SELECT idStaff FROM staff LIMIT 40")->fetchAll(PDO::FETCH_COLUMN);

$db->beginTransaction();

// Retire the old rows rather than deleting: flag = 0 is how this schema hides things.
$db->exec("UPDATE subject SET flag = 0 WHERE flag = 1");
$db->exec("DELETE FROM class_timetable");

$insSubject = $db->prepare(
    "INSERT INTO subject (name, idStaff, idClasses, type, flag, creation_date, update_date)
     VALUES (:n, :st, :c, 1, 1, NOW(), NOW())"
);
$insSlot = $db->prepare(
    "INSERT INTO class_timetable
        (idClass, idStaff, idSubject, day_of_week, period_number, start_time, end_time, subject)
     VALUES (:c, :s, :subj, :d, :p, :st, :et, :name)"
);

$subjectRows = 0;
$slotRows    = 0;

foreach ($classes as $class) {
    $cid    = (int) $class['idClasses'];
    $senior = (bool) preg_match('/Grade (6|7|8|9|10)/', $class['name']);
    $list   = $senior ? SENIOR : PRIMARY;
    $staff  = ($staffByClass[$cid] ?? []) ?: $anyStaff;   // ?? first: ?: alone warns on a missing key

    $subjectIds = [];
    foreach ($list as $i => $subjectName) {
        $insSubject->execute([
            ':n'  => $subjectName,
            ':st' => $staff ? $staff[$i % count($staff)] : null,
            ':c'  => $cid,
        ]);
        $subjectIds[] = ['id' => (int) $db->lastInsertId(), 'name' => $subjectName,
                         'staff' => $staff ? $staff[$i % count($staff)] : null];
        $subjectRows++;
    }

    $days    = ClassScheduleService::weekdays($class);
    $periods = array_values(array_filter(
        ClassScheduleService::periods($class),
        static fn(array $p): bool => !$p['is_break']
    ));

    foreach ($days as $dayIndex => $day) {
        foreach ($periods as $slotIndex => $slot) {
            // Rotate so no day repeats the same lesson order as the one before it.
            $s = $subjectIds[($dayIndex * count($periods) + $slotIndex) % count($subjectIds)];
            $insSlot->execute([
                ':c'    => $cid,
                ':s'    => $s['staff'],
                ':subj' => $s['id'],
                ':d'    => $day,
                ':p'    => $slot['period'],
                ':st'   => $slot['start'] . ':00',
                ':et'   => $slot['end'] . ':00',
                ':name' => $s['name'],
            ]);
            $slotRows++;
        }
    }
}

$db->commit();
printf("  %d classes · %d subjects · %d timetable slots\n", count($classes), $subjectRows, $slotRows);
