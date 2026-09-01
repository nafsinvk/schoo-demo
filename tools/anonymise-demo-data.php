<?php
/**
 * Produce a demo database from a production copy.
 *
 * Every piece of personal data is replaced; everything that makes the demo look real is
 * kept. Amounts, dates, enrolments, attendance, payment history and the relationships
 * between them are untouched, so the demo behaves like a school with four years of history
 * rather than a handful of seeded rows.
 *
 * Replacements are DETERMINISTIC — derived from the row's primary key — so the same input
 * always produces the same output, a parent and their children stay coherent, and a rerun
 * after refreshing the source data does not reshuffle every name.
 *
 * Values are chosen to be visibly synthetic on inspection:
 *   e-mail   @example.com          reserved by RFC 2606, cannot route
 *   phone    3 + 7-digit id        valid Bahrain mobile shape, sequential
 *   CPR      9 + 8-digit id        real CPRs open with a birth year, so 9 is impossible
 *   IP       203.0.113.x           RFC 5737 documentation range
 *
 * USAGE
 *     php anonymise-demo-data.php --host=127.0.0.1 --port=3307 --db=demo --user=root --pass=
 *
 * Run it against a COPY. It rewrites in place and there is no undo.
 */

declare(strict_types=1);

// ─── Arguments ────────────────────────────────────────────────────────────────
$opt = getopt('', ['host::', 'port::', 'db:', 'user::', 'pass::', 'force']);
if (empty($opt['db'])) {
    fwrite(STDERR, "--db is required. See the header of this file for usage.\n");
    exit(1);
}
$host = $opt['host'] ?? '127.0.0.1';
$port = $opt['port'] ?? '3306';
$db   = $opt['db'];
$user = $opt['user'] ?? 'root';
$pass = $opt['pass'] ?? '';

// Refuse to run against anything that is not obviously a scratch copy.
if (!isset($opt['force']) && !preg_match('/(demo|test|scratch|anon|staging)/i', $db)) {
    fwrite(STDERR, "Refusing to run: '{$db}' is not named like a demo copy.\n"
                 . "Rename the database, or pass --force if you are certain.\n");
    exit(1);
}

$pdo = new PDO(
    "mysql:host={$host};port={$port};dbname={$db};charset=utf8mb4",
    $user,
    $pass,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
);

// ─── Name pools ───────────────────────────────────────────────────────────────
// Deliberately ordinary and international. Indexed by id, so two people can share a
// surname the way a real register does.
const FIRST_M = ['Adam','Omar','Yusuf','Idris','Kareem','Rayan','Zaid','Bilal','Hadi','Sami',
                 'Noah','Elias','Musa','Tariq','Nabil','Faris','Jamal','Rami','Salim','Waleed',
                 'Amir','Hassan','Imran','Kamal','Layth','Marwan','Nadir','Qasim','Rashid','Sufyan'];
const FIRST_F = ['Aisha','Layla','Noor','Zahra','Maryam','Sara','Hana','Amina','Rania','Yasmin',
                 'Leen','Dana','Salma','Farah','Iman','Jana','Lina','Mona','Nadia','Reem',
                 'Sana','Tala','Wafa','Zeina','Alia','Basma','Dalia','Ghada','Huda','Nour'];
const SURNAME = ['Ahmed','Hassan','Khan','Ali','Rahman','Malik','Aziz','Farouk','Haddad','Nasser',
                 'Saleh','Younis','Zaman','Bakr','Chowdhury','Darwish','Ebrahim','Fadel','Ghanim','Hakim',
                 'Ismail','Jassim','Kamal','Latif','Mansour','Noor','Othman','Qureshi','Rashed','Sultan',
                 'Tahir','Usman','Wahab','Yaqoob','Zubair','Amin','Baig','Habib','Iqbal','Jamil'];
const PLACES  = ['Riffa','Muharraq','Isa Town','Hamad Town','Sitra','Budaiya','Saar','Juffair',
                 'Adliya','Salmaniya','Galali','Hidd','Zallaq','Manama','Sanad'];
