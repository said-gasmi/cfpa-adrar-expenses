<?php
define('PUBLIC_PAGE', true);
require_once 'config.php';
require_once 'security.php';

if (current_user()) {
    header('Location: index.php');
    exit;
}

$error = '';
$msg = '';

try {
    ensure_users_table($pdo);
    $hasUsers = (int)$pdo->query("SELECT COUNT(*) FROM users")->fetchColumn() > 0;
} catch (Throwable $e) {
    $hasUsers = true;
    $error = "تعذر تهيئة جدول المستخدمين." . error_detail($e);
}

$remoteAddr = $_SERVER['REMOTE_ADDR'] ?? '';
$isLocalRequest = in_array($remoteAddr, ['127.0.0.1', '::1'], true);
$setupMode = !$hasUsers;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $error === '') {
    $username = trim((string)($_POST['username'] ?? ''));
    $password = (string)($_POST['password'] ?? '');

    if ($setupMode) {
        $confirm = (string)($_POST['password_confirm'] ?? '');
        if (!$isLocalRequest) {
            $error = "لإنشاء الحساب الأول افتح البرنامج من نفس الجهاز (localhost).";
        } elseif ($username === '' || mb_strlen($password) < 8) {
            $error = "يجب إدخال اسم مستخدم وكلمة مرور لا تقل عن 8 أحرف.";
        } elseif ($password !== $confirm) {
            $error = "كلمتا المرور غير متطابقتين.";
        } else {
            try {
                $stmt = $pdo->prepare("INSERT INTO users (username, password_hash) VALUES (?, ?)");
                $stmt->execute([$username, password_hash($password, PASSWORD_DEFAULT)]);
                login_user(['id' => (int)$pdo->lastInsertId(), 'username' => $username]);
                header('Location: index.php');
                exit;
            } catch (Throwable $e) {
                $error = "تعذر إنشاء الحساب." . error_detail($e);
            }
        }
    } else {
        $stmt = $pdo->prepare("SELECT * FROM users WHERE username = ?");
        $stmt->execute([$username]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        // Same message and timing for unknown, locked and wrong-password cases to avoid username enumeration.
        $isLocked = $user && $user['locked_until'] !== null && strtotime($user['locked_until']) > time();
        // Unknown users are checked against a real stored hash so the hashing cost matches real accounts.
        $hashToCheck = $user['password_hash']
            ?? ($pdo->query("SELECT password_hash FROM users ORDER BY id LIMIT 1")->fetchColumn() ?: LOGIN_DUMMY_HASH);
        $passwordOk = password_verify($password, $hashToCheck);

        if ($user && !$isLocked && $passwordOk) {
            if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
                $pdo->prepare("UPDATE users SET password_hash = ? WHERE id = ?")
                    ->execute([password_hash($password, PASSWORD_DEFAULT), $user['id']]);
            }
            $pdo->prepare("UPDATE users SET failed_attempts = 0, locked_until = NULL, last_login_at = NOW() WHERE id = ?")
                ->execute([$user['id']]);
            login_user($user);
            header('Location: index.php');
            exit;
        } else {
            if ($user && !$isLocked) {
                // Atomic increment so concurrent failures cannot overwrite each other; MySQL applies SET left to right.
                $lockUntil = date('Y-m-d H:i:s', time() + LOGIN_LOCK_MINUTES * 60);
                $pdo->prepare("
                    UPDATE users
                    SET failed_attempts = IF(failed_attempts + 1 >= ?, 0, failed_attempts + 1),
                        locked_until = IF(failed_attempts = 0, ?, NULL)
                    WHERE id = ? AND (locked_until IS NULL OR locked_until <= ?)
                ")->execute([LOGIN_MAX_ATTEMPTS, $lockUntil, $user['id'], date('Y-m-d H:i:s')]);
            }
            usleep(500000);
            $error = "اسم المستخدم أو كلمة المرور غير صحيحة، أو أن الحساب مقفل مؤقتاً بسبب محاولات فاشلة متكررة (" . LOGIN_LOCK_MINUTES . " دقيقة).";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>تسجيل الدخول - CFPA 04 أدرار</title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body>
    <div class="container" style="max-width:420px; margin-top:80px;">
        <div class="card">
            <h2 style="text-align:center;">CFPA 04 — أدرار</h2>
            <p style="text-align:center; color:var(--muted); margin-top:0;">
                <?= $setupMode ? 'إنشاء حساب المسؤول الأول' : 'نظام التسيير المالي والمنح — تسجيل الدخول' ?>
            </p>

            <?php if ($error): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>
            <?php if ($setupMode && !$isLocalRequest): ?>
                <div class="alert alert-danger">لا يوجد أي حساب بعد. افتح البرنامج من نفس الجهاز (localhost) لإنشاء الحساب الأول، أو استعمل الأمر: php tools/create_user.php</div>
            <?php endif; ?>

            <form method="POST" autocomplete="off">
                <?= csrf_field() ?>
                <label>اسم المستخدم
                    <input type="text" name="username" required autofocus value="<?= e($_POST['username'] ?? '') ?>">
                </label>
                <label>كلمة المرور
                    <input type="password" name="password" required <?= $setupMode ? 'minlength="8"' : '' ?>>
                </label>
                <?php if ($setupMode): ?>
                    <label>تأكيد كلمة المرور
                        <input type="password" name="password_confirm" required minlength="8">
                    </label>
                <?php endif; ?>
                <button type="submit" class="btn" style="width:100%; margin-top:12px;">
                    <?= $setupMode ? 'إنشاء الحساب والدخول' : 'دخول' ?>
                </button>
            </form>
        </div>
    </div>
</body>
</html>
