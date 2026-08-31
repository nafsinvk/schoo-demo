<?php
namespace App\Controllers;

use App\Core\View;
use App\Core\Session;
use App\Middleware\AuthMiddleware;
use App\Services\TimetableService;
use App\Models\ClassModel;
use App\Models\StaffModel;
use App\Models\SubjectModel;
use App\Config\Database;

class TimetableController
{
    private TimetableService $timetableService;
    private ClassModel $classModel;
    private StaffModel $staffModel;
    private SubjectModel $subjectModel;

    public function __construct()
    {
        AuthMiddleware::requireAdmin();
        $db = Database::getConnection();
        $this->timetableService = new TimetableService($db);
        $this->classModel  = new ClassModel($db);
        $this->staffModel  = new StaffModel($db);
        $this->subjectModel = new SubjectModel($db);
    }

    /**
     * Displays the main timetable management page.
     */
    public function index()
    {
        $classId    = filter_input(INPUT_GET, 'class_id', FILTER_VALIDATE_INT);
        $allClasses = $this->classModel->getAllClasses();

        if (!$classId && !empty($allClasses)) {
            $classId = $allClasses[0]['idClasses'];
        }

        $selectedClass = null;
        $timetable     = [];
        $classSubjects = [];

        // All active staff are available as subject teachers for any slot.
        // The class teacher (homeroom) is read from classes.idStaff separately.
        $allActiveStaff = $this->staffModel->getAllActiveStaff();

        if ($classId) {
            $selectedClass = $this->classModel->findById($classId);
            $timetable     = $this->timetableService->getTimetableForClass($classId);
            $classSubjects = $this->subjectModel->getSubjectsForClass($classId);
        }

        View::render('timetable/index', [
            'allClasses'      => $allClasses,
            'allActiveStaff'  => $allActiveStaff,
            'timetable'       => $timetable,
            'selectedClass'   => $selectedClass,
            'selectedClassId' => $classId,
            'classSubjects'   => $classSubjects,
        ]);
    }

    /**
     * Saves or updates the timetable data from the form.
     */
    public function save()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: /admin/timetable');
            exit();
        }

        $classId       = filter_input(INPUT_POST, 'class_id', FILTER_VALIDATE_INT);
        $timetableData = $_POST['timetable'] ?? [];

        if (!$classId) {
            Session::flash('error', 'Invalid class selected.');
            header('Location: /admin/timetable');
            exit();
        }

        try {
            $conflicts = $this->timetableService->saveTimetable($classId, $timetableData);
            Session::flash('message', 'Timetable saved successfully!');
            // Store conflict array in session directly (flash only supports strings)
            if (!empty($conflicts)) {
                $_SESSION['flash_timetable_conflicts'] = $conflicts;
            }
        } catch (\Exception $e) {
            Session::flash('error', 'Error saving timetable: ' . $e->getMessage());
        }

        header('Location: /admin/timetable?class_id=' . $classId);
        exit();
    }
}