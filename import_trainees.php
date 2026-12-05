<?php
require_once 'config.php';
require_once 'security.php';
require_once 'tafqeet.php';

function ensure_trainees_columns(PDO $pdo): void {
    try {
        $colsStmt = $pdo->query("SHOW COLUMNS FROM `trainees`");
        $existing = $colsStmt ? $colsStmt->fetchAll(PDO::FETCH_COLUMN) : [];

        if (!in_array('semester_no', $existing, true)) {
            $pdo->exec("ALTER TABLE `trainees` ADD COLUMN `semester_no` TINYINT(1) NOT NULL DEFAULT 1");
        }
        if (!in_array('institution_employer', $existing, true)) {
            $pdo->exec("ALTER TABLE `trainees` ADD COLUMN `institution_employer` TINYINT(1) NOT NULL DEFAULT 0");
        }
        if (!in_array('host_org_type', $existing, true)) {
            $pdo->exec("ALTER TABLE `trainees` ADD COLUMN `host_org_type` VARCHAR(20) NOT NULL DEFAULT 'external'");
        }
    } catch (Throwable $e) {
        // يُترك ليظهر الخطأ بوضوح إذا كانت صلاحيات قاعدة البيانات تمنع ALTER TABLE
        throw $e;
    }
}

$msg = "";
$error = "";

try {
    ensure_trainees_columns($pdo);
} catch (Throwable $e) {
    $error = "تعذر التحقق من بنية جدول trainees تلقائياً." . error_detail($e);
}

function normalizeDate($val): ?string {
    if ($val === null || $val === '') {
        return null;
    }

    if (is_numeric($val)) {
        $num = (float)$val;
        if ($num > 20000 && $num < 80000) {
            $days = (int)floor($num);
            $base = new DateTime('1899-12-30');
            $base->modify('+' . $days . ' days');
            return $base->format('Y-m-d');
        }
    }

    $str = trim(str_replace('/', '-', (string)$val));
    if ($str === '' || $str === '-') {
        return null;
    }
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $str)) {
        return $str;
    }
    if (preg_match('/^(\d{2})-(\d{2})-(\d{4})$/', $str, $m)) {
        return $m[3] . '-' . $m[2] . '-' . $m[1];
    }
    if (preg_match('/^(\d{4})\/(\d{1,2})\/(\d{1,2})$/', trim((string)$val), $m)) {
        return sprintf('%04d-%02d-%02d', (int)$m[1], (int)$m[2], (int)$m[3]);
    }
    return null;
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

function xlsx_ref_to_col_index(string $cellRef, int $fallbackIndex): int {
    if (preg_match('/^([A-Z]+)\d+$/i', trim($cellRef), $m)) {
        $letters = strtoupper($m[1]);
        $col = 0;
        $len = strlen($letters);
        for ($i = 0; $i < $len; $i++) {
            $col = ($col * 26) + (ord($letters[$i]) - 64);
        }
        return max(0, $col - 1);
    }
    return max(0, $fallbackIndex);
}

/**
 * قراءة صفوف ملف .xlsx حقيقي عبر ZipArchive و SimpleXML
 *
 * @return array<int, array<int, string>>
 */
function parse_xlsx_rows(string $tmpFilePath): array {
    if (!class_exists('ZipArchive')) {
        throw new RuntimeException("امتداد ZipArchive غير مفعل في PHP على الخادم.");
    }

    $zip = new ZipArchive();
    if ($zip->open($tmpFilePath, ZipArchive::RDONLY) !== true) {
        throw new RuntimeException("تعذر فتح ملف .xlsx كأرشيف مضغوط.");
    }

    $sharedStrings = [];
    $sharedXmlRaw = $zip->getFromName('xl/sharedStrings.xml');
    if ($sharedXmlRaw !== false) {
        libxml_use_internal_errors(true);
        $sXml = simplexml_load_string($sharedXmlRaw);
        libxml_clear_errors();
        if ($sXml !== false) {
            foreach ($sXml->si as $si) {
                if (isset($si->t)) {
                    $sharedStrings[] = (string)$si->t;
                } elseif (isset($si->r)) {
                    $richText = '';
                    foreach ($si->r as $run) {
                        $richText .= (string)($run->t ?? '');
                    }
                    $sharedStrings[] = $richText;
                } else {
                    $sharedStrings[] = '';
                }
            }
        }
    }

    $sheetPath = 'xl/worksheets/sheet1.xml';
    $wbRaw = $zip->getFromName('xl/workbook.xml');
    $wbRelsRaw = $zip->getFromName('xl/_rels/workbook.xml.rels');
    if ($wbRaw !== false && $wbRelsRaw !== false) {
        libxml_use_internal_errors(true);
        $wbXml = simplexml_load_string($wbRaw);
        $relsXml = simplexml_load_string($wbRelsRaw);
        libxml_clear_errors();

        if ($wbXml !== false && $relsXml !== false && isset($wbXml->sheets->sheet[0])) {
            $rAttrs = $wbXml->sheets->sheet[0]->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships');
            $targetRid = (string)($rAttrs['id'] ?? '');
            if ($targetRid !== '') {
                foreach ($relsXml->Relationship as $rel) {
                    if ((string)($rel['Id'] ?? '') === $targetRid) {
                        $target = ltrim((string)($rel['Target'] ?? ''), '/');
                        if (strpos($target, 'xl/') !== 0) {
                            $target = 'xl/' . $target;
                        }
                        if ($zip->locateName($target) !== false) {
                            $sheetPath = $target;
                        }
                        break;
                    }
                }
            }
        }
    }

    $sheetXmlRaw = $zip->getFromName($sheetPath);
    $zip->close();

    if ($sheetXmlRaw === false) {
        throw new RuntimeException("تعذر العثور على ورقة البيانات داخل ملف .xlsx.");
    }

    libxml_use_internal_errors(true);
    $sheetXml = simplexml_load_string($sheetXmlRaw);
    libxml_clear_errors();

    if ($sheetXml === false || !isset($sheetXml->sheetData->row)) {
        throw new RuntimeException("بنية XML الخاصة بورقة .xlsx غير صالحة.");
    }

    $rowsData = [];
    foreach ($sheetXml->sheetData->row as $rowNode) {
        $cells = [];
        $pos = 0;

        foreach ($rowNode->c as $cNode) {
            $ref = (string)($cNode['r'] ?? '');
            $colIdx = xlsx_ref_to_col_index($ref, $pos);

            while (count($cells) < $colIdx) {
                $cells[] = '';
            }

            $type = (string)($cNode['t'] ?? '');
            $val = '';

            if ($type === 's') {
                $sIdx = (int)($cNode->v ?? -1);
                $val = $sharedStrings[$sIdx] ?? '';
            } elseif ($type === 'inlineStr') {
                if (isset($cNode->is->t)) {
                    $val = (string)$cNode->is->t;
                } elseif (isset($cNode->is->r)) {
                    $txt = '';
                    foreach ($cNode->is->r as $run) {
                        $txt .= (string)($run->t ?? '');
                    }
                    $val = $txt;
                }
            } else {
                $val = (string)($cNode->v ?? '');
            }

            $cells[$colIdx] = trim($val);
            $pos = $colIdx + 1;
        }

        $rowsData[] = $cells;
    }

    return $rowsData;
}

