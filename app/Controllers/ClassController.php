<?php
namespace App\Controllers;

use App\Core\View;
use App\Core\Session;
use App\Middleware\AuthMiddleware;
use App\Models\ClassModel;
use App\Models\StreamModel;
use App\Config\Database;
use App\Models\CourseModel; // <-- Add use statement
use App\Models\BookSetModel; // <-- Add use statement

class ClassController
{
    private ClassModel $classModel;
    private CourseModel $courseModel; // <-- Add property
    private BookSetModel $bookSetModel; // <-- Add property 

    public function __construct() {
        AuthMiddleware::requireAdmin();
        $db = Database::getConnection();
        $this->classModel = new ClassModel($db);
        $this->courseModel = new CourseModel($db); // <-- Instantiate
        $this->bookSetModel = new BookSetModel($db); // <-- Instantiate
    }

    public function index() {
        $allowedStatuses = ['active', 'inactive', 'all'];

    // Fetch and sanitize user input
    $statusFilter = filter_input(INPUT_GET, 'status', FILTER_UNSAFE_RAW, FILTER_FLAG_STRIP_LOW|FILTER_FLAG_STRIP_HIGH) ?? 'active';

    // Validate input against allowed list
    if (!in_array($statusFilter, $allowedStatuses, true)) {
        $statusFilter = 'active';
    }
        
        $classes = $this->classModel->getAllClasses($statusFilter);
        View::render('classes/index', [
            'classes' => $classes,
            'currentFilter' => $statusFilter // Pass filter to view for UI state
        ]);
    }

    public function add() {
        // You can pass other data like courses, book sets if needed for dropdowns
        
        $courses = $this->courseModel->getAllCourses(); // You need this method
        $bookSets = $this->bookSetModel->getAllBookSets(); // You need this method
        View::render('classes/form', [
            'isEditMode' => false,
            'streams' => (new StreamModel(\App\Config\Database::getConnection()))->all(),
            'streamCount' => (new StreamModel(\App\Config\Database::getConnection()))->count(),
            'class' => [],
            'courses' => $courses, // <-- Pass courses to view
            'bookSets' => $bookSets // <-- Pass book sets to view
        ]);
    }

    public function save() {
        $data = $_POST;
        // Add validation
        $this->classModel->create($data);
        Session::flash('message', 'Class created successfully.');
        header('Location: /admin/classes');
        exit();
    }

 public function edit(int $classId) {
        $class = $this->classModel->findById($classId);
        // Fetch data for dropdowns for the edit form as well
        $courses = $this->courseModel->getAllCourses();
        $bookSets = $this->bookSetModel->getAllBookSets();

        View::render('classes/form', [
            'isEditMode' => true,
            'streams' => (new StreamModel(\App\Config\Database::getConnection()))->all(),
            'streamCount' => (new StreamModel(\App\Config\Database::getConnection()))->count(),
            'class' => $class,
            'courses' => $courses,
            'bookSets' => $bookSets
        ]);
    }

    public function update() {
        $data = $_POST;
        $classId = filter_input(INPUT_POST, 'idClasses', FILTER_VALIDATE_INT);
        // Add validation
        $this->classModel->update($classId, $data);
        Session::flash('message', 'Class updated successfully.');
        header('Location: /admin/classes');
        exit();
    }
}