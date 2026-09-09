<?php

namespace App\Controllers;

use App\Core\View;
use App\Core\Session;
use App\Middleware\AuthMiddleware;
use App\Services\CashReportService;
use App\Services\FeeService;
use App\Models\Student;
use App\Models\StudentCredit;
use App\Models\Payment;
use App\Services\EmailService;
use App\Services\PdfService;
use App\Config\Database;
use App\Models\Subscription; 
use App\Models\ClassModel;
use App\Models\MiscellaneousFeeModel;
use App\Models\StudentMiscFeeModel;
use App\Models\BookModel;
use App\Models\CourseModel;
use App\Models\TerminationModel;

class FeeController
{
    private FeeService $feeService;
    private Student $studentModel; // Needed for renewal part
    private Subscription $subscriptionModel; // Needed to fetch subscription types

    private ClassModel $classModel;
    private MiscellaneousFeeModel $miscFeeModel;
    private StudentMiscFeeModel $studentMiscFeeModel; // Add this
    private BookModel $bookModel;
    private CourseModel $courseModel;
    
    public function __construct()
    {
        AuthMiddleware::requireAdmin();

        $db = Database::getConnection();
        $studentModel = new Student($db);
        $paymentModel = new Payment($db);
        $emailService = new EmailService();
        $pdfService = new PdfService();
        $this->studentModel = $studentModel; // Store student model for reuse
        $this->subscriptionModel = new Subscription($db); // Instantiate Subscription model
        $classModel = new ClassModel($db);
        $this->miscFeeModel = new MiscellaneousFeeModel($db);
        $this->studentMiscFeeModel = new StudentMiscFeeModel($db); // Instantiate it
        $this->courseModel = new CourseModel($db);
        $this->bookModel = new BookModel($db);
        $this->feeService = new FeeService(
            $studentModel,
            $paymentModel,
            $emailService,
            $pdfService,
            $db,
            $this->subscriptionModel, // <-- Add this!,
            $classModel
        );
        $this->classModel = $classModel;
    }

    public function showSearch()
    {
        // Render search form, passing any flash messages/errors
        View::render('fee/search', [
            'message' => Session::flash('message'),
            'error' => Session::flash('error'),
            'warning' => Session::flash('warning')
        ]);
    }

    /**
     * The active-students filters for this request.
     *
     * Shared by showActiveStudents() and exportActiveStudents() so a download always
     * describes the same students as the page it was started from.
     */
    private function activeStudentFilters(): array
    {
        // Get filter parameters
        $subscriptionId = isset($_GET['subscription_id']) && $_GET['subscription_id'] !== '' ? (int)$_GET['subscription_id'] : null;
        $classId = isset($_GET['class_id']) && $_GET['class_id'] !== '' ? (int)$_GET['class_id'] : null;
        $courseId = isset($_GET['course_id']) && $_GET['course_id'] !== '' ? (int)$_GET['course_id'] : null;
        $search = $_GET['search'] ?? '';
        $endDateStatus = isset($_GET['end_date']) && $_GET['end_date'] !== '' ? $_GET['end_date'] : null;

        // Transport use. Anything unrecognised is dropped rather than erroring, so a
        // mistyped URL still shows the full list instead of a blank page.
        $transport = $_GET['transport'] ?? '';
        $transport = in_array($transport, ['with', 'without', 'mismatch'], true) ? $transport : null;

        // Optional window: who was enrolled at any point between these dates. Invalid
        // input is dropped rather than erroring, so a mistyped URL still shows the page.
        //
        // No dates means today, which is what "Active Students" says on the tin. This
        // used to open on a rolling year, and a year includes everyone who left during
        // it: on this data that listed 304 students when 153 were actually enrolled,
        // and the first rows on screen had all ended on 30 June. A caption explained
        // the window, but the count is what gets read, quoted and exported.
        //
        // A past period is still one date away, and the banner says so.
        $activeFrom = $this->validDateOrNull($_GET['active_from'] ?? '');
        $activeTo   = $this->validDateOrNull($_GET['active_to'] ?? '');

        if ($activeFrom && $activeTo && $activeTo < $activeFrom) {
            [$activeFrom, $activeTo] = [$activeTo, $activeFrom];
        }

        return [
            'subscription_id' => $subscriptionId,
            'class_id'        => $classId,
            'course_id'       => $courseId,
            'search'          => $search,
            'end_date'        => $endDateStatus,
            'active_from'     => $activeFrom,
            'active_to'       => $activeTo,
            'transport'       => $transport,
        ];
    }

    public function showActiveStudents()
    {
        $filters = $this->activeStudentFilters();

        // Get all active students with subscriptions
        $students = $this->feeService->getActiveStudents(
            $filters['subscription_id'], $filters['class_id'], $filters['course_id'],
            $filters['search'], $filters['end_date'], $filters['active_from'],
            $filters['active_to'], $filters['transport']
        );
        
        // Get all subscriptions for filter dropdown
        $subscriptions = $this->subscriptionModel->getAllSubscriptions();
        
        // Get all classes for filter dropdown
        $classes = $this->classModel->getAllClasses();
        
        // Get all courses for filter dropdown
        $courses = $this->courseModel->getAllCourses();

        // Which of these students have a photograph, in one query rather than letting
        // the page fire an image request per row and fall back on the 404s.
        $ids = array_values(array_unique(array_filter(array_map(
            static fn(array $r): int => (int) ($r['idStudent'] ?? 0), $students))));
        $withPhotos = [];
        if ($ids) {
            $in   = implode(',', array_fill(0, count($ids), '?'));
            $stmt = Database::getConnection()->prepare(
                "SELECT idStudent FROM student
                  WHERE idStudent IN ({$in}) AND photo_file IS NOT NULL AND photo_file <> ''"
            );
            $stmt->execute($ids);
            $withPhotos = array_flip(array_map('intval', $stmt->fetchAll(\PDO::FETCH_COLUMN)));
        }

        View::render('fee/active_students', [
            'withPhotos' => $withPhotos,
            'students' => $students,
            'subscriptions' => $subscriptions,
            'classes' => $classes,
            'courses' => $courses,
            'filters' => $filters
        ]);
    }

    /**
     * GET /admin/students/active/export
     *
     * Every row matching the current filters, regardless of what the page shows.
     */
    public function exportActiveStudents(): void
    {
        $filters = $this->activeStudentFilters();

        try {
            $exporter = new \App\Services\ActiveStudentsExportService(Database::getConnection(), $this->feeService);
            $content  = $exporter->build($filters);
            $name     = $exporter->filename($filters);

            // Stray output would corrupt the archive.
            while (ob_get_level() > 0) { ob_end_clean(); }

            header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            header('Content-Disposition: attachment; filename="' . $name . '"');
            header('Content-Length: ' . strlen($content));
            header('Cache-Control: max-age=0, must-revalidate');
            echo $content;
            exit();
        } catch (\Throwable $e) {
            error_log('Active students export failed: ' . $e->getMessage());
            Session::flash('error', 'The spreadsheet could not be generated. Please try again.');
            header('Location: /admin/students/active?' . http_build_query($_GET));
            exit();
        }
    }

