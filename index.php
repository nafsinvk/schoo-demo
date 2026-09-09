<?php
// public_html/index.php
error_reporting(E_ALL);
ini_set('display_errors', 1);


require_once __DIR__ . '/vendor/autoload.php';

$dotenvPath = __DIR__; // Current directory is public_html/
$dotenvFilePath = $dotenvPath . '/.env';

if (!file_exists($dotenvFilePath)) {
    die("<b>Fatal Error: .env file not found at</b> " . htmlspecialchars($dotenvFilePath) . ". Please ensure it's in the public_html/ directory.");
} else {
}

try {
    $dotenv = Dotenv\Dotenv::createImmutable($dotenvPath);
    $dotenv->load(); // Load all variables from .env
    $requiredVars = ['DB_HOST', 'DB_NAME', 'DB_USER', 'DB_PASS', 'MAIL_HOST', 'MAIL_USERNAME', 'MAIL_PASSWORD', 'APP_URL'];
    $missingVars = [];
    foreach ($requiredVars as $var) {
        if (empty($_ENV[$var]) && empty($_SERVER[$var])) { // Check both $_ENV and $_SERVER
            $missingVars[] = $var;
        } else {
        }
    }

    if (!empty($missingVars)) {
        throw new \Exception("Missing required environment variable(s): " . implode(', ', $missingVars));
    }


} catch (Dotenv\Exception\InvalidPathException $e) {
    die("<b>Fatal Error:</b> .env file not found. Please create it in the project root (public_html/). " . $e->getMessage());
} catch (\Exception $e) { // Catch our custom Exception or original ValidationException if used
    die("<b>Fatal Error:</b> " . htmlspecialchars($e->getMessage()) . " Please check your .env file.");
}
// --- End Enhanced .env Loading ---

// Load application configuration (defines constants like APP_NAME, LOGO_PATH etc.)
require_once __DIR__ . '/app/Config/App.php'; // Path should be correct now


use App\Core\Router;
use App\Core\Session;
use App\Core\Csrf;

// Start session
Session::start();

// Verify the CSRF token on every state-changing request, before any route runs,
// so no controller can forget it. Gateway callbacks and the public APIs are exempt
// by path — see App\Core\Csrf::EXEMPT_PATHS.
Csrf::verifyRequest();

$router = new Router();
// ... (rest of your router definitions) ...
// Define Routes
// Root route - redirect to admin login
$router->addRoute('GET', '/', 'AuthController@redirectToLogin');

// Authentication Routes
$router->addRoute('GET', '/admin/login', 'AuthController@showLogin');
$router->addRoute('POST', '/admin/login', 'AuthController@login');
$router->addRoute('GET', '/admin/logout', 'AuthController@logout');

// Fee Payment Module Routes (requires authentication)
$router->addRoute('GET', '/admin/fees', 'FeeController@showSearch');
// Student photographs. Files live in storage/, which the web server refuses; these
// routes are the only way one reaches a browser, and each checks who is asking.
$router->addRoute('GET',  '/students/{student_id}/photo',        'StudentPhotoController@show');
$router->addRoute('POST', '/students/{student_id}/photo',        'StudentPhotoController@upload');
$router->addRoute('POST', '/students/{student_id}/photo/delete', 'StudentPhotoController@delete');

$router->addRoute('GET', '/admin/students/active', 'FeeController@showActiveStudents');
$router->addRoute('GET', '/admin/students/active/export', 'FeeController@exportActiveStudents');
$router->addRoute('POST', '/admin/fees/search', 'FeeController@searchStudent');
$router->addRoute('GET', '/admin/fees/student/{student_id}', 'FeeController@showStudentFees');
$router->addRoute('GET', '/admin/fees/student/{student_id}/payment-history', 'FeeController@showPaymentHistory');
$router->addRoute('GET', '/admin/fees/student/{student_id}/payment-history/pdf', 'FeeController@downloadPaymentHistoryPdf');
$router->addRoute('GET', '/admin/fees/student/{student_id}/edit', 'FeeController@showEditStudent');
$router->addRoute('POST', '/admin/fees/student/{student_id}/update', 'FeeController@updateStudent');
$router->addRoute('POST', '/admin/fees/process_payment', 'FeeController@processPayment');
$router->addRoute('GET', '/admin/fees/confirm_payment', 'FeeController@confirmPayment');
$router->addRoute('POST', '/admin/fees/confirm_payment', 'FeeController@confirmPayment');

