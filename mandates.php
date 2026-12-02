<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once 'config.php';
require_once 'tafqeet.php';

$msg = "";
$error = "";

function ensure_mandates_table(PDO $pdo): void {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `payment_mandates` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `mandate_number` VARCHAR(100) NOT NULL,
            `mandate_date` DATE NOT NULL,
            `saved_list_id` INT NULL,
            `section_code` VARCHAR(50) NULL,
            `chapter_code` VARCHAR(50) NULL,
            `article_code` VARCHAR(50) NULL,
            `total_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            `total_months` INT NOT NULL DEFAULT 0,
            `beneficiaries_count` INT NOT NULL DEFAULT 0,
            `notes` TEXT NULL,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $colsStmt = $pdo->query("SHOW COLUMNS FROM `payment_mandates`");
    $existing = $colsStmt ? $colsStmt->fetchAll(PDO::FETCH_COLUMN) : [];

    $columnsToAdd = [
        'saved_list_id'       => "ALTER TABLE `payment_mandates` ADD COLUMN `saved_list_id` INT NULL",
        'section_code'        => "ALTER TABLE `payment_mandates` ADD COLUMN `section_code` VARCHAR(50) NULL",
        'chapter_code'        => "ALTER TABLE `payment_mandates` ADD COLUMN `chapter_code` VARCHAR(50) NULL",
        'article_code'        => "ALTER TABLE `payment_mandates` ADD COLUMN `article_code` VARCHAR(50) NULL",
        'total_amount'        => "ALTER TABLE `payment_mandates` ADD COLUMN `total_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00",
        'total_months'        => "ALTER TABLE `payment_mandates` ADD COLUMN `total_months` INT NOT NULL DEFAULT 0",
        'beneficiaries_count' => "ALTER TABLE `payment_mandates` ADD COLUMN `beneficiaries_count` INT NOT NULL DEFAULT 0",
        'notes'               => "ALTER TABLE `payment_mandates` ADD COLUMN `notes` TEXT NULL",
    ];

    foreach ($columnsToAdd as $colName => $alterSql) {
        if (!in_array($colName, $existing, true)) {
            $pdo->exec($alterSql);
        }
    }
}

function load_list_mandate_summary(PDO $pdo, int $savedListId): ?array {
    $stmt = $pdo->prepare("SELECT * FROM saved_lists WHERE id = ?");
    $stmt->execute([$savedListId]);
    $list = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$list) {
        return null;
    }

    $detStmt = $pdo->prepare("
        SELECT sld.*, t.full_name, t.mode_type, t.session_name, t.specialty,
               t.ccp_account, t.semester_no, t.institution_employer
        FROM saved_list_details sld
        JOIN trainees t ON sld.trainee_id = t.id
        WHERE sld.saved_list_id = ?
        ORDER BY sld.id ASC
    ");
    $detStmt->execute([$savedListId]);
    $items = $detStmt->fetchAll(PDO::FETCH_ASSOC);

    $totalMonths = 0;
    foreach ($items as $it) {
        $totalMonths += (int)($it['months_count'] ?? 0);
    }

    $totalAmount = round((float)$list['total_amount'], 2);

    return [
        'list'         => $list,
        'items'        => $items,
        'count'        => count($items),
        'total_months' => $totalMonths,
        'total_amount' => $totalAmount,
        'tafqeet'      => tafqeet_dzd($totalAmount),
    ];
}

try {
    ensure_mandates_table($pdo);
} catch (Throwable $e) {
    $error = "تعذر تهيئة أو تحديث جدول حوالات الدفع: " . $e->getMessage();
}

$savedLists = $pdo->query("SELECT * FROM saved_lists ORDER BY id DESC")->fetchAll(PDO::FETCH_ASSOC);

