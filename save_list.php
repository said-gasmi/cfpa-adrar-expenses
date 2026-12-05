<?php
require_once 'config.php';
require_once 'security.php';
require_once 'tafqeet.php';

$msg = "";
$error = "";

if (!function_exists('calculate_months_between')) {
    function calculate_months_between(?string $startDate, ?string $endDate, int $fallbackMonths = 1): int {
        $fallback = max(1, $fallbackMonths);
        if (empty($startDate) || empty($endDate)) {
            return $fallback;
        }

        try {
            $d1 = new DateTime($startDate);
            $d2 = new DateTime($endDate);
        } catch (Exception $e) {
            return $fallback;
        }

        if ($d2 < $d1) {
            return $fallback;
        }

        $yearsDiff = (int)$d2->format('Y') - (int)$d1->format('Y');
        $monthsDiff = (int)$d2->format('m') - (int)$d1->format('m');
        $daysDiff = (int)$d2->format('d') - (int)$d1->format('d');

        $totalMonths = ($yearsDiff * 12) + $monthsDiff;

        $daysInEndMonth = (int)$d2->format('t');
        if ($daysDiff >= 0 && ((int)$d1->format('d') === 1 && (int)$d2->format('d') >= ($daysInEndMonth - 1))) {
            $totalMonths += 1;
        } elseif ($daysDiff >= 15) {
            $totalMonths += 1;
        } elseif ($daysDiff < -15) {
            $totalMonths -= 1;
        }

        return max(1, $totalMonths);
    }
}

if (!function_exists('xlsx_col_letter')) {
    function xlsx_col_letter(int $colIndex): string {
        $letter = '';
        while ($colIndex > 0) {
            $mod = ($colIndex - 1) % 26;
            $letter = chr(65 + $mod) . $letter;
            $colIndex = intdiv($colIndex - 1, 26);
        }
        return $letter;
    }
}

