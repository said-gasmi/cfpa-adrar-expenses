<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once 'config.php';
require_once 'tafqeet.php';

$msg = "";
$error = "";

function ensure_vouchers_table(PDO $pdo): void {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `vouchers` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `voucher_number` VARCHAR(100) NOT NULL,
            `voucher_date` DATE NOT NULL,
            `voucher_type` VARCHAR(50) NOT NULL DEFAULT 'mandate',
            `saved_list_id` INT NULL,
            `section_code` VARCHAR(50) NULL,
            `chapter_code` VARCHAR(50) NULL,
            `article_code` VARCHAR(50) NULL,
            `beneficiary_label` VARCHAR(255) NOT NULL,
            `amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            `notes` TEXT NULL,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $colsStmt = $pdo->query("SHOW COLUMNS FROM `vouchers`");
    $existing = $colsStmt ? $colsStmt->fetchAll(PDO::FETCH_COLUMN) : [];

    $columnsToAdd = [
        'voucher_type'      => "ALTER TABLE `vouchers` ADD COLUMN `voucher_type` VARCHAR(50) NOT NULL DEFAULT 'mandate'",
        'saved_list_id'     => "ALTER TABLE `vouchers` ADD COLUMN `saved_list_id` INT NULL",
        'section_code'      => "ALTER TABLE `vouchers` ADD COLUMN `section_code` VARCHAR(50) NULL",
        'chapter_code'      => "ALTER TABLE `vouchers` ADD COLUMN `chapter_code` VARCHAR(50) NULL",
        'article_code'      => "ALTER TABLE `vouchers` ADD COLUMN `article_code` VARCHAR(50) NULL",
        'beneficiary_label' => "ALTER TABLE `vouchers` ADD COLUMN `beneficiary_label` VARCHAR(255) NOT NULL DEFAULT ''",
        'notes'             => "ALTER TABLE `vouchers` ADD COLUMN `notes` TEXT NULL",
    ];

    foreach ($columnsToAdd as $colName => $alterSql) {
        if (!in_array($colName, $existing, true)) {
            $pdo->exec($alterSql);
        }
    }
}

try {
    ensure_vouchers_table($pdo);
} catch (Throwable $e) {
    $error = "تعذر تهيئة أو تحديث جدول الحوالات: " . $e->getMessage();
}

// جلب القوائم المحفوظة مع ملخص المستفيدين والأشهر والفترات
$listsStmt = $pdo->query("
    SELECT sl.*,
           COUNT(sld.id) AS beneficiaries_count,
           COALESCE(SUM(sld.months_count), 0) AS total_months_sum,
           MIN(sld.period_from) AS min_period_from,
           MAX(sld.period_to) AS max_period_to
    FROM saved_lists sl
    LEFT JOIN saved_list_details sld ON sld.saved_list_id = sl.id
    GROUP BY sl.id
    ORDER BY sl.id DESC
");
$availableLists = $listsStmt ? $listsStmt->fetchAll(PDO::FETCH_ASSOC) : [];

// حذف حوالة
if (isset($_GET['delete_voucher'])) {
    $delId = (int)$_GET['delete_voucher'];
    try {
        $pdo->prepare("DELETE FROM vouchers WHERE id = ?")->execute([$delId]);
        header("Location: vouchers.php?deleted=1");
        exit;
    } catch (Exception $e) {
        $error = "تعذر حذف الحوالة: " . $e->getMessage();
    }
}

if (isset($_GET['deleted'])) {
    $msg = "تم حذف الحوالة بنجاح.";
}

if (isset($_GET['created'])) {
    $msg = "تم إنشاء الحوالة وحفظها بنجاح.";
}

// حفظ حوالة جديدة مرتبطة بقائمة محفوظة
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_voucher'])) {
    $voucher_number    = trim($_POST['voucher_number'] ?? '');
    $voucher_date      = trim($_POST['voucher_date'] ?? date('Y-m-d'));
    $voucher_type      = trim($_POST['voucher_type'] ?? 'mandate');
    $saved_list_id     = !empty($_POST['saved_list_id']) ? (int)$_POST['saved_list_id'] : null;
    $beneficiary_label = trim($_POST['beneficiary_label'] ?? '');
    $notes             = trim($_POST['notes'] ?? '');

    $matchedList = null;
    if ($saved_list_id) {
        foreach ($availableLists as $lRow) {
            if ((int)$lRow['id'] === $saved_list_id) {
                $matchedList = $lRow;
                break;
            }
        }
    }

    if ($voucher_number === '' || !$matchedList) {
        $error = "يرجى إدخال رقم الحوالة واختيار قائمة محفوظة صحيحة.";
    } else {
        $amountVal = round((float)$matchedList['total_amount'], 2);
        $secCode   = (string)($matchedList['section_code'] ?? '04');
        $chapCode  = (string)($matchedList['chapter_code'] ?? '04');
        $artCode   = (string)($matchedList['article_code'] ?? '01');
        $benLabel  = $beneficiary_label !== '' ? $beneficiary_label : (string)$matchedList['list_title'];

        try {
            $ins = $pdo->prepare("
                INSERT INTO vouchers
                (voucher_number, voucher_date, voucher_type, saved_list_id, section_code, chapter_code, article_code, beneficiary_label, amount, notes)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $ins->execute([
                $voucher_number,
                $voucher_date,
                $voucher_type,
                $saved_list_id,
                $secCode,
                $chapCode,
                $artCode,
                $benLabel,
                $amountVal,
                $notes !== '' ? $notes : null
            ]);
            header("Location: vouchers.php?created=1&list_id=" . $saved_list_id);
            exit;
        } catch (Exception $e) {
            $error = "حدث خطأ أثناء حفظ الحوالة: " . $e->getMessage();
        }
    }
}

// تحديد القائمة المختارة للمعاينة أو الطباعة
$selectedListId = (int)($_POST['saved_list_id'] ?? ($_GET['list_id'] ?? ($availableLists[0]['id'] ?? 0)));
$selectedList = null;
foreach ($availableLists as $lRow) {
    if ((int)$lRow['id'] === $selectedListId) {
        $selectedList = $lRow;
        break;
    }
}

$selectedDetails = [];
if ($selectedList) {
    $dStmt = $pdo->prepare("
        SELECT sld.*, t.full_name, t.mode_type, t.session_name, t.specialty,
               t.ccp_account, t.semester_no, t.institution_employer
        FROM saved_list_details sld
        JOIN trainees t ON sld.trainee_id = t.id
        WHERE sld.saved_list_id = ?
        ORDER BY sld.id ASC
    ");
    $dStmt->execute([(int)$selectedList['id']]);
    $selectedDetails = $dStmt->fetchAll(PDO::FETCH_ASSOC);
}

$vouchers = $pdo->query("
    SELECT v.*, sl.list_code, sl.list_title
    FROM vouchers v
    LEFT JOIN saved_lists sl ON v.saved_list_id = sl.id
    ORDER BY v.id DESC
")->fetchAll(PDO::FETCH_ASSOC);

// طباعة حوالة محددة
if (isset($_GET['print_voucher'])) {
    $pVid = (int)$_GET['print_voucher'];
    $vStmt = $pdo->prepare("
        SELECT v.*, sl.list_code, sl.list_title, sl.reference_text
        FROM vouchers v
        LEFT JOIN saved_lists sl ON v.saved_list_id = sl.id
        WHERE v.id = ?
    ");
    $vStmt->execute([$pVid]);
    $pv = $vStmt->fetch(PDO::FETCH_ASSOC);
    if (!$pv) {
        die("الحوالة غير موجودة.");
    }
    ?>
    <!DOCTYPE html>
    <html lang="ar" dir="rtl">
    <head>
        <meta charset="UTF-8">
        <title>طباعة حوالة رقم <?= htmlspecialchars($pv['voucher_number']) ?></title>
        <style>
            @page { size: A4 portrait; margin: 12mm; }
            body { font-family: "DejaVu Sans", Arial, sans-serif; direction: rtl; color: #000; font-size: 13px; }
            .no-print { text-align: center; margin-bottom: 14px; }
            .no-print button, .no-print a { padding: 8px 16px; border: 1px solid #333; background: #f1f5f9; color: #000; text-decoration: none; border-radius: 5px; cursor: pointer; font-weight: bold; }
            .box { border: 1px solid #000; padding: 14px; margin-bottom: 14px; }
            .center { text-align: center; line-height: 1.6; }
            table { width: 100%; border-collapse: collapse; margin-top: 10px; }
            th, td { border: 1px solid #000; padding: 7px; text-align: center; }
            th { background: #f1f5f9; }
            .sigs { display: flex; justify-content: space-between; margin-top: 32px; text-align: center; font-weight: bold; }
            @media print { .no-print { display: none; } }
        </style>
    </head>
    <body>
        <div class="no-print">
            <button onclick="window.print()">طباعة الحوالة</button>
            <a href="vouchers.php">عودة إلى الحوالات</a>
        </div>
        <div class="center">
            <div>الجمهورية الجزائرية الديمقراطية الشعبية</div>
            <div>وزارة التكوين والتعليم المهنيين</div>
            <h3>مركز التكوين المهني والتمهين رقم 04 — أدرار</h3>
            <h4>حوالة رقم: <?= htmlspecialchars($pv['voucher_number']) ?> بتاريخ <?= htmlspecialchars($pv['voucher_date']) ?></h4>
        </div>
        <div class="box">
            <div><strong>القائمة المرتبطة:</strong> <?= htmlspecialchars((string)($pv['list_title'] ?? '')) ?> (<?= htmlspecialchars((string)($pv['list_code'] ?? '')) ?>)</div>
            <div><strong>المستفيد / الموضوع:</strong> <?= htmlspecialchars($pv['beneficiary_label']) ?></div>
            <div><strong>القسم:</strong> <?= htmlspecialchars((string)$pv['section_code']) ?> | <strong>الفصل:</strong> <?= htmlspecialchars((string)$pv['chapter_code']) ?> | <strong>المادة:</strong> <?= htmlspecialchars((string)$pv['article_code']) ?></div>
            <?php if (!empty($pv['reference_text'])): ?>
                <div style="margin-top:6px;"><strong>السند القانوني:</strong> <?= htmlspecialchars($pv['reference_text']) ?></div>
            <?php endif; ?>
        </div>
        <table>
            <thead>
                <tr>
                    <th>المبلغ بالأرقام (دج)</th>
                    <th>المبلغ بالأحرف</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td><strong><?= number_format((float)$pv['amount'], 2) ?> دج</strong></td>
                    <td><strong><?= htmlspecialchars(tafqeet_dzd($pv['amount'])) ?></strong></td>
                </tr>
            </tbody>
        </table>
        <?php if (!empty($pv['notes'])): ?>
            <div style="margin-top:10px;"><strong>ملاحظات:</strong> <?= htmlspecialchars($pv['notes']) ?></div>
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
    <title>الحوالات المالية والاجتماعية - CFPA 04 أدرار</title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body>
    <?php require_once 'navbar.php'; ?>

    <div class="container">
        <div class="page-header">
            <div>
                <h1>إدارة الحوالات المالية والاجتماعية (vouchers.php)</h1>
                <p>إصدار وطباعة الحوالات استناداً إلى القوائم المحفوظة ومنطق السداسيات والمدد والأشهر</p>
            </div>
            <div>
                <a href="save_list.php" class="btn btn-amber btn-sm">القوائم المحفوظة</a>
                <a href="mandates.php" class="btn btn-blue btn-sm">حوالات الدفع</a>
            </div>
        </div>

        <?php if ($msg): ?><div class="alert alert-success"><?= htmlspecialchars($msg) ?></div><?php endif; ?>
        <?php if ($error): ?><div class="alert alert-danger"><?= htmlspecialchars($error) ?></div><?php endif; ?>

        <div class="card">
            <h2>إعداد وحفظ حوالة جديدة من قائمة محفوظة</h2>
            <form method="POST">
                <div class="grid-3">
                    <div>
                        <label>القائمة المحفوظة المعتمدة *</label>
                        <select name="saved_list_id" id="voucherListSelect" onchange="onVoucherListChange(this.value)" required>
                            <?php foreach ($availableLists as $lItem): ?>
                                <option value="<?= (int)$lItem['id'] ?>"
                                    <?= ($selectedList && (int)$selectedList['id'] === (int)$lItem['id']) ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($lItem['list_code'] . ' — ' . $lItem['list_title'] . ' (' . number_format((float)$lItem['total_amount'], 2) . ' دج)') ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label>رقم الحوالة *</label>
                        <input type="text" name="voucher_number" required placeholder="مثال: V-2026-045">
                    </div>
                    <div>
                        <label>تاريخ الحوالة *</label>
                        <input type="date" name="voucher_date" value="<?= date('Y-m-d') ?>" required>
                    </div>
                    <div>
                        <label>نوع الحوالة</label>
                        <select name="voucher_type">
                            <option value="mandate">حوالة دفع / اعتماد</option>
                            <option value="social">حوالة اجتماعية / منح</option>
                            <option value="cnas">حوالة اشتراكات CNAS</option>
                        </select>
                    </div>
                    <div>
                        <label>عنوان المستفيد / البيان</label>
                        <input type="text" name="beneficiary_label"
                               value="<?= htmlspecialchars((string)($selectedList['list_title'] ?? '')) ?>"
                               placeholder="يُملأ تلقائياً من عنوان القائمة">
                    </div>
                    <div>
                        <label>ملاحظات</label>
                        <input type="text" name="notes" placeholder="ملاحظات إضافية...">
                    </div>
                </div>

                <?php if ($selectedList): ?>
                    <?php $selAmt = round((float)$selectedList['total_amount'], 2); ?>
                    <div class="alert alert-info" style="margin-top:14px;">
                        <strong>المبلغ الإجمالي المحسوب:</strong> <?= number_format($selAmt, 2) ?> دج —
                        <strong>بالتفقيط:</strong> <?= htmlspecialchars(tafqeet_dzd($selAmt)) ?><br>
                        <strong>عدد المستفيدين:</strong> <?= (int)$selectedList['beneficiaries_count'] ?> |
                        <strong>مجموع الأشهر المحتسبة:</strong> <?= (int)$selectedList['total_months_sum'] ?> شهر |
                        <strong>الفترة:</strong> <?= htmlspecialchars((string)($selectedList['min_period_from'] ?? '')) ?>
                        إلى <?= htmlspecialchars((string)($selectedList['max_period_to'] ?? '')) ?>
                    </div>
                <?php endif; ?>

                <button type="submit" name="save_voucher" class="btn">حفظ الحوالة</button>
            </form>
        </div>

        <?php if ($selectedList && !empty($selectedDetails)): ?>
        <div class="card">
            <h2>تفاصيل القائمة المختارة: <?= htmlspecialchars($selectedList['list_title']) ?></h2>
            <div class="table-responsive">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>الرقم</th>
                            <th>الاسم الكامل</th>
                            <th>النمط / الدورة</th>
                            <th>السداسي</th>
                            <th>صفة المستخدم</th>
                            <th>الفترة</th>
                            <th>المدة (أشهر)</th>
                            <th>المبلغ الشهري</th>
                            <th>التجهيز</th>
                            <th>المجموع (دج)</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($selectedDetails as $idx => $det): ?>
                        <tr>
                            <td><?= $idx + 1 ?></td>
                            <td><?= htmlspecialchars($det['full_name']) ?></td>
                            <td><?= htmlspecialchars(($det['mode_type'] ?? '') . ' - ' . ($det['session_name'] ?? '')) ?></td>
                            <td>السداسي <?= (int)($det['semester_no'] ?? 1) ?></td>
                            <td><?= !empty($det['institution_employer']) ? 'المؤسسة' : 'خارجي' ?></td>
                            <td><?= htmlspecialchars($det['period_from'] . ' -> ' . $det['period_to']) ?></td>
                            <td><strong><?= (int)$det['months_count'] ?></strong></td>
                            <td><?= number_format((float)$det['monthly_amount'], 2) ?></td>
                            <td><?= number_format((float)$det['equipment_monthly'], 2) ?></td>
                            <td><strong><?= number_format((float)$det['row_total'], 2) ?></strong></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php endif; ?>

        <div class="card">
            <h2>سجل الحوالات المحفوظة (<?= count($vouchers) ?>)</h2>
            <div class="table-responsive">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>رقم الحوالة</th>
                            <th>التاريخ</th>
                            <th>القائمة المرتبطة</th>
                            <th>البيان</th>
                            <th>المبلغ (دج)</th>
                            <th>التفقيط</th>
                            <th>إجراءات</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($vouchers as $v): ?>
                        <tr>
                            <td><strong><?= htmlspecialchars($v['voucher_number']) ?></strong></td>
                            <td><?= htmlspecialchars($v['voucher_date']) ?></td>
                            <td><?= htmlspecialchars((string)($v['list_code'] ?? '')) ?></td>
                            <td><?= htmlspecialchars($v['beneficiary_label']) ?></td>
                            <td><strong><?= number_format((float)$v['amount'], 2) ?></strong></td>
                            <td><?= htmlspecialchars(tafqeet_dzd($v['amount'])) ?></td>
                            <td style="white-space:nowrap;">
                                <a href="vouchers.php?print_voucher=<?= (int)$v['id'] ?>" target="_blank" class="btn btn-blue btn-sm">طباعة</a>
                                <a href="vouchers.php?delete_voucher=<?= (int)$v['id'] ?>" class="btn btn-danger" onclick="return confirm('حذف هذه الحوالة؟')">حذف</a>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <script>
        function onVoucherListChange(listId) {
            const url = new URL(window.location.href);
            url.searchParams.set('list_id', listId);
            window.location.href = url.toString();
        }
    </script>
</body>
</html>