// تحميل ملف Excel نموذجي حقيقي بصيغة .xlsx عبر ZipArchive
if (isset($_GET['download_sample'])) {
    $headers = [
        'الرقم', 'الاسم الكامل', 'النمط', 'الدورة', 'التخصص',
        'تاريخ بداية التكوين', 'تاريخ نهاية التكوين', 'رقم الحساب',
        'الاسم بالفرنسية', 'تاريخ بداية المنحة', 'تاريخ نهاية المنحة',
        'السداسي (1-5)', 'المؤسسة مستخدم', 'مكان التمهين'
    ];
    $sampleRows = [
        [
            ['type' => 'number', 'value' => 1, 'style' => 3],
            'زبلاك خيرة ملك', 'تمهين', 'أكتوبر 2024', 'الأمانة المكتبية',
            '2024-10-08', '2026-10-07', '44322460 38',
            'ZAIBAK Khira malak', '2026-01-01', '2026-06-30',
            ['type' => 'number', 'value' => 1, 'style' => 3], 'لا', 'مؤسسة أخرى'
        ],
        [
            ['type' => 'number', 'value' => 2, 'style' => 3],
            'مخطاري زهرة', 'تمهين', 'أكتوبر 2024', 'الأمانة المكتبية',
            '2024-10-08', '2026-10-07', '40397951 93',
            'MOKHTARI Zohra', '2026-01-01', '2026-06-30',
            ['type' => 'number', 'value' => 2, 'style' => 3], 'نعم', 'داخل المؤسسة'
        ],
    ];
    export_rows_to_xlsx('trainees_sample.xlsx', 'المستفيدون', $headers, $sampleRows);
}

// تصدير جميع المستفيدين المسجلين بصيغة .xlsx حقيقي عبر ZipArchive
if (isset($_GET['export_trainees'])) {
    $exportRows = $pdo->query("SELECT * FROM trainees ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);
    $headers = [
        'الرقم', 'الاسم الكامل', 'النمط', 'الدورة', 'التخصص',
        'تاريخ بداية التكوين', 'تاريخ نهاية التكوين', 'رقم الحساب',
        'الاسم بالفرنسية', 'تاريخ بداية المنحة', 'تاريخ نهاية المنحة',
        'السداسي (1-5)', 'المؤسسة مستخدم', 'مكان التمهين'
    ];
    $xlsxRows = [];
    foreach ($exportRows as $idx => $r) {
        $mVal = $r['mode_type'] ?? ($r['category'] ?? 'تمهين');
        $sVal = $r['session_name'] ?? 'غير محدد';
        $semVal = (int)($r['semester_no'] ?? 1);
        $empLabel = !empty($r['institution_employer']) ? 'نعم' : 'لا';
        $hostLabel = (($r['host_org_type'] ?? 'external') === 'institution') ? 'داخل المؤسسة' : 'مؤسسة أخرى';

        $xlsxRows[] = [
            ['type' => 'number', 'value' => $idx + 1, 'style' => 3],
            $r['full_name'] ?? '',
            $mVal,
            $sVal,
            $r['specialty'] ?? '',
            $r['training_start'] ?? '',
            $r['training_end'] ?? '',
            $r['ccp_account'] ?? '',
            $r['full_name_fr'] ?? '',
            $r['grant_start'] ?? '',
            $r['grant_end'] ?? '',
            ['type' => 'number', 'value' => $semVal, 'style' => 3],
            $empLabel,
            $hostLabel,
        ];
    }
    export_rows_to_xlsx('trainees_cfpa04_adrar.xlsx', 'المستفيدون', $headers, $xlsxRows);
}

// حذف مستفيد من جدول trainees
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_trainee'])) {
    $delId = (int)$_POST['delete_trainee'];
    try {
        $stmt = $pdo->prepare("DELETE FROM trainees WHERE id = ?");
        $stmt->execute([$delId]);
        header("Location: import_trainees.php?deleted=1");
        exit;
    } catch (Exception $e) {
        $error = "تعذر حذف المستفيد (قد يكون مرتبطاً بقائمة محفوظة)." . error_detail($e);
    }
}