if (!function_exists('export_rows_to_xlsx')) {
    function export_rows_to_xlsx(
        string $downloadName,
        string $sheetTitle,
        array $headers,
        array $rows
    ): void {
        if (!class_exists('ZipArchive')) {
            http_response_code(500);
            die("امتداد ZipArchive غير مفعل في PHP على الخادم.");
        }

        $safeFileName = preg_replace('/[^A-Za-z0-9._-]/', '_', $downloadName);
        if (!preg_match('/\.xlsx$/i', $safeFileName)) {
            $safeFileName .= '.xlsx';
        }

        $cleanSheetName = preg_replace('/[\\\\\/\?\*\[\]:]/', ' ', $sheetTitle);
        $cleanSheetName = trim(mb_substr((string)$cleanSheetName, 0, 31));
        if ($cleanSheetName === '') {
            $cleanSheetName = 'Sheet1';
        }

        $escXml = static function ($v): string {
            $clean = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', (string)$v);
            return htmlspecialchars($clean, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        };

        $tmpFile = tempnam(sys_get_temp_dir(), 'cfpa_xlsx_');
        if ($tmpFile === false) {
            die("تعذر إنشاء ملف مؤقت لتوليد XLSX.");
        }

        $zip = new ZipArchive();
        if ($zip->open($tmpFile, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            @unlink($tmpFile);
            die("تعذر فتح أرشيف ZIP لملف XLSX.");
        }

        $stylesXml = '<?xml version="1.0" encoding="UTF-8"?>
<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">
 <fonts count="3">
  <font><sz val="10"/><name val="Arial"/><family val="2"/></font>
  <font><b/><sz val="10"/><name val="Arial"/><family val="2"/></font>
  <font><b/><sz val="10"/><color rgb="FF0C4A6E"/><name val="Arial"/><family val="2"/></font>
 </fonts>
 <fills count="5">
  <fill><patternFill patternType="none"/></fill>
  <fill><patternFill patternType="gray125"/></fill>
  <fill><patternFill patternType="solid"><fgColor rgb="FFE2E8F0"/></patternFill></fill>
  <fill><patternFill patternType="solid"><fgColor rgb="FFE0F2FE"/></patternFill></fill>
  <fill><patternFill patternType="solid"><fgColor rgb="FFF1F5F9"/></patternFill></fill>
 </fills>
 <borders count="2">
  <border><left/><right/><top/><bottom/></border>
  <border>
   <left style="thin"><color rgb="FFCBD5E1"/></left>
   <right style="thin"><color rgb="FFCBD5E1"/></right>
   <top style="thin"><color rgb="FFCBD5E1"/></top>
   <bottom style="thin"><color rgb="FFCBD5E1"/></bottom>
  </border>
 </borders>
 <cellStyleXfs count="1">
  <xf numFmtId="0" fontId="0" fillId="0" borderId="0"/>
 </cellStyleXfs>
 <cellXfs count="7">
  <xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>
  <xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1">
   <alignment horizontal="center" vertical="center" wrapText="1"/>
  </xf>
  <xf numFmtId="49" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyBorder="1" applyAlignment="1">
   <alignment horizontal="center" vertical="center"/>
  </xf>
  <xf numFmtId="1" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyBorder="1" applyAlignment="1">
   <alignment horizontal="center" vertical="center"/>
  </xf>
  <xf numFmtId="2" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyBorder="1" applyAlignment="1">
   <alignment horizontal="center" vertical="center"/>
  </xf>
  <xf numFmtId="1" fontId="2" fillId="3" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1">
   <alignment horizontal="center" vertical="center"/>
  </xf>
  <xf numFmtId="2" fontId="1" fillId="4" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1">
   <alignment horizontal="center" vertical="center"/>
  </xf>
 </cellXfs>
</styleSheet>';

        $sheetRowsXml = [];
        $rowNum = 1;

        if (!empty($headers)) {
            $cellsXml = [];
            foreach (array_values($headers) as $cIdx => $hText) {
                $ref = xlsx_col_letter($cIdx + 1) . $rowNum;
                $cellsXml[] = '<c r="' . $ref . '" s="1" t="inlineStr"><is><t>' . $escXml($hText) . '</t></is></c>';
            }
            $sheetRowsXml[] = '<row r="' . $rowNum . '" ht="24" customHeight="1">' . implode('', $cellsXml) . '</row>';
            $rowNum++;
        }

        foreach ($rows as $row) {
            $cellsXml = [];
            $colNum = 1;
            foreach (array_values($row) as $cell) {
                $ref = xlsx_col_letter($colNum) . $rowNum;

                if (is_array($cell)) {
                    $type = $cell['type'] ?? 'string';
                    $val  = $cell['value'] ?? '';
                    $st   = (int)($cell['style'] ?? 2);
                } else {
                    $type = is_numeric($cell) && !is_string($cell) ? 'number' : 'string';
                    $val  = $cell;
                    $st   = ($type === 'number') ? 4 : 2;
                }

                if ($type === 'number' && $val !== '' && $val !== null && is_numeric($val)) {
                    $numVal = (float)$val;
                    $cellsXml[] = '<c r="' . $ref . '" s="' . $st . '"><v>' . $numVal . '</v></c>';
                } else {
                    $cellsXml[] = '<c r="' . $ref . '" s="' . $st . '" t="inlineStr"><is><t xml:space="preserve">' . $escXml($val) . '</t></is></c>';
                }

                $colNum++;
            }
            $sheetRowsXml[] = '<row r="' . $rowNum . '">' . implode('', $cellsXml) . '</row>';
            $rowNum++;
        }

        $sheetXml = '<?xml version="1.0" encoding="UTF-8"?>
<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">
 <sheetViews>
  <sheetView rightToLeft="1" showGridLines="1" workbookViewId="0"/>
 </sheetViews>
 <sheetData>' . implode("\n", $sheetRowsXml) . '</sheetData>
</worksheet>';

        $contentTypesXml = '<?xml version="1.0" encoding="UTF-8"?>
<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">
 <Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>
 <Default Extension="xml" ContentType="application/xml"/>
 <Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>
 <Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>
 <Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>
</Types>';

        $relsXml = '<?xml version="1.0" encoding="UTF-8"?>
<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
 <Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>
</Relationships>';

        $workbookXml = '<?xml version="1.0" encoding="UTF-8"?>
<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"
 xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">
 <sheets>
  <sheet name="' . $escXml($cleanSheetName) . '" sheetId="1" r:id="rId1"/>
 </sheets>
</workbook>';

        $wbRelsXml = '<?xml version="1.0" encoding="UTF-8"?>
<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
 <Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>
 <Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>
</Relationships>';

        $zip->addFromString('[Content_Types].xml', $contentTypesXml);
        $zip->addFromString('_rels/.rels', $relsXml);
        $zip->addFromString('xl/workbook.xml', $workbookXml);
        $zip->addFromString('xl/_rels/workbook.xml.rels', $wbRelsXml);
        $zip->addFromString('xl/styles.xml', $stylesXml);
        $zip->addFromString('xl/worksheets/sheet1.xml', $sheetXml);
        $zip->close();

        while (ob_get_level() > 0) {
            ob_end_clean();
        }

        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="' . $safeFileName . '"');
        header('Content-Length: ' . filesize($tmpFile));
        header('Pragma: no-cache');
        header('Expires: 0');

        readfile($tmpFile);
        @unlink($tmpFile);
        exit;
    }
}

// حذف قائمة محفوظة
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_list'])) {
    $delId = (int)$_POST['delete_list'];
    try {
        $pdo->prepare("DELETE FROM saved_list_details WHERE saved_list_id = ?")->execute([$delId]);
        $pdo->prepare("DELETE FROM saved_lists WHERE id = ?")->execute([$delId]);
        header("Location: save_list.php?deleted=1");
        exit;
    } catch (Exception $e) {
        $error = "تعذر حذف القائمة." . error_detail($e);
    }
}

if (isset($_GET['deleted'])) {
    $msg = "تم حذف القائمة بنجاح.";
}

// تصدير قائمة محفوظة إلى ملف Excel (.xlsx) حقيقي عبر ZipArchive
if (isset($_GET['export_xls'])) {
    $exportId = (int)$_GET['export_xls'];

    $listStmt = $pdo->prepare("SELECT * FROM saved_lists WHERE id = ?");
    $listStmt->execute([$exportId]);
    $targetList = $listStmt->fetch(PDO::FETCH_ASSOC);

    if (!$targetList) {
        die("القائمة غير موجودة.");
    }

    $detStmt = $pdo->prepare("
        SELECT sld.*, t.full_name, t.mode_type, t.session_name, t.specialty, t.ccp_account,
               t.semester_no, t.institution_employer, t.host_org_type
        FROM saved_list_details sld
        JOIN trainees t ON sld.trainee_id = t.id
        WHERE sld.saved_list_id = ?
        ORDER BY sld.id ASC
    ");
    $detStmt->execute([$exportId]);
    $details = $detStmt->fetchAll(PDO::FETCH_ASSOC);

    $headers = [
        'الرقم',
        'الاسم الكامل',
        'النمط',
        'الدورة',
        'التخصص',
        'السداسي',
        'المستخدم',
        'رقم الحساب',
        'من تاريخ',
        'إلى تاريخ',
        'المدة المحسوبة (بالأشهر)',
        'المبلغ الشهري',
        'مبلغ التجهيز',
        'المجموع الإجمالي',
    ];

    $xlsxRows = [];
    $sumMonths = 0;

    foreach ($details as $idx => $d) {
        $mCount = (int)$d['months_count'];
        $sumMonths += $mCount;
        $semLbl = 'السداسي ' . (int)($d['semester_no'] ?? 1);
        $empLbl = !empty($d['institution_employer']) ? 'المؤسسة' : 'خارجي';

        $xlsxRows[] = [
            ['type' => 'number', 'value' => $idx + 1, 'style' => 3],
            ['type' => 'string', 'value' => $d['full_name'] ?? '', 'style' => 2],
            ['type' => 'string', 'value' => $d['mode_type'] ?? '', 'style' => 2],
            ['type' => 'string', 'value' => $d['session_name'] ?? '', 'style' => 2],
            ['type' => 'string', 'value' => $d['specialty'] ?? '', 'style' => 2],
            ['type' => 'string', 'value' => $semLbl, 'style' => 2],
            ['type' => 'string', 'value' => $empLbl, 'style' => 2],
            ['type' => 'string', 'value' => $d['ccp_account'] ?? '', 'style' => 2],
            ['type' => 'string', 'value' => $d['period_from'] ?? '', 'style' => 2],
            ['type' => 'string', 'value' => $d['period_to'] ?? '', 'style' => 2],
            ['type' => 'number', 'value' => $mCount, 'style' => 5],
            ['type' => 'number', 'value' => round((float)$d['monthly_amount'], 2), 'style' => 4],
            ['type' => 'number', 'value' => round((float)$d['equipment_monthly'], 2), 'style' => 4],
            ['type' => 'number', 'value' => round((float)$d['row_total'], 2), 'style' => 4],
        ];
    }

    $xlsxRows[] = [
        ['type' => 'string', 'value' => 'المجموع الإجمالي', 'style' => 6],
        ['type' => 'string', 'value' => '', 'style' => 6],
        ['type' => 'string', 'value' => '', 'style' => 6],
        ['type' => 'string', 'value' => '', 'style' => 6],
        ['type' => 'string', 'value' => '', 'style' => 6],
        ['type' => 'string', 'value' => '', 'style' => 6],
        ['type' => 'string', 'value' => '', 'style' => 6],
        ['type' => 'string', 'value' => '', 'style' => 6],
        ['type' => 'string', 'value' => '', 'style' => 6],
        ['type' => 'string', 'value' => '', 'style' => 6],
        ['type' => 'number', 'value' => $sumMonths, 'style' => 5],
        ['type' => 'string', 'value' => '', 'style' => 6],
        ['type' => 'string', 'value' => '', 'style' => 6],
        ['type' => 'number', 'value' => round((float)$targetList['total_amount'], 2), 'style' => 6],
    ];

    $xlsxRows[] = [
        ['type' => 'string', 'value' => 'أقفلت هذه القائمة عند المبلغ: ' . tafqeet_dzd($targetList['total_amount']), 'style' => 6],
    ];

    $fileName = 'list_' . preg_replace('/[^A-Za-z0-9_-]/', '_', (string)$targetList['list_code']) . '.xlsx';
    export_rows_to_xlsx($fileName, (string)$targetList['list_title'], $headers, $xlsxRows);
}

// عرض صفحة الطباعة الرسمية لقائمة محفوظة
if (isset($_GET['print_saved_list'])) {
    $printId = (int)$_GET['print_saved_list'];
    $lStmt = $pdo->prepare("SELECT * FROM saved_lists WHERE id = ?");
    $lStmt->execute([$printId]);
    $pList = $lStmt->fetch(PDO::FETCH_ASSOC);

    if (!$pList) {
        die("القائمة غير موجودة.");
    }

    $dStmt = $pdo->prepare("
        SELECT sld.*, t.full_name, t.mode_type, t.session_name, t.specialty,
               t.training_start, t.training_end, t.ccp_account,
               t.semester_no, t.institution_employer, t.host_org_type
        FROM saved_list_details sld
        JOIN trainees t ON sld.trainee_id = t.id
        WHERE sld.saved_list_id = ?
        ORDER BY sld.id ASC
    ");
    $dStmt->execute([$printId]);
    $pDetails = $dStmt->fetchAll(PDO::FETCH_ASSOC);
    ?>
    <!DOCTYPE html>
    <html lang="ar" dir="rtl">
    <head>
        <meta charset="UTF-8">
        <title>طباعة القائمة: <?= htmlspecialchars($pList['list_title']) ?></title>
        <style>
            @page { size: A4 landscape; margin: 8mm; }
            body { font-family: "DejaVu Sans", Arial, sans-serif; direction: rtl; color: #000; margin: 0; padding: 10px; font-size: 12px; }
            .no-print { text-align: center; margin-bottom: 12px; }
            .no-print button, .no-print a { padding: 8px 16px; font-size: 13px; cursor: pointer; text-decoration: none; border-radius: 5px; border: 1px solid #333; background: #f1f5f9; color: #000; font-weight: bold; }
            .header-top { text-align: center; line-height: 1.5; margin-bottom: 8px; }
            .header-top h2 { margin: 2px 0; font-size: 14px; }
            .meta-grid { display: flex; justify-content: space-between; border: 1px solid #000; padding: 6px 10px; margin-bottom: 8px; font-size: 12px; }
            table.print-tbl { width: 100%; border-collapse: collapse; margin-bottom: 10px; }
            table.print-tbl th, table.print-tbl td { border: 1px solid #000; padding: 5px 6px; text-align: center; }
            table.print-tbl th { background: #f1f5f9; font-weight: bold; }
            .tafqeet-box { border: 1px solid #000; padding: 8px 10px; font-weight: bold; background: #fafafa; margin-bottom: 14px; }
            .sigs { display: flex; justify-content: space-between; margin-top: 20px; text-align: center; font-weight: bold; }
            @media print { .no-print { display: none; } }
        </style>
    </head>
    <body>
        <div class="no-print">
            <button onclick="window.print()">طباعة القائمة</button>
            <a href="save_list.php?export_xls=<?= (int)$pList['id'] ?>">تصدير Excel (.xlsx)</a>
            <a href="save_list.php">عودة إلى القوائم</a>
        </div>

        <div class="header-top">
            <div>الجمهورية الجزائرية الديمقراطية الشعبية</div>
            <div>وزارة التكوين والتعليم المهنيين</div>
            <h2>مركز التكوين المهني والتمهين رقم 04 — أدرار</h2>
            <div><strong><?= htmlspecialchars($pList['list_title']) ?> (الرمز: <?= htmlspecialchars($pList['list_code']) ?>)</strong></div>
        </div>

        <div class="meta-grid">
            <div><strong>القسم:</strong> <?= htmlspecialchars($pList['section_code']) ?> | <strong>الفصل:</strong> <?= htmlspecialchars($pList['chapter_code']) ?> | <strong>المادة:</strong> <?= htmlspecialchars($pList['article_code']) ?></div>
            <div><strong>التاريخ:</strong> <?= htmlspecialchars($pList['list_date']) ?></div>
        </div>

        <table class="print-tbl">
            <thead>
                <tr>
                    <th rowspan="2">الرقم</th>
                    <th rowspan="2">الاسم الكامل</th>
                    <th rowspan="2">النمط / الدورة</th>
                    <th rowspan="2">التخصص</th>
                    <th rowspan="2">السداسي / المستخدم</th>
                    <th colspan="2">فترة المنحة / الاشتراك</th>
                    <th rowspan="2" style="background:#e0f2fe; color:#0369a1;">المدة المحتسبة<br>(بالأشهر)</th>
                    <?php if ($pList['list_type'] === 'cnas_list'): ?>
                        <th rowspan="2">SNMG</th>
                        <th rowspan="2">النسبة</th>
                    <?php endif; ?>
                    <?php if ($pList['list_type'] === 'stagiaire_grant_list'): ?>
                        <th rowspan="2">منحة المتربص<br>(شهري)</th>
                        <th rowspan="2">منحة التجهيز<br>(شهري)</th>
                    <?php else: ?>
                        <th rowspan="2">المبلغ الشهري</th>
                    <?php endif; ?>
                    <th rowspan="2">المبلغ الإجمالي</th>
                </tr>
                <tr>
                    <th>من</th>
                    <th>إلى</th>
                </tr>
            </thead>
            <tbody>
                <?php
                $sumMonths = 0;
                foreach ($pDetails as $idx => $row):
                    $mCount = (int)$row['months_count'];
                    $sumMonths += $mCount;
                    $monthLabel = ($mCount === 1) ? 'شهر واحد' : (($mCount === 2) ? 'شهران' : ($mCount . ' أشهر'));
                    $semInfo = 'السداسي ' . (int)($row['semester_no'] ?? 1);
                    $empInfo = !empty($row['institution_employer']) ? 'المؤسسة مستخدم' : 'مستخدم خارجي';
                ?>
                <tr>
                    <td><?= $idx + 1 ?></td>
                    <td style="text-align:right; font-weight:bold;"><?= htmlspecialchars($row['full_name']) ?></td>
                    <td><?= htmlspecialchars(($row['mode_type'] ?? '') . ' - ' . ($row['session_name'] ?? '')) ?></td>
                    <td><?= htmlspecialchars($row['specialty']) ?></td>
                    <td><?= htmlspecialchars($semInfo . ' | ' . $empInfo) ?></td>
                    <td><?= htmlspecialchars($row['period_from']) ?></td>
                    <td><?= htmlspecialchars($row['period_to']) ?></td>
                    <td style="background:#f0f9ff; font-weight:bold; color:#0c4a6e;">
                        <?= $mCount ?> <span style="font-size:11px; font-weight:normal;">(<?= $monthLabel ?>)</span>
                    </td>
                    <?php if ($pList['list_type'] === 'cnas_list'): ?>
                        <td><?= number_format((float)$row['smig_amount'], 2) ?></td>
                        <td><?= number_format((float)$row['rate_percent'], 0) ?>%</td>
                    <?php endif; ?>
                    <?php if ($pList['list_type'] === 'stagiaire_grant_list'): ?>
                        <td><?= number_format((float)$row['monthly_amount'], 2) ?></td>
                        <td><?= number_format((float)$row['equipment_monthly'], 2) ?></td>
                    <?php else: ?>
                        <td><?= number_format((float)$row['monthly_amount'], 2) ?></td>
                    <?php endif; ?>
                    <td><strong><?= number_format((float)$row['row_total'], 2) ?></strong></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
            <tfoot>
                <tr style="background:#f8fafc;">
                    <td colspan="7"><strong>المجموع الإجمالي</strong></td>
                    <td style="background:#e0f2fe;"><strong><?= $sumMonths ?> شهر</strong></td>
                    <td colspan="<?= ($pList['list_type'] === 'cnas_list') ? 3 : (($pList['list_type'] === 'stagiaire_grant_list') ? 2 : 1) ?>"></td>
                    <td><strong><?= number_format((float)$pList['total_amount'], 2) ?></strong></td>
                </tr>
            </tfoot>
        </table>

        <div class="tafqeet-box">
            أقفلت هذه القائمة عند المبلغ: <?= htmlspecialchars(tafqeet_dzd($pList['total_amount'])) ?>
        </div>

        <div class="sigs">
            <div>المقتصد / العون المحاسبي</div>
            <div>المدير</div>
        </div>
    </body>
    </html>
    <?php
    exit;
}

// حفظ قائمة جديدة مع المستفيدين المحددين (فترة المنحة تؤخذ من نموذج إنشاء القائمة أولاً)
$isSaveNewList = $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_new_list']);
$postedFrom = trim($_POST['default_from'] ?? '');
$postedTo = trim($_POST['default_to'] ?? '');
if ($isSaveNewList && $postedFrom !== '' && $postedTo !== '' && $postedTo < $postedFrom) {
    $error = "نهاية المنحة يجب أن تكون بعد بدايتها.";
} elseif ($isSaveNewList) {
    try {
        $pdo->beginTransaction();

        $list_type = $_POST['list_type'];
        $list_code = trim($_POST['list_code']);
        $list_title = trim($_POST['list_title']);
        $list_date = $_POST['list_date'];
        $form_from = trim($_POST['default_from'] ?? '');
        $form_to = trim($_POST['default_to'] ?? '');
        $session_filter = trim($_POST['session_filter'] ?? '');
        $mode_filter = trim($_POST['mode_filter'] ?? '');
        $months_count = max(1, (int)($_POST['months_count'] ?? 1));
        $smig_amount = (float)($_POST['smig_amount'] ?? 18000.00);
        $monthly_amount = (float)($_POST['monthly_amount'] ?? 0.00);
        $equipment_monthly = (float)($_POST['equipment_monthly'] ?? 500.00);
        $half_pension_monthly = (float)($_POST['half_pension_monthly'] ?? 54.00);
        $employer_scope_mode = $_POST['employer_scope_mode'] ?? 'institution_only';

        $presets = [
            'cnas_list' => [
                'section' => '01', 'chapter' => '02', 'article' => '03',
                'ref' => 'المرسوم التنفيذي رقم 81-392 المؤرخ في 27 جوان 1981 طبقا لأحكام القانون 81-07 المؤرخ في 27 جوان 1981'
            ],
            'apprenti_pre_wage_list' => [
                'section' => '04', 'chapter' => '04', 'article' => 'وحيدة',
                'ref' => 'المرسوم التنفيذي رقم 14-81 المؤرخ في 20/02/2014 معدل للمرسوم التنفيذي رقم 91-519 مؤرخ في 22/12/1991'
            ],
            'stagiaire_grant_list' => [
                'section' => '04', 'chapter' => '(01-04):04', 'article' => '01',
                'ref' => 'المرسوم التنفيذي رقم 14-31 المؤرخ في 04/02/2014 معدل للمرسوم التنفيذي رقم 90-170 مؤرخ في 02/06/1990'
            ],
            'half_pension_list' => [
                'section' => '01', 'chapter' => '(01-04):04', 'article' => '01',
                'ref' => 'المرسوم التنفيذي رقم 10-141 المؤرخ في 23/05/2010 معدل ومتمم للمرسوم التنفيذي رقم 90-170 مؤرخ في 02/06/1990'
            ]
        ];

        $p = $presets[$list_type] ?? $presets['cnas_list'];

        $insList = $pdo->prepare("
            INSERT INTO saved_lists
            (list_code, list_title, list_type, list_date, session_filter, mode_filter, section_code, chapter_code, article_code, reference_text, total_amount, status)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0.00, 'saved')
        ");
        $insList->execute([
            $list_code, $list_title, $list_type, $list_date,
            $session_filter ?: null, $mode_filter ?: null,
            $p['section'], $p['chapter'], $p['article'], $p['ref']
        ]);
        $saved_list_id = (int)$pdo->lastInsertId();

        $selected_ids = $_POST['trainee_ids'] ?? [];
        $grand_total = 0.00;

        $semesterRates = [
            1 => 15.0,
            2 => 30.0,
            3 => 50.0,
            4 => 60.0,
            5 => 80.0,
        ];

        if (!empty($selected_ids)) {
            $getTrainee = $pdo->prepare("SELECT * FROM trainees WHERE id = ?");
            $insDetail = $pdo->prepare("
                INSERT INTO saved_list_details
                (saved_list_id, trainee_id, period_from, period_to, months_count, smig_amount, rate_percent, monthly_amount, equipment_monthly, row_total)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");

            foreach ($selected_ids as $tid) {
                $tid = (int)$tid;
                $getTrainee->execute([$tid]);
                $tr = $getTrainee->fetch(PDO::FETCH_ASSOC);
                if (!$tr) continue;

                $p_from = ($form_from !== '') ? $form_from : ($tr['grant_start'] ?: $list_date);
                $p_to   = ($form_to !== '')   ? $form_to   : ($tr['grant_end']   ?: $list_date);

                $calculated_months = calculate_months_between($p_from, $p_to, $months_count);

                $modeStr = trim((string)($tr['mode_type'] ?? ($tr['category'] ?? '')));
                $isApprenti = (mb_strpos($modeStr, 'تمهين') !== false || mb_strtolower($modeStr) === 'apprenti');
                $isResident = (mb_strpos($modeStr, 'إقامي') !== false || mb_strpos($modeStr, 'اقامي') !== false || mb_strtolower($modeStr) === 'resident');

                $semNo = (int)($tr['semester_no'] ?? 1);
                if ($semNo < 1) $semNo = 1;
                if ($semNo > 5) $semNo = 5;

                $isInstEmployer = !empty($tr['institution_employer']);

                $rate = 0.00;
                $row_months = $calculated_months;
                $row_monthly = 0.00;
                $row_equip = 0.00;
                $row_total = 0.00;

                if ($list_type === 'cnas_list') {
                    $rate = $isApprenti ? 2.00 : 1.00;
                    $row_monthly = round(($smig_amount * $rate) / 100, 2);
                    $row_total = round($row_monthly * $row_months, 2);
                } elseif ($list_type === 'apprenti_pre_wage_list') {
                    $pct = $semesterRates[$semNo] ?? 15.0;
                    $rate = $pct;

                    if ($semNo === 1) {
                        $row_months = min($calculated_months, 6);
                        $row_monthly = ($monthly_amount > 0) ? round($monthly_amount, 2) : 3000.00;
                        $row_total = round($row_monthly * $row_months, 2);
                    } else {
                        if ($isInstEmployer || $employer_scope_mode === 'all_selected') {
                            $row_monthly = round(($smig_amount * $pct) / 100, 2);
                            $row_total = round($row_monthly * $row_months, 2);
                        } else {
                            $row_monthly = 0.00;
                            $row_total = 0.00;
                        }
                    }
                } elseif ($list_type === 'stagiaire_grant_list') {
                    $row_monthly = ($monthly_amount > 0) ? round($monthly_amount, 2) : 500.00;
                    $row_equip = ($equipment_monthly > 0) ? round($equipment_monthly, 2) : 500.00;
                    $row_total = round(($row_monthly + $row_equip) * $row_months, 2);
                } elseif ($list_type === 'half_pension_list') {
                    if ($isResident) {
                        $row_monthly = ($half_pension_monthly > 0) ? round($half_pension_monthly, 2) : 54.00;
                        $row_total = round($row_monthly * $row_months, 2);
                    } else {
                        $row_monthly = 0.00;
                        $row_total = 0.00;
                    }
                }

                $insDetail->execute([
                    $saved_list_id, $tid, $p_from, $p_to, $row_months,
                    $smig_amount, $rate, $row_monthly, $row_equip, $row_total
                ]);

                $grand_total += $row_total;
            }
        }

        $updTotal = $pdo->prepare("UPDATE saved_lists SET total_amount = ? WHERE id = ?");
        $updTotal->execute([round($grand_total, 2), $saved_list_id]);

        $pdo->commit();
        $msg = "تم حفظ القائمة بنجاح بمبلغ إجمالي قدره: " . number_format($grand_total, 2) . " دج.";
    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $error = "حدث خطأ أثناء حفظ القائمة." . error_detail($e);
    }
}

$trainees = $pdo->query("SELECT * FROM trainees ORDER BY full_name ASC")->fetchAll(PDO::FETCH_ASSOC);
$sessions = $pdo->query("SELECT DISTINCT session_name FROM trainees WHERE session_name IS NOT NULL AND session_name != '' ORDER BY session_name ASC")->fetchAll(PDO::FETCH_COLUMN);
$savedLists = $pdo->query("SELECT * FROM saved_lists ORDER BY id DESC")->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>حفظ وإدارة القوائم المالية والاجتماعية - CFPA 04 أدرار</title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body>
    <?php require_once 'navbar.php'; ?>

    <div class="container">
        <div class="page-header">
            <div>
                <h1>حفظ وإدارة القوائم المالية والاجتماعية</h1>
                <p>إعداد وحفظ القوائم (الضمان الاجتماعي، شبه الرواتب السداسيات 1-5، منح المتربصين والتجهيز، نصف الكفالة)</p>
            </div>
            <div>
                <a href="import_trainees.php" class="btn btn-blue btn-sm">إدارة المستفيدين</a>
                <a href="vouchers.php" class="btn btn-amber btn-sm">الحوالات (45-48)</a>
                <a href="mandates.php" class="btn btn-blue btn-sm">حوالات الدفع</a>
            </div>
        </div>

        <?php if ($msg): ?><div class="alert alert-success"><?= htmlspecialchars($msg) ?></div><?php endif; ?>
        <?php if ($error): ?><div class="alert alert-danger"><?= htmlspecialchars($error) ?></div><?php endif; ?>

        <div class="card">
            <h2>إنشاء وحفظ قائمة جديدة</h2>
            <form method="POST">
                <?= csrf_field() ?>
                <div class="grid-3">
                    <div>
                        <label>نوع القائمة *</label>
                        <select name="list_type" id="listTypeSelect" onchange="applyListDefaults()" required>
                            <option value="apprenti_pre_wage_list">شبه الرواتب (السداسيات 1 إلى 5)</option>
                            <option value="stagiaire_grant_list">منحة المتربصين (500 دج) + التجهيز (500 دج)</option>
                            <option value="half_pension_list">نصف كفالة (54 دج/شهر - إقامي فقط)</option>
                            <option value="cnas_list">الضمان الاجتماعي CNAS (1% / 2%)</option>
                        </select>
                    </div>
                    <div>
                        <label>رمز القائمة *</label>
                        <input type="text" name="list_code" required placeholder="مثال: L-SEM-2026-01">
                    </div>
                    <div>
                        <label>عنوان القائمة الرسمي *</label>
                        <input type="text" name="list_title" required placeholder="مثال: كشف شبه الرواتب - السداسي الأول 2026">
                    </div>
                    <div>
                        <label>تاريخ القائمة *</label>
                        <input type="date" name="list_date" value="<?= date('Y-m-d') ?>" required>
                    </div>
                    <div>
                        <label>بداية المنحة *</label>
                        <input type="date" name="default_from" value="2026-01-01" required
                               onchange="syncMonthsFromDefaultDates()" oninput="syncMonthsFromDefaultDates()">
                    </div>
                    <div>
                        <label>نهاية المنحة *</label>
                        <input type="date" name="default_to" value="2026-06-30" required
                               onchange="syncMonthsFromDefaultDates()" oninput="syncMonthsFromDefaultDates()">
                    </div>
                    <div>
                        <label>المدة بالأشهر (تُحسب تلقائياً من المنحة)</label>
                        <input type="number" name="months_count" value="6" min="1" required>
                    </div>
                    <div>
                        <label>الأجر الوطني الأدنى المضمون (SNMG)</label>
                        <input type="number" step="0.01" name="smig_amount" value="18000.00">
                    </div>
                    <div>
                        <label>المبلغ الشهري (منحة متربص / السداسي 1)</label>
                        <input type="number" step="0.01" name="monthly_amount" value="3000.00">
                    </div>
                    <div>
                        <label>منحة التجهيز الشهرية (500 دج)</label>
                        <input type="number" step="0.01" name="equipment_monthly" value="500.00">
                    </div>
                    <div>
                        <label>نصف الكفالة الشهري (54 دج - إقامي)</label>
                        <input type="number" step="0.01" name="half_pension_monthly" value="54.00">
                    </div>
                    <div>
                        <label>إدراج السداسيات (2 - 5) للمتمهنين</label>
                        <select name="employer_scope_mode">
                            <option value="institution_only">فقط عندما تكون المؤسسة هي المستخدم</option>
                            <option value="all_selected">لكل المتمهنين المحددين في القائمة</option>
                        </select>
                    </div>
                </div>

                <hr style="margin:18px 0; border:0; border-top:1px solid #e2e8f0;">

                <div style="display:flex; flex-wrap:wrap; gap:10px; align-items:center; margin-bottom:12px;">
                    <select id="filterMode" onchange="filterTraineesList()" style="width:auto; margin-top:0;">
                        <option value="">كل الأنماط</option>
                        <option value="تمهين">تمهين</option>
                        <option value="إقامي">إقامي</option>
                        <option value="خارجي">خارجي</option>
                    </select>
                    <select id="filterSession" onchange="filterTraineesList()" style="width:auto; margin-top:0;">
                        <option value="">كل الدورات</option>
                        <?php foreach ($sessions as $s): ?>
                            <option value="<?= htmlspecialchars($s) ?>"><?= htmlspecialchars($s) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <select id="filterEmployer" onchange="filterTraineesList()" style="width:auto; margin-top:0;">
                        <option value="">كل صفات المستخدم</option>
                        <option value="1">المؤسسة هي المستخدم</option>
                        <option value="0">مستخدم خارجي</option>
                    </select>
                    <input type="text" id="filterName" onkeyup="filterTraineesList()" placeholder="بحث بالاسم أو التخصص..." style="width:240px; margin-top:0;">
                    <button type="button" class="btn btn-blue btn-sm" style="margin-top:0;" onclick="toggleVisible(true)">تحديد الظاهرين</button>
                    <button type="button" class="btn btn-amber btn-sm" style="margin-top:0;" onclick="toggleVisible(false)">إلغاء تحديد الظاهرين</button>
                </div>

                <div class="table-responsive" style="max-height:380px; overflow-y:auto;">
                    <table class="data-table" id="traineesSelectTable">
                        <thead>
                            <tr>
                                <th>تحديد</th>
                                <th>الاسم الكامل</th>
                                <th>النمط</th>
                                <th>الدورة</th>
                                <th>التخصص</th>
                                <th>السداسي</th>
                                <th>المستخدم</th>
                                <th>فترة المنحة (من القائمة)</th>
                                <th>المدة (أشهر)</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($trainees as $tr): ?>
                            <?php
                                $mType = $tr['mode_type'] ?? ($tr['category'] ?? 'تمهين');
                                $sName = $tr['session_name'] ?? 'غير محدد';
                                $semNo = (int)($tr['semester_no'] ?? 1);
                                $isEmp = !empty($tr['institution_employer']) ? 1 : 0;
                            ?>
                            <tr class="tr-row"
                                data-mode="<?= htmlspecialchars($mType) ?>"
                                data-session="<?= htmlspecialchars($sName) ?>"
                                data-employer="<?= $isEmp ?>"
                                data-semester="<?= $semNo ?>"
                                data-search="<?= htmlspecialchars(mb_strtolower(($tr['full_name'] ?? '') . ' ' . ($tr['specialty'] ?? ''))) ?>">
                                <td><input type="checkbox" class="tr-check" name="trainee_ids[]" value="<?= (int)$tr['id'] ?>"></td>
                                <td><?= htmlspecialchars($tr['full_name']) ?></td>
                                <td><?= htmlspecialchars($mType) ?></td>
                                <td><?= htmlspecialchars($sName) ?></td>
                                <td><?= htmlspecialchars($tr['specialty']) ?></td>
                                <td>السداسي <?= $semNo ?></td>
                                <td><?= $isEmp === 1 ? 'المؤسسة' : 'خارجي' ?></td>
                                <td class="cell-grant-period">2026-01-01 -&gt; 2026-06-30</td>
                                <td class="cell-est-months"><strong>6</strong></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <button type="submit" name="save_new_list" class="btn">حفظ القائمة في قاعدة البيانات</button>
            </form>
        </div>

        <div class="card">
            <h2>القوائم المحفوظة (<?= count($savedLists) ?>)</h2>
            <div class="table-responsive">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>الرمز</th>
                            <th>عنوان القائمة</th>
                            <th>النوع</th>
                            <th>التاريخ</th>
                            <th>المبلغ الإجمالي (دج)</th>
                            <th>إجراءات</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        $typeLabels = [
                            'apprenti_pre_wage_list' => 'شبه الرواتب (السداسيات 1-5)',
                            'stagiaire_grant_list'   => 'منحة المتربصين + التجهيز',
                            'half_pension_list'      => 'نصف كفالة (إقامي)',
                            'cnas_list'              => 'الضمان الاجتماعي CNAS'
                        ];
                        foreach ($savedLists as $sl):
                        ?>
                        <tr>
                            <td><?= htmlspecialchars($sl['list_code']) ?></td>
                            <td><?= htmlspecialchars($sl['list_title']) ?></td>
                            <td><?= htmlspecialchars($typeLabels[$sl['list_type']] ?? $sl['list_type']) ?></td>
                            <td><?= htmlspecialchars($sl['list_date']) ?></td>
                            <td><strong><?= number_format((float)$sl['total_amount'], 2) ?></strong></td>
                            <td style="white-space:nowrap;">
                                <a href="save_list.php?print_saved_list=<?= (int)$sl['id'] ?>" target="_blank" class="btn btn-blue btn-sm">طباعة</a>
                                <a href="save_list.php?export_xls=<?= (int)$sl['id'] ?>" class="btn btn-sm">تصدير Excel (.xlsx)</a>
                                <form method="POST" action="save_list.php" style="display:inline;" onsubmit="return confirm('حذف هذه القائمة؟')">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="delete_list" value="<?= (int)$sl['id'] ?>">
                                    <button type="submit" class="btn btn-danger">حذف</button>
                                </form>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <script>
        function filterTraineesList() {
            const modeVal = document.getElementById('filterMode').value;
            const sessVal = document.getElementById('filterSession').value;
            const empVal  = document.getElementById('filterEmployer').value;
            const qVal    = (document.getElementById('filterName').value || '').trim().toLowerCase();

            document.querySelectorAll('#traineesSelectTable tbody tr.tr-row').forEach(row => {
                const rMode = row.getAttribute('data-mode') || '';
                const rSess = row.getAttribute('data-session') || '';
                const rEmp  = row.getAttribute('data-employer') || '0';
                const rBlob = (row.getAttribute('data-search') || '').toLowerCase();

                const okMode = !modeVal || rMode.indexOf(modeVal) !== -1;
                const okSess = !sessVal || rSess === sessVal;
                const okEmp  = !empVal || rEmp === empVal;
                const okQ    = !qVal || rBlob.indexOf(qVal) !== -1;

                row.style.display = (okMode && okSess && okEmp && okQ) ? '' : 'none';
            });
        }

        function toggleVisible(checked) {
            document.querySelectorAll('#traineesSelectTable tbody tr.tr-row').forEach(row => {
                if (row.style.display !== 'none') {
                    const cb = row.querySelector('.tr-check');
                    if (cb) cb.checked = checked;
                }
            });
        }

        function syncMonthsFromDefaultDates() {
            const fromEl = document.querySelector('input[name="default_from"]');
            const toEl = document.querySelector('input[name="default_to"]');
            const monthsEl = document.querySelector('input[name="months_count"]');
            const listTypeEl = document.getElementById('listTypeSelect');

            if (!fromEl || !toEl || !monthsEl) return;

            if (!fromEl.value || !toEl.value) {
                document.querySelectorAll('#traineesSelectTable tbody tr.tr-row').forEach(row => {
                    const periodCell = row.querySelector('.cell-grant-period');
                    const monthsCell = row.querySelector('.cell-est-months');
                    if (periodCell) periodCell.textContent = 'يرجى تحديد فترة المنحة';
                    if (monthsCell) monthsCell.innerHTML = '<strong>-</strong>';
                });
                return;
            }

            const d1 = new Date(fromEl.value + 'T00:00:00Z');
            const d2 = new Date(toEl.value + 'T00:00:00Z');
            if (isNaN(d1.getTime()) || isNaN(d2.getTime())) return;

            if (d2 < d1) {
                monthsEl.value = '1';
                document.querySelectorAll('#traineesSelectTable tbody tr.tr-row').forEach(row => {
                    const periodCell = row.querySelector('.cell-grant-period');
                    const monthsCell = row.querySelector('.cell-est-months');
                    if (periodCell) periodCell.textContent = 'نهاية المنحة قبل بدايتها';
                    if (monthsCell) monthsCell.innerHTML = '<strong>-</strong>';
                });
                return;
            }

            let months = (d2.getUTCFullYear() - d1.getUTCFullYear()) * 12
                + (d2.getUTCMonth() - d1.getUTCMonth());
            const dayDiff = d2.getUTCDate() - d1.getUTCDate();
            const lastDayOfEndMonth = new Date(
                Date.UTC(d2.getUTCFullYear(), d2.getUTCMonth() + 1, 0)
            ).getUTCDate();

            if (dayDiff >= 0 && d1.getUTCDate() === 1 && d2.getUTCDate() >= lastDayOfEndMonth - 1) {
                months += 1;
            } else if (dayDiff >= 15) {
                months += 1;
            } else if (dayDiff < -15) {
                months -= 1;
            }

            months = Math.max(1, months);
            const isPreWage = listTypeEl && listTypeEl.value === 'apprenti_pre_wage_list';
            monthsEl.value = isPreWage ? Math.min(months, 6) : months;

            const periodText = `${fromEl.value} -> ${toEl.value}`;
            document.querySelectorAll('#traineesSelectTable tbody tr.tr-row').forEach(row => {
                const semNo = parseInt(row.getAttribute('data-semester') || '1', 10);
                const rowMonths = (isPreWage && semNo === 1) ? Math.min(months, 6) : months;
                const periodCell = row.querySelector('.cell-grant-period');
                const monthsCell = row.querySelector('.cell-est-months');
                if (periodCell) periodCell.textContent = periodText;
                if (monthsCell) monthsCell.innerHTML = `<strong>${rowMonths}</strong>`;
            });
        }

        function applyListDefaults() {
            const t = document.getElementById('listTypeSelect').value;
            const monthlyEl = document.querySelector('input[name="monthly_amount"]');
            const equipEl = document.querySelector('input[name="equipment_monthly"]');
            const halfEl = document.querySelector('input[name="half_pension_monthly"]');

            if (t === 'apprenti_pre_wage_list') {
                monthlyEl.value = '3000.00';
            } else if (t === 'stagiaire_grant_list') {
                monthlyEl.value = '500.00';
                equipEl.value = '500.00';
            } else if (t === 'half_pension_list') {
                halfEl.value = '54.00';
            }
            syncMonthsFromDefaultDates();
        }

        document.addEventListener('DOMContentLoaded', function () {
            const fromEl = document.querySelector('input[name="default_from"]');
            const toEl = document.querySelector('input[name="default_to"]');
            if (fromEl) {
                fromEl.addEventListener('change', syncMonthsFromDefaultDates);
                fromEl.addEventListener('input', syncMonthsFromDefaultDates);
            }
            if (toEl) {
                toEl.addEventListener('change', syncMonthsFromDefaultDates);
                toEl.addEventListener('input', syncMonthsFromDefaultDates);
            }
            syncMonthsFromDefaultDates();
        });
    </script>
</body>
</html>