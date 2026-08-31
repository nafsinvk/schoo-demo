<?php

namespace App\Services;

use PDO;

/**
 * Warns before a registration is onboarded as a brand-new student when that child is
 * already on the roll.
 *
 * DuplicateStudentService finds duplicates after the fact — two GR numbers that already
 * exist. This is the same problem caught one step earlier: a family re-registers through
 * the website, an admin onboards the form without recognising the name, and the child
 * picks up a second GR number along with a second set of subscriptions and fees.
 *
 * Read-only. It ranks candidates and states why each was matched; the decision, and the
 * onboarding itself, stay with the admin. Name comparison is delegated to
 * DuplicateStudentService so both screens agree on what counts as the same name.
 */
class RegistrationDuplicateService
{
    /** Ordered strongest first; the best single signal sets the row's confidence. */
    public const CERTAIN  = 'certain';
    public const LIKELY   = 'likely';
    public const POSSIBLE = 'possible';

    private const RANK = [self::CERTAIN => 3, self::LIKELY => 2, self::POSSIBLE => 1];

    /** More than this many candidates and the panel stops being a warning and becomes noise. */
    private const MAX_CANDIDATES = 6;

    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    /**
     * Existing students that this registration might be a repeat of.
     *
     * @param array $reg A row from admission_enquiries.
     * @return array<int,array> Candidates, strongest first.
     */
    public function candidatesFor(array $reg): array
    {
        $studentCpr = self::digits($reg['student_cpr'] ?? '');
        $parentCpr  = self::digits($reg['parent_cpr'] ?? '');
        $phones     = array_values(array_unique(array_filter([
            self::phone($reg['parent_phone'] ?? ''),
            self::phone($reg['parent_whatsapp'] ?? ''),
        ])));
        $email      = strtolower(trim((string)($reg['parent_email'] ?? '')));
        $name       = (string)($reg['student_name'] ?? '');
        $dob        = $reg['student_dob'] ?? null;

        // Nothing identifying on the form means nothing to match on. Returning early
        // avoids a scan that could only produce noise.
        if ($studentCpr === '' && $parentCpr === '' && !$phones && $email === '' && trim($name) === '') {
            return [];
        }

        $rows = $this->fetchCandidateRows($studentCpr, $parentCpr, $phones, $email, $name);

        $out = [];
        foreach ($rows as $r) {
            $signals    = [];
            $confidence = null;

            $rowStudentCpr = self::digits($r['cpr'] ?? '');
            if ($studentCpr !== '' && $rowStudentCpr !== '' && $rowStudentCpr === $studentCpr) {
                $signals[]  = 'Same student CPR';
                $confidence = self::CERTAIN;
            }

            $agreement = DuplicateStudentService::nameAgreement($name, (string)$r['name']);

            // A shared date of birth turns a name match from a coincidence into the
            // same child; on its own it is just a birthday two pupils happen to share.
            $sameDob = !empty($dob) && !empty($r['dob_date'])
                       && substr((string)$dob, 0, 10) === substr((string)$r['dob_date'], 0, 10);

            if ($agreement === 'identical' && $sameDob) {
                $signals[]  = 'Same name and date of birth';
                $confidence = self::CERTAIN;
            }

            $parentSignals = [];
            foreach ($phones as $p) {
                if ($p !== '' && (self::phone($r['parent_phone'] ?? '') === $p
                              || self::phone($r['parent_whatsapp'] ?? '') === $p)) {
                    $parentSignals[] = 'Same parent phone';
                    break;
                }
            }
            if ($email !== '' && strtolower(trim((string)($r['parent_email'] ?? ''))) === $email) {
                $parentSignals[] = 'Same parent email';
            }
            if ($parentCpr !== '' && self::digits($r['parent_cpr'] ?? '') === $parentCpr) {
                $parentSignals[] = 'Same parent CPR';
            }

            if ($parentSignals) {
                $signals = array_merge($signals, $parentSignals);
                // Same family plus a name that agrees is the ordinary re-registration.
                // Same family with a different name is far more likely to be a sibling.
                if ($confidence === null) {
                    $confidence = in_array($agreement, ['identical', 'likely'], true)
                        ? self::LIKELY
                        : self::POSSIBLE;
                }
                if ($agreement === 'different') {
                    $signals[] = 'Different given name — may be a sibling';
                }
            }

            if ($confidence === null && $agreement === 'identical') {
                $signals[]  = 'Same student name';
                $confidence = self::POSSIBLE;
            }

            if ($confidence === null) {
                continue;   // matched the broad SQL net but nothing actually agrees
            }

            $out[] = [
                'idStudent'   => (int)$r['idStudent'],
                'gRNumber'    => $r['gRNumber'],
                'name'        => $r['name'],
                'cpr'         => $r['cpr'],
                'dob'         => $r['dob_date'],
                'status'      => $r['status'],
                'parent_name' => $r['parent_name'],
                'parent_phone'=> $r['parent_phone'],
                'class_name'  => $r['class_name'],
                'confidence'  => $confidence,
                'signals'     => array_values(array_unique($signals)),
            ];
        }

        usort($out, static fn(array $a, array $b): int =>
            [self::RANK[$b['confidence']], count($b['signals'])]
            <=> [self::RANK[$a['confidence']], count($a['signals'])]);

        return array_slice($out, 0, self::MAX_CANDIDATES);
    }

