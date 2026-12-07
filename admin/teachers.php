<?php
require_once '../includes/auth.php';
require_role('admin');

// ================= HANDLE FORM SUBMISSIONS =================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_valid()) {
        set_flash('error', 'Session expired. Please try again.');
        header('Location: teachers.php'); exit;
    }
    $action = $_POST['action'] ?? '';
    $id     = (int)($_POST['id'] ?? 0);   // teachers.id

    // Find the login account (users.id) that belongs to this teacher
    $userId = 0;
    if ($id > 0) {
        $stmt = $conn->prepare('SELECT user_id FROM teachers WHERE id = ?');
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $userId = (int)($stmt->get_result()->fetch_assoc()['user_id'] ?? 0);
    }

    if ($action === 'delete') {
        if ($userId) {
            // Cascades to teachers + teacher_subjects. Attendance they marked is kept (marked_by becomes NULL).
            $stmt = $conn->prepare('DELETE FROM users WHERE id = ?');
            $stmt->bind_param('i', $userId);
            $stmt->execute();
            set_flash('success', 'Teacher deleted.');
        } else {
            set_flash('error', 'Teacher not found.');
        }
    } elseif ($action === 'add' || $action === 'edit') {
        $name       = trim($_POST['name'] ?? '');
        $email      = trim($_POST['email'] ?? '');
        $department = trim($_POST['department'] ?? '');
        $phone      = trim($_POST['phone'] ?? '');
        $password   = $_POST['password'] ?? '';

        // ---- validation ----
        $errors = [];
        if ($name === '' || strlen($name) > 100)            $errors[] = 'Name is required.';
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 100) $errors[] = 'Enter a valid email.';
        if ($department === '' || strlen($department) > 80) $errors[] = 'Department is required.';
        if ($phone !== '' && !preg_match('/^[0-9]{10}$/', $phone)) $errors[] = 'Phone must be 10 digits.';
        if ($action === 'add' && strlen($password) < 6)    $errors[] = 'Password must be at least 6 characters.';
        if ($action === 'edit' && $password !== '' && strlen($password) < 6) $errors[] = 'New password must be at least 6 characters.';
        if ($action === 'edit' && !$userId)                 $errors[] = 'Teacher not found.';

        if (!$errors) {   // duplicate email (ignoring the record being edited)
            $stmt = $conn->prepare('SELECT id FROM users WHERE email = ? AND id <> ?');
            $stmt->bind_param('si', $email, $userId);
            $stmt->execute();
            if ($stmt->get_result()->num_rows) $errors[] = 'That email is already registered.';
        }

        if ($errors) {
            set_flash('error', implode(' ', $errors));
        } else {
            $phoneVal = $phone === '' ? null : $phone;
            try {
                $conn->begin_transaction();

                if ($action === 'add') {
                    $hash = password_hash($password, PASSWORD_DEFAULT);
                    $stmt = $conn->prepare("INSERT INTO users (name, email, password, role) VALUES (?, ?, ?, 'teacher')");
                    $stmt->bind_param('sss', $name, $email, $hash);
                    $stmt->execute();
                    $newUserId = $conn->insert_id;

                    $stmt = $conn->prepare('INSERT INTO teachers (user_id, department, phone) VALUES (?, ?, ?)');
                    $stmt->bind_param('iss', $newUserId, $department, $phoneVal);
                    $stmt->execute();
                    $msg = 'Teacher added. Use "Assign Subjects" to give them subjects.';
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
                    $stmt = $conn->prepare('UPDATE teachers SET department = ?, phone = ? WHERE id = ?');
                    $stmt->bind_param('ssi', $department, $phoneVal, $id);
                    $stmt->execute();
                    $msg = 'Teacher updated.';
                }
                $conn->commit();
                set_flash('success', $msg);
            } catch (mysqli_sql_exception $ex) {
                $conn->rollback();
                set_flash('error', 'Could not save the teacher. Please try again.');
            }
        }
    }
    header('Location: teachers.php'); exit;
}

// ================= LIST: SEARCH + SORT + PAGINATION =================
$search  = trim($_GET['q'] ?? '');
$sortMap = ['name' => 'u.name', 'department' => 't.department', 'subjects' => 'subjects'];
$sort    = array_key_exists($_GET['sort'] ?? '', $sortMap) ? $_GET['sort'] : 'name';
$dir     = (($_GET['dir'] ?? 'asc') === 'desc') ? 'desc' : 'asc';
$page    = max(1, (int)($_GET['page'] ?? 1));
$perPage = 8;
$like    = '%' . $search . '%';

