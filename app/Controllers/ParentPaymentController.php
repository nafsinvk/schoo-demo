<?php

namespace App\Controllers;

use App\Core\View;
use App\Core\Session;
use App\Services\FeeService;
use App\Services\MPGSService;
use App\Services\BenefitPaymentService;
use App\Middleware\AuthMiddleware;
use App\Models\Student;
use App\Models\Payment;
use App\Models\Subscription;
use App\Models\ClassModel;
use App\Models\MiscellaneousFeeModel;
use App\Models\StudentMiscFeeModel;
use App\Models\GatewayTransactionModel;
use App\Models\PaymentIntent;
use App\Config\Database;
use App\Core\Paginator;
use App\Models\TerminationModel;

class ParentPaymentController
{
    // --- Reusable Properties for Services and Models ---
    private MPGSService $mpgsService;
    private BenefitPaymentService $benefitService;
    private FeeService $feeService;
    private Student $studentModel;
    private Payment $paymentModel; // Added for stateless success page
    private GatewayTransactionModel $gatewayLogModel;
    private PaymentIntent $intentModel;
    private \App\Models\ParentModel $parentModel;
    private \PDO $db; // Store the DB connection

    public function __construct()
    {
        // Parent Authentication Check
       AuthMiddleware::requireParent();

        // --- Instantiate and Assign all Dependencies ---
        $this->db = Database::getConnection();
        $this->studentModel = new Student($this->db);
        $this->paymentModel = new Payment($this->db);
        $subscriptionModel = new Subscription($this->db);
        $classModel = new ClassModel($this->db);
        $miscFeeModel = new MiscellaneousFeeModel($this->db);
        $studentMiscFeeModel = new StudentMiscFeeModel($this->db);
        $emailService = new \App\Services\EmailService();
        $pdfService = new \App\Services\PdfService();

        $this->feeService = new FeeService(
            $this->studentModel,
            $this->paymentModel,
            $emailService,
            $pdfService,
            $this->db,
            $subscriptionModel,
            $classModel,
            $studentMiscFeeModel,
            $miscFeeModel
        );

        $this->mpgsService = new MPGSService();
        $this->benefitService = new BenefitPaymentService();
        $this->gatewayLogModel = new GatewayTransactionModel($this->db);
        $this->intentModel = new PaymentIntent($this->db);
        $this->parentModel = new \App\Models\ParentModel($this->db);
    }

    public function dashboard()
    {
        $parentId = Session::get('parent_id');
        $children = $this->studentModel->findChildrenWithStatusByParentId($parentId);

        if (empty($children)) {
            Session::flash('error', 'No students are associated with your account.');
        }
        $childrenWithPayments = [];
        foreach ($children as $child) {
            // Get pending fees (which is already set up)
            $pendingFees = $this->feeService->getStudentPendingFees($child['idStudent'], true, ['bad_debt' => \App\Models\BadDebt::ALL]);
            // Get payment history (new call)
            $paymentHistory = $this->paymentModel->getPaymentsByStudentId($child['idStudent'],10, 0);

            $childrenWithPayments[] = array_merge($child, [
                'pendingFees' => $pendingFees,
                'paymentHistory' => $paymentHistory
            ]);
        }
        $terminationModel = new TerminationModel(Database::getConnection());
        foreach ($childrenWithPayments as &$c) {
            $c['termination_request'] = $terminationModel->getActiveRequestForStudent((int)$c['idStudent']);
        }
        unset($c);

        View::render('parent/dashboard', [
            'children' => $childrenWithPayments,
            'message' => Session::flash('message'),
            'error' => Session::flash('error')
        ], 'parent_layout');
    }

