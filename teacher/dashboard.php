<?php
require_once '../includes/auth.php';
require_role('teacher');
$teacherId = (int)$_SESSION['profile_id'];
$today     = date('Y-m-d');

$stmt = $conn->prepare("SELECT sub.id, sub.subject_code, sub.subject_name,
      (SELECT COUNT(*) FROM student_subjects ss WHERE ss.subject_id = sub.id) AS students
    FROM teacher_subjects ts JOIN subjects sub ON sub.id = ts.subject_id
    WHERE ts.teacher_id = ? ORDER BY sub.subject_code");
$stmt->bind_param('i', $teacherId);
$stmt->execute();
$mySubjects = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$studentCount = (int)db_value($conn, 'SELECT COUNT(DISTINCT ss.student_id) FROM student_subjects ss
    JOIN teacher_subjects ts ON ts.subject_id = ss.subject_id AND ts.teacher_id = ?', 'i', [$teacherId]);
$markedToday  = (int)db_value($conn, 'SELECT COUNT(DISTINCT a.subject_id) FROM attendance a
    JOIN teacher_subjects ts ON ts.subject_id = a.subject_id AND ts.teacher_id = ?
    WHERE a.attendance_date = ?', 'is', [$teacherId, $today]);
$low = low_attendance_students($conn, $teacherId);

$stats = [
  ['Assigned Subjects',       'fa-book-open',            'blue',   count($mySubjects)],
  ['Students in My Subjects', 'fa-user-graduate',        'purple', $studentCount],
  ['Subjects Marked Today',   'fa-clipboard-check',      'green',  $markedToday . ' / ' . count($mySubjects)],
  ['Low Attendance Students', 'fa-triangle-exclamation', 'amber',  count($low)],
];

$pageTitle  = 'Dashboard';
$role       = $_SESSION['role'];
$activePage = 'dashboard';
$userName   = $_SESSION['name'];
$userRole   = $_SESSION['role'];
$withLayout = true;

require_once '../includes/header.php';
require_once '../includes/sidebar.php';
require_once '../includes/navbar.php';
show_flash();
?>
<div class="welcome-banner">
  <h2>Welcome, <?= e($userName) ?> 👋</h2>
  <p><?= date('l, d F Y') ?> · Ready to mark today's attendance?</p>
</div>

<div class="d-flex flex-wrap gap-2 mb-4">
  <a href="mark_attendance.php" class="quick-btn"><i class="fa-solid fa-clipboard-check"></i>Mark Attendance</a>
  <a href="history.php"         class="quick-btn"><i class="fa-solid fa-clock-rotate-left"></i>View History</a>
  <a href="my_subjects.php"     class="quick-btn"><i class="fa-solid fa-book-open"></i>My Subjects</a>
</div>

<div class="row g-3 mb-4">
  <?php foreach ($stats as [$label, $icon, $color, $value]): ?>
    <div class="col-sm-6 col-xl-3">
      <div class="card-box stat-card">
        <div class="stat-icon <?= $color ?>"><i class="fa-solid <?= $icon ?>"></i></div>
        <div><div class="stat-value"><?= e($value) ?></div><div class="stat-label"><?= e($label) ?></div></div>
      </div>
    </div>
  <?php endforeach; ?>
</div>

<div class="row g-3">
  <div class="col-lg-6">
    <div class="card-box">
      <h5>My Subjects</h5>
      <?php if (!$mySubjects): ?>
        <div class="empty-state"><i class="fa-solid fa-book-open d-block"></i>No subjects are assigned to you yet.</div>
      <?php else: foreach ($mySubjects as $s): ?>
        <div class="d-flex justify-content-between align-items-center py-2 border-bottom">
          <div><strong><?= e($s['subject_code']) ?></strong>
            <div class="text-muted small"><?= e($s['subject_name']) ?> · <?= (int)$s['students'] ?> students</div></div>
          <a class="quick-btn" href="mark_attendance.php?subject=<?= (int)$s['id'] ?>">Mark</a>
        </div>
      <?php endforeach; endif; ?>
    </div>
  </div>
  <div class="col-lg-6">
    <div class="card-box">
      <h5>Low Attendance in My Subjects</h5>
      <?php if (!$low): ?>
        <div class="empty-state"><i class="fa-solid fa-circle-check d-block"></i>No student in your subjects is below <?= LOW_ATTENDANCE_THRESHOLD ?>%.</div>
      <?php else: foreach (array_slice($low, 0, 6) as $r):
          $p = (int)$r['present']; $t = (int)$r['total']; ?>
        <div class="d-flex justify-content-between align-items-center py-2 border-bottom">
          <div><strong><?= e($r['name']) ?></strong><div class="text-muted small"><?= e($r['roll_no']) ?> · needs <?= classes_needed($p, $t) ?> more class(es)</div></div>
          <span class="badge-status badge-low"><?= calc_percentage($p, $t) ?>%</span>
        </div>
      <?php endforeach; endif; ?>
    </div>
  </div>
</div>
<?php require_once '../includes/footer.php'; ?>