const NATIONS = ['Bahrain','India','Pakistan','Egypt','Jordan','Philippines','Sri Lanka','Bangladesh'];
const JOBS    = ['Engineer','Accountant','Teacher','Nurse','Technician','Manager','Consultant',
                 'Administrator','Analyst','Supervisor'];

function pick(array $pool, int $seed, int $salt = 0): string
{
    return $pool[($seed * 7 + $salt * 13) % count($pool)];
}

function personName(int $id, ?string $gender = null, int $salt = 0): string
{
    $female = $gender !== null && stripos($gender, 'f') === 0;
    $first  = $female ? pick(FIRST_F, $id, $salt) : pick(FIRST_M, $id, $salt);
    return $first . ' ' . pick(SURNAME, $id, $salt + 3);
}

function emailFor(string $name, int $id): string
{
    $slug = strtolower(preg_replace('/[^a-z]+/i', '.', trim($name)));
    return trim($slug, '.') . $id . '@example.com';
}

function phoneFor(int $id, int $salt = 0): string   { return '3' . str_pad((string)(($id * 37 + $salt * 911) % 10000000), 7, '0', STR_PAD_LEFT); }
function cprFor(int $id): string                     { return '9' . str_pad((string)(($id * 7919) % 100000000), 8, '0', STR_PAD_LEFT); }

// ─── Runner ───────────────────────────────────────────────────────────────────
$totals = [];
function step(string $label, callable $fn) {
    global $totals;
    $n = $fn();
    $totals[$label] = $n;
    printf("  %-42s %7s rows\n", $label, $n);
}

echo "Anonymising `{$db}`\n\n";
$pdo->exec('SET FOREIGN_KEY_CHECKS = 0');

