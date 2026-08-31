<?php

namespace App\Core;

/**
 * Turns a charge description into something a parent can read.
 *
 * Book sales store their line items as JSON in student_misc_fees.description. Two
 * different places create them — the fee counter's book sale, and admission onboarding —
 * and only the first was ever tagged payment_type = 'book_sale'. Receipts keyed on that
 * tag, so a book charge raised at onboarding fell through to the plain-note branch and
 * printed its raw JSON on the receipt the parent received.
 *
 * So nothing here looks at payment_type. A description either parses as line items or it
 * does not, and that alone decides how it is shown.
 */
class ChargeDescription
{
    /**
     * The line items in a description, or [] when it is ordinary text.
     *
     * @return array<int,array{name:string,quantity:int,price:float,total:float}>
     */
    public static function items(?string $raw): array
    {
        $raw = trim((string)$raw);
        if ($raw === '' || $raw[0] !== '[') {
            return [];
        }

        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return [];
        }

        $items = [];
        foreach ($decoded as $row) {
            if (!is_array($row) || !isset($row['name'])) {
                return [];   // not the shape we know; leave it alone
            }

            $qty = (int)($row['quantity'] ?? 1);
            $price = (float)($row['price'] ?? 0);

            $items[] = [
                'name'     => (string)$row['name'],
                'quantity' => $qty,
                'price'    => $price,
                'total'    => round($qty * $price, 3),
            ];
        }

        return $items;
    }

    /** True when the description is a list of items rather than a note. */
    public static function isItemised(?string $raw): bool
    {
        return self::items($raw) !== [];
    }

    /**
     * A one-line summary, for places with no room for a table.
     *
     * e.g. "ALPHABETS ACTIVITY BOOK x1, ARABIC LOWER PART 1 x1, DIARY x1"
     */
    public static function summary(?string $raw, bool $withPrices = false): string
    {
        $items = self::items($raw);
        if (!$items) {
            return trim((string)$raw);
        }

        $currency = defined('APP_CURRENCY_SYMBOL') ? APP_CURRENCY_SYMBOL : '';

        $parts = array_map(static function (array $i) use ($withPrices, $currency): string {
            $label = $i['name'] . ' x' . $i['quantity'];

            return $withPrices
                ? $label . ' (' . $currency . number_format($i['total'], 3) . ')'
                : $label;
        }, $items);

        return implode(', ', $parts);
    }

    /** What the items add up to. */
    public static function total(?string $raw): float
    {
        $t = 0.0;
        foreach (self::items($raw) as $i) {
            $t += $i['total'];
        }

        return round($t, 3);
    }
}
