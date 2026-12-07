-- AttendEase database (works with XAMPP MariaDB/MySQL)
CREATE DATABASE IF NOT EXISTS attendease_db
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE attendease_db;

-- Drop old tables (safe re-import)
SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS attendance, student_subjects, teacher_subjects,
                     students, teachers, subjects, users;
SET FOREIGN_KEY_CHECKS = 1;

-- 1. USERS
CREATE TABLE users (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  email VARCHAR(100) NOT NULL UNIQUE,
  password VARCHAR(255) NOT NULL,
  role ENUM('admin','teacher','student') NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- 2. STUDENTS
CREATE TABLE students (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL UNIQUE,
  roll_no VARCHAR(20) NOT NULL UNIQUE,
  course VARCHAR(50) NOT NULL,
  semester TINYINT NOT NULL,
  phone VARCHAR(15),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- 3. TEACHERS
CREATE TABLE teachers (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL UNIQUE,
  department VARCHAR(80) NOT NULL,
  phone VARCHAR(15),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- 4. SUBJECTS
CREATE TABLE subjects (
  id INT AUTO_INCREMENT PRIMARY KEY,
  subject_code VARCHAR(20) NOT NULL UNIQUE,
  subject_name VARCHAR(100) NOT NULL,
  semester TINYINT NOT NULL
) ENGINE=InnoDB;

-- 5. TEACHER_SUBJECTS
CREATE TABLE teacher_subjects (
  id INT AUTO_INCREMENT PRIMARY KEY,
  teacher_id INT NOT NULL,
  subject_id INT NOT NULL,
  UNIQUE KEY uq_teacher_subject (teacher_id, subject_id),
  FOREIGN KEY (teacher_id) REFERENCES teachers(id) ON DELETE CASCADE,
  FOREIGN KEY (subject_id) REFERENCES subjects(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- 6. STUDENT_SUBJECTS
CREATE TABLE student_subjects (
  id INT AUTO_INCREMENT PRIMARY KEY,
  student_id INT NOT NULL,
  subject_id INT NOT NULL,
  UNIQUE KEY uq_student_subject (student_id, subject_id),
  FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE,
  FOREIGN KEY (subject_id) REFERENCES subjects(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- 7. ATTENDANCE
CREATE TABLE attendance (
  id INT AUTO_INCREMENT PRIMARY KEY,
  student_id INT NOT NULL,
  subject_id INT NOT NULL,
  attendance_date DATE NOT NULL,
  status ENUM('present','absent') NOT NULL,
  marked_by INT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_attendance (student_id, subject_id, attendance_date),
  FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE,
  FOREIGN KEY (subject_id) REFERENCES subjects(id) ON DELETE CASCADE,
  FOREIGN KEY (marked_by) REFERENCES teachers(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- =====================  SAMPLE DATA  =====================
-- Every sample account has the password:  password
-- (hash below is the bcrypt hash that password_hash() produces for it)

INSERT INTO users (id, name, email, password, role) VALUES
(1,  'Admin User',     'admin@attendease.com',   '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'admin'),
(2,  'Dr. Rajesh Verma','rajesh@attendease.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'teacher'),
(3,  'Prof. Meena Gupta','meena@attendease.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'teacher'),
(4,  'Prof. Anil Sharma','anil@attendease.com',  '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'teacher'),
(5,  'Aarav Singh',    'aarav@attendease.com',   '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'student'),
(6,  'Priya Mishra',   'priya@attendease.com',   '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'student'),
(7,  'Rohan Yadav',    'rohan@attendease.com',   '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'student'),
(8,  'Sneha Tiwari',   'sneha@attendease.com',   '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'student'),
(9,  'Vikram Patel',   'vikram@attendease.com',  '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'student'),
(10, 'Ananya Dubey',   'ananya@attendease.com',  '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'student'),
(11, 'Kabir Khan',     'kabir@attendease.com',   '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'student'),
(12, 'Neha Pandey',    'neha@attendease.com',    '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'student');

INSERT INTO teachers (id, user_id, department, phone) VALUES
(1, 2, 'Computer Science', '9876500001'),
(2, 3, 'Computer Science', '9876500002'),
(3, 4, 'Information Technology', '9876500003');

INSERT INTO students (id, user_id, roll_no, course, semester, phone) VALUES
(1, 5,  'CS2201', 'BTech CSE', 5, '9811100001'),
(2, 6,  'CS2202', 'BTech CSE', 5, '9811100002'),
(3, 7,  'CS2203', 'BTech CSE', 5, '9811100003'),
(4, 8,  'CS2204', 'BTech CSE', 5, '9811100004'),
(5, 9,  'CS2205', 'BTech CSE', 5, '9811100005'),
(6, 10, 'CS2206', 'BTech CSE', 5, '9811100006'),
(7, 11, 'CS2207', 'BTech CSE', 5, '9811100007'),
(8, 12, 'CS2208', 'BTech CSE', 5, '9811100008');

INSERT INTO subjects (id, subject_code, subject_name, semester) VALUES
(1, 'CS501', 'Database Management Systems', 5),
(2, 'CS502', 'Operating Systems', 5),
(3, 'CS503', 'Computer Networks', 5),
(4, 'CS504', 'Web Technologies', 5),
(5, 'CS505', 'Software Engineering', 5);

INSERT INTO teacher_subjects (teacher_id, subject_id) VALUES
(1, 1), (1, 4),
(2, 2), (2, 3),
(3, 5);

-- Enroll every student in every subject (8 x 5 = 40 rows)
INSERT INTO student_subjects (student_id, subject_id)
SELECT s.id, sub.id FROM students s CROSS JOIN subjects sub;

-- Demo attendance: last 14 days, all students, all subjects (560 rows).
-- Students 6, 7, 8 are made to have low attendance on purpose.
INSERT INTO attendance (student_id, subject_id, attendance_date, status, marked_by)
SELECT ss.student_id, ss.subject_id, d.dt,
       CASE WHEN MOD(ss.student_id * 3 + ss.subject_id + d.n, 10) >=
            CASE ss.student_id WHEN 6 THEN 4 WHEN 7 THEN 5 WHEN 8 THEN 3
                               WHEN 5 THEN 2 ELSE 1 END
            THEN 'present' ELSE 'absent' END,
       ts.teacher_id
FROM student_subjects ss
JOIN teacher_subjects ts ON ts.subject_id = ss.subject_id
CROSS JOIN (
  SELECT 0 n, CURDATE() dt UNION ALL
  SELECT 1, CURDATE() - INTERVAL 1 DAY UNION ALL
  SELECT 2, CURDATE() - INTERVAL 2 DAY UNION ALL
  SELECT 3, CURDATE() - INTERVAL 3 DAY UNION ALL
  SELECT 4, CURDATE() - INTERVAL 4 DAY UNION ALL
  SELECT 5, CURDATE() - INTERVAL 5 DAY UNION ALL
  SELECT 6, CURDATE() - INTERVAL 6 DAY UNION ALL
  SELECT 7, CURDATE() - INTERVAL 7 DAY UNION ALL
  SELECT 8, CURDATE() - INTERVAL 8 DAY UNION ALL
  SELECT 9, CURDATE() - INTERVAL 9 DAY UNION ALL
  SELECT 10, CURDATE() - INTERVAL 10 DAY UNION ALL
  SELECT 11, CURDATE() - INTERVAL 11 DAY UNION ALL
  SELECT 12, CURDATE() - INTERVAL 12 DAY UNION ALL
  SELECT 13, CURDATE() - INTERVAL 13 DAY
) d;