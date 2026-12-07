<?php
require_once __DIR__ . '/includes/auth.php';

// Already logged in? Go straight to the dashboard.
if (is_logged_in()) {
    header('Location: ' . dashboard_url($_SESSION['role']));
    exit;
}

$error = '';
$email = '';

// CSRF token: proves the form was submitted from our own page
if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email    = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $token    = $_POST['csrf'] ?? '';

    if (!hash_equals($_SESSION['csrf'], $token)) {
        $error = 'Session expired. Please try again.';
    } elseif ($email === '' || $password === '') {
        $error = 'Please enter both email and password.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email address.';
    } else {
        // Prepared statement: the email is sent separately from the SQL (stops SQL injection)
        $stmt = $conn->prepare('SELECT id, name, password, role FROM users WHERE email = ?');
        $stmt->bind_param('s', $email);
        $stmt->execute();
        $user = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if ($user && password_verify($password, $user['password'])) {
            session_regenerate_id(true);   // new session ID after login (prevents session fixation)

            // Find the student/teacher profile id (used for attendance in Phase 5)
            $profileId = null;
            if ($user['role'] === 'teacher' || $user['role'] === 'student') {
                $table = $user['role'] === 'teacher' ? 'teachers' : 'students';
                $stmt = $conn->prepare("SELECT id FROM $table WHERE user_id = ?");
                $stmt->bind_param('i', $user['id']);
                $stmt->execute();
                $row = $stmt->get_result()->fetch_assoc();
                $stmt->close();
                $profileId = $row['id'] ?? null;
            }

            $_SESSION['user_id']    = (int)$user['id'];
            $_SESSION['name']       = $user['name'];
            $_SESSION['role']       = $user['role'];
            $_SESSION['profile_id'] = $profileId;
            $_SESSION['csrf']       = bin2hex(random_bytes(32));

            header('Location: ' . dashboard_url($user['role']));
            exit;
        }
        // Same message for "no such email" and "wrong password" so attackers learn nothing
        $error = 'Invalid email or password.';
    }
}

$loggedOut = (($_GET['msg'] ?? '') === 'loggedout');

$pageTitle = 'Login';
$bodyClass = 'auth-page';
require_once __DIR__ . '/includes/header.php';
?>
<div class="auth-wrapper">

  <div class="auth-hero d-none d-lg-flex">
    <div class="brand p-0"><span class="brand-icon"><i class="fa-solid fa-user-check"></i></span> AttendEase</div>
    <h1>Smart Student Attendance &amp; Analytics</h1>
    <p>Mark attendance, track percentages and spot low-attendance students, all in one place.</p>
    <ul>
      <li><i class="fa-solid fa-circle-check"></i>Role-based access for Admin, Teacher and Student</li>
      <li><i class="fa-solid fa-circle-check"></i>Automatic 75% attendance monitoring</li>
      <li><i class="fa-solid fa-circle-check"></i>Reports with CSV export</li>
    </ul>
  </div>

  <div class="auth-form-side">
    <div class="auth-card">
      <h2>Welcome back</h2>
      <p class="text-muted mb-4">Sign in to your AttendEase account</p>

      <?php if ($error): ?>
        <div class="alert alert-danger alert-auto"><i class="fa-solid fa-circle-exclamation me-2"></i><?= e($error) ?></div>
      <?php elseif ($loggedOut): ?>
        <div class="alert alert-success alert-auto"><i class="fa-solid fa-circle-check me-2"></i>You have been logged out.</div>
      <?php endif; ?>

      <form method="POST" action="login.php" novalidate>
        <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">

        <div class="mb-3">
          <label class="form-label fw-semibold" for="email">Email</label>
          <div class="input-group">
            <span class="input-group-text"><i class="fa-solid fa-envelope"></i></span>
            <input type="email" class="form-control" id="email" name="email" placeholder="you@example.com"
                   value="<?= e($email) ?>" required>
          </div>
        </div>

        <div class="mb-4">
          <label class="form-label fw-semibold" for="password">Password</label>
          <div class="input-group">
            <span class="input-group-text"><i class="fa-solid fa-lock"></i></span>
            <input type="password" class="form-control" id="password" name="password" placeholder="Enter your password" required>
            <button class="btn btn-outline-secondary" type="button" id="togglePassword" aria-label="Show password">
              <i class="fa-solid fa-eye"></i>
            </button>
          </div>
        </div>

        <button type="submit" class="btn btn-primary-grad w-100 mb-4">Sign In</button>
      </form>

      <div class="demo-box">
        <strong>Demo accounts</strong> (password: <code>password</code>)<br>
        admin@attendease.com · rajesh@attendease.com · aarav@attendease.com
      </div>
    </div>
  </div>

</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>