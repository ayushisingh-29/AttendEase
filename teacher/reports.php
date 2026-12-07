<?php
require_once '../includes/auth.php';
require_role('teacher');
require_once '../includes/reports_core.php';
$teacherId = (int)$_SESSION['profile_id'];
$today     = date('Y-m-d');

// Only this teacher's subjects, and students enrolled in them
$stmt = $conn->prepare('SELECT sub.id, sub.subject_code, sub.subject_name FROM teacher_subjects ts
                        JOIN subjects sub ON sub.id = ts.subject_id WHERE ts.teacher_id = ? ORDER BY sub.subject_code');
$stmt->bind_param('i', $teacherId);
$stmt->execute();
$subjectsList = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$stmt = $conn->prepare('SELECT DISTINCT s.id, s.roll_no, u.name FROM student_subjects ss
                        JOIN teacher_subjects ts ON ts.subject_id = ss.subject_id AND ts.teacher_id = ?
                        JOIN students s ON s.id = ss.student_id JOIN users u ON u.id = s.user_id ORDER BY u.name');
$stmt->bind_param('i', $teacherId);
$stmt->execute();
$studentsList = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$f      = report_filters($_GET, array_map('intval', array_column($subjectsList, 'id')), array_map('intval', array_column($studentsList, 'id')));
$report = report_data($conn, $f, $teacherId);   // limited to this teacher's subjects

if (($_GET['export'] ?? '') === 'csv' && $report['ready'] && $report['rows']) send_csv($report);

$pageTitle  = 'Reports';
$role       = $_SESSION['role'];
$activePage = 'reports';
$userName   = $_SESSION['name'];
$userRole   = $_SESSION['role'];
$withLayout = true;

require_once '../includes/header.php';
require_once '../includes/sidebar.php';
require_once '../includes/navbar.php';
require __DIR__ . '/../includes/report_view.php';
require_once '../includes/footer.php';