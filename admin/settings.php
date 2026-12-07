<?php
require_once '../includes/auth.php';
require_role('admin');
$userId = (int)$_SESSION['user_id'];

// ================= HANDLE FORMS =================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_valid()) {
        set_flash('error', 'Session expired. Please try again.');
    } else {
        $action = $_POST['action'] ?? '';

        if ($action === 'profile') {
            $name = trim($_POST['name'] ?? '');
            if ($name === '' || strlen($name) > 100) {
                set_flash('error', 'Name is required (max 100 characters).');
            } else {
                $stmt = $conn->prepare('UPDATE users SET name = ? WHERE id = ?');
                $stmt->bind_param('si', $name, $userId);
                $stmt->execute();
                $_SESSION['name'] = $name;
                set_flash('success', 'Profile updated.');
            }
        } elseif ($action === 'password') {
            $current = $_POST['current'] ?? '';
            $new     = $_POST['new'] ?? '';
            $confirm = $_POST['confirm'] ?? '';

            $stmt = $conn->prepare('SELECT password FROM users WHERE id = ?');
            $stmt->bind_param('i', $userId);
            $stmt->execute();
            $hash = $stmt->get_result()->fetch_assoc()['password'] ?? '';

            if (!password_verify($current, $hash)) {
                set_flash('error', 'Your current password is incorrect.');
            } elseif (strlen($new) < 6) {
                set_flash('error', 'New password must be at least 6 characters.');
            } elseif ($new !== $confirm) {
                set_flash('error', 'New password and confirmation do not match.');
            } else {
                $newHash = password_hash($new, PASSWORD_DEFAULT);
                $stmt = $conn->prepare('UPDATE users SET password = ? WHERE id = ?');
                $stmt->bind_param('si', $newHash, $userId);
                $stmt->execute();
                session_regenerate_id(true);
                set_flash('success', 'Password changed successfully.');
            }
        }
    }
    header('Location: settings.php'); exit;
}

// ================= LOAD DATA =================
$stmt = $conn->prepare('SELECT name, email, created_at FROM users WHERE id = ?');
$stmt->bind_param('i', $userId);
$stmt->execute();
$me = $stmt->get_result()->fetch_assoc();

$info = [
  ['Students',           db_value($conn, 'SELECT COUNT(*) FROM students')],
  ['Teachers',           db_value($conn, 'SELECT COUNT(*) FROM teachers')],
  ['Subjects',           db_value($conn, 'SELECT COUNT(*) FROM subjects')],
  ['Attendance records', db_value($conn, 'SELECT COUNT(*) FROM attendance')],
  ['Low-attendance threshold', LOW_ATTENDANCE_THRESHOLD . '% (set in includes/functions.php)'],
  ['PHP version',        phpversion()],
  ['Server time',        date('d M Y, h:i A') . ' (' . date_default_timezone_get() . ')'],
];

$pageTitle  = 'Settings';
$role       = $_SESSION['role'];
$activePage = 'settings';
$userName   = $_SESSION['name'];
$userRole   = $_SESSION['role'];
$withLayout = true;

require_once '../includes/header.php';
require_once '../includes/sidebar.php';
require_once '../includes/navbar.php';
show_flash();
?>
<div class="row g-3">
  <div class="col-lg-6">
    <div class="card-box mb-3">
      <h5><i class="fa-solid fa-user text-primary me-2"></i>My Profile</h5>
      <form method="POST">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="profile">
        <div class="mb-3"><label class="form-label fw-semibold">Full Name</label>
          <input type="text" name="name" class="form-control" maxlength="100" value="<?= e($me['name']) ?>" required></div>
        <div class="mb-3"><label class="form-label fw-semibold">Email (login ID)</label>
          <input type="email" class="form-control" value="<?= e($me['email']) ?>" disabled></div>
        <div class="text-muted small mb-3">Account created: <?= e(date('d M Y', strtotime($me['created_at']))) ?></div>
        <button class="btn btn-primary-grad" type="submit">Save Profile</button>
      </form>
    </div>

    <div class="card-box">
      <h5><i class="fa-solid fa-lock text-primary me-2"></i>Change Password</h5>
      <form method="POST" autocomplete="off">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="password">
        <div class="mb-3"><label class="form-label fw-semibold">Current password</label>
          <input type="password" name="current" class="form-control" required></div>
        <div class="mb-3"><label class="form-label fw-semibold">New password</label>
          <input type="password" name="new" class="form-control" minlength="6" required></div>
        <div class="mb-3"><label class="form-label fw-semibold">Confirm new password</label>
          <input type="password" name="confirm" class="form-control" minlength="6" required></div>
        <button class="btn btn-primary-grad" type="submit">Change Password</button>
      </form>
    </div>
  </div>

  <div class="col-lg-6">
    <div class="card-box">
      <h5><i class="fa-solid fa-server text-primary me-2"></i>System Information</h5>
      <table class="table table-modern mb-0">
        <tbody>
        <?php foreach ($info as [$k, $v]): ?>
          <tr><td class="text-muted"><?= e($k) ?></td><td class="fw-semibold"><?= e($v) ?></td></tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>
<?php require_once '../includes/footer.php'; ?>