    public function showChildFeePage(int $studentId)
    {
        $parentId = Session::get('parent_id');
        $children = $this->studentModel->findChildrenWithStatusByParentId($parentId);
        $isAuthorized = in_array($studentId, array_column($children, 'idStudent'));

        if (!$isAuthorized) {
            Session::flash('error', 'You are not authorized to view this student\'s records.');
            header('Location: /parent/dashboard');
            exit();
        }

        $student = $this->studentModel->findStudentById($studentId);
        if (!$student) {
            Session::flash('error', 'The requested student could not be found.');
            header('Location: /parent/dashboard');
            exit();
        }
        
        $pendingFees = $this->feeService->getStudentPendingFees($studentId, true, ['bad_debt' => \App\Models\BadDebt::ALL]);

        Session::set('student_id', $student['idStudent']);
        Session::set('current_child', $student);

        // Check if Benefit gateway should be shown (testing phase)
        $showBenefitGateway = $this->shouldShowBenefitGateway($parentId);

        $terminationModel   = new TerminationModel(Database::getConnection());
        $terminationRequest = $terminationModel->getActiveRequestForStudent($studentId);

        View::render('parent/child_fees', [
            'student' => $student,
            'pendingFees' => $pendingFees,
            // Read-only: parents see what is on account, but still pay whole months online.
            'creditBalance' => (new \App\Models\StudentCredit(\App\Config\Database::getConnection()))
                                    ->balance((int)$student['idStudent']),
            'terminationRequest' => $terminationRequest,
            'is_quickpay' => Session::has('is_quick_pay'),
            'showBenefitGateway' => $showBenefitGateway,
            'message' => Session::flash('message'),
            'error' => Session::flash('error')
        ], 'parent_layout');
    }

    /**
     * Determines if Benefit Payment Gateway option should be shown to the parent.
     * During testing phase, only show for specific email.
     * 
     * @param int $parentId
     * @return bool
     */
    private function shouldShowBenefitGateway(int $parentId): bool
    {
        // Get parent details
        $parent = $this->parentModel->findById($parentId);
        
        if (!$parent || empty($parent['email'])) {
            return false;
        }

        // Who may pay online. This was a hard-coded single address left over from testing,
        // which quietly restricted the feature to one family. It is now configuration:
        //
        //   ONLINE_PAYMENT_ALLOWLIST unset or 'all'  -> everyone (the default)
        //   a comma-separated list of addresses      -> only those, for a staged rollout
        //   'none'                                   -> nobody, feature off
        $allowlist = trim((string)($_ENV['ONLINE_PAYMENT_ALLOWLIST'] ?? 'all'));

        if ($allowlist === '' || strcasecmp($allowlist, 'all') === 0) {
            return true;
        }
        if (strcasecmp($allowlist, 'none') === 0) {
            return false;
        }

        $permitted = array_filter(array_map(
            static fn(string $e): string => strtolower(trim($e)),
            explode(',', $allowlist)
        ));

        return in_array(strtolower(trim($parent['email'])), $permitted, true);
    }

