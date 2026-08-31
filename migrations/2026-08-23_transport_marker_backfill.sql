-- Bring student.transport into line with what the family is actually paying for.
--
-- Two places record transport and they had drifted apart:
--
--   * subscription.has_transport — set on the plan itself ("Fee With Transport …" = 1,
--     "Fee Without Transportation" = 0). This is what the family is billed for, and it
--     already drives the fee calculation, so it is the reliable one.
--   * student.transport — a flag on the student, used for reporting. Nothing kept it in
--     step with the plan, so at the time of writing 108 students were on a transport
--     plan while flagged 0, and 50 were flagged 1 while on a plan without transport.
--
-- This sets the marker from the student's LATEST active subscription. Latest, not "any",
-- because a family that stopped using the bus keeps the old transport subscription in
-- their history and should not be marked as a current user of it.
--
-- Students with no active subscription are left exactly as they are: there is no current
-- plan to read an answer from, and guessing would overwrite whatever the office knows.
--
-- The marker stays editable afterwards — the student edit screen has a transport toggle
-- — so a genuine exception (a family that pays for transport but is dropped off by hand,
-- or the reverse) can be set and will not be reverted by anything here.
--
-- Re-runnable, and a no-op once the two agree.
--
-- BEFORE RUNNING, see what it will change:
--
--   SELECT s.transport AS now_marked, l.has_transport AS plan_says, COUNT(*) AS students
--     FROM student s
--     JOIN (SELECT ss.idStudent, sub.has_transport,
--                  ROW_NUMBER() OVER (PARTITION BY ss.idStudent
--                                     ORDER BY ss.commencingDate DESC,
--                                              ss.idStudentSubscription DESC) AS rn
--             FROM student_subscription ss
--             JOIN subscription sub ON sub.idSubscription = ss.idSubscription
--            WHERE ss.flag = 1) l
--       ON l.idStudent = s.idStudent AND l.rn = 1
--    WHERE l.has_transport <> COALESCE(s.transport, 0)
--    GROUP BY now_marked, plan_says;

UPDATE student s
  JOIN (
        SELECT idStudent, has_transport
          FROM (
                SELECT ss.idStudent,
                       sub.has_transport,
                       ROW_NUMBER() OVER (
                           PARTITION BY ss.idStudent
                           ORDER BY ss.commencingDate DESC, ss.idStudentSubscription DESC
                       ) AS rn
                  FROM student_subscription ss
                  JOIN subscription sub ON sub.idSubscription = ss.idSubscription
                 WHERE ss.flag = 1
               ) ranked
         WHERE rn = 1
       ) latest ON latest.idStudent = s.idStudent
   SET s.transport = latest.has_transport
 WHERE COALESCE(s.transport, 0) <> latest.has_transport;

-- Afterwards this must return no rows:
--
--   SELECT COUNT(*) FROM student s
--     JOIN (SELECT ss.idStudent, sub.has_transport,
--                  ROW_NUMBER() OVER (PARTITION BY ss.idStudent
--                                     ORDER BY ss.commencingDate DESC,
--                                              ss.idStudentSubscription DESC) AS rn
--             FROM student_subscription ss
--             JOIN subscription sub ON sub.idSubscription = ss.idSubscription
--            WHERE ss.flag = 1) l
--       ON l.idStudent = s.idStudent AND l.rn = 1
--    WHERE COALESCE(s.transport,0) <> l.has_transport;
