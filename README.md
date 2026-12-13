# AttendEase – Smart Student Attendance & Analytics Management System

A web-based attendance management system for colleges, built as a BTech academic project. It records attendance, calculates percentages automatically, flags students below 75% and generates reports.

![Admin Dashboard](docs/Screenshots/02-admin-dashboard.png)

## Features

- **Three roles:** Admin, Teacher and Student, each with role-based access
- **Admin:** manage students, teachers and subjects; assign subjects; view all attendance; analytics; reports
- **Teacher:** mark and edit attendance by subject and date; history; low-attendance list; reports
- **Student:** personal dashboard, subject-wise percentages, history, 75% warning
- **Low-attendance alerts:** highlights students below 75% and shows the classes needed to reach it
- **Analytics dashboard:** four Chart.js charts built from real database data
- **Reports:** daily, monthly, student-wise and subject-wise, with CSV export and print
- **Responsive design** that works offline (libraries are stored locally)

## Tech stack

HTML5, CSS3, JavaScript, Bootstrap 5, Font Awesome, Chart.js, PHP 8, MySQL, XAMPP

## Screenshots

| Login | Admin Dashboard |
|---|---|
| ![Login](docs/Screenshots/01-login.png) | ![Admin](docs/Screenshots/02-admin-dashboard.png) |

| Students | Assign Subjects |
|---|---|
| ![Students](docs/Screenshots/03-students.png) | ![Assign](docs/Screenshots/04-assign-subjects.png) |

| Mark Attendance | Low Attendance |
|---|---|
| ![Mark](docs/Screenshots/05-mark-attendance.png) | ![Low](docs/Screenshots/06-low-attendance.png) |

| Reports | Student Dashboard |
|---|---|
| ![Reports](docs/Screenshots/07-reports.png) | ![Student](docs/Screenshots/08-student-dashboard.png) |

**Mobile view**

![Mobile](docs/Screenshots/09-mobile-view.png)

## How to run locally

1. Install [XAMPP](https://www.apachefriends.org/) (PHP 8+) and start **Apache** and **MySQL**.
2. Copy this project folder to `C:\xampp\htdocs\attendease`.
3. Open `http://localhost/phpmyadmin` → **Import** → choose `database/attendease_db_final.sql` → **Import**.
4. Open `http://localhost/attendease/`.

If your folder name is different, change `BASE_URL` in `config/config.php`.

## Demo accounts

All demo accounts use the password `password`.

| Role | Email |
|---|---|
| Admin | admin@attendease.com |
| Teacher | rajesh@attendease.com |
| Student | aarav@attendease.com |
| Student (low attendance) | kabir@attendease.com |

## Database

Database name: `attendease_db`. Tables: `users`, `students`, `teachers`, `subjects`, `teacher_subjects`, `student_subjects`, `attendance`. A unique key on `(student_id, subject_id, attendance_date)` prevents duplicate attendance.

## Security practices used

Password hashing, prepared statements, output escaping, CSRF tokens, session management and role-based access control.

**Note:** this is an academic project, not production-ready. It has no login-attempt limiting, no HTTPS and no email or SMS alerts.

## Documentation

Full project report: [AttendEase_Project_Report.pdf](docs/AttendEase_Project_Report.pdf)

## Author

**AYUSHI SINGH** · BBDNIIT · BTech Computer Science
