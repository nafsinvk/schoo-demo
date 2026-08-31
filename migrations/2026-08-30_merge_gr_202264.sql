-- Merge duplicate student record #463 into #87 (both GR 202264, "Salman Faris Manaf").
--
-- Same CPR (130921696) and same parent (#78), created 15 months apart — one child entered
-- twice. #87 is the original and holds all 42 payments and 4 subscriptions; #463 holds
-- nothing at all, which is why this pair merges cleanly while the other two duplicates do
-- not.
--
-- This is a hand-written equivalent of what /admin/data-health does. THE UI IS STILL THE
-- BETTER ROUTE where it is available: it re-runs the safety checks inside the transaction
-- against live data, makes you type the retiring GR back, and records the acting admin.
-- This script exists for the case where you want to do it directly on the database.
--
-- It mirrors App\Services\StudentMergeService::execute() statement for statement, so the
-- two produce an identical end state. Verified against a copy of the 2026-08-30 dump: the
-- resulting student rows, repointed tables and student_merge entry match the service's
-- output exactly.
--
-- The retired record is KEPT, not deleted. Its GR number stays on it so old numbers still
-- resolve, and every foreign key pointing at it stays valid.
--
-- Run inside the transaction as written: if any statement fails, nothing is applied.


START TRANSACTION;


-- ---------------------------------------------------------------------------
-- 0. The guard. Holds one row only if the pair is still exactly what this script
--    expects: two live records, both carrying GR 202264, neither already merged.
--
--    EVERY mutating statement below is gated on this table being non-empty, so a
--    second run - or a run against data that has since changed - touches nothing
--    and adds no second audit row. A bare SELECT cannot abort a SQL script, so the
--    check has to be carried by the statements themselves rather than sit in front
--    of them.
-- ---------------------------------------------------------------------------
CREATE TEMPORARY TABLE _merge_guard (ok TINYINT NOT NULL, PRIMARY KEY (ok));

INSERT INTO _merge_guard (ok)
SELECT 1 FROM DUAL
WHERE (SELECT COUNT(*) FROM student
        WHERE idStudent IN (87, 463)
          AND gRNumber = '202264'
          AND merged_into IS NULL) = 2;

-- 1 = this run will merge. 0 = already merged, or the pair has changed; every
-- statement below then becomes a no-op and the COMMIT applies nothing.
SELECT COUNT(*) AS will_merge FROM _merge_guard;


-- ---------------------------------------------------------------------------
-- 1. Drop rows that would collide on a unique key when repointed.
--    Only two tables key their uniqueness on the student: the same child in the
--    same class in the same year, and the same child marked in the same class on
--    the same day. The target's row is the one to keep.
-- ---------------------------------------------------------------------------
DELETE a FROM student_class a
  JOIN student_class b
    ON b.idStudent = 87
   AND b.idClasses = a.idClasses
   AND b.year      = a.year
 WHERE a.idStudent = 463
   AND EXISTS (SELECT 1 FROM _merge_guard);

DELETE a FROM attendance a
  JOIN attendance b
    ON b.idStudent       = 87
   AND b.idClass         = a.idClass
   AND b.attendance_date = a.attendance_date
 WHERE a.idStudent = 463
   AND EXISTS (SELECT 1 FROM _merge_guard);


-- ---------------------------------------------------------------------------
-- 2. Repoint everything that hangs off the retired record.
--    Money first, then what references it — the same order the service uses.
--    #463 currently has none of these; the statements are here so the script is
--    correct whatever has been added since the dump was taken.
-- ---------------------------------------------------------------------------
UPDATE student_subscription SET idStudent  = 87 WHERE idStudent  = 463
    AND EXISTS (SELECT 1 FROM _merge_guard);
UPDATE student_class        SET idStudent  = 87 WHERE idStudent  = 463
    AND EXISTS (SELECT 1 FROM _merge_guard);
UPDATE payment              SET student_id = 87 WHERE student_id = 463
    AND EXISTS (SELECT 1 FROM _merge_guard);
UPDATE payment_intent       SET student_id = 87 WHERE student_id = 463
    AND EXISTS (SELECT 1 FROM _merge_guard);
UPDATE rs_receipts          SET student_id = 87 WHERE student_id = 463
    AND EXISTS (SELECT 1 FROM _merge_guard);
UPDATE student_misc_fees    SET idStudent  = 87 WHERE idStudent  = 463
    AND EXISTS (SELECT 1 FROM _merge_guard);
UPDATE student_credit       SET idStudent  = 87 WHERE idStudent  = 463
    AND EXISTS (SELECT 1 FROM _merge_guard);
UPDATE attendance           SET idStudent  = 87 WHERE idStudent  = 463
    AND EXISTS (SELECT 1 FROM _merge_guard);
UPDATE class_material       SET idStudent  = 87 WHERE idStudent  = 463
    AND EXISTS (SELECT 1 FROM _merge_guard);
UPDATE termination_request  SET idStudent  = 87 WHERE idStudent  = 463
    AND EXISTS (SELECT 1 FROM _merge_guard);


-- ---------------------------------------------------------------------------
-- 3. Retire #463. Kept, never deleted — the GR number stays so it still resolves.
-- ---------------------------------------------------------------------------
UPDATE student
   SET flag        = 0,
       status      = 0,
       merged_into = 87,
       merged_at   = NOW(),
       update_date = NOW()
 WHERE idStudent = 463
   AND EXISTS (SELECT 1 FROM _merge_guard);


-- ---------------------------------------------------------------------------
-- 4. The audit row. This is what makes the merge traceable afterwards, and the
--    only record of where the repointed rows came from.
--    performed_by is NULL because this was run against the database rather than
--    by a signed-in admin; the note says so.
-- ---------------------------------------------------------------------------
-- SELECT ... FROM _merge_guard rather than VALUES: writes one row on a real merge,
-- and nothing at all on a repeat run.
INSERT INTO student_merge
    (source_id, source_gr, target_id, target_gr, moved, note, performed_by, performed_at)
SELECT 463, '202264', 87, '202264', '[]',   -- '[]' not '{}': matches PHP's json_encode of "nothing moved"
       'GR uniqueness cleanup, run via SQL before adding uq_student_gr_active', NULL, NOW()
  FROM _merge_guard;


DROP TEMPORARY TABLE _merge_guard;

COMMIT;


-- ---------------------------------------------------------------------------
-- 5. Confirm. Expect: #87 live with all the history, #463 retired holding GR
--    202264, and one fewer duplicate blocking the unique index.
-- ---------------------------------------------------------------------------
SELECT s.idStudent, s.gRNumber, s.name, s.flag, s.status, s.merged_into,
       (SELECT COUNT(*) FROM payment              x WHERE x.student_id = s.idStudent) AS payments,
       (SELECT COUNT(*) FROM student_subscription y WHERE y.idStudent  = s.idStudent) AS subscriptions
FROM   student s
WHERE  s.idStudent IN (87, 463);

SELECT * FROM student_merge ORDER BY id DESC LIMIT 1;

-- Duplicates still blocking the unique index (expect 203616 and 203695 only):
SELECT   gRNumber, COUNT(*) AS copies, GROUP_CONCAT(idStudent ORDER BY idStudent) AS ids
FROM     student
WHERE    gRNumber IS NOT NULL AND gRNumber <> '' AND merged_into IS NULL
GROUP BY gRNumber
HAVING   copies > 1;
