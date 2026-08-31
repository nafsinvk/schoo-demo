<?php

namespace App\Services;

use PDO;
use RuntimeException;

/**
 * Student profile photographs.
 *
 * Files live in storage/student_photos/, which the web server refuses to serve. They
 * reach a browser only through StudentPhotoController, which decides whether the person
 * asking is entitled to see that particular child.
 *
 * Whatever the browser sends is treated as an untrusted blob: the image is decoded,
 * re-drawn onto a fresh canvas at a fixed size and re-encoded here. A cropped JPEG
 * produced by the page is never written to disk as-is, so a file with an image header
 * and a payload after it cannot survive the round trip.
 */
class StudentPhotoService
{
    /**
     * 512px square.
     *
     * Profile photographs are shown at 40–160px across this app, so 512 covers the
     * largest of those on a 3x display with room to spare, and lands around 40–60KB at
     * the quality below. Storing the original camera image instead would mean holding
     * multi-megabyte files to render a 96px avatar.
     */
    public const SIZE = 512;

    /** High enough that skin tones stay clean, low enough to keep files small. */
    private const JPEG_QUALITY = 82;

    /** Anything larger than this is a camera original, not a crop; refuse it early. */
    private const MAX_UPLOAD_BYTES = 8 * 1024 * 1024;

    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    /**
     * The directory photographs live in, created on first use.
     *
     * Outside the document root by default — a sibling of public_html, next to the logs
     * directory the app already writes to. Nothing the web server can be asked for maps
     * to it, so protection does not depend on .htaccess surviving a server move, a
     * config change, or a host that ignores per-directory overrides.
     *
     * Two fallbacks, in order: STUDENT_PHOTO_PATH from .env for a host with a different
     * layout, then public_html/storage/student_photos, which is covered by a deny-all
     * .htaccess and by the RedirectMatch in the site .htaccess. The fallback is a weaker
     * guarantee and is only reached when the preferred location cannot be created.
     */
    public static function directory(): string
    {
        $docRoot = dirname(__DIR__, 2);

        $candidates = array_filter([
            trim((string)($_ENV['STUDENT_PHOTO_PATH'] ?? '')) ?: null,
            dirname($docRoot) . '/rsc_storage/student_photos',
            $docRoot . '/storage/student_photos',
        ]);

        foreach ($candidates as $dir) {
            if (is_dir($dir) && is_writable($dir)) {
                return $dir;
            }
            if (@mkdir($dir, 0770, true) && is_dir($dir)) {
                // Belt and braces for the in-webroot fallback: if it is ever reached on a
                // host that ignores the site .htaccess, this one still refuses.
                if (str_starts_with($dir, $docRoot)) {
                    @file_put_contents(dirname($dir) . '/.htaccess', "Require all denied\n");
                }

                return $dir;
            }
        }

        throw new RuntimeException('No writable location is available for student photos.');
    }

    /** Absolute path of a student's photo, or null when there is none on disk. */
    public function pathFor(int $studentId): ?string
    {
        $stmt = $this->db->prepare('SELECT photo_file FROM student WHERE idStudent = :id');
        $stmt->execute([':id' => $studentId]);
        $file = (string)$stmt->fetchColumn();

        if ($file === '') {
            return null;
        }

        // basename() so a stored value can never walk out of the directory, however it
        // got into the column.
        $path = self::directory() . '/' . basename($file);

        return is_file($path) ? $path : null;
    }

    public function hasPhoto(int $studentId): bool
    {
        return $this->pathFor($studentId) !== null;
    }

    /**
     * Stores a new photograph from raw uploaded bytes.
     *
     * @param string $bytes     The image as submitted.
     * @param int    $adminId   Who is making the change, for the audit columns.
     * @return string The stored filename.
     */
    public function store(int $studentId, string $bytes, ?int $adminId): string
    {
        if ($bytes === '') {
            throw new RuntimeException('No image was received.');
        }
        if (strlen($bytes) > self::MAX_UPLOAD_BYTES) {
            throw new RuntimeException('That image is too large. Please crop it first.');
        }

        // getimagesizefromstring both validates and tells us what we actually have —
        // the client's declared type is not consulted.
        $info = @getimagesizefromstring($bytes);
        if ($info === false || empty($info[0]) || empty($info[1])) {
            throw new RuntimeException('That file is not a readable image.');
        }
        if (!in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) {
            throw new RuntimeException('Photos must be JPEG, PNG or WebP.');
        }

        $src = @imagecreatefromstring($bytes);
        if ($src === false) {
            throw new RuntimeException('That image could not be read.');
        }

        try {
            $canvas = $this->square($src);
            $file   = $this->write($studentId, $canvas);
            imagedestroy($canvas);
        } finally {
            imagedestroy($src);
        }

        $this->record($studentId, $file, $adminId);

        return $file;
    }

    /** Removes a student's photograph, file and record together. */
    public function remove(int $studentId, ?int $adminId): void
    {
        $path = $this->pathFor($studentId);
        if ($path !== null) {
            @unlink($path);
        }

        $this->db->prepare(
            'UPDATE student SET photo_file = NULL, photo_updated_at = NOW(), photo_updated_by = :by
              WHERE idStudent = :id'
        )->execute([':by' => $adminId ?: null, ':id' => $studentId]);
    }

    /**
     * Centre-crops to a square and scales to SIZE.
     *
     * The page crops before uploading, so this is normally a straight resize. It still
     * crops defensively: an upload that arrives from anywhere else must not be stretched
     * out of proportion.
     */
    private function square(\GdImage $src): \GdImage
    {
        $w = imagesx($src);
        $h = imagesy($src);
        $side = min($w, $h);
        $sx = (int)(($w - $side) / 2);
        $sy = (int)(($h - $side) / 2);

        $out = imagecreatetruecolor(self::SIZE, self::SIZE);
        // A white ground, so a transparent PNG does not become a black square once
        // flattened into JPEG.
        imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255));
        imagecopyresampled($out, $src, 0, 0, $sx, $sy, self::SIZE, self::SIZE, $side, $side);

        return $out;
    }

    /** Writes the JPEG under a fresh random name and returns it. */
    private function write(int $studentId, \GdImage $image): string
    {
        // A new name every time, so a replaced photo cannot be served from a cache — and
        // so the filename says nothing about the child.
        $file = 's' . $studentId . '_' . bin2hex(random_bytes(8)) . '.jpg';
        $path = self::directory() . '/' . $file;

        if (!imagejpeg($image, $path, self::JPEG_QUALITY)) {
            throw new RuntimeException('The photo could not be saved.');
        }
        @chmod($path, 0640);

        return $file;
    }

    /** Points the student at the new file and deletes whatever it replaced. */
    private function record(int $studentId, string $file, ?int $adminId): void
    {
        $previous = $this->pathFor($studentId);

        $this->db->prepare(
            'UPDATE student SET photo_file = :f, photo_updated_at = NOW(), photo_updated_by = :by
              WHERE idStudent = :id'
        )->execute([':f' => $file, ':by' => $adminId ?: null, ':id' => $studentId]);

        // Only after the row points at the new file, so a failure here leaves the old
        // photo orphaned rather than leaving the student with none.
        if ($previous !== null && basename($previous) !== $file) {
            @unlink($previous);
        }
    }
}