$router->addRoute('GET', '/admin/fees/receipt/{payment_ids}', 'FeeController@viewReceipt');
$router->addRoute('GET', '/admin/fees/download_receipt/{payment_id}', 'FeeController@downloadReceipt');
$router->addRoute('POST', '/admin/fees/update_parent_email', 'FeeController@updateParentEmail');
$router->addRoute('GET', '/admin/fees/suggest', 'FeeController@suggestStudents');

$router->addRoute('POST', '/admin/fees/renew_subscription', 'FeeController@renewSubscription');
$router->addRoute('POST', '/admin/fees/update_subscription', 'FeeController@updateSubscription'); // <-- ADD THIS
$router->addRoute('POST', '/admin/fees/update_subscription_dates', 'FeeController@updateSubscriptionDates');
$router->addRoute('POST', '/admin/fees/correct_subscription', 'FeeController@correctSubscription');
$router->addRoute('POST', '/admin/fees/merge-subscriptions',  'FeeController@mergeSubscriptions');
$router->addRoute('GET', '/admin/payments/history', 'PaymentHistoryController@index');
$router->addRoute('POST', '/admin/payments/history', 'PaymentHistoryController@index'); // For filtering submission
$router->addRoute('GET', '/admin/payments/history/download', 'PaymentHistoryController@downloadExcel');

// Data Health — the three investigative reports. Super-admin only; the controller
// enforces it. These replace the /tools CLI scripts, which .htaccess 404s on purpose.
$router->addRoute('GET', '/admin/data-health', 'DataHealthController@index');
$router->addRoute('GET', '/admin/data-health/duplicate-students', 'DataHealthController@duplicateStudents');
$router->addRoute('GET', '/admin/data-health/duplicate-students/download', 'DataHealthController@duplicateStudentsCsv');
$router->addRoute('GET', '/admin/data-health/duplicate-payments', 'DataHealthController@duplicatePayments');
$router->addRoute('GET', '/admin/data-health/duplicate-payments/download', 'DataHealthController@duplicatePaymentsCsv');
$router->addRoute('GET', '/admin/data-health/shortfalls', 'DataHealthController@shortfalls');
$router->addRoute('GET', '/admin/data-health/shortfalls/download', 'DataHealthController@shortfallsCsv');
$router->addRoute('GET',  '/admin/data-health/merge', 'DataHealthController@mergePreview');
$router->addRoute('POST', '/admin/data-health/merge', 'DataHealthController@mergeExecute');

// Bad debt — receivables the centre has stopped expecting to collect. Super-admin only.
$router->addRoute('GET',  '/admin/bad-debt', 'BadDebtController@index');
$router->addRoute('GET',  '/admin/bad-debt/student/{student_id}', 'BadDebtController@form');
$router->addRoute('POST', '/admin/bad-debt/student/{student_id}/write-off', 'BadDebtController@writeOff');
$router->addRoute('POST', '/admin/bad-debt/student/{student_id}/reverse', 'BadDebtController@reverse');

// Daily cash report and the end-of-day close.
$router->addRoute('GET',  '/admin/cash-report', 'CashReportController@index');
$router->addRoute('GET',  '/admin/cash-report/download', 'CashReportController@download');
$router->addRoute('POST', '/admin/cash-report/close', 'CashReportController@close');
$router->addRoute('POST', '/admin/cash-report/reopen', 'CashReportController@reopen');

