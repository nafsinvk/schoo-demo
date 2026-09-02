<?php

namespace App\Services;

/**
 * The rule for turning stream, grade and division into a class's display name — and for
 * reading an existing name back the other way.
 *
 * `classes.name` is kept as the label every screen, export and API already shows. It is
 * derived here rather than typed, so the three structured columns and the string can
 * never disagree.
 */
final class ClassNaming
{
    /**
     * "Grade 7A", or "CBSE Grade 7A" when more than one stream is in use.
     *
     * The stream prefix is the caller's decision, not this method's: a school running a
     * single curriculum does not want every class prefixed with it.
     */
    public static function label(?int $grade, ?string $division, ?string $streamPrefix = null): string
    {
        $parts = [];

        if ($streamPrefix !== null && trim($streamPrefix) !== '') {
            $parts[] = trim($streamPrefix);
        }

        if ($grade !== null) {
            $parts[] = 'Grade ' . $grade . strtoupper(trim((string) $division));
        } elseif (($division = trim((string) $division)) !== '') {
            $parts[] = $division;
        }

        return implode(' ', $parts);
    }

    /**
     * Reads a grade and division out of a name that was typed before the columns existed.
     *
     * Used once, by the backfill. Handles the forms this data actually contains —
     * "Grade 7A", "GRADE 7 A", "7A", "Grade 10" — and gives up rather than guessing on
     * anything else, so a class called "Reception" is left with nulls instead of being
     * silently filed under Grade 0.
     *
     * @return array{0: ?int, 1: ?string}
     */
    public static function parse(string $name): array
    {
        $n = strtoupper(trim($name));

        // "GRADE 7A", "GRADE 7 A", "GRADE 10"
        if (preg_match('/\bGRADE\s*(\d{1,2})\s*([A-Z]{0,2})\b/', $n, $m)) {
            return [(int) $m[1], $m[2] !== '' ? $m[2] : null];
        }

        // "7A" / "12 B" on their own
        if (preg_match('/^(\d{1,2})\s*([A-Z]{0,2})$/', $n, $m)) {
            return [(int) $m[1], $m[2] !== '' ? $m[2] : null];
        }

        // Ordinals, which is how this data was originally written: "1ST GRADE"
        if (preg_match('/\b(\d{1,2})(?:ST|ND|RD|TH)\s+GRADE\b/', $n, $m)) {
            return [(int) $m[1], null];
        }

        return [null, null];
    }

    /** Sort key for a list of classes: stream, then grade as a number, then division. */
    public static function sortKey(array $class): array
    {
        return [
            (int) ($class['stream_sort'] ?? 0),
            (string) ($class['stream_name'] ?? ''),
            // Classes outside the grade system sort last rather than as Grade 0.
            $class['grade_level'] === null ? PHP_INT_MAX : (int) $class['grade_level'],
            (string) ($class['division'] ?? ''),
            (string) ($class['name'] ?? ''),
        ];
    }
}
