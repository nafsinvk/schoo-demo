<?php

namespace App\Services;

use PDO;

/**
 * Finds people entered into the system more than once — the same child under two GR
 * numbers — and reports what each copy is carrying.
 *
 * Read-only. It groups candidates, scores how strongly the names agree, and works out
 * which copy holds the history, but it never decides on the office's behalf and never
 * writes anything.
 */
class DuplicateStudentService
{
    /**
     * Every table that hangs off a student, so "is this copy empty?" is answered from
     * the schema rather than from memory.
     */
    private const STUDENT_TABLES = [
        'student_subscription'         => 'idStudent',
        'payment'                      => 'student_id',
        'attendance'                   => 'idStudent',
        'student_class'                => 'idStudent',
        'student_misc_fees'            => 'idStudent',
        'student_credit'               => 'idStudent',
        'rs_receipts'                  => 'student_id',
        'payment_intent'               => 'student_id',
        'class_material'               => 'idStudent',
        'termination_request'          => 'idStudent',
        'student_without_subscription' => 'idStudent',
    ];

    /**
     * An archive of records parked by an earlier cleanup, not live history. A copy whose
     * only trace is a row here has nothing that needs merging.
     */
    private const ARCHIVE_TABLE = 'student_without_subscription';

    private const AGREEMENT_RANK = ['identical' => 3, 'likely' => 2, 'possible' => 1, 'different' => 0];

    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    /**
     * @return array<int,array{reason:string,agreement:string,records:array,keep:int,needs_merge:bool}>
     */
    public function findGroups(): array
    {
        $groups = [];

        foreach (['cpr' => 'same CPR', 'gRNumber' => 'same GR'] as $col => $label) {
            $sql = "SELECT `$col` AS k, GROUP_CONCAT(idStudent ORDER BY idStudent) AS ids
                      FROM student
                     WHERE flag = 1 AND `$col` IS NOT NULL AND TRIM(`$col`) NOT IN ('', '.')
                     GROUP BY `$col` HAVING COUNT(*) > 1";

            foreach ($this->db->query($sql)->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $groups[] = [
                    'reason' => $label . ' ' . $r['k'],
                    'ids'    => array_map('intval', explode(',', (string)$r['ids'])),
                ];
            }
        }

        $report = [];
        $seen = [];

        foreach ($groups as $g) {
            $key = implode(',', $g['ids']);
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;

            $records = array_map(fn(int $id) => $this->describe($id), $g['ids']);

            // The weakest pairing sets the group's confidence: one clearly different name
            // is enough to make the whole group a judgement call rather than a duplicate.
            $agreement = 'identical';
            foreach ($records as $i => $a) {
                foreach ($records as $j => $b) {
                    if ($j <= $i) {
                        continue;
                    }
                    $pair = self::nameAgreement((string)$a['name'], (string)$b['name']);
                    if (self::AGREEMENT_RANK[$pair] < self::AGREEMENT_RANK[$agreement]) {
                        $agreement = $pair;
                    }
                }
            }

            $keep = self::keeper($records);
            $needsMerge = false;
            foreach ($records as $r) {
                if ((int)$r['idStudent'] !== $keep && $r['rows_total'] > 0) {
                    $needsMerge = true;
                }
            }

            $report[] = [
                'reason'      => $g['reason'],
                'agreement'   => $agreement,
                'records'     => $records,
                'keep'        => $keep,
                'needs_merge' => $needsMerge,
            ];
        }

        // Certain duplicates first, sibling look-alikes last.
        usort($report, static function (array $a, array $b): int {
            return [self::AGREEMENT_RANK[$b['agreement']], $b['needs_merge'] ? 1 : 0, $a['reason']]
               <=> [self::AGREEMENT_RANK[$a['agreement']], $a['needs_merge'] ? 1 : 0, $b['reason']];
        });

        return $report;
    }

    /** @return array{groups:int,records:int,needs_merge:int,retire:int} */
    public function summarise(array $report): array
    {
        $records = 0;
        $merge = 0;
        foreach ($report as $g) {
            $records += count($g['records']);
            if ($g['needs_merge']) {
                $merge++;
            }
        }

        return [
            'groups'      => count($report),
            'records'     => $records,
            'needs_merge' => $merge,
            'retire'      => count($report) - $merge,
        ];
    }

