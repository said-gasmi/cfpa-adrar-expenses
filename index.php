<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once 'config.php';
require_once 'tafqeet.php';

$traineesCount = 0;
$listsCount = 0;
$listsTotalAmount = 0.00;
$vouchersCount = 0;
$vouchersTotalAmount = 0.00;
$mandatesCount = 0;
$mandatesTotalAmount = 0.00;
$recentLists = [];

try {
    $traineesCount = (int)$pdo->query("SELECT COUNT(*) FROM trainees")->fetchColumn();
} catch (Throwable $e) {
    $traineesCount = 0;
}

try {
    $rowLists = $pdo->query("SELECT COUNT(*) AS cnt, COALESCE(SUM(total_amount), 0) AS amt FROM saved_lists")->fetch(PDO::FETCH_ASSOC);
    $listsCount = (int)($rowLists['cnt'] ?? 0);
    $listsTotalAmount = round((float)($rowLists['amt'] ?? 0), 2);

    $recentLists = $pdo->query("
        SELECT sl.*,
               COUNT(sld.id) AS beneficiaries_count,
               COALESCE(SUM(sld.months_count), 0) AS total_months_sum
        FROM saved_lists sl
        LEFT JOIN saved_list_details sld ON sld.saved_list_id = sl.id
        GROUP BY sl.id
        ORDER BY sl.id DESC
        LIMIT 8
    ")->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    $recentLists = [];
}

try {
    $rowVouchers = $pdo->query("SELECT COUNT(*) AS cnt, COALESCE(SUM(amount), 0) AS amt FROM vouchers")->fetch(PDO::FETCH_ASSOC);
    $vouchersCount = (int)($rowVouchers['cnt'] ?? 0);
    $vouchersTotalAmount = round((float)($rowVouchers['amt'] ?? 0), 2);
} catch (Throwable $e) {
    $vouchersCount = 0;
    $vouchersTotalAmount = 0.00;
}

try {
    $rowMandates = $pdo->query("SELECT COUNT(*) AS cnt, COALESCE(SUM(total_amount), 0) AS amt FROM payment_mandates")->fetch(PDO::FETCH_ASSOC);
    $mandatesCount = (int)($rowMandates['cnt'] ?? 0);
    $mandatesTotalAmount = round((float)($rowMandates['amt'] ?? 0), 2);
} catch (Throwable $e) {
    $mandatesCount = 0;
    $mandatesTotalAmount = 0.00;
}
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>لوحة التسيير المالي والمنح - CFPA 04 أدرار</title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body>
    <?php require_once 'navbar.php'; ?>

    <div class="container">
        <div class="page-header">
            <div>
                <h1>مركز التكوين المهني والتمهين رقم 04 — أدرار</h1>
                <p>متابعة المستفيدين، القوائم المالية والاجتماعية، الحوالات، وحوالات الدفع</p>
            </div>
            <div>
                <a href="import_trainees.php" class="btn btn-blue btn-sm">استيراد وتصدير (.xlsx)</a>
                <a href="save_list.php" class="btn btn-amber btn-sm">إنشاء قائمة جديدة</a>
                <a href="vouchers.php" class="btn btn-sm">إصدار حوالة</a>
                <a href="mandates.php" class="btn btn-blue btn-sm">حوالة دفع</a>
            </div>
        </div>

        <div class="grid-3" style="margin-bottom:18px;">
            <div class="card">
                <h3>المستفيدون المسجلون</h3>
                <div style="font-size:26px; font-weight:700; color:#0284c7; margin:8px 0;"><?= $traineesCount ?></div>
                <p style="margin:0; font-size:13px;">متربص ومتمهن (السداسيات 1–5 وصفة المستخدم)</p>
            </div>

            <div class="card">
                <h3>القوائم المحفوظة</h3>
                <div style="font-size:26px; font-weight:700; color:#0f766e; margin:8px 0;"><?= $listsCount ?></div>
                <p style="margin:0; font-size:13px;">إجمالي القوائم: <strong><?= number_format($listsTotalAmount, 2) ?> دج</strong></p>
            </div>

            <div class="card">
                <h3>الحوالات وحوالات الدفع</h3>
                <div style="font-size:18px; font-weight:700; color:#1e293b; margin:8px 0;">
                    الحوالات: <?= $vouchersCount ?> (<?= number_format($vouchersTotalAmount, 2) ?> دج)
                </div>
                <p style="margin:0; font-size:13px;">
                    حوالات الدفع: <strong><?= $mandatesCount ?></strong> (<?= number_format($mandatesTotalAmount, 2) ?> دج)
                </p>
            </div>
        </div>

        <div class="card" style="margin-bottom:18px;">
            <strong>التفقيط الإجمالي للقوائم المحفوظة:</strong>
            <?= htmlspecialchars(tafqeet_dzd($listsTotalAmount)) ?>
        </div>

        <div class="card">
            <h2>أحدث القوائم المحفوظة وروابط المعالجة</h2>
            <div class="table-responsive">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>الرمز</th>
                            <th>عنوان القائمة</th>
                            <th>التاريخ</th>
                            <th>المستفيدون</th>
                            <th>الأشهر</th>
                            <th>المبلغ (دج)</th>
                            <th>إجراءات سريعة</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($recentLists)): ?>
                            <tr>
                                <td colspan="7">لا توجد قوائم محفوظة بعد. ابدأ بإنشاء قائمة من <a href="save_list.php">صفحة القوائم</a>.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($recentLists as $rl): ?>
                            <tr>
                                <td><strong><?= htmlspecialchars($rl['list_code']) ?></strong></td>
                                <td><?= htmlspecialchars($rl['list_title']) ?></td>
                                <td><?= htmlspecialchars($rl['list_date']) ?></td>
                                <td><?= (int)$rl['beneficiaries_count'] ?></td>
                                <td><?= (int)$rl['total_months_sum'] ?></td>
                                <td><strong><?= number_format((float)$rl['total_amount'], 2) ?></strong></td>
                                <td style="white-space:nowrap;">
                                    <a href="save_list.php?print_saved_list=<?= (int)$rl['id'] ?>" target="_blank" class="btn btn-blue btn-sm">طباعة</a>
                                    <a href="save_list.php?export_xls=<?= (int)$rl['id'] ?>" class="btn btn-sm">تصدير .xlsx</a>
                                    <a href="vouchers.php?list_id=<?= (int)$rl['id'] ?>" class="btn btn-amber btn-sm">حوالة</a>
                                    <a href="mandates.php?list_id=<?= (int)$rl['id'] ?>" class="btn btn-blue btn-sm">دفع</a>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</body>
</html>