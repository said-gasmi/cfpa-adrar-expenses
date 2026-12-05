<?php
// Command-line only: php tools/create_user.php <username>
// Creates a user, or resets the password if the user already exists.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

chdir(dirname(__DIR__));
require_once 'config.php';

$username = trim((string)($argv[1] ?? ''));
if ($username === '') {
    fwrite(STDERR, "Usage: php tools/create_user.php <username>\n");
    exit(1);
}

fwrite(STDOUT, "Password: ");
$password = rtrim((string)fgets(STDIN), "\r\n");
if (mb_strlen($password) < 8) {
    fwrite(STDERR, "Password must be at least 8 characters.\n");
    exit(1);
}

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

$stmt = $pdo->prepare("
    INSERT INTO users (username, password_hash) VALUES (?, ?)
    ON DUPLICATE KEY UPDATE password_hash = VALUES(password_hash), failed_attempts = 0, locked_until = NULL
");
$stmt->execute([$username, password_hash($password, PASSWORD_DEFAULT)]);
fwrite(STDOUT, "User '$username' saved.\n");
