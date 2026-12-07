<?php
require_once '../includes/auth.php';
require_role('admin');

// ================= HANDLE FORM SUBMISSIONS =================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_valid()) {
        set_flash('error', 'Session expired. Please try again.');
        header('Location: students.php'); exit;
    }
    $action = $_POST['action'] ?? '';
    $id     = (int)($_POST['id'] ?? 0);   // students.id

    // Find the login account (users.id) that belongs to this student
    $userId = 0;
    if ($id > 0) {
        $stmt = $conn->prepare('SELECT user_id FROM students WHERE id = ?');
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $userId = (int)($stmt->get_result()->fetch_assoc()['user_id'] ?? 0);
    }

    if ($action === 'delete') {
        if ($userId) {
            // Deleting the user also deletes the student row and attendance (ON DELETE CASCADE)
            $stmt = $conn->prepare('DELETE FROM users WHERE id = ?');
            $stmt->bind_param('i', $userId);
            $stmt->execute();
            set_flash('success', 'Student deleted.');
        } else {
            set_flash('error', 'Student not found.');
        }
    } elseif ($action === 'add' || $action === 'edit') {
        $name     = trim($_POST['name'] ?? '');
        $email    = trim($_POST['email'] ?? '');
        $roll     = strtoupper(trim($_POST['roll_no'] ?? ''));
        $course   = trim($_POST['course'] ?? '');
        $semester = (int)($_POST['semester'] ?? 0);
        $phone    = trim($_POST['phone'] ?? '');
        $password = $_POST['password'] ?? '';

        // ---- validation ----
        $errors = [];
        if ($name === '' || strlen($name) > 100)            $errors[] = 'Name is required.';
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 100) $errors[] = 'Enter a valid email.';
        if (!preg_match('/^[A-Z0-9]{3,20}$/', $roll))       $errors[] = 'Roll number must be 3-20 letters/numbers.';
        if ($course === '' || strlen($course) > 50)         $errors[] = 'Course is required.';
        if ($semester < 1 || $semester > 8)                 $errors[] = 'Semester must be 1-8.';
        if ($phone !== '' && !preg_match('/^[0-9]{10}$/', $phone)) $errors[] = 'Phone must be 10 digits.';
        if ($action === 'add' && strlen($password) < 6)    $errors[] = 'Password must be at least 6 characters.';
        if ($action === 'edit' && $password !== '' && strlen($password) < 6) $errors[] = 'New password must be at least 6 characters.';
        if ($action === 'edit' && !$userId)                 $errors[] = 'Student not found.';

        if (!$errors) {   // duplicate email / roll number (ignoring the record being edited)
            $stmt = $conn->prepare('SELECT id FROM users WHERE email = ? AND id <> ?');
            $stmt->bind_param('si', $email, $userId);
            $stmt->execute();
            if ($stmt->get_result()->num_rows) $errors[] = 'That email is already registered.';

            $stmt = $conn->prepare('SELECT id FROM students WHERE roll_no = ? AND id <> ?');
            $stmt->bind_param('si', $roll, $id);
            $stmt->execute();
            if ($stmt->get_result()->num_rows) $errors[] = 'That roll number already exists.';
        }

        if ($errors) {
            set_flash('error', implode(' ', $errors));
        } else {
            $phoneVal = $phone === '' ? null : $phone;
            try {
                $conn->begin_transaction();   // both tables are saved together, or neither

                if ($action === 'add') {
                    $hash = password_hash($password, PASSWORD_DEFAULT);
                    $stmt = $conn->prepare("INSERT INTO users (name, email, password, role) VALUES (?, ?, ?, 'student')");
                    $stmt->bind_param('sss', $name, $email, $hash);
                    $stmt->execute();
                    $newUserId = $conn->insert_id;

                    $stmt = $conn->prepare('INSERT INTO students (user_id, roll_no, course, semester, phone) VALUES (?, ?, ?, ?, ?)');
                    $stmt->bind_param('issis', $newUserId, $roll, $course, $semester, $phoneVal);
                    $stmt->execute();
                    $newStudentId = $conn->insert_id;

                    // Auto-enrol in all subjects of the student's semester
                    $stmt = $conn->prepare('INSERT IGNORE INTO student_subjects (student_id, subject_id) SELECT ?, id FROM subjects WHERE semester = ?');
                    $stmt->bind_param('ii', $newStudentId, $semester);
                    $stmt->execute();
                    $msg = "Student added and enrolled in {$stmt->affected_rows} subject(s).";
                } else {
                    $stmt = $conn->prepare('UPDATE users SET name = ?, email = ? WHERE id = ?');
                    $stmt->bind_param('ssi', $name, $email, $userId);
                    $stmt->execute();
                    if ($password !== '') {
                        $hash = password_hash($password, PASSWORD_DEFAULT);
                        $stmt = $conn->prepare('UPDATE users SET password = ? WHERE id = ?');
                        $stmt->bind_param('si', $hash, $userId);
                        $stmt->execute();
                    }
                    $stmt = $conn->prepare('UPDATE students SET roll_no = ?, course = ?, semester = ?, phone = ? WHERE id = ?');
                    $stmt->bind_param('ssisi', $roll, $course, $semester, $phoneVal, $id);
                    $stmt->execute();
                    $msg = 'Student updated.';
                }
                $conn->commit();
                set_flash('success', $msg);
            } catch (mysqli_sql_exception $ex) {
                $conn->rollback();
                set_flash('error', 'Could not save the student. Please try again.');
            }
        }
    }
    header('Location: students.php'); exit;
}

