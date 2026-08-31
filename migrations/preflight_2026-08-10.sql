-- =============================================================================
--  Pre-flight check — run BEFORE the 2026-08-10 migrations
--
--      mysql -u USER -p DBNAME < migrations/preflight_2026-08-10.sql
--
--  Nothing here writes. Read every result before proceeding.
-- =============================================================================

SELECT '--- 1. Which migration steps are already applied? ---' AS check_name;

SELECT
  MAX(TABLE_NAME = 'auth_throttle')      AS has_auth_throttle,
  MAX(TABLE_NAME = 'payment_intent')     AS has_payment_intent,
  MAX(TABLE_NAME = 'cash_day_closure')   AS has_cash_day_closure
FROM information_schema.TABLES
WHERE TABLE_SCHEMA = DATABASE();

SELECT
  MAX(COLUMN_NAME = 'fee_snapshot') AS student_subscription_has_fee_snapshot
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'student_subscription';

SELECT INDEX_NAME
FROM information_schema.STATISTICS
WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payment'
  AND INDEX_NAME IN ('idx_payment_student', 'idx_payment_period', 'idx_payment_method_created')
GROUP BY INDEX_NAME;


SELECT '--- 2. Money total BEFORE the float -> DECIMAL conversion ---' AS check_name;
-- Write these three numbers down. Re-run the same query after the migration.
-- They must match to the fils. A float total can differ in the last decimal;
-- anything larger than a rounding difference means stop and restore.
SELECT
  COUNT(*)                         AS payment_rows,
  ROUND(SUM(amount), 3)            AS payment_total,
  ROUND(SUM(amount * (flag = 1)),3) AS payment_total_live
FROM payment;

SELECT ROUND(SUM(fee), 3) AS subscription_fee_total,
       ROUND(SUM(transport_fee), 3) AS subscription_transport_total
FROM subscription;

SELECT ROUND(SUM(amount), 3) AS misc_fee_total FROM student_misc_fees;


SELECT '--- 3. Any payment.method value the new ENUM would not accept? ---' AS check_name;
-- The migration folds the known spellings. Anything listed here is a spelling
-- nobody anticipated: add a fold rule for it before running section 6, or the
-- ALTER will blank it.
SELECT method, COUNT(*) AS rows_affected
FROM payment
WHERE method NOT IN (
        'cash','benefit_pay','bank_transfer','online_mpgs','online_benefit','correction','unknown',
        'Cash','Benefit Pay','Bank Transfer','bulk','bulk_2','bulk_4')
  AND method IS NOT NULL AND TRIM(method) <> ''
GROUP BY method;


SELECT '--- 4. Payments that cannot be resolved to a student ---' AS check_name;
-- Section 4 backfills payment.student_id. Rows listed here have no link at all
-- and will stay NULL; they are invisible to the student-facing screens.
SELECT COUNT(*) AS unresolvable_payments
FROM payment p
LEFT JOIN student_subscription ss ON p.idStudentSubscription = ss.idStudentSubscription
LEFT JOIN student_misc_fees smf   ON p.idStudentMiscFee = smf.idStudentMiscFee
WHERE p.student_id IS NULL AND ss.idStudent IS NULL AND smf.idStudent IS NULL;


SELECT '--- 5. Duplicate payment groups (section 7 stays commented until 0) ---' AS check_name;
SELECT COUNT(*) AS duplicate_groups FROM (
    SELECT idStudentSubscription, year, month, type
    FROM payment
    WHERE flag = 1 AND idStudentSubscription IS NOT NULL AND month IS NOT NULL
    GROUP BY idStudentSubscription, year, month, type
    HAVING COUNT(*) > 1
) d;


SELECT '--- 6. Cash recorded today (the day the lock will govern) ---' AS check_name;
SELECT COUNT(*) AS cash_today, COALESCE(SUM(amount), 0) AS cash_today_total
FROM payment
WHERE method IN ('cash', 'Cash') AND DATE(creation_date) = CURDATE();