    /**
     * The window the list opens on: the twelve months ending today.
     *
     * @return array{0:string,1:string} inclusive Y-m-d bounds.
     */
    /** Accepts only a real YYYY-MM-DD calendar date; anything else becomes null. */
    private function validDateOrNull($value): ?string
    {
        if (!is_string($value) || trim($value) === '') {
            return null;
        }

        $d = \DateTime::createFromFormat('Y-m-d', trim($value));

        return ($d !== false && $d->format('Y-m-d') === trim($value)) ? trim($value) : null;
    }

    public function searchStudent()
    {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $grNumber = $_POST['gr_number'] ?? '';
            $student = $this->feeService->searchStudentByGR($grNumber);

            if ($student) {
                // Store student details in session for subsequent steps
                // This is crucial for linking the student across steps
                Session::set('current_student', $student);
                header('Location: /admin/fees/student/' . $student['idStudent']);
                exit();
            } else {
                Session::flash('error', 'Student with GR Number ' . htmlspecialchars($grNumber) . ' not found.');
                header('Location: /admin/fees'); // Redirect back to search
                exit();
            }
        }
        header('Location: /admin/fees'); // Redirect if not a POST request
        exit();
    }
public function suggestStudents()
    {
        $query = filter_input(INPUT_GET, 'q', FILTER_SANITIZE_SPECIAL_CHARS); // Use filter_input for sanitization

        if (empty($query) || strlen($query) < 2) {
            header('Content-Type: application/json'); // Still set header even for empty response
            echo json_encode([]); // Return empty array if query is too short or invalid
            return;
        }

        $suggestions = $this->feeService->searchStudentsByNameOrContact($query);

        header('Content-Type: application/json');
        echo json_encode($suggestions);
    }
  
 // app/Controllers/FeeController.php

public function processPayment()
{
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $student = Session::get('current_student');
        if (!$student) {
            Session::flash('error', 'Student session expired. Please search again.');
            header('Location: /admin/fees');
            exit();
        }

        // Get all potential inputs from the form
        $selectedFeeStrings = $_POST['selected_fees'] ?? [];
        $selectedBooksData  = $_POST['selected_books'] ?? [];
        $paymentMethod = $_POST['payment_method'] ?? '';
        $paymentReference = $_POST['payment_reference'] ?? null;
        $transactionDate = $_POST['transaction_date'] ?? date('Y-m-d');

        // --- CORRECTED VALIDATION LOGIC ---
        $hasFees = !empty($selectedFeeStrings);
        $hasBooks = false; // We will determine this after parsing

        // First, check if a payment method was selected, as it's always required.
        if (empty($paymentMethod)) {
            Session::flash('error', 'Please select a payment method.');
            header('Location: /admin/fees/student/' . $student['idStudent']);
            exit();
        }

        // Stop a closed cash day here, before the admin is walked through a confirmation
        // screen for a payment that cannot be saved.
        if ($paymentMethod === CashReportService::METHOD) {
            $cashReport = new CashReportService(Database::getConnection());
            if ($cashReport->isDayClosed()) {
                Session::flash('error', sprintf(
                    'Cash for %s has already been counted and closed, so no more cash payments '
                    . 'can be recorded today. Choose another payment method, or ask a super-admin '
                    . 'to reopen the day from Daily Cash Report.',
                    date('j M Y')
                ));
                header('Location: /admin/fees/student/' . $student['idStudent']);
                exit();
            }
        }
        // --- END INITIAL VALIDATION ---

        // Initialize arrays to hold processed data
        $processedFees = [];
        $processedBooks = [];

        // --- Process Pending Fees (subscriptions and misc charges) ---
        if ($hasFees) {
            $allPendingFees = $this->feeService->getStudentPendingFees($student['idStudent']);
            foreach ($selectedFeeStrings as $feeString) {
                if (str_starts_with($feeString, 'sub-')) {
                    list(, $idSub, $year, $month) = explode('-', $feeString);
                    foreach ($allPendingFees as $pendingFee) {
                        if (!($pendingFee['is_misc_fee'] ?? false) && ($pendingFee['idStudentSubscription'] ?? null) == $idSub && $pendingFee['year'] == $year && $pendingFee['month_num'] == $month) {
                            $processedFees[] = $pendingFee;
                            break;
                        }
                    }
                } elseif (str_starts_with($feeString, 'misc-')) {
                    list(, $idMisc) = explode('-', $feeString);
                    foreach ($allPendingFees as $pendingFee) {
                        if (($pendingFee['is_misc_fee'] ?? false) && ($pendingFee['idStudentMiscFee'] ?? null) == $idMisc) {
                            $processedFees[] = $pendingFee;
                            break;
                        }
                    }
                }
            }
        }

        // --- Process Book Selections ---
        if (!empty($selectedBooksData)) {
            foreach ($selectedBooksData as $bookId => $details) {
                if (!empty($details['checked']) && !empty($details['quantity']) && (int)$details['quantity'] > 0) {
                    $processedBooks[] = [
                        'idBook'   => (int)$bookId,
                        'quantity' => (int)$details['quantity'],
                        'price'    => (float)$details['price'],
                        'name'     => $details['name']
                    ];
                }
            }
            // After processing, check if any valid books were actually added
            if (!empty($processedBooks)) {
                $hasBooks = true;
            }
        }
        
        // --- FINAL VALIDATION: Ensure at least one item is being paid for ---
        if (empty($processedFees) && empty($processedBooks)) {
             Session::flash('error', 'No valid fees or books were selected for payment. Please make a selection.');
             header('Location: /admin/fees/student/' . $student['idStudent']);
             exit();
        }

        // --- Amount received and advance credit ---
        // Blank means "settle everything selected", which is how this screen has always
        // behaved. A figure means the money is split across the charges in order, and
        // whatever is over or short is handled explicitly.
        $rawAmount = trim((string)($_POST['amount_received'] ?? ''));
        $amountReceived = ($rawAmount === '' || !is_numeric($rawAmount)) ? null : round((float)$rawAmount, 3);

        if ($amountReceived !== null && $amountReceived < 0) {
            Session::flash('error', 'The amount received cannot be negative.');
            header('Location: /admin/fees/student/' . $student['idStudent']);
            exit();
        }

        $creditModel   = new StudentCredit(Database::getConnection());
        $creditBalance = $creditModel->balance((int)$student['idStudent']);
        $useCredit     = !empty($_POST['apply_credit']) && $creditBalance > 0;

        // Never spend more credit than the charges can absorb, or the surplus would be
        // banked straight back as advance — money going in a circle.
        $selectedTotal = $this->feeService->feesTotal($processedFees)
                       + $this->feeService->bookSaleTotal($processedBooks);
        $creditToApply = $useCredit ? round(min($creditBalance, $selectedTotal), 3) : 0.0;

        if ($amountReceived === null && $creditToApply > 0) {
            // Credit is being spent, so the cash figure has to be explicit rather than
            // "whatever it costs" — otherwise the credit is applied and the full amount
            // is taken in cash as well.
            $amountReceived = round(max(0, $selectedTotal - $creditToApply), 3);
        }

        // Store the correctly built payment details in the session
        Session::set('payment_details', [
            'student'       => $student,
            'fees_to_pay'   => $processedFees,
            'books_to_pay'  => $processedBooks,
            'payment_method'=> $paymentMethod,
            'payment_reference' => $paymentReference,
            'transaction_date' => $transactionDate,
            'amount_received'   => $amountReceived,
            'credit_to_apply'   => $creditToApply,
            'credit_balance'    => $creditBalance,
        ]);
        
        // Redirect to the confirmation page
        header('Location: /admin/fees/confirm_payment');
        exit();
    }
    
    // Redirect if not a POST request
    header('Location: /admin/fees');
    exit();
}

   
// app/Controllers/FeeController.php