if (isset($_GET['deleted'])) {
    $msg = "تم حذف المستفيد بنجاح.";
}

if (isset($_GET['updated'])) {
    $msg = "تم تحديث بيانات المستفيد بنجاح.";
}

// إضافة مستفيد جديد
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_trainee'])) {
    $full_name            = trim($_POST['full_name'] ?? '');
    $mode_type            = trim($_POST['mode_type'] ?? 'تمهين');
    $session_name         = trim($_POST['session_name'] ?? 'غير محدد');
    $specialty            = trim($_POST['specialty'] ?? 'غير محدد');
    $t_start              = normalizeDate($_POST['training_start'] ?? '');
    $t_end                = normalizeDate($_POST['training_end'] ?? '');
    $ccp_account          = trim($_POST['ccp_account'] ?? '');
    $full_name_fr         = trim($_POST['full_name_fr'] ?? '');
    $g_start              = normalizeDate($_POST['grant_start'] ?? '') ?: $t_start;
    $g_end                = normalizeDate($_POST['grant_end'] ?? '') ?: $t_end;
    $semester_no          = (int)($_POST['semester_no'] ?? 1);
    if ($semester_no < 1 || $semester_no > 5) $semester_no = 1;
    $institution_employer = !empty($_POST['institution_employer']) ? 1 : 0;
    $host_org_type        = ($_POST['host_org_type'] ?? 'external') === 'institution' ? 'institution' : 'external';

    if ($full_name === '' || !$t_start || !$t_end) {
        $error = "يرجى إدخال الاسم وتاريخي بداية ونهاية التكوين.";
    } elseif ($t_end < $t_start || $g_end < $g_start) {
        $error = "تاريخ النهاية يجب أن يكون بعد تاريخ البداية.";
    } else {
        try {
            $stmt = $pdo->prepare("
                INSERT INTO trainees
                (full_name, mode_type, session_name, specialty, training_start, training_end, ccp_account, full_name_fr, grant_start, grant_end, semester_no, institution_employer, host_org_type)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt->execute([
                $full_name,
                $mode_type ?: 'تمهين',
                $session_name ?: 'غير محدد',
                $specialty ?: 'غير محدد',
                $t_start,
                $t_end,
                $ccp_account !== '' ? $ccp_account : null,
                $full_name_fr !== '' ? $full_name_fr : null,
                $g_start,
                $g_end,
                $semester_no,
                $institution_employer,
                $host_org_type
            ]);
            header("Location: import_trainees.php?updated=1");
            exit;
        } catch (Exception $e) {
            $error = "حدث خطأ أثناء إضافة المستفيد." . error_detail($e);
        }
    }
}

// تحديث بيانات مستفيد موجود
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_trainee'])) {
    $editId               = (int)($_POST['trainee_id'] ?? 0);
    $full_name            = trim($_POST['full_name'] ?? '');
    $mode_type            = trim($_POST['mode_type'] ?? 'تمهين');
    $session_name         = trim($_POST['session_name'] ?? 'غير محدد');
    $specialty            = trim($_POST['specialty'] ?? 'غير محدد');
    $t_start              = normalizeDate($_POST['training_start'] ?? '');
    $t_end                = normalizeDate($_POST['training_end'] ?? '');
    $ccp_account          = trim($_POST['ccp_account'] ?? '');
    $full_name_fr         = trim($_POST['full_name_fr'] ?? '');
    $g_start              = normalizeDate($_POST['grant_start'] ?? '') ?: $t_start;
    $g_end                = normalizeDate($_POST['grant_end'] ?? '') ?: $t_end;
    $semester_no          = (int)($_POST['semester_no'] ?? 1);
    if ($semester_no < 1 || $semester_no > 5) $semester_no = 1;
    $institution_employer = !empty($_POST['institution_employer']) ? 1 : 0;
    $host_org_type        = ($_POST['host_org_type'] ?? 'external') === 'institution' ? 'institution' : 'external';

    if ($editId <= 0 || $full_name === '' || !$t_start || !$t_end) {
        $error = "يرجى التحقق من صحة الحقول المطلوبة قبل الحفظ.";
    } elseif ($t_end < $t_start || $g_end < $g_start) {
        $error = "تاريخ النهاية يجب أن يكون بعد تاريخ البداية.";
    } else {
        try {
            $stmt = $pdo->prepare("
                UPDATE trainees
                SET full_name = ?, mode_type = ?, session_name = ?, specialty = ?,
                    training_start = ?, training_end = ?, ccp_account = ?, full_name_fr = ?,
                    grant_start = ?, grant_end = ?, semester_no = ?, institution_employer = ?, host_org_type = ?
                WHERE id = ?
            ");
            $stmt->execute([
                $full_name,
                $mode_type ?: 'تمهين',
                $session_name ?: 'غير محدد',
                $specialty ?: 'غير محدد',
                $t_start,
                $t_end,
                $ccp_account !== '' ? $ccp_account : null,
                $full_name_fr !== '' ? $full_name_fr : null,
                $g_start,
                $g_end,
                $semester_no,
                $institution_employer,
                $host_org_type,
                $editId
            ]);
            header("Location: import_trainees.php?updated=1");
            exit;
        } catch (Exception $e) {
            $error = "حدث خطأ أثناء التعديل." . error_detail($e);
        }
    }
}