// ================= LIST: SEARCH + SORT + PAGINATION =================
$search  = trim($_GET['q'] ?? '');
$sortMap = ['name' => 'u.name', 'roll_no' => 's.roll_no', 'course' => 's.course', 'semester' => 's.semester', 'attendance' => 'pct'];
$sort    = array_key_exists($_GET['sort'] ?? '', $sortMap) ? $_GET['sort'] : 'roll_no';
$dir     = (($_GET['dir'] ?? 'asc') === 'desc') ? 'desc' : 'asc';
$page    = max(1, (int)($_GET['page'] ?? 1));
$perPage = 8;
$like    = '%' . $search . '%';

$where = 'WHERE (u.name LIKE ? OR u.email LIKE ? OR s.roll_no LIKE ?)';
$stmt  = $conn->prepare("SELECT COUNT(*) AS c FROM students s JOIN users u ON u.id = s.user_id $where");
$stmt->bind_param('sss', $like, $like, $like);
$stmt->execute();
$totalRows = (int)$stmt->get_result()->fetch_assoc()['c'];
$pages  = max(1, (int)ceil($totalRows / $perPage));
$page   = min($page, $pages);
$offset = ($page - 1) * $perPage;

$sql = "SELECT s.id, s.roll_no, s.course, s.semester, s.phone, u.name, u.email,
                      (SELECT COUNT(*) FROM attendance a JOIN student_subjects ss ON ss.student_id = a.student_id AND ss.subject_id = a.subject_id WHERE a.student_id = s.id) AS total,
          (SELECT COUNT(*) FROM attendance a JOIN student_subjects ss ON ss.student_id = a.student_id AND ss.subject_id = a.subject_id WHERE a.student_id = s.id AND a.status = 'present') AS present,
          IFNULL((SELECT SUM(a.status = 'present') / COUNT(*) * 100 FROM attendance a JOIN student_subjects ss ON ss.student_id = a.student_id AND ss.subject_id = a.subject_id WHERE a.student_id = s.id), -1) AS pct
        FROM students s JOIN users u ON u.id = s.user_id
        $where ORDER BY {$sortMap[$sort]} $dir LIMIT ? OFFSET ?";
$stmt = $conn->prepare($sql);
$stmt->bind_param('sssii', $like, $like, $like, $perPage, $offset);
$stmt->execute();
$rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

// ================= PAGE LAYOUT =================
$pageTitle  = 'Students';
$role       = $_SESSION['role'];
$activePage = 'students';
$userName   = $_SESSION['name'];
$userRole   = $_SESSION['role'];
$withLayout = true;
$deleteWarning = 'Their login account, enrolments and all attendance records will also be deleted.';

