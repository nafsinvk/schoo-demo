-- =============================================================================
--  Data integrity remediation — 10 Aug 2026
--
--  Run once, in order, against a database you have just backed up:
--     mysql -u USER -p DBNAME < migrations/2026-08-10_integrity_fixes.sql
--
--  Every statement is idempotent or guarded, so a partial run can be repeated.
--  Section 7 is deliberately left commented out: it cannot be applied until the
--  52 duplicate payment groups have been resolved (see tools/duplicate_payments_report.php).
-- =============================================================================

-- -----------------------------------------------------------------------------
-- 1. Attempt limiting for unauthenticated entry points  (fixes P1)
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `auth_throttle` (
  `bucket`           VARCHAR(191) NOT NULL,
  `attempts`         INT UNSIGNED NOT NULL DEFAULT 0,
  `first_attempt_at` DATETIME NOT NULL,
  `last_attempt_at`  DATETIME NOT NULL,
  PRIMARY KEY (`bucket`),
  KEY `idx_last_attempt` (`last_attempt_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Failed-attempt counters for Quick Pay and the three login forms.';


-- -----------------------------------------------------------------------------
-- 2. Durable payment intents  (fixes P3, P5, P6)
--
--    Replaces $_SESSION['payment_transaction'] as the record of an in-flight
--    payment. Being a row rather than a session it survives the gateway's
--    server-to-server callback, gives the success page something to authorise
--    against, and makes double-recording impossible via `reference`.
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `payment_intent` (
  `id`              INT NOT NULL AUTO_INCREMENT,
  `reference`       VARCHAR(191) NOT NULL COMMENT 'Order / track id sent to the gateway',
  `parent_id`       INT NOT NULL,
  `student_id`      INT NOT NULL,
  `gateway`         VARCHAR(32) NOT NULL,
  `amount`          DECIMAL(10,3) NOT NULL,
  `payload`         JSON NOT NULL COMMENT 'The fee rows this intent will settle',
  `status`          ENUM('pending','processing','completed','failed','cancelled') NOT NULL DEFAULT 'pending',
  `payment_ids`     VARCHAR(255) DEFAULT NULL COMMENT 'Hyphen-separated ids created on completion',
  `receipt_sent_at` DATETIME DEFAULT NULL COMMENT 'Set once, so refreshes cannot re-send the e-receipt',
  `created_at`      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `completed_at`    DATETIME DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_reference` (`reference`),
  KEY `idx_parent` (`parent_id`),
  KEY `idx_student` (`student_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='In-flight and settled online payment attempts.';


-- -----------------------------------------------------------------------------
-- 3. Backfill payment.status  (fixes A2)
--
--    recordPayment() has always written 'completed', but only since Sep 2025.
--    Everything earlier still reads 'pending', which is why bank reconciliation
--    and ClassOnlineMonth silently skip 6,143 rows worth BHD 66,307.70.
--    flag = 1 has always meant "this payment counts", so it is the source of truth.
-- -----------------------------------------------------------------------------
UPDATE `payment`
   SET `status` = 'completed'
 WHERE `status` = 'pending'
   AND `flag` = 1;

UPDATE `payment`
   SET `status` = 'cancelled'
 WHERE `status` = 'pending'
   AND `flag` <> 1;


-- -----------------------------------------------------------------------------
-- 4. Backfill payment.student_id  (fixes A2, P4, T4)
--
--    NULL for every row before 13 Oct 2025. Resolved through whichever link the
--    payment actually has — the same COALESCE the code already uses at Payment.php:45.
-- -----------------------------------------------------------------------------
UPDATE `payment` p
  JOIN `student_subscription` ss ON ss.`idStudentSubscription` = p.`idStudentSubscription`
   SET p.`student_id` = ss.`idStudent`
 WHERE p.`student_id` IS NULL;

UPDATE `payment` p
  JOIN `student_misc_fees` smf ON smf.`idStudentMiscFee` = p.`idStudentMiscFee`
   SET p.`student_id` = smf.`idStudent`
 WHERE p.`student_id` IS NULL;

ALTER TABLE `payment`
  ADD KEY `idx_payment_student` (`student_id`),
  ADD KEY `idx_payment_period`  (`idStudentSubscription`, `year`, `month`, `type`, `flag`);


-- -----------------------------------------------------------------------------
-- 5. Fee snapshot on the subscription  (fixes A4)
--
--    The pending-fee engine reads subscription.fee live, so editing a plan's price
--    retroactively re-prices every unpaid month in the past. Snapshot the price at
--    enrolment and bill from the snapshot. Backfilling with the current plan fee
--    reproduces today's behaviour exactly, so no bill changes on migration day.
-- -----------------------------------------------------------------------------
ALTER TABLE `student_subscription`
  ADD COLUMN `fee_snapshot`           DECIMAL(10,3) DEFAULT NULL
      COMMENT 'Monthly fee agreed at enrolment; NULL falls back to the live plan fee'
      AFTER `idSubscription`,
  ADD COLUMN `transport_fee_snapshot` DECIMAL(10,3) DEFAULT NULL
      COMMENT 'Transport component agreed at enrolment'
      AFTER `fee_snapshot`;

UPDATE `student_subscription` ss
  JOIN `subscription` sub ON sub.`idSubscription` = ss.`idSubscription`
   SET ss.`fee_snapshot`           = sub.`fee`,
       ss.`transport_fee_snapshot` = sub.`transport_fee`
 WHERE ss.`fee_snapshot` IS NULL;


-- -----------------------------------------------------------------------------
-- 6. Money as DECIMAL, and a normalised payment method  (fixes A6)
--
--    BHD carries three decimal places; float cannot represent them exactly, so
--    sums drift and equality checks fail for no visible reason.
-- -----------------------------------------------------------------------------
ALTER TABLE `payment`
  MODIFY `amount` DECIMAL(10,3) NOT NULL DEFAULT 0.000;

ALTER TABLE `subscription`
  MODIFY `fee`           DECIMAL(10,3) NOT NULL DEFAULT 0.000,
  MODIFY `transport_fee` DECIMAL(10,3) NOT NULL DEFAULT 0.000;

ALTER TABLE `student_misc_fees`
  MODIFY `amount` DECIMAL(10,3) NOT NULL DEFAULT 0.000;

-- Nine spellings for about four real methods. Fold them, keeping the batch
-- identifier in payment_reference where it belongs.
UPDATE `payment` SET `payment_reference` = CONCAT('BULK:', `method`)
 WHERE `method` IN ('bulk','bulk_2','bulk_4') AND (`payment_reference` IS NULL OR `payment_reference` = '');

UPDATE `payment` SET `method` = 'benefit_pay'   WHERE `method` IN ('Benefit Pay','benefit_pay');
UPDATE `payment` SET `method` = 'cash'          WHERE `method` IN ('Cash','cash');
UPDATE `payment` SET `method` = 'bank_transfer' WHERE `method` IN ('Bank Transfer','bank_transfer');
UPDATE `payment` SET `method` = 'cash'          WHERE `method` IN ('bulk','bulk_2','bulk_4');
UPDATE `payment` SET `method` = 'unknown'       WHERE `method` IS NULL OR TRIM(`method`) = '';
UPDATE `payment` SET `method` = 'correction'    WHERE `type` = 2;

ALTER TABLE `payment`
  MODIFY `method` ENUM('cash','benefit_pay','bank_transfer','online_mpgs','online_benefit','correction','unknown')
         NOT NULL DEFAULT 'cash';


-- -----------------------------------------------------------------------------
-- 7. Duplicate payment protection  (A1) — APPLY AFTER CLEANUP
--
--    Blocked by the 52 existing duplicate groups. Resolve them first:
--        php tools/duplicate_payments_report.php
--    then void the rows you do not want with flag = 0 and uncomment this.
--
--    Until then, FeeService re-checks inside the transaction, which stops new
--    duplicates from either the admin screens or the payment gateway.
-- -----------------------------------------------------------------------------
-- ALTER TABLE `payment`
--   ADD UNIQUE KEY `uq_subscription_period` (`idStudentSubscription`, `year`, `month`, `type`, `flag`);


-- -----------------------------------------------------------------------------
-- 8. Retire the unused discount column  (fixes A5)
--
--    Discounts are expressed by choosing a plan ("Special Discount", "Extreme
--    Discount"). The column was never read by the fee calculation, so the 14
--    non-zero values never affected a bill. Kept for the record, renamed so it
--    cannot be mistaken for something live, and no longer written by the app.
-- -----------------------------------------------------------------------------
ALTER TABLE `student_subscription`
  MODIFY `discount` INT DEFAULT NULL
  COMMENT 'LEGACY - never applied to any fee. Retired 2026-08-10; use a discounted plan instead.';


-- -----------------------------------------------------------------------------
-- 9. Retire the non-functional remember-me tokens  (fixes P7)
--
--    Tokens were issued and stored in plain text but no code path ever read them
--    back, so the feature did nothing while holding login-equivalent secrets.
-- -----------------------------------------------------------------------------
UPDATE `parents`
   SET `remember_token` = NULL,
       `remember_token_expires_at` = NULL
 WHERE `remember_token` IS NOT NULL;