$router->addRoute('GET', '/admin/dashboard', 'DashboardController@index');
$router->addRoute('POST', '/admin/dashboard', 'DashboardController@index'); 
$router->addRoute('GET', '/password/forgot', 'PasswordResetController@showForgotPasswordForm');
$router->addRoute('POST', '/password/forgot', 'PasswordResetController@sendResetLink');
$router->addRoute('GET', '/password/reset', 'PasswordResetController@showResetPasswordForm');
$router->addRoute('POST', '/password/reset', 'PasswordResetController@resetPassword');
$router->addRoute('GET', '/admin/students/pending', 'PendingController@index');
$router->addRoute('GET', '/admin/students/pending/export', 'PendingController@export');
$router->addRoute('GET', '/admin/students/pending/detail/{student_id}', 'PendingController@detail');
$router->addRoute('GET', '/admin/students/overlapping', 'PendingController@overlaps');
$router->addRoute('POST', '/admin/fees/charge-misc-fee', 'FeeController@chargeMiscFee');
$router->addRoute('POST', '/admin/fees/remove-misc-charge', 'FeeController@removeMiscCharge');
$router->addRoute('POST', '/admin/fees/charge-book-sale', 'FeeController@chargeBookSale');

// --- TERMINATION ROUTES (Admin) ---
$router->addRoute('GET',  '/admin/terminations',                              'TerminationController@index');
$router->addRoute('POST', '/admin/terminations/{id}/approve',                  'TerminationController@approve');
$router->addRoute('POST', '/admin/terminations/{id}/reject',                   'TerminationController@reject');
 // Undoing a termination applied by mistake. Never notifies the parent.
$router->addRoute('GET',  '/admin/terminations/{id}/reverse',                  'TerminationController@reversePreview');
$router->addRoute('POST', '/admin/terminations/{id}/reverse',                  'TerminationController@reverse');
 // The parent's e-mail: drafted by the system, sent only when an admin says so.
$router->addRoute('GET',  '/admin/terminations/{id}/notice',                   'TerminationController@notice');
$router->addRoute('POST', '/admin/terminations/{id}/notice',                   'TerminationController@noticeSave');
$router->addRoute('POST', '/admin/terminations/{id}/notice/send',              'TerminationController@noticeSend');
$router->addRoute('POST', '/admin/terminations/{id}/notice/skip',              'TerminationController@noticeSkip');
$router->addRoute('POST', '/admin/terminations/{id}/notice/reset',             'TerminationController@noticeReset');
$router->addRoute('POST', '/admin/fees/student/{student_id}/terminate',        'TerminationController@adminTerminate');



// --- TIMETABLE MANAGEMENT ROUTES ---
// School-wide settings. The school week drives which days expect a register, which
// weekday presets a class is offered, and which cells the teacher calendar greys out.
$router->addRoute('GET',  '/admin/settings/tax',      'SchoolSettingsController@tax');
$router->addRoute('POST', '/admin/settings/tax',      'SchoolSettingsController@saveTax');
$router->addRoute('POST', '/admin/settings/tax/misc', 'SchoolSettingsController@saveMiscTax');
$router->addRoute('GET',  '/admin/settings/schedule', 'SchoolSettingsController@schedule');
$router->addRoute('POST', '/admin/settings/schedule', 'SchoolSettingsController@saveSchedule');

// Curriculum streams. A school running one never needs this screen.
$router->addRoute('GET',  '/admin/streams',                   'StreamController@index');
$router->addRoute('POST', '/admin/streams/save',              'StreamController@save');
$router->addRoute('GET',  '/admin/streams/retire/{stream_id}','StreamController@retire');

// Subjects per class, and the teacher who usually takes each. The timetable pre-fills
// its slot teacher from here.
$router->addRoute('GET',  '/admin/subjects',                    'SubjectController@index');
$router->addRoute('POST', '/admin/subjects/save',               'SubjectController@save');
$router->addRoute('GET',  '/admin/subjects/retire/{subject_id}','SubjectController@retire');

