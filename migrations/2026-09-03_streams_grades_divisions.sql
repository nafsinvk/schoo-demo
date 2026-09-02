-- Stream, grade and division
--
-- A class row is already the division — students, staff, timetable, subjects, attendance
-- and fees all attach to it, and that is the right depth. What was missing is the two
-- levels above it, which existed only as a naming convention: classes.name held
-- "Grade 7A", conflating the grade and the division into one string that nothing parsed.
--
-- The cost of that was not theoretical. Ordering by name puts "Grade 10" between
-- "Grade 1C" and "Grade 2A", there is no way to ask for every division of Grade 7 without
-- a LIKE, and two streams cannot both have a Grade 7A.
--
-- Deliberately not a `grades` table between stream and class. A grade with no divisions
-- has no rows for anything to attach to, and every query would gain a join to fetch one
-- integer. Three columns give the grouping, the ordering and the reporting without it.
--
-- classes.name stays, as the display label, derived when a class is saved. Every screen,
-- export and API that shows it keeps working untouched.

CREATE TABLE IF NOT EXISTS streams (
  idStream    INT AUTO_INCREMENT PRIMARY KEY,
  name        VARCHAR(60)  NOT NULL,
  short_name  VARCHAR(12)  NULL COMMENT 'Optional prefix for class names, e.g. "CBSE"',
  is_active   TINYINT(1)   NOT NULL DEFAULT 1,
  sort_order  SMALLINT     NOT NULL DEFAULT 0,
  created_at  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_streams_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE classes
  ADD COLUMN idStream INT NULL DEFAULT NULL
    COMMENT 'Curriculum stream. NULL for a school that runs only one.'
    AFTER idCourse,
  ADD COLUMN grade_level SMALLINT NULL DEFAULT NULL
    COMMENT 'Year group as a number, so 10 sorts after 2. NULL for a class outside the grade system.'
    AFTER idStream,
  ADD COLUMN division VARCHAR(8) NULL DEFAULT NULL
    COMMENT 'The section within the grade: A, B, C.'
    AFTER grade_level;

ALTER TABLE classes
  ADD CONSTRAINT classes_FK_stream FOREIGN KEY (idStream) REFERENCES streams (idStream);

-- Ordering and grouping both go through these three, so they carry an index.
ALTER TABLE classes
  ADD INDEX idx_classes_hierarchy (idStream, grade_level, division);
