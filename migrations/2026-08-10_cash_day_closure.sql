-- Daily cash closure
--
-- One row per calendar day that an admin has counted and closed. While a row exists
-- and has not been reopened, no cash payment may be recorded against that day.
--
-- The day is keyed on DATE(payment.creation_date) — the moment the money was entered
-- into the system, which is what a cash drawer is actually reconciled against.
-- payment.transaction_date is NOT used: it is NULL on 1,915 of 2,003 existing cash
-- rows and, where present, is frequently the fee period rather than the day the cash
-- was taken (e.g. rows created 2026-08-05 carrying transaction_date 2024-12-31).
--
-- The totals are a snapshot taken at the moment of closing. They are deliberately
-- stored rather than recomputed so a later correction to the payment table cannot
-- silently rewrite what the admin signed off on.

CREATE TABLE IF NOT EXISTS `cash_day_closure` (
  `id`             INT NOT NULL AUTO_INCREMENT,
  `business_date`  DATE NOT NULL COMMENT 'The calendar day being closed',
  `closed_by`      INT NOT NULL,
  `closed_at`      DATETIME NOT NULL,
  `payment_count`  INT NOT NULL DEFAULT 0 COMMENT 'Cash payments counted at closing',
  `total_amount`   DECIMAL(10,3) NOT NULL DEFAULT 0.000 COMMENT 'Cash total at closing',
  `max_payment_id` INT DEFAULT NULL COMMENT 'Highest cash payment id included in the snapshot',
  `reopened_at`    DATETIME DEFAULT NULL,
  `reopened_by`    INT DEFAULT NULL,
  `reopen_reason`  VARCHAR(255) DEFAULT NULL,
  PRIMARY KEY (`id`),
  -- One closure per day. This is the concurrency guard: two admins pressing Close at
  -- the same moment cannot both succeed, so the day can never be closed twice.
  UNIQUE KEY `uniq_cash_day` (`business_date`),
  KEY `fk_cash_closed_by` (`closed_by`),
  KEY `fk_cash_reopened_by` (`reopened_by`),
  CONSTRAINT `fk_cash_closed_by`   FOREIGN KEY (`closed_by`)   REFERENCES `rs_admins` (`id`),
  CONSTRAINT `fk_cash_reopened_by` FOREIGN KEY (`reopened_by`) REFERENCES `rs_admins` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- The lock is checked on every cash payment, and the report groups by day.
CREATE INDEX `idx_payment_method_created` ON `payment` (`method`, `creation_date`);