$router->addRoute('GET', '/admin/timetable', 'TimetableController@index');
$router->addRoute('POST', '/admin/timetable/save', 'TimetableController@save');



// --- CLASS MANAGEMENT ROUTES ---
$router->addRoute('GET', '/admin/classes', 'ClassController@index');
$router->addRoute('GET', '/admin/classes/add', 'ClassController@add');
$router->addRoute('POST', '/admin/classes/save', 'ClassController@save');
$router->addRoute('GET', '/admin/classes/edit/{class_id}', 'ClassController@edit');
$router->addRoute('POST', '/admin/classes/update', 'ClassController@update');
// public_html/index.php

// --- PARENT API (JWT) -------------------------------------------------------
// Versioned so a breaking change can ship alongside this one rather than replacing it
// under the feet of an installed app. Everything here is JSON; nothing renders a view.
$router->addRoute('POST', '/api/v1/auth/login',    'Api\\ParentAuthApiController@login');
$router->addRoute('POST', '/api/v1/auth/refresh',  'Api\\ParentAuthApiController@refresh');
$router->addRoute('POST', '/api/v1/auth/logout',   'Api\\ParentAuthApiController@logout');
$router->addRoute('POST', '/api/v1/auth/forgot',   'Api\\ParentAuthApiController@forgot');
$router->addRoute('GET',  '/api/v1/auth/me',       'Api\\ParentAuthApiController@me');

$router->addRoute('GET',   '/api/v1/children',                       'Api\\ParentApiController@children');
$router->addRoute('GET',   '/api/v1/children/{id}',                  'Api\\ParentApiController@child');
$router->addRoute('GET',   '/api/v1/children/{id}/fees',             'Api\\ParentApiController@fees');
$router->addRoute('GET',   '/api/v1/children/{id}/payments',         'Api\\ParentApiController@payments');
$router->addRoute('GET',   '/api/v1/children/{id}/attendance',       'Api\\ParentApiController@attendance');
$router->addRoute('GET',   '/api/v1/children/{id}/timetable',        'Api\\ParentApiController@timetable');
$router->addRoute('PATCH', '/api/v1/profile',                        'Api\\ParentApiController@updateProfile');

// --- TEACHER API (JWT) ------------------------------------------------------
$router->addRoute('POST', '/api/v1/teacher/auth/login',   'Api\\TeacherApiController@login');
$router->addRoute('POST', '/api/v1/teacher/auth/refresh', 'Api\\TeacherApiController@refresh');
$router->addRoute('GET',  '/api/v1/teacher/me',           'Api\\TeacherApiController@me');

$router->addRoute('GET',  '/api/v1/teacher/classes',                        'Api\\TeacherApiController@classes');
// A child's photograph, for the parent app. Authenticated like every other endpoint
// here; the file is never reachable by URL alone.
$router->addRoute('GET',  '/api/v1/children/{id}/photo', 'Api\\ParentApiController@photo');

