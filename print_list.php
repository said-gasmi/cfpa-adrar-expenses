<?php
require_once 'config.php';
require_once 'tafqeet.php';

$list_id = isset($_GET['id']) ? (int)$_GET['id'] : 1;
$stmt = $pdo->prepare("SELECT * FROM payment_lists WHERE id = ?");
$stmt->execute([$list_id]);
$list = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$list) {
    die("القائمة غير موجودة.");
}

$itemsStmt = $pdo->prepare("
    SELECT pli.*, t.full_name, t.specialty, t.category
    FROM payment_list_items pli
    JOIN trainees t ON pli.trainee_id = t.id
    WHERE pli.list_id = ?
    ORDER BY pli.id ASC
");
$itemsStmt->execute([$list_id]);
$items = $itemsStmt->fetchAll(PDO::FETCH_ASSOC);

$titles = [
    'cnas_list' => 'قائمة الضمان الاجتماعي للمتمهنين والمتربصين',
    'apprenti_pre_wage_list' => 'قائمة الأجر المسبق للمتمهنين',
    'stagiaire_grant_list' => 'قائمة منحة المتربصين والتجهيز',
    'half_pension_list' => 'قائمة منحة نصف كفالة للمتربصين'
];
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title><?= htmlspecialchars($titles[$list['list_type']] ?? 'قائمة') ?></title>
    <link rel="stylesheet" href="assets/style.css">
    <style>
        body { font-family: "Traditional Arabic", Arial, sans-serif; margin: 20px; background: #fff; }
        .top-bar { display: flex; justify-content: space-between; align-items: flex-start; }
        .center-title { text-align: center; margin: 10px 0; }
        table { width: 100%; border-collapse: collapse; margin-top: 10px; font-size: 14px; }
        th, td { border: 1px solid #000; padding: 5px; text-align: center; }
        th { background: #f3f4f6; }
        .footer-box { display: flex; justify-content: space-between; margin-top: 20px; font-weight: bold; }
        @media print { .no-print { display: none; } }
    </style>
</head>
<body>
    <?php require_once 'navbar.php'; ?>
    <button class="no-print" onclick="window.print()">طباعة القائمة</button>

    <div class="center-title">
        <strong>الجمهورية الجزائرية الديمقراطية الشعبية</strong>
    </div>

    <div class="top-bar">
        <div>
            الفرع: <?= htmlspecialchars($list['section_code']) ?><br>
            الباب: <?= htmlspecialchars($list['chapter_code']) ?><br>
            المادة: <?= htmlspecialchars($list['article_code']) ?>
        </div>
        <div style="text-align:left;">
            وزارة التكوين والتعليم المهنيين<br>
            مديرية التكوين المهني لولاية أدرار<br>
            مركز التكوين المهني والتمهين رقم 04 أدرار
        </div>
    </div>

    <div class="center-title">
        <div><?= htmlspecialchars($list['reference_text']) ?></div>
        <h2><u><?= htmlspecialchars($titles[$list['list_type']] ?? '') ?></u></h2>
    </div>

    <table>
        <thead>
            <tr>
                <th>الرقم</th>
                <th>الاسم الكامل</th>
                <th>التخصص</th>
                <th colspan="2">فترة التكوين</th>
                <th colspan="2">فترة المنحة / الاشتراك</th>
                <?php if ($list['list_type'] === 'cnas_list'): ?>
                    <th>الأجر الوطني الأدنى المضمون</th>
                    <th>النسبة</th>
                <?php endif; ?>
                <th>المدة بالأشهر</th>
                <?php if ($list['list_type'] === 'stagiaire_grant_list'): ?>
                    <th>المتربصين (شهري)</th>
                    <th>التجهيز (شهري)</th>
                <?php else: ?>
                    <th>مبلغ شهري</th>
                <?php endif; ?>
                <th>السعر الإجمالي</th>
            </tr>
            <tr>
                <th colspan="3"></th>
                <th>من</th>
                <th>إلى</th>
                <th>من</th>
                <th>إلى</th>
                <th colspan="<?= ($list['list_type'] === 'cnas_list') ? 5 : (($list['list_type'] === 'stagiaire_grant_list') ? 4 : 3) ?>"></th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($items as $i => $row): ?>
            <tr>
                <td><?= $i + 1 ?></td>
                <td><?= htmlspecialchars($row['full_name']) ?></td>
                <td><?= htmlspecialchars($row['specialty']) ?></td>
                <td><?= htmlspecialchars($row['training_from']) ?></td>
                <td><?= htmlspecialchars($row['training_to']) ?></td>
                <td><?= htmlspecialchars($row['benefit_from']) ?></td>
                <td><?= htmlspecialchars($row['benefit_to']) ?></td>
                <?php if ($list['list_type'] === 'cnas_list'): ?>
                    <td><?= number_format($row['smig_amount'], 2) ?></td>
                    <td><?= number_format($row['rate_percent'], 0) ?>%</td>
                <?php endif; ?>
                <td><?= (int)$row['months_count'] ?></td>
                <?php if ($list['list_type'] === 'stagiaire_grant_list'): ?>
                    <td><?= number_format($row['monthly_amount'], 2) ?></td>
                    <td><?= number_format($row['equipment_monthly'], 2) ?></td>
                <?php else: ?>
                    <td><?= number_format($row['monthly_amount'], 2) ?></td>
                <?php endif; ?>
                <td><?= number_format($row['total_row_amount'], 2) ?></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
        <tfoot>
            <tr>
                <td colspan="<?= ($list['list_type'] === 'cnas_list') ? 11 : (($list['list_type'] === 'stagiaire_grant_list') ? 10 : 9) ?>">
                    <strong>المجموع الإجمالي</strong>
                </td>
                <td><strong><?= number_format($list['total_amount'], 2) ?></strong></td>
            </tr>
        </tfoot>
    </table>

    <div class="footer-box">
        <div>أقفلت هذه القائمة عند المبلغ: <?= tafqeet_dzd($list['total_amount']) ?></div>
        <div style="text-align:center;">
            أدرار في: <?= htmlspecialchars($list['list_date']) ?><br><br>
            الآمر بالصرف
        </div>
    </div>
</body>
</html>