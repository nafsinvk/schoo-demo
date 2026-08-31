-- =============================================================================
--  Merging duplicate student records — 11 Aug 2026
--
--      mysql -u USER -p DBNAME < migrations/2026-08-11_student_merge.sql
--
--  Adds the bookkeeping a merge needs. It does not merge anything by itself.
-- =============================================================================

-- -----------------------------------------------------------------------------
-- 1. Where a retired record went
--
--    A merged record is never deleted. It stays in `student` with flag = 0 and a
--    pointer to the record that absorbed it, so the old GR number keeps resolving:
--    someone searching 203653 still lands on the surviving student rather than on
--    "not found". Deleting the row would break that, and would break every foreign
--    key pointing at it.
-- -----------------------------------------------------------------------------
ALTER TABLE `student`
  ADD COLUMN `merged_into` INT DEFAULT NULL
      COMMENT 'This record was merged into that student; it is no longer live'
      AFTER `flag`,
  ADD COLUMN `merged_at` DATETIME DEFAULT NULL AFTER `merged_into`;

ALTER TABLE `student`
  ADD KEY `idx_student_merged_into` (`merged_into`);


-- -----------------------------------------------------------------------------
-- 2. What each merge actually moved
--
--    One row per merge, holding the per-table counts as JSON. This is what makes a
--    merge auditable after the fact — and what a reversal would have to read, since
--    once rows are repointed there is otherwise nothing left saying where they came
--    from.
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `student_merge` (
  `id`           INT NOT NULL AUTO_INCREMENT,
  `source_id`    INT NOT NULL COMMENT 'The record that was retired',
  `source_gr`    VARCHAR(50) NOT NULL DEFAULT '',
  `target_id`    INT NOT NULL COMMENT 'The record that absorbed it',
  `target_gr`    VARCHAR(50) NOT NULL DEFAULT '',
  `moved`        TEXT NOT NULL COMMENT 'JSON: table => rows repointed',
  `note`         VARCHAR(255) NOT NULL DEFAULT '',
  `performed_by` INT DEFAULT NULL,
  `performed_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_merge_source` (`source_id`),
  KEY `idx_merge_target` (`target_id`),
  CONSTRAINT `fk_merge_performer` FOREIGN KEY (`performed_by`) REFERENCES `rs_admins` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
