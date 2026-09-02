<?php

namespace App\Controllers;

use App\Config\Database;
use App\Core\Session;
use App\Core\View;
use App\Middleware\AuthMiddleware;
use App\Models\Subscription;
use App\Services\ActivityLogService;
use App\Models\StreamModel;
use App\Services\TaxService;

class SubscriptionController
{
    private Subscription $subscriptionModel;
    private StreamModel $streamModel;

    public function __construct()
    {
        AuthMiddleware::requireSuperAdmin();
        $db = Database::getConnection();
        $this->subscriptionModel = new Subscription($db);
        $this->streamModel = new StreamModel($db);
    }

    // LIST

    public function index(): void
    {
        $subscriptions = $this->subscriptionModel->getAllSubscriptionsAdmin();
        View::render('admin/subscriptions/index', [
            'subscriptions' => $subscriptions,
            'flash_success' => Session::flash('success'),
            'flash_error'   => Session::flash('error'),
        ]);
    }

    // CREATE

    public function create(): void
    {
        View::render('admin/subscriptions/create', [
            'courses'     => $this->subscriptionModel->getAllCourses(),
            'streams'     => $this->streamModel->all(),
            'vatOn'       => TaxService::isEnabled(),
            'vatRate'     => TaxService::rate(),
            'flash_error' => Session::flash('error'),
        ]);
    }

    public function store(): void
    {
        $name          = trim($_POST['name'] ?? '');
        $idCourse      = (int) ($_POST['idCourse'] ?? 0);
        $fee           = $_POST['fee'] ?? '';
        $has_transport = isset($_POST['has_transport']) ? 1 : 0;
        $transport_fee = $_POST['transport_fee'] ?? '0';
        $details       = trim($_POST['details'] ?? '');
        $is_taxable    = isset($_POST['is_taxable']) ? 1 : 0;
        // Empty means "applies to every stream / every grade". Kept as an absence
        // rather than a magic id so the FK stays honest.
        $idStream      = (int) ($_POST['idStream'] ?? 0) ?: null;
        $grade_level   = trim((string) ($_POST['grade_level'] ?? ''));

        $errors = [];
        if ($name === '') {
            $errors[] = 'Subscription name is required.';
        }
        if ($grade_level !== '' && (!ctype_digit($grade_level) || (int) $grade_level < 1 || (int) $grade_level > 13)) {
            $errors[] = 'Grade must be a number between 1 and 13, or left blank for all grades.';
        }
        if ($idCourse <= 0) {
            $errors[] = 'Please select a course.';
        }
        if (!is_numeric($fee) || (float) $fee < 0) {
            $errors[] = 'Fee must be a valid non-negative number.';
        }
        if ($has_transport && (!is_numeric($transport_fee) || (float) $transport_fee < 0)) {
            $errors[] = 'Transport fee must be a valid non-negative number when transport is enabled.';
        }

        if ($errors) {
            Session::flash('error', implode(' ', $errors));
            header('Location: /admin/subscriptions/create');
            exit;
        }

        $newId = $this->subscriptionModel->createSubscription([
            'idCourse'      => $idCourse,
            'name'          => $name,
            'fee'           => (float) $fee,
            'has_transport' => $has_transport,
            'transport_fee' => $has_transport ? (float) $transport_fee : 0.0,
            'details'       => $details,
            'is_taxable'    => $is_taxable,
            'idStream'      => $idStream,
            'grade_level'   => $grade_level,
        ]);

        ActivityLogService::log(
            'subscriptions',
            'create_subscription',
            "Created subscription plan \"{$name}\" (ID #{$newId}) — fee BD " . number_format((float) $fee, 3)
        );

        Session::flash('success', "Subscription plan \"{$name}\" created successfully.");
        header('Location: /admin/subscriptions');
        exit;
    }

    // EDIT

    public function edit(int $id): void
    {
        $subscription = $this->subscriptionModel->getSubscriptionById($id);
        if (!$subscription) {
            Session::flash('error', 'Subscription plan not found.');
            header('Location: /admin/subscriptions');
            exit;
        }

        View::render('admin/subscriptions/edit', [
            'subscription' => $subscription,
            'hasPayments'  => $this->subscriptionModel->hasPaymentsForPlan($id),
            'courses'      => $this->subscriptionModel->getAllCourses(),
            'streams'      => $this->streamModel->all(),
            'vatOn'        => TaxService::isEnabled(),
            'vatRate'      => TaxService::rate(),
            'flash_error'  => Session::flash('error'),
        ]);
    }

