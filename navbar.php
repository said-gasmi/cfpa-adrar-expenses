<?php
$currentPage = basename($_SERVER['PHP_SELF'] ?? 'index.php');
?>
<nav class="top-navbar" style="background:#0f172a; color:#ffffff; padding:12px 24px; display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:12px; border-bottom:3px solid #0284c7;">
    <div style="display:flex; align-items:center; gap:10px; font-weight:700; font-size:15px;">
        <span>CFPA 04 — أدرار</span>
        <span style="font-size:12px; font-weight:400; color:#cbd5e1;">نظام التسيير المالي والمنح</span>
    </div>
    <div style="display:flex; flex-wrap:wrap; gap:8px;">
        <a href="index.php" class="nav-link <?= $currentPage === 'index.php' ? 'active' : '' ?>"
           style="color:#ffffff; text-decoration:none; padding:6px 12px; border-radius:6px; font-size:13px; background:<?= $currentPage === 'index.php' ? '#0284c7' : '#1e293b' ?>;">
            الرئيسية
        </a>
        <a href="import_trainees.php" class="nav-link <?= $currentPage === 'import_trainees.php' ? 'active' : '' ?>"
           style="color:#ffffff; text-decoration:none; padding:6px 12px; border-radius:6px; font-size:13px; background:<?= $currentPage === 'import_trainees.php' ? '#0284c7' : '#1e293b' ?>;">
            المستفيدون (.xlsx)
        </a>
        <a href="save_list.php" class="nav-link <?= $currentPage === 'save_list.php' ? 'active' : '' ?>"
           style="color:#ffffff; text-decoration:none; padding:6px 12px; border-radius:6px; font-size:13px; background:<?= $currentPage === 'save_list.php' ? '#0284c7' : '#1e293b' ?>;">
            القوائم المحفوظة
        </a>
        <a href="vouchers.php" class="nav-link <?= $currentPage === 'vouchers.php' ? 'active' : '' ?>"
           style="color:#ffffff; text-decoration:none; padding:6px 12px; border-radius:6px; font-size:13px; background:<?= $currentPage === 'vouchers.php' ? '#0284c7' : '#1e293b' ?>;">
            الحوالات (vouchers)
        </a>
        <a href="mandates.php" class="nav-link <?= $currentPage === 'mandates.php' ? 'active' : '' ?>"
           style="color:#ffffff; text-decoration:none; padding:6px 12px; border-radius:6px; font-size:13px; background:<?= $currentPage === 'mandates.php' ? '#0284c7' : '#1e293b' ?>;">
            حوالات الدفع (mandates)
        </a>
        <?php if (function_exists('current_user') && current_user()): ?>
            <form method="POST" action="logout.php" style="display:inline; margin:0;">
                <?= csrf_field() ?>
                <button type="submit" title="تسجيل الخروج"
                        style="color:#ffffff; border:0; cursor:pointer; font-family:inherit; padding:6px 12px; border-radius:6px; font-size:13px; background:#b91c1c;">
                    خروج (<?= e(current_user()['username']) ?>)
                </button>
            </form>
        <?php endif; ?>
    </div>
</nav>