// استيراد ملف Excel (.xlsx / .xml / .xls)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['import_excel'])) {
    if (!isset($_FILES['excel_file']) || $_FILES['excel_file']['error'] !== UPLOAD_ERR_OK) {
        $error = "يرجى اختيار ملف Excel (.xlsx / .xml / .xls) قبل الضغط على زر الاستيراد.";
    } else {
        $tmpPath = $_FILES['excel_file']['tmp_name'];
        $origName = $_FILES['excel_file']['name'] ?? '';
        $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
        $content = '';
        $rowsData = [];

        try {
            if (!in_array($ext, ['xlsx', 'xls', 'xml'], true)) {
                throw new RuntimeException("صيغة الملف غير مسموحة. الصيغ المقبولة: .xlsx / .xls / .xml");
            }
            if ((int)$_FILES['excel_file']['size'] > 10 * 1024 * 1024 || !is_uploaded_file($tmpPath)) {
                throw new RuntimeException("حجم الملف يتجاوز 10 ميغابايت أو أن الملف غير صالح.");
            }
            $content = file_get_contents($tmpPath);

            ensure_trainees_columns($pdo);

            if ($ext === 'xlsx' || strncmp((string)$content, "PK\x03\x04", 4) === 0) {
                $rowsData = parse_xlsx_rows($tmpPath);
            } elseif (strpos((string)$content, 'urn:schemas-microsoft-com:office:spreadsheet') !== false) {
                libxml_use_internal_errors(true);
                $xml = simplexml_load_string((string)$content);
                libxml_clear_errors();

                if ($xml !== false) {
                    $xml->registerXPathNamespace('ss', 'urn:schemas-microsoft-com:office:spreadsheet');
                    $xmlRows = $xml->xpath('//ss:Worksheet[1]/ss:Table/ss:Row');
                    foreach ($xmlRows as $xRow) {
                        $cells = [];
                        $colCursor = 0;
                        foreach ($xRow->children('urn:schemas-microsoft-com:office:spreadsheet')->Cell as $xCell) {
                            $attrs = $xCell->attributes('urn:schemas-microsoft-com:office:spreadsheet');
                            if (isset($attrs['Index'])) {
                                $targetIdx = (int)$attrs['Index'] - 1;
                                while ($colCursor < $targetIdx) {
                                    $cells[] = '';
                                    $colCursor++;
                                }
                            }
                            $val = isset($xCell->Data) ? trim((string)$xCell->Data) : '';
                            $cells[] = $val;
                            $colCursor++;
                        }
                        $rowsData[] = $cells;
                    }
                }
            } else {
                $dom = new DOMDocument();
                libxml_use_internal_errors(true);
                $loaded = $dom->loadHTML('<?xml encoding="utf-8" ?>' . (string)$content);
                libxml_clear_errors();

                if ($loaded) {
                    foreach ($dom->getElementsByTagName('tr') as $trNode) {
                        $cells = [];
                        foreach ($trNode->childNodes as $child) {
                            if ($child->nodeName === 'td' || $child->nodeName === 'th') {
                                $cells[] = trim($child->textContent);
                            }
                        }
                        $rowsData[] = $cells;
                    }
                }
            }
        } catch (PDOException $e) {
            $error = "تعذر قراءة الملف أو تحديث الجدول." . error_detail($e);
            $rowsData = [];
        } catch (RuntimeException $e) {
            $error = $e->getMessage();
            $rowsData = [];
        } catch (Throwable $e) {
            $error = "تعذر قراءة الملف أو تحديث الجدول." . error_detail($e);
            $rowsData = [];
        }

        if ($error === '' && empty($rowsData)) {
            $error = "تعذر قراءة جدول البيانات. تأكد أن الملف بصيغة .xlsx أو XML Spreadsheet أو جدول صحيح.";
        } elseif ($error === '') {
            try {
                $pdo->beginTransaction();
                $stmt = $pdo->prepare("
                    INSERT INTO trainees
                    (full_name, mode_type, session_name, specialty, training_start, training_end, ccp_account, full_name_fr, grant_start, grant_end, semester_no, institution_employer, host_org_type)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ");

                $importedCount = 0;
                $skippedCount = 0;
                $seenKeys = [];
                $normalizeDuplicateKey = static function (string $value): string {
                    $value = trim(preg_replace('/\s+/u', ' ', $value) ?? $value);
                    return function_exists('mb_strtolower')
                        ? mb_strtolower($value, 'UTF-8')
                        : strtolower($value);
                };

                $existingRows = $pdo->query(
                    "SELECT full_name, mode_type, specialty FROM trainees"
                )->fetchAll(PDO::FETCH_ASSOC);
                foreach ($existingRows as $existingRow) {
                    $key = implode('|', [
                        $normalizeDuplicateKey((string)($existingRow['full_name'] ?? '')),
                        $normalizeDuplicateKey((string)($existingRow['mode_type'] ?? '')),
                        $normalizeDuplicateKey((string)($existingRow['specialty'] ?? '')),
                    ]);
                    $seenKeys[$key] = true;
                }

                foreach ($rowsData as $cells) {
                    if (empty($cells)) {
                        continue;
                    }

                    $nonEmptyCells = array_filter($cells, static fn($c) => trim((string)$c) !== '');
                    if (empty($nonEmptyCells)) {
                        continue;
                    }

                    $firstVal = trim((string)($cells[0] ?? ''));
                    $secondVal = trim((string)($cells[1] ?? ''));
                    if (
                        mb_strpos($firstVal, 'الرقم') !== false ||
                        mb_strpos($secondVal, 'الاسم الكامل') !== false ||
                        mb_strpos($firstVal, 'الاسم الكامل') !== false
                    ) {
                        continue;
                    }

                    $hasSeqCol = (count($cells) >= 2 && is_numeric($firstVal) && (int)$firstVal > 0 && (int)$firstVal < 100000);
                    $offset = $hasSeqCol ? 1 : 0;

                    $full_name    = trim((string)($cells[$offset + 0] ?? ''));
                    $mode_type    = trim((string)($cells[$offset + 1] ?? 'تمهين'));
                    $session_name = trim((string)($cells[$offset + 2] ?? 'غير محدد'));
                    $specialty    = trim((string)($cells[$offset + 3] ?? 'غير محدد'));
                    $t_start      = normalizeDate($cells[$offset + 4] ?? null) ?? date('Y-m-d');
                    $t_end        = normalizeDate($cells[$offset + 5] ?? null) ?? date('Y-m-d', strtotime('+2 years'));
                    $ccp_raw      = trim((string)($cells[$offset + 6] ?? ''));
                    $ccp_account  = $ccp_raw !== '' ? $ccp_raw : null;
                    $fr_raw       = trim((string)($cells[$offset + 7] ?? ''));
                    $full_name_fr = $fr_raw !== '' ? $fr_raw : null;
                    $g_start      = normalizeDate($cells[$offset + 8] ?? null);
                    $g_end        = normalizeDate($cells[$offset + 9] ?? null);

                    $semester_no = (int)($cells[$offset + 10] ?? 1);
                    if ($semester_no < 1 || $semester_no > 5) {
                        $semester_no = 1;
                    }

                    $instRaw = mb_strtolower(trim((string)($cells[$offset + 11] ?? '')));
                    $institution_employer = in_array($instRaw, ['1', 'نعم', 'oui', 'yes', 'true', 'مستخدم'], true) ? 1 : 0;

                    $hostRaw = mb_strtolower(trim((string)($cells[$offset + 12] ?? '')));
                    $host_org_type = (mb_strpos($hostRaw, 'داخل') !== false || mb_strpos($hostRaw, 'المركز') !== false || $hostRaw === 'institution')
                        ? 'institution'
                        : 'external';

                    if ($full_name === '') {
                        continue;
                    }

                    $duplicateKey = implode('|', [
                        $normalizeDuplicateKey($full_name),
                        $normalizeDuplicateKey($mode_type !== '' ? $mode_type : 'تمهين'),
                        $normalizeDuplicateKey($specialty !== '' ? $specialty : 'غير محدد'),
                    ]);
                    if (isset($seenKeys[$duplicateKey])) {
                        $skippedCount++;
                        continue;
                    }

                    $stmt->execute([
                        $full_name,
                        $mode_type !== '' ? $mode_type : 'تمهين',
                        $session_name !== '' ? $session_name : 'غير محدد',
                        $specialty !== '' ? $specialty : 'غير محدد',
                        $t_start,
                        $t_end,
                        $ccp_account,
                        $full_name_fr,
                        $g_start,
                        $g_end,
                        $semester_no,
                        $institution_employer,
                        $host_org_type
                    ]);
                    $seenKeys[$duplicateKey] = true;
                    $importedCount++;
                }

                $pdo->commit();
                $msg = "تم استيراد {$importedCount} مستفيداً بنجاح إلى قاعدة البيانات.";
                if ($skippedCount > 0) {
                    $msg .= " وتم تجاهل {$skippedCount} سطر مكرر حسب تطابق الاسم والنمط والتخصص.";
                }
            } catch (Exception $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $error = "حدث خطأ أثناء الحفظ." . error_detail($e);
            }
        }
    }
}