    public function update(int $id): void
    {
        $subscription = $this->subscriptionModel->getSubscriptionById($id);
        if (!$subscription) {
            Session::flash('error', 'Subscription plan not found.');
            header('Location: /admin/subscriptions');
            exit;
        }

        $hasPayments = $this->subscriptionModel->hasPaymentsForPlan($id);

        $name     = trim($_POST['name'] ?? '');
        $idCourse = (int) ($_POST['idCourse'] ?? 0);
        $details  = trim($_POST['details'] ?? '');
        $is_taxable    = isset($_POST['is_taxable']) ? 1 : 0;
        // Empty means "applies to every stream / every grade". Kept as an absence
        // rather than a magic id so the FK stays honest.
        $idStream      = (int) ($_POST['idStream'] ?? 0) ?: null;
        $grade_level   = trim((string) ($_POST['grade_level'] ?? ''));

        if (!$hasPayments) {
            $fee           = $_POST['fee'] ?? '';
            $has_transport = isset($_POST['has_transport']) ? 1 : 0;
            $transport_fee = $_POST['transport_fee'] ?? '0';
        } else {
            $fee           = $subscription['fee'];
            $has_transport = (int) $subscription['has_transport'];
            $transport_fee = (float) $subscription['transport_fee'];
        }

        $errors = [];
        if ($name === '') {
            $errors[] = 'Subscription name is required.';
        }
        if ($idCourse <= 0) {
            $errors[] = 'Please select a course.';
        }
        if ($grade_level !== '' && (!ctype_digit($grade_level) || (int) $grade_level < 1 || (int) $grade_level > 13)) {
            $errors[] = 'Grade must be a number between 1 and 13, or left blank for all grades.';
        }
        if (!$hasPayments) {
            if (!is_numeric($fee) || (float) $fee < 0) {
                $errors[] = 'Fee must be a valid non-negative number.';
            }
            if ($has_transport && (!is_numeric($transport_fee) || (float) $transport_fee < 0)) {
                $errors[] = 'Transport fee must be a valid non-negative number when transport is enabled.';
            }
        }

        if ($errors) {
            Session::flash('error', implode(' ', $errors));
            header("Location: /admin/subscriptions/{$id}/edit");
            exit;
        }

        $this->subscriptionModel->updateSubscription($id, [
            'idCourse'      => $idCourse,
            'name'          => $name,
            'fee'           => (float) $fee,
            'has_transport' => $has_transport,
            'transport_fee' => (!$hasPayments && !$has_transport) ? 0.0 : (float) $transport_fee,
            'details'       => $details,
            // Taxability stays editable even after payments exist: a rate or a ruling
            // can change mid-year. Payments already taken are unaffected because each
            // one carries the rate and amount it was charged at.
            'is_taxable'    => $is_taxable,
            'idStream'      => $idStream,
            'grade_level'   => $grade_level,
        ]);

        ActivityLogService::log(
            'subscriptions',
            'edit_subscription',
            "Updated subscription plan \"{$name}\" (ID #{$id})"
        );

        Session::flash('success', "Subscription plan \"{$name}\" updated successfully.");
        header('Location: /admin/subscriptions');
        exit;
    }

    // TOGGLE

    public function toggle(int $id): void
    {
        $subscription = $this->subscriptionModel->getSubscriptionById($id);
        if (!$subscription) {
            Session::flash('error', 'Subscription plan not found.');
            header('Location: /admin/subscriptions');
            exit;
        }

        $currentlyActive = (int) $subscription['flag'] === 1;
        $newActive       = !$currentlyActive;
        $name            = $subscription['name'];

        $this->subscriptionModel->toggleFlag($id, $newActive);

        ActivityLogService::log(
            'subscriptions',
            $newActive ? 'reactivate_subscription' : 'deactivate_subscription',
            ($newActive ? 'Reactivated' : 'Deactivated') . " subscription plan \"{$name}\" (ID #{$id})"
        );

        $word = $newActive ? 'reactivated' : 'deactivated';
        Session::flash('success', "Subscription plan \"{$name}\" {$word} successfully.");
        header('Location: /admin/subscriptions');
        exit;
    }
}