$router->addRoute('GET',  '/api/v1/teacher/classes/{id}/roster',            'Api\\TeacherApiController@roster');
$router->addRoute('GET',  '/api/v1/teacher/classes/{id}/attendance',        'Api\\TeacherApiController@sheet');
$router->addRoute('POST', '/api/v1/teacher/classes/{id}/attendance',        'Api\\TeacherApiController@saveSheet');
$router->addRoute('GET',  '/api/v1/teacher/classes/{id}/records',           'Api\\TeacherApiController@records');
$router->addRoute('GET',  '/api/v1/teacher/classes/{id}/followups',         'Api\\TeacherApiController@followups');
$router->addRoute('POST', '/api/v1/teacher/classes/{id}/students/{sid}/followup', 'Api\\TeacherApiController@closeFollowup');
$router->addRoute('GET',  '/api/v1/teacher/classes/{id}/pending',           'Api\\TeacherApiController@pending');
$router->addRoute('GET',  '/api/v1/teacher/subscriptions',                  'Api\\TeacherApiController@subscriptions');
$router->addRoute('GET',  '/api/v1/teacher/classes/{id}/roster/full',       'Api\\TeacherApiController@rosterFull');
$router->addRoute('GET',  '/api/v1/teacher/classes/{id}/search',            'Api\\TeacherApiController@searchStudents');
$router->addRoute('POST', '/api/v1/teacher/classes/{id}/students',          'Api\\TeacherApiController@addStudent');
$router->addRoute('GET',  '/api/v1/teacher/classes/{id}/promotion',         'Api\\TeacherApiController@promotionTargets');
$router->addRoute('POST', '/api/v1/teacher/classes/{id}/promotion',         'Api\\TeacherApiController@promote');
$router->addRoute('GET',  '/api/v1/teacher/classes/{id}/students/{sid}',                'Api\\TeacherApiController@studentProfile');
$router->addRoute('PATCH','/api/v1/teacher/classes/{id}/students/{sid}',                'Api\\TeacherApiController@updateStudentProfile');
$router->addRoute('GET',  '/api/v1/teacher/classes/{id}/students/{sid}/attendance',     'Api\\TeacherApiController@studentAttendance');
$router->addRoute('GET',  '/api/v1/teacher/classes/{id}/students/{sid}/payments',       'Api\\TeacherApiController@studentPayments');
$router->addRoute('GET',  '/api/v1/teacher/classes/{id}/students/{sid}/reminder',       'Api\\TeacherApiController@reminder');
$router->addRoute('GET',    '/api/v1/teacher/classes/{id}/students/{sid}/photo', 'Api\\TeacherApiController@photo');
$router->addRoute('POST',   '/api/v1/teacher/classes/{id}/students/{sid}/photo', 'Api\\TeacherApiController@uploadPhoto');
$router->addRoute('DELETE', '/api/v1/teacher/classes/{id}/students/{sid}/photo', 'Api\\TeacherApiController@deletePhoto');

// --- PARENT AUTHENTICATION & ONBOARDING ROUTES ---
$router->addRoute('GET', '/parent/login', 'ParentAuthController@showLoginForm');
$router->addRoute('POST', '/parent/login', 'ParentAuthController@login');
$router->addRoute('GET', '/parent/logout', 'ParentAuthController@logout');

// Route for the initial "Register / Forgot Password" page
$router->addRoute('GET', '/parent/register', 'ParentAuthController@showRegistrationForm');
// Route to handle the validation (email + DOB) and send the password set/reset link
$router->addRoute('POST', '/parent/register', 'ParentAuthController@validateAndSendLink');


// These routes are similar to the admin password reset but point to the ParentAuthController
$router->addRoute('GET', '/parent/password/reset', 'ParentAuthController@showResetPasswordForm');
$router->addRoute('POST', '/parent/password/reset', 'ParentAuthController@setOrResetPassword');


$router->addRoute('GET', '/parent/dashboard', 'ParentPaymentController@dashboard');

$router->addRoute('POST', '/parent/payment/process', 'ParentPaymentController@processCheckout');

// MPGS (Credit Card) routes
$router->addRoute('GET', '/parent/payment/checkout', 'ParentPaymentController@showCheckoutPage');
$router->addRoute('GET', '/parent/payment/callback', 'ParentPaymentController@paymentCallback');
$router->addRoute('GET', '/parent/payment/cancel', 'ParentPaymentController@cancel');

// Benefit (Debit Card) routes - Merchant Notification Flow
$router->addRoute('GET', '/parent/payment/benefit/callback', 'ParentPaymentController@benefitPaymentCallback');
$router->addRoute('POST', '/parent/payment/benefit/callback', 'ParentPaymentController@benefitPaymentCallback');
$router->addRoute('GET', '/parent/payment/benefit/result', 'ParentPaymentController@benefitPaymentResult');
$router->addRoute('GET', '/parent/payment/benefit/error', 'ParentPaymentController@benefitPaymentError');