$editRow = null;
if (isset($_GET['edit_id'])) {
    $eId = (int)$_GET['edit_id'];
    $eStmt = $pdo->prepare("SELECT * FROM trainees WHERE id = ?");
    $eStmt->execute([$eId]);
    $editRow = $eStmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

$trainees = $pdo->query("SELECT * FROM trainees ORDER BY id DESC")->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>استيراد وإدارة المستفيدين - CFPA 04 أدرار</title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body>
    <?php require_once 'navbar.php'; ?>

    <div class="container">
        <div class="page-header">
            <div>
                <h1>استيراد وإدارة قائمة المتربصين والمتمهنين</h1>
                <p>رفع ملف إكسل (.xlsx) أو تصديره، وتعديل أو حذف المستفيدين المسجلين مباشرة</p>
            </div>
            <div>
                <a href="#add-trainee-dialog" class="btn btn-amber btn-sm" onclick="openAddTraineeDialog(); return false;">إضافة مستفيد جديد</a>
                <a href="import_trainees.php?download_sample=1" class="btn btn-blue btn-sm">تحميل نموذج Excel (.xlsx)</a>
                <a href="import_trainees.php?export_trainees=1" class="btn btn-sm">تصدير المستفيدين (.xlsx)</a>
                <a href="save_list.php" class="btn btn-amber btn-sm">حفظ وتصدير القوائم</a>
            </div>
        </div>

        <?php if ($msg): ?><div class="alert alert-success"><?= htmlspecialchars($msg) ?></div><?php endif; ?>
        <?php if ($error): ?><div class="alert alert-danger"><?= htmlspecialchars($error) ?></div><?php endif; ?>

        <dialog id="add-trainee-dialog" style="width:min(920px, calc(100% - 32px)); border:0; border-radius:10px; padding:0; direction:rtl;">
            <div class="card" style="margin:0; max-height:90vh; overflow:auto;">
                <div style="display:flex; justify-content:space-between; align-items:center; gap:12px;">
                    <h2 style="margin:0;">إضافة مستفيد جديد</h2>
                    <button type="button" class="btn btn-danger" style="margin-top:0;" onclick="closeAddTraineeDialog()">إغلاق</button>
                </div>
                <form method="POST" style="margin-top:14px;">
                    <?= csrf_field() ?>
                    <div class="grid-3">
                        <div>
                            <label>الاسم الكامل *</label>
                            <input type="text" name="full_name" required>
                        </div>
                        <div>
                            <label>النمط *</label>
                            <select name="mode_type" class="mode-grant-trigger" required>
                                <option value="تمهين">تمهين</option>
                                <option value="إقامي">إقامي</option>
                                <option value="خارجي">خارجي</option>
                            </select>
                        </div>
                        <div>
                            <label>الدورة *</label>
                            <input type="text" name="session_name" value="غير محدد" required>
                        </div>
                        <div>
                            <label>التخصص *</label>
                            <input type="text" name="specialty" value="غير محدد" required>
                        </div>
                        <div>
                            <label>السداسي التكويني (1 - 5)</label>
                            <select name="semester_no">
                                <?php for ($s = 1; $s <= 5; $s++): ?>
                                    <option value="<?= $s ?>">السداسي <?= $s ?></option>
                                <?php endfor; ?>
                            </select>
                        </div>
                        <div>
                            <label>صفة المستخدم</label>
                            <select name="institution_employer" class="employer-grant-trigger">
                                <option value="0">مستخدم خارجي</option>
                                <option value="1">المؤسسة هي المستخدم</option>
                            </select>
                        </div>
                        <div>
                            <label>مكان مزاولة التمهين</label>
                            <select name="host_org_type">
                                <option value="external">مؤسسة أخرى</option>
                                <option value="institution">داخل المؤسسة</option>
                            </select>
                        </div>
                        <div>
                            <label>تاريخ بداية التكوين *</label>
                            <input type="date" name="training_start" class="training-start" required>
                        </div>
                        <div>
                            <label>تاريخ نهاية التكوين *</label>
                            <input type="date" name="training_end" class="training-end" required>
                        </div>
                        <div>
                            <label>رقم الحساب</label>
                            <input type="text" name="ccp_account">
                        </div>
                        <div>
                            <label>الاسم بالفرنسية</label>
                            <input type="text" name="full_name_fr">
                        </div>
                        <div>
                            <label>تاريخ بداية المنحة</label>
                            <input type="date" name="grant_start" class="grant-start" readonly>
                        </div>
                        <div>
                            <label>تاريخ نهاية المنحة</label>
                            <input type="date" name="grant_end" class="grant-end" readonly>
                        </div>
                    </div>
                    <div style="display:flex; gap:10px; margin-top:14px;">
                        <button type="submit" name="add_trainee" class="btn btn-blue" style="margin-top:0;">حفظ المستفيد</button>
                        <button type="button" class="btn btn-amber btn-sm" style="margin-top:0;" onclick="closeAddTraineeDialog()">إلغاء</button>
                    </div>
                </form>
            </div>
        </dialog>

        <?php if ($editRow): ?>
        <div class="card" style="border:2px solid #2563eb;">
            <h2>تعديل بيانات المستفيد: <?= htmlspecialchars((string)($editRow['full_name'] ?? '')) ?></h2>
            <form method="POST">
                <?= csrf_field() ?>
                <input type="hidden" name="trainee_id" value="<?= (int)$editRow['id'] ?>">
                <div class="grid-3">
                    <div>
                        <label>الاسم الكامل *</label>
                        <input type="text" name="full_name" value="<?= htmlspecialchars((string)($editRow['full_name'] ?? '')) ?>" required>
                    </div>
                    <div>
                        <label>النمط *</label>
                        <select name="mode_type" class="mode-grant-trigger" required>
                            <?php $curMode = (string)($editRow['mode_type'] ?? ($editRow['category'] ?? 'تمهين')); ?>
                            <option value="تمهين" <?= $curMode === 'تمهين' ? 'selected' : '' ?>>تمهين</option>
                            <option value="إقامي" <?= ($curMode === 'إقامي' || $curMode === 'اقامي') ? 'selected' : '' ?>>إقامي</option>
                            <option value="خارجي" <?= $curMode === 'خارجي' ? 'selected' : '' ?>>خارجي</option>
                        </select>
                    </div>
                    <div>
                        <label>الدورة *</label>
                        <input type="text" name="session_name" value="<?= htmlspecialchars((string)($editRow['session_name'] ?? '')) ?>" required>
                    </div>
                    <div>
                        <label>التخصص *</label>
                        <input type="text" name="specialty" value="<?= htmlspecialchars((string)($editRow['specialty'] ?? '')) ?>" required>
                    </div>
                    <div>
                        <label>السداسي التكويني (1 - 5)</label>
                        <select name="semester_no">
                            <?php $curSem = (int)($editRow['semester_no'] ?? 1); ?>
                            <?php for ($s = 1; $s <= 5; $s++): ?>
                                <option value="<?= $s ?>" <?= $curSem === $s ? 'selected' : '' ?>>السداسي <?= $s ?></option>
                            <?php endfor; ?>
                        </select>
                    </div>
                    <div>
                        <label>صفة المستخدم</label>
                        <select name="institution_employer" class="employer-grant-trigger">
                            <?php $curEmp = !empty($editRow['institution_employer']) ? 1 : 0; ?>
                            <option value="0" <?= $curEmp === 0 ? 'selected' : '' ?>>مستخدم خارجي</option>
                            <option value="1" <?= $curEmp === 1 ? 'selected' : '' ?>>المؤسسة هي المستخدم</option>
                        </select>
                    </div>
                    <div>
                        <label>مكان مزاولة التمهين</label>
                        <select name="host_org_type">
                            <?php $curHost = (string)($editRow['host_org_type'] ?? 'external'); ?>
                            <option value="external" <?= $curHost === 'external' ? 'selected' : '' ?>>مؤسسة أخرى</option>
                            <option value="institution" <?= $curHost === 'institution' ? 'selected' : '' ?>>داخل المؤسسة</option>
                        </select>
                    </div>
                    <div>
                        <label>تاريخ بداية التكوين *</label>
                        <input type="date" name="training_start" class="training-start" value="<?= htmlspecialchars((string)($editRow['training_start'] ?? '')) ?>" required>
                    </div>
                    <div>
                        <label>تاريخ نهاية التكوين *</label>
                        <input type="date" name="training_end" class="training-end" value="<?= htmlspecialchars((string)($editRow['training_end'] ?? '')) ?>" required>
                    </div>
                    <div>
                        <label>رقم الحساب</label>
                        <input type="text" name="ccp_account" value="<?= htmlspecialchars((string)($editRow['ccp_account'] ?? '')) ?>">
                    </div>
                    <div>
                        <label>الاسم بالفرنسية</label>
                        <input type="text" name="full_name_fr" value="<?= htmlspecialchars((string)($editRow['full_name_fr'] ?? '')) ?>">
                    </div>
                    <div>
                        <label>تاريخ بداية المنحة</label>
                        <input type="date" name="grant_start" class="grant-start" value="<?= htmlspecialchars((string)($editRow['grant_start'] ?: $editRow['training_start'] ?? '')) ?>" readonly>
                    </div>
                    <div>
                        <label>تاريخ نهاية المنحة</label>
                        <input type="date" name="grant_end" class="grant-end" value="<?= htmlspecialchars((string)($editRow['grant_end'] ?: $editRow['training_end'] ?? '')) ?>" readonly>
                    </div>
                </div>
                <div style="display:flex; gap:10px; margin-top:14px;">
                    <button type="submit" name="update_trainee" class="btn btn-blue" style="margin-top:0;">حفظ التعديلات</button>
                    <a href="import_trainees.php" class="btn btn-amber btn-sm" style="margin-top:0;">إلغاء</a>
                </div>
            </form>
        </div>
        <?php endif; ?>

        <div class="card">
            <h2>اختيار ملف Excel (.xlsx / .xml / .xls)</h2>
            <form method="POST" enctype="multipart/form-data">
                <?= csrf_field() ?>
                <div style="display:flex; flex-wrap:wrap; gap:12px; align-items:center;">
                    <input type="file" name="excel_file" accept=".xlsx,.xml,.xls" required style="max-width:420px;">
                    <button type="submit" name="import_excel" class="btn" style="margin-top:0;">استيراد ملف Excel</button>
                </div>
            </form>
        </div>

        <div class="card">
            <div style="display:flex; flex-wrap:wrap; gap:12px; align-items:center; justify-content:space-between; margin-bottom:12px;">
                <h2 style="margin:0;">المستفيدون المسجلون في قاعدة البيانات (<?= count($trainees) ?>)</h2>
                <div style="display:flex; flex-wrap:wrap; gap:8px; align-items:center;">
                    <input type="text"
                           id="registeredSearchInput"
                           onkeyup="filterRegisteredTrainees()"
                           placeholder="بحث سريع بالاسم، النمط، الدورة، التخصص أو الحساب..."
                           style="width:320px; max-width:100%; margin-top:0;">
                    <button type="button"
                            class="btn btn-amber btn-sm"
                            style="margin-top:0;"
                            onclick="clearRegisteredSearch()">مسح</button>
                    <span id="registeredSearchCount" style="font-weight:700; font-size:13px; color:#0f766e;"></span>
                </div>
            </div>
            <div class="table-responsive">
                <table class="data-table" id="registeredTraineesTable">
                    <thead>
                        <tr>
                            <th>الرقم</th>
                            <th>الاسم الكامل</th>
                            <th>النمط</th>
                            <th>الدورة</th>
                            <th>التخصص</th>
                            <th>السداسي</th>
                            <th>المستخدم</th>
                            <th>مكان التكوين</th>
                            <th>تاريخ بداية التكوين</th>
                            <th>تاريخ نهاية التكوين</th>
                            <th>رقم الحساب</th>
                            <th>بداية المنحة</th>
                            <th>نهاية المنحة</th>
                            <th>إجراءات</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($trainees as $index => $tr): ?>
                        <?php
                            $modeDisplay    = $tr['mode_type'] ?? ($tr['category'] ?? 'تمهين');
                            $sessionDisplay = $tr['session_name'] ?? 'غير محدد';
                            $semDisplay     = 'س' . (int)($tr['semester_no'] ?? 1);
                            $empDisplay     = !empty($tr['institution_employer']) ? 'المؤسسة' : 'خارجي';
                            $hostDisplay    = (($tr['host_org_type'] ?? 'external') === 'institution') ? 'داخل المؤسسة' : 'مؤسسة أخرى';
                            $rowSearchBlob  = mb_strtolower(
                                (string)($tr['full_name'] ?? '') . ' ' .
                                (string)$modeDisplay . ' ' .
                                (string)$sessionDisplay . ' ' .
                                (string)($tr['specialty'] ?? '') . ' ' .
                                (string)$semDisplay . ' ' .
                                (string)$empDisplay . ' ' .
                                (string)$hostDisplay . ' ' .
                                (string)($tr['ccp_account'] ?? '') . ' ' .
                                (string)($tr['full_name_fr'] ?? '')
                            );
                        ?>
                        <tr class="reg-trainee-row" data-search="<?= htmlspecialchars($rowSearchBlob) ?>">
                            <td><?= $index + 1 ?></td>
                            <td><?= htmlspecialchars((string)($tr['full_name'] ?? '')) ?></td>
                            <td><?= htmlspecialchars((string)$modeDisplay) ?></td>
                            <td><?= htmlspecialchars((string)$sessionDisplay) ?></td>
                            <td><?= htmlspecialchars((string)($tr['specialty'] ?? '')) ?></td>
                            <td><?= htmlspecialchars($semDisplay) ?></td>
                            <td><?= htmlspecialchars($empDisplay) ?></td>
                            <td><?= htmlspecialchars($hostDisplay) ?></td>
                            <td><?= htmlspecialchars((string)($tr['training_start'] ?? '')) ?></td>
                            <td><?= htmlspecialchars((string)($tr['training_end'] ?? '')) ?></td>
                            <td><?= htmlspecialchars((string)($tr['ccp_account'] ?? '')) ?></td>
                            <td><?= htmlspecialchars((string)($tr['grant_start'] ?? '')) ?></td>
                            <td><?= htmlspecialchars((string)($tr['grant_end'] ?? '')) ?></td>
                            <td style="white-space:nowrap;">
                                <a href="import_trainees.php?edit_id=<?= (int)$tr['id'] ?>" class="btn btn-blue btn-sm">تعديل</a>
                                <form method="POST" action="import_trainees.php" style="display:inline;" onsubmit="return confirm('هل أنت متأكد من حذف هذا المستفيد؟')">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="delete_trainee" value="<?= (int)$tr['id'] ?>">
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
        function openAddTraineeDialog() {
            const dialog = document.getElementById('add-trainee-dialog');
            if (!dialog) return;
            if (typeof dialog.showModal === 'function') {
                dialog.showModal();
            } else {
                dialog.setAttribute('open', 'open');
            }
        }

        function closeAddTraineeDialog() {
            const dialog = document.getElementById('add-trainee-dialog');
            if (!dialog) return;
            if (typeof dialog.close === 'function') {
                dialog.close();
            } else {
                dialog.removeAttribute('open');
            }
        }

        function syncGrantDates(scope) {
            if (!scope) scope = document;
            const trainingStart = scope.querySelector('.training-start');
            const trainingEnd = scope.querySelector('.training-end');
            const grantStart = scope.querySelector('.grant-start');
            const grantEnd = scope.querySelector('.grant-end');

            if (trainingStart && grantStart) {
                grantStart.value = trainingStart.value;
            }
            if (trainingEnd && grantEnd) {
                grantEnd.value = trainingEnd.value;
            }
        }

        function filterRegisteredTrainees() {
            const input = document.getElementById('registeredSearchInput');
            const query = (input ? input.value : '').trim().toLowerCase();
            const rows = document.querySelectorAll('#registeredTraineesTable tbody tr.reg-trainee-row');
            let visible = 0;

            rows.forEach(row => {
                const blob = (row.getAttribute('data-search') || '').toLowerCase();
                const isMatch = (query === '' || blob.indexOf(query) !== -1);
                row.style.display = isMatch ? '' : 'none';
                if (isMatch) visible++;
            });

            const badge = document.getElementById('registeredSearchCount');
            if (badge) {
                badge.textContent = `الظاهر: ${visible} / ${rows.length}`;
            }
        }

        function clearRegisteredSearch() {
            const input = document.getElementById('registeredSearchInput');
            if (input) input.value = '';
            filterRegisteredTrainees();
        }

        document.addEventListener('DOMContentLoaded', () => {
            filterRegisteredTrainees();

            document.querySelectorAll('#add-trainee-dialog form, .card form').forEach(form => {
                const trainingStart = form.querySelector('.training-start');
                const trainingEnd = form.querySelector('.training-end');
                const modeTrigger = form.querySelector('.mode-grant-trigger');
                const employerTrigger = form.querySelector('.employer-grant-trigger');

                if (trainingStart) {
                    trainingStart.addEventListener('change', () => syncGrantDates(form));
                    trainingStart.addEventListener('input', () => syncGrantDates(form));
                }
                if (trainingEnd) {
                    trainingEnd.addEventListener('change', () => syncGrantDates(form));
                    trainingEnd.addEventListener('input', () => syncGrantDates(form));
                }
                if (modeTrigger) {
                    modeTrigger.addEventListener('change', () => syncGrantDates(form));
                }
                if (employerTrigger) {
                    employerTrigger.addEventListener('change', () => syncGrantDates(form));
                }
            });
        });
    </script>
</body>
</html>