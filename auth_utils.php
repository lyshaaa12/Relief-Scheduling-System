<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

const SESSION_IDLE_TIMEOUT = 1800;

function endSession() {
    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
    }

    session_destroy();
}

function refreshSessionActivity() {
    if (!isset($_SESSION['user_id'])) {
        return;
    }

    $lastActivity = $_SESSION['last_activity'] ?? time();
    if ((time() - $lastActivity) > SESSION_IDLE_TIMEOUT) {
        endSession();
        header("Location: index.php?timeout=1");
        exit();
    }

    $_SESSION['last_activity'] = time();
}

function requireLogin() {
    refreshSessionActivity();

    if (!isset($_SESSION['user_id'])) {
        header("Location: index.php");
        exit();
    }
}

function requireRole($roles) {
    requireLogin();
    $roles = (array)$roles;
    $userRole = $_SESSION['role'] ?? '';

    if (!in_array($userRole, $roles, true)) {
        $fallback = [
            'Teacher' => 'dashboard.php',
            'Principal' => 'principal_dashboard.php',
            'Administrator' => 'admin_dashboard.php',
            'Admin' => 'admin_dashboard.php',
        ];
        header("Location: " . ($fallback[$userRole] ?? 'index.php'));
        exit();
    }
}

function csrfToken() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

function csrfInput() {
    return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars(csrfToken(), ENT_QUOTES, 'UTF-8') . '">';
}

function verifyCsrfToken($token) {
    return is_string($token) && isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

function requireValidCsrf() {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        http_response_code(403);
        exit('Invalid request. Please go back and try again.');
    }
}
