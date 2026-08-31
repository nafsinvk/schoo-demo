-- Following up students who keep missing class.
--
-- A teacher sees a badge on any student whose most recent classes were all absences.
-- The badge is cleared by writing what was done about it — a phone call, a word with a
-- parent at the gate — not by dismissing it. That comment is what the office reads on
-- the admin side, and its absence is what tells them nobody followed up.
--
-- One row per streak that was actually closed. `last_absent_date` is the date of the
-- most recent absence at the moment of closing, which is what makes the badge come back
-- if the child misses another class afterwards: the closure covers the run up to that
-- date and nothing later.
--
-- Nothing here stores the streak length as the source of truth. That is always counted
-- live from `attendance`, so a corrected register immediately corrects the badge.
--
-- Safe to re-run.

CREATE TABLE IF NOT EXISTS `attendance_followup` (
    `id`               INT AUTO_INCREMENT PRIMARY KEY,
    `idStudent`        INT  NOT NULL,
    `idClass`          INT  NOT NULL,

    -- The run this closure accounts for: how many consecutive absences, ending when.
    `streak_at_close`  INT  NOT NULL,
    `last_absent_date` DATE NOT NULL,

    -- What the teacher did. Required — closing without saying anything would leave the
    -- office reading "followed up" with nothing behind it.
    `comment`          TEXT NOT NULL,

    `closed_at`        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    -- staff.idStaff. Nullable so a closure survives a staff record being removed.
    `closed_by`        INT NULL,

    -- One closure per run. Re-closing the same run updates it rather than stacking
    -- duplicates, which keeps "did anyone follow up?" a yes/no question.
    UNIQUE KEY `uq_followup_run` (`idStudent`, `idClass`, `last_absent_date`),
    KEY `idx_followup_class` (`idClass`, `last_absent_date`),

    CONSTRAINT `fk_followup_student` FOREIGN KEY (`idStudent`) REFERENCES `student` (`idStudent`) ON DELETE CASCADE,
    CONSTRAINT `fk_followup_class`   FOREIGN KEY (`idClass`)   REFERENCES `classes` (`idClasses`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
