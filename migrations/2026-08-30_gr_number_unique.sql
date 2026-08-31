-- Make a student's GR number unique — among students who are actually on the register.
--
-- The GR number is a student's admission identity: it appears on receipts, in the fee
-- search, in bank reconciliation matching and on every parent-facing document. Nothing in
-- the schema stopped two students holding the same one, and three pairs did.
--
--
-- WHY THIS IS NOT A PLAIN UNIQUE INDEX
-- ------------------------------------
-- A plain `UNIQUE (gRNumber)` cannot work here, and would fail even after every duplicate
-- has been merged. StudentMergeService retires the losing record rather than deleting it,
-- and deliberately LEAVES ITS GR NUMBER IN PLACE:
--
--     "Retire the source. Kept, not deleted: the old GR must keep resolving and
--      every foreign key pointing at this row must stay valid."
--
-- That is the right behaviour — a parent quoting an old GR number still finds the child,
-- and the payment history stays reachable. But it means merged pairs share a GR forever
-- by design.
--
-- So the constraint is applied to a generated column that is NULL for any record that has
-- been merged away. MySQL and MariaDB both allow unlimited NULLs in a unique index, so
-- retired records are exempt while every student still on the register is constrained.
-- The blank GR (idStudent 471) and the NULL one (the idStudent 0 placeholder) are exempt
-- for the same reason, via the NULLIF.
--
-- Nothing in the application reads gr_active. It exists only to carry the index.
--
--
-- APPLIED TO PRODUCTION 2026-08-30. Steps 1 and 2 returned no rows, step 3 succeeded,
-- and step 4 confirmed Non_unique = 0 with cardinality 699.
--
--
-- HOW THE THREE DUPLICATES WERE CLEARED
-- -------------------------------------
-- Three pairs blocked this, each the same child entered twice rather than a numbering
-- mistake. They were dealt with in two different ways, and only one of them is resolved:
--
--   202264  #87 / #463   Salman Faris Manaf
--           MERGED. #463 held no payments or subscriptions at all, so it merged cleanly.
--           See migrations/2026-08-30_merge_gr_202264.sql. #463 is retired, keeps its GR,
--           and is exempt from the index via merged_into.
--
--   203616  #263 / #425  Ziaan Sayyid
--   203695  #508 / #509  Muhammad Aydin shafnas
--           NOT MERGED — PARKED. Both were refused by StudentMergeService's own safety
--           checks: #425 has a subscription covering the same months as #263 on a
--           different plan, and #509 has a month paid on both records. Those are financial
--           decisions, so the duplicates were renamed instead:
--
--               #425 -> 203616-DUPLICATE-OF-263
--               #509 -> 203695-DUPLICATE-OF-508
--
--           See migrations/2026-08-30_gr_mark_duplicates.sql. Nothing moved; the payments
--           and subscriptions are still split across two records for each child.
--
--
-- STILL OUTSTANDING
-- -----------------
-- The index does not mean the data is clean. Two children still have two records each,
-- with money on both, and separately #263 carries about BHD 81 of surplus payments
-- (Apr/May/Jun/Sep/Oct 2024 recorded two or three times) that is unrelated to the
-- duplicate record. /admin/data-health/duplicate-payments lists them.
--
-- To find the parked records later:
--     SELECT idStudent, gRNumber, name FROM student WHERE gRNumber LIKE '%DUPLICATE-OF-%';
--
-- Once a pair is genuinely reconciled and merged, the parked GR can be restored to its
-- original value first — the merge then exempts it via merged_into, the same way #463 is.


-- ---------------------------------------------------------------------------
-- 1. What is currently in the way. Run first; step 3 is ready when this returns
--    no rows. Only students still on the register are counted.
-- ---------------------------------------------------------------------------
SELECT   s.gRNumber,
         COUNT(*)                                   AS copies,
         GROUP_CONCAT(s.idStudent ORDER BY s.idStudent)              AS student_ids,
         GROUP_CONCAT(s.name ORDER BY s.idStudent SEPARATOR ' | ')   AS names
FROM     student s
WHERE    s.gRNumber IS NOT NULL
  AND    s.gRNumber <> ''
  AND    s.merged_into IS NULL
GROUP BY s.gRNumber
HAVING   copies > 1
ORDER BY copies DESC, s.gRNumber;


-- ---------------------------------------------------------------------------
-- 2. The evidence behind each pair, so the merge is decided on facts.
--    Matching CPR and parent means one child recorded twice.
-- ---------------------------------------------------------------------------
SELECT   s.idStudent,
         s.gRNumber,
         s.name,
         s.cpr,
         s.idParents,
         p.name                                     AS parent_name,
         s.creation_date,
         s.merged_into,
         (SELECT COUNT(*) FROM payment              x WHERE x.student_id = s.idStudent) AS payments,
         (SELECT COUNT(*) FROM student_subscription y WHERE y.idStudent  = s.idStudent) AS subscriptions
FROM     student s
LEFT JOIN parents p ON p.idParents = s.idParents
WHERE    s.gRNumber IN (
             SELECT gRNumber FROM (
                 SELECT gRNumber
                 FROM   student
                 WHERE  gRNumber IS NOT NULL AND gRNumber <> '' AND merged_into IS NULL
                 GROUP  BY gRNumber
                 HAVING COUNT(*) > 1
             ) dup
         )
ORDER BY s.gRNumber, s.idStudent;


-- ---------------------------------------------------------------------------
-- 3. The constraint. Run ONLY once step 1 returns no rows.
--
--    Tested on MySQL 8.4; production is MariaDB 11.8.8. Both support STORED
--    generated columns and indexes on them. To confirm on the live server
--    before committing, this should return a row:
--
--        SELECT VERSION();
--
--    and this should succeed and then be dropped again:
--
--        CREATE TABLE _gc_probe (
--            a VARCHAR(10) NULL,
--            b INT NULL,
--            c VARCHAR(10) GENERATED ALWAYS AS (IF(b IS NULL, NULLIF(a,''), NULL)) STORED,
--            UNIQUE KEY (c)
--        );
--        DROP TABLE _gc_probe;
-- ---------------------------------------------------------------------------
ALTER TABLE student
    ADD COLUMN gr_active VARCHAR(100)
        GENERATED ALWAYS AS (IF(merged_into IS NULL, NULLIF(gRNumber, ''), NULL)) STORED
        COMMENT 'Index carrier only: the GR of a student still on the register, NULL once merged away. Never read by the application.',
    ADD UNIQUE KEY uq_student_gr_active (gr_active);


-- ---------------------------------------------------------------------------
-- 4. Confirm. Expect one row, Non_unique = 0.
-- ---------------------------------------------------------------------------
SHOW INDEX FROM student WHERE Key_name = 'uq_student_gr_active';

-- And that retired records kept their numbers:
SELECT idStudent, gRNumber, gr_active, merged_into
FROM   student
WHERE  merged_into IS NOT NULL
ORDER  BY gRNumber;


-- ---------------------------------------------------------------------------
-- Rollback
-- ---------------------------------------------------------------------------
-- ALTER TABLE student DROP INDEX uq_student_gr_active, DROP COLUMN gr_active;
