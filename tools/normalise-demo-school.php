<?php
/**
 * Turns the demo into a normal school.
 *
 * The anonymised data came from a tuition centre: classes named "5TH GRADE EVENING BATCH"
 * meeting twice a week, several of them at four in the morning once the anonymiser had
 * shifted the clock. None of that reads as a school to somebody being shown the product.
 *
 * This renames classes to grades and sections, puts them on the school week, and gives
 * each a real teaching day. It touches `classes` only — students, enrolments, fees and
 * attendance are untouched, so every existing figure still adds up.
 *
 * Sections follow the batches that were already there: morning → A, evening → B,
 * online → C, which keeps three distinct groups per grade.
 *
 * Run order: this, then seed-demo-subjects.php.
 *
 * Written as PHP rather than SQL because .gitignore excludes *.sql to keep database
 * dumps out of the repository, and this is a script that belongs in it.
 */
require __DIR__ . '/../vendor/autoload.php';
Dotenv\Dotenv::createImmutable(dirname(__DIR__))->load();

use App\Config\Database;

$db   = Database::getConnection();
$name = (string) ($_ENV['DB_NAME'] ?? '');
if (!preg_match('/(demo|test|scratch|anon|staging)/i', $name)) {
    fwrite(STDERR, "Refusing to run against '{$name}' — this renames every class.\n");
    exit(1);
}

const RENAMES = [
    '1ST GRADE MORNING BATCH' => 'Grade 1A', '1ST GRADE EVENING BATCH' => 'Grade 1B', '1ST GRADE ONLINE' => 'Grade 1C',
    '2ND GRADE MORNING BATCH' => 'Grade 2A', '2ND GRADE EVENING BATCH' => 'Grade 2B', '2ND GRADE ONLINE' => 'Grade 2C',
    '3RD GRADE MORNING BATCH' => 'Grade 3A', '3RD GRADE EVENING BATCH' => 'Grade 3B', '3RD GRADE ONLINE' => 'Grade 3C',
    '4TH GRADE MORNING BATCH' => 'Grade 4A', '4TH GRADE EVENING BATCH' => 'Grade 4B', '4TH GRADE ONLINE' => 'Grade 4C',
    '5TH GRADE MORNING BATCH' => 'Grade 5A', '5TH GRADE EVENING BATCH' => 'Grade 5B', '5TH GRADE ONLINE' => 'Grade 5C',
    '6TH GRADE MORNING BATCH' => 'Grade 6A', '6TH GRADE EVENING BATCH' => 'Grade 6B', '6TH GRADE ONLINE' => 'Grade 6C',
    '7TH GRADE MORNING BATCH' => 'Grade 7A', '7TH GRADE EVENING BATCH' => 'Grade 7B', '7TH GRADE ONLINE' => 'Grade 7C',
    // "Lower" and "Higher" were the centre's two senior tiers.
    'LOWER MORNING BATCH'     => 'Grade 8A', 'LOWER EVENING BATCH'     => 'Grade 8B', 'LOWER ONLINE'     => 'Grade 8C',
    'HIGHER MORNING BATCH'    => 'Grade 9A', 'HIGHER EVENING BATCH'    => 'Grade 9B', 'HIGHER ONLINE'    => 'Grade 9C',
    '1ST GRADE'               => 'Reception',
    'CRE'                     => 'Grade 10',
];

/* Primary years finish earlier and have fewer, longer periods than the senior grades.
   True of real schools, and it demonstrates that the setting is per class. */
const PRIMARY = ['start' => '07:45:00', 'end' => '13:30:00', 'periods' => 6, 'breakAfter' => 3, 'breakMins' => 20];
const SENIOR  = ['start' => '07:45:00', 'end' => '14:15:00', 'periods' => 7, 'breakAfter' => 4, 'breakMins' => 30];

$db->beginTransaction();

$rename = $db->prepare('UPDATE classes SET name = :new WHERE name = :old AND is_active = 1');
$renamed = 0;
foreach (RENAMES as $old => $new) {
    $rename->execute([':old' => $old, ':new' => $new]);
    $renamed += $rename->rowCount();
}

$schedule = $db->prepare(
    "UPDATE classes SET weekdays = '7,1,2,3,4', start_time = :s, end_time = :e,
            periods_per_day = :p, break_after_period = :ba, break_minutes = :bm
      WHERE idClasses = :id"
);

$applied = 0;
foreach ($db->query("SELECT idClasses, name FROM classes WHERE is_active = 1")->fetchAll() as $c) {
    $senior = (bool) preg_match('/Grade (6|7|8|9|10)/', $c['name']);
    $d = $senior ? SENIOR : PRIMARY;
    $schedule->execute([
        ':s' => $d['start'], ':e' => $d['end'], ':p' => $d['periods'],
        ':ba' => $d['breakAfter'], ':bm' => $d['breakMins'], ':id' => $c['idClasses'],
    ]);
    $applied++;
}

$db->commit();
printf("  %d classes renamed · %d given a school day (Sunday to Thursday)\n", $renamed, $applied);
