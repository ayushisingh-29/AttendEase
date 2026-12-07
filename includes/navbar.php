<?php
$pageTitle = $pageTitle ?? 'Dashboard';
$userName  = $userName ?? 'Guest';
$userRole  = $userRole ?? ($role ?? '');
$initial   = strtoupper(substr($userName, 0, 1));

// Real notification data (needs the page to have loaded auth.php, which every protected page does)
$notif = (isset($conn, $_SESSION['role']))
    ? notification_info($conn, $_SESSION['role'], (int)($_SESSION['profile_id'] ?? 0))
    : ['count' => 0, 'items' => [], 'link' => '#', 'heading' => 'Notifications'];
?>
  <div class="main-area">
    <header class="topbar">
      <div class="d-flex align-items-center gap-3">
        <button class="btn-icon d-lg-none" id="sidebarToggle" aria-label="Toggle menu">
          <i class="fa-solid fa-bars"></i>
        </button>
        <h1 class="page-title"><?= htmlspecialchars($pageTitle) ?></h1>
      </div>

      <div class="d-flex align-items-center gap-3">
        <div class="dropdown">
          <button class="btn-icon position-relative" data-bs-toggle="dropdown" aria-label="Notifications">
            <i class="fa-solid fa-bell"></i>
            <?php if ($notif['count'] > 0): ?><span class="bell-badge"><?= (int)$notif['count'] ?></span><?php endif; ?>
          </button>
          <div class="dropdown-menu dropdown-menu-end notif-menu p-0">
            <div class="notif-head"><?= e($notif['heading']) ?></div>
            <?php if (!$notif['items']): ?>
              <div class="notif-item text-muted">Nothing needs your attention.</div>
            <?php else: foreach ($notif['items'] as [$title, $sub]): ?>
              <div class="notif-item"><?= e($title) ?><small><?= e($sub) ?></small></div>
            <?php endforeach; endif; ?>
            <?php if ($notif['count'] > 0): ?>
              <a class="d-block text-center py-2 small fw-semibold text-decoration-none" href="<?= e($notif['link']) ?>">
                View all (<?= (int)$notif['count'] ?>)</a>
            <?php endif; ?>
          </div>
        </div>

        <div class="user-box">
          <div class="avatar"><?= htmlspecialchars($initial) ?></div>
          <div class="d-none d-sm-block lh-sm">
            <div class="user-name"><?= htmlspecialchars($userName) ?></div>
            <span class="role-pill"><?= htmlspecialchars(ucfirst($userRole)) ?></span>
          </div>
        </div>
      </div>
    </header>
    <main class="content">