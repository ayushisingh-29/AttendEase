<?php
require_once '../includes/auth.php';
require_role('admin');
$today = date('Y-m-d');

$students = (int)db_value($conn, 'SELECT COUNT(*) FROM students');
$teachers = (int)db_value($conn, 'SELECT COUNT(*) FROM teachers');
$subjects = (int)db_value($conn, 'SELECT COUNT(*) FROM subjects');
$todayTotal   = (int)db_value($conn, 'SELECT COUNT(*) FROM attendance WHERE attendance_date = ?', 's', [$today]);
$todayPresent = (int)db_value($conn, "SELECT COUNT(*) FROM attendance WHERE attendance_date = ? AND status = 'present'", 's', [$today]);
$todayAbsent  = $todayTotal - $todayPresent;
$lowAll   = low_attendance_students($conn);
$lowTop   = array_slice($lowAll, 0, 5);

$stmt = $conn->prepare("SELECT a.attendance_date, sub.subject_code, SUM(a.status = 'present') AS present, SUM(a.status = 'absent') AS absent
    FROM attendance a JOIN subjects sub ON sub.id = a.subject_id
    GROUP BY a.attendance_date, sub.id ORDER BY a.attendance_date DESC, sub.subject_code LIMIT 5");
$stmt->execute();
$recent = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

// ---------- CHART DATA (all from the database) ----------
// Only counts attendance of currently enrolled subjects, same rule as the low-attendance list
$enrolJoin = 'JOIN student_subjects ss ON ss.student_id = a.student_id AND ss.subject_id = a.subject_id';

// 1. Monthly overview: last 6 months
$monthStart = date('Y-m-01', strtotime('first day of -5 months'));
$stmt = $conn->prepare("SELECT DATE_FORMAT(a.attendance_date, '%Y-%m') AS ym, DATE_FORMAT(a.attendance_date, '%b %Y') AS label,
    SUM(a.status = 'present') AS p, SUM(a.status = 'absent') AS ab
    FROM attendance a $enrolJoin WHERE a.attendance_date >= ? GROUP BY ym, label ORDER BY ym");
$stmt->bind_param('s', $monthStart);
$stmt->execute();
$m = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

// 2. Present vs Absent (all time)
$pa = $conn->query("SELECT COALESCE(SUM(a.status = 'present'), 0) AS p, COALESCE(SUM(a.status = 'absent'), 0) AS ab
    FROM attendance a $enrolJoin")->fetch_assoc();

// 3. Subject-wise percentage
$sj = $conn->query("SELECT sub.subject_code, COUNT(a.id) AS total, COALESCE(SUM(a.status = 'present'), 0) AS present
    FROM subjects sub
    LEFT JOIN student_subjects ss ON ss.subject_id = sub.id
    LEFT JOIN attendance a ON a.subject_id = ss.subject_id AND a.student_id = ss.student_id
    GROUP BY sub.id, sub.subject_code ORDER BY sub.subject_code")->fetch_all(MYSQLI_ASSOC);

// 4. Weekly trend: last 7 days (days with no classes stay empty, not 0%)
$weekStart = date('Y-m-d', strtotime('-6 days'));
$stmt = $conn->prepare("SELECT a.attendance_date AS d, COUNT(*) AS t, SUM(a.status = 'present') AS p
    FROM attendance a $enrolJoin WHERE a.attendance_date BETWEEN ? AND ? GROUP BY a.attendance_date");
$stmt->bind_param('ss', $weekStart, $today);
$stmt->execute();
$byDay = [];
foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $r) { $byDay[$r['d']] = $r; }
$wLabels = []; $wValues = [];
for ($i = 6; $i >= 0; $i--) {
    $day = date('Y-m-d', strtotime("-$i days"));
    $wLabels[] = date('D d', strtotime($day));
    $wValues[] = isset($byDay[$day]) ? calc_percentage((int)$byDay[$day]['p'], (int)$byDay[$day]['t']) : null;
}

$chartData = [
  'monthly' => ['labels' => array_column($m, 'label'), 'present' => array_map('intval', array_column($m, 'p')), 'absent' => array_map('intval', array_column($m, 'ab'))],
  'pie'     => [(int)$pa['p'], (int)$pa['ab']],
  'subject' => ['labels' => array_column($sj, 'subject_code'),
                'values' => array_map(fn($r) => calc_percentage((int)$r['present'], (int)$r['total']), $sj)],
  'weekly'  => ['labels' => $wLabels, 'values' => $wValues],
];
$charts = [
  ['Monthly Attendance Overview', 'chMonthly', count($m) > 0],
  ['Present vs Absent',           'chPie',     ($pa['p'] + $pa['ab']) > 0],
  ['Subject-wise Comparison',     'chSubject', count($sj) > 0],
  ['Weekly Attendance Trend',     'chWeekly',  count($byDay) > 0],
];

// [label, icon, colour, value]
$stats = [
  ['Total Students',       'fa-user-graduate',        'blue',   $students],
  ['Total Teachers',       'fa-chalkboard-user',      'purple', $teachers],
  ['Total Subjects',       'fa-book-open',            'amber',  $subjects],
  ["Today's Attendance %", 'fa-percent',              'blue',   $todayTotal ? calc_percentage($todayPresent, $todayTotal) . '%' : '—'],
  ['Present Today',        'fa-user-check',           'green',  $todayPresent],
  ['Absent Today',         'fa-user-xmark',           'red',    $todayAbsent],
  ['Students Below ' . LOW_ATTENDANCE_THRESHOLD . '%', 'fa-triangle-exclamation', 'amber', count($lowAll)],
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
  <h2>Welcome back, <?= e($userName) ?> 👋</h2>
  <p><?= date('l, d F Y') ?> · Here is your attendance overview.</p>
</div>

<div class="d-flex flex-wrap gap-2 mb-4">
  <a href="students.php"   class="quick-btn"><i class="fa-solid fa-user-plus"></i>Manage Students</a>
  <a href="teachers.php"   class="quick-btn"><i class="fa-solid fa-chalkboard-user"></i>Manage Teachers</a>
  <a href="subjects.php"   class="quick-btn"><i class="fa-solid fa-book-open"></i>Manage Subjects</a>
  <a href="attendance.php" class="quick-btn"><i class="fa-solid fa-calendar-check"></i>View Attendance</a>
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

<!-- Charts -->
<div class="row g-3 mb-4">
  <?php foreach ($charts as [$title, $canvasId, $hasData]): ?>
    <div class="col-lg-6"><div class="card-box">
      <h5><?= e($title) ?></h5>
      <?php if ($hasData): ?>
        <div class="chart-box"><canvas id="<?= e($canvasId) ?>"></canvas></div>
      <?php else: ?>
        <div class="chart-placeholder empty-state"><div><i class="fa-solid fa-chart-pie d-block"></i>No attendance data for this period.</div></div>
      <?php endif; ?>
    </div></div>
  <?php endforeach; ?>
</div>

<div class="row g-3">
  <div class="col-lg-6">
    <div class="card-box">
      <h5>Recent Attendance Activity</h5>
      <?php if (!$recent): ?>
        <div class="empty-state"><i class="fa-solid fa-clock-rotate-left d-block"></i>No attendance has been recorded yet.</div>
      <?php else: foreach ($recent as $r): ?>
        <div class="d-flex justify-content-between align-items-center py-2 border-bottom">
          <div><strong><?= e($r['subject_code']) ?></strong><div class="text-muted small"><?= e(date('d M Y', strtotime($r['attendance_date']))) ?></div></div>
          <div><span class="badge-status badge-present"><?= (int)$r['present'] ?> present</span>
               <span class="badge-status badge-absent"><?= (int)$r['absent'] ?> absent</span></div>
        </div>
      <?php endforeach; endif; ?>
    </div>
  </div>
  <div class="col-lg-6">
    <div class="card-box">
      <h5>Low Attendance Alerts</h5>
      <?php if (!$lowTop): ?>
        <div class="empty-state"><i class="fa-solid fa-circle-check d-block"></i>No student is below <?= LOW_ATTENDANCE_THRESHOLD ?>%.</div>
      <?php else: foreach ($lowTop as $r):
          $p = (int)$r['present']; $t = (int)$r['total']; ?>
        <div class="d-flex justify-content-between align-items-center py-2 border-bottom">
          <div><strong><?= e($r['name']) ?></strong><div class="text-muted small"><?= e($r['roll_no']) ?> · needs <?= classes_needed($p, $t) ?> more class(es)</div></div>
          <span class="badge-status badge-low"><?= calc_percentage($p, $t) ?>%</span>
        </div>
      <?php endforeach; ?>
        <?php if (count($lowAll) > 5): ?><div class="mt-2"><a href="low_attendance.php" class="quick-btn">View all <?= count($lowAll) ?> students</a></div><?php endif; ?>
      <?php endif; ?>
    </div>
  </div>
</div>
<script src="<?= BASE_URL ?>assets/vendor/chartjs/chart.umd.min.js"></script>
<script>
const D = <?= json_encode($chartData, JSON_HEX_TAG | JSON_HEX_AMP) ?>;
const GREEN = '#16a34a', RED = '#dc2626', BLUE = '#4f46e5', AMBER = '#f59e0b';
const base = { responsive: true, maintainAspectRatio: false };
Chart.defaults.font.family = "'Inter', sans-serif";

function chart(id, config) {
  const el = document.getElementById(id);
  if (el) new Chart(el, config);   // only draws if the card has data
}

chart('chMonthly', { type: 'bar', data: { labels: D.monthly.labels, datasets: [
  { label: 'Present', data: D.monthly.present, backgroundColor: GREEN, borderRadius: 6 },
  { label: 'Absent',  data: D.monthly.absent,  backgroundColor: RED,   borderRadius: 6 } ] },
  options: { ...base, scales: { y: { beginAtZero: true } } } });

chart('chPie', { type: 'pie', data: { labels: ['Present', 'Absent'],
  datasets: [{ data: D.pie, backgroundColor: [GREEN, RED] }] },
  options: { ...base, plugins: { legend: { position: 'bottom' } } } });

chart('chSubject', { type: 'bar', data: { labels: D.subject.labels, datasets: [{
  label: 'Attendance %', data: D.subject.values, borderRadius: 6,
  backgroundColor: D.subject.values.map(v => v < <?= LOW_ATTENDANCE_THRESHOLD ?> ? AMBER : BLUE) }] },
  options: { ...base, plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true, max: 100 } } } });

chart('chWeekly', { type: 'line', data: { labels: D.weekly.labels, datasets: [{
  label: 'Attendance %', data: D.weekly.values, borderColor: BLUE, backgroundColor: 'rgba(79,70,229,.12)',
  fill: true, tension: .3, pointRadius: 4, spanGaps: false }] },
  options: { ...base, plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true, max: 100 } } } });
</script>
<?php require_once '../includes/footer.php'; ?>