public function confirmPayment()
{
    // 1. Get payment details from the session. This was set in the previous step (processPayment).
    $paymentDetails = Session::get('payment_details');
    
    // If there are no details in the session, the user might have refreshed the page
    // or the session expired. Redirect them safely.
    if (!$paymentDetails) {
        Session::flash('error', 'Payment details not found. Please restart the process.');
        header('Location: /admin/fees');
        exit();
    }

    // 2. Handle the POST request when the admin clicks the final "Confirm" button.
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        try {
            // 3. Call the FeeService to process the transaction.
            // This method will handle both subscription and miscellaneous fees and return an array of new payment IDs.
            $paymentIds = $this->feeService->processAdminPayment(
                $paymentDetails['student']['idStudent'],
                $paymentDetails['fees_to_pay'],
                $paymentDetails['books_to_pay'],
                $paymentDetails['payment_method'],
                $paymentDetails['payment_reference'],
                $paymentDetails['transaction_date'] ?? null,
                $paymentDetails['amount_received'] ?? null,
                (float)($paymentDetails['credit_to_apply'] ?? 0)
            );

            // 4. Check if the payment processing was successful.
            if (empty($paymentIds)) {
                // This means the service returned null or an empty array, indicating a failure.
                throw new \Exception("Payment processing failed and returned no payment IDs.");
            }

            // 5. If successful, fetch the complete details for ALL newly created payments.
            // This is necessary for generating a consolidated receipt and email.
            $allNewPaymentDetails = [];
            foreach ($paymentIds as $pid) {
                $details = $this->feeService->getPaymentReceiptDetails($pid);
                if ($details) {
                    $allNewPaymentDetails[] = $details;
                }
            }

            if (empty($allNewPaymentDetails)) {
                // This is an unlikely but important edge case check.
                throw new \Exception("Payments were created, but their details could not be fetched for the receipt.");
            }

            // 6. Generate the identifier for the receipt URL (e.g., "101-102-103").
            $receiptIdentifier = implode('-', $paymentIds);
            $parentEmail = $paymentDetails['student']['parent_email'] ?? null;
            $parentId = $paymentDetails['student']['idParents'] ?? null;

            // 7. Attempt to generate and send the consolidated e-receipt.
            $emailSent = $this->feeService->generateAndSendReceipt($allNewPaymentDetails, $parentEmail);

            // 8. Set appropriate user feedback messages based on the outcome.
            // Anything unusual about the split — credit spent, credit banked, a month
            // left short — is stated outright rather than left for someone to notice.
            $alloc = $this->feeService->lastAllocation();
            $notes = [];
            if ($alloc) {
                if (($alloc['credit_applied'] ?? 0) > 0.0005) {
                    $notes[] = APP_CURRENCY_SYMBOL . number_format($alloc['credit_applied'], 3) . ' of advance credit was used';
                }
                if (($alloc['advance_created'] ?? 0) > 0.0005) {
                    $notes[] = APP_CURRENCY_SYMBOL . number_format($alloc['advance_created'], 3)
                             . ' was put on account as advance credit for the next payment';
                }
                $partials = array_filter($alloc['lines'] ?? [], fn($l) => $l['status'] === 'partial');
                foreach ($partials as $l) {
                    $notes[] = $l['label'] . ' is part paid — ' . APP_CURRENCY_SYMBOL
                             . number_format($l['due'] - $l['allocated'], 3) . ' still owed';
                }
                $skipped = array_filter($alloc['lines'] ?? [], fn($l) => $l['status'] === 'skipped');
                if ($skipped) {
                    $notes[] = count($skipped) . ' selected charge(s) were not covered and remain unpaid';
                }
                // Books can now be part paid, so say what is still owed on them.
                if (($alloc['book_owed'] ?? 0) > 0.0005) {
                    $notes[] = 'the books are part paid — ' . APP_CURRENCY_SYMBOL
                             . number_format($alloc['book_owed'], 3) . ' still owed on them';
                }
            }
            $suffix = $notes ? ' ' . ucfirst(implode('; ', $notes)) . '.' : '';

            if ($emailSent) {
                Session::flash('message', 'Payments recorded successfully. A consolidated e-receipt has been sent.' . $suffix);
            } else {
                if ($parentEmail) {
                    Session::flash('warning', 'Payments recorded, but the e-receipt could not be sent.' . $suffix);
                } else {
                    Session::flash('warning', 'Payments recorded. Parent email not found, so no e-receipt was sent.' . $suffix);
                    // Set session flags to allow the admin to update the email on the receipt page.
                    Session::set('awaiting_email_update_payment_ids', $receiptIdentifier); // Pass all IDs
                    Session::set('awaiting_email_update_parent_id', $parentId);
                }
            }

            // 9. Clean up session and redirect to the final receipt page.
            Session::remove('payment_details');
            Session::remove('current_student');
            header('Location: /admin/fees/receipt/' . $receiptIdentifier);
            exit();

        } catch (\App\Core\CashDayClosedException $e) {
            // The day was closed between choosing the fees and confirming them. Nothing
            // was written; say so plainly and keep the selection reachable.
            Session::flash('error', $e->getMessage());
            header('Location: /admin/fees/student/' . $paymentDetails['student']['idStudent']);
            exit();
        } catch (\Exception $e) {
            // Catch any exception from the process (e.g., DB error, validation error).
            error_log("Confirmation/Payment Error: " . $e->getMessage());
            Session::flash('error', 'A critical error occurred while recording the payment. The transaction was rolled back.');
            header('Location: /admin/fees/student/' . $paymentDetails['student']['idStudent']);
            exit();
        }
    }

    // 10. If it's a GET request, just render the confirmation page view.
    View::render('fee/confirm_payment', ['paymentDetails' => $paymentDetails]);
}
    public function updateParentEmail()
    {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $paymentId = $_POST['payment_id'] ?? null;
            $parentId = $_POST['parent_id'] ?? null;
            $newEmail = $_POST['new_parent_email'] ?? '';

            if (!$paymentId || !$parentId || empty($newEmail)) {
                Session::flash('error', 'Invalid request. Please ensure all details are provided.');
                header('Location: /admin/fees');
                exit();
            }

            // Update the parent's email address
            if ($this->feeService->updateParentEmail($parentId, $newEmail)) {
                // Email update successful, now try to send the receipt
                $emailSent = $this->feeService->generateAndSendReceipt($paymentId, $newEmail);

                if ($emailSent) {
                    Session::flash('message', 'Parent email updated and e-receipt sent successfully.');
                } else {
                    Session::flash('error', 'Parent email updated, but failed to send e-receipt. Please check email address and try again.');
                }
            } else {
                Session::flash('error', 'Failed to update parent email address.');
            }

            // Clean up temporary session flags
            Session::remove('awaiting_email_update_payment_id');
            Session::remove('awaiting_email_update_parent_id');
            Session::remove('current_student');
            Session::remove('payment_details');

            header('Location: /admin/fees'); // Redirect to dashboard
            exit();
        }
        header('Location: /admin/fees');
        exit();
    }


   // app/Controllers/FeeController.php

