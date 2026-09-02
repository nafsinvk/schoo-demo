<?php

namespace App\Services;

/**
 * Turns a class's day into period slots.
 *
 * A class knows when it starts, when it ends, how many periods it has and whether there
 * is a break. Everything else about the timetable grid follows from those four facts, so
 * they are resolved here once rather than being typed into the grid twice per period and
 * re-typed whenever the period count changes.
 *
 * The rule is deliberately plain arithmetic: teaching time is the day minus the break,
 * divided by the number of periods. No attempt is made to be clever about rounding to
 * five-minute boundaries — a school that wants 42-minute periods has usually chosen its
 * start and end times precisely so it gets them.
 */
final class ClassScheduleService
{
    /** The teaching week, in the order a person reads it. */
    public const WEEK = [
        7 => 'Sunday',
        1 => 'Monday',
        2 => 'Tuesday',
        3 => 'Wednesday',
        4 => 'Thursday',
        5 => 'Friday',
        6 => 'Saturday',
    ];

    /**
     * Named patterns, so an admin picks a week rather than five checkboxes.
     *
     * Derived from the school's configured weekend rather than hard-coded: a school on a
     * Saturday/Sunday weekend should be offered "Monday to Friday" as its full week, and
     * one on Friday/Saturday should be offered "Sunday to Thursday". Offering both to
     * everyone is how an admin ends up picking the wrong one.
     *
     * @return array<string, array{label: string, days: int[]}>
     */
    public static function presets(): array
    {
        $teaching = SchoolSettings::teachingDays();
        $names    = self::WEEK;

        $out = [];
        if (count($teaching) >= 2) {
            $out['full_week'] = [
                'label' => self::describeDays($teaching),
                'days'  => $teaching,
            ];
        }

        // A shorter week, for classes that do not run every teaching day.
        if (count($teaching) >= 4) {
            $out['first_three'] = [
                'label' => 'First three days',
                'days'  => array_slice($teaching, 0, 3),
            ];
            $out['alternating'] = [
                'label' => 'Alternating days',
                'days'  => array_values(array_filter(
                    $teaching,
                    static fn($d, $i): bool => $i % 2 === 0,
                    ARRAY_FILTER_USE_BOTH
                )),
            ];
        }

        return $out;
    }

    /**
     * The period slots for a class.
     *
     * @return list<array{period:int, start:string, end:string, is_break:bool}>
     *         Empty when the class has no start/end set — the caller then falls back to
     *         whatever times are already stored against the individual slots.
     */
    public static function periods(array $class): array
    {
        $periods = (int) ($class['periods_per_day'] ?? 0);
        $start   = $class['start_time'] ?? null;
        $end     = $class['end_time'] ?? null;

        if ($periods < 1 || !$start || !$end) {
            return [];
        }

        $startMin = self::toMinutes($start);
        $endMin   = self::toMinutes($end);
        if ($endMin <= $startMin) {
            return [];
        }

        $breakAfter = (int) ($class['break_after_period'] ?? 0);
        $breakLen   = (int) ($class['break_minutes'] ?? 0);
        // A break placed after the last period is just an early finish, not a break.
        if ($breakAfter < 1 || $breakAfter >= $periods) {
            $breakAfter = 0;
            $breakLen   = 0;
        }

        $teaching = $endMin - $startMin - $breakLen;
        if ($teaching < $periods) {          // less than a minute each: not a timetable
            return [];
        }

        $length = intdiv($teaching, $periods);
        $out    = [];
        $cursor = $startMin;

        for ($p = 1; $p <= $periods; $p++) {
            // The last period absorbs the remainder, so the day ends exactly on end_time
            // rather than a few minutes short of it.
            $slotEnd = $p === $periods ? $endMin : $cursor + $length;

            $out[] = [
                'period'   => $p,
                'start'    => self::toClock($cursor),
                'end'      => self::toClock($slotEnd),
                'is_break' => false,
            ];
            $cursor = $slotEnd;

            if ($p === $breakAfter) {
                $out[] = [
                    'period'   => 0,
                    'start'    => self::toClock($cursor),
                    'end'      => self::toClock($cursor + $breakLen),
                    'is_break' => true,
                ];
                $cursor += $breakLen;
            }
        }

        return $out;
    }

    /**
     * "Sunday to Thursday" when the days run consecutively in the week as read, and a
     * plain list when they do not.
     *
     * A Thursday/Friday weekend leaves Sun, Mon, Tue, Wed and Sat — describing that as
     * "Sunday to Saturday" would be wrong in a way an admin would not notice until a
     * register failed to appear on a Thursday.
     */
    public static function describeDays(array $days): string
    {
        $order = array_keys(self::WEEK);
        $pos   = array_map(static fn($d) => array_search($d, $order, true), $days);
        sort($pos);

        $consecutive = true;
        for ($i = 1, $n = count($pos); $i < $n; $i++) {
            if ($pos[$i] !== $pos[$i - 1] + 1) {
                $consecutive = false;
                break;
            }
        }

        $names = array_map(static fn($p) => self::WEEK[$order[$p]], $pos);
        if ($consecutive && count($names) > 2) {
            return $names[0] . ' to ' . end($names);
        }

        $last = array_pop($names);

        return $names ? implode(', ', $names) . ' and ' . $last : $last;
    }

    /** The weekday numbers a class runs on, in reading order. */
    public static function weekdays(array $class): array
    {
        $raw = (string) ($class['weekdays'] ?? '');
        $set = array_filter(array_map('intval', explode(',', $raw)));

        // Ordered by the week as it is read, not by the raw column, so a Sunday-start
        // week does not list Sunday last.
        return array_values(array_filter(array_keys(self::WEEK), static fn($d) => in_array($d, $set, true)));
    }

    /** Which preset a set of days matches, if any. */
    public static function matchPreset(array $days): ?string
    {
        sort($days);
        foreach (self::presets() as $key => $preset) {
            $p = $preset['days'];
            sort($p);
            if ($p === $days) {
                return $key;
            }
        }

        return null;
    }

    private static function toMinutes(string $clock): int
    {
        [$h, $m] = array_pad(array_map('intval', explode(':', $clock)), 2, 0);

        return $h * 60 + $m;
    }

    private static function toClock(int $minutes): string
    {
        return sprintf('%02d:%02d', intdiv($minutes, 60) % 24, $minutes % 60);
    }
}
