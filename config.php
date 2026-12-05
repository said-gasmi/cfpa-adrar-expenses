<?php
// Settings can be overridden in config.local.php (not committed) or via environment variables.
$appConfig = [
    'db_host' => 'localhost',
    'db_name' => 'cfpa_adrar_expenses',
    'db_user' => 'root',
    'db_pass' => '',
    'debug'   => false,
];

$localConfigFile = __DIR__ . '/config.local.php';
if (is_file($localConfigFile)) {
    $appConfig = array_merge($appConfig, (array)require $localConfigFile);
}

foreach (['db_host', 'db_name', 'db_user', 'db_pass', 'debug'] as $key) {
    $envVal = getenv('CFPA_' . strtoupper($key));
    if ($envVal !== false) {
        $appConfig[$key] = $envVal;
    }
}

if (!defined('APP_DEBUG')) {
    define('APP_DEBUG', filter_var($appConfig['debug'], FILTER_VALIDATE_BOOLEAN));
}

error_reporting(E_ALL);
ini_set('display_errors', APP_DEBUG ? '1' : '0');
ini_set('display_startup_errors', APP_DEBUG ? '1' : '0');
ini_set('log_errors', '1');

try {
    $pdo = new PDO(
        "mysql:host={$appConfig['db_host']};dbname={$appConfig['db_name']};charset=utf8mb4",
        $appConfig['db_user'],
        $appConfig['db_pass'],
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );
} catch (PDOException $e) {
    error_log('DB connection failed: ' . $e->getMessage());
    http_response_code(500);
    die("خطأ في الاتصال بقاعدة البيانات." . (APP_DEBUG ? ' ' . htmlspecialchars($e->getMessage()) : ''));
}
unset($appConfig);
