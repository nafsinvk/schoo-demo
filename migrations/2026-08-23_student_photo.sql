-- Student photographs, held outside anything the web server will serve.
--
-- `imageUrl` already holds paths like uploads/student/<hash>.jpeg for 230 students.
-- Those sit under the document root, and .htaccess serves any existing file directly,
-- so the only thing protecting a child's photograph today is that the filename is a
-- hash. That is obscurity, not access control.
--
-- `photo_file` holds a bare filename in storage/student_photos/, which Apache refuses
-- outright. Photographs are delivered only through /students/{id}/photo, which checks
-- that the person asking is an admin, the teacher of that student's class, or the
-- child's own parent.
--
-- The two columns coexist on purpose: nothing here deletes or rewrites imageUrl, so a
-- half-finished migration cannot lose an existing photograph. Once the legacy files are
-- moved (see tools/migrate_student_photos.php) imageUrl can be retired separately.
--
-- Safe to re-run.

SET @needs_column := (
    SELECT COUNT(*) = 0
      FROM information_schema.columns
     WHERE table_schema = DATABASE()
       AND table_name   = 'student'
       AND column_name  = 'photo_file'
);

SET @sql := IF(@needs_column,
    "ALTER TABLE `student`
        ADD COLUMN `photo_file`       VARCHAR(120) NULL AFTER `imageUrl`,
        ADD COLUMN `photo_updated_at` DATETIME     NULL AFTER `photo_file`,
        ADD COLUMN `photo_updated_by` INT          NULL AFTER `photo_updated_at`",
    'DO 0');

PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Afterwards these three must appear:
--
--   SELECT column_name FROM information_schema.columns
--    WHERE table_schema = DATABASE() AND table_name = 'student'
--      AND column_name LIKE 'photo%';
