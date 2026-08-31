<?php
namespace App\Controllers;

use App\Core\View;
use App\Core\Session;
use App\Core\Throttle;
use App\Models\Student;
use App\Models\ParentModel;
use App\Config\Database;

class QuickPayController
{
    private Student $studentModel;
    private ParentModel $parentModel;

    public function __construct()
    {
        // If a user is already logged in, redirect them away
        if (Session::has('parent_id') || Session::has('admin_id')) {
            header('Location: /'); // Or to their respective dashboards
            exit();
        }

        $db = Database::getConnection();
        $this->studentModel = new Student($db);
        $this->parentModel = new ParentModel($db);
    }

    /**
     * Shows the Quick Pay validation form.
     */
    public function showForm()
    {
        View::render('quickpay/form', [
            'error' => Session::flash('error')
        ], null); // Render without a layout
    }

    /**
     * Validates the user's input and simulates a login.
     */
    public function validateAndLogin()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: /quick-pay');
            exit();
        }

        // 1. Sanitize all inputs. trim() first: a whitespace-only value must count as
        //    "not supplied", or it will later compare equal to a blank stored value.
        $grNumber     = trim((string)filter_input(INPUT_POST, 'gr_number', FILTER_SANITIZE_SPECIAL_CHARS));
        $cprNumber    = trim((string)filter_input(INPUT_POST, 'cpr_number', FILTER_SANITIZE_SPECIAL_CHARS));
        $mobileNumber = trim((string)filter_input(INPUT_POST, 'mobile_number', FILTER_SANITIZE_SPECIAL_CHARS));

        if ($grNumber === '') {
            Session::flash('error', 'GR Number is required.');
            header('Location: /quick-pay');
            exit();
        }
        if ($cprNumber === '' && $mobileNumber === '') {
            Session::flash('error', 'Either the CPR number or the mobile number is required.');
            header('Location: /quick-pay');
            exit();
        }

        // 2. Throttle before touching the database — GR numbers are sequential and printed
        //    on every receipt, so this form is the cheapest thing in the app to enumerate.
        if (!Throttle::allow('quickpay', $grNumber)) {
            Session::flash('error', 'Too many attempts. Please wait a few minutes and try again.');
            header('Location: /quick-pay');
            exit();
        }

        try {
            // 3. Find the student by GR Number
            $student = $this->studentModel->findByGRNumber($grNumber);

            if (!$student) {
                // Generic error to prevent revealing valid GR numbers
                $this->failAndRedirect($grNumber);
            }

            $parent = $this->parentModel->findById($student['idParents']);

            // 4. Verify against whichever identifier was supplied. Each branch requires BOTH
            //    sides to be non-empty — a blank stored CPR (107 students have one) must never
            //    be satisfied by a blank or whitespace submission.
            $storedCpr   = trim((string)($student['cpr'] ?? ''));
            $storedPhone = trim((string)($parent['phone'] ?? ''));

            $cprMatches = $cprNumber !== ''
                && $storedCpr !== ''
                && hash_equals(strtolower($storedCpr), strtolower($cprNumber));

            $phoneMatches = $mobileNumber !== ''
                && $storedPhone !== ''
                && hash_equals($storedPhone, $mobileNumber);

            if (!$cprMatches && !$phoneMatches) {
                $this->failAndRedirect($grNumber);
            }

            // --- VALIDATION SUCCESSFUL ---

            Throttle::clear('quickpay', $grNumber);

            // 5. Grant a RESTRICTED session. Unlike a password login this is not proof of
            //    identity, so it is scoped to paying for the one student that was validated —
            //    AuthMiddleware::requireParent() enforces the allow-list.
            session_regenerate_id(true);
            Session::set('parent_id', $parent['idParents']);
            Session::set('student_id', $student['idStudent']);
            Session::set('user_role', 'parent');
            Session::set('is_quick_pay', true);
            Session::set('quick_pay_student_id', (int)$student['idStudent']);
            Session::set('parent_logged_in', true);

            // 6. Redirect to the child's specific fee payment page
            header('Location: /parent/fees/' . $student['idStudent']);
            exit();

        } catch (\Exception $e) {
            error_log("Quick Pay Error: " . $e->getMessage());
            Session::flash('error', 'An internal server error occurred. Please try again later.');
            header('Location: /quick-pay');
            exit();
        }
    }

    /**
     * Helper function for failed validation attempts.
     * Records the failure so repeated guesses trip the throttle.
     */
    private function failAndRedirect(string $grNumber = '')
    {
        Throttle::record('quickpay', $grNumber);
        Session::flash('error', 'The combination of details entered is incorrect. Please check and try again.');
        header('Location: /quick-pay');
        exit();
    }
}