public function viewReceipt(string $paymentIdsString) // Now receives a string
{
    // Explode the string into an array of individual payment IDs
    $paymentIds = explode('-', $paymentIdsString);
    $paymentIds = array_filter(array_map('intval', $paymentIds)); // Sanitize to ensure they are integers

    if (empty($paymentIds)) {
        Session::flash('error', 'Invalid payment receipt identifier.');
        header('Location: /admin/fees');
        exit();
    }

    // Fetch details for ALL payments
    $allPaymentDetails = [];
    foreach ($paymentIds as $paymentId) {
        $details = $this->feeService->getPaymentReceiptDetails($paymentId);
        if ($details) {
            $allPaymentDetails[] = $details;
        }
    }

    if (empty($allPaymentDetails)) {
        Session::flash('error', 'Payment receipt not found.');
        header('Location: /admin/fees');
        exit();
    }

    // Pass the array of payments to the view
    View::render('fee/receipt', [
        'payments' => $allPaymentDetails, // Pass an array of payments
        'logoPath' => LOGO_PATH,
        // The awaiting email update logic is trickier now. We'll use the details from the first payment.
        'awaitingEmailUpdate' => (Session::get('awaiting_email_update_payment_id') == $paymentIds[0]),
        'firstPayment' => $allPaymentDetails[0], // For student/parent info
        'message' => Session::flash('message'),
        'error' => Session::flash('error'),
        'warning' => Session::flash('warning')
    ]);
}

/**
     * Generates and serves a downloadable PDF for one or more payments.
     *
     * @param string $paymentIdsString A hyphen-separated string of payment IDs.
     */
    public function downloadReceipt(string $paymentIdsString) // <-- Changed type hint from int to string
    {
        // Explode the string into an array of individual payment IDs
        $paymentIds = explode('-', $paymentIdsString);
        $paymentIds = array_filter(array_map('intval', $paymentIds)); // Sanitize to ensure they are integers

        if (empty($paymentIds)) {
            Session::flash('error', 'Invalid payment identifier for download.');
            header('Location: /admin/fees');
            exit();
        }

        // Fetch details for ALL payments to be included in the PDF
        $allPaymentDetails = [];
        foreach ($paymentIds as $paymentId) {
            $details = $this->feeService->getPaymentReceiptDetails($paymentId);
            if ($details) {
                $allPaymentDetails[] = $details;
            }
        }

        if (empty($allPaymentDetails)) {
            Session::flash('error', 'Receipt details could not be loaded for download.');
            header('Location: /admin/fees');
            exit();
        }

        try {
            // The PdfService now needs to be able to handle an array of payments
            $pdfContent = $this->feeService->pdfService->generateConsolidatedReceiptPdf($allPaymentDetails);

            $fileName = "receipt-" . str_replace(',', '-', $paymentIdsString) . ".pdf";

            header('Content-Type: application/pdf');
            header('Content-Disposition: attachment; filename="' . $fileName . '"');
            header('Content-Length: ' . strlen($pdfContent));
            echo $pdfContent;
            exit();

        } catch (\Exception $e) {
            error_log("Error during PDF generation for download: " . $e->getMessage());
            Session::flash('error', 'Failed to generate PDF receipt. Please try again.');
            // Redirect back to the receipt view page
            header('Location: /admin/fees/receipt/' . urlencode($paymentIdsString));
            exit();
        }
    }
    

