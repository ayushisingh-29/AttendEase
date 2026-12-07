<?php
require_once '../includes/auth.php';
require_role('admin');

// Replace one person's subject list with the ticked subjects (all-or-nothing).
// $table and $ownerCol are fixed strings written below, never user input.
function save_links(mysqli $conn, string $table, string $ownerCol, int $ownerId, array $subjectIds): void {
    $conn->begin_transaction();
    $stmt = $conn->prepare("DELETE FROM $table WHERE $ownerCol = ?");
    $stmt->bind_param('i', $ownerId);
    $stmt->execute();

    $stmt = $conn->prepare("INSERT IGNORE INTO $table ($ownerCol, subject_id) VALUES (?, ?)");
    foreach (array_unique($subjectIds) as $sid) {
        $stmt->bind_param('ii', $ownerId, $sid);
        $stmt->execute();
    }
    $conn->commit();
}

// ================= HANDLE FORM SUBMISSIONS =================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action  = $_POST['action'] ?? '';
    $ownerId = (int)($_POST['owner_id'] ?? 0);
    $ids     = array_map('intval', $_POST['subjects'] ?? []);
    $back    = 'assign_subjects.php';

    if (!csrf_valid()) {
        set_flash('error', 'Session expired. Please try again.');
    } elseif ($action === 'save_teacher' || $action === 'save_student') {
        $isTeacher = ($action === 'save_teacher');
        $check = $conn->prepare($isTeacher ? 'SELECT id FROM teachers WHERE id = ?' : 'SELECT id FROM students WHERE id = ?');
        $check->bind_param('i', $ownerId);
        $check->execute();

        if (!$check->get_result()->num_rows) {
            set_flash('error', ($isTeacher ? 'Teacher' : 'Student') . ' not found.');
        } else {
            try {
                if ($isTeacher) save_links($conn, 'teacher_subjects', 'teacher_id', $ownerId, $ids);
                else            save_links($conn, 'student_subjects', 'student_id', $ownerId, $ids);
                set_flash('success', 'Saved. ' . count(array_unique($ids)) . ' subject(s) assigned.');
            } catch (mysqli_sql_exception $ex) {
                $conn->rollback();
                set_flash('error', 'Could not save. Please try again.');
            }
        }
        $back .= '?' . ($isTeacher ? 'teacher' : 'student') . '=' . $ownerId;
    }
    header('Location: ' . $back); exit;
}

// ================= LOAD DATA =================
$teachers = $conn->query('SELECT t.id, u.name FROM teachers t JOIN users u ON u.id = t.user_id ORDER BY u.name')->fetch_all(MYSQLI_ASSOC);
$students = $conn->query('SELECT s.id, u.name, s.roll_no FROM students s JOIN users u ON u.id = s.user_id ORDER BY u.name')->fetch_all(MYSQLI_ASSOC);
$subjects = $conn->query('SELECT id, subject_code, subject_name, semester FROM subjects ORDER BY semester, subject_code')->fetch_all(MYSQLI_ASSOC);

$tid = (int)($_GET['teacher'] ?? 0);
$sid = (int)($_GET['student'] ?? 0);

// Which subjects are currently linked to the selected teacher / student
function linked_ids(mysqli $conn, string $table, string $col, int $id): array {
    if ($id <= 0) return [];
    $stmt = $conn->prepare("SELECT subject_id FROM $table WHERE $col = ?");
    $stmt->bind_param('i', $id);
    $stmt->execute();
    return array_column($stmt->get_result()->fetch_all(MYSQLI_ASSOC), 'subject_id');
}
$teacherHas = linked_ids($conn, 'teacher_subjects', 'teacher_id', $tid);
$studentHas = linked_ids($conn, 'student_subjects', 'student_id', $sid);

// ================= PAGE LAYOUT =================
$pageTitle  = 'Assign Subjects';
$role       = $_SESSION['role'];
$activePage = 'assign';
$userName   = $_SESSION['name'];
$userRole   = $_SESSION['role'];
$withLayout = true;

