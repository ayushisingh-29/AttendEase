<?php
require_once '../includes/auth.php';
require_role('teacher');
$teacherId = (int)$_SESSION['profile_id'];
$today     = date('Y-m-d');

// ---- filters (validated) ----
$from = $_GET['from'] ?? date('Y-m-d', strtotime('-30 days'));
$to   = $_GET['to']   ?? $today;
if (!valid_date($from)) $from = date('Y-m-d', strtotime('-30 days'));
if (!valid_date($to))   $to   = $today;
if ($from > $to) { [$from, $to] = [$to, $from]; }

$stmt = $conn->prepare('SELECT sub.id, sub.subject_code, sub.subject_name FROM teacher_subjects ts
                        JOIN subjects sub ON sub.id = ts.subject_id WHERE ts.teacher_id = ? ORDER BY sub.subject_code');
$stmt->bind_param('i', $teacherId);
$stmt->execute();
$mySubjects = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$subjectId = (int)($_GET['subject'] ?? 0);
if (!in_array($subjectId, array_column($mySubjects, 'id'))) $subjectId = 0;

$page    = max(1, (int)($_GET['page'] ?? 1));
$perPage = 10;

// ---- count classes ----
$sql = "SELECT COUNT(*) AS c FROM (
          SELECT 1 FROM attendance a
          JOIN teacher_subjects ts ON ts.subject_id = a.subject_id AND ts.teacher_id = ?
          WHERE a.attendance_date BETWEEN ? AND ? AND (? = 0 OR a.subject_id = ?)
          GROUP BY a.subject_id, a.attendance_date) x";
$stmt = $conn->prepare($sql);
$stmt->bind_param('issii', $teacherId, $from, $to, $subjectId, $subjectId);
$stmt->execute();
$totalRows = (int)$stmt->get_result()->fetch_assoc()['c'];
$pages  = max(1, (int)ceil($totalRows / $perPage));
$page   = min($page, $pages);
$offset = ($page - 1) * $perPage;

// ---- one row per class ----
$sql = "SELECT a.attendance_date, sub.id AS subject_id, sub.subject_code, sub.subject_name,
          SUM(a.status = 'present') AS present, SUM(a.status = 'absent') AS absent, COUNT(*) AS total
        FROM attendance a
        JOIN subjects sub ON sub.id = a.subject_id
        JOIN teacher_subjects ts ON ts.subject_id = a.subject_id AND ts.teacher_id = ?
        WHERE a.attendance_date BETWEEN ? AND ? AND (? = 0 OR a.subject_id = ?)
        GROUP BY a.attendance_date, sub.id
        ORDER BY a.attendance_date DESC, sub.subject_code
        LIMIT ? OFFSET ?";
$stmt = $conn->prepare($sql);
$stmt->bind_param('issiiii', $teacherId, $from, $to, $subjectId, $subjectId, $perPage, $offset);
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
show_flash();
?>
<div class="card-box">
  <form method="GET" class="row g-3 align-items-end mb-3">
    <div class="col-md-4">
      <label class="form-label fw-semibold">Subject</label>
      <select name="subject" class="form-select">
        <option value="0">All my subjects</option>
        <?php foreach ($mySubjects as $s): ?>
          <option value="<?= (int)$s['id'] ?>" <?= $subjectId === (int)$s['id'] ? 'selected' : '' ?>><?= e($s['subject_code']) ?> · <?= e($s['subject_name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-6 col-md-3"><label class="form-label fw-semibold">From</label>
      <input type="date" name="from" class="form-control" value="<?= e($from) ?>" max="<?= e($today) ?>"></div>
    <div class="col-6 col-md-3"><label class="form-label fw-semibold">To</label>
      <input type="date" name="to" class="form-control" value="<?= e($to) ?>" max="<?= e($today) ?>"></div>
    <div class="col-md-2"><button class="btn btn-primary-grad w-100" type="submit">Filter</button></div>
  </form>

  <?php if (!$rows): ?>
    <div class="empty-state"><i class="fa-solid fa-clock-rotate-left d-block"></i>No attendance was recorded for these filters.</div>
  <?php else: ?>
  <div class="table-responsive">
    <table class="table table-modern">
      <thead><tr><th>Date</th><th>Subject</th><th>Present</th><th>Absent</th><th>Class %</th><th class="text-end">Action</th></tr></thead>
      <tbody>
      <?php foreach ($rows as $r): ?>
        <tr>
          <td><?= e(date('d M Y', strtotime($r['attendance_date']))) ?><div class="text-muted small"><?= e(date('l', strtotime($r['attendance_date']))) ?></div></td>
          <td><strong><?= e($r['subject_code']) ?></strong><div class="text-muted small"><?= e($r['subject_name']) ?></div></td>
          <td><span class="badge-status badge-present"><?= (int)$r['present'] ?></span></td>
          <td><span class="badge-status badge-absent"><?= (int)$r['absent'] ?></span></td>
          <td><?= calc_percentage((int)$r['present'], (int)$r['total']) ?>%</td>
          <td class="text-end">
            <a class="quick-btn" href="mark_attendance.php?subject=<?= (int)$r['subject_id'] ?>&date=<?= e($r['attendance_date']) ?>">
              <i class="fa-solid fa-pen"></i>View / Edit</a>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <div class="text-muted small mt-2">Showing <?= count($rows) ?> of <?= $totalRows ?> class(es)</div>
  <?php render_pagination($page, $pages); ?>
  <?php endif; ?>
</div>
<?php require_once '../includes/footer.php'; ?>