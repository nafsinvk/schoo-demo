<?php
namespace App\Controllers;

use App\Core\View;
use App\Core\Session;
use App\Services\ParentAuthService; // New Service
use App\Services\PasswordResetService;
use App\Config\Database;
use App\Models\ParentModel;
use App\Models\Student;
use \DateTime;

class ParentAuthController
{
    private ParentAuthService $authService;

    public function __construct()
    {
        $db = Database::getConnection();
        
        $parentModel = new ParentModel($db);
        $studentModel = new Student($db);
        
        $passwordResetService = new PasswordResetService($db, $parentModel);
        
        $this->authService = new ParentAuthService(
            $parentModel,
            $studentModel,
            $passwordResetService // <-- Pass the service object
        );
    }

    public function showLoginForm()
    {
        View::render('parent/login', ['error' => Session::flash('error'), 'message' => Session::flash('message')], null);
    }

    public function login()
    {
        $email = filter_input(INPUT_POST, 'email', FILTER_VALIDATE_EMAIL);
        $password = $_POST['password'] ?? '';
        $rememberMe = isset($_POST['remember_me']);

        if ($this->authService->attemptLogin($email, $password, $rememberMe)) {
        Session::set('user_role', 'parent'); // <-- Correct
        Session::set('parent_logged_in', true); // <-- Also important
            header('Location: /parent/dashboard');
            exit();
        } else {
            Session::flash('error', 'Invalid email or password.');
            header('Location: /parent/login');
            exit();
        }
    }

    public function logout()
    {
        $this->authService->logout();
        header('Location: /parent/login');
        exit();
    }

    public function showRegistrationForm()
    {
        View::render('parent/register', ['message' => Session::flash('message'), 'error' => Session::flash('error')], null);
    }

    
public function validateAndSendLink()
{
    $email = filter_input(INPUT_POST, 'email', FILTER_VALIDATE_EMAIL);
    $childCpr = filter_input(INPUT_POST, 'child_cpr', FILTER_SANITIZE_SPECIAL_CHARS);
    $childDobInput = $_POST['child_dob'] ?? '';

    if (!$email) {
        Session::flash('error', 'Please provide a valid email address.');
        header('Location: /parent/register');
        exit();
    }
  // Check if at least one of the secondary identifiers is provided
    if (empty($childCpr) && empty($childDobInput)) {
        Session::flash('error', 'Please provide either your child\'s CPR Number or Date of Birth.');
        header('Location: /parent/register');
        exit();
    }
    // --- NEW: Robust Date Parsing using DateTime ---
$childDobFormatted = null;

// Only process the DOB if the user actually entered something.
if (!empty($childDobInput)) {
    $sanitizedDob = preg_replace('/[^\d\/\-\s:]/', '', $childDobInput);
    if (empty($sanitizedDob)) {
        Session::flash('error', 'The date of birth format was not recognized.');
        header('Location: /parent/register');
        exit();
    }

    try {
        $dobObject = new \DateTime($sanitizedDob);
        
        $childDobFormatted = $dobObject->format('Y-m-d');

    } catch (\Exception $e) {
        // If the DateTime constructor throws an exception, the date format was invalid.
        Session::flash('error', 'The date of birth you entered is not a valid date.');
        header('Location: /parent/register');
        exit();
    }
}
    // --- END NEW ---


    try {
        // Pass the clean, formatted date to the service layer.
        if ($this->authService->validateParentAndChild($email, $childCpr, $childDobFormatted)) {
            Session::flash('message', 'If your details are correct, a link to set your password has been sent to your email.');
        } else {
            Session::flash('message', 'If your details are correct, a link to set your password has been sent to your email.');
        }
    } catch (\Exception $e) {
        error_log("Parent validation error: " . $e->getMessage());
        Session::flash('error', 'An unexpected error occurred. Please try again later.');
    }

    header('Location: /parent/register');

    exit();
}
    public function showResetPasswordForm()
    {
        $token = $_GET['token'] ?? null;
        if (!$token || !$this->authService->isTokenValid($token)) {
            Session::flash('error', 'This link is invalid or has expired. Please try again.');
            header('Location: /parent/register');
            exit();
        }

        // Get the email associated with the token to show it to the user
        $email = $this->authService->getEmailByToken($token);

        View::render('parent/reset_password', [
            'token' => $token,
            'email' => $email, // For display
            'error' => Session::flash('error')
        ], null);
    }

    public function setOrResetPassword()
    {
        $token = filter_input(INPUT_POST, 'token');
        $password = $_POST['password'] ?? '';
        $passwordConfirm = $_POST['password_confirm'] ?? '';

        if (empty($password) || $password !== $passwordConfirm || strlen($password) < 8) {
            Session::flash('error', 'Passwords must match and be at least 8 characters long.');
            header('Location: /parent/password/reset?token=' . urlencode($token));
            exit();
        }

        if ($this->authService->setOrResetPassword($token, $password)) {
            Session::flash('message', 'Your password has been set successfully. Please log in.');
            header('Location: /parent/login');
            exit();
        } else {
            Session::flash('error', 'This link is invalid or has expired. Please request a new one.');
            header('Location: /parent/register');
            exit();
        }
    }
}