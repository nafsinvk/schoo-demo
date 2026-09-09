<?php

namespace App\Core;

/**
 * Where a subscription's billing starts.
 *
 * Fees are charged by whole month, so the day inside the starting month carries no
 * meaning — only the month does. Left as typed it caused an off-by-one nobody could
 * see: the engine asks whether the first of a month falls inside the subscription, so
 * a start of 5 September put September outside its own subscription and the month was
 * never billed. The office had been papering over it by raising the first month as a
 * separate "First Month Fee" charge.
 *
 * Normalising on the way in means the date stored says exactly what the admin chose:
 * the month billing begins. Nothing downstream has to interpret it.
 *
 * End dates are deliberately left alone. A subscription covers a month it runs into at
 * all, so the last day of the final month closes it cleanly — rounding an end date up
 * would silently add a month nobody asked for.
 */
final class BillingPeriod
{
    /**
     * The first day of the month a subscription starts billing in.
     *
     * Anything unparseable is handed back untouched rather than guessed at, so a bad
     * value fails where it is validated instead of becoming a plausible wrong date.
     */
    public static function startOfMonth(?string $date): ?string
    {
        if ($date === null || trim($date) === '') {
            return $date;
        }

        $parsed = \DateTimeImmutable::createFromFormat('Y-m-d', substr(trim($date), 0, 10));

        return $parsed ? $parsed->format('Y-m-01') : $date;
    }
}