// Common payment routes
$router->addRoute('GET', '/parent/payment/success', 'ParentPaymentController@success');
$router->addRoute('GET', '/parent/history/{student_id}', 'ParentPaymentController@showChildHistory');

$router->addRoute('GET', '/parent/fees/{student_id}', 'ParentPaymentController@showChildFeePage');

$router->addRoute('GET', '/parent/fees/download_receipt/{payment_id}', 'ParentPaymentController@downloadReceipt');

// --- TERMINATION ROUTES (Parent) ---
$router->addRoute('GET',  '/parent/termination/{student_id}', 'ParentTerminationController@showForm');
$router->addRoute('POST', '/parent/termination/{student_id}', 'ParentTerminationController@submit');
// --- QUICK PAY ROUTES ---
$router->addRoute('GET', '/quick-pay', 'QuickPayController@showForm');
$router->addRoute('POST', '/quick-pay', 'QuickPayController@validateAndLogin');

$router->addRoute('GET', '/admin/staff', 'StaffController@index');
$router->addRoute('GET', '/admin/staff/add', 'StaffController@add');
$router->addRoute('POST', '/admin/staff/save', 'StaffController@save');
$router->addRoute('GET', '/admin/staff/edit/{staff_id}', 'StaffController@edit');
$router->addRoute('POST', '/admin/staff/update', 'StaffController@update');
// ---
$router->addRoute('POST', '/admin/staff/create-login', 'StaffController@createLoginForExistingStaff');
$router->addRoute('POST', '/admin/staff/resend-welcome', 'StaffController@resendWelcomeEmail');
$router->addRoute('GET', '/admin/staff/login-as/{staff_id}', 'StaffController@loginAsTeacher');
$router->addRoute('GET', '/teacher/return-to-admin', 'TeacherAuthController@returnToAdmin');
// public_html/index.php

// --- TEACHER PORTAL ROUTES ---
// Authentication
$router->addRoute('GET', '/teacher/login', 'TeacherAuthController@showLoginForm');
$router->addRoute('POST', '/teacher/login', 'TeacherAuthController@login');
$router->addRoute('GET', '/teacher/logout', 'TeacherAuthController@logout');
$router->addRoute('GET', '/teacher/forgot-password', 'TeacherAuthController@showForgotPasswordForm');
$router->addRoute('POST', '/teacher/forgot-password', 'TeacherAuthController@sendResetLink');
$router->addRoute('GET', '/teacher/password/reset', 'TeacherAuthController@showResetPasswordForm');
$router->addRoute('POST', '/teacher/password/reset', 'TeacherAuthController@resetPassword');

// Main Functionality
$router->addRoute('GET', '/teacher/dashboard', 'TeacherController@dashboard');
$router->addRoute('GET', '/teacher/class/{class_id}', 'TeacherController@manageClass');
$router->addRoute('POST', '/teacher/class/add-student', 'TeacherController@addStudentToClass'); // For adding students

// --- Promote students to the next class (same course) ---
$router->addRoute('GET',  '/teacher/class/{class_id}/promote', 'TeacherController@showPromoteForm');
$router->addRoute('POST', '/teacher/class/promote',            'TeacherController@promoteStudents');
// The teacher's view of a student, with the few fields they may correct.
$router->addRoute('POST', '/teacher/class/{class_id}/student/{student_id}/followup', 'TeacherController@closeFollowup');
$router->addRoute('GET',  '/teacher/class/{class_id}/student/{student_id}/profile', 'TeacherController@studentProfile');
$router->addRoute('POST', '/teacher/class/{class_id}/student/{student_id}/profile', 'TeacherController@updateStudentProfile');
$router->addRoute('GET', '/teacher/students/search', 'TeacherController@searchStudentsJson'); // For AJAX search

