<?php

namespace App\Controllers;

use App\Config\Database;
use App\Core\View;
use App\Core\Session;
use App\Middleware\AuthMiddleware;
use App\Models\AdmissionEnquiryModel;
use App\Models\BookModel;
use App\Models\ClassModel;
use App\Models\MiscellaneousFeeModel;
use App\Models\Subscription;
use App\Services\AdmissionOnboardingService;

/**
 * Admin – Registration queue management & onboarding
 *
 * GET  /admin/registrations                        – list
 * GET  /admin/registrations/fees-config            – view/edit default fee amounts
 * POST /admin/registrations/fees-config            – save default fee amounts
 * GET  /admin/registrations/{id}                   – detail / onboard form
 * POST /admin/registrations/{id}/comment           – add comment / change status
 * POST /admin/registrations/{id}/onboard           – perform onboarding
 */
class AdminRegistrationController
{
    private AdmissionEnquiryModel $model;
    private BookModel $bookModel;
    private ClassModel $classModel;
    private MiscellaneousFeeModel $miscFeeModel;
    private Subscription $subscriptionModel;
    private AdmissionOnboardingService $onboardingService;

    public function __construct()
    {
        AuthMiddleware::requireAdmin();
        $db = Database::getConnection();
        $this->model             = new AdmissionEnquiryModel($db);
        $this->bookModel         = new BookModel($db);
        $this->classModel        = new ClassModel($db);
        $this->miscFeeModel      = new MiscellaneousFeeModel($db);
        $this->subscriptionModel = new Subscription($db);
        $this->onboardingService = new AdmissionOnboardingService($db);
    }

    // ------------------------------------------------------------------ //
    //  List                                                                //
    // ------------------------------------------------------------------ //

    public function index(): void
    {
        // The queue opens on what needs doing. "All" is still one click away, and is
        // asked for with an explicit empty status — so ?status= means all, while no
        // status at all means the default.
        $valid = ['new', 'in_progress', 'onboarded', 'rejected'];
        if (!isset($_GET['status'])) {
            $status = 'new';
        } else {
            $status = in_array($_GET['status'], $valid, true) ? $_GET['status'] : '';
        }

        $page    = max(1, (int) ($_GET['page'] ?? 1));
        $counts  = $this->model->countByStatus();

        $filters = [
            'search'    => trim((string) ($_GET['q'] ?? '')),
            'waiting'   => ($_GET['waiting'] ?? '') === '1',
            'transport' => in_array($_GET['transport'] ?? '', ['0', '1'], true) ? $_GET['transport'] : '',
        ];

        $dupes    = new \App\Services\RegistrationDuplicateService(Database::getConnection());
        $onlyDupes = ($_GET['duplicates'] ?? '') === '1';

        if ($onlyDupes) {
            // Scoring happens in PHP, so the whole (small) set has to be examined before
            // it can be filtered — paging the SQL first would page the wrong rows.
            $all      = $this->model->list($status, 1, 10000, $filters)['items'];
            $verdicts = $dupes->verdictsFor($all);
            $items    = array_values(array_filter($all, fn($r) => isset($verdicts[(int)$r['id']])));

            $total       = count($items);
            $totalPages  = max(1, (int)ceil($total / 25));
            $page        = min($page, $totalPages);
            $items       = array_slice($items, ($page - 1) * 25, 25);
        } else {
            $data       = $this->model->list($status, $page, 25, $filters);
            $items      = $data['items'];
            $total      = $data['total'];
            $page       = $data['page'];
            $totalPages = $data['total_pages'];
            $verdicts   = $dupes->verdictsFor($items);
        }

        View::render('admin/registrations/index', [
            'items'         => $items,
            'total'         => $total,
            'current_page'  => $page,
            'total_pages'   => $totalPages,
            'filter_status' => $status,
            'filters'       => $filters,
            'waiting_count' => $this->model->countWaiting(),
            'duplicate_verdicts' => $verdicts,
            'only_duplicates'    => $onlyDupes,
            'counts'        => $counts,
            'flash_success' => Session::flash('success'),
            'flash_error'   => Session::flash('error'),
        ]);
    }

    // ------------------------------------------------------------------ //
    //  Default fee config                                                  //
    // ------------------------------------------------------------------ //

    public function feesConfig(): void
    {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $keys    = ['admission_fee'];
            $adminId = (int) Session::get('admin_id');
            foreach ($keys as $key) {
                $amount = filter_input(INPUT_POST, $key, FILTER_VALIDATE_FLOAT);
                if ($amount !== false && $amount !== null) {
                    $this->model->updateFeeConfig($key, $amount, $adminId);
                }
            }
            Session::flash('success', 'Default fee amounts updated.');
            header('Location: /admin/registrations/fees-config');
            exit;
        }

