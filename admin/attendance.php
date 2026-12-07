<?php
require_once '../includes/auth.php';
require_role('admin');
$today = date('Y-m-d');

$from = $_GET['from'] ?? date('Y-m-d', strtotime('-30 days'));
$to   = $_GET['to']   ?? $today;
if (!valid_date($from)) $from = date('Y-m-d', strtotime('-30 days'));
if (!valid_date($to))   $to   = $today;
if ($from > $to) { [$from, $to] = [$to, $from]; }

$status = $_GET['status'] ?? '';
if (!in_array($status, ['present', 'absent'], true)) $status = '';

$subjects  = $conn->query('SELECT id, subject_code, subject_name FROM subjects ORDER BY subject_code')->fetch_all(MYSQLI_ASSOC);
$subjectId = (int)($_GET['subject'] ?? 0);
if (!in_array($subjectId, array_column($subjects, 'id'))) $subjectId = 0;

$search  = trim($_GET['q'] ?? '');
$like    = '%' . $search . '%';
$page    = max(1, (int)($_GET['page'] ?? 1));
$perPage = 15;

$from_sql = "FROM attendance a
    JOIN students s ON s.id = a.student_id
    JOIN users u ON u.id = s.user_id
    JOIN subjects sub ON sub.id = a.subject_id
    LEFT JOIN teachers t ON t.id = a.marked_by
    LEFT JOIN users tu ON tu.id = t.user_id
    WHERE a.attendance_date BETWEEN ? AND ?
      AND (? = 0 OR a.subject_id = ?) AND (? = '' OR a.status = ?)
      AND (u.name LIKE ? OR s.roll_no LIKE ?)";

$stmt = $conn->prepare("SELECT COUNT(*) AS c $from_sql");
$stmt->bind_param('ssiissss', $from, $to, $subjectId, $subjectId, $status, $status, $like, $like);
$stmt->execute();
$totalRows = (int)$stmt->get_result()->fetch_assoc()['c'];
$pages  = max(1, (int)ceil($totalRows / $perPage));
$page   = min($page, $pages);
$offset = ($page - 1) * $perPage;

$stmt = $conn->prepare("SELECT a.attendance_date, a.status, u.name, s.roll_no, sub.subject_code, tu.name AS marked_by_name $from_sql
    ORDER BY a.attendance_date DESC, sub.subject_code, s.roll_no LIMIT ? OFFSET ?");
$stmt->bind_param('ssiissssii', $from, $to, $subjectId, $subjectId, $status, $status, $like, $like, $perPage, $offset);
$stmt->execute();
$rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$pageTitle  = 'All Attendance';
$role       = $_SESSION['role'];
$activePage = 'attendance';
$userName   = $_SESSION['name'];
$userRole   = $_SESSION['role'];
$withLayout = true;

require_once '../includes/header.php';
require_once '../includes/sidebar.php';
require_once '../includes/navbar.php';
?>
<div class="card-box">
  <form method="GET" class="row g-3 align-items-end mb-3">
    <div class="col-md-3"><label class="form-label fw-semibold">Student</label>
      <input type="search" name="q" class="form-control" placeholder="Name or roll no" value="<?= e($search) ?>"></div>
    <div class="col-md-2"><label class="form-label fw-semibold">Subject</label>
      <select name="subject" class="form-select">
        <option value="0">All</option>
        <?php foreach ($subjects as $s): ?>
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
    <div class="col-md-1"><button class="btn btn-primary-grad w-100" type="submit"><i class="fa-solid fa-filter"></i></button></div>
  </form>

  <?php if (!$rows): ?>
    <div class="empty-state"><i class="fa-solid fa-calendar-check d-block"></i>No attendance records match these filters.</div>
  <?php else: ?>
  <div class="table-responsive">
    <table class="table table-modern">
      <thead><tr><th>Date</th><th>Student</th><th>Subject</th><th>Status</th><th>Marked By</th></tr></thead>
      <tbody>
      <?php foreach ($rows as $r): ?>
        <tr>
          <td><?= e(date('d M Y', strtotime($r['attendance_date']))) ?></td>
          <td><div class="fw-semibold"><?= e($r['name']) ?></div><div class="text-muted small"><?= e($r['roll_no']) ?></div></td>
          <td><?= e($r['subject_code']) ?></td>
          <td><span class="badge-status <?= $r['status'] === 'present' ? 'badge-present' : 'badge-absent' ?>"><?= e(ucfirst($r['status'])) ?></span></td>
          <td><?= $r['marked_by_name'] ? e($r['marked_by_name']) : '<span class="text-muted">—</span>' ?></td>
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