// Admin Attendance
// Students who keep missing class, and whether a teacher followed up.
$router->addRoute('GET', '/admin/attendance/follow-up', 'AttendanceFollowupController@index');
$router->addRoute('GET', '/admin/attendance', 'AdminAttendanceController@dashboard');
$router->addRoute('GET', '/admin/attendance/insights.pdf', 'AdminAttendanceController@downloadInsightsPdf');
$router->addRoute('GET', '/admin/attendance/class/{class_id}', 'AdminAttendanceController@viewClassAttendance');
$router->addRoute('GET', '/admin/attendance/class/{class_id}/pdf', 'AdminAttendanceController@downloadClassAttendancePdf');
$router->addRoute('GET', '/admin/attendance/class/{class_id}/student/{student_id}', 'AdminAttendanceController@viewStudentAttendance');
$router->addRoute('GET', '/admin/attendance/class/{class_id}/student/{student_id}/pdf', 'AdminAttendanceController@downloadStudentAttendancePdf');

// Online Month Management
$router->addRoute('GET',  '/admin/online-months',              'OnlineMonthController@index');
$router->addRoute('POST', '/admin/online-months/create',       'OnlineMonthController@create');
$router->addRoute('POST', '/admin/online-months/delete/{id}',  'OnlineMonthController@delete');

// --- ADMIN USER MANAGEMENT ROUTES ---
$router->addRoute('GET',  '/admin/admins',                  'AdminUserController@index');
$router->addRoute('GET',  '/admin/admins/create',           'AdminUserController@create');
$router->addRoute('POST', '/admin/admins/store',            'AdminUserController@store');
$router->addRoute('POST', '/admin/admins/toggle/{id}',      'AdminUserController@toggle');
$router->addRoute('POST', '/admin/admins/toggle-teacher/{id}', 'AdminUserController@toggleTeacher');
$router->addRoute('POST', '/admin/admins/toggle-super/{id}',   'AdminUserController@toggleSuperAdmin');
$router->addRoute('GET',  '/admin/admins/promote',          'AdminUserController@promote');
$router->addRoute('POST', '/admin/admins/promote/confirm',  'AdminUserController@promoteStore');

// --- ACTIVITY LOG (super-admin only) ---
$router->addRoute('GET', '/admin/activity-log', 'ActivityLogController@index');

// --- SUBSCRIPTION MANAGEMENT (super-admin only) ---
$router->addRoute('GET',  '/admin/subscriptions',                    'SubscriptionController@index');
$router->addRoute('GET',  '/admin/subscriptions/create',             'SubscriptionController@create');
$router->addRoute('POST', '/admin/subscriptions/store',              'SubscriptionController@store');
$router->addRoute('GET',  '/admin/subscriptions/{id}/edit',          'SubscriptionController@edit');
$router->addRoute('POST', '/admin/subscriptions/{id}/update',        'SubscriptionController@update');
$router->addRoute('POST', '/admin/subscriptions/{id}/toggle',        'SubscriptionController@toggle');

// Admin change-password (forced on first login)
$router->addRoute('GET',  '/admin/change-password', 'AuthController@showChangePassword');
$router->addRoute('POST', '/admin/change-password', 'AuthController@changePassword');

// Teacher Attendance
$router->addRoute('GET', '/teacher/attendance/{class_id}', 'TeacherController@showAttendanceSheet');
$router->addRoute('POST', '/teacher/attendance/save', 'TeacherController@saveAttendance');
$router->addRoute('GET', '/teacher/attendance-view/{class_id}', 'TeacherController@viewAttendanceRecords');
$router->addRoute('GET', '/teacher/attendance-view/{class_id}/pdf', 'TeacherController@downloadAttendancePdf');
$router->addRoute('GET', '/teacher/class/{class_id}/student/{student_id}/attendance', 'TeacherController@viewStudentAttendance');
$router->addRoute('GET', '/teacher/class/{class_id}/student/{student_id}/attendance/pdf', 'TeacherController@downloadStudentAttendancePdf');
$router->addRoute('GET', '/teacher/class/{class_id}/student/{student_id}/attendance/pdf', 'TeacherController@downloadStudentAttendancePdf');
$router->addRoute('GET', '/teacher/class/{class_id}/students-pending', 'TeacherController@classStudentsPendingJson');
// Logs the intent to chase a parent, then redirects to WhatsApp.
$router->addRoute('GET', '/teacher/class/{class_id}/student/{student_id}/remind', 'TeacherController@sendReminder');
$router->addRoute('GET', '/teacher/class/{class_id}/pending', 'TeacherController@showClassPendingActive');
$router->addRoute('GET', '/teacher/class/{class_id}/student/{student_id}/payments', 'TeacherController@showStudentPayments');
$router->addRoute('GET', '/teacher/class/{class_id}/student/{student_id}/payments/pdf', 'TeacherController@downloadStudentPaymentsPdf');