        $feeConfig = $this->model->getAdmissionFeesConfig();
        View::render('admin/registrations/fees_config', [
            'fee_config'    => $feeConfig,
            'flash_success' => Session::flash('success'),
            'flash_error'   => Session::flash('error'),
        ]);
    }

    // ------------------------------------------------------------------ //
    //  Detail                                                              //
    // ------------------------------------------------------------------ //

    public function detail(int $id): void
    {
        $enq = $this->model->findById($id);
        if (!$enq) {
            Session::flash('error', 'Registration not found.');
            header('Location: /admin/registrations');
            exit;
        }

        $comments      = $this->model->getComments($id);
        $classes       = $this->classModel->getAllClasses('active');
        $subscriptions = $this->subscriptionModel->getAllSubscriptions();
        $classIds      = array_map(fn($c) => (int)$c['idClasses'], $classes);
        $booksByClass  = $this->bookModel->getBooksByClassIds($classIds);

        // Always use the current default fee config for the pre-fill, not the
        // stale value stored in the enquiry row at submission time.
        $feeConfig    = $this->model->getAdmissionFeesConfig();
        $defaultAdmissionFee = (float) ($feeConfig['admission_fee']['default_amount'] ?? $enq['admission_fee'] ?? 0);

        // Surfaced before the onboarding form: admitting a form for a child who is
        // already on the roll gives them a second GR number and a second set of fees.
        $dupes = new \App\Services\RegistrationDuplicateService(Database::getConnection());

        View::render('admin/registrations/detail', [
            'duplicateStudents'      => $dupes->candidatesFor($enq),
            'duplicateRegistrations' => $dupes->matchingRegistrationsFor($enq),
            'enq'                  => $enq,
            'default_admission_fee'=> $defaultAdmissionFee,
            'comments'             => $comments,
            'classes'              => $classes,
            'subscriptions'        => $subscriptions,
            'booksByClass'         => $booksByClass,
            'defaultStartDate'     => date('Y-m-d'),
            'defaultEndDate'       => self::defaultTermEnd(),
            'flash_success'        => Session::flash('success'),
            'flash_error'          => Session::flash('error'),
        ]);
    }

    // ------------------------------------------------------------------ //
    //  Add comment / change status                                         //
    // ------------------------------------------------------------------ //

    public function addComment(int $id): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: /admin/registrations/' . $id);
            exit;
        }

        $enq = $this->model->findById($id);
        if (!$enq) {
            Session::flash('error', 'Registration not found.');
            header('Location: /admin/registrations');
            exit;
        }

        $comment   = trim($_POST['comment'] ?? '');
        $newStatus = trim($_POST['new_status'] ?? '');

        if (empty($comment)) {
            Session::flash('error', 'Comment text is required.');
            header('Location: /admin/registrations/' . $id);
            exit;
        }

        $allowed     = ['new', 'in_progress', 'rejected'];
        $statusStore = in_array($newStatus, $allowed, true) ? $newStatus : null;

        $adminId   = (int) Session::get('admin_id');
        $adminName = Session::get('admin_name') ?? Session::get('admin_username') ?? 'Admin';

        $this->model->addComment($id, $adminId, $adminName, $comment, $statusStore);

        Session::flash('success', 'Comment added' . ($statusStore ? ' and status updated.' : '.'));
        header('Location: /admin/registrations/' . $id);
        exit;
    }

    // ------------------------------------------------------------------ //
    //  Onboard                                                             //
    // ------------------------------------------------------------------ //

    /**
     * The end of the academic year a new enrolment falls into.
     *
     * The centre's terms run 1 September to 30 June — 193 of the current subscriptions
     * use exactly that. A student enrolled in, say, August therefore belongs to the year
     * ending the following June.
     */
    /** A real YYYY-MM-DD date, or null. */
    private static function validDate($value): ?string
    {
        $value = trim((string)$value);
        if ($value === '') {
            return null;
        }

        $d = \DateTime::createFromFormat('Y-m-d', $value);

        return ($d && $d->format('Y-m-d') === $value) ? $value : null;
    }

    private static function defaultTermEnd(?string $today = null): string
    {
        // The July-rollover rule used to be written out here by hand. It now lives in
        // AcademicYear alongside the GR number that is stamped from the same session, so
        // the enrolment term and the admission number can never disagree.
        return \App\Core\AcademicYear::admissionTermEnd($today);
    }

    public function onboard(int $id): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: /admin/registrations/' . $id);
            exit;
        }

        $adminId = (int) Session::get('admin_id');

        // Parse book selections from POST
        $rawBooks  = $_POST['selected_books'] ?? [];
        $bookItems = [];
        foreach ($rawBooks as $bookId => $details) {
            if (!empty($details['checked']) && isset($details['quantity']) && (int)$details['quantity'] > 0) {
                $bookItems[] = [
                    'idBook'   => (int)   $bookId,
                    'name'     => substr(strip_tags($details['name'] ?? ''), 0, 120),
                    'quantity' => (int)   $details['quantity'],
                    'price'    => (float) $details['price'],
                ];
            }
        }

        // The enrolment term. Without these the subscription was created open-ended and
        // the class row was never linked to it.
        $startDate = self::validDate($_POST['start_date'] ?? '') ?? date('Y-m-d');
        $endDate   = self::validDate($_POST['end_date'] ?? '')   ?? self::defaultTermEnd();

        if ($endDate < $startDate) {
            Session::flash('error', 'The enrolment end date cannot be before the start date.');
            header('Location: /admin/registrations/' . $id);
            exit;
        }

        // Transport is reviewed on the onboarding screen, pre-filled from the
        // registration, so the value saved is the one the admin confirmed.
        $transport = isset($_POST['transport']) && $_POST['transport'] !== '' ? 1 : 0;

        $onboardData = [
            'transport'       => $transport,
            'bus_stop'        => substr(trim(strip_tags((string) ($_POST['bus_stop'] ?? ''))), 0, 100),
            'class_id'        => (int) ($_POST['class_id'] ?? 0),
            'subscription_id' => (int) ($_POST['subscription_id'] ?? 0),
            'admission_fee'   => filter_input(INPUT_POST, 'admission_fee', FILTER_VALIDATE_FLOAT) ?: null,
            'book_items'      => $bookItems,
            'start_date'      => $startDate,
            'end_date'        => $endDate,
        ];

        $result = $this->onboardingService->onboard($id, $onboardData, $adminId);

        if ($result['success']) {
            Session::flash('success', $result['message']);
            // Redirect to student fee page so admin can collect fees immediately
            header('Location: /admin/fees/student/' . $result['student_id']);
        } else {
            Session::flash('error', $result['message']);
            header('Location: /admin/registrations/' . $id);
        }
        exit;
    }
}
