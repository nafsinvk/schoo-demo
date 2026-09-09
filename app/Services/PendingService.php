<?php

namespace App\Services;

use PDO;

class PendingService
{
    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    /**
     * Raw expected months (used for detail).
     */
    /**
     * The earliest month the fee engine will ever generate an obligation for.
     *
     * This is a business decision, not a technical limit. 221 subscriptions start
     * before it (the earliest on 10 Jun 2022), and moving the floor back to
     * 2022-06-01 would surface a further 207 unpaid months worth about BHD 2,029.
     * Those pre-2023 fees were presumably settled outside the system, which is why
     * the floor exists — but if they were not, that money is invisible today.
     * Change this only with a decision from the office, and re-check the totals.
     */
    private const BILLING_FLOOR = '2023-01-01';

    /** Months the centre does not teach or charge for. */
    private const NON_BILLABLE_MONTHS = '7, 8';

    /**
     * Arrears are only chased for students who were still with the centre on or after
     * this date. Anyone whose last subscription ended before it is treated as closed
     * business and kept off the pending list, however their balance reads.
     */
    private const ARREARS_ACTIVE_SINCE = '2023-06-01';

    private function basePendingQuery(?int $studentId = null): string
    {
        $sql = "
            SELECT
                ss.idStudent,
                ss.idStudentSubscription,
                ss.idSubscription AS plan_id,
                sub.name AS subscription_name,
                -- Effective fee: subtract transport component when the class is online that month.
                -- MAX(com.id) collapses multiple student_class rows (class-change history)
                -- into a single row per (subscription, year, month).
                -- Bill from the fee agreed at enrolment, not the plan's current price.
                -- Reading sub.fee live meant that editing a plan silently re-priced every
                -- unpaid month in the past. COALESCE keeps pre-snapshot rows working.
                CASE
                    WHEN MAX(com.id) IS NOT NULL AND sub.has_transport = 1
                        THEN COALESCE(ss.fee_snapshot, sub.fee)
                             - COALESCE(ss.transport_fee_snapshot, sub.transport_fee)
                    ELSE COALESCE(ss.fee_snapshot, sub.fee)
                END AS fee,
                -- Whether this plan attracts VAT. The fee above stays net either way;
                -- tax is added by the caller, never baked into the arrears arithmetic.
                sub.is_taxable,
                CASE WHEN MAX(com.id) IS NOT NULL THEN 1 ELSE 0 END AS is_online_month,
                YEAR(d.dt) AS year,
                MONTH(d.dt) AS month,
                CASE 
                    WHEN d.dt > LAST_DAY(NOW()) THEN 1
                    ELSE 0
                END AS is_advance
            FROM (
                SELECT DATE_ADD('" . self::BILLING_FLOOR . "', INTERVAL n.n MONTH) AS dt
                FROM (
                   SELECT a.N + b.N * 10 AS n
                   FROM (SELECT 0 AS N UNION ALL SELECT 1 UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL SELECT 4 
                         UNION ALL SELECT 5 UNION ALL SELECT 6 UNION ALL SELECT 7 UNION ALL SELECT 8 UNION ALL SELECT 9) a
                   CROSS JOIN (SELECT 0 AS N UNION ALL SELECT 1 UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL SELECT 4 
                               UNION ALL SELECT 5 UNION ALL SELECT 6 UNION ALL SELECT 7 UNION ALL SELECT 8 UNION ALL SELECT 9) b
                   ORDER BY n
                ) n
                WHERE DATE_ADD('" . self::BILLING_FLOOR . "', INTERVAL n.n MONTH) <= DATE_ADD(NOW(), INTERVAL 10 YEAR)
            ) d
            JOIN student_subscription ss 
              ON d.dt BETWEEN ss.commencingDate 
              AND COALESCE(ss.endDate, DATE_ADD(NOW(), INTERVAL 10 YEAR))
            JOIN subscription sub ON ss.idSubscription = sub.idSubscription
            -- Join ALL flag=1 class assignment rows for this subscription.
            -- Multiple rows are collapsed by the GROUP BY below, so no fan-out occurs.
            LEFT JOIN student_class sc
              ON sc.idStudentSubscription = ss.idStudentSubscription
             AND sc.flag = 1
            -- Check whether that class was marked online for this month/year
            LEFT JOIN class_online_month com
              ON com.idClass = sc.idClasses
             AND com.month  = MONTH(d.dt)
             AND com.year   = YEAR(d.dt)
            WHERE ss.flag = 1
              AND sub.flag = 1
              AND MONTH(d.dt) NOT IN (" . self::NON_BILLABLE_MONTHS . ")
        ";

        if ($studentId !== null) {
            $sql .= " AND ss.idStudent = :student_id";
        }

        // GROUP BY ensures exactly one row per (subscription, year, month)
        // regardless of how many student_class rows the subscription has.
        $sql .= "
            GROUP BY
                ss.idStudent,
                ss.idStudentSubscription,
                ss.idSubscription,
                ss.fee_snapshot,
                ss.transport_fee_snapshot,
                sub.name,
                sub.fee,
                sub.transport_fee,
                sub.has_transport,
                d.dt
        ";

        return $sql;
    }