    /**
     * Other registration forms that look like the same child.
     *
     * Distinct from candidatesFor(): nobody has been onboarded yet, so there is no
     * student record to find. A family submitting the website form twice is common, and
     * onboarding both forms creates two students just as surely as onboarding a repeat
     * of someone already enrolled.
     *
     * Registrations already onboarded are reported too — that is precisely the case
     * where admitting this form would duplicate a live student.
     *
     * @return array<int,array>
     */
    public function matchingRegistrationsFor(array $reg): array
    {
        $id         = (int)($reg['id'] ?? 0);
        $studentCpr = self::digits($reg['student_cpr'] ?? '');
        $phones     = array_values(array_unique(array_filter([
            self::phone($reg['parent_phone'] ?? ''),
            self::phone($reg['parent_whatsapp'] ?? ''),
        ])));
        $name = (string)($reg['student_name'] ?? '');
        $dob  = $reg['student_dob'] ?? null;

        if ($studentCpr === '' && !$phones && trim($name) === '') {
            return [];
        }

        $rows = $this->db->query(
            "SELECT id, student_name, student_cpr, student_dob, parent_name, parent_phone,
                    parent_whatsapp, status, onboarded_student_id, created_at
               FROM admission_enquiries
              WHERE id <> " . $id
        )->fetchAll(PDO::FETCH_ASSOC);

        $out = [];
        foreach ($rows as $r) {
            $signals    = [];
            $confidence = null;

            $rowCpr = self::digits($r['student_cpr'] ?? '');
            if ($studentCpr !== '' && $rowCpr !== '' && $rowCpr === $studentCpr) {
                $signals[]  = 'Same student CPR';
                $confidence = self::CERTAIN;
            }

            $agreement = DuplicateStudentService::nameAgreement($name, (string)$r['student_name']);
            $sameDob   = !empty($dob) && !empty($r['student_dob'])
                         && substr((string)$dob, 0, 10) === substr((string)$r['student_dob'], 0, 10);

            if ($agreement === 'identical' && $sameDob) {
                $signals[]  = 'Same name and date of birth';
                $confidence = self::CERTAIN;
            }

            $samePhone = false;
            foreach ($phones as $p) {
                if (self::phone($r['parent_phone'] ?? '') === $p || self::phone($r['parent_whatsapp'] ?? '') === $p) {
                    $samePhone = true;
                    break;
                }
            }

            if ($samePhone) {
                $signals[] = 'Same parent phone';
                if ($confidence === null) {
                    $confidence = in_array($agreement, ['identical', 'likely'], true)
                        ? self::LIKELY
                        : self::POSSIBLE;
                }
                if ($agreement === 'different') {
                    $signals[] = 'Different given name — may be a sibling';
                }
            } elseif ($confidence === null && $agreement === 'identical') {
                $signals[]  = 'Same student name';
                $confidence = self::POSSIBLE;
            }

            if ($confidence === null) {
                continue;
            }

            $out[] = [
                'id'                   => (int)$r['id'],
                'student_name'         => $r['student_name'],
                'student_cpr'          => $r['student_cpr'],
                'parent_name'          => $r['parent_name'],
                'parent_phone'         => $r['parent_phone'],
                'status'               => $r['status'],
                'onboarded_student_id' => $r['onboarded_student_id'] ? (int)$r['onboarded_student_id'] : null,
                'created_at'           => $r['created_at'],
                'confidence'           => $confidence,
                'signals'              => array_values(array_unique($signals)),
            ];
        }

        usort($out, static fn(array $a, array $b): int =>
            [self::RANK[$b['confidence']], $b['id']] <=> [self::RANK[$a['confidence']], $a['id']]);

        return array_slice($out, 0, self::MAX_CANDIDATES);
    }

