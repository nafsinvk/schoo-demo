<?php

namespace App\Core;

/**
 * The academic session window used by the teacher portal.
 *
 * Teaching runs September to June (942 of the subscriptions in the data start in
 * September and 918 end in June), but a teacher needs to see the students who were
 * in their class across the whole session, including the ones whose subscription
 * finished in June and the ones who arrive as the new intake begins. So the window
 * is deliberately wider than the teaching year:
 *
 *      1 June (start year)  →  30 September (start year + 1)
 *
 * The June head captures students already enrolled before the September intake; the
 * September tail keeps last session's roster visible while the new one fills up.
 *
 * The window rolls over on 1 October, once the new intake has settled. Today
 * (August 2026) that yields 1 Jun 2025 → 30 Sep 2026.
 */
class AcademicYear
{
    /** Month the window opens in the start year. */
    private const START_MONTH = 6;   // June

    /** Month the window closes in the following year. */
    private const END_MONTH = 9;     // September

    /** From this month onward, "current" means the session that just began. */
    private const ROLLOVER_MONTH = 10; // October

    /**
     * @return array{start:string,end:string,label:string} Inclusive Y-m-d bounds.
     */
    public static function current(?string $today = null): array
    {
        $now   = $today ? new \DateTimeImmutable($today) : new \DateTimeImmutable();
        $month = (int)$now->format('n');
        $year  = (int)$now->format('Y');

        $startYear = $month >= self::ROLLOVER_MONTH ? $year : $year - 1;

        return self::forStartYear($startYear);
    }

    /**
     * @return array{start:string,end:string,label:string}
     */
    public static function forStartYear(int $startYear): array
    {
        $start = sprintf('%04d-%02d-01', $startYear, self::START_MONTH);
        $end   = (new \DateTimeImmutable(sprintf('%04d-%02d-01', $startYear + 1, self::END_MONTH)))
                    ->modify('last day of this month')
                    ->format('Y-m-d');

        return [
            'start' => $start,
            'end'   => $end,
            'label' => sprintf('%d–%d', $startYear, ($startYear + 1) % 100),
        ];
    }

    // ------------------------------------------------------------------ //
    //  Admission year                                                      //
    // ------------------------------------------------------------------ //
    //
    // A SEPARATE question from current(), and deliberately so.
    //
    // current() answers "which roster should a teacher be shown", so it is wide and it
    // lags - it does not roll over until 1 October, once the new intake has settled.
    // That is exactly wrong for stamping an identity: 952 of 1,099 enrolments commence
    // in September, so keying an admission number off current() would stamp the entire
    // September intake with the session that has just ended, while their enrolment ran
    // to the following June.
    //
    // Admissions therefore roll over on 1 July, which is the rule the registration
    // screen already applies when it dates the enrolment term. Keeping both in one place
    // is the point of these two methods - the rule used to be written out by hand in
    // AdminRegistrationController::defaultTermEnd().

    /** From this month onward, an admission belongs to the session about to begin. */
    private const ADMISSION_ROLLOVER_MONTH = 7; // July

    /**
     * The starting calendar year of the session an admission made today belongs to.
     * August 2026 and January 2027 both return 2026 - one cohort, one number series.
     */
    public static function admissionStartYear(?string $today = null): int
    {
        $now  = $today ? new \DateTimeImmutable($today) : new \DateTimeImmutable();
        $year = (int) $now->format('Y');

        return (int) $now->format('n') >= self::ADMISSION_ROLLOVER_MONTH ? $year : $year - 1;
    }

    /**
     * The session as the four digits used in a GR number: 2026-27 becomes 2627.
     *
     * Sorts chronologically as plain text, which is what GR numbers are stored and
     * searched as - nothing in the app parses or casts them.
     */
    public static function admissionYearCode(?string $today = null): int
    {
        $start = self::admissionStartYear($today);

        return ($start % 100) * 100 + (($start + 1) % 100);
    }

    /** The last day of the session an admission made today belongs to. */
    public static function admissionTermEnd(?string $today = null): string
    {
        return (self::admissionStartYear($today) + 1) . '-06-30';
    }

    /** Human-readable range for the UI, e.g. "1 Jun 2025 – 30 Sep 2026". */
    public static function describe(?array $window = null): string
    {
        $window ??= self::current();

        return date('j M Y', strtotime($window['start']))
             . ' – '
             . date('j M Y', strtotime($window['end']));
    }
}
