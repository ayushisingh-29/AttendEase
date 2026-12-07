<?php
require_once '../includes/auth.php';
require_role('admin');

$all     = low_attendance_students($conn);   // overall, lowest first
$subRows = low_subject_rows($conn);

// student_id => list of weak subjects
$weak = [];
foreach ($subRows as $r) {
    $weak[$r['student_id']][] = $r['subject_code'] . ' (' . calc_percentage((int)$r['present'], (int)$r['total']) . '%)';
}

$totalStudents = (int)db_value($conn, 'SELECT COUNT(*) FROM students');
$lowest = $all ? calc_percentage((int)$all[0]['present'], (int)$all[0]['total']) . '%' : '—';

// search + pagination (done in PHP because the list is small)
$search = trim($_GET['q'] ?? '');
$list = array_values(array_filter($all, function ($r) use ($search) {
    return $search === '' || stripos($r['name'], $search) !== false || stripos($r['roll_no'], $search) !== false;
}));
$perPage   = 10;
$totalRows = count($list);
$pages     = max(1, (int)ceil($totalRows / $perPage));
$page      = min(max(1, (int)($_GET['page'] ?? 1)), $pages);
$rows      = array_slice($list, ($page - 1) * $perPage, $perPage);

$pageTitle  = 'Low Attendance';
$role       = $_SESSION['role'];
$activePage = 'low';
$userName   = $_SESSION['name'];
$userRole   = $_SESSION['role'];
$withLayout = true;

require_once '../includes/header.php';
require_once '../includes/sidebar.php';
require_once '../includes/navbar.php';
?>
<div class="row g-3 mb-3">
  <div class="col-md-4"><div class="card-box stat-card">
    <div class="stat-icon amber"><i class="fa-solid fa-triangle-exclamation"></i></div>
    <div><div class="stat-value"><?= count($all) ?></div><div class="stat-label">Students below <?= LOW_ATTENDANCE_THRESHOLD ?>%</div></div></div></div>
  <div class="col-md-4"><div class="card-box stat-card">
    <div class="stat-icon red"><i class="fa-solid fa-arrow-trend-down"></i></div>
    <div><div class="stat-value"><?= e($lowest) ?></div><div class="stat-label">Lowest attendance</div></div></div></div>
  <div class="col-md-4"><div class="card-box stat-card">
    <div class="stat-icon blue"><i class="fa-solid fa-user-graduate"></i></div>
    <div><div class="stat-value"><?= $totalStudents ?></div><div class="stat-label">Total students</div></div></div></div>
</div>

<div class="card-box">
  <div class="toolbar">
    <form method="GET" class="d-flex gap-2 search-box w-100">
      <input type="search" name="q" class="form-control" placeholder="Search name or roll no..." value="<?= e($search) ?>">
      <button class="btn btn-light" type="submit"><i class="fa-solid fa-magnifying-glass"></i></button>
    </form>
  </div>

  <?php if (!$rows): ?>
    <div class="empty-state"><i class="fa-solid fa-circle-check d-block"></i>
      <?= $search !== '' ? 'No low-attendance student matches your search.' : 'Great news: no student is below ' . LOW_ATTENDANCE_THRESHOLD . '%.' ?></div>
  <?php else: ?>
  <div class="table-responsive">
    <table class="table table-modern">
      <thead><tr><th>Student</th><th>Present / Total</th><th>Attendance</th><th>Classes needed</th><th>Weak subjects</th></tr></thead>
      <tbody>
      <?php foreach ($rows as $r):
          $p = (int)$r['present']; $t = (int)$r['total']; ?>
        <tr>
          <td><div class="fw-semibold"><?= e($r['name']) ?></div><div class="text-muted small"><?= e($r['roll_no']) ?></div></td>
          <td><?= $p ?> / <?= $t ?></td>
          <td><span class="badge-status badge-low"><?= calc_percentage($p, $t) ?>%</span></td>
          <td><strong><?= classes_needed($p, $t) ?></strong> in a row</td>
          <td class="small"><?= e(implode(', ', $weak[$r['id']] ?? [])) ?: '—' ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <div class="text-muted small mt-2">Showing <?= count($rows) ?> of <?= $totalRows ?> student(s)</div>
  <?php render_pagination($page, $pages); ?>
  <?php endif; ?>
</div>
<?php require_once '../includes/footer.php'; ?>