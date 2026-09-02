<?php

namespace App\Controllers;

use App\Core\View;
use App\Core\Session;
use App\Config\Database;
use App\Middleware\AuthMiddleware;
use App\Models\SubjectModel;
use App\Models\ClassModel;
use App\Models\StaffModel;

/**
 * Subjects for a class, and who usually teaches each one.
 *
 * This is the screen that was missing: subjects could only be created by a script, so the
 * timetable's subject dropdown was empty and every slot fell back to free text.
 *
 * Deliberately scoped to one class at a time. A global subject catalogue would need a
 * second table and a mapping, and the thing an admin actually wants to do — "set up Grade
 * 7A" — spans one class.
 */
class SubjectController
{
    private SubjectModel $subjects;
    private ClassModel $classes;
    private StaffModel $staff;

    public function __construct()
    {
        AuthMiddleware::requireAdmin();
        $db = Database::getConnection();
        $this->subjects = new SubjectModel($db);
        $this->classes  = new ClassModel($db);
        $this->staff    = new StaffModel($db);
    }

    public function index(): void
    {
        $classId    = filter_input(INPUT_GET, 'class_id', FILTER_VALIDATE_INT);
        $allClasses = $this->classes->getAllClasses();

        if (!$classId && $allClasses) {
            $classId = (int) $allClasses[0]['idClasses'];
        }

        View::render('subjects/index', [
            'allClasses'      => $allClasses,
            'selectedClassId' => $classId,
            'selectedClass'   => $classId ? $this->classes->findById($classId) : null,
            'subjects'        => $classId ? $this->subjects->getSubjectsForClass($classId) : [],
            'allActiveStaff'  => $this->staff->getAllActiveStaff(),
        ]);
    }

    public function save(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            header('Location: /admin/subjects');
            exit();
        }

        $classId = (int) ($_POST['class_id'] ?? 0);
        if (!$classId) {
            Session::flash('error', 'No class selected.');
            header('Location: /admin/subjects');
            exit();
        }

        $added = $updated = 0;

        // Existing rows: a name and a teacher per subject.
        foreach ((array) ($_POST['subject'] ?? []) as $id => $row) {
            $name = trim((string) ($row['name'] ?? ''));
            if ($name === '') {
                continue;   // blanking a name is not how a subject is removed
            }
            $this->subjects->update((int) $id, $name, $this->staffId($row['idStaff'] ?? null));
            $updated++;
        }

        // The blank row at the bottom, so adding one is not a separate screen.
        $newName = trim((string) ($_POST['new_subject']['name'] ?? ''));
        if ($newName !== '') {
            $this->subjects->create($classId, $newName, $this->staffId($_POST['new_subject']['idStaff'] ?? null));
            $added++;
        }

        Session::flash('message', trim(sprintf(
            '%s%s',
            $added ? "Added {$newName}. " : '',
            $updated ? "{$updated} subject" . ($updated === 1 ? '' : 's') . ' saved.' : ''
        )) ?: 'Nothing to save.');

        header('Location: /admin/subjects?class_id=' . $classId);
        exit();
    }

    public function retire(int $subjectId): void
    {
        $subject = $this->subjects->find($subjectId);
        if (!$subject) {
            Session::flash('error', 'No such subject.');
            header('Location: /admin/subjects');
            exit();
        }

        $slots = $this->subjects->slotCount($subjectId);
        $this->subjects->retire($subjectId);

        // Said plainly rather than hidden: the timetable keeps the slots, and each one
        // keeps the subject name it was saved with, so nothing on a parent's timetable
        // silently empties out.
        Session::flash('message', $slots
            ? "Removed {$subject['name']}. {$slots} timetable slot"
              . ($slots === 1 ? '' : 's') . ' still show it — reassign them when you next edit the timetable.'
            : "Removed {$subject['name']}.");

        header('Location: /admin/subjects?class_id=' . (int) $subject['idClasses']);
        exit();
    }

    /** '' and '0' both mean "nobody set". */
    private function staffId(mixed $raw): ?int
    {
        $id = (int) $raw;

        return $id > 0 ? $id : null;
    }
}
