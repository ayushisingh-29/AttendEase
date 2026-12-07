<?php
require_once '../includes/auth.php';
require_role('admin');
require_once '../includes/reports_core.php';
$today = date('Y-m-d');

$subjectsList = $conn->query('SELECT id, subject_code, subject_name FROM subjects ORDER BY subject_code')->fetch_all(MYSQLI_ASSOC);
$studentsList = $conn->query('SELECT s.id, s.roll_no, u.name FROM students s JOIN users u ON u.id = s.user_id ORDER BY u.name')->fetch_all(MYSQLI_ASSOC);

$f      = report_filters($_GET, array_map('intval', array_column($subjectsList, 'id')), array_map('intval', array_column($studentsList, 'id')));
$report = report_data($conn, $f, 0);   // 0 = admin: all subjects

// CSV download must happen BEFORE any page output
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