public function showStudentFees(int $studentId)
{
    $student = Session::get('current_student');
    
    $availableBooks = [];
    
    // If student not in session or mismatched, fetch from database
    if (!$student || $student['idStudent'] != $studentId) {
        $student = $this->studentModel->findStudentById($studentId);

        // A record that was merged away still resolves: send the caller to whatever
        // absorbed it rather than showing a retired duplicate with none of the history.
        if ($student) {
            $successor = (new \App\Services\StudentMergeService(Database::getConnection()))
                            ->resolveMerged($studentId);
            if ($successor !== null) {
                Session::flash('warning', sprintf(
                    'GR %s was merged into another record. Showing the surviving student instead.',
                    $student['gRNumber'] ?? $studentId
                ));
                Session::remove('current_student');
                header('Location: /admin/fees/student/' . $successor);
                exit();
            }
        }

        // Old links and bookmarks carry the GR number in place of the id, which is what
        // the search button used to send. No real GR falls inside the id range, so this
        // can only ever resolve the student the URL meant.
        if (!$student && $studentId > 1000) {
            $byGr = $this->studentModel->findByGRNumber((string)$studentId);
            if ($byGr) {
                header('Location: /admin/fees/student/' . (int)$byGr['idStudent']);
                exit();
            }
        }

        if (!$student) {
            Session::flash('error', 'Student not found. Please try again.');
            header('Location: /admin/fees');
            exit();
        }
        
        // Set in session for subsequent requests
        Session::set('current_student', $student);
    }

    $pendingFees = $this->feeService->getStudentPendingFees($studentId);
    $subscriptionStatus = $this->studentModel->getSubscriptionStatus($studentId);
    $allSubscriptions   = $this->studentModel->getAllSubscriptionsForStudent($studentId);
    $availableSubscriptions = $this->subscriptionModel->getAllSubscriptions();

    // Detect overlapping subscription pairs (same plan, overlapping date ranges, both flag=1)
    $overlappingPairs  = [];
    $overlappingSubIds = []; // idStudentSubscription => partnerId
    foreach ($allSubscriptions as $i => $a) {
        foreach ($allSubscriptions as $j => $b) {
            if ($j <= $i) continue;
            if ($a['idSubscription'] != $b['idSubscription']) continue;
            $aStart = strtotime($a['commencingDate']);
            $aEnd   = !empty($a['endDate']) ? strtotime($a['endDate']) : PHP_INT_MAX;
            $bStart = strtotime($b['commencingDate']);
            $bEnd   = !empty($b['endDate']) ? strtotime($b['endDate']) : PHP_INT_MAX;
            if ($aStart <= $bEnd && $bStart <= $aEnd) {
                $aId = (int)$a['idStudentSubscription'];
                $bId = (int)$b['idStudentSubscription'];
                $overlappingPairs[]     = [$a, $b];
                $overlappingSubIds[$aId] = $bId;
                $overlappingSubIds[$bId] = $aId;
            }
        }
    }
    // Fetch payment counts for subscriptions involved in overlaps (for merge modal preview)
    $subPaymentCounts = [];
    foreach (array_unique(array_merge(array_keys($overlappingSubIds), array_values($overlappingSubIds))) as $subId) {
        $subPaymentCounts[(int)$subId] = $this->subscriptionModel->getPaymentCountForSubscription((int)$subId);
    }
    
    // DEBUG: Log subscription status to see if class_id exists
    error_log("DEBUG - Student ID: $studentId");
    error_log("DEBUG - Subscription Status: " . print_r($subscriptionStatus, true));
    
    // Get all active classes
    $availableClasses = $this->classModel->getAllClasses();
    
    // If student has a class assigned but it's not in the active list, add it
    if (!empty($subscriptionStatus['class_id'])) {
        $studentClassId = $subscriptionStatus['class_id'];
        $classExists = false;
        
        foreach ($availableClasses as $class) {
            if ($class['idClasses'] == $studentClassId) {
                $classExists = true;
                break;
            }
        }
        
        // If the student's class is not in the list (likely inactive), fetch and add it
        if (!$classExists) {
            $inactiveClass = $this->classModel->findById($studentClassId);
            if ($inactiveClass) {
                // Add a marker to indicate it's inactive
                $inactiveClass['_is_inactive'] = true;
                $availableClasses[] = $inactiveClass;
                error_log("DEBUG - Added inactive class: " . print_r($inactiveClass, true));
            }
        }
    }
    
    // DEBUG: Log available classes
    error_log("DEBUG - Available Classes count: " . count($availableClasses));
    
    $availableMiscFees = $this->miscFeeModel->getAllActiveFees();

    // --- NEW LOGIC TO GET IDs OF PENDING MISC FEES ---
    // This is needed so we can hide them in the dropdown.
    $pendingMiscFeeIds = [];
    foreach ($pendingFees as $fee) {
        if ($fee['is_misc_fee'] ?? false) {
            // The getUnpaidMiscFeesForStudent method returns the idMiscFee for each record.
            // We need to ensure that key is present in the combined array.
            // Let's modify the getStudentPendingFees method in the Student model to include it.
        }
    }
    // A more direct way:
    $pendingMiscFeeRecords = $this->studentMiscFeeModel->getUnpaidMiscFeesForStudent($studentId);
    $pendingMiscFeeIds = array_column($pendingMiscFeeRecords, 'idMiscFee');
    // --- END NEW LOGIC ---

    $activeClassName = null;
    $subscriptionYearRange = null;
    $subscriptionStatusText = null;

    // Shown when the current subscription carries no open class link, so the
    // "Current / Last Class" field states the last class instead of nothing.
    $lastClass = $this->studentModel->getLastClass($studentId);

    // Prepare data for the view
    $activeSubscription = $subscriptionStatus;
    $activeClassName = $subscriptionStatus['class_name'] ?? null;
    $isExpired = isset($subscriptionStatus['is_expired']) && $subscriptionStatus['is_expired'] == 1;
    
    if (!empty($subscriptionStatus)) {
        // We will use DateTime for consistency
        $startYear = (new \DateTime($subscriptionStatus['commencingDate']))->format('Y');
        $endYear = $subscriptionStatus['endDate'] ? (new \DateTime($subscriptionStatus['endDate']))->format('Y') : 'Present';
        $subscriptionYearRange = ($startYear == $endYear || $endYear === 'Present') ? $startYear : "{$startYear} - {$endYear}";

        if ($isExpired) {
            $endDateFormatted = (new \DateTime($subscriptionStatus['endDate']))->format('F Y');
            $subscriptionStatusText = "(Subscription ended on {$endDateFormatted})";
        }
    }
// Check if the student has a class assigned from their subscription status
   // print_r($subscriptionStatus);
    if (!empty($subscriptionStatus) && !empty($subscriptionStatus['class_id'])) {
        $currentClassId = $subscriptionStatus['class_id'];
        $availableBooks = $this->bookModel->getBooksByClassId($currentClassId);
    }
    $terminationModel  = new TerminationModel(Database::getConnection());
    $terminationRequest = $terminationModel->getActiveRequestForStudent($studentId);

    View::render('fee/student_fees', [
        'student' => $student,
        'pendingFees' => $pendingFees,
        'activeSubscription' => $activeSubscription,
        'allSubscriptions'   => $allSubscriptions,
        'activeClassName' => $activeClassName,
        'lastClass' => $lastClass,
        'subscriptionYearRange' => $subscriptionYearRange,
        'subscriptionStatusText' => $subscriptionStatusText,
        'isExpired' => $isExpired,
        'availableSubscriptions' => $availableSubscriptions,
        'availableClasses' => $availableClasses,
        'availableMiscFees' => $availableMiscFees,
        'pendingMiscFeeIds' => $pendingMiscFeeIds,
        'availableBooks' => $availableBooks,
        'overlappingPairs'  => $overlappingPairs,
        'overlappingSubIds' => $overlappingSubIds,
        'subPaymentCounts'  => $subPaymentCounts,
        'terminationRequest' => $terminationRequest,
        // Drives the payment form: Cash disappears once today's drawer is closed.
        'cashDayClosed' => (new CashReportService(Database::getConnection()))->isDayClosed(),
        'creditBalance' => (new StudentCredit(Database::getConnection()))->balance($studentId),
        'creditHistory' => (new StudentCredit(Database::getConnection()))->history($studentId, 10),
        // Written-off charges are absent from $pendingFees above, so they are surfaced
        // separately — otherwise the balance would simply appear to have shrunk.
        'badDebt'       => (new \App\Models\BadDebt(Database::getConnection()))->forStudent($studentId),
        'isSuperAdmin'  => (bool)Session::get('is_super_admin'),
        'message' => Session::flash('message'),
        'error' => Session::flash('error'),
        'warning' => Session::flash('warning')
    ]);
}
    public function renewSubscription()
    {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $student = Session::get('current_student');
            if (!$student) {
                Session::flash('error', 'Student session expired. Please search for the student again.');
                header('Location: /admin/fees');
                exit();
            }

            
        $subscriptionTypeId = filter_input(INPUT_POST, 'subscription_type_id', FILTER_VALIDATE_INT);
        $classId            = filter_input(INPUT_POST, 'class_id', FILTER_VALIDATE_INT);
        $startDate          = filter_input(INPUT_POST, 'start_date');
        $endDate            = filter_input(INPUT_POST, 'end_date');

            // Basic validation
            if (!$subscriptionTypeId || !$startDate || !$endDate) {
                Session::flash('error', 'Invalid renewal data. Please select subscription, start, and end dates.');
                header('Location: /admin/fees/student/' . $student['idStudent']);
                exit();
            }

            // Validate dates format
            if (!strtotime($startDate) || !strtotime($endDate)) {
                 Session::flash('error', 'Invalid date format provided.');
                 header('Location: /admin/fees/student/' . $student['idStudent']);
                 exit();
            }
            
            if (strtotime($startDate) > strtotime($endDate)) {
                Session::flash('error', 'Start date cannot be after the end date.');
                header('Location: /admin/fees/student/' . $student['idStudent']);
                exit();
            }

            // Process renewal
            try {
                $success = $this->feeService->createSubscriptionAndAssignClass(
                $student['idStudent'],
                $subscriptionTypeId,
                $classId,
                $startDate,
                $endDate
            );

                if ($success) {
                    Session::flash('message', 'Subscription added and student assigned to class successfully!');
                } else {
                    Session::flash('error', 'Failed to complete the operation. Please try again.');
                }
            } catch (\Exception $e) {
                error_log("Subscription/Class Assignment Error: " . $e->getMessage());
                Session::flash('error', 'An error occurred: ' . $e->getMessage());
            }


            // Redirect back to student details page
            header('Location: /admin/fees/student/' . $student['idStudent']);
            exit();
        }
        // Redirect if not POST
        $currentStudentId = Session::get('current_student')['idStudent'] ?? '';
        header('Location: /admin/fees/student/' . $currentStudentId);
        exit();
    }
    


