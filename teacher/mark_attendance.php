<?php
require_once '../includes/auth.php';
require_role('teacher');
$teacherId = (int)$_SESSION['profile_id'];
$today     = date('Y-m-d');

// ================= SAVE ATTENDANCE =================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $subjectId = (int)($_POST['subject_id'] ?? 0);
    $date      = $_POST['date'] ?? '';
    $back      = 'mark_attendance.php?subject=' . $subjectId . '&date=' . urlencode($date);

    if (!csrf_valid()) {
        set_flash('error', 'Session expired. Please try again.');
    } elseif (!valid_date($date) || $date > $today) {
        set_flash('error', 'Choose a valid date (today or earlier).');
    } elseif (!teacher_teaches($conn, $teacherId, $subjectId)) {
        set_flash('error', 'You are not assigned to that subject.');
    } else {
        // Only students enrolled in this subject can be marked
        $stmt = $conn->prepare('SELECT student_id FROM student_subjects WHERE subject_id = ?');
        $stmt->bind_param('i', $subjectId);
        $stmt->execute();
        $enrolled = array_column($stmt->get_result()->fetch_all(MYSQLI_ASSOC), 'student_id');
        $posted   = $_POST['status'] ?? [];
        $valid    = !empty($enrolled);

        foreach ($enrolled as $sid) {
            if (!in_array($posted[$sid] ?? '', ['present', 'absent'], true)) { $valid = false; }
        }

        if (!$valid) {
            set_flash('error', 'No students to mark, or a status was missing.');
        } else {
            try {
                $conn->begin_transaction();
                $stmt = $conn->prepare(
                    'INSERT INTO attendance (student_id, subject_id, attendance_date, status, marked_by)
                     VALUES (?, ?, ?, ?, ?)
                     ON DUPLICATE KEY UPDATE status = VALUES(status), marked_by = VALUES(marked_by)');
                foreach ($enrolled as $sid) {
                    $status = $posted[$sid];
                    $stmt->bind_param('iissi', $sid, $subjectId, $date, $status, $teacherId);
                    $stmt->execute();
                }
                $conn->commit();
                set_flash('success', 'Attendance saved for ' . count($enrolled) . ' student(s) on ' . date('d M Y', strtotime($date)) . '.');
            } catch (mysqli_sql_exception $ex) {
                $conn->rollback();
                set_flash('error', 'Could not save attendance. Please try again.');
            }
        }
    }
    header('Location: ' . $back); exit;
}