require_once '../includes/header.php';
require_once '../includes/sidebar.php';
require_once '../includes/navbar.php';
show_flash();
?>
<div class="card-box">
  <div class="toolbar">
    <form method="GET" class="d-flex gap-2 search-box w-100">
      <input type="hidden" name="sort" value="<?= e($sort) ?>">
      <input type="hidden" name="dir" value="<?= e($dir) ?>">
      <input type="search" name="q" class="form-control" placeholder="Search name, email or roll no..." value="<?= e($search) ?>">
      <button class="btn btn-light" type="submit"><i class="fa-solid fa-magnifying-glass"></i></button>
    </form>
    <button class="btn btn-primary-grad" data-bs-toggle="modal" data-bs-target="#formModal">
      <i class="fa-solid fa-plus me-1"></i>Add Student
    </button>
  </div>

  <?php if (!$rows): ?>
    <div class="empty-state"><i class="fa-solid fa-user-graduate d-block"></i>
      <?= $search !== '' ? 'No students match your search.' : 'No students yet. Click "Add Student" to create one.' ?>
    </div>
  <?php else: ?>
  <div class="table-responsive">
    <table class="table table-modern">
      <thead><tr>
        <th><?= sort_th('name', 'Student', $sort, $dir) ?></th>
        <th><?= sort_th('roll_no', 'Roll No', $sort, $dir) ?></th>
        <th><?= sort_th('course', 'Course', $sort, $dir) ?></th>
        <th><?= sort_th('semester', 'Sem', $sort, $dir) ?></th>
        <th><?= sort_th('attendance', 'Attendance', $sort, $dir) ?></th>
        <th class="text-end">Actions</th>
      </tr></thead>
      <tbody>
      <?php foreach ($rows as $r):
          $total = (int)$r['total'];
          $pct   = calc_percentage((int)$r['present'], $total);
      ?>
        <tr>
          <td><div class="d-flex align-items-center gap-2">
            <div class="mini-avatar"><?= e(strtoupper(substr($r['name'], 0, 1))) ?></div>
            <div><div class="fw-semibold"><?= e($r['name']) ?></div><div class="text-muted small"><?= e($r['email']) ?></div></div>
          </div></td>
          <td><?= e($r['roll_no']) ?></td>
          <td><?= e($r['course']) ?></td>
          <td><?= e($r['semester']) ?></td>
          <td>
            <?php if ($total === 0): ?>
              <span class="text-muted small">No classes yet</span>
            <?php else: ?>
              <?= $pct ?>%
              <?php if ($pct < LOW_ATTENDANCE_THRESHOLD): ?><span class="badge-status badge-low ms-1">Low</span><?php endif; ?>
            <?php endif; ?>
          </td>
          <td class="text-end">
            <button class="btn-action" title="Edit" data-bs-toggle="modal" data-bs-target="#formModal"
                    data-record="<?= e(json_encode(['id' => $r['id'], 'name' => $r['name'], 'email' => $r['email'], 'roll_no' => $r['roll_no'],
                                                    'course' => $r['course'], 'semester' => $r['semester'], 'phone' => $r['phone']])) ?>">
              <i class="fa-solid fa-pen"></i></button>
            <button class="btn-action danger" title="Delete" data-bs-toggle="modal" data-bs-target="#deleteModal"
                    data-id="<?= (int)$r['id'] ?>" data-name="<?= e($r['name']) ?>">
              <i class="fa-solid fa-trash"></i></button>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <div class="text-muted small mt-2">Showing <?= count($rows) ?> of <?= $totalRows ?> student(s)</div>
  <?php render_pagination($page, $pages); ?>
  <?php endif; ?>
</div>

<!-- Add / Edit modal -->
<div class="modal fade" id="formModal" tabindex="-1" aria-hidden="true" data-entity="Student">
  <div class="modal-dialog modal-dialog-centered modal-lg">
    <form method="POST" class="modal-content">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="add">
      <input type="hidden" name="id" value="">
      <div class="modal-header border-0"><h5 class="modal-title"></h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body">
        <div class="row g-3">
          <div class="col-md-6"><label class="form-label fw-semibold">Full Name</label>
            <input type="text" name="name" class="form-control" maxlength="100" required></div>
          <div class="col-md-6"><label class="form-label fw-semibold">Email</label>
            <input type="email" name="email" class="form-control" maxlength="100" required></div>
          <div class="col-md-4"><label class="form-label fw-semibold">Roll Number</label>
            <input type="text" name="roll_no" class="form-control" placeholder="CS2209" maxlength="20" required></div>
          <div class="col-md-4"><label class="form-label fw-semibold">Course</label>
            <input type="text" name="course" class="form-control" value="BTech CSE" maxlength="50" required></div>
          <div class="col-md-4"><label class="form-label fw-semibold">Semester</label>
            <select name="semester" class="form-select" required>
              <?php for ($i = 1; $i <= 8; $i++): ?><option value="<?= $i ?>"><?= $i ?></option><?php endfor; ?>
            </select></div>
          <div class="col-md-6"><label class="form-label fw-semibold">Phone (optional)</label>
            <input type="text" name="phone" class="form-control" placeholder="10 digits" maxlength="10"></div>
          <div class="col-md-6"><label class="form-label fw-semibold">Password
              <span class="text-muted fw-normal small d-none" data-edit-only>(leave blank to keep current)</span></label>
            <input type="password" name="password" class="form-control" minlength="6" autocomplete="new-password"></div>
        </div>
      </div>
      <div class="modal-footer border-0">
        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" class="btn btn-primary-grad">Save</button>
      </div>
    </form>
  </div>
</div>

<?php require_once '../includes/delete_modal.php'; ?>
<?php require_once '../includes/footer.php'; ?>