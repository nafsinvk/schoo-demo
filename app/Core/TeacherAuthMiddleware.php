<?php
namespace App\Core;

use App\Core\Session;

class TeacherAuthMiddleware
{
    /**
     * Ensures that a logged-in TEACHER is accessing the page.
     * It checks for a valid staff_id and the 'teacher' role in the session.
     * If the check fails, it redirects to the teacher login page.
     */
    public static function requireTeacher()
    {
        // Check for the specific session variables set during teacher login
        if (!Session::has('staff_id') || Session::get('user_role') !== 'teacher') {
            // Clear any potentially conflicting session data
            Session::destroy(); 
            
            Session::start(); // Start a new session for the flash message
            Session::flash('error', 'You must be logged in as a teacher to access this page.');
            header('Location: /teacher/login');
            exit();
        }
    }
}