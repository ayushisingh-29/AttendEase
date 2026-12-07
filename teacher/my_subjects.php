<?php
require_once '../includes/auth.php';
require_role('teacher');
$teacherId = (int)$_SESSION['profile_id'];

$sql = "SELECT sub.id, sub.subject_code, sub.subject_name, sub.semester,
          (SELECT COUNT(*) FROM student_subjects ss WHERE ss.subject_id = sub.id) AS students,
          (SELECT COUNT(DISTINCT a.attendance_date) FROM attendance a WHERE a.subject_id = sub.id) AS classes,
          (SELECT COUNT(*) FROM attendance a WHERE a.subject_id = sub.id) AS total,
          (SELECT COUNT(*) FROM attendance a WHERE a.subject_id = sub.id AND a.status = 'present') AS present
        FROM teacher_subjects ts JOIN subjects sub ON sub.id = ts.subject_id
        WHERE ts.teacher_id = ? ORDER BY sub.subject_code";
$stmt = $conn->prepare($sql);
$stmt->bind_param('i', $teacherId);
$stmt->execute();
$rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$pageTitle  = 'My Subjects';
$role       = $_SESSION['role'];
$activePage = 'subjects';
$userName   = $_SESSION['name'];
$userRole   = $_SESSION['role'];
$withLayout = true;

require_once '../includes/header.php';
require_once '../includes/sidebar.php';
require_once '../includes/navbar.php';
show_flash();
?>
<?php if (!$rows): ?>
  <div class="card-box"><div class="empty-state"><i class="fa-solid fa-book-open d-block"></i>
    No subjects are assigned to you yet. Ask the admin to assign subjects.</div></div>
<?php else: ?>
<div class="row g-3">
  <?php foreach ($rows as $r):
      $pct = calc_percentage((int)$r['present'], (int)$r['total']); ?>
    <div class="col-md-6 col-xl-4">
      <div class="card-box h-100">
        <div class="d-flex justify-content-between align-items-start mb-2">
          <div><div class="fw-bold"><?= e($r['subject_code']) ?></div>
               <div class="text-muted small"><?= e($r['subject_name']) ?> · Sem <?= (int)$r['semester'] ?></div></div>
          <div class="stat-icon blue" style="width:42px;height:42px"><i class="fa-solid fa-book-open"></i></div>
        </div>
        <div class="row text-center my-3">
          <div class="col-4"><div class="stat-value" style="font-size:1.3rem"><?= (int)$r['students'] ?></div><div class="stat-label">Students</div></div>
          <div class="col-4"><div class="stat-value" style="font-size:1.3rem"><?= (int)$r['classes'] ?></div><div class="stat-label">Classes</div></div>
          <div class="col-4"><div class="stat-value" style="font-size:1.3rem"><?= (int)$r['total'] === 0 ? '—' : $pct . '%' ?></div><div class="stat-label">Avg</div></div>
        </div>
        <a class="btn btn-primary-grad w-100" href="mark_attendance.php?subject=<?= (int)$r['id'] ?>">
          <i class="fa-solid fa-clipboard-check me-1"></i>Mark Attendance</a>
      </div>
    </div>
  <?php endforeach; ?>
</div>
<?php endif; ?>
<?php require_once '../includes/footer.php'; ?>