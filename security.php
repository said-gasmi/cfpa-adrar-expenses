<?php
// Included by every page right after config.php: session, security headers, CSRF and login guard.
// Pages that must be reachable without login define PUBLIC_PAGE before including this file.

const SESSION_IDLE_TIMEOUT = 7200;
const LOGIN_MAX_ATTEMPTS = 5;
const LOGIN_LOCK_MINUTES = 15;
const LOGIN_DUMMY_HASH = '$2y$10$/HSIwj.WRHIo9X8C9s.J3OJe7aXG2jACuPuBPGAmSOjRluRhA9qW2';

if (session_status() !== PHP_SESSION_ACTIVE) {
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.gc_maxlifetime', (string)SESSION_IDLE_TIMEOUT);
    session_name('cfpa_session');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Strict',
        'secure'   => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    ]);
    session_start();
}

header('X-Frame-Options: SAMEORIGIN');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');

function e($value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function error_detail(Throwable $e): string {
    error_log(get_class($e) . ': ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
    return APP_DEBUG ? ' (' . $e->getMessage() . ')' : '';
}

function csrf_token(): string {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string {
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function verify_csrf(): void {
    $sent = (string)($_POST['csrf_token'] ?? '');
    if ($sent === '' || !hash_equals(csrf_token(), $sent)) {
        http_response_code(400);
        die('انتهت صلاحية الطلب أو أنه غير صالح. يرجى تحديث الصفحة والمحاولة مجدداً.');
    }
}

function ensure_users_table(PDO $pdo): void {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `users` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `username` VARCHAR(100) NOT NULL UNIQUE,
            `password_hash` VARCHAR(255) NOT NULL,
            `failed_attempts` INT NOT NULL DEFAULT 0,
            `locked_until` DATETIME NULL,
            `last_login_at` DATETIME NULL,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
}

function current_user(): ?array {
    return $_SESSION['user'] ?? null;
}

function login_user(array $user): void {
    session_regenerate_id(true);
    $_SESSION['user'] = ['id' => (int)$user['id'], 'username' => $user['username']];
    $_SESSION['last_activity'] = time();
}

function logout_user(): void {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
}

function require_login(): void {
    $user = current_user();
    $idle = time() - (int)($_SESSION['last_activity'] ?? 0);
    if (!$user || $idle > SESSION_IDLE_TIMEOUT) {
        if ($user) {
            logout_user();
        }
        header('Location: login.php');
        exit;
    }
    $_SESSION['last_activity'] = time();
}

if (!defined('PUBLIC_PAGE')) {
    require_login();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
}
