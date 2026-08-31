-- =============================================================================
--  Bad debt — 12 Aug 2026
--
--      mysql -u USER -p DBNAME < migrations/2026-08-12_bad_debt.sql
--
--  Adds the ledger. It writes nothing off by itself: the table starts empty and
--  every pending figure is unchanged until an admin acts.
-- =============================================================================

-- -----------------------------------------------------------------------------
--  One row per charge written off
--
--  Writing off is an accounting decision, not forgiveness and not a payment. No
--  payment row is created and no flag is flipped — the debt stays exactly where it
--  is, and this table records that we have stopped expecting to collect it.
--
--  A row identifies EITHER a subscription month (plan_id + year + month) OR a
--  one-off charge (idStudentMiscFee). The amount is frozen at the moment of
--  write-off so a later fee correction cannot rewrite what was signed off, the same
--  reasoning as the cash-day snapshot.
--
--  Reversal keeps the row and stamps reversed_at, so the history still shows the
--  write-off happened.
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `student_bad_debt` (
  `id`                INT NOT NULL AUTO_INCREMENT,
  `idStudent`         INT NOT NULL,

  -- Subscription month, or NULL when this row is a one-off charge
  `plan_id`           INT DEFAULT NULL COMMENT 'subscription.idSubscription',
  `year`              INT DEFAULT NULL,
  `month`             INT DEFAULT NULL,

  -- One-off charge, or NULL when this row is a subscription month
  `idStudentMiscFee`  INT DEFAULT NULL,

  `amount`            DECIMAL(10,3) NOT NULL DEFAULT 0.000
                      COMMENT 'What was owed at the moment of write-off',
  `reason`            VARCHAR(255) NOT NULL DEFAULT '',
  `written_off_by`    INT DEFAULT NULL,
  `written_off_at`    DATETIME NOT NULL,
  `reversed_by`       INT DEFAULT NULL,
  `reversed_at`       DATETIME DEFAULT NULL,
  `reversal_reason`   VARCHAR(255) DEFAULT NULL,

  PRIMARY KEY (`id`),

  -- A subscription month cannot be written off twice. MySQL treats NULLs as
  -- distinct, so this constrains month rows only — which is what we want, because
  -- one-off charges carry NULL here and are covered by the key below.
  UNIQUE KEY `uq_bad_debt_month` (`idStudent`, `plan_id`, `year`, `month`),
  UNIQUE KEY `uq_bad_debt_misc`  (`idStudentMiscFee`),

  KEY `idx_bad_debt_student` (`idStudent`),
  KEY `idx_bad_debt_live`    (`reversed_at`),

  CONSTRAINT `fk_bad_debt_student` FOREIGN KEY (`idStudent`)        REFERENCES `student` (`idStudent`),
  CONSTRAINT `fk_bad_debt_misc`    FOREIGN KEY (`idStudentMiscFee`) REFERENCES `student_misc_fees` (`idStudentMiscFee`),
  CONSTRAINT `fk_bad_debt_author`  FOREIGN KEY (`written_off_by`)   REFERENCES `rs_admins` (`id`),
  CONSTRAINT `fk_bad_debt_reverser` FOREIGN KEY (`reversed_by`)     REFERENCES `rs_admins` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
