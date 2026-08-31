-- Park the two unresolved GR duplicates so the unique index can go on now.
--
-- 203616 (#263 / #425) and 203695 (#508 / #509) are both the same child recorded twice,
-- but neither can be merged yet — one has a subscription conflict and BHD 81 of surplus
-- payments to reconcile, the other a month paid on both records. Those are decisions about
-- real money and they are not being made here.
--
-- This renames the GR on the record that is NOT the primary one:
--
--     #425 -> 203616-DUPLICATE-OF-263
--     #509 -> 203695-DUPLICATE-OF-508
--
-- Nothing else moves. The payments, subscriptions, class rows and attendance stay exactly
-- where they are, on the record they are currently attached to. This is a LABEL change, so
-- that migrations/2026-08-30_gr_number_unique.sql can be applied while the merge decision
-- waits.
--
--
-- WHY THIS IS SAFE TO SEARCH FOR
-- ------------------------------
-- The fee search matches with LIKE '%term%' (Student::searchStudentsByNameOrContact), so
-- searching 203616 still returns BOTH records — the primary one and the parked duplicate,
-- now visibly labelled. Only exact-match lookups (findByGRNumber) resolve solely to the
-- primary, which is the intent.
--
-- gRNumber is varchar(100); the longest new value is 23 characters.
--
-- No other table keeps its own copy of a GR that could drift out of step. student_merge
-- records historical GRs by design, and the only rows there concern #463 and #466 —
-- neither of which is touched here.
--
--
-- WHICH RECORD IS THE PRIMARY, AND WHY
-- ------------------------------------
--   203616  keep #263, park #425
--           #425 is linked to parent #0 (the "All" placeholder — a broken link), its CPR
--           is 170608050 against #263's 1706070850, and #263 carries 17 payments to #425's
--           9. #263 also holds the current 2025-26 enrolment.
--
--   203695  keep #508, park #509
--           #509 was created 1h42m after #508 and holds a single payment of BHD 14.000 on
--           one subscription. #508 holds 22 payments totalling BHD 296.000 across three
--           subscriptions and is still active (latest entry 1 Jul 2026).
--
--           NOTE: #508 has the OLDER first fee entry (9 May 2024 vs 10 Dec 2024). Taken
--           literally, "park the one with the oldest fee entry" points at #508 — the
--           record holding nearly all the history. Confirmed 2026-08-30 that #509 is the
--           one to park. To reverse that decision, swap 509 and 508 in section 2.
--
--
-- THIS DOES NOT RESOLVE ANYTHING
-- ------------------------------
-- Both children still have two records, and the money is still split across them. The
-- reconciliation and merge still have to happen; this only stops that work from blocking
-- the unique index. The DUPLICATE-OF label is deliberately loud so these cannot be
-- mistaken for ordinary records in the meantime.


START TRANSACTION;


-- ---------------------------------------------------------------------------
-- 0. Guard. One row per record that is still in the state this script expects:
--    still carrying the original GR, and not already parked or merged.
--    Every statement below is gated on it, so a second run changes nothing.
-- ---------------------------------------------------------------------------
CREATE TEMPORARY TABLE _park_guard (idStudent INT NOT NULL, PRIMARY KEY (idStudent));

INSERT INTO _park_guard (idStudent)
SELECT idStudent FROM student
 WHERE (idStudent = 425 AND gRNumber = '203616' AND merged_into IS NULL)
    OR (idStudent = 509 AND gRNumber = '203695' AND merged_into IS NULL);

-- 2 = both will be parked. 0 = already done. 1 = only one is in the expected state,
-- which is fine; the other is left alone.
SELECT COUNT(*) AS will_park FROM _park_guard;


-- ---------------------------------------------------------------------------
-- 1. Park #425 under GR 203616.
-- ---------------------------------------------------------------------------
UPDATE student
   SET gRNumber    = '203616-DUPLICATE-OF-263',
       update_date = NOW()
 WHERE idStudent = 425
   AND EXISTS (SELECT 1 FROM _park_guard g WHERE g.idStudent = 425);


-- ---------------------------------------------------------------------------
-- 2. Park #509 under GR 203695.
--    (Swap 509 -> 508 and OF-508 -> OF-509 here to park the other record instead.)
-- ---------------------------------------------------------------------------
UPDATE student
   SET gRNumber    = '203695-DUPLICATE-OF-508',
       update_date = NOW()
 WHERE idStudent = 509
   AND EXISTS (SELECT 1 FROM _park_guard g WHERE g.idStudent = 509);


DROP TEMPORARY TABLE _park_guard;

COMMIT;


-- ---------------------------------------------------------------------------
-- 3. Confirm. The primary keeps its number; the parked record is labelled and
--    keeps every payment and subscription it already had.
-- ---------------------------------------------------------------------------
SELECT s.idStudent,
       s.gRNumber,
       s.name,
       s.idParents,
       (SELECT COUNT(*) FROM payment              x WHERE x.student_id = s.idStudent) AS payments,
       (SELECT COUNT(*) FROM student_subscription y WHERE y.idStudent  = s.idStudent) AS subscriptions
FROM   student s
WHERE  s.idStudent IN (263, 425, 508, 509)
ORDER  BY s.gRNumber, s.idStudent;

-- Nothing should be blocking the unique index any more — expect no rows:
SELECT   gRNumber, COUNT(*) AS copies, GROUP_CONCAT(idStudent ORDER BY idStudent) AS ids
FROM     student
WHERE    gRNumber IS NOT NULL AND gRNumber <> '' AND merged_into IS NULL
GROUP BY gRNumber
HAVING   copies > 1;

-- The parked records, so they stay easy to find later:
SELECT idStudent, gRNumber, name FROM student WHERE gRNumber LIKE '%DUPLICATE-OF-%';


-- ---------------------------------------------------------------------------
-- Rollback
-- ---------------------------------------------------------------------------
-- UPDATE student SET gRNumber = '203616' WHERE idStudent = 425;
-- UPDATE student SET gRNumber = '203695' WHERE idStudent = 509;
--   (drop the unique index first if it has already been added — two records would
--    once again share a number)
