<?php
require_once __DIR__ . '/includes/auth.php';

$_SESSION = [];                                   // clear all session data
if (ini_get('session.use_cookies')) {
    $p = session_get_cookie_params();
    setcookie(session_name(), '', time() - 3600, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
}
session_destroy();                                // destroy the session on the server

header('Location: ' . BASE_URL . 'login.php?msg=loggedout');
exit;