    /**
     * Payments rolled up per (student, plan, year, month).
     *
     * A month has to be matched against every subscription the student holds on that
     * same plan, not just one of them. Six students carry duplicate subscription rows
     * for the same plan and period — a data-entry artefact — and a payment recorded
     * against one of the duplicates settles the month for all of them. Matching on
     * idStudentSubscription alone left those months looking unpaid.
     *
     * For the overwhelming majority, who hold one subscription per plan, this is
     * exactly equivalent to the old subscription-level match.
     */
    private function paidMonthsSubquery(): string
    {
        return "
            SELECT ss.idStudent, ss.idSubscription AS plan_id, p.year, p.month,
                   -- Net, not gross. The fee this is subtracted from is exclusive of
                   -- VAT, so crediting the gross would shrink the arrears by the tax the
                   -- parent paid on top. net_amount is NULL on every pre-VAT row, where
                   -- gross and net are the same number, so this is a no-op until VAT is
                   -- switched on.
                   SUM(COALESCE(p.net_amount, p.amount)) AS paid_total,
                   -- Is this month closed?
                   --
                   -- A row with fee_due NULL settles the month outright. That is every
                   -- payment made before partial collection existed, and every later one
                   -- that cleared its charge, so the historical meaning is preserved
                   -- exactly: 3,838 months were settled for less than the plan fee and
                   -- must stay settled.
                   --
                   -- Only when every row carries a fee_due does the amount decide, and
                   -- then the month closes once the payments reach it.
                   CASE
                       WHEN SUM(p.fee_due IS NULL) > 0 THEN 1
                       WHEN SUM(p.amount) >= MAX(p.fee_due) - 0.0005 THEN 1
                       ELSE 0
                   END AS is_settled
              FROM payment p
              JOIN student_subscription ss ON ss.idStudentSubscription = p.idStudentSubscription
             WHERE p.flag = 1
               AND p.type = 1
               AND p.payment_type = 'subscription'
             GROUP BY ss.idStudent, ss.idSubscription, p.year, p.month
        ";
    }

    /**
     * What is still owed on a month, given what has already been put against it.
     *
     * Wrapped in GREATEST so an overpaid month can never contribute a negative amount
     * to a total, and rounded because BHD carries three decimals.
     */
    private const REMAINING_FEE = "GREATEST(0, ROUND(MAX(e.fee) - COALESCE(MAX(paid.paid_total), 0), 3))";

    /** Months still open: never paid at all, or paid only in part. */
    private const UNSETTLED = "COALESCE(paid.is_settled, 0) = 0";

    /**
     * Written-off months, joined so every pending query can filter on them.
     *
     * Reversed rows are absent, so a restored month behaves as if it had never been
     * written off.
     */
    private function badDebtSubquery(): string
    {
        return "
            SELECT idStudent, plan_id, year, month
              FROM student_bad_debt
             WHERE reversed_at IS NULL AND month IS NOT NULL
        ";
    }

    /**
     * The filter that keeps written-off debt out of the receivables by default.
     *
     * Every consumer of this service inherits it — the dashboard, the pending list, the
     * student page, the teacher's chasing list and the WhatsApp reminders — which is the
     * point: they cannot disagree about what is still collectable.
     *
     * @param string $mode exclude (default) | only | all
     */
    private function badDebtClause(array $filters): string
    {
        $mode = \App\Models\BadDebt::mode($filters['bad_debt'] ?? null);

        if ($mode === \App\Models\BadDebt::ALL) {
            return '';
        }

        return $mode === \App\Models\BadDebt::ONLY
            ? ' AND bd.idStudent IS NOT NULL'
            : ' AND bd.idStudent IS NULL';
    }

    /** The LEFT JOIN the clause above depends on. Always present, so the SQL stays one shape. */
    private function badDebtJoin(): string
    {
        return "
            LEFT JOIN (" . $this->badDebtSubquery() . ") bd
                   ON bd.idStudent = e.idStudent
                  AND bd.plan_id   = e.plan_id
                  AND bd.year      = e.year
                  AND bd.month     = e.month
        ";
    }

    /**
     * Aggregated pending info (used for list & count).
     * Note: Excludes future advance fees to match the behavior of getStudentPendingFees
     */
    /**
     * Named parameters the period filter needs, or an empty array when it is not in use.
     * Callers merge these into whatever they already bind.
     */
    private function periodParams(array $filters): array
    {
        $params = [];
        if (!empty($filters['period_from'])) {
            $params[':period_from'] = $filters['period_from'];
        }
        if (!empty($filters['period_to'])) {
            $params[':period_to'] = $filters['period_to'];
        }
        return $params;
    }