/**
 * Handles the UPDATE of an existing subscription.
 */
public function updateSubscription()
{
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $student = Session::get('current_student');
        if (!$student) {
            Session::flash('error', 'Student session expired.');
            header('Location: /admin/fees');
            exit();
        }

        // --- CORRECT THE TYPE CASTING HERE ---
        // filter_input will return a string or null. Cast the ID to an integer.
        $studentSubscriptionId = (int) filter_input(INPUT_POST, 'student_subscription_id', FILTER_SANITIZE_NUMBER_INT);
        // --- ---

        $subscriptionTypeId    = filter_input(INPUT_POST, 'subscription_type_id', FILTER_VALIDATE_INT);
        $classId               = filter_input(INPUT_POST, 'class_id', FILTER_VALIDATE_INT);
        $startDate             = filter_input(INPUT_POST, 'start_date');
        $endDate               = filter_input(INPUT_POST, 'end_date');

        // --- Update Validation ---
        // The cast to int will make it 0 if it's invalid, so this check still works.
        if (!$studentSubscriptionId || !$subscriptionTypeId || !$classId || !$startDate || !$endDate) {
            Session::flash('error', 'Invalid data provided for update.');
            header('Location: /admin/fees/student/' . $student['idStudent']);
            exit();
        }
        // ... (add more robust date validation if needed)

        try {
            // Now, $studentSubscriptionId is guaranteed to be an integer when passed to the service.
            $success = $this->feeService->updateSubscriptionAndClass(
                $studentSubscriptionId,
                $subscriptionTypeId,
                $classId,
                $startDate,
                $endDate
            );

            if ($success) {
                Session::flash('message', 'Subscription updated successfully!');
            } else {
                Session::flash('error', 'Failed to update subscription.');
            }
        } catch (\Exception $e) {
            error_log("Subscription Update Error: " . $e->getMessage());
            Session::flash('error', 'An error occurred during the update: ' . $e->getMessage());
        }

        header('Location: /admin/fees/student/' . $student['idStudent']);
        exit();
    }
}

    /**
     * AJAX endpoint to update subscription dates only (used from active students page).
     */
    public function updateSubscriptionDates()
    {
        header('Content-Type: application/json');
        $data = json_decode(file_get_contents('php://input'), true);

        $studentSubscriptionId = filter_var($data['student_subscription_id'] ?? null, FILTER_VALIDATE_INT);
        $startDate = $data['start_date'] ?? null;
        $endDate = $data['end_date'] ?? null; // Can be empty string to set NULL

        if (!$studentSubscriptionId || !$startDate) {
            echo json_encode(['success' => false, 'message' => 'Missing required fields.']);
            return;
        }

        // Validate date formats
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $startDate)) {
            echo json_encode(['success' => false, 'message' => 'Invalid start date format.']);
            return;
        }
        if (!empty($endDate) && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $endDate)) {
            echo json_encode(['success' => false, 'message' => 'Invalid end date format.']);
            return;
        }
        if (!empty($endDate) && $endDate < $startDate) {
            echo json_encode(['success' => false, 'message' => 'End date cannot be before start date.']);
            return;
        }

        try {
            $db = \App\Config\Database::getConnection();
            $sql = "UPDATE student_subscription 
                    SET commencingDate = :startDate, 
                        endDate = :endDate,
                        update_date = NOW() 
                    WHERE idStudentSubscription = :id";
            $stmt = $db->prepare($sql);
            $stmt->execute([
                // Billing runs by whole month, so store the month the admin chose.
                ':startDate' => \App\Core\BillingPeriod::startOfMonth($startDate),
                ':endDate' => !empty($endDate) ? $endDate : null,
                ':id' => $studentSubscriptionId
            ]);

            echo json_encode(['success' => true, 'message' => 'Subscription dates updated successfully.']);
        } catch (\Exception $e) {
            error_log("Subscription date update error: " . $e->getMessage());
            echo json_encode(['success' => false, 'message' => 'Database error: ' . $e->getMessage()]);
        }
    }
    
    /**
     * AJAX endpoint: correct a historical subscription (Option A — Adjustment Record).
     * Receives JSON body, returns JSON response.
     */
    /**
     * AJAX endpoint: merge two overlapping subscriptions for the same student.
     * Moves all payments from the discard sub to the keep sub, then deactivates the discard.
     */
    public function mergeSubscriptions(): void
    {
        // Buffer any stray output so it does not corrupt the JSON response
        ob_start();

        try {
            $raw  = file_get_contents('php://input');
            $data = json_decode($raw, true);

            if (!is_array($data)) {
                ob_end_clean();
                header('Content-Type: application/json');
                echo json_encode(['success' => false, 'message' => 'Invalid JSON body.']);
                return;
            }

            $keepSubId    = filter_var($data['keep_sub_id']    ?? 0, FILTER_VALIDATE_INT);
            $discardSubId = filter_var($data['discard_sub_id'] ?? 0, FILTER_VALIDATE_INT);

            if (!$keepSubId || !$discardSubId || $keepSubId === $discardSubId) {
                ob_end_clean();
                header('Content-Type: application/json');
                echo json_encode(['success' => false, 'message' => 'Invalid subscription IDs provided.']);
                return;
            }

            $result = $this->subscriptionModel->mergeSubscriptions((int)$keepSubId, (int)$discardSubId);

            ob_end_clean();
            header('Content-Type: application/json');
            echo json_encode(['success' => true, 'data' => $result]);

        } catch (\Throwable $e) {
            ob_end_clean();
            error_log('mergeSubscriptions error: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        }
    }

    public function correctSubscription(): void
    {
        header('Content-Type: application/json');

        $data = json_decode(file_get_contents('php://input'), true);

        $studentSubscriptionId = filter_var($data['student_subscription_id'] ?? null, FILTER_VALIDATE_INT);
        $subscriptionTypeId    = filter_var($data['subscription_type_id']    ?? null, FILTER_VALIDATE_INT);
        $classId               = filter_var($data['class_id']                ?? null, FILTER_VALIDATE_INT);
        $startDate             = $data['start_date'] ?? '';
        $endDate               = $data['end_date']   ?? '';
        $reason                = trim($data['reason'] ?? '');

        // --- Validate ---
        if (!$studentSubscriptionId || !$subscriptionTypeId || !$classId) {
            echo json_encode(['success' => false, 'message' => 'Missing required fields.']);
            return;
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $startDate) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $endDate)) {
            echo json_encode(['success' => false, 'message' => 'Invalid date format.']);
            return;
        }
        if ($endDate < $startDate) {
            echo json_encode(['success' => false, 'message' => 'End date cannot be before start date.']);
            return;
        }
        if ($reason === '') {
            echo json_encode(['success' => false, 'message' => 'A reason is required for the correction.']);
            return;
        }

        $adminId = Session::get('admin_id');

        try {
            $result = $this->feeService->correctSubscription(
                $studentSubscriptionId,
                $subscriptionTypeId,
                $classId,
                $startDate,
                $endDate,
                $reason,
                $adminId ? (int)$adminId : null
            );
            echo json_encode(['success' => true, 'data' => $result]);
        } catch (\Exception $e) {
            error_log('correctSubscription error: ' . $e->getMessage());
            echo json_encode(['success' => false, 'message' => 'An error occurred: ' . $e->getMessage()]);
        }
    }

    /**
     * Handles the AJAX request to charge a new miscellaneous fee to a student.
     * Supports two modes:
     *   A) Catalog fee: misc_fee_id + amount → standard flow with year-duplicate check.
     *   B) Custom one-off: custom_name + amount (+ optional description) → no duplicate check.
     */
    public function chargeMiscFee()
    {
        header('Content-Type: application/json');
        $data = json_decode(file_get_contents('php://input'), true);

        $studentId    = filter_var($data['student_id']   ?? null, FILTER_VALIDATE_INT);
        $miscFeeId    = filter_var($data['misc_fee_id']  ?? null, FILTER_VALIDATE_INT);
        $amount       = filter_var($data['amount']       ?? null, FILTER_VALIDATE_FLOAT);
        $dueDateString = $data['due_date'] ?? 'now';
        $customName   = trim($data['custom_name']   ?? '');
        $description  = trim($data['description']   ?? '');
        $adminId      = Session::get('admin_id');
        $isCustom     = ($customName !== '' && !$miscFeeId);

        // --- Input validation ---
        if (!$studentId || !$amount || $amount <= 0) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Invalid data provided.']);
            exit();
        }
        if (!$isCustom && !$miscFeeId) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'A fee type or a custom name is required.']);
            exit();
        }
        if ($isCustom && $customName === '') {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Custom fee label cannot be empty.']);
            exit();
        }
        if (!$adminId) {
            http_response_code(401);
            echo json_encode(['success' => false, 'message' => 'Session expired. Please log in again.']);
            exit();
        }

        try {
            $dueDate    = new \DateTime($dueDateString);
            $chargeYear = (int) $dueDate->format('Y');

            if ($isCustom) {
                // --- Path B: Custom one-off ---
                // createOrGetFee with default_amount=0 keeps it out of the catalog dropdown
                $miscFeeId = $this->miscFeeModel->createOrGetFee($customName, 0.00);
                $chargeId  = $this->studentMiscFeeModel->createOneOffCharge(
                    $studentId,
                    $miscFeeId,
                    $amount,
                    $dueDate->format('Y-m-d'),
                    $adminId,
                    $description ?: null
                );
            } else {
                // --- Path A: Catalog fee with year-duplicate check ---
                if ($this->studentMiscFeeModel->hasChargeForYear($studentId, $miscFeeId, $chargeYear)) {
                    http_response_code(409);
                    echo json_encode(['success' => false, 'message' => 'This fee has already been charged to the student for this year.']);
                    exit();
                }
                $chargeId = $this->studentMiscFeeModel->createCharge(
                    $studentId,
                    $miscFeeId,
                    $amount,
                    $dueDate->format('Y-m-d'),
                    $adminId
                );
            }

            if ($chargeId) {
                $newChargeDetails = $this->studentMiscFeeModel->getChargeById($chargeId);
                echo json_encode([
                    'success'   => true,
                    'message'   => 'Fee has been successfully charged.',
                    'newCharge' => $newChargeDetails,
                ]);
            } else {
                http_response_code(500);
                echo json_encode(['success' => false, 'message' => 'Could not charge the fee. A database error occurred.']);
            }
        } catch (\Exception $e) {
            error_log('Charge Misc Fee Error: ' . $e->getMessage());
            http_response_code(500);
            echo json_encode(['success' => false, 'message' => 'An internal server error occurred.']);
        }
        exit();
    }
    
    
