<?php
require_once '../includes/auth.php';
require_role('teacher');
$teacherId = (int)$_SESSION['profile_id'];

$stmt = $conn->prepare('SELECT sub.id, sub.subject_code, sub.subject_name FROM teacher_subjects ts
                        JOIN subjects sub ON sub.id = ts.subject_id WHERE ts.teacher_id = ? ORDER BY sub.subject_code');
$stmt->bind_param('i', $teacherId);
$stmt->execute();
$mySubjects = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$subjectId = (int)($_GET['subject'] ?? 0);
if (!in_array($subjectId, array_column($mySubjects, 'id'))) $subjectId = 0;
$search = trim($_GET['q'] ?? '');

$list = array_values(array_filter(low_subject_rows($conn, $teacherId), function ($r) use ($subjectId, $search) {
    if ($subjectId && (int)$r['subject_id'] !== $subjectId) return false;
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
<div class="card-box">
  <form method="GET" class="row g-3 align-items-end mb-3">
    <div class="col-md-4"><label class="form-label fw-semibold">Subject</label>
      <select name="subject" class="form-select">
        <option value="0">All my subjects</option>
        <?php foreach ($mySubjects as $s): ?>
          <option value="<?= (int)$s['id'] ?>" <?= $subjectId === (int)$s['id'] ? 'selected' : '' ?>><?= e($s['subject_code']) ?> · <?= e($s['subject_name']) ?></option>
        <?php endforeach; ?>
      </select></div>
    <div class="col-md-5"><label class="form-label fw-semibold">Student</label>
      <input type="search" name="q" class="form-control" placeholder="Name or roll no" value="<?= e($search) ?>"></div>
    <div class="col-md-3"><button class="btn btn-primary-grad w-100" type="submit">Filter</button></div>
  </form>

  <?php if (!$rows): ?>
    <div class="empty-state"><i class="fa-solid fa-circle-check d-block"></i>
      No student is below <?= LOW_ATTENDANCE_THRESHOLD ?>% for these filters.</div>
  <?php else: ?>
  <div class="table-responsive">
    <table class="table table-modern">
      <thead><tr><th>Student</th><th>Subject</th><th>Present / Total</th><th>Attendance</th><th>Classes needed</th></tr></thead>
      <tbody>
      <?php foreach ($rows as $r):
          $p = (int)$r['present']; $t = (int)$r['total']; ?>
        <tr>
          <td><div class="fw-semibold"><?= e($r['name']) ?></div><div class="text-muted small"><?= e($r['roll_no']) ?></div></td>
          <td><strong><?= e($r['subject_code']) ?></strong><div class="text-muted small"><?= e($r['subject_name']) ?></div></td>
          <td><?= $p ?> / <?= $t ?></td>
          <td><span class="badge-status badge-low"><?= calc_percentage($p, $t) ?>%</span></td>
          <td><strong><?= classes_needed($p, $t) ?></strong> in a row</td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <div class="text-muted small mt-2">Showing <?= count($rows) ?> of <?= $totalRows ?> row(s)</div>
  <?php render_pagination($page, $pages); ?>
  <?php endif; ?>
</div>
<?php require_once '../includes/footer.php'; ?>