    /**
     * Restricts which unpaid MONTHS are counted, so the office can ask
     * "what is outstanding for this term?" rather than only ever seeing all time.
     * Bound as parameters, never interpolated.
     */
    private function periodClause(array $filters): string
    {
        $clause = '';
        if (!empty($filters['period_from'])) {
            $clause .= " AND STR_TO_DATE(CONCAT(e.year, '-', e.month, '-01'), '%Y-%m-%d') >= :period_from";
        }
        if (!empty($filters['period_to'])) {
            $clause .= " AND STR_TO_DATE(CONCAT(e.year, '-', e.month, '-01'), '%Y-%m-%d') <= :period_to";
        }
        return $clause;
    }

    private function getExpectedFeesSubquery(array $filters = []): string
    {
        // Inner query collapses duplicate subscriptions so a calendar month on one plan
        // is charged once. Genuine dual enrolment (e.g. an offline batch AND Online
        // Madrassa) has two different plan_ids and is still charged twice, correctly.
        return "
            SELECT
                d.idStudent,
                SUM(d.fee) AS total_pending_amount,
                COUNT(*) AS pending_months_count,
                GROUP_CONCAT(
                    CONCAT(DATE_FORMAT(CONCAT(d.year, '-', d.month, '-01'), '%b'), '(', d.year, ')')
                    ORDER BY d.year, d.month
                    SEPARATOR ', '
                ) AS pending_months_list
            FROM (
                SELECT
                    e.idStudent,
                    e.plan_id,
                    e.year,
                    e.month,
                    " . self::REMAINING_FEE . " AS fee
                FROM (" . $this->basePendingQuery() . ") e
                LEFT JOIN (" . $this->paidMonthsSubquery() . ") paid
                       ON paid.idStudent = e.idStudent
                      AND paid.plan_id   = e.plan_id
                      AND paid.year      = e.year
                      AND paid.month     = e.month
            " . $this->badDebtJoin() . "
                WHERE " . self::UNSETTLED . $this->badDebtClause($filters) . "
                  AND e.is_advance = 0
                  " . $this->periodClause($filters) . $this->deliveryClause($filters) . "
                GROUP BY e.idStudent, e.plan_id, e.year, e.month
            ) d
            GROUP BY d.idStudent
        ";
    }