public function removeMiscCharge()
{
    header('Content-Type: application/json');
    $data = json_decode(file_get_contents('php://input'), true);

    $chargeId = filter_var($data['charge_id'] ?? null, FILTER_VALIDATE_INT);
    $adminId = Session::get('admin_id'); // For security/audit trail

    if (!$chargeId) {
        http_response_code(400); // Bad Request
        echo json_encode(['success' => false, 'message' => 'Invalid Fee ID provided.']);
        exit();
    }
    
    if (!$adminId) {
        http_response_code(401); // Unauthorized
        echo json_encode(['success' => false, 'message' => 'Session expired. Please log in again.']);
        exit();
    }

    try {
        // We can call the model directly for this simple delete operation
        $success = $this->studentMiscFeeModel->deleteCharge($chargeId);

        if ($success) {
            echo json_encode(['success' => true, 'message' => 'Fee charge removed successfully.']);
        } else {
            // This could happen if the ID doesn't exist or the delete fails
            http_response_code(404); // Not Found
            echo json_encode(['success' => false, 'message' => 'Fee charge not found or could not be removed.']);
        }
    } catch (\Exception $e) {
        error_log("Remove Misc Charge Error: " . $e->getMessage());
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'An internal server error occurred.']);
    }
    exit();
}
    // app/Controllers/FeeController.php