    public function processCheckout()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: /parent/dashboard');
            exit();
        }

        $studentId = Session::get('student_id');
        if (!$studentId) {
            Session::flash('error', 'Your session has expired. Please try again.');
            header('Location: /parent/dashboard');
            exit();
        }

        // Get selected gateway type (default to MPGS for credit cards)
        $gatewayType = $_POST['gateway_type'] ?? 'mpgs';
        
        $selectedFeeStrings = $_POST['selected_fees'] ?? [];
        
        $allPendingFees = $this->feeService->getStudentPendingFees($studentId, true, ['bad_debt' => \App\Models\BadDebt::ALL]);
        $feesToPay = [];
        $totalAmount = 0;
        
        // This logic correctly parses both subscription and misc fee strings
        foreach ($selectedFeeStrings as $feeString) {
            if (str_starts_with($feeString, 'sub-')) {
                list(, $idSub, $year, $month) = explode('-', $feeString);
                foreach ($allPendingFees as $pendingFee) {
                    if (!($pendingFee['is_misc_fee'] ?? false) && ($pendingFee['idStudentSubscription'] ?? null) == $idSub && $pendingFee['year'] == $year && $pendingFee['month_num'] == $month) {
                        $feesToPay[] = $pendingFee;
                        $totalAmount += $pendingFee['fee_amount'];
                        break;
                    }
                }
            } elseif (str_starts_with($feeString, 'misc-')) {
                list(, $idMisc) = explode('-', $feeString);
                foreach ($allPendingFees as $pendingFee) {
                    if (($pendingFee['is_misc_fee'] ?? false) && ($pendingFee['idStudentMiscFee'] ?? null) == $idMisc) {
                        $feesToPay[] = $pendingFee;
                        $totalAmount += $pendingFee['fee_amount'];
                        break;
                    }
                }
            }
        }
        
        if ($totalAmount <= 0) {
            Session::flash('error', 'You must select at least one valid fee to pay.');
            header('Location: /parent/fees/' . $studentId);
            exit();
        }

        // Unpredictable reference. The old 'RSC-{studentId}-{time()}' format put the
        // student id in plain text and left only a one-second timestamp to guess, which
        // was enough to pull up another family's receipt.
        $orderId = 'RSC-' . bin2hex(random_bytes(12));

        // Persist the intent. It has to outlive the session because the Benefit gateway
        // calls us back server-to-server, and because the success page needs something
        // owned by a known parent to authorise against.
        $created = $this->intentModel->create(
            $orderId,
            (int)Session::get('parent_id'),
            (int)$studentId,
            $gatewayType,
            (float)$totalAmount,
            ['fees_to_pay' => $feesToPay, 'books_to_pay' => []]
        );

        if (!$created) {
            error_log("Failed to open payment intent {$orderId}");
            Session::flash('error', 'We could not start your payment. Please try again.');
            header('Location: /parent/fees/' . $studentId);
            exit();
        }

        // Kept only so the browser knows which reference it is mid-flow; it is never
        // trusted as the source of truth for what is being paid.
        Session::set('payment_reference', $orderId);

        try {
            $description = "Payment for " . count($feesToPay) . " fee item(s)";
            
            // Route to appropriate gateway based on selection
            if ($gatewayType === 'benefit') {
                // Benefit Payment Gateway Flow (as per Benefit Integration Guide v1.4)
                $baseUrl = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http') . '://' . $_SERVER['HTTP_HOST'];
                
                $paymentData = [
                    'amount' => $totalAmount,
                    'trackId' => $orderId,
                    'udf2' => 'Student ID: ' . $studentId,
                    'udf3' => $description,
                    'udf4' => 'RSC',
                    'udf5' => date('Y-m-d H:i:s'),
                    'responseURL' => $baseUrl . '/parent/payment/benefit/callback',
                    'errorURL' => $baseUrl . '/parent/payment/benefit/error?order=' . urlencode($orderId)
                ];
                
                $response = $this->benefitService->createPaymentSession($paymentData);

                if ($response['success'] && isset($response['paymentUrl'])) {
                    // Record Benefit's own id against the intent, not the session
                    $this->intentModel->attachGatewayReference($orderId, (string)$response['paymentId']);

                    // Redirect to Benefit hosted payment page
                    header("Location: " . $response['paymentUrl']);
                    exit();
                } else {
                    $errorMsg = $response['message'] ?? 'Unknown error';
                    throw new \Exception("Failed to create Benefit payment session: " . $errorMsg);
                }
            } else {
                // Default to MPGS (Credit Cards)
                $mpgsResponse = $this->mpgsService->createCheckoutSession($orderId, $totalAmount, 'BHD', $description);
                
                if (isset($mpgsResponse['session']['id']) && $mpgsResponse['result'] === 'SUCCESS') {
                    $sessionId = $mpgsResponse['session']['id'];
                    header("Location: /parent/payment/checkout?session={$sessionId}");
                    exit();
                } else {
                    throw new \Exception("Failed to create MPGS session. Response: " . json_encode($mpgsResponse));
                }
            }
        } catch (\Exception $e) {
            error_log("Payment Gateway Create Session Error: " . $e->getMessage());
            Session::flash('error', 'Could not connect to the payment gateway. Please try again later.');
            header('Location: /parent/fees/' . $studentId);
            exit();
        }
    }

    public function showCheckoutPage()
    {
        $sessionId = filter_input(INPUT_GET, 'session', FILTER_SANITIZE_SPECIAL_CHARS);
        $merchantId = (string) ($_ENV['MPGS_MERCHANT_ID'] ?? '');
        if (!$sessionId || !$merchantId) {
            Session::flash('error', 'Could not initialize payment. Please try again.');
            header('Location: /parent/dashboard');
            exit();
        }
        
        View::render('parent/checkout', [
            'sessionId' => $sessionId,
            'merchantId' => $merchantId
        ], null); // Render without any layout
    }

    /**
     * MPGS return URL. The browser lands here after the hosted checkout.
     */
    public function paymentCallback()
    {
        $reference = (string)(filter_input(INPUT_GET, 'order', FILTER_SANITIZE_SPECIAL_CHARS)
                     ?: Session::get('payment_reference'));

        $intent = $reference !== '' ? $this->intentModel->findByReference($reference) : null;

        if (!$intent || (int)$intent['parent_id'] !== (int)Session::get('parent_id')) {
            Session::flash('error', 'We could not find that payment. Please try again.');
            header('Location: /parent/dashboard');
            exit();
        }

        // Already settled by an earlier callback — show the receipt, do not re-record.
        if ($intent['status'] === 'completed') {
            header('Location: /parent/payment/success?order=' . urlencode($reference));
            exit();
        }

        try {
            $orderStatus = $this->mpgsService->retrieveOrder($reference);
            $paid = isset($orderStatus['result'])
                && $orderStatus['result'] === 'SUCCESS'
                && in_array($orderStatus['status'] ?? '', ['CAPTURED', 'AUTHENTICATION_SUCCESSFUL'], true);

            if (!$paid) {
                $this->intentModel->markFailed($reference);
                $this->logGateway($reference, json_encode($orderStatus), 'FAILED_GATEWAY');
                Session::flash('error', 'Your payment could not be completed. Please try again.');
                header('Location: /parent/fees/' . $intent['student_id']);
                exit();
            }

            $this->settleIntent($intent, 'online_mpgs', json_encode($orderStatus));

            header('Location: /parent/payment/success?order=' . urlencode($reference));
            exit();

        } catch (\Exception $e) {
            error_log("MPGS Callback Error: " . $e->getMessage());
            Session::flash('error', 'There was a problem verifying your payment. Please contact support.');
            header('Location: /parent/dashboard');
            exit();
        }
    }

    /**
     * Benefit merchant notification. Benefit calls this server-to-server, so there is
     * NO browser session here — everything comes from the intent row keyed by trackId.
     * Must answer with "REDIRECT=url".
     */
    public function benefitPaymentCallback()
    {
        $trandata  = $_GET['trandata'] ?? $_POST['trandata'] ?? null;
        $errorText = $_GET['ErrorText'] ?? $_POST['ErrorText'] ?? null;
        $trackId   = (string)($_GET['trackid'] ?? $_POST['trackid'] ?? '');

        if ($errorText) {
            error_log('Benefit Payment Error: ' . $errorText);
            if ($trackId !== '') {
                $this->logGateway($trackId, json_encode($_GET + $_POST), 'BENEFIT_ERROR');
                $this->intentModel->markFailed($trackId);
            }
            echo "REDIRECT=" . $this->getBaseUrl() . "/parent/payment/benefit/result?order=" . urlencode($trackId) . "&status=error";
            exit();
        }

        if (!$trandata) {
            error_log('Benefit Callback: No trandata received');
            echo "REDIRECT=" . $this->getBaseUrl() . "/parent/dashboard";
            exit();
        }

        try {
            $decryptResult = $this->benefitService->decryptResponse($trandata);

            if (!$decryptResult['success']) {
                error_log('Benefit Decryption Failed: ' . ($decryptResult['message'] ?? 'Unknown error'));
                echo "REDIRECT=" . $this->getBaseUrl() . "/parent/payment/benefit/result?order=" . urlencode($trackId) . "&status=error";
                exit();
            }

            $responseData = $decryptResult['data'];
            $reference    = (string)($responseData['trackId'] ?? $trackId);

            $this->logGateway($reference, json_encode($responseData), 'BENEFIT_CALLBACK');

            $intent = $this->intentModel->findByReference($reference);
            if (!$intent) {
                error_log("Benefit callback for unknown reference: {$reference}");
                echo "REDIRECT=" . $this->getBaseUrl() . "/parent/dashboard";
                exit();
            }

            if (!$this->benefitService->isPaymentSuccessful($responseData)) {
                $this->intentModel->markFailed($reference);
                echo "REDIRECT=" . $this->getBaseUrl() . "/parent/payment/benefit/result?order=" . urlencode($reference) . "&status=declined";
                exit();
            }

            // Settle here, in the notification itself. Doing it on the browser-facing
            // page meant a parent who closed the tab was charged but never recorded.
            $this->settleIntent($intent, 'online_benefit', json_encode($responseData));

            echo "REDIRECT=" . $this->getBaseUrl() . "/parent/payment/benefit/result?order=" . urlencode($reference) . "&status=success";
            exit();

        } catch (\Exception $e) {
            error_log('Benefit Callback Exception: ' . $e->getMessage());
            echo "REDIRECT=" . $this->getBaseUrl() . "/parent/payment/benefit/result?order=" . urlencode($trackId) . "&status=error";
            exit();
        }
    }

    /**
     * Where Benefit sends the parent's browser afterwards. Purely presentational —
     * the payment was already recorded by the notification above, so the ?status
     * parameter cannot be used to fake a successful payment.
     */
    public function benefitPaymentResult()
    {
        $reference = (string)filter_input(INPUT_GET, 'order', FILTER_SANITIZE_SPECIAL_CHARS);
        $intent    = $reference !== '' ? $this->intentModel->findByReference($reference) : null;

        if (!$intent || (int)$intent['parent_id'] !== (int)Session::get('parent_id')) {
            Session::flash('error', 'We could not find that payment. Please contact support if you were charged.');
            header('Location: /parent/dashboard');
            exit();
        }

        if ($intent['status'] === 'completed') {
            header('Location: /parent/payment/success?order=' . urlencode($reference));
            exit();
        }

        $message = match ($intent['status']) {
            'failed'    => 'Payment was declined. Please try again or contact your bank.',
            'cancelled' => 'The payment process was cancelled.',
            default     => 'Your payment is still being confirmed. Refresh in a moment, and contact us if it was charged.',
        };

        Session::flash('error', $message);
        header('Location: /parent/fees/' . $intent['student_id']);
        exit();
    }

    /**
     * Helper method to get base URL
     */
    private function getBaseUrl()
    {
        $protocol = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') ? 'https' : 'http';
        return $protocol . '://' . $_SERVER['HTTP_HOST'];
    }

    /**
     * Handles Benefit payment errors
     */
    public function benefitPaymentError()
    {
        $reference = (string)filter_input(INPUT_GET, 'order', FILTER_SANITIZE_SPECIAL_CHARS);
        $intent    = $reference !== '' ? $this->intentModel->findByReference($reference) : null;

        if ($intent && (int)$intent['parent_id'] === (int)Session::get('parent_id')) {
            $this->intentModel->markFailed($reference);
            Session::flash('error', 'Payment initialization failed. Please try again.');
            header('Location: /parent/fees/' . $intent['student_id']);
        } else {
            Session::flash('error', 'Payment error occurred.');
            header('Location: /parent/dashboard');
        }
        exit();
    }

    /**
     * Records the payments for an intent exactly once.
     *
     * claimForProcessing() is a conditional UPDATE: only the first caller to move the
     * row out of 'pending' proceeds, so simultaneous callbacks cannot both charge.
     */
    private function settleIntent(array $intent, string $method, string $gatewayResponse): void
    {
        $reference = $intent['reference'];

        if (!$this->intentModel->claimForProcessing($reference)) {
            // Another request is settling it, or already has. Nothing to do.
            return;
        }

        try {
            $paymentIds = $this->feeService->processOnlinePayment(
                (int)$intent['student_id'],
                $intent['payload']['fees_to_pay'] ?? [],
                $intent['payload']['books_to_pay'] ?? [],
                $method,
                $reference
            );

            if (empty($paymentIds)) {
                throw new \Exception("Payment succeeded at the gateway but no records were written.");
            }

            $this->intentModel->markCompleted($reference, $paymentIds);
            $this->logGateway($reference, $gatewayResponse, 'SUCCESS', implode('-', $paymentIds));

        } catch (\Exception $e) {
            // Put it back so a retry or a manual replay can pick it up; never leave a
            // paid-but-unrecorded intent stuck in 'processing'.
            $this->intentModel->release($reference);
            $this->logGateway($reference, $gatewayResponse, 'FAILED_INTERNAL');
            error_log("Settlement failed for {$reference}: " . $e->getMessage());
            throw $e;
        }
    }

    /** gateway_transactions has a unique order_id, so a replayed log must not blow up. */
    private function logGateway(string $reference, string $response, string $status, ?string $paymentIds = null): void
    {
        try {
            $this->gatewayLogModel->logTransaction($reference, $response, $status, $paymentIds);
        } catch (\PDOException $e) {
            error_log("Gateway log skipped for {$reference}: " . $e->getMessage());
        }
    }

    /**
     * Shows the final payment success page, fetches receipt data based on order ID.
     */
    public function success()
    {
        $reference = (string)filter_input(INPUT_GET, 'order', FILTER_SANITIZE_SPECIAL_CHARS);

        if ($reference === '') {
            Session::flash('error', 'Invalid success URL. Order identifier is missing.');
            header('Location: /parent/dashboard');
            exit();
        }

        $intent = $this->intentModel->findByReference($reference);

        // Ownership check. Without it, any order reference rendered — and emailed —
        // another family's receipt.
        if (!$intent || (int)$intent['parent_id'] !== (int)Session::get('parent_id')) {
            Session::flash('error', 'You are not authorized to view that receipt.');
            header('Location: /parent/dashboard');
            exit();
        }

        if ($intent['status'] !== 'completed' || empty($intent['payment_ids'])) {
            Session::flash('error', 'That payment has not been confirmed yet. Please contact support if you were charged.');
            header('Location: /parent/fees/' . $intent['student_id']);
            exit();
        }

        $paymentIds = array_filter(array_map('intval', explode('-', $intent['payment_ids'])));

        $allPaymentDetails = [];
        foreach ($paymentIds as $pid) {
            $details = $this->feeService->getPaymentReceiptDetails($pid);
            if ($details) {
                $allPaymentDetails[] = $details;
            }
        }

        if (empty($allPaymentDetails)) {
            Session::flash('error', 'Your payment was recorded, but receipt details could not be retrieved.');
            header('Location: /parent/dashboard');
            exit();
        }

        $receiptIdentifier = implode('-', $paymentIds);

        // Send the e-receipt once per payment, not once per page load.
        if ($this->intentModel->claimReceiptSend($reference)) {
            $parentEmail = $allPaymentDetails[0]['parent_email'] ?? null;
            if ($this->feeService->generateAndSendReceipt($allPaymentDetails, $parentEmail)) {
                Session::flash('message', 'Your payment was successful! A consolidated e-receipt has been sent to your email.');
            } else {
                Session::flash('warning', 'Your payment was successful, but the e-receipt could not be sent. You can download your receipt below.');
            }
        } else {
            Session::flash('message', 'Your payment was successful. You can download your receipt below.');
        }

        Session::remove('payment_reference');

        View::render('parent/success', [
            'payments'          => $allPaymentDetails,
            'receiptIdentifier' => $receiptIdentifier,
            'orderId'           => $reference,
            'message'           => Session::flash('message'),
            'warning'           => Session::flash('warning')
        ], 'parent_layout');
    }

    /**
     * Handles payment cancellation.
     */
    public function cancel()
    {
        Session::flash('warning', 'The payment process was cancelled.');

        $reference = (string)Session::get('payment_reference');
        $intent    = $reference !== '' ? $this->intentModel->findByReference($reference) : null;
        Session::remove('payment_reference');

        if ($intent && (int)$intent['parent_id'] === (int)Session::get('parent_id')) {
            $this->intentModel->markCancelled($reference);
            header('Location: /parent/fees/' . $intent['student_id']);
        } else {
            header('Location: /parent/dashboard');
        }
        exit();
    }
    
    
