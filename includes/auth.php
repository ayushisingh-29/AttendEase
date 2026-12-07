<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/functions.php';

if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'path' => '/']);
    session_start();
}

const VALID_ROLES = ['admin', 'teacher', 'student'];

function is_logged_in(): bool {
    return isset($_SESSION['user_id'], $_SESSION['role']) && in_array($_SESSION['role'], VALID_ROLES, true);
}

function dashboard_url(string $role): string {
    return BASE_URL . (in_array($role, VALID_ROLES, true) ? $role : 'login') . '/dashboard.php';
}

// Call at the top of any protected page
function require_login(): void {
    if (!is_logged_in()) {
        header('Location: ' . BASE_URL . 'login.php');
        exit;
    }
}

// Call at the top of a page that only certain roles may open, e.g. require_role('admin')
function require_role(string ...$allowed): void {
    require_login();
    if (!in_array($_SESSION['role'], $allowed, true)) {
        // Wrong role: send the user back to their own dashboard
        header('Location: ' . dashboard_url($_SESSION['role']));
        exit;
    }
}