// ================= LOAD PAGE DATA =================
$stmt = $conn->prepare('SELECT sub.id, sub.subject_code, sub.subject_name FROM teacher_subjects ts
                        JOIN subjects sub ON sub.id = ts.subject_id WHERE ts.teacher_id = ? ORDER BY sub.subject_code');
$stmt->bind_param('i', $teacherId);
$stmt->execute();
$mySubjects = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$subjectId = (int)($_GET['subject'] ?? 0);
if (!in_array($subjectId, array_column($mySubjects, 'id'))) $subjectId = 0;

$date = $_GET['date'] ?? $today;
if (!valid_date($date) || $date > $today) $date = $today;

$students = [];
$alreadyMarked = false;
if ($subjectId) {
    $sql = "SELECT s.id, s.roll_no, u.name, a.status AS current_status,
              (SELECT COUNT(*) FROM attendance x WHERE x.student_id = s.id AND x.subject_id = ?) AS total,
              (SELECT COUNT(*) FROM attendance x WHERE x.student_id = s.id AND x.subject_id = ? AND x.status = 'present') AS present
            FROM student_subjects ss
            JOIN students s ON s.id = ss.student_id
            JOIN users u ON u.id = s.user_id
            LEFT JOIN attendance a ON a.student_id = s.id AND a.subject_id = ss.subject_id AND a.attendance_date = ?
            WHERE ss.subject_id = ? ORDER BY s.roll_no";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param('iisi', $subjectId, $subjectId, $date, $subjectId);
    $stmt->execute();
    $students = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    foreach ($students as $s) { if ($s['current_status'] !== null) $alreadyMarked = true; }
}

// ================= PAGE LAYOUT =================
$pageTitle  = 'Mark Attendance';
$role       = $_SESSION['role'];
$activePage = 'mark';
$userName   = $_SESSION['name'];
$userRole   = $_SESSION['role'];
$withLayout = true;

require_once '../includes/header.php';
require_once '../includes/sidebar.php';
require_once '../includes/navbar.php';
show_flash();
?>
<div class="card-box mb-3">
  <form method="GET" class="row g-3 align-items-end">
    <div class="col-md-6">
      <label class="form-label fw-semibold">Subject</label>
      <select name="subject" class="form-select" onchange="this.form.submit()">
        <option value="0">— Select a subject —</option>
        <?php foreach ($mySubjects as $s): ?>
          <option value="<?= (int)$s['id'] ?>" <?= $subjectId === (int)$s['id'] ? 'selected' : '' ?>>
            <?= e($s['subject_code']) ?> · <?= e($s['subject_name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-md-4">
      <label class="form-label fw-semibold">Date</label>
      <input type="date" name="date" class="form-control" value="<?= e($date) ?>" max="<?= e($today) ?>" onchange="this.form.submit()">
    </div>
    <div class="col-md-2"><button class="btn btn-light w-100" type="submit">Load</button></div>
  </form>
</div>

<?php if (!$mySubjects): ?>
  <div class="card-box"><div class="empty-state"><i class="fa-solid fa-book-open d-block"></i>
    No subjects are assigned to you yet. Ask the admin to assign subjects.</div></div>
<?php elseif (!$subjectId): ?>
  <div class="card-box"><div class="empty-state"><i class="fa-solid fa-hand-pointer d-block"></i>
    Choose a subject and date to start marking attendance.</div></div>
<?php elseif (!$students): ?>
  <div class="card-box"><div class="empty-state"><i class="fa-solid fa-user-graduate d-block"></i>
    No students are enrolled in this subject.</div></div>
<?php else: ?>
  <?php if ($alreadyMarked): ?>
    <div class="alert alert-info"><i class="fa-solid fa-circle-info me-2"></i>
      Attendance for <?= e(date('d M Y', strtotime($date))) ?> is already saved. Changing it and saving will <strong>edit</strong> the records.</div>
  <?php endif; ?>

  <form method="POST" class="card-box">
    <?= csrf_field() ?>
    <input type="hidden" name="subject_id" value="<?= $subjectId ?>">
    <input type="hidden" name="date" value="<?= e($date) ?>">

    <div class="toolbar">
      <h5 class="mb-0"><?= count($students) ?> student(s) · <?= e(date('l, d M Y', strtotime($date))) ?></h5>
      <div class="d-flex gap-2">
        <button type="button" class="btn btn-sm btn-outline-success" data-mark="present">All Present</button>
        <button type="button" class="btn btn-sm btn-outline-danger" data-mark="absent">All Absent</button>
      </div>
    </div>

    <div class="table-responsive">
      <table class="table table-modern">
        <thead><tr><th>Roll No</th><th>Student</th><th>Subject Attendance</th><th class="text-end">Status</th></tr></thead>
        <tbody>
        <?php foreach ($students as $s):
            $id  = (int)$s['id'];
            $pct = calc_percentage((int)$s['present'], (int)$s['total']);
            $isAbsent = ($s['current_status'] === 'absent'); ?>
          <tr>
            <td><?= e($s['roll_no']) ?></td>
            <td class="fw-semibold"><?= e($s['name']) ?></td>
            <td>
              <?php if ((int)$s['total'] === 0): ?><span class="text-muted small">No classes yet</span>
              <?php else: ?><?= $pct ?>%
                <?php if ($pct < LOW_ATTENDANCE_THRESHOLD): ?><span class="badge-status badge-low ms-1">Low</span><?php endif; ?>
              <?php endif; ?>
            </td>
            <td class="text-end text-nowrap">
              <input type="radio" class="btn-check" name="status[<?= $id ?>]" id="p<?= $id ?>" value="present" <?= $isAbsent ? '' : 'checked' ?>>
              <label class="btn btn-sm btn-outline-success" for="p<?= $id ?>">Present</label>
              <input type="radio" class="btn-check" name="status[<?= $id ?>]" id="a<?= $id ?>" value="absent" <?= $isAbsent ? 'checked' : '' ?>>
              <label class="btn btn-sm btn-outline-danger" for="a<?= $id ?>">Absent</label>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <div class="text-end mt-3">
      <button type="submit" class="btn btn-primary-grad"><i class="fa-solid fa-floppy-disk me-1"></i>Save Attendance</button>
    </div>
  </form>

  <script>
    // "All Present" / "All Absent" shortcut buttons
    document.querySelectorAll('[data-mark]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        const prefix = btn.dataset.mark === 'present' ? 'p' : 'a';
        document.querySelectorAll('input[type="radio"][id^="' + prefix + '"]').forEach(function (r) { r.checked = true; });
      });
    });
  </script>
<?php endif; ?>
<?php require_once '../includes/footer.php'; ?>