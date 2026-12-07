<?php
require_once __DIR__ . '/includes/auth.php';

header('Location: ' . (is_logged_in() ? dashboard_url($_SESSION['role']) : BASE_URL . 'login.php'));
exit;