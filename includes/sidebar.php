<?php
// Each page sets $role and $activePage before including this file.
// (In Phase 4, $role will come from the login session.)
$role = $role ?? 'admin';
$activePage = $activePage ?? '';

// [key, label, icon, link]
$menus = [
  'admin' => [
    ['dashboard',  'Dashboard',  'fa-gauge-high',      'admin/dashboard.php'],
    ['students',   'Students',   'fa-user-graduate',   'admin/students.php'],
    ['teachers',   'Teachers',   'fa-chalkboard-user', 'admin/teachers.php'],
    ['subjects',   'Subjects',   'fa-book-open',       'admin/subjects.php'],
        ['assign',     'Assign Subjects', 'fa-link',           'admin/assign_subjects.php'],
    ['attendance', 'Attendance', 'fa-calendar-check',  'admin/attendance.php'],
        ['low',        'Low Attendance', 'fa-triangle-exclamation', 'admin/low_attendance.php'],
    ['reports',    'Reports',    'fa-chart-column',    'admin/reports.php'],
    ['settings',   'Settings',   'fa-gear',            'admin/settings.php'],
  ],
  'teacher' => [
    ['dashboard',  'Dashboard',       'fa-gauge-high',        'teacher/dashboard.php'],
    ['subjects',   'My Subjects',     'fa-book-open',         'teacher/my_subjects.php'],
    ['mark',       'Mark Attendance', 'fa-clipboard-check',   'teacher/mark_attendance.php'],
    ['history',    'History',         'fa-clock-rotate-left', 'teacher/history.php'],
        ['low',        'Low Attendance', 'fa-triangle-exclamation', 'teacher/low_attendance.php'],
    ['reports',    'Reports',         'fa-chart-column',      'teacher/reports.php'],
  ],
  'student' => [
    ['dashboard',  'Dashboard',          'fa-gauge-high',        'student/dashboard.php'],
    ['history',    'Attendance History', 'fa-clock-rotate-left', 'student/history.php'],
  ],
];
$items = $menus[$role] ?? [];
?>
<div class="app-wrapper">
  <div class="sidebar-overlay" id="sidebarOverlay"></div>
  <aside class="sidebar" id="sidebar">
    <a href="<?= BASE_URL . htmlspecialchars($role) ?>/dashboard.php" class="brand">
      <span class="brand-icon"><i class="fa-solid fa-user-check"></i></span> AttendEase
    </a>

    <nav class="sidebar-nav">
      <?php foreach ($items as [$key, $label, $icon, $url]): ?>
        <a href="<?= BASE_URL . $url ?>" class="nav-link-item <?= $activePage === $key ? 'active' : '' ?>">
          <i class="fa-solid <?= $icon ?>"></i><span><?= $label ?></span>
        </a>
      <?php endforeach; ?>
    </nav>

    <a href="<?= BASE_URL ?>logout.php" class="nav-link-item logout-link">
      <i class="fa-solid fa-right-from-bracket"></i><span>Logout</span>
    </a>
  </aside>