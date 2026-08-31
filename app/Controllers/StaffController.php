<?php
namespace App\Controllers;

use App\Core\View;
use App\Core\Session;
use App\Middleware\AuthMiddleware;
use App\Services\StaffService; // New Service
use App\Services\ActivityLogService;
use App\Models\ClassModel;
use App\Config\Database;

class StaffController
{
    private StaffService $staffService;
    private ClassModel $classModel;

    public function __construct()
    {
        AuthMiddleware::requireAdmin();
        $db = Database::getConnection();
        $this->staffService = new StaffService($db);
        $this->classModel = new ClassModel($db);
    }

    /** Display list of all staff **/
   public function index()
    {
         $filters = [
        'status' => $_GET['status'] ?? 'active', // Default to 'active'
        'query'  => filter_input(INPUT_GET, 'query', FILTER_SANITIZE_SPECIAL_CHARS) ?? ''
        ];
         // Sanitize status filter
        if (!in_array($filters['status'], ['active', 'terminated', 'all'])) {
            $filters['status'] = 'active';
        }
        $staffList = $this->staffService->getAllStaff($filters);
        View::render('staff/index', [
            'staffList' => $staffList,
            'filters' => $filters // Pass filters to the view for UI state
        ]);
    }

    /** Show the form to add a new staff member **/
    public function add()
    {
        $allClasses = $this->classModel->getAllClasses();
        View::render('staff/form', [
            'isEditMode' => false,
            'staff' => [],
            'assigned_classes' => [],
            'allClasses' => $allClasses,
            'formAction' => '/admin/staff/save'
        ]);
    }

    
/**
 * Process the creation of a new staff PROFILE.
 */
public function save()
{
    $data = $_POST;
    if (empty($data['name']) || empty($data['email'])) { // Simplified validation
        Session::flash('error', 'Name and Email are required.');
        header('Location: /admin/staff/add');
        exit();
    }

    // Ticked by default on the add form. Creating a profile without a login was the
    // silent failure behind "the new teacher never got an email and cannot sign in".
    $data['create_login'] = !empty($_POST['create_login']);

    try {
        $result = $this->staffService->createStaff($data);

        ActivityLogService::log(
            'staff',
            'create_staff',
            "Created staff profile '{$data['name']}' ({$data['email']}), staff ID {$result['staff_id']}."
            . ($result['login_created'] ? ' Portal login created.' : ' No login created.')
        );

        // A failed welcome email must not be dressed up as a green success banner - that is
        // exactly how a teacher ends up with an account nobody knows they cannot reach.
        $failed = !empty($result['login_error'])
               || (!empty($result['login_created']) && empty($result['email_sent']));

        Session::flash(
            $failed ? 'error' : 'message',
            $this->describeProvisioning($data['name'], $result)
        );
    } catch (\Exception $e) {
        Session::flash('error', 'Error: ' . $e->getMessage());
    }
    header('Location: /admin/staff');
    exit();
}

/**
 * Turns the service's provisioning result into something an admin can act on.
 *
 * The old flow always claimed success, so a welcome email that never left the building
 * looked exactly like one that arrived.
 */
private function describeProvisioning(string $name, array $result): string
{
    if (!empty($result['login_error'])) {
        return "Staff profile for {$name} was created, but the login could not be: "
             . $result['login_error'];
    }

    if (empty($result['login_created'])) {
        return "Staff profile for {$name} created. No login was created \u{2014} use "
             . "\u{201c}Create Login\u{201d} from the staff list when they need portal access.";
    }

    if (!empty($result['email_sent'])) {
        return "Staff profile and portal login created for {$name}. A welcome email with a "
             . "password setup link has been sent to {$result['username']}.";
    }

    return "Staff profile and portal login created for {$name}, but the welcome email to "
         . "{$result['username']} could NOT be delivered. Use \u{201c}Resend Welcome Email\u{201d} "
         . "from the staff list, or ask them to use \u{201c}Forgot password\u{201d} on the teacher login page.";
}
// app/Controllers/StaffController.php

public function edit(int $staffId)
{
    $staff = $this->staffService->findStaffById($staffId);
    if (!$staff) {
        Session::flash('error', 'Staff member not found.');
        header('Location: /admin/staff');
        exit();
    }
    
    $allClasses = $this->classModel->getAllClasses();

    // The logic to get assigned classes was already corrected and is good.
    $assigned_class_ids = !empty($staff['assigned_classes']) && is_array($staff['assigned_classes'])
        ? $staff['assigned_classes'] // The model now returns a simple array of IDs
        : [];
    // --- Let's be explicit for the view ---
    $hasLogin = !empty($staff['admin_id']);
    // ---

    View::render('staff/form', [
        'isEditMode' => true,
        'staff' => $staff,
        'hasLogin' => $hasLogin, // <-- Pass this explicit boolean
        'assigned_classes' => $assigned_class_ids,
        'allClasses' => $allClasses,
        'formAction' => '/admin/staff/update'
    ]);
}

 
/**
 * Process the update of an existing staff PROFILE.
 */
public function update()
{
    $data = $_POST;
    $staffId = filter_input(INPUT_POST, 'idStaff', FILTER_VALIDATE_INT);

    if (!$staffId) {
        // ...
    }

    try {
        // Call the renamed service method
        $sync = $this->staffService->updateStaff($staffId, $data);

        ActivityLogService::log(
            'staff',
            'update_staff',
            "Updated staff profile '{$data['name']}' (staff ID {$staffId}), status: "
            . ($data['status'] ?? 'active') . '.'
            . ($sync['login_synced'] ? ' Login contact details synced.' : '')
        );

        if (!empty($sync['sync_error'])) {
            Session::flash('error', 'Staff profile updated, but their login could not be '
                . 'updated to match: ' . $sync['sync_error'] . '.');
        } elseif (!empty($sync['username_changed'])) {
            Session::flash('message', 'Staff profile updated. Their portal username is now '
                . htmlspecialchars($data['email']) . ' \u{2014} let them know.');
        } else {
            Session::flash('message', 'Staff profile updated successfully.');
        }
    } catch (\Exception $e) {
        Session::flash('error', 'Error: ' . $e->getMessage());
    }
    header('Location: /admin/staff');
    exit();
}
    
/**
 * Creates a login for an existing staff member who doesn't have one.
 */
public function createLoginForExistingStaff()
{
    // This action should only be a POST request for security
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        header('Location: /admin/staff');
        exit();
    }

