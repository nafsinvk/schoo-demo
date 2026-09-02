<?php

namespace App\Controllers;

use App\Core\View;
use App\Core\Session;
use App\Middleware\AuthMiddleware;
use App\Services\SchoolSettings;
use App\Services\ClassScheduleService;
use App\Services\TaxService;
use App\Config\Database;

/**
 * School-wide settings. Currently the school week; more will follow.
 */
class SchoolSettingsController
{
    public function __construct()
    {
        AuthMiddleware::requireAdmin();
    }

    public function schedule(): void
    {
        View::render('settings/schedule', [
            'weekendDays'   => SchoolSettings::weekendDays(),
            'weekendPreset' => SchoolSettings::weekendPreset(),
            'teachingDays'  => SchoolSettings::teachingDays(),
            'week'          => ClassScheduleService::WEEK,
            'presets'       => SchoolSettings::WEEKEND_PRESETS,
            'describe'      => ClassScheduleService::describeDays(SchoolSettings::teachingDays()),
        ]);
    }

    public function tax(): void
    {
        $db = Database::getConnection();

        View::render('settings/tax', [
            'enabled'   => TaxService::isEnabled(),
            'rate'      => SchoolSettings::get('vat_rate', '0'),
            'vatNumber' => TaxService::registrationNumber(),
            // Shown so an admin can see what turning it on would actually affect,
            // rather than discovering it from a parent's invoice.
            'plans'     => $db->query(
                "SELECT idSubscription, name, fee, is_taxable
                   FROM subscription WHERE flag = 1 ORDER BY is_taxable DESC, name"
            )->fetchAll(\PDO::FETCH_ASSOC),
            // There is no catalogue screen for miscellaneous fees — they are created as
            // they are charged — so the taxable flag for them is set here or nowhere.
            // Transport and book sales are exactly the charges most likely to be
            // standard-rated, so leaving them unreachable would gut the feature.
            'miscFees'  => $db->query(
                "SELECT idMiscFee, name, default_amount, is_taxable
                   FROM miscellaneous_fees
                  WHERE is_active = 1
                  ORDER BY is_taxable DESC, name"
            )->fetchAll(\PDO::FETCH_ASSOC),
        ]);
    }

    /** Sets which miscellaneous fees attract VAT. */
    public function saveMiscTax(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            header('Location: /admin/settings/tax');
            exit();
        }

        $db = Database::getConnection();

        // The form posts every active fee's id, so an unticked box is a real "no" rather
        // than an absence. Clearing everything first and setting the ticked ones would
        // silently exempt any fee that was not on the page.
        $ids     = array_map('intval', (array) ($_POST['misc_ids'] ?? []));
        $taxable = array_map('intval', (array) ($_POST['misc_taxable'] ?? []));

        $stmt = $db->prepare("UPDATE miscellaneous_fees SET is_taxable = :t WHERE idMiscFee = :id");
        foreach ($ids as $id) {
            $stmt->execute([':t' => in_array($id, $taxable, true) ? 1 : 0, ':id' => $id]);
        }

        Session::flash('message', 'Miscellaneous fee tax settings saved.');
        header('Location: /admin/settings/tax');
        exit();
    }

    public function saveTax(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            header('Location: /admin/settings/tax');
            exit();
        }

        $rate = (float) ($_POST['vat_rate'] ?? 0);
        if ($rate < 0 || $rate > 100) {
            Session::flash('error', 'The rate must be between 0 and 100.');
            header('Location: /admin/settings/tax');
            exit();
        }

        SchoolSettings::set('vat_enabled', isset($_POST['vat_enabled']) ? '1' : '0');
        SchoolSettings::set('vat_rate', number_format($rate, 3, '.', ''));
        SchoolSettings::set('vat_number', trim((string) ($_POST['vat_number'] ?? '')));

        // Said explicitly: changing the rate cannot alter a payment already taken,
        // because each one carries the rate it was charged at.
        Session::flash('message', 'Tax settings saved. Payments already taken keep the rate they were charged at.');
        header('Location: /admin/settings/tax');
        exit();
    }

    public function saveSchedule(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            header('Location: /admin/settings/schedule');
            exit();
        }

        $days = array_values(array_filter(
            array_map('intval', (array) ($_POST['weekend_days'] ?? [])),
            static fn(int $d): bool => $d >= 1 && $d <= 7
        ));

        // A school with no weekend, or with no teaching days left, is a mistake rather
        // than a configuration — refuse both instead of writing something unusable.
        if (!$days) {
            Session::flash('error', 'Choose at least one weekend day.');
        } elseif (count($days) >= 7) {
            Session::flash('error', 'That leaves no teaching days. Choose fewer weekend days.');
        } else {
            sort($days);
            SchoolSettings::set('weekend_days', implode(',', $days));
            Session::flash('message', 'School week updated.');
        }

        header('Location: /admin/settings/schedule');
        exit();
    }
}