public function chargeBookSale()
{
    header('Content-Type: application/json');
    $data = json_decode(file_get_contents('php://input'), true);

    $studentId   = filter_var($data['student_id'] ?? null, FILTER_VALIDATE_INT);
    $books       = $data['books'] ?? [];
    $totalAmount = filter_var($data['total_amount'] ?? null, FILTER_VALIDATE_FLOAT);
    $adminId     = Session::get('admin_id');

    if (!$studentId || empty($books) || !$totalAmount || $totalAmount <= 0) {
        echo json_encode(['success' => false, 'message' => 'Invalid data provided.']);
        return;
    }

    try {
        // We use the FeeService to handle the business logic
        $success = $this->feeService->createBookSaleCharge($studentId, $books, $totalAmount, $adminId);

        if ($success) {
            echo json_encode(['success' => true, 'message' => 'Book sale has been charged to the student.']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Could not charge the book sale.']);
        }
    } catch (\Exception $e) {
        error_log("Charge Book Sale Error: " . $e->getMessage());
        echo json_encode(['success' => false, 'message' => 'An internal server error occurred.']);
    }
}

/**
 * Display complete payment history for a student
 */
public function showPaymentHistory(int $studentId)
{
    // Get student details
    $student = $this->studentModel->findStudentById($studentId);
    if (!$student) {
        Session::flash('error', 'Student not found.');
        header('Location: /admin/fees');
        exit();
    }

    // Get all payments for this student (no pagination initially, can add later if needed)
    $paymentModel = new Payment(Database::getConnection());
    $allPayments = $paymentModel->getPaymentsByStudentId($studentId, 10000, 0); // Large limit to get all
    
    // Calculate total amount paid
    $totalPaid = array_sum(array_column($allPayments, 'amount'));
    
    View::render('fee/payment_history', [
        'student' => $student,
        'payments' => $allPayments,
        'totalPaid' => $totalPaid
    ]);
}

/**
 * Download payment history as PDF
 */
public function downloadPaymentHistoryPdf(int $studentId)
{
    // Get student details
    $student = $this->studentModel->findStudentById($studentId);
    if (!$student) {
        Session::flash('error', 'Student not found.');
        header('Location: /admin/fees');
        exit();
    }

    // Get all payments
    $paymentModel = new Payment(Database::getConnection());
    $allPayments = $paymentModel->getPaymentsByStudentId($studentId, 10000, 0);
    
    // Calculate total
    $totalPaid = array_sum(array_column($allPayments, 'amount'));
    
    // Generate PDF using PdfService
    $pdfService = new PdfService();
    $pdfContent = $pdfService->generatePaymentHistoryPdf($student, $allPayments, $totalPaid);
    
    // Output PDF
    $filename = 'Payment_History_' . $student['gRNumber'] . '_' . date('Y-m-d') . '.pdf';
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Content-Length: ' . strlen($pdfContent));
    echo $pdfContent;
    exit();
}

/**
 * Show edit student details form
 */
public function showEditStudent(int $studentId)
{
    // Get student with parent details
    $student = $this->studentModel->findStudentById($studentId);
    if (!$student) {
        Session::flash('error', 'Student not found.');
        header('Location: /admin/fees');
        exit();
    }

    // The plan the family is currently billed on. The form uses it to lock the
    // transport toggle on, and updateStudent() enforces the same rule on save.
    $planHasTransport = $this->studentModel->activeSubscriptionHasTransport($studentId);
    $activeSubscription = $planHasTransport === null ? null : ['has_transport' => (int)$planHasTransport];

    View::render('fee/edit_student', [
        'student' => $student,
        'activeSubscription' => $activeSubscription
    ]);
}

/**
 * Update student and parent details
 */
public function updateStudent(int $studentId)
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        header('Location: /admin/fees');
        exit();
    }

    // Get student first to verify existence
    $student = $this->studentModel->findStudentById($studentId);
    if (!$student) {
        Session::flash('error', 'Student not found.');
        header('Location: /admin/fees');
        exit();
    }

    try {
        // Prepare student data
        $studentData = [
            'name' => trim($_POST['student_name'] ?? ''),
            'gRNumber' => trim($_POST['gr_number'] ?? ''),
            'cpr' => trim($_POST['student_cpr'] ?? ''),
            'dob' => trim($_POST['student_dob'] ?? ''),
            'gender' => trim($_POST['student_gender'] ?? ''),
            'nationality' => trim($_POST['student_nationality'] ?? ''),
            'place' => trim($_POST['student_place'] ?? ''),
            // Unchecked boxes are simply absent from the POST, so absence means 'no'.
            'transport' => !empty($_POST['student_transport']) ? 1 : 0,
            'bus_stop' => trim($_POST['student_bus_stop'] ?? '')
        ];

        // Prepare parent data
        $parentData = [
            'name' => trim($_POST['parent_name'] ?? ''),
            'cpr' => trim($_POST['parent_cpr'] ?? ''),
            'phone' => trim($_POST['parent_phone'] ?? ''),
            'whatsapp' => trim($_POST['parent_whatsapp'] ?? ''),
            'email' => trim($_POST['parent_email'] ?? ''),
            'gender' => trim($_POST['parent_gender'] ?? ''),
            'nationality' => trim($_POST['parent_nationality'] ?? ''),
            'occupation' => trim($_POST['parent_occupation'] ?? ''),
            'place' => trim($_POST['parent_place'] ?? ''),
            'benefit_pay' => trim($_POST['parent_benefit_pay'] ?? '')
        ];

        // Validate required fields
        if (empty($studentData['name']) || empty($studentData['gRNumber'])) {
            Session::flash('error', 'Student name and GR number are required.');
            header('Location: /admin/fees/student/' . $studentId . '/edit');
            exit();
        }

        if (empty($parentData['name']) || empty($parentData['phone'])) {
            Session::flash('error', 'Parent name and phone are required.');
            header('Location: /admin/fees/student/' . $studentId . '/edit');
            exit();
        }

        // A student billed on a transport plan cannot be saved as not using transport.
        // The family is paying for the bus, so the marker saying otherwise would drop
        // them off every transport list while the charge keeps appearing on their fees.
        // Enforced here rather than only in the form: the form can be bypassed, this
        // cannot. The opposite case — marked as using transport on a plan without it —
        // stays allowed, since the office may be recording a genuine arrangement.
        $planHasTransport = $this->studentModel->activeSubscriptionHasTransport($studentId);
        if ($planHasTransport === true && empty($studentData['transport'])) {
            Session::flash(
                'error',
                'This student is on a subscription that includes transport, so transport cannot be '
                . 'switched off. Move them to a plan without transport first, then clear the marker.'
            );
            header('Location: /admin/fees/student/' . $studentId . '/edit');
            exit();
        }

        // GR numbers are unique per student. Checked here so the admin is told which
        // number clashed, rather than meeting a driver error as "please try again".
        if ($this->studentModel->grNumberExists($studentData['gRNumber'], $studentId)) {
            Session::flash(
                'error',
                'GR number ' . htmlspecialchars($studentData['gRNumber']) . ' already belongs to '
                . 'another student. Every student must have their own GR number.'
            );
            header('Location: /admin/fees/student/' . $studentId . '/edit');
            exit();
        }

        // Update student
        $studentUpdated = $this->studentModel->updateStudentDetails($studentId, $studentData);

        // Update parent if parent ID exists
        if (!empty($student['idParents'])) {
            $parentModel = new \App\Models\ParentModel(Database::getConnection());
            $parentUpdated = $parentModel->updateParentDetails($student['idParents'], $parentData);
        }

        Session::flash('success', 'Student details updated successfully.');
        header('Location: /admin/fees/student/' . $studentId);
        exit();

    } catch (\Exception $e) {
        error_log("Error updating student details: " . $e->getMessage());
        Session::flash('error', 'Failed to update student details. Please try again.');
        header('Location: /admin/fees/student/' . $studentId . '/edit');
        exit();
    }
}
}