/**
 * Generates and serves a downloadable consolidated PDF for a parent's transaction.
 * Includes a security check to ensure the parent is authorized.
 *
 * @param string $receiptIdentifier A hyphen-separated string of payment IDs.
 */
public function downloadReceipt(string $receiptIdentifier)
{
    $paymentIds = explode('-', $receiptIdentifier);
    $paymentIds = array_filter(array_map('intval', $paymentIds));

    if (empty($paymentIds)) {
        Session::flash('error', 'Invalid receipt identifier for download.');
        header('Location: /parent/dashboard');
        exit();
    }

    // --- SECURITY CHECK: Verify the logged-in parent owns this receipt ---
    $firstPaymentId = $paymentIds[0];
    $studentId = $this->paymentModel->findStudentIdByPaymentId($firstPaymentId);
    $parentId = Session::get('parent_id');
    $student = $this->studentModel->findStudentById($studentId);

    if (!$student || $student['idParents'] != $parentId) {
        Session::flash('error', 'You are not authorized to download this receipt.');
        header('Location: /parent/dashboard');
        exit();
    }
    // --- END SECURITY CHECK ---

    // Fetch details for all payments in this transaction
    $allPaymentDetails = [];
    foreach ($paymentIds as $pid) {
        $details = $this->feeService->getPaymentReceiptDetails($pid);
        if ($details) {
            $allPaymentDetails[] = $details;
        }
    }

    if (empty($allPaymentDetails)) {
        Session::flash('error', 'Receipt details could not be loaded for download.');
        header('Location: /parent/dashboard');
        exit();
    }

    try {
        // Use the existing service to generate the consolidated PDF content
        $pdfContent = $this->feeService->pdfService->generateConsolidatedReceiptPdf($allPaymentDetails);

        $fileName = "receipt-" . $receiptIdentifier . ".pdf";

        // Set headers and output the PDF for download
        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="' . $fileName . '"');
        header('Cache-Control: max-age=0');
        echo $pdfContent;
        exit();

    } catch (\Exception $e) {
        error_log("Parent PDF Download Error: " . $e->getMessage());
        Session::flash('error', 'Failed to generate your PDF receipt. Please try again.');
        // Redirect back to the success page where the link was
        header('Location: /parent/payment/success?receipt_ids=' . urlencode($receiptIdentifier));
        exit();
    }
}
/**
 * Displays a paginated, full payment history for a specific child.
 */
public function showChildHistory(int $studentId)
{
    // --- Security Check: Ensure parent is authorized ---
    $parentId = Session::get('parent_id');
    $student = $this->studentModel->findStudentById($studentId);
    if (!$student || $student['idParents'] != $parentId) {
        Session::flash('error', 'You are not authorized to view this student\'s history.');
        header('Location: /parent/dashboard');
        exit();
    }
    // --- End Security Check ---

    $currentPage = filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT) ?: 1;
    $recordsPerPage = 15; // Set how many records to show per page

    // Get total count for pagination
    $totalRecords = $this->paymentModel->getPaymentCountByStudentId($studentId);

    // Create a Paginator instance
    $paginator = new Paginator($totalRecords, $recordsPerPage, $currentPage);

    // Fetch the paginated payment history
    $paymentHistory = $this->paymentModel->getPaymentsByStudentId(
        $studentId,
        $paginator->getLimit(),
        $paginator->getOffset()
    );

    // Render the new history view using the parent layout
    View::render('parent/history', [
        'student' => $student,
        'paymentHistory' => $paymentHistory,
        'paginator' => $paginator
    ], 'parent_layout');
}    
    
}