    /**
     * Per-student totals for a known set of students, in one query.
     *
     * The teacher's pending page asked the engine once per student — 33 round trips for
     * one class, 0.96s of it. This answers the same question for the whole list at once
     * in about a quarter of the time, using the identical subquery so the figures cannot
     * differ from the student page.
     *
     * @param array<int,int> $studentIds
     * @return array<int,array{total:float,months:int,months_list:string}> keyed by student id
     */
    public function totalsForStudents(array $studentIds, array $filters = []): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $studentIds))));
        if (!$ids) {
            return [];
        }

        $in = implode(',', $ids);   // integers only, cast above

        $sql = "
            SELECT d.idStudent,
                   ROUND(SUM(d.fee), 3) AS total,
                   COUNT(*) AS months,
                   GROUP_CONCAT(CONCAT(DATE_FORMAT(CONCAT(d.year,'-',d.month,'-01'), '%b'), ' ', d.year)
                                ORDER BY d.year, d.month SEPARATOR ', ') AS months_list
            FROM (
                SELECT e.idStudent, e.plan_id, e.year, e.month, " . self::REMAINING_FEE . " AS fee
                FROM (" . $this->basePendingQuery() . ") e
                LEFT JOIN (" . $this->paidMonthsSubquery() . ") paid
                       ON paid.idStudent = e.idStudent
                      AND paid.plan_id   = e.plan_id
                      AND paid.year      = e.year
                      AND paid.month     = e.month
            " . $this->badDebtJoin() . "
                WHERE " . self::UNSETTLED . $this->badDebtClause($filters) . "
                  AND e.is_advance = 0
                  AND e.idStudent IN ($in)
                GROUP BY e.idStudent, e.plan_id, e.year, e.month
            ) d
            GROUP BY d.idStudent
        ";

        $rows = $this->db->query($sql)->fetchAll(PDO::FETCH_ASSOC);

        $out = [];
        foreach ($rows as $r) {
            $out[(int)$r['idStudent']] = [
                'total'       => round((float)$r['total'], 3),
                'months'      => (int)$r['months'],
                'months_list' => (string)$r['months_list'],
            ];
        }

        return $out;
    }

    /**
     * Total still owed for months falling inside a date range.
     *
     * The dashboard used to compute this with its own copy of the month-generation
     * query, which had drifted: it read the plan's live fee instead of the snapshot,
     * ignored the online-month transport deduction, and matched payments per
     * subscription so duplicate subscriptions were counted twice. Routing it through
     * the same query as everything else keeps the dashboard and the pending list
     * telling the same story.
     */
    /**
     * @param array $filters Accepts bad_debt (exclude|only|all) like every other pending
     *                       surface. Defaults to excluding written-off debt, which is what
     *                       the dashboard headline should show.
     */
    public function getPendingTotalForPeriod(string $startDate, string $endDate, array $filters = []): float
    {
        $sql = "
            SELECT COALESCE(SUM(d.fee), 0)
            FROM (
                SELECT e.idStudent, e.plan_id, e.year, e.month, " . self::REMAINING_FEE . " AS fee
                FROM (" . $this->basePendingQuery() . ") e
                LEFT JOIN (" . $this->paidMonthsSubquery() . ") paid
                       ON paid.idStudent = e.idStudent
                      AND paid.plan_id   = e.plan_id
                      AND paid.year      = e.year
                      AND paid.month     = e.month
            " . $this->badDebtJoin() . "
                WHERE " . self::UNSETTLED . $this->badDebtClause($filters) . "
                  AND e.is_advance = 0
                  AND STR_TO_DATE(CONCAT(e.year, '-', e.month, '-01'), '%Y-%m-%d')
                      BETWEEN :startDate AND :endDate
                GROUP BY e.idStudent, e.plan_id, e.year, e.month
            ) d
        ";

        $stmt = $this->db->prepare($sql);
        $stmt->execute([':startDate' => $startDate, ':endDate' => $endDate]);

        return (float)$stmt->fetchColumn();
    }

    /** The course that is taught online; every other course is classroom teaching. */
    public const ONLINE_COURSE_ID = 2;

    public const DELIVERY_ONLINE  = 'online';
    public const DELIVERY_OFFLINE = 'offline';
    public const DELIVERY_BOTH    = 'both';

    /**
     * Normalises whatever arrived in the query string.
     *
     * Defaults to offline: that is the bulk of the school, and it is what the office
     * works through when chasing fees.
     */
    public static function delivery($value): string
    {
        return in_array($value, [self::DELIVERY_ONLINE, self::DELIVERY_OFFLINE, self::DELIVERY_BOTH], true)
            ? $value
            : self::DELIVERY_OFFLINE;
    }

    /**
     * Restricts the months to online or to classroom teaching.
     *
     * Applied per subscription rather than per joined class row. The outer queries join
     * every class a student has ever sat in, so testing there counted a student with
     * class-change history in both buckets at once: offline and online came to 508
     * students against a true 470. Deciding on the subscription that owns the month
     * makes the two options partition the months and the money exactly.
     *
     * Returns nothing unless a caller explicitly asks. The dashboard supplies its own
     * default; every other caller — the student page, receipts, reminders, the teacher
     * portal — passes no delivery and must keep seeing all of a student's months.
     *
     * A subscription counts as online when any class on it belongs to the online course;
     * offline therefore means "not online", which keeps the 171 students who hold a
     * subscription with no class link at all on the default list instead of silently
     * dropping them out of the chase.
     */
    private function deliveryClause(array $filters): string
    {
        $mode = $filters['delivery'] ?? null;

        // Evaluated per (student, plan) — the same grain the months are grouped to.
        // Testing the individual subscription row left a 4-month, BHD 28 overlap: six
        // students carry duplicate subscription rows on one plan, and where those rows
        // point at different classes the month satisfied online and offline at once.
        $isOnline = "EXISTS (SELECT 1
                               FROM student_subscription ssd
                               JOIN student_class scd
                                 ON scd.idStudentSubscription = ssd.idStudentSubscription
                                AND scd.flag = 1
                               JOIN classes cd ON cd.idClasses = scd.idClasses
                              WHERE ssd.idStudent      = e.idStudent
                                AND ssd.idSubscription = e.plan_id
                                AND cd.idCourse = " . self::ONLINE_COURSE_ID . ")";

        if ($mode === self::DELIVERY_ONLINE) {
            return " AND $isOnline";
        }
        if ($mode === self::DELIVERY_OFFLINE) {
            return " AND NOT $isOnline";
        }

        return '';
    }

    /**
     * Filters - Apply dynamic filters to queries.
     */
    private function applyFilters(string &$sql, array $filters, array &$params): void
    {
        if (!empty($filters['class_id'])) {
            $sql .= " AND sc.idClasses = :class_id";
            $params[':class_id'] = $filters['class_id'];
        }

        // Single search field for name, phone, or GR number
        if (!empty($filters['search'])) {
            $searchValue = '%' . $filters['search'] . '%';
            $sql .= " AND (s.name LIKE :search_name OR s.gRNumber LIKE :search_gr OR p.phone LIKE :search_phone OR COALESCE(p.whatsapp, '') LIKE :search_whatsapp)";
            $params[':search_name'] = $searchValue;
            $params[':search_gr'] = $searchValue;
            $params[':search_phone'] = $searchValue;
            $params[':search_whatsapp'] = $searchValue;
        }

        if (!empty($filters['parent_id'])) {
            $sql .= " AND p.idParents = :parent_id";
            $params[':parent_id'] = $filters['parent_id'];
        }

        if (!empty($filters['student_id'])) {
            $sql .= " AND s.idStudent = :student_id";
            $params[':student_id'] = $filters['student_id'];
        }
    }

    /**
     * Detailed pending for one student.
     * @param int $studentId
     * @param bool $includeFuture If false (default), excludes future advance fees (months after current month)
     */
    /**
     * @param array $filters accepts 'bad_debt' => exclude|only|all. Defaults to excluding
     *                       written-off months, so no caller has to remember to.
     */
    public function getStudentPendingFees(int $studentId, bool $includeFuture = false, array $filters = []): array
    {
        $futureFilter = $includeFuture ? "" : "AND e.is_advance = 0";
        
        // Mirrors getExpectedFeesSubquery() exactly, so the student page and the
        // pending list can never disagree: match payments across same-plan siblings,
        // then charge each (plan, month) once.
        $sql = "
            SELECT
                e.month AS month_num,
                DATE_FORMAT(CONCAT(e.year, '-', e.month, '-01'), '%M') AS month_name,
                MAX(e.subscription_name) AS subscription_name,
                " . self::REMAINING_FEE . " AS fee_amount,
                e.year,
                -- The plan a month belongs to. Charges are keyed on (student, plan,
                -- year, month) everywhere else, so a write-off needs it too.
                e.plan_id,
                MIN(e.idStudentSubscription) AS idStudentSubscription,
                MAX(e.is_advance) AS is_advance,
                MAX(e.is_online_month) AS is_online_month,
                MAX(e.is_taxable) AS is_taxable,
                COUNT(*) AS duplicate_charges
            FROM (" . $this->basePendingQuery($studentId) . ") e
            LEFT JOIN (" . $this->paidMonthsSubquery() . ") paid
                   ON paid.idStudent = e.idStudent
                  AND paid.plan_id   = e.plan_id
                  AND paid.year      = e.year
                  AND paid.month     = e.month
            " . $this->badDebtJoin() . "
            WHERE " . self::UNSETTLED . $this->badDebtClause($filters) . "
              $futureFilter
            GROUP BY e.idStudent, e.plan_id, e.year, e.month
            ORDER BY e.year, e.month, subscription_name
        ";

        $stmt = $this->db->prepare($sql);
        $stmt->execute([':student_id' => $studentId]);

        return $this->withTax($stmt->fetchAll());
    }

    /**
     * Prices each open month: what is owed, the VAT on it, and the total to collect.
     *
     * Done here rather than in SQL so the arrears arithmetic — which is the delicate part
     * and is exercised by every report — keeps working in exactly one currency: net. The
     * three added keys are additive; fee_amount keeps its existing meaning, so nothing
     * that reads these rows today changes behaviour.
     */
    private function withTax(array $rows): array
    {
        foreach ($rows as &$row) {
            $calc = TaxService::on(
                (float) $row['fee_amount'],
                (int) ($row['is_taxable'] ?? 0) === 1
            );
            $row['tax_rate']    = $calc['rate'];
            $row['tax_amount']  = $calc['tax'];
            $row['total_due']   = $calc['total'];
        }
        // The reference from the loop outlives it and would alias the last element on the
        // next foreach over this array.
        unset($row);

        return $rows;
    }

    /**
     * Whether the student is still enrolled, has lapsed, or was withdrawn.
     * Arrears do not disappear when a student leaves, so the list shows all three and
     * labels them rather than silently dropping the last two.
     */
    private function studentStatusExpression(): string
    {
        return "
            CASE
                WHEN EXISTS (
                    SELECT 1 FROM student_subscription a
                     WHERE a.idStudent = s.idStudent AND a.flag = 1
                       AND a.commencingDate <= CURDATE()
                       AND (a.endDate IS NULL OR a.endDate >= CURDATE())
                ) THEN 'active'
                WHEN EXISTS (
                    SELECT 1 FROM termination_request t
                     WHERE t.idStudent = s.idStudent AND t.status = 'approved'
                ) THEN 'terminated'
                ELSE 'expired'
            END";
    }

    /**
     * Restricts the list to students who were still enrolled on or after
     * self::ARREARS_ACTIVE_SINCE, whatever their status is today.
     */
    private function arrearsWindowClause(): string
    {
        return "
            AND EXISTS (
                SELECT 1 FROM student_subscription w
                 WHERE w.idStudent = s.idStudent
                   AND w.flag = 1
                   AND COALESCE(w.endDate, '9999-12-31') >= '" . self::ARREARS_ACTIVE_SINCE . "'
            )";
    }

    /**
     * Optional narrowing by enrolment status. No filter means every student who owes.
     */
    private function statusFilterClause(array $filters): string
    {
        $status = $filters['student_status'] ?? null;

        if (!in_array($status, ['active', 'expired', 'terminated'], true)) {
            return '';
        }

        return " AND " . $this->studentStatusExpression() . " = '" . $status . "'";
    }

    /**
     * List students with pending fees (summary).
     */
    public function getPendingStudentsList(array $filters, int $limit, int $offset): array
    {
        $sql = "
            SELECT
                s.idStudent,
                s.name AS student_name,
                s.gRNumber,
                p.name AS parent_name,
                p.phone AS parent_phone,
                p.whatsapp AS parent_whatsapp,
                GROUP_CONCAT(DISTINCT sub.name ORDER BY ss.idStudentSubscription DESC SEPARATOR ', ') AS subscription_name,
                MIN(ss.commencingDate) AS subscription_start,
                CASE 
                    WHEN SUM(ss.endDate IS NULL) > 0 THEN NULL
                    ELSE MAX(ss.endDate)
                END AS subscription_end,
                MAX(PendingInfo.total_pending_amount) AS total_pending_amount,
                MAX(PendingInfo.pending_months_list) AS pending_months_list,
                MAX(PendingInfo.pending_months_count) AS pending_months_count,
                -- Unpaid one-off charges (books, admission, fines). The student page
                -- has always included these; the list did not, so the amount due here
                -- read lower than the student page for anyone carrying one.
                COALESCE((
                    SELECT SUM(" . \App\Models\StudentMiscFeeModel::OUTSTANDING . ")
                      FROM student_misc_fees smf
                     WHERE smf.idStudent = s.idStudent AND smf.payment_id IS NULL
                       -- A written-off one-off charge leaves the receivables too.
                       AND NOT EXISTS (SELECT 1 FROM student_bad_debt bdm
                                        WHERE bdm.idStudentMiscFee = smf.idStudentMiscFee
                                          AND bdm.reversed_at IS NULL)
                ), 0) AS misc_pending_amount,
                -- Most recent class, whether or not that enrolment is still open, so a
                -- former student is still identifiable by where they studied.
                (SELECT c2.name FROM student_class sc2
                   JOIN classes c2 ON c2.idClasses = sc2.idClasses
                  WHERE sc2.idStudent = s.idStudent
                  ORDER BY sc2.commencingDate DESC, sc2.idClasses DESC
                  LIMIT 1) AS class_name,
                COUNT(DISTINCT ss.idStudentSubscription) AS active_sub_count,
                " . $this->studentStatusExpression() . " AS student_status
            FROM student s
            INNER JOIN (" . $this->getExpectedFeesSubquery($filters) . ") AS PendingInfo
              ON s.idStudent = PendingInfo.idStudent
            LEFT JOIN parents p ON s.idParents = p.idParents
            -- Deliberately NOT restricted to a currently-active subscription. Doing so
            -- hid 446 of the 470 students who owe money — everyone whose subscription had
            -- ended or who had been terminated simply vanished from the arrears list,
            -- along with BHD 33,649 of it.
            INNER JOIN student_subscription ss ON s.idStudent = ss.idStudent
                AND ss.flag = 1
            LEFT JOIN subscription sub ON ss.idSubscription = sub.idSubscription
            LEFT JOIN student_class sc ON ss.idStudentSubscription = sc.idStudentSubscription
            LEFT JOIN classes c ON sc.idClasses = c.idClasses
            WHERE 1=1
        ";

        $sql .= $this->arrearsWindowClause();
        $sql .= $this->statusFilterClause($filters);

        $params = $this->periodParams($filters);
        $this->applyFilters($sql, $filters, $params);

        $sql .= " GROUP BY s.idStudent
                  ORDER BY pending_months_count DESC, student_name ASC
                  LIMIT :limit OFFSET :offset";

        $stmt = $this->db->prepare($sql);

        foreach ($params as $key => &$val) {
            $stmt->bindParam($key, $val, is_int($val) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);

        $stmt->execute();
        return $stmt->fetchAll();
    }

    /**
     * Count students with pending fees.
     */
    public function getPendingStudentsCount(array $filters): int
    {
        $sql = "
            SELECT COUNT(DISTINCT s.idStudent)
            FROM student s
            INNER JOIN (" . $this->getExpectedFeesSubquery($filters) . ") AS PendingInfo
              ON s.idStudent = PendingInfo.idStudent
            LEFT JOIN parents p ON s.idParents = p.idParents
            -- Must mirror getPendingStudentsList() exactly, or the paginator counts one
            -- population and the page displays another.
            INNER JOIN student_subscription ss ON s.idStudent = ss.idStudent
                AND ss.flag = 1
            LEFT JOIN student_class sc ON ss.idStudentSubscription = sc.idStudentSubscription
            LEFT JOIN classes c ON sc.idClasses = c.idClasses
            WHERE 1=1
        ";

        $sql .= $this->arrearsWindowClause();
        $sql .= $this->statusFilterClause($filters);

        $params = $this->periodParams($filters);
        $this->applyFilters($sql, $filters, $params);

        $stmt = $this->db->prepare($sql);
        foreach ($params as $key => $val) {
            $stmt->bindValue($key, $val, is_int($val) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $stmt->execute();
        return (int)$stmt->fetchColumn();
    }

    /**
     * Get dashboard statistics for pending fees.
     */
    public function getDashboardStats(array $filters): array
    {
        // Wrap in a subquery to deduplicate per student BEFORE aggregation.
        // Without this, joining student_subscription (multi-sub students) would
        // multiply PendingInfo rows, inflating SUM totals.
        $innerSql = "
            SELECT DISTINCT
                s.idStudent,
                PendingInfo.total_pending_amount,
                PendingInfo.pending_months_count,
                COALESCE((
                    SELECT SUM(" . \App\Models\StudentMiscFeeModel::OUTSTANDING . ")
                      FROM student_misc_fees smf
                     WHERE smf.idStudent = s.idStudent AND smf.payment_id IS NULL
                       -- A written-off one-off charge leaves the receivables too.
                       AND NOT EXISTS (SELECT 1 FROM student_bad_debt bdm
                                        WHERE bdm.idStudentMiscFee = smf.idStudentMiscFee
                                          AND bdm.reversed_at IS NULL)
                ), 0) AS misc_pending_amount
            FROM student s
            INNER JOIN (" . $this->getExpectedFeesSubquery($filters) . ") AS PendingInfo
              ON s.idStudent = PendingInfo.idStudent
            LEFT JOIN parents p ON s.idParents = p.idParents
            -- Same population as the list, so the tiles and the table agree.
            INNER JOIN student_subscription ss ON s.idStudent = ss.idStudent
                AND ss.flag = 1
            LEFT JOIN student_class sc ON ss.idStudentSubscription = sc.idStudentSubscription
            LEFT JOIN classes c ON sc.idClasses = c.idClasses
            WHERE 1=1
        ";

        $innerSql .= $this->arrearsWindowClause();
        $innerSql .= $this->statusFilterClause($filters);

        $params = $this->periodParams($filters);
        $this->applyFilters($innerSql, $filters, $params);

        $sql = "
            SELECT
                COUNT(*) as total_students,
                COALESCE(SUM(total_pending_amount), 0) + COALESCE(SUM(misc_pending_amount), 0) as total_pending_amount,
                COALESCE(SUM(total_pending_amount), 0) as subscription_pending_amount,
                COALESCE(SUM(misc_pending_amount), 0) as misc_pending_amount,
                COALESCE(SUM(pending_months_count), 0) as total_pending_months,
                COUNT(CASE WHEN pending_months_count >= 3 THEN 1 END) as critical_students
            FROM ({$innerSql}) AS FilteredStudents
        ";

        $stmt = $this->db->prepare($sql);
        foreach ($params as $key => $val) {
            $stmt->bindValue($key, $val, is_int($val) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $stmt->execute();
        
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        
        return [
            'total_students'              => (int)($result['total_students'] ?? 0),
            'total_pending_amount'        => (float)($result['total_pending_amount'] ?? 0),
            'subscription_pending_amount' => (float)($result['subscription_pending_amount'] ?? 0),
            'misc_pending_amount'         => (float)($result['misc_pending_amount'] ?? 0),
            'total_pending_months'        => (int)($result['total_pending_months'] ?? 0),
            'critical_students'           => (int)($result['critical_students'] ?? 0)
        ];
    }

    // =========================================================================
    // Overlapping Subscriptions
    // =========================================================================

    /**
     * Get students who have more than one active subscription whose date ranges overlap.
     * Returns one row per overlapping subscription (so a student with 2 overlaps = 2 rows).
     */
    public function getOverlappingSubscriptions(array $filters, int $limit, int $offset): array
    {
        $sql = "
            SELECT
                s.idStudent,
                s.name AS student_name,
                s.gRNumber,
                pr.name AS parent_name,
                pr.phone AS parent_phone,
                pr.whatsapp AS parent_whatsapp,
                ss.idStudentSubscription,
                sub.name AS subscription_name,
                sub.fee,
                ss.commencingDate,
                ss.endDate,
                GROUP_CONCAT(DISTINCT c.name ORDER BY c.name SEPARATOR ', ') AS class_name
            FROM student s
            INNER JOIN student_subscription ss ON s.idStudent = ss.idStudent
                AND ss.flag = 1
                AND ss.commencingDate <= CURDATE()
                AND (ss.endDate IS NULL OR ss.endDate >= CURDATE())
            INNER JOIN subscription sub ON ss.idSubscription = sub.idSubscription AND sub.flag = 1
            LEFT JOIN parents pr ON s.idParents = pr.idParents
            LEFT JOIN student_class sc ON ss.idStudentSubscription = sc.idStudentSubscription
            LEFT JOIN classes c ON sc.idClasses = c.idClasses
            WHERE s.idStudent IN (
                -- Subquery: students with more than 1 currently active subscription
                SELECT ss2.idStudent
                FROM student_subscription ss2
                INNER JOIN subscription sub2 ON ss2.idSubscription = sub2.idSubscription AND sub2.flag = 1
                WHERE ss2.flag = 1
                  AND ss2.commencingDate <= CURDATE()
                  AND (ss2.endDate IS NULL OR ss2.endDate >= CURDATE())
                GROUP BY ss2.idStudent
                HAVING COUNT(*) > 1
            )
        ";

        $params = [];

        if (!empty($filters['class_id'])) {
            $sql .= " AND c.idClasses = :class_id";
            $params[':class_id'] = $filters['class_id'];
        }

        if (!empty($filters['search'])) {
            $searchValue = '%' . $filters['search'] . '%';
            $sql .= " AND (s.name LIKE :search_name OR s.gRNumber LIKE :search_gr OR pr.phone LIKE :search_phone OR COALESCE(pr.whatsapp, '') LIKE :search_whatsapp)";
            $params[':search_name'] = $searchValue;
            $params[':search_gr'] = $searchValue;
            $params[':search_phone'] = $searchValue;
            $params[':search_whatsapp'] = $searchValue;
        }

        $sql .= "
            GROUP BY ss.idStudentSubscription
            ORDER BY s.name, ss.commencingDate
            LIMIT :limit OFFSET :offset
        ";

        $stmt = $this->db->prepare($sql);
        foreach ($params as $key => &$val) {
            $stmt->bindParam($key, $val, is_int($val) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);

        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Count distinct students with overlapping subscriptions.
     */
    public function getOverlappingStudentsCount(array $filters): int
    {
        $sql = "
            SELECT COUNT(DISTINCT s.idStudent)
            FROM student s
            INNER JOIN student_subscription ss ON s.idStudent = ss.idStudent
                AND ss.flag = 1
                AND ss.commencingDate <= CURDATE()
                AND (ss.endDate IS NULL OR ss.endDate >= CURDATE())
            INNER JOIN subscription sub ON ss.idSubscription = sub.idSubscription AND sub.flag = 1
            LEFT JOIN parents pr ON s.idParents = pr.idParents
            LEFT JOIN student_class sc ON ss.idStudentSubscription = sc.idStudentSubscription
            LEFT JOIN classes c ON sc.idClasses = c.idClasses
            WHERE s.idStudent IN (
                SELECT ss2.idStudent
                FROM student_subscription ss2
                INNER JOIN subscription sub2 ON ss2.idSubscription = sub2.idSubscription AND sub2.flag = 1
                WHERE ss2.flag = 1
                  AND ss2.commencingDate <= CURDATE()
                  AND (ss2.endDate IS NULL OR ss2.endDate >= CURDATE())
                GROUP BY ss2.idStudent
                HAVING COUNT(*) > 1
            )
        ";

        $params = [];

        if (!empty($filters['class_id'])) {
            $sql .= " AND c.idClasses = :class_id";
            $params[':class_id'] = $filters['class_id'];
        }

        if (!empty($filters['search'])) {
            $searchValue = '%' . $filters['search'] . '%';
            $sql .= " AND (s.name LIKE :search_name OR s.gRNumber LIKE :search_gr OR pr.phone LIKE :search_phone OR COALESCE(pr.whatsapp, '') LIKE :search_whatsapp)";
            $params[':search_name'] = $searchValue;
            $params[':search_gr'] = $searchValue;
            $params[':search_phone'] = $searchValue;
            $params[':search_whatsapp'] = $searchValue;
        }

        $stmt = $this->db->prepare($sql);
        foreach ($params as $key => $val) {
            $stmt->bindValue($key, $val, is_int($val) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $stmt->execute();
        return (int) $stmt->fetchColumn();
    }

    /**
     * Stats for the overlapping subscriptions page header.
     */
    public function getOverlappingStats(array $filters): array
    {
        // Total students with overlaps (no filter on class/search for the global stat)
        $globalSql = "
            SELECT
                COUNT(DISTINCT ss.idStudent) AS total_students,
                COUNT(*) AS total_subscriptions,
                COALESCE(SUM(sub.fee), 0) AS total_monthly_fee
            FROM student_subscription ss
            INNER JOIN subscription sub ON ss.idSubscription = sub.idSubscription AND sub.flag = 1
            WHERE ss.flag = 1
              AND ss.commencingDate <= CURDATE()
              AND (ss.endDate IS NULL OR ss.endDate >= CURDATE())
              AND ss.idStudent IN (
                SELECT ss2.idStudent
                FROM student_subscription ss2
                INNER JOIN subscription sub2 ON ss2.idSubscription = sub2.idSubscription AND sub2.flag = 1
                WHERE ss2.flag = 1
                  AND ss2.commencingDate <= CURDATE()
                  AND (ss2.endDate IS NULL OR ss2.endDate >= CURDATE())
                GROUP BY ss2.idStudent
                HAVING COUNT(*) > 1
              )
        ";

        $stmt = $this->db->prepare($globalSql);
        $stmt->execute();
        $result = $stmt->fetch(PDO::FETCH_ASSOC);

        return [
            'total_students' => (int) ($result['total_students'] ?? 0),
            'total_subscriptions' => (int) ($result['total_subscriptions'] ?? 0),
            'total_monthly_fee' => (float) ($result['total_monthly_fee'] ?? 0),
            'extra_monthly' => (float) ($result['total_monthly_fee'] ?? 0) - (float) ($result['total_students'] ?? 0) * 0 // placeholder; computed in view
        ];
    }
}