    $staffId = filter_input(INPUT_POST, 'idStaff', FILTER_VALIDATE_INT);
    
    // Basic validation
    if (!$staffId) {
        Session::flash('error', 'Invalid Staff ID provided.');
        header('Location: /admin/staff');
        exit();
    }

    try {
        $result = $this->staffService->createLoginForExistingStaff($staffId);

        ActivityLogService::log(
            'staff',
            'create_login',
            "Created portal login '{$result['username']}' for staff ID {$staffId}. "
            . ($result['email_sent'] ? 'Welcome email sent.' : 'Welcome email FAILED to send.')
        );

        if ($result['email_sent']) {
            Session::flash('message', "Login created. A welcome email with a password setup "
                . "link has been sent to {$result['username']}.");
        } else {
            Session::flash('error', "Login created for {$result['username']}, but the welcome "
                . "email could NOT be delivered. Try \u{201c}Resend Welcome Email\u{201d}, or ask them to "
                . "use \u{201c}Forgot password\u{201d} on the teacher login page.");
        }
    } catch (\Exception $e) {
        Session::flash('error', 'Error creating login: ' . $e->getMessage());
    }

    // Redirect back to the edit page for that staff member
    header('Location: /admin/staff');
    exit();
}

/**
 * Re-issues the password setup email for a staff member who already has a login.
 */
public function resendWelcomeEmail()
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        header('Location: /admin/staff');
        exit();
    }

    $staffId = filter_input(INPUT_POST, 'idStaff', FILTER_VALIDATE_INT);
    if (!$staffId) {
        Session::flash('error', 'Invalid Staff ID provided.');
        header('Location: /admin/staff');
        exit();
    }

    try {
        $result = $this->staffService->resendWelcomeEmail($staffId);

        ActivityLogService::log(
            'staff',
            'resend_welcome',
            "Resent the password setup email to '{$result['username']}' (staff ID {$staffId}). "
            . ($result['email_sent'] ? 'Sent.' : 'FAILED to send.')
        );

        if ($result['email_sent']) {
            Session::flash('message', "A new password setup link has been sent to {$result['username']}.");
        } else {
            Session::flash('error', "The email to {$result['username']} could not be delivered. "
                . "Please check the mail settings.");
        }
    } catch (\Exception $e) {
        Session::flash('error', 'Error: ' . $e->getMessage());
    }

    header('Location: /admin/staff');
    exit();
}

/**
 * Impersonate a teacher: save admin session and switch to teacher session.
 * Restricted to super admins only.
 */
public function loginAsTeacher(int $staffId)
{
    if (!Session::get('is_super_admin')) {
        Session::flash('error', 'Only super admins can use the Login As Teacher feature.');
        header('Location: /admin/staff');
        exit();
    }

    $staff = $this->staffService->findStaffById($staffId);
    if (!$staff || empty($staff['admin_id'])) {
        Session::flash('error', 'This staff member does not have a login account.');
        header('Location: /admin/staff');
        exit();
    }

    $adminUsername = Session::get('admin_username');

    // Save current admin session so we can return later
    Session::set('impersonating_admin_id', Session::get('admin_id'));
    Session::set('impersonating_admin_username', $adminUsername);
    Session::set('impersonating_admin_role', Session::get('user_role'));
    Session::set('is_impersonating', true);

    // Switch to teacher session
    Session::set('user_role', 'teacher');
    Session::set('staff_id', (int) $staff['idStaff']);
    Session::set('staff_name', $staff['name']);

    // Remove admin-specific session vars so middleware doesn't conflict
    Session::remove('admin_logged_in');

    // Log the impersonation
    ActivityLogService::log(
        'admin',
        'impersonate_teacher',
        "Admin '{$adminUsername}' started impersonating teacher '{$staff['name']}' (Staff ID: {$staffId}).",
        null,
        $adminUsername,
        'super_admin'
    );

    Session::flash('message', 'You are now viewing the portal as: ' . $staff['name']);
    header('Location: /teacher/dashboard');
    exit();
}
}