$where = 'WHERE (u.name LIKE ? OR u.email LIKE ? OR t.department LIKE ?)';
$stmt  = $conn->prepare("SELECT COUNT(*) AS c FROM teachers t JOIN users u ON u.id = t.user_id $where");
$stmt->bind_param('sss', $like, $like, $like);
$stmt->execute();
$totalRows = (int)$stmt->get_result()->fetch_assoc()['c'];
$pages  = max(1, (int)ceil($totalRows / $perPage));
$page   = min($page, $pages);
$offset = ($page - 1) * $perPage;

$sql = "SELECT t.id, t.department, t.phone, u.name, u.email,
          (SELECT COUNT(*) FROM teacher_subjects ts WHERE ts.teacher_id = t.id) AS subjects
        FROM teachers t JOIN users u ON u.id = t.user_id
        $where ORDER BY {$sortMap[$sort]} $dir LIMIT ? OFFSET ?";
$stmt = $conn->prepare($sql);
$stmt->bind_param('sssii', $like, $like, $like, $perPage, $offset);
$stmt->execute();
$rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

// ================= PAGE LAYOUT =================
$pageTitle  = 'Teachers';
$role       = $_SESSION['role'];
$activePage = 'teachers';
$userName   = $_SESSION['name'];
$userRole   = $_SESSION['role'];
$withLayout = true;
$deleteWarning = 'Their login account and subject assignments will also be deleted. Attendance they marked is kept.';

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
      <input type="search" name="q" class="form-control" placeholder="Search name, email or department..." value="<?= e($search) ?>">
      <button class="btn btn-light" type="submit"><i class="fa-solid fa-magnifying-glass"></i></button>
    </form>
    <button class="btn btn-primary-grad" data-bs-toggle="modal" data-bs-target="#formModal">
      <i class="fa-solid fa-plus me-1"></i>Add Teacher
    </button>
  </div>

  <?php if (!$rows): ?>
    <div class="empty-state"><i class="fa-solid fa-chalkboard-user d-block"></i>
      <?= $search !== '' ? 'No teachers match your search.' : 'No teachers yet. Click "Add Teacher" to create one.' ?>
    </div>
  <?php else: ?>
  <div class="table-responsive">
    <table class="table table-modern">
      <thead><tr>
        <th><?= sort_th('name', 'Teacher', $sort, $dir) ?></th>
        <th><?= sort_th('department', 'Department', $sort, $dir) ?></th>
        <th>Phone</th>
        <th><?= sort_th('subjects', 'Subjects', $sort, $dir) ?></th>
        <th class="text-end">Actions</th>
      </tr></thead>
      <tbody>
      <?php foreach ($rows as $r): ?>
        <tr>
          <td><div class="d-flex align-items-center gap-2">
            <div class="mini-avatar"><?= e(strtoupper(substr($r['name'], 0, 1))) ?></div>
            <div><div class="fw-semibold"><?= e($r['name']) ?></div><div class="text-muted small"><?= e($r['email']) ?></div></div>
          </div></td>
          <td><?= e($r['department']) ?></td>
          <td><?= $r['phone'] ? e($r['phone']) : '<span class="text-muted">—</span>' ?></td>
          <td><?= (int)$r['subjects'] ?></td>
          <td class="text-end">
            <button class="btn-action" title="Edit" data-bs-toggle="modal" data-bs-target="#formModal"
                    data-record="<?= e(json_encode(['id' => $r['id'], 'name' => $r['name'], 'email' => $r['email'],
                                                    'department' => $r['department'], 'phone' => $r['phone']])) ?>">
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
  <div class="text-muted small mt-2">Showing <?= count($rows) ?> of <?= $totalRows ?> teacher(s)</div>
  <?php render_pagination($page, $pages); ?>
  <?php endif; ?>
</div>

<!-- Add / Edit modal -->
<div class="modal fade" id="formModal" tabindex="-1" aria-hidden="true" data-entity="Teacher">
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
          <div class="col-md-6"><label class="form-label fw-semibold">Department</label>
            <input type="text" name="department" class="form-control" placeholder="Computer Science" maxlength="80" required></div>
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