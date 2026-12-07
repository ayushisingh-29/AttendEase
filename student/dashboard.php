<?php
require_once '../includes/auth.php';
require_role('student');
$studentId = (int)$_SESSION['profile_id'];

$subs    = student_subject_stats($conn, $studentId);
$present = array_sum(array_column($subs, 'present'));
$total   = array_sum(array_column($subs, 'total'));
$absent  = $total - $present;
$overall = calc_percentage($present, $total);
$isLow   = $total > 0 && $overall < LOW_ATTENDANCE_THRESHOLD;

$stmt = $conn->prepare("SELECT a.attendance_date, a.status, sub.subject_code, sub.subject_name
    FROM attendance a
    JOIN subjects sub ON sub.id = a.subject_id
    JOIN student_subjects ss ON ss.student_id = a.student_id AND ss.subject_id = a.subject_id
    WHERE a.student_id = ? ORDER BY a.attendance_date DESC, sub.subject_code LIMIT 6");
$stmt->bind_param('i', $studentId);
$stmt->execute();
$recent = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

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
  <h2>Hello, <?= e($userName) ?> 👋</h2>
  <p><?= date('l, d F Y') ?> · Track your attendance below.</p>
</div>

<?php if ($isLow): ?>
  <div class="alert-low mb-4">
    <i class="fa-solid fa-triangle-exclamation me-2"></i>
    <strong>Low attendance warning:</strong> your overall attendance is <?= $overall ?>%, below the required <?= LOW_ATTENDANCE_THRESHOLD ?>%.
    You need to attend the next <strong><?= classes_needed($present, $total) ?></strong> class(es) in a row to reach <?= LOW_ATTENDANCE_THRESHOLD ?>%.
  </div>
<?php endif; ?>

<div class="row g-3 mb-4">
  <div class="col-md-4">
    <div class="card-box text-center h-100">
      <div class="stat-label mb-2">Overall Attendance</div>
      <div class="big-percent" style="color: <?= $total === 0 ? 'inherit' : ($isLow ? '#d97706' : '#16a34a') ?>">
        <?= $total === 0 ? '—' : $overall . '%' ?></div>
      <div class="stat-label mt-2"><?= $total === 0 ? 'No classes recorded yet' : $present . ' of ' . $total . ' classes attended' ?></div>
    </div>
  </div>
  <div class="col-md-4">
    <div class="card-box stat-card h-100">
      <div class="stat-icon green"><i class="fa-solid fa-user-check"></i></div>
      <div><div class="stat-value"><?= $present ?></div><div class="stat-label">Classes Present</div></div>
    </div>
  </div>
  <div class="col-md-4">
    <div class="card-box stat-card h-100">
      <div class="stat-icon red"><i class="fa-solid fa-user-xmark"></i></div>
      <div><div class="stat-value"><?= $absent ?></div><div class="stat-label">Classes Absent</div></div>
    </div>
  </div>
</div>

<div class="row g-3">
  <div class="col-lg-7">
    <div class="card-box">
      <h5>Subject-wise Attendance</h5>
      <?php if (!$subs): ?>
        <div class="empty-state"><i class="fa-solid fa-book-open d-block"></i>You are not enrolled in any subject yet.</div>
      <?php else: ?>
      <div class="table-responsive">
        <table class="table table-modern">
          <thead><tr><th>Subject</th><th>Present / Total</th><th style="min-width:130px">Attendance</th><th>To reach <?= LOW_ATTENDANCE_THRESHOLD ?>%</th></tr></thead>
          <tbody>
          <?php foreach ($subs as $s):
              $pct = calc_percentage($s['present'], $s['total']);
              $low = $s['total'] > 0 && $pct < LOW_ATTENDANCE_THRESHOLD; ?>
            <tr>
              <td><strong><?= e($s['subject_code']) ?></strong><div class="text-muted small"><?= e($s['subject_name']) ?></div></td>
              <td><?= $s['present'] ?> / <?= $s['total'] ?></td>
              <td>
                <?php if ($s['total'] === 0): ?><span class="text-muted small">No classes yet</span>
                <?php else: ?>
                  <div class="d-flex align-items-center gap-2">
                    <div class="progress flex-grow-1" style="height:8px"><div class="progress-bar <?= $low ? 'bg-warning' : 'bg-success' ?>" style="width:<?= $pct ?>%"></div></div>
                    <span class="small fw-semibold"><?= $pct ?>%</span>
                  </div>
                  <?php if ($low): ?><span class="badge-status badge-low mt-1 d-inline-block">Low</span><?php endif; ?>
                <?php endif; ?>
              </td>
              <td class="small"><?= $low ? 'Next ' . classes_needed($s['present'], $s['total']) . ' class(es)' : '—' ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php endif; ?>
    </div>
  </div>
  <div class="col-lg-5">
    <div class="card-box">
      <h5>Recent Attendance</h5>
      <?php if (!$recent): ?>
        <div class="empty-state"><i class="fa-solid fa-calendar-check d-block"></i>No attendance has been recorded for you yet.</div>
      <?php else: ?>
        <?php foreach ($recent as $r): ?>
          <div class="d-flex justify-content-between align-items-center py-2 border-bottom">
            <div><strong><?= e($r['subject_code']) ?></strong>
              <div class="text-muted small"><?= e(date('d M Y', strtotime($r['attendance_date']))) ?></div></div>
            <span class="badge-status <?= $r['status'] === 'present' ? 'badge-present' : 'badge-absent' ?>"><?= e(ucfirst($r['status'])) ?></span>
          </div>
        <?php endforeach; ?>
        <div class="text-center mt-3"><a href="history.php" class="quick-btn">View Full History</a></div>
      <?php endif; ?>
    </div>
  </div>
</div>
<?php require_once '../includes/footer.php'; ?>