<?php

namespace App\Services;

/**
 * VAT.
 *
 * Three rules, all of which exist because getting them wrong is the sort of thing that
 * surfaces in an audit years later:
 *
 * 1. Taxability is a property of the fee plan, not of the system. Education is commonly
 *    exempt in the Gulf while transport, books and sundries are standard-rated, so a
 *    single global switch would either overcharge parents or under-report tax.
 *
 * 2. The rate is snapshotted onto the payment, never re-read afterwards. Bahrain moved
 *    from 5% to 10% in January 2022. A receipt issued in 2021 must still say 5% in 2030.
 *    A system that recomputes tax from current settings rewrites its own history.
 *
 * 3. Arithmetic is in fils, as integers, and only converted back at the end. Computing
 *    tax in floating point is how a ledger ends up a fils out on every hundredth row.
 *
 * Prices are VAT-exclusive: the plan fee is the net amount and tax is added on top.
 */
final class TaxService
{
    /** BHD has 1000 fils. All internal arithmetic happens in whole fils. */
    private const SUBUNITS = 1000;

    public static function isEnabled(): bool
    {
        return SchoolSettings::get('vat_enabled', '0') === '1';
    }

    /** The rate as a percentage, e.g. 10.000. Zero when tax is switched off. */
    public static function rate(): float
    {
        if (!self::isEnabled()) {
            return 0.0;
        }

        return max(0.0, min(100.0, (float) SchoolSettings::get('vat_rate', '0')));
    }

    public static function registrationNumber(): string
    {
        return trim(SchoolSettings::get('vat_number', ''));
    }

    /**
     * Splits a gross-of-nothing charge into net, tax and total.
     *
     * @param float $net      the amount before tax, as stored on the plan
     * @param bool  $taxable  whether this particular charge attracts tax
     * @param ?float $rate    override, for recomputing a historical payment at its own
     *                        stored rate rather than today's
     *
     * @return array{net: float, tax: float, total: float, rate: float}
     */
    public static function on(float $net, bool $taxable, ?float $rate = null): array
    {
        $rate = $rate ?? self::rate();

        if (!$taxable || $rate <= 0) {
            return ['net' => self::round($net), 'tax' => 0.0,
                    'total' => self::round($net), 'rate' => 0.0];
        }

        // Integer fils throughout, so the halves cannot drift apart.
        $netFils = (int) round($net * self::SUBUNITS);
        $taxFils = (int) round($netFils * $rate / 100);

        return [
            'net'   => $netFils / self::SUBUNITS,
            'tax'   => $taxFils / self::SUBUNITS,
            // Built by addition, never rounded independently, so net + tax always equals
            // total exactly — the invariant a reconciliation is checking.
            'total' => ($netFils + $taxFils) / self::SUBUNITS,
            'rate'  => $rate,
        ];
    }

    /**
     * The reverse: what a payment of this size implies, given a stored rate.
     *
     * Used when a parent pays a round figure against a taxable charge — the amount taken
     * has to be split back into its net and tax parts for the ledger.
     *
     * @return array{net: float, tax: float, total: float, rate: float}
     */
    public static function fromTotal(float $total, float $rate): array
    {
        if ($rate <= 0) {
            return ['net' => self::round($total), 'tax' => 0.0,
                    'total' => self::round($total), 'rate' => 0.0];
        }

        $totalFils = (int) round($total * self::SUBUNITS);
        // net = total / (1 + rate/100), in fils
        $netFils = (int) round($totalFils * 100 / (100 + $rate));

        return [
            'net'   => $netFils / self::SUBUNITS,
            'tax'   => ($totalFils - $netFils) / self::SUBUNITS,
            'total' => $totalFils / self::SUBUNITS,
            'rate'  => $rate,
        ];
    }

    /** Money, to the fils. Never used for arithmetic — only for handing a value back. */
    public static function round(float $amount): float
    {
        return round($amount, 3);
    }

    /**
     * "10%" or "10.5%", without a trailing ".000".
     *
     * The fixed-decimal step is not cosmetic. Trimming zeros straight off a stored "10"
     * yields "1", and off a stored "0" yields "" — so a form field populated that way
     * would hand back a tenth of the real rate the next time it was saved.
     */
    public static function formatRate(float $rate, bool $withSign = true): string
    {
        $text = rtrim(rtrim(number_format($rate, 3, '.', ''), '0'), '.');
        if ($text === '') {
            $text = '0';
        }

        return $withSign ? $text . '%' : $text;
    }
}