if (isset($_GET['delete_mandate'])) {
    $delId = (int)$_GET['delete_mandate'];
    try {
        $pdo->prepare("DELETE FROM payment_mandates WHERE id = ?")->execute([$delId]);
        header("Location: mandates.php?deleted=1");
        exit;
    } catch (Exception $e) {
        $error = "تعذر حذف حوالة الدفع: " . $e->getMessage();
    }
}

if (isset($_GET['deleted'])) {
    $msg = "تم حذف حوالة الدفع بنجاح.";
}

if (isset($_GET['created'])) {
    $msg = "تم إصدار وحفظ حوالة الدفع بنجاح.";
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['create_mandate'])) {
    $mandate_number = trim($_POST['mandate_number'] ?? '');
    $mandate_date   = trim($_POST['mandate_date'] ?? date('Y-m-d'));
    $saved_list_id  = (int)($_POST['saved_list_id'] ?? 0);
    $notes          = trim($_POST['notes'] ?? '');

    $summary = $saved_list_id > 0 ? load_list_mandate_summary($pdo, $saved_list_id) : null;

    if ($mandate_number === '' || !$summary) {
        $error = "يرجى إدخال رقم حوالة الدفع واختيار قائمة محفوظة صحيحة.";
    } else {
        $l = $summary['list'];
        try {
            $ins = $pdo->prepare("
                INSERT INTO payment_mandates
                (mandate_number, mandate_date, saved_list_id, section_code, chapter_code, article_code, total_amount, total_months, beneficiaries_count, notes)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $ins->execute([
                $mandate_number,
                $mandate_date,
                $saved_list_id,
                (string)($l['section_code'] ?? '04'),
                (string)($l['chapter_code'] ?? '04'),
                (string)($l['article_code'] ?? '01'),
                $summary['total_amount'],
                $summary['total_months'],
                $summary['count'],
                $notes !== '' ? $notes : null
            ]);
            header("Location: mandates.php?created=1&list_id=" . $saved_list_id);
            exit;
        } catch (Exception $e) {
            $error = "حدث خطأ أثناء إصدار حوالة الدفع: " . $e->getMessage();
        }
    }
}

$activeListId = (int)($_POST['saved_list_id'] ?? ($_GET['list_id'] ?? ($savedLists[0]['id'] ?? 0)));
$activeSummary = $activeListId > 0 ? load_list_mandate_summary($pdo, $activeListId) : null;

$mandates = $pdo->query("
    SELECT pm.*, sl.list_code, sl.list_title, sl.reference_text
    FROM payment_mandates pm
    LEFT JOIN saved_lists sl ON pm.saved_list_id = sl.id
    ORDER BY pm.id DESC
")->fetchAll(PDO::FETCH_ASSOC);

if (isset($_GET['print_mandate'])) {
    $pMid = (int)$_GET['print_mandate'];
    $mStmt = $pdo->prepare("
        SELECT pm.*, sl.list_code, sl.list_title, sl.reference_text, sl.list_type
        FROM payment_mandates pm
        LEFT JOIN saved_lists sl ON pm.saved_list_id = sl.id
        WHERE pm.id = ?
    ");
    $mStmt->execute([$pMid]);
    $pm = $mStmt->fetch(PDO::FETCH_ASSOC);
    if (!$pm) {
        die("حوالة الدفع غير موجودة.");
    }
    ?>
    <!DOCTYPE html>
    <html lang="ar" dir="rtl">
    <head>
        <meta charset="UTF-8">
        <title>طباعة حوالة دفع رقم <?= htmlspecialchars($pm['mandate_number']) ?></title>
        <style>
            @page { size: A4 portrait; margin: 12mm; }
            body { font-family: "DejaVu Sans", Arial, sans-serif; direction: rtl; color: #000; font-size: 13px; }
            .no-print { text-align: center; margin-bottom: 14px; }
            .no-print button, .no-print a { padding: 8px 16px; border: 1px solid #333; background: #f1f5f9; color: #000; text-decoration: none; border-radius: 5px; cursor: pointer; font-weight: bold; }
            .center { text-align: center; line-height: 1.6; margin-bottom: 12px; }
            .box { border: 1px solid #000; padding: 12px; margin-bottom: 12px; }
            table { width: 100%; border-collapse: collapse; margin-top: 10px; }
            th, td { border: 1px solid #000; padding: 7px; text-align: center; }
            th { background: #f1f5f9; }
            .sigs { display: flex; justify-content: space-between; margin-top: 32px; text-align: center; font-weight: bold; }
            @media print { .no-print { display: none; } }
        </style>
    </head>
    <body>
        <div class="no-print">
            <button onclick="window.print()">طباعة حوالة الدفع</button>
            <a href="mandates.php">عودة إلى حوالات الدفع</a>
        </div>
        <div class="center">
            <div>الجمهورية الجزائرية الديمقراطية الشعبية</div>
            <div>وزارة التكوين والتعليم المهنيين</div>
            <h3>مركز التكوين المهني والتمهين رقم 04 — أدرار</h3>
            <h4>حوالة دفع رقم: <?= htmlspecialchars($pm['mandate_number']) ?> بتاريخ <?= htmlspecialchars($pm['mandate_date']) ?></h4>
        </div>
        <div class="box">
            <div><strong>القائمة المعتمدة:</strong> <?= htmlspecialchars((string)($pm['list_title'] ?? '')) ?> (<?= htmlspecialchars((string)($pm['list_code'] ?? '')) ?>)</div>
            <div><strong>القسم:</strong> <?= htmlspecialchars((string)$pm['section_code']) ?> | <strong>الفصل:</strong> <?= htmlspecialchars((string)$pm['chapter_code']) ?> | <strong>المادة:</strong> <?= htmlspecialchars((string)$pm['article_code']) ?></div>
            <div><strong>عدد المستفيدين:</strong> <?= (int)$pm['beneficiaries_count'] ?> | <strong>مجموع الأشهر:</strong> <?= (int)$pm['total_months'] ?> شهر</div>
            <?php if (!empty($pm['reference_text'])): ?>
                <div style="margin-top:6px;"><strong>المرجع القانوني:</strong> <?= htmlspecialchars($pm['reference_text']) ?></div>
            <?php endif; ?>
        </div>
        <table>
            <thead>
                <tr>
                    <th>المبلغ الإجمالي (دج)</th>
                    <th>المبلغ بالأحرف</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td><strong><?= number_format((float)$pm['total_amount'], 2) ?> دج</strong></td>
                    <td><strong><?= htmlspecialchars(tafqeet_dzd($pm['total_amount'])) ?></strong></td>
                </tr>
            </tbody>
        </table>
        <?php if (!empty($pm['notes'])): ?>
            <div style="margin-top:10px;"><strong>ملاحظات:</strong> <?= htmlspecialchars($pm['notes']) ?></div>
        <?php endif; ?>
        <div class="sigs">
            <div>المقتصد / العون المحاسبي</div>
            <div>المدير</div>
        </div>
    </body>
    </html>
    <?php
    exit;
}
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>حوالات الدفع - CFPA 04 أدرار</title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body>
    <?php require_once 'navbar.php'; ?>

    <div class="container">
        <div class="page-header">
            <div>
                <h1>إدارة حوالات الدفع (mandates.php)</h1>
                <p>إصدار حوالات الدفع من القوائم المحفوظة مع احتساب السداسيات والأشهر والتفقيط تلقائياً</p>
            </div>
            <div>
                <a href="save_list.php" class="btn btn-amber btn-sm">القوائم المحفوظة</a>
                <a href="vouchers.php" class="btn btn-blue btn-sm">الحوالات (45-48)</a>
            </div>
        </div>

        <?php if ($msg): ?><div class="alert alert-success"><?= htmlspecialchars($msg) ?></div><?php endif; ?>
        <?php if ($error): ?><div class="alert alert-danger"><?= htmlspecialchars($error) ?></div><?php endif; ?>

        <div class="card">
            <h2>إصدار حوالة دفع جديدة</h2>
            <form method="POST">
                <div class="grid-3">
                    <div>
                        <label>القائمة المحفوظة *</label>
                        <select name="saved_list_id" onchange="onMandateListChange(this.value)" required>
                            <?php foreach ($savedLists as $sl): ?>
                                <option value="<?= (int)$sl['id'] ?>"
                                    <?= ($activeSummary && (int)$activeSummary['list']['id'] === (int)$sl['id']) ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($sl['list_code'] . ' — ' . $sl['list_title'] . ' (' . number_format((float)$sl['total_amount'], 2) . ' دج)') ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label>رقم حوالة الدفع *</label>
                        <input type="text" name="mandate_number" required placeholder="مثال: M-2026-012">
                    </div>
                    <div>
                        <label>تاريخ حوالة الدفع *</label>
                        <input type="date" name="mandate_date" value="<?= date('Y-m-d') ?>" required>
                    </div>
                    <div style="grid-column: span 3;">
                        <label>ملاحظات</label>
                        <input type="text" name="notes" placeholder="ملاحظات المحاسبة أو الخزينة...">
                    </div>
                </div>

                <?php if ($activeSummary): ?>
                <div class="alert alert-info" style="margin-top:14px;">
                    <strong>المبلغ الإجمالي للقائمة:</strong> <?= number_format($activeSummary['total_amount'], 2) ?> دج —
                    <strong>بالتفقيط:</strong> <?= htmlspecialchars($activeSummary['tafqeet']) ?><br>
                    <strong>عدد المستفيدين:</strong> <?= (int)$activeSummary['count'] ?> |
                    <strong>مجموع الأشهر المحتسبة:</strong> <?= (int)$activeSummary['total_months'] ?> شهر |
                    <strong>القسم / الفصل / المادة:</strong>
                    <?= htmlspecialchars((string)($activeSummary['list']['section_code'] ?? '')) ?> /
                    <?= htmlspecialchars((string)($activeSummary['list']['chapter_code'] ?? '')) ?> /
                    <?= htmlspecialchars((string)($activeSummary['list']['article_code'] ?? '')) ?>
                </div>
                <?php endif; ?>

                <button type="submit" name="create_mandate" class="btn">إصدار وحفظ حوالة الدفع</button>
            </form>
        </div>

        <div class="card">
            <h2>حوالات الدفع الصادرة (<?= count($mandates) ?>)</h2>
            <div class="table-responsive">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>رقم الحوالة</th>
                            <th>التاريخ</th>
                            <th>القائمة</th>
                            <th>المستفيدون</th>
                            <th>الأشهر</th>
                            <th>المبلغ (دج)</th>
                            <th>التفقيط</th>
                            <th>إجراءات</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($mandates as $m): ?>
                        <tr>
                            <td><strong><?= htmlspecialchars($m['mandate_number']) ?></strong></td>
                            <td><?= htmlspecialchars($m['mandate_date']) ?></td>
                            <td><?= htmlspecialchars((string)($m['list_code'] ?? '')) ?></td>
                            <td><?= (int)$m['beneficiaries_count'] ?></td>
                            <td><?= (int)$m['total_months'] ?></td>
                            <td><strong><?= number_format((float)$m['total_amount'], 2) ?></strong></td>
                            <td><?= htmlspecialchars(tafqeet_dzd($m['total_amount'])) ?></td>
                            <td style="white-space:nowrap;">
                                <a href="mandates.php?print_mandate=<?= (int)$m['id'] ?>" target="_blank" class="btn btn-blue btn-sm">طباعة</a>
                                <a href="mandates.php?delete_mandate=<?= (int)$m['id'] ?>" class="btn btn-danger" onclick="return confirm('حذف حوالة الدفع هذه؟')">حذف</a>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <script>
        function onMandateListChange(listId) {
            const url = new URL(window.location.href);
            url.searchParams.set('list_id', listId);
            window.location.href = url.toString();
        }
    </script>
</body>
</html>