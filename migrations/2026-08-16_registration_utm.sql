-- Campaign attribution for registrations.
--
-- The form already records `source` (website / app / other), which says which of our own
-- channels a registration arrived through. It does not say what brought the family to
-- that channel, so a paid campaign and a word-of-mouth visit look identical once the
-- form is submitted. These three columns carry the standard UTM parameters through from
-- the landing URL.
--
-- Nullable throughout: most registrations arrive with no campaign attached — somebody
-- typing the address directly is normal, not an error — and a missing value must never
-- block a submission.
--
-- RUN THE WHOLE FILE, in one session (mysql CLI, or the phpMyAdmin SQL tab): the guarded
-- block below uses @variables, which do not survive a client that opens a new connection
-- per statement.
--
-- Safe to re-run.

SET @has_utm := (
    SELECT COUNT(*)
      FROM information_schema.columns
     WHERE table_schema = DATABASE()
       AND table_name   = 'admission_enquiries'
       AND column_name IN ('utm_source', 'utm_medium', 'utm_campaign')
);

SET @sql := IF(@has_utm = 0,
    "ALTER TABLE `admission_enquiries`
        ADD COLUMN `utm_source`   VARCHAR(120) NULL AFTER `source`,
        ADD COLUMN `utm_medium`   VARCHAR(120) NULL AFTER `utm_source`,
        ADD COLUMN `utm_campaign` VARCHAR(180) NULL AFTER `utm_medium`",
    'DO 0');

PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Reporting asks 'how many registrations per campaign, most recent first', so the index
-- leads with the source and campaign and carries the date.
SET @needs_idx := (
    SELECT COUNT(*) = 0
      FROM information_schema.statistics
     WHERE table_schema = DATABASE()
       AND table_name   = 'admission_enquiries'
       AND index_name   = 'idx_enq_utm'
);

SET @sql2 := IF(@needs_idx,
    'CREATE INDEX `idx_enq_utm` ON `admission_enquiries` (`utm_source`, `utm_campaign`, `created_at`)',
    'DO 0');

PREPARE stmt2 FROM @sql2;
EXECUTE stmt2;
DEALLOCATE PREPARE stmt2;

-- Afterwards these three must appear:
--
--   SELECT column_name FROM information_schema.columns
--    WHERE table_schema = DATABASE() AND table_name = 'admission_enquiries'
--      AND column_name LIKE 'utm%';