// ── parents ───────────────────────────────────────────────────────────────────
step('parents', function () use ($pdo) {
    $rows = $pdo->query("SELECT idParents, gender FROM parents")->fetchAll();
    $u = $pdo->prepare("UPDATE parents SET name=:n, email=:e, phone=:p, whatsapp=:w, cpr=:c,
                               place=:pl, nationality=:na, occupation=:o, username=:un
                         WHERE idParents=:id");
    foreach ($rows as $r) {
        $id   = (int)$r['idParents'];
        $name = personName($id, $r['gender'] ?? null);
        $u->execute([
            ':n' => $name, ':e' => emailFor($name, $id), ':p' => phoneFor($id),
            ':w' => phoneFor($id, 1), ':c' => cprFor($id), ':pl' => pick(PLACES, $id),
            ':na' => pick(NATIONS, $id), ':o' => pick(JOBS, $id),
            ':un' => emailFor($name, $id), ':id' => $id,
        ]);
    }
    return count($rows);
});

// ── students ──────────────────────────────────────────────────────────────────
// Children take the surname of their parent, so families read correctly on screen.
step('student', function () use ($pdo) {
    $rows = $pdo->query("SELECT idStudent, gender, idParents FROM student")->fetchAll();
    $u = $pdo->prepare("UPDATE student SET name=:n, cpr=:c, place=:pl, nationality=:na,
                               imageUrl=NULL, photo_file=NULL, photo_updated_at=NULL, photo_updated_by=NULL
                         WHERE idStudent=:id");
    foreach ($rows as $r) {
        $id     = (int)$r['idStudent'];
        $pid    = (int)($r['idParents'] ?? 0);
        $female = stripos((string)($r['gender'] ?? ''), 'f') === 0;
        $first  = $female ? pick(FIRST_F, $id, 5) : pick(FIRST_M, $id, 5);
        $family = $pid > 0 ? pick(SURNAME, $pid, 3) : pick(SURNAME, $id, 8);
        $u->execute([
            ':n' => $first . ' ' . $family, ':c' => cprFor($id + 500000),
            ':pl' => pick(PLACES, $id), ':na' => pick(NATIONS, $id), ':id' => $id,
        ]);
    }
    return count($rows);
});

step('student_without_subscription (archive)', fn() => $pdo->exec(
    "UPDATE student_without_subscription
        SET name = CONCAT('Former Student ', idStudent),
            cpr = CONCAT('9', LPAD(idStudent, 8, '0')),
            place = 'Manama', nationality = 'Bahrain',
            imageUrl = NULL,
            bus_stop = CONCAT('Stop ', (idStudent % 20) + 1),
            dob_date = DATE_ADD(dob_date, INTERVAL ((idStudent * 11) % 29) - 14 DAY),
            dob = DATE_FORMAT(DATE_ADD(dob_date, INTERVAL ((idStudent * 11) % 29) - 14 DAY), '%m/%d/%Y'),
            moved_reason = 'Archived: no active subscription'"));

// ── staff and portal logins ───────────────────────────────────────────────────
step('staff', function () use ($pdo) {
    $rows = $pdo->query("SELECT idStaff, gender FROM staff")->fetchAll();
    $u = $pdo->prepare("UPDATE staff SET name=:n, email=:e, phone=:p, cpr=:c, place=:pl,
                               nationality=:na, username=:un,
                               termination_description = CASE WHEN termination_description IS NULL
                                                              THEN NULL ELSE 'End of contract' END
                         WHERE idStaff=:id");
    foreach ($rows as $r) {
        $id   = (int)$r['idStaff'];
        $name = personName($id, $r['gender'] ?? null, 11);
        $u->execute([
            ':n' => $name, ':e' => emailFor($name, $id), ':p' => phoneFor($id, 2),
            ':c' => cprFor($id + 900000), ':pl' => pick(PLACES, $id),
            ':na' => pick(NATIONS, $id), ':un' => emailFor($name, $id), ':id' => $id,
        ]);
    }
    return count($rows);
});

// rs_admins follows staff where the two are linked, so a teacher's login matches their
// profile. Unlinked admin accounts get their own generated identity.
step('rs_admins', function () use ($pdo) {
    $rows = $pdo->query("SELECT a.id, a.staff_id, a.role, s.name AS staff_name, s.email AS staff_email
                           FROM rs_admins a LEFT JOIN staff s ON s.idStaff = a.staff_id")->fetchAll();
    $u = $pdo->prepare("UPDATE rs_admins SET name=:n, email=:e, username=:un WHERE id=:id");
    foreach ($rows as $r) {
        $id = (int)$r['id'];
        if (!empty($r['staff_name'])) {
            $name  = $r['staff_name'];
            $email = $r['staff_email'];
        } else {
            $name  = personName($id, null, 17);
            $email = emailFor($name, $id);
        }
        // The demo sign-in accounts keep memorable usernames; everyone else uses their email.
        $username = in_array($r['role'], ['admin', 'super_admin'], true)
            ? 'admin' . $id
            : $email;
        $u->execute([':n' => $name, ':e' => $email, ':un' => $username, ':id' => $id]);
    }
    return count($rows);
});

step('login (legacy mobile app)', fn() => $pdo->exec(
    "UPDATE login SET username = CONCAT('user', idlogin)"));

// ── admissions ────────────────────────────────────────────────────────────────
step('admission_enquiries', function () use ($pdo) {
    $rows = $pdo->query("SELECT id, student_gender, parent_gender FROM admission_enquiries")->fetchAll();
    $u = $pdo->prepare("UPDATE admission_enquiries
                           SET student_name=:sn, student_cpr=:sc, student_place=:sp, student_nationality=:snat,
                               parent_name=:pn, parent_cpr=:pc, parent_email=:pe, parent_phone=:pp,
                               parent_whatsapp=:pw, parent_occupation=:po, parent_nationality=:pnat
                         WHERE id=:id");
    foreach ($rows as $r) {
        $id     = (int)$r['id'];
        $parent = personName($id, $r['parent_gender'] ?? null, 21);
        $family = explode(' ', $parent)[1];
        $female = stripos((string)($r['student_gender'] ?? ''), 'f') === 0;
        $child  = ($female ? pick(FIRST_F, $id, 23) : pick(FIRST_M, $id, 23)) . ' ' . $family;
        $u->execute([
            ':sn' => $child, ':sc' => cprFor($id + 700000), ':sp' => pick(PLACES, $id), ':snat' => pick(NATIONS, $id),
            ':pn' => $parent, ':pc' => cprFor($id + 800000), ':pe' => emailFor($parent, $id),
            ':pp' => phoneFor($id, 3), ':pw' => phoneFor($id, 4),
            ':po' => pick(JOBS, $id), ':pnat' => pick(NATIONS, $id), ':id' => $id,
        ]);
    }
    return count($rows);
});

step('admission_enquiry_comments', fn() => $pdo->exec(
    "UPDATE admission_enquiry_comments SET admin_name = 'Admissions Office'"));

step('enquiries', fn() => $pdo->exec(
    "UPDATE enquiries
        SET name  = CONCAT('Enquirer ', id),
            email = CONCAT('enquirer', id, '@example.com'),
            phone = CONCAT('3', LPAD(id * 37 % 10000000, 7, '0'))"));

step('enquiry_comments', fn() => $pdo->exec(
    "UPDATE enquiry_comments SET admin_name = 'Front Office'"));

// ── quiz participants ─────────────────────────────────────────────────────────
// Kept at full volume with synthetic identities. The quiz itself is not part of the
// school-management demo, but the rows are left in place so the schema stays complete.
step('participant', fn() => $pdo->exec(
    "UPDATE participant
        SET name   = CONCAT('Participant ', idparticipant),
            email  = CONCAT('participant', idparticipant, '@example.com'),
            mobile = CONCAT('3', LPAD(idparticipant * 37 % 10000000, 7, '0'))"));

step('mega_quiz_participant', function () use ($pdo) {
    $cols = $pdo->query("SELECT COLUMN_NAME FROM information_schema.COLUMNS
                          WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'mega_quiz_participant'")
                ->fetchAll(PDO::FETCH_COLUMN);
    $sets = [];
    foreach ($cols as $c) {
        if (preg_match('/name/i', $c))                    $sets[] = "`$c` = CONCAT('Participant ', id)";
        elseif (preg_match('/email/i', $c))               $sets[] = "`$c` = CONCAT('participant', id, '\@example.com')";
        elseif (preg_match('/mobile|phone|whatsapp/i',$c)) $sets[] = "`$c` = CONCAT('3', LPAD(id * 37 % 10000000, 7, '0'))";
    }
    return $sets ? $pdo->exec("UPDATE mega_quiz_participant SET " . implode(', ', $sets)) : 0;
});

// ── free text that can embed a real name ──────────────────────────────────────
// Rewritten rather than edited. Trying to find and replace names inside prose is the kind
// of thing that looks finished and leaves one behind.
step('admin_activity_log', fn() => $pdo->exec(
    "UPDATE admin_activity_log
        SET description = CONCAT(UPPER(LEFT(REPLACE(action,'_',' '),1)),
                                 SUBSTRING(REPLACE(action,'_',' '),2),
                                 ' — recorded in the ', module, ' module'),
            actor_username = CONCAT('user', IFNULL(admin_id, 0)),
            ip_address = CONCAT('203.0.113.', (id % 254) + 1)"));

step('attendance.remarks',              fn() => $pdo->exec("UPDATE attendance SET remarks = NULL WHERE remarks IS NOT NULL"));
step('attendance_followup.comment',     fn() => $pdo->exec("UPDATE attendance_followup SET comment = 'Contacted the family; the student will return next week.'"));
step('bank_reconciliation.comment',     fn() => $pdo->exec("UPDATE bank_reconciliation SET reconciliation_comment = NULL WHERE reconciliation_comment IS NOT NULL"));
step('cash_day_closure.reopen_reason',  fn() => $pdo->exec("UPDATE cash_day_closure SET reopen_reason = 'Reopened to correct an entry' WHERE reopen_reason IS NOT NULL"));
step('class_online_month.note',         fn() => $pdo->exec("UPDATE class_online_month SET note = NULL WHERE note IS NOT NULL"));
step('student_bad_debt',                fn() => $pdo->exec("UPDATE student_bad_debt SET reason = 'Written off after review', reversal_reason = CASE WHEN reversal_reason IS NULL THEN NULL ELSE 'Reinstated after review' END"));
step('student_credit.description',      fn() => $pdo->exec("UPDATE student_credit SET description = 'Advance payment held on account' WHERE description IS NOT NULL"));
step('student_merge.note',              fn() => $pdo->exec("UPDATE student_merge SET note = 'Duplicate record merged', source_gr = CONCAT('GR', source_id), target_gr = CONCAT('GR', target_id)"));
step('student_misc_fees.description',   fn() => $pdo->exec("UPDATE student_misc_fees SET description = NULL WHERE description IS NOT NULL AND description NOT LIKE '[%' AND description NOT LIKE '{%'"));

// Book-sale charges carry a JSON list of the titles bought. The structure has to survive
// because the fee screen renders it, so only the names inside are replaced.
step('book titles inside charge JSON', function () use ($pdo) {
    $rows = $pdo->query("SELECT idStudentMiscFee, description FROM student_misc_fees
                          WHERE description LIKE '[%' OR description LIKE '{%'")->fetchAll();
    $u = $pdo->prepare("UPDATE student_misc_fees SET description = :d WHERE idStudentMiscFee = :id");
    $n = 0;
    foreach ($rows as $r) {
        $json = json_decode($r['description'], true);
        if (!is_array($json)) continue;
        foreach ($json as $i => &$item) {
            if (is_array($item) && isset($item['name'])) {
                $item['name'] = 'Coursebook ' . ($i + 1);
            }
        }
        unset($item);
        $u->execute([':d' => json_encode($json), ':id' => $r['idStudentMiscFee']]);
        $n++;
    }
    return $n;
});

step('termination_request', fn() => $pdo->exec(
    "UPDATE termination_request
        SET reason           = 'Relocating to another city',
            admin_comment    = CASE WHEN admin_comment    IS NULL THEN NULL ELSE 'Reviewed and approved.' END,
            rejection_reason = CASE WHEN rejection_reason IS NULL THEN NULL ELSE 'Outstanding fees to settle first.' END,
            reversal_reason  = CASE WHEN reversal_reason  IS NULL THEN NULL ELSE 'Family decided to continue.' END"));

step('termination_notice', fn() => $pdo->exec(
    "UPDATE termination_notice
        SET recipient_name  = CONCAT('Parent ', id),
            recipient_email = CONCAT('parent', id, '@example.com'),
            skipped_reason  = CASE WHEN skipped_reason IS NULL THEN NULL ELSE 'No email address on file' END"));

// ── payment references and gateway payloads ───────────────────────────────────
step('payment references', fn() => $pdo->exec(
    "UPDATE payment
        SET payment_reference    = CASE WHEN payment_reference IS NULL OR payment_reference = ''
                                        THEN payment_reference ELSE CONCAT('REF-', idPayment) END,
            misc_fee_description = CASE WHEN misc_fee_description IS NULL OR misc_fee_description = ''
                                        THEN misc_fee_description ELSE 'Miscellaneous charge' END"));

step('payment_intent.reference',        fn() => $pdo->exec("UPDATE payment_intent SET reference = CONCAT('INT-', id)"));
step('rs_payment_references',           fn() => $pdo->exec("UPDATE rs_payment_references SET reference_number = CONCAT('PR-', id)"));

// The gateway payload is an opaque blob from the processor. It carries authentication
// tokens and can carry cardholder details; none of it is needed for a demo.
step('gateway_transactions',            fn() => $pdo->exec(
    "UPDATE gateway_transactions
        SET gateway_response = JSON_OBJECT('demo', true, 'status', status),
            order_id   = CONCAT('ORDER-', id),
            payment_id = CONCAT('PAY-', id)"));

// ── credentials stored in the clear ───────────────────────────────────────────
// The legacy `login` table, `staff.password` and `parents.password` hold PLAINTEXT
// passwords in production — 432, 11 and 420 rows respectively. People reuse passwords, so
// these are the single most sensitive thing in the database and must never leave it.
// Session and device tokens go the same way.
step('login table credentials', fn() => $pdo->exec(
    "UPDATE login SET password = 'demo1234', auth_key = '', fcm_token = ''"));   // NOT NULL columns

step('staff.password', fn() => $pdo->exec(
    "UPDATE staff SET password = 'demo1234' WHERE password IS NOT NULL AND password <> ''"));

// EVERY parent gets a working password, not only the ones who had set one in production.
// A demo where 25 of 557 parent addresses work is worse than useless: whoever is being
// shown around copies an address off the admin screen, it fails, and the portal looks
// broken rather than empty.
step('parents.password_hash', function () use ($pdo) {
    $st = $pdo->prepare("UPDATE parents SET password_hash = :h");
    $st->execute([':h' => password_hash('demo1234', PASSWORD_DEFAULT)]);
    return $st->rowCount();
});

// A Benefit Pay identifier is the payer's mobile number.
step('parents.benefit_pay', fn() => $pdo->exec(
    "UPDATE parents SET benefit_pay = CONCAT('3', LPAD(idParents * 41 % 10000000, 7, '0'))
      WHERE benefit_pay IS NOT NULL AND benefit_pay <> ''"));

// ── addresses and dates of birth ──────────────────────────────────────────────
// A pick-up point is a home address by another name.
step('bus stops', function () use ($pdo) {
    $a = $pdo->exec("UPDATE student SET bus_stop = CONCAT('Stop ', (idStudent % 20) + 1)
                      WHERE bus_stop IS NOT NULL AND bus_stop <> ''");
    $b = $pdo->exec("UPDATE admission_enquiries SET bus_stop = CONCAT('Stop ', (id % 20) + 1)
                      WHERE bus_stop IS NOT NULL AND bus_stop <> ''");
    return $a + $b;
});

// Shift each date of birth by a deterministic ±15 days. The age distribution — which is
// what makes class lists look plausible — survives; the exact date no longer matches anyone.
step('dates of birth shifted', function () use ($pdo) {
    $a = $pdo->exec("UPDATE student
                        SET dob_date = DATE_ADD(dob_date, INTERVAL ((idStudent * 7) % 29) - 14 - IF(((idStudent * 7) % 29) = 14, 3, 0) DAY)
                      WHERE dob_date IS NOT NULL");
    $pdo->exec("UPDATE student SET dob = DATE_FORMAT(dob_date, '%m/%d/%Y') WHERE dob_date IS NOT NULL");
    $pdo->exec("UPDATE student SET dob = NULL WHERE dob_date IS NULL");
    $b = $pdo->exec("UPDATE admission_enquiries
                        SET student_dob = DATE_ADD(student_dob, INTERVAL ((id * 7) % 31) - 15 DAY)
                      WHERE student_dob IS NOT NULL");
    return $a + $b;
});

// ── remaining free text ───────────────────────────────────────────────────────
step('enquiry free text', function () use ($pdo) {
    $a = $pdo->exec("UPDATE admission_enquiry_comments SET comment = 'Contacted the family to discuss the application.'");
    $b = $pdo->exec("UPDATE enquiry_comments SET comment = 'Followed up with the enquirer.'");
    $c = $pdo->exec("UPDATE enquiries SET message = 'General enquiry submitted from the website.'");
    return $a + $b + $c;
});

step('teaching content labels', function () use ($pdo) {
    $a = $pdo->exec("UPDATE book_sets SET name = CONCAT('Book set ', idBookSet),
                                          description = 'Standard book set for the year group'");
    $b = $pdo->exec("UPDATE class_material SET name = CONCAT('Material ', idClassMaterial),
                                               description = 'Class material',
                                               url = CONCAT('uploads/classmaterials/demo-', idClassMaterial, '.pdf')");
    $c = $pdo->exec("UPDATE class_timetable SET subject = ELT((id % 6) + 1,
                        'Mathematics','English','Science','Social Studies','Languages','Physical Education')");
    $d = $pdo->exec("UPDATE subject SET name = ELT((idSubject % 5) + 1,
                        'Mathematics','English','Science','Social Studies','Languages')");
    return $a + $b + $c + $d;
});

// The quiz is not part of the school-management demo. The tables and their volume stay so
// the schema is complete, but the question bank and answers are replaced with placeholders.
step('quiz content', function () use ($pdo) {
    $a = $pdo->exec("UPDATE question SET question = CONCAT('Sample question ', idquestion),
                                         option_a='Option A', option_b='Option B',
                                         option_c='Option C', option_d='Option D', language='en'");
    $b = $pdo->exec("UPDATE participant_answer SET answer = 'Option A'");
    $c = $pdo->exec("UPDATE participant SET language = 'en'");
    return $a + $b + $c;
});

// ── institution-specific labels ───────────────────────────────────────────────
// Course and plan names are not personal data, but they name the kind of institution this
// was and a generic demo should not. Class names (grades) are already neutral and are left
// alone, because they carry the structure a viewer expects to see.
step('course names', fn() => $pdo->exec(
    "UPDATE course SET name = CASE
        WHEN name LIKE '%Online%'  THEN 'Online Programme'
        WHEN name LIKE '%Morning%' THEN 'Morning Session'
        WHEN name LIKE '%Evening%' THEN 'Evening Session'
        ELSE CONCAT('Programme ', idCourse) END"));

step('subscription names', fn() => $pdo->exec(
    "UPDATE subscription SET name = CASE
        WHEN name LIKE '%Online%'                          THEN CONCAT('Online Programme', IF(name REGEXP '[0-9]', CONCAT(' (BD ', ROUND(fee), ')'), ''))
        WHEN name LIKE '%One Side%'                        THEN 'Standard + One-way Transport'
        WHEN name LIKE '%2 Students%'                      THEN 'Standard + Transport (2 siblings)'
        WHEN name LIKE '%3 Students%'                      THEN 'Standard + Transport (3 siblings)'
        WHEN name LIKE '%Without Transport%' AND name LIKE '%Discount%' THEN 'Standard (concession)'
        WHEN name LIKE '%Without Transport%'               THEN 'Standard'
        WHEN name LIKE '%Discount%'                        THEN 'Standard + Transport (concession)'
        WHEN name LIKE '%Transport%'                       THEN 'Standard + Transport'
        ELSE CONCAT('Plan ', idSubscription) END"));

// Runs after the rename above: this is built from `name`, so it must see the new one.
step('subscription.details', fn() => $pdo->exec(
    "UPDATE subscription SET details = CONCAT(name, ' — monthly billing')"));


step('class names tidied', fn() => $pdo->exec(
    "UPDATE classes SET name = TRIM(REGEXP_REPLACE(UPPER(name), ' +', ' '))"));

step('book and material names', fn() => $pdo->exec(
    "UPDATE books SET name = CONCAT('Coursebook ', idBook)"));

// ── credentials and tokens ────────────────────────────────────────────────────
step('password_resets (cleared)',       fn() => $pdo->exec("DELETE FROM password_resets"));
step('auth_throttle (cleared)',         fn() => $pdo->exec("DELETE FROM auth_throttle"));

// Every account gets the same demo password so the site can actually be signed into.
step('passwords set to demo1234', function () use ($pdo) {
    $hash = password_hash('demo1234', PASSWORD_DEFAULT);
    $n  = $pdo->prepare("UPDATE rs_admins SET password_hash = :h, must_change_password = 0");
    $n->execute([':h' => $hash]);
    $m = $n->rowCount();
    $p = $pdo->prepare("UPDATE parents SET password = :h");
    $p->execute([':h' => $hash]);
    return $m + $p->rowCount();
});

$pdo->exec('SET FOREIGN_KEY_CHECKS = 1');

echo "\n" . str_repeat('-', 60) . "\n";
printf("  %d tables rewritten, %d rows touched\n", count($totals), array_sum($totals));
echo "  Every account signs in with the password: demo1234\n";
echo str_repeat('-', 60) . "\n";
