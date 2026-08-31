-- =============================================================================
--  Partial payments and advance credit — 10 Aug 2026
--
--      mysql -u USER -p DBNAME < migrations/2026-08-10_partial_and_advance_payments.sql
--
--  Run AFTER 2026-08-10_integrity_fixes.sql (it needs payment.amount to be DECIMAL).
-- =============================================================================

-- -----------------------------------------------------------------------------
-- 1. Remember what a payment was supposed to settle
--
--    Today a month counts as paid the moment ANY payment row exists for it, with
--    no reference to the amount. That is load-bearing: 3,838 already-settled
--    months were paid for less than the plan fee (BHD 27,522.50 in total), which
--    is how the centre records negotiated and reduced fees. Comparing sums to fees
--    across the board would resurrect all of it as arrears.
--
--    So fee_due is the opt-in marker instead. NULL — every existing row, and every
--    future payment that settles a month outright — keeps the old meaning: the
--    month is closed. A value means "this payment deliberately left a balance, and
--    the month stays open until the sum reaches this figure".
-- -----------------------------------------------------------------------------
ALTER TABLE `payment`
  ADD COLUMN `fee_due` DECIMAL(10,3) DEFAULT NULL
  COMMENT 'Full amount this charge was expected to settle. NULL = settles the month outright (all historical rows).'
  AFTER `amount`;


-- -----------------------------------------------------------------------------
-- 2. Advance credit ledger
--
--    A running account per student. Rows are append-only and signed: a positive
--    amount puts money on account (the parent paid more than was due), a negative
--    one spends it against a fee. The balance is the sum, never a stored column,
--    so it cannot drift away from the entries that justify it.
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `student_credit` (
  `id`          INT NOT NULL AUTO_INCREMENT,
  `idStudent`   INT NOT NULL,
  `entry_type`  ENUM('advance','applied','adjustment','refund') NOT NULL,
  `amount`      DECIMAL(10,3) NOT NULL
                COMMENT 'Signed: positive adds credit, negative consumes it',
  `idPayment`   INT DEFAULT NULL
                COMMENT 'The payment that created this credit, or that it was spent on',
  `description` VARCHAR(255) NOT NULL DEFAULT '',
  `created_by`  INT DEFAULT NULL,
  `created_at`  DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_credit_student` (`idStudent`),
  KEY `fk_credit_payment` (`idPayment`),
  KEY `fk_credit_admin` (`created_by`),
  CONSTRAINT `fk_credit_student` FOREIGN KEY (`idStudent`) REFERENCES `student` (`idStudent`),
  CONSTRAINT `fk_credit_payment` FOREIGN KEY (`idPayment`) REFERENCES `payment` (`idPayment`) ON DELETE SET NULL,
  CONSTRAINT `fk_credit_admin`   FOREIGN KEY (`created_by`) REFERENCES `rs_admins` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
