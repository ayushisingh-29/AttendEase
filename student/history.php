<?php
require_once '../includes/auth.php';
require_role('student');
$studentId = (int)$_SESSION['profile_id'];
$today     = date('Y-m-d');

// ---- validated filters ----
$from = $_GET['from'] ?? date('Y-m-d', strtotime('-90 days'));
$to   = $_GET['to']   ?? $today;
if (!valid_date($from)) $from = date('Y-m-d', strtotime('-90 days'));
if (!valid_date($to))   $to   = $today;
if ($from > $to) { [$from, $to] = [$to, $from]; }

$status = $_GET['status'] ?? '';
if (!in_array($status, ['present', 'absent'], true)) $status = '';

$mySubjects = student_subject_stats($conn, $studentId);
$subjectId  = (int)($_GET['subject'] ?? 0);
if (!in_array($subjectId, array_column($mySubjects, 'id'))) $subjectId = 0;

$page    = max(1, (int)($_GET['page'] ?? 1));
$perPage = 10;

$from_sql = "FROM attendance a
    JOIN subjects sub ON sub.id = a.subject_id
    JOIN student_subjects ss ON ss.student_id = a.student_id AND ss.subject_id = a.subject_id
    WHERE a.student_id = ? AND a.attendance_date BETWEEN ? AND ?
      AND (? = 0 OR a.subject_id = ?) AND (? = '' OR a.status = ?)";

$stmt = $conn->prepare("SELECT COUNT(*) AS c $from_sql");
$stmt->bind_param('issiiss', $studentId, $from, $to, $subjectId, $subjectId, $status, $status);
$stmt->execute();
$totalRows = (int)$stmt->get_result()->fetch_assoc()['c'];
$pages  = max(1, (int)ceil($totalRows / $perPage));
$page   = min($page, $pages);
$offset = ($page - 1) * $perPage;

$stmt = $conn->prepare("SELECT a.attendance_date, a.status, sub.subject_code, sub.subject_name $from_sql
    ORDER BY a.attendance_date DESC, sub.subject_code LIMIT ? OFFSET ?");
$stmt->bind_param('issiissii', $studentId, $from, $to, $subjectId, $subjectId, $status, $status, $perPage, $offset);
$stmt->execute();
$rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$pageTitle  = 'Attendance History';
$role       = $_SESSION['role'];
$activePage = 'history';
$userName   = $_SESSION['name'];
$userRole   = $_SESSION['role'];
$withLayout = true;

require_once '../includes/header.php';
require_once '../includes/sidebar.php';
require_once '../includes/navbar.php';
?>
<div class="card-box">
  <form method="GET" class="row g-3 align-items-end mb-3">
    <div class="col-md-3"><label class="form-label fw-semibold">Subject</label>
      <select name="subject" class="form-select">
        <option value="0">All subjects</option>
        <?php foreach ($mySubjects as $s): ?>
          <option value="<?= (int)$s['id'] ?>" <?= $subjectId === (int)$s['id'] ? 'selected' : '' ?>><?= e($s['subject_code']) ?></option>
        <?php endforeach; ?>
      </select></div>
    <div class="col-md-2"><label class="form-label fw-semibold">Status</label>
      <select name="status" class="form-select">
        <option value="">All</option>
        <option value="present" <?= $status === 'present' ? 'selected' : '' ?>>Present</option>
        <option value="absent"  <?= $status === 'absent'  ? 'selected' : '' ?>>Absent</option>
      </select></div>
    <div class="col-6 col-md-2"><label class="form-label fw-semibold">From</label>
      <input type="date" name="from" class="form-control" value="<?= e($from) ?>" max="<?= e($today) ?>"></div>
    <div class="col-6 col-md-2"><label class="form-label fw-semibold">To</label>
      <input type="date" name="to" class="form-control" value="<?= e($to) ?>" max="<?= e($today) ?>"></div>
    <div class="col-md-3"><button class="btn btn-primary-grad w-100" type="submit">Filter</button></div>
  </form>

  <?php if (!$rows): ?>
    <div class="empty-state"><i class="fa-solid fa-clock-rotate-left d-block"></i>No attendance records match these filters.</div>
  <?php else: ?>
  <div class="table-responsive">
    <table class="table table-modern">
      <thead><tr><th>Date</th><th>Subject</th><th>Status</th></tr></thead>
      <tbody>
      <?php foreach ($rows as $r): ?>
        <tr>
          <td><?= e(date('d M Y', strtotime($r['attendance_date']))) ?><div class="text-muted small"><?= e(date('l', strtotime($r['attendance_date']))) ?></div></td>
          <td><strong><?= e($r['subject_code']) ?></strong><div class="text-muted small"><?= e($r['subject_name']) ?></div></td>
          <td><span class="badge-status <?= $r['status'] === 'present' ? 'badge-present' : 'badge-absent' ?>"><?= e(ucfirst($r['status'])) ?></span></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <div class="text-muted small mt-2">Showing <?= count($rows) ?> of <?= $totalRows ?> record(s)</div>
  <?php render_pagination($page, $pages); ?>
  <?php endif; ?>
</div>
<?php require_once '../includes/footer.php'; ?>