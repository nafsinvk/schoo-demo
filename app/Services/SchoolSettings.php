<?php

namespace App\Services;

use App\Config\Database;
use PDO;

/**
 * School-wide settings.
 *
 * Small key/value store. Read once per request and held, because the school week is
 * consulted on nearly every screen that shows a date and a per-screen query for a string
 * that changes twice a decade is waste.
 */
final class SchoolSettings
{
    /** Friday and Saturday — the Gulf default, and what this was hard-coded to. */
    public const DEFAULT_WEEKEND = [5, 6];

    /** The weekend patterns worth offering as one click. Day numbers: 1 = Mon … 7 = Sun. */
    public const WEEKEND_PRESETS = [
        'fri_sat' => ['label' => 'Friday & Saturday', 'days' => [5, 6],
                      'note'  => 'Bahrain, Saudi Arabia, UAE, Kuwait, Oman, Qatar'],
        'sat_sun' => ['label' => 'Saturday & Sunday', 'days' => [6, 7],
                      'note'  => 'Europe, the Americas, much of Asia'],
        'thu_fri' => ['label' => 'Thursday & Friday', 'days' => [4, 5],
                      'note'  => 'Afghanistan, and some schools in the region'],
        'fri'     => ['label' => 'Friday only',       'days' => [5],
                      'note'  => 'Iran, and schools running a six-day week'],
        'sun'     => ['label' => 'Sunday only',       'days' => [7],
                      'note'  => 'Schools running Monday to Saturday'],
    ];

    private static ?array $cache = null;

    /** @return int[] weekday numbers that are the weekend */
    public static function weekendDays(): array
    {
        $raw  = self::get('weekend_days', implode(',', self::DEFAULT_WEEKEND));
        $days = array_values(array_filter(
            array_map('intval', explode(',', $raw)),
            static fn(int $d): bool => $d >= 1 && $d <= 7
        ));

        // A school with no weekend at all is a configuration accident, not a choice.
        return $days ?: self::DEFAULT_WEEKEND;
    }

    /** @return int[] the teaching days, in reading order for the configured week */
    public static function teachingDays(): array
    {
        $weekend = self::weekendDays();

        return array_values(array_filter(
            array_keys(ClassScheduleService::WEEK),
            static fn(int $d): bool => !in_array($d, $weekend, true)
        ));
    }

    public static function isWeekend(int $dayNumber): bool
    {
        return in_array($dayNumber, self::weekendDays(), true);
    }

    /** Which preset the current setting matches, if any. */
    public static function weekendPreset(): ?string
    {
        $days = self::weekendDays();
        sort($days);
        foreach (self::WEEKEND_PRESETS as $key => $preset) {
            $p = $preset['days'];
            sort($p);
            if ($p === $days) {
                return $key;
            }
        }

        return null;
    }

    public static function get(string $key, string $default = ''): string
    {
        if (self::$cache === null) {
            self::$cache = [];
            $stmt = Database::getConnection()->query(
                'SELECT setting_key, setting_value FROM school_settings'
            );
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                self::$cache[$row['setting_key']] = $row['setting_value'];
            }
        }

        return self::$cache[$key] ?? $default;
    }

    public static function set(string $key, string $value): void
    {
        $stmt = Database::getConnection()->prepare(
            'INSERT INTO school_settings (setting_key, setting_value) VALUES (:k, :v)
             ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)'
        );
        $stmt->execute([':k' => $key, ':v' => $value]);
        self::$cache = null;   // next read repopulates
    }
}
