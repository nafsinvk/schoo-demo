<?php

namespace App\Controllers;

use App\Config\Database;
use App\Core\Session;
use App\Services\StudentPhotoAccess;
use App\Services\StudentPhotoService;

/**
 * Serves and receives student photographs.
 *
 * This is the only route by which a photograph reaches a browser. The files themselves
 * sit in storage/, which Apache refuses outright, so there is no second way in and no
 * URL that can be shared with someone who is not entitled to it.
 */
class StudentPhotoController
{
    private StudentPhotoService $photos;
    private StudentPhotoAccess $access;

    public function __construct()
    {
        $db           = Database::getConnection();
        $this->photos = new StudentPhotoService($db);
        $this->access = new StudentPhotoAccess($db);
    }

    /**
     * GET /students/{student_id}/photo
     *
     * Streams the photograph to anyone entitled to it, and a placeholder to anyone
     * entitled to the page but not to a photo that does not exist.
     */
    public function show(int $studentId): void
    {
        if (!$this->access->canView($studentId)) {
            // 404 rather than 403: a 403 would confirm that a photo exists for this
            // student to whoever is probing.
            http_response_code(404);
            exit();
        }

        $path = $this->photos->pathFor($studentId);
        if ($path === null) {
            $this->placeholder();
        }

        header('Content-Type: image/jpeg');
        header('Content-Length: ' . filesize($path));
        // Private: a shared cache must never hold a child's photograph, and the browser
        // must re-ask once the session ends.
        header('Cache-Control: private, max-age=300, must-revalidate');
        header('X-Content-Type-Options: nosniff');
        readfile($path);
        exit();
    }

    /**
     * POST /students/{student_id}/photo
     *
     * Accepts the cropped image the page produced. Re-encoded server side — the bytes
     * that arrive are never written to disk as they came.
     */
    public function upload(int $studentId): void
    {
        if (!$this->access->canEdit($studentId)) {
            Session::flash('error', 'You are not allowed to change this student\'s photo.');
            $this->back($studentId);
        }

        try {
            $bytes = $this->incomingBytes();
            $this->photos->store($studentId, $bytes, $this->actorId());
            Session::flash('message', 'Photo updated.');
        } catch (\Throwable $e) {
            error_log('Student photo upload failed: ' . $e->getMessage());
            Session::flash('error', $e->getMessage());
        }

        $this->back($studentId);
    }

    /** POST /students/{student_id}/photo/delete */
    public function delete(int $studentId): void
    {
        if (!$this->access->canEdit($studentId)) {
            Session::flash('error', 'You are not allowed to change this student\'s photo.');
            $this->back($studentId);
        }

        $this->photos->remove($studentId, $this->actorId());
        Session::flash('message', 'Photo removed.');
        $this->back($studentId);
    }

    /**
     * The image, from either the cropper (a base64 data URL) or a plain file field.
     *
     * The cropper is the normal path; the file field is the fallback for a browser
     * where canvas is unavailable.
     */
    private function incomingBytes(): string
    {
        $data = trim((string)($_POST['cropped_image'] ?? ''));
        if ($data !== '') {
            // Accept only what the cropper actually produces.
            if (!preg_match('#^data:image/(jpeg|png|webp);base64,#', $data, $m)) {
                throw new \RuntimeException('The cropped image was not in a format we accept.');
            }
            $decoded = base64_decode(substr($data, strpos($data, ',') + 1), true);
            if ($decoded === false) {
                throw new \RuntimeException('The cropped image could not be decoded.');
            }

            return $decoded;
        }

        if (!empty($_FILES['photo']['tmp_name']) && is_uploaded_file($_FILES['photo']['tmp_name'])) {
            $bytes = file_get_contents($_FILES['photo']['tmp_name']);

            return $bytes === false ? '' : $bytes;
        }

        throw new \RuntimeException('No photo was received.');
    }

    /**
     * Who to record against the change.
     *
     * photo_updated_by holds an rs_admins id. A teacher session carries staff_id rather
     * than the admin row id, so their id is resolved from staff_id; a teacher whose
     * account cannot be found leaves the column null rather than blocking the upload.
     */
    private function actorId(): ?int
    {
        if (Session::has('admin_id')) {
            return (int)Session::get('admin_id');
        }

        if (Session::has('staff_id')) {
            $stmt = Database::getConnection()->prepare(
                'SELECT id FROM rs_admins WHERE staff_id = :s LIMIT 1'
            );
            $stmt->execute([':s' => (int)Session::get('staff_id')]);
            $id = $stmt->fetchColumn();

            return $id === false ? null : (int)$id;
        }

        return null;
    }

    /** Back to whichever profile the request came from. */
    private function back(int $studentId): void
    {
        $referer = $_SERVER['HTTP_REFERER'] ?? '';
        // Only ever redirect within this site.
        if ($referer !== '' && parse_url($referer, PHP_URL_HOST) === ($_SERVER['HTTP_HOST'] ?? null)) {
            header('Location: ' . $referer);
            exit();
        }

        header('Location: ' . ($this->access->isTeacher()
            ? '/teacher/dashboard'
            : '/admin/fees/student/' . $studentId));
        exit();
    }

    /** A neutral grey avatar, so a missing photo does not break a layout. */
    private function placeholder(): void
    {
        $size = 160;
        $img  = imagecreatetruecolor($size, $size);
        imagefill($img, 0, 0, imagecolorallocate($img, 233, 237, 238));
        $ink = imagecolorallocate($img, 173, 181, 189);
        // A head and shoulders, drawn rather than shipped as a file.
        imagefilledellipse($img, (int)($size / 2), (int)($size * 0.38), (int)($size * 0.34), (int)($size * 0.34), $ink);
        imagefilledellipse($img, (int)($size / 2), (int)($size * 1.02), (int)($size * 0.72), (int)($size * 0.72), $ink);

        header('Content-Type: image/jpeg');
        header('Cache-Control: private, max-age=600');
        header('X-Content-Type-Options: nosniff');
        imagejpeg($img, null, 85);
        imagedestroy($img);
        exit();
    }
}