require_once '../includes/header.php';
require_once '../includes/sidebar.php';
require_once '../includes/navbar.php';
show_flash();
?>
<div class="row g-3">

  <!-- CARD 1: TEACHER -> SUBJECTS -->
  <div class="col-xl-6">
    <div class="card-box h-100">
      <h5><i class="fa-solid fa-chalkboard-user text-primary me-2"></i>Teacher's Subjects</h5>

      <form method="GET" class="mb-3">
        <?php if ($sid): ?><input type="hidden" name="student" value="<?= $sid ?>"><?php endif; ?>
        <select name="teacher" class="form-select" onchange="this.form.submit()">
          <option value="0">— Select a teacher —</option>
          <?php foreach ($teachers as $t): ?>
            <option value="<?= (int)$t['id'] ?>" <?= $tid === (int)$t['id'] ? 'selected' : '' ?>><?= e($t['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </form>

      <?php if (!$teachers): ?>
        <div class="empty-state"><i class="fa-solid fa-chalkboard-user d-block"></i>No teachers yet. Add one first.</div>
      <?php elseif (!$subjects): ?>
        <div class="empty-state"><i class="fa-solid fa-book-open d-block"></i>No subjects yet. Add one first.</div>
      <?php elseif ($tid > 0 && in_array($tid, array_column($teachers, 'id'))): ?>
        <form method="POST">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="save_teacher">
          <input type="hidden" name="owner_id" value="<?= $tid ?>">
          <?php foreach ($subjects as $s): ?>
            <div class="form-check mb-2">
              <input class="form-check-input" type="checkbox" name="subjects[]" id="t<?= (int)$s['id'] ?>"
                     value="<?= (int)$s['id'] ?>" <?= in_array($s['id'], $teacherHas) ? 'checked' : '' ?>>
              <label class="form-check-label" for="t<?= (int)$s['id'] ?>">
                <strong><?= e($s['subject_code']) ?></strong> · <?= e($s['subject_name']) ?>
                <span class="text-muted small">(Sem <?= (int)$s['semester'] ?>)</span>
              </label>
            </div>
          <?php endforeach; ?>
          <button type="submit" class="btn btn-primary-grad mt-2">Save Assignments</button>
        </form>
      <?php else: ?>
        <div class="empty-state"><i class="fa-solid fa-hand-pointer d-block"></i>Choose a teacher to see and edit their subjects.</div>
      <?php endif; ?>
    </div>
  </div>

  <!-- CARD 2: STUDENT -> ENROLMENTS -->
  <div class="col-xl-6">
    <div class="card-box h-100">
      <h5><i class="fa-solid fa-user-graduate text-primary me-2"></i>Student Enrolment</h5>

      <form method="GET" class="mb-3">
        <?php if ($tid): ?><input type="hidden" name="teacher" value="<?= $tid ?>"><?php endif; ?>
        <select name="student" class="form-select" onchange="this.form.submit()">
          <option value="0">— Select a student —</option>
          <?php foreach ($students as $s): ?>
            <option value="<?= (int)$s['id'] ?>" <?= $sid === (int)$s['id'] ? 'selected' : '' ?>><?= e($s['name']) ?> (<?= e($s['roll_no']) ?>)</option>
          <?php endforeach; ?>
        </select>
      </form>

      <?php if (!$students): ?>
        <div class="empty-state"><i class="fa-solid fa-user-graduate d-block"></i>No students yet. Add one first.</div>
      <?php elseif (!$subjects): ?>
        <div class="empty-state"><i class="fa-solid fa-book-open d-block"></i>No subjects yet. Add one first.</div>
      <?php elseif ($sid > 0 && in_array($sid, array_column($students, 'id'))): ?>
        <form method="POST">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="save_student">
          <input type="hidden" name="owner_id" value="<?= $sid ?>">
          <?php foreach ($subjects as $s): ?>
            <div class="form-check mb-2">
              <input class="form-check-input" type="checkbox" name="subjects[]" id="s<?= (int)$s['id'] ?>"
                     value="<?= (int)$s['id'] ?>" <?= in_array($s['id'], $studentHas) ? 'checked' : '' ?>>
              <label class="form-check-label" for="s<?= (int)$s['id'] ?>">
                <strong><?= e($s['subject_code']) ?></strong> · <?= e($s['subject_name']) ?>
                <span class="text-muted small">(Sem <?= (int)$s['semester'] ?>)</span>
              </label>
            </div>
          <?php endforeach; ?>
          <div class="text-muted small mb-2">Unticking a subject removes the enrolment. Past attendance records are kept.</div>
          <button type="submit" class="btn btn-primary-grad">Save Enrolment</button>
        </form>
      <?php else: ?>
        <div class="empty-state"><i class="fa-solid fa-hand-pointer d-block"></i>Choose a student to see and edit their subjects.</div>
      <?php endif; ?>
    </div>
  </div>

</div>
<?php require_once '../includes/footer.php'; ?>