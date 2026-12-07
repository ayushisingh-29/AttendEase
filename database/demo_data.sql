USE attendease_db;

-- Start clean: remove old attendance only
DELETE FROM attendance;

-- 60 days of data. Each subject meets 3 weekdays a week (Mon-Fri pattern shifted per subject).
-- The student's rate comes from student_id MOD 8, so it works for any student IDs.
INSERT IGNORE INTO attendance (student_id, subject_id, attendance_date, status, marked_by)
SELECT ss.student_id, ss.subject_id, d.dt,
       CASE WHEN (CRC32(CONCAT(ss.student_id, '-', ss.subject_id, '-', d.dt)) MOD 100) <
            CASE MOD(ss.student_id, 8)
              WHEN 1 THEN 93   -- very regular
              WHEN 2 THEN 88
              WHEN 3 THEN 91
              WHEN 4 THEN 86
              WHEN 5 THEN 79   -- borderline, just above 75%
              WHEN 6 THEN 64   -- low
              WHEN 7 THEN 58   -- low
              ELSE 71          -- slightly low
            END
            THEN 'present' ELSE 'absent' END,
       ts.teacher_id
FROM student_subjects ss
JOIN teacher_subjects ts ON ts.subject_id = ss.subject_id
CROSS JOIN (
  SELECT CURDATE() - INTERVAL (a.n + 10 * b.n) DAY AS dt
  FROM (SELECT 0 n UNION ALL SELECT 1 UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL SELECT 4
        UNION ALL SELECT 5 UNION ALL SELECT 6 UNION ALL SELECT 7 UNION ALL SELECT 8 UNION ALL SELECT 9) a
  CROSS JOIN (SELECT 0 n UNION ALL SELECT 1 UNION ALL SELECT 2 UNION ALL SELECT 3
              UNION ALL SELECT 4 UNION ALL SELECT 5) b
) d
WHERE DAYOFWEEK(d.dt) BETWEEN 2 AND 6                 -- Monday to Friday only
  AND MOD(DAYOFWEEK(d.dt) + ss.subject_id, 5) < 3;    -- 3 class days per week per subject

SELECT COUNT(*) AS attendance_rows, MIN(attendance_date) AS first_day, MAX(attendance_date) AS last_day FROM attendance;