    /**
     * The strongest confidence across both kinds of match, or null for none.
     * Used to badge rows in the list without rendering every candidate.
     */
    public function verdictFor(array $reg): ?string
    {
        $best = null;
        foreach ([$this->candidatesFor($reg), $this->matchingRegistrationsFor($reg)] as $set) {
            if ($set && ($best === null || self::RANK[$set[0]['confidence']] > self::RANK[$best])) {
                $best = $set[0]['confidence'];
            }
        }

        return $best;
    }

    /**
     * Verdicts for a page of registrations, keyed by registration id.
     *
     * Rows are re-read in full here rather than scored as passed in. The list query
     * selects only what the table displays — no CPR, date of birth or WhatsApp number —
     * and scoring that subset produced a weaker verdict on the list than the same
     * registration got on its own detail page. Callers can hand over any subset; the
     * answer is always computed from the complete record.
     *
     * @param array<int,array> $registrations
     * @return array<int,string>
     */
    public function verdictsFor(array $registrations): array
    {
        $ids = array_values(array_filter(array_map(
            static fn($r) => (int)($r['id'] ?? 0),
            $registrations
        )));

        if (!$ids) {
            return [];
        }

        $in   = implode(',', $ids);   // integers only, cast above
        $full = $this->db->query("SELECT * FROM admission_enquiries WHERE id IN ($in)")
                         ->fetchAll(PDO::FETCH_ASSOC);

        $out = [];
        foreach ($full as $reg) {
            $v = $this->verdictFor($reg);
            if ($v !== null) {
                $out[(int)$reg['id']] = $v;
            }
        }

        return $out;
    }

    /**
     * Casts a wide net in SQL, then scores in PHP. The name half has to be loose — the
     * whole point is catching spellings that do not match exactly — so precision comes
     * from the scoring above rather than from the WHERE clause.
     */
    private function fetchCandidateRows(string $studentCpr, string $parentCpr, array $phones, string $email, string $name): array
    {
        $where  = [];
        $params = [];

        if ($studentCpr !== '') {
            $where[] = "REGEXP_REPLACE(COALESCE(s.cpr,''), '[^0-9]', '') = :scpr";
            $params[':scpr'] = $studentCpr;
        }
        if ($parentCpr !== '') {
            $where[] = "REGEXP_REPLACE(COALESCE(p.cpr,''), '[^0-9]', '') = :pcpr";
            $params[':pcpr'] = $parentCpr;
        }
        if ($email !== '') {
            $where[] = "LOWER(TRIM(COALESCE(p.email,''))) = :pemail";
            $params[':pemail'] = $email;
        }
        foreach ($phones as $i => $ph) {
            // Compare on the last 8 digits so 973-prefixed and bare numbers still meet.
            // Two placeholders per phone, not one reused: PDO runs with emulated prepares
            // off, and native prepares reject the same named parameter twice.
            $where[] = "(RIGHT(REGEXP_REPLACE(COALESCE(p.phone,''), '[^0-9]', ''), 8) = :ph{$i}
                     OR RIGHT(REGEXP_REPLACE(COALESCE(p.whatsapp,''), '[^0-9]', ''), 8) = :phw{$i})";
            $params[":ph{$i}"]  = substr($ph, -8);
            $params[":phw{$i}"] = substr($ph, -8);
        }

        // First name only: enough to pull the row in, and tolerant of a changed surname.
        $first = DuplicateStudentService::normaliseName($name);
        $first = explode(' ', trim($first))[0] ?? '';
        if (strlen($first) >= 3) {
            $where[] = "LOWER(s.name) LIKE :fname";
            $params[':fname'] = '%' . $first . '%';
        }

        if (!$where) {
            return [];
        }

        $sql = "
            SELECT s.idStudent, s.gRNumber, s.name, s.cpr, s.dob_date, s.status,
                   p.name  AS parent_name,
                   p.phone AS parent_phone,
                   p.whatsapp AS parent_whatsapp,
                   p.email AS parent_email,
                   p.cpr   AS parent_cpr,
                   (SELECT c.name
                      FROM student_class sc
                      JOIN classes c ON c.idClasses = sc.idClasses
                     WHERE sc.idStudent = s.idStudent
                     ORDER BY COALESCE(sc.endDate, '9999-12-31') DESC, sc.year DESC
                     LIMIT 1) AS class_name
              FROM student s
              LEFT JOIN parents p ON p.idParents = s.idParents
             WHERE s.flag = 1
               AND s.merged_into IS NULL
               AND (" . implode(' OR ', $where) . ")
             LIMIT 60
        ";

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    private static function digits(?string $v): string
    {
        return preg_replace('/\D/', '', (string)$v) ?? '';
    }

    private static function phone(?string $v): string
    {
        $d = self::digits($v);

        return strlen($d) >= 8 ? substr($d, -8) : '';
    }
}
