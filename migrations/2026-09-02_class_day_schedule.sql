-- Class day schedule
--
-- A class already knew how many periods it has and which weekdays it runs. It did not
-- know when its day starts or ends, so every period's start and end time had to be typed
-- by hand into the timetable grid — two inputs per period, per class, re-entered whenever
-- the number of periods changed.
--
-- These four columns let the times be derived instead: given a start, an end, a period
-- count and an optional break, every period's slot is arithmetic. The grid still stores a
-- time on each slot, so an individual period can still be overridden; this only removes
-- the need to type the common case.
--
-- Nullable throughout: a class with no times set behaves exactly as it did before.

ALTER TABLE classes
  ADD COLUMN start_time TIME NULL DEFAULT NULL
    COMMENT 'When the teaching day begins. NULL = period times are set by hand.'
    AFTER weekdays,
  ADD COLUMN end_time TIME NULL DEFAULT NULL
    COMMENT 'When the teaching day ends.'
    AFTER start_time,
  ADD COLUMN break_after_period TINYINT UNSIGNED NULL DEFAULT NULL
    COMMENT 'Break falls after this period number. NULL = no break.'
    AFTER end_time,
  ADD COLUMN break_minutes SMALLINT UNSIGNED NOT NULL DEFAULT 0
    COMMENT 'Length of that break, in minutes.'
    AFTER break_after_period;
