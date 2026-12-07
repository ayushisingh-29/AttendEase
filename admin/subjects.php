<?php
require_once '../includes/auth.php';
require_role('admin');

// ================= HANDLE FORM SUBMISSIONS =================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_valid()) {
        set_flash('error', 'Session expired. Please try again.');
        header('Location: subjects.php'); exit;
    }
    $action = $_POST['action'] ?? '';
    $id     = (int)($_POST['id'] ?? 0);

    if ($action === 'delete') {
        $stmt = $conn->prepare('DELETE FROM subjects WHERE id = ?');
        $stmt->bind_param('i', $id);
        $stmt->execute();
        set_flash('success', $stmt->affected_rows ? 'Subject deleted.' : 'Subject not found.');
    } elseif ($action === 'add' || $action === 'edit') {
        $code     = strtoupper(trim($_POST['subject_code'] ?? ''));
        $name     = trim($_POST['subject_name'] ?? '');
        $semester = (int)($_POST['semester'] ?? 0);

        // ---- validation ----
        $errors = [];
        if (!preg_match('/^[A-Z0-9]{3,20}$/', $code)) $errors[] = 'Subject code must be 3-20 letters/numbers.';
        if ($name === '' || strlen($name) > 100)      $errors[] = 'Subject name is required (max 100 characters).';
        if ($semester < 1 || $semester > 8)           $errors[] = 'Semester must be between 1 and 8.';

        if (!$errors) {   // duplicate code check (ignores the subject being edited)
            $stmt = $conn->prepare('SELECT id FROM subjects WHERE subject_code = ? AND id <> ?');
            $stmt->bind_param('si', $code, $id);
            $stmt->execute();
            if ($stmt->get_result()->num_rows) $errors[] = 'That subject code already exists.';
        }

        if ($errors) {
            set_flash('error', implode(' ', $errors));
        } elseif ($action === 'add') {
            $stmt = $conn->prepare('INSERT INTO subjects (subject_code, subject_name, semester) VALUES (?, ?, ?)');
            $stmt->bind_param('ssi', $code, $name, $semester);
            $stmt->execute();
            $newId = $conn->insert_id;
            // Auto-enrol all existing students of that semester
            $stmt = $conn->prepare('INSERT IGNORE INTO student_subjects (student_id, subject_id) SELECT id, ? FROM students WHERE semester = ?');
            $stmt->bind_param('ii', $newId, $semester);
            $stmt->execute();
            set_flash('success', "Subject added. {$stmt->affected_rows} student(s) of semester $semester enrolled automatically.");
        } else {
            $stmt = $conn->prepare('UPDATE subjects SET subject_code = ?, subject_name = ?, semester = ? WHERE id = ?');
            $stmt->bind_param('ssii', $code, $name, $semester, $id);
            $stmt->execute();
            set_flash('success', 'Subject updated.');
        }
    }
    header('Location: subjects.php'); exit;
}

// ================= LIST: SEARCH + SORT + PAGINATION =================
$search  = trim($_GET['q'] ?? '');
$sortMap = ['code' => 'sub.subject_code', 'name' => 'sub.subject_name', 'semester' => 'sub.semester'];
$sort    = array_key_exists($_GET['sort'] ?? '', $sortMap) ? $_GET['sort'] : 'code';
$dir     = (($_GET['dir'] ?? 'asc') === 'desc') ? 'desc' : 'asc';
$page    = max(1, (int)($_GET['page'] ?? 1));
$perPage = 8;
$like    = '%' . $search . '%';

$stmt = $conn->prepare('SELECT COUNT(*) AS c FROM subjects sub WHERE sub.subject_code LIKE ? OR sub.subject_name LIKE ?');
$stmt->bind_param('ss', $like, $like);
$stmt->execute();
$totalRows = (int)$stmt->get_result()->fetch_assoc()['c'];
$pages  = max(1, (int)ceil($totalRows / $perPage));
$page   = min($page, $pages);
$offset = ($page - 1) * $perPage;

