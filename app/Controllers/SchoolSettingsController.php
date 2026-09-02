<?php

namespace App\Controllers;

use App\Core\View;
use App\Core\Session;
use App\Middleware\AuthMiddleware;
use App\Services\SchoolSettings;
use App\Services\ClassScheduleService;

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