    /** Everything one row of the report needs about a single student record. */
    private function describe(int $id): array
    {
        $s = $this->db->prepare(
            "SELECT idStudent, gRNumber, name, cpr, idParents, creation_date FROM student WHERE idStudent = :id"
        );
        $s->execute([':id' => $id]);
        $row = $s->fetch(PDO::FETCH_ASSOC) ?: [];

        $counts = [];
        $total = 0;
        foreach (self::STUDENT_TABLES as $table => $col) {
            try {
                $st = $this->db->prepare("SELECT COUNT(*) FROM `$table` WHERE `$col` = :id");
                $st->execute([':id' => $id]);
                $n = (int)$st->fetchColumn();
            } catch (\Throwable $e) {
                $n = 0;   // table absent on this deployment
            }

            if ($n > 0) {
                $counts[$table] = $n;
                if ($table !== self::ARCHIVE_TABLE) {
                    $total += $n;
                }
            }
        }

        $st = $this->db->prepare("SELECT COALESCE(SUM(amount), 0) FROM payment WHERE student_id = :id AND flag = 1");
        $st->execute([':id' => $id]);
        $row['paid'] = round((float)$st->fetchColumn(), 3);

        // Live subscriptions are what actually drive billing, so a duplicate with one is
        // still generating arrears no matter what the student record says.
        $st = $this->db->prepare("SELECT COUNT(*) FROM student_subscription WHERE idStudent = :id AND flag = 1");
        $st->execute([':id' => $id]);
        $row['live_subs'] = (int)$st->fetchColumn();

        $row['counts'] = $counts;
        $row['rows_total'] = $total;
        $row['archived'] = isset($counts[self::ARCHIVE_TABLE]);

        return $row;
    }

    /** The copy carrying the most history is the one to keep. */
    public static function keeper(array $records): int
    {
        usort($records, static fn($a, $b) =>
            [$b['rows_total'], $b['paid'], $a['idStudent']] <=> [$a['rows_total'], $a['paid'], $b['idStudent']]);

        return (int)$records[0]['idStudent'];
    }

    public static function normaliseName(string $s): string
    {
        $s = strtolower(trim(preg_replace('/[^a-z ]/i', ' ', $s)));

        return preg_replace('/\s+/', ' ', $s);
    }

    /**
     * How strongly two names suggest the same child.
     *
     * A shared CPR is not proof: siblings are routinely entered under one parent's
     * number, and placeholders get reused. Names are not proof either — the same child
     * appears as "AAYISHA SHANZE" and "Aysha shanze". So this scores rather than decides.
     *
     * Given names carry the signal; a shared family name does not, which is what
     * separates "Mohammed Qais Pathan" / "Mohammed Qais Afzal Pathan" (one child) from
     * "Hayaa Abdul wahid" / "Abdullah Abdul wahid" (two).
     *
     * @return string identical | likely | possible | different
     */
    public static function nameAgreement(string $a, string $b): string
    {
        $a = self::normaliseName($a);
        $b = self::normaliseName($b);

        if ($a === '' || $b === '') {
            return 'possible';
        }
        if ($a === $b) {
            return 'identical';
        }

        $ta = array_values(array_filter(explode(' ', $a)));
        $tb = array_values(array_filter(explode(' ', $b)));
        $firstA = $ta[0] ?? '';
        $firstB = $tb[0] ?? '';

        $close = static fn(string $x, string $y): bool =>
            $x !== '' && $y !== ''
            && levenshtein($x, $y) <= max(1, (int)floor(min(strlen($x), strlen($y)) / 4));

        $firstMatches = $firstA === $firstB || $close($firstA, $firstB);
        $shared = count(array_intersect($ta, $tb));

        if ($firstMatches && ($shared >= 2 || str_contains($a, $b) || str_contains($b, $a))) {
            return 'likely';
        }
        if ($firstMatches) {
            return 'possible';
        }

        // Different given names under one CPR is the sibling pattern.
        return 'different';
    }
}