$sql = "SELECT sub.id, sub.subject_code, sub.subject_name, sub.semester,
          (SELECT COUNT(*) FROM teacher_subjects ts WHERE ts.subject_id = sub.id) AS teachers,
          (SELECT COUNT(*) FROM student_subjects ss WHERE ss.subject_id = sub.id) AS students
        FROM subjects sub
        WHERE sub.subject_code LIKE ? OR sub.subject_name LIKE ?
        ORDER BY {$sortMap[$sort]} $dir
        LIMIT ? OFFSET ?";
$stmt = $conn->prepare($sql);
$stmt->bind_param('ssii', $like, $like, $perPage, $offset);
$stmt->execute();
$rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

// ================= PAGE LAYOUT =================
$pageTitle  = 'Subjects';
$role       = $_SESSION['role'];
$activePage = 'subjects';
$userName   = $_SESSION['name'];
$userRole   = $_SESSION['role'];
$withLayout = true;
$deleteWarning = 'Teacher assignments, enrolments and attendance records of this subject will also be deleted.';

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
      <input type="search" name="q" class="form-control" placeholder="Search code or name..." value="<?= e($search) ?>">
      <button class="btn btn-light" type="submit"><i class="fa-solid fa-magnifying-glass"></i></button>
    </form>
    <button class="btn btn-primary-grad" data-bs-toggle="modal" data-bs-target="#formModal">
      <i class="fa-solid fa-plus me-1"></i>Add Subject
    </button>
  </div>

  <?php if (!$rows): ?>
    <div class="empty-state"><i class="fa-solid fa-book-open d-block"></i>
      <?= $search !== '' ? 'No subjects match your search.' : 'No subjects yet. Click "Add Subject" to create one.' ?>
    </div>
  <?php else: ?>
  <div class="table-responsive">
    <table class="table table-modern">
      <thead><tr>
        <th><?= sort_th('code', 'Code', $sort, $dir) ?></th>
        <th><?= sort_th('name', 'Subject Name', $sort, $dir) ?></th>
        <th><?= sort_th('semester', 'Semester', $sort, $dir) ?></th>
        <th>Teachers</th><th>Students</th><th class="text-end">Actions</th>
      </tr></thead>
      <tbody>
      <?php foreach ($rows as $r): ?>
        <tr>
          <td><strong><?= e($r['subject_code']) ?></strong></td>
          <td><?= e($r['subject_name']) ?></td>
          <td><?= e($r['semester']) ?></td>
          <td><?= (int)$r['teachers'] ?></td>
          <td><?= (int)$r['students'] ?></td>
          <td class="text-end">
            <button class="btn-action" title="Edit" data-bs-toggle="modal" data-bs-target="#formModal"
                    data-record="<?= e(json_encode(['id' => $r['id'], 'subject_code' => $r['subject_code'], 'subject_name' => $r['subject_name'], 'semester' => $r['semester']])) ?>">
              <i class="fa-solid fa-pen"></i></button>
            <button class="btn-action danger" title="Delete" data-bs-toggle="modal" data-bs-target="#deleteModal"
                    data-id="<?= (int)$r['id'] ?>" data-name="<?= e($r['subject_name']) ?>">
              <i class="fa-solid fa-trash"></i></button>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <div class="text-muted small mt-2">Showing <?= count($rows) ?> of <?= $totalRows ?> subject(s)</div>
  <?php render_pagination($page, $pages); ?>
  <?php endif; ?>
</div>

<!-- Add / Edit modal -->
<div class="modal fade" id="formModal" tabindex="-1" aria-hidden="true" data-entity="Subject">
  <div class="modal-dialog modal-dialog-centered">
    <form method="POST" class="modal-content">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="add">
      <input type="hidden" name="id" value="">
      <div class="modal-header border-0"><h5 class="modal-title"></h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body">
        <div class="mb-3"><label class="form-label fw-semibold">Subject Code</label>
          <input type="text" name="subject_code" class="form-control" placeholder="e.g. CS506" maxlength="20" required></div>
        <div class="mb-3"><label class="form-label fw-semibold">Subject Name</label>
          <input type="text" name="subject_name" class="form-control" maxlength="100" required></div>
        <div class="mb-1"><label class="form-label fw-semibold">Semester</label>
          <select name="semester" class="form-select" required>
            <?php for ($i = 1; $i <= 8; $i++): ?><option value="<?= $i ?>"><?= $i ?></option><?php endfor; ?>
          </select></div>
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