-- =============================================================================
--  Reversing a termination — 11 Aug 2026
--
--      mysql -u USER -p DBNAME < migrations/2026-08-11_termination_reversal.sql
-- =============================================================================

-- -----------------------------------------------------------------------------
-- 1. Remember what a termination overwrote
--
--    Approving a termination rewrites student_subscription.endDate and
--    student_class.endDate in place. Until now the previous values were kept
--    nowhere, so a termination applied by mistake could not be undone — the dates
--    it replaced were simply gone.
--
--    restore_point holds them as JSON, captured immediately before the update.
--    From here on a reversal puts every row back exactly as it was.
--
--    It is NULL on the 40 terminations already approved. Those can still be
--    reversed, but the end date has to be supplied by the admin, because the
--    original is not recoverable from this database.
-- -----------------------------------------------------------------------------
ALTER TABLE `termination_request`
  ADD COLUMN `restore_point` TEXT DEFAULT NULL
      COMMENT 'JSON snapshot of the endDates this termination overwrote'
      AFTER `admin_comment`,
  ADD COLUMN `reversed_at`     DATETIME     DEFAULT NULL,
  ADD COLUMN `reversed_by`     INT          DEFAULT NULL,
  ADD COLUMN `reversal_reason` VARCHAR(255) DEFAULT NULL;

-- -----------------------------------------------------------------------------
-- 2. A reversed request is neither approved nor rejected
--
--    Kept as its own state rather than deleted or flipped back to 'pending', so
--    the record still shows that a termination happened and was undone, by whom
--    and why.
-- -----------------------------------------------------------------------------
--    The table already carries idx_term_status on this column, so no new index.
ALTER TABLE `termination_request`
  MODIFY `status` ENUM('pending','approved','rejected','reversed') NOT NULL DEFAULT 'pending';