// --- BANK RECONCILIATION ROUTES ---
$router->addRoute('GET', '/reconciliation', 'ReconciliationController@index');
$router->addRoute('GET', '/reconciliation/reconciled', 'ReconciliationController@reconciled');
$router->addRoute('POST', '/reconciliation/mark', 'ReconciliationController@markReconciled');
$router->addRoute('POST', '/reconciliation/bulk-mark', 'ReconciliationController@bulkMarkReconciled');
$router->addRoute('POST', '/reconciliation/unmark', 'ReconciliationController@unmark');
$router->addRoute('GET', '/reconciliation/report', 'ReconciliationController@report');
$router->addRoute('GET', '/reconciliation/export', 'ReconciliationController@exportExcel');

// --- PUBLIC REST API : ENQUIRY ---
$router->addRoute('OPTIONS', '/api/v1/enquiry',       'ApiEnquiryController@submit');
$router->addRoute('POST',    '/api/v1/enquiry',       'ApiEnquiryController@submit');
$router->addRoute('GET',     '/api/v1/enquiry/ping',  'ApiEnquiryController@ping');

// --- PUBLIC REST API : REGISTRATION ---
$router->addRoute('OPTIONS', '/api/v1/registration',                 'ApiRegistrationController@submit');
$router->addRoute('POST',    '/api/v1/registration',                 'ApiRegistrationController@submit');
$router->addRoute('GET',     '/api/v1/registration/ping',            'ApiRegistrationController@ping');
$router->addRoute('OPTIONS', '/api/v1/registration/sibling-lookup',  'ApiRegistrationController@siblingLookup');
$router->addRoute('GET',     '/api/v1/registration/sibling-lookup',  'ApiRegistrationController@siblingLookup');

// --- ADMIN : ENQUIRY MANAGEMENT ---
$router->addRoute('GET',  '/admin/enquiries',                        'AdminEnquiryController@index');
$router->addRoute('GET',  '/admin/enquiries/{id}',                   'AdminEnquiryController@detail');
$router->addRoute('POST', '/admin/enquiries/{id}/comment',           'AdminEnquiryController@addComment');

// --- ADMIN : REGISTRATION / ADMISSION MANAGEMENT ---
$router->addRoute('GET',  '/admin/registrations',                    'AdminRegistrationController@index');
$router->addRoute('GET',  '/admin/registrations/fees-config',        'AdminRegistrationController@feesConfig');
$router->addRoute('POST', '/admin/registrations/fees-config',        'AdminRegistrationController@feesConfig');
$router->addRoute('GET',  '/admin/registrations/{id}',               'AdminRegistrationController@detail');
$router->addRoute('POST', '/admin/registrations/{id}/comment',       'AdminRegistrationController@addComment');
$router->addRoute('POST', '/admin/registrations/{id}/onboard',       'AdminRegistrationController@onboard');
// ---
// Buffer all output so PHP warnings/notices never corrupt JSON AJAX responses.
// AJAX endpoints call ob_end_clean() before echoing JSON; pages get ob_end_flush().
ob_start();
$router->dispatch();
ob_end_flush();
?>
