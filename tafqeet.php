<?php
function tafqeet_dzd($amount) {
    $amount = round((float)$amount, 2);
    $dinars = floor($amount);
    $centimes = round(($amount - $dinars) * 100);

    $ones = ["", "واحد", "اثنان", "ثلاثة", "أربعة", "خمسة", "ستة", "سبعة", "ثمانية", "تسعة"];
    $tens = ["", "عشرة", "عشرون", "ثلاثون", "أربعون", "خمسون", "ستون", "سبعون", "ثمانون", "تسعون"];
    $hundreds = ["", "مائة", "مائتان", "ثلاثمائة", "أربعمائة", "خمسمائة", "ستمائة", "سبعمائة", "ثمانمائة", "تسعمائة"];

    if ($dinars == 0) {
        $text = "صفر دينار جزائري";
    } else {
        $parts = [];
        $millions = floor($dinars / 1000000);
        $rem = $dinars % 1000000;
        $thousands = floor($rem / 1000);
        $rest = $rem % 1000;

        if ($millions > 0) {
            $parts[] = ($millions == 1) ? "مليون" : (($millions == 2) ? "مليونان" : $millions . " ملايين");
        }
        if ($thousands > 0) {
            if ($thousands == 1) $parts[] = "ألف";
            elseif ($thousands == 2) $parts[] = "ألفان";
            elseif ($thousands >= 3 && $thousands <= 10) $parts[] = $ones[$thousands] . " آلاف";
            else $parts[] = $thousands . " ألف";
        }
        if ($rest > 0) {
            $h = floor($rest / 100);
            $t_rem = $rest % 100;
            $sub = [];
            if ($h > 0) $sub[] = $hundreds[$h];
            if ($t_rem > 0) {
                if ($t_rem < 10) $sub[] = $ones[$t_rem];
                elseif ($t_rem < 20) {
                    $teens = ["عشرة", "أحد عشر", "اثنا عشر", "ثلاثة عشر", "أربعة عشر", "خمسة عشر", "ستة عشر", "سبعة عشر", "ثمانية عشر", "تسعة عشر"];
                    $sub[] = $teens[$t_rem - 10];
                } else {
                    $o = $t_rem % 10;
                    $t = floor($t_rem / 10);
                    $sub[] = ($o > 0 ? $ones[$o] . " و" : "") . $tens[$t];
                }
            }
            $parts[] = implode(" و", $sub);
        }
        $text = implode(" و", $parts) . " دينار جزائري";
    }

    if ($centimes > 0) {
        $text .= " و" . str_pad($centimes, 2, "0", STR_PAD_LEFT) . " سنتيماً";
    }
    return $text;
}

/**
 * حساب المبلغ الإجمالي لسطر المستفيد حسب نوع القائمة والسداسي (1-5) وصفة المستخدم
 */
function calculate_beneficiary_row(
    string $listType,
    array $trainee,
    int $monthsCount,
    float $smigAmount = 18000.00,
    float $monthlyAmount = 3000.00,
    float $equipmentMonthly = 500.00,
    float $halfPensionRate = 54.00,
    string $employerScopeMode = 'institution_only'
): array {
    $modeStr = trim((string)($trainee['mode_type'] ?? ($trainee['category'] ?? '')));
    $isApprenti = (mb_strpos($modeStr, 'تمهين') !== false || mb_strtolower($modeStr) === 'apprenti');
    $isResident = (mb_strpos($modeStr, 'إقامي') !== false || mb_strpos($modeStr, 'اقامي') !== false || mb_strtolower($modeStr) === 'resident');

    $semNo = (int)($trainee['semester_no'] ?? 1);
    if ($semNo < 1) $semNo = 1;
    if ($semNo > 5) $semNo = 5;

    $isInstEmployer = !empty($trainee['institution_employer']);

    $semesterRates = [
        1 => 15.0,
        2 => 30.0,
        3 => 50.0,
        4 => 60.0,
        5 => 80.0,
    ];

    $months = max(1, $monthsCount);
    $rate = 0.00;
    $effMonthly = 0.00;
    $effEquip = 0.00;
    $total = 0.00;
    $note = '';

    if ($listType === 'cnas_list') {
        $rate = $isApprenti ? 2.00 : 1.00;
        $effMonthly = round(($smigAmount * $rate) / 100, 2);
        $total = round($effMonthly * $months, 2);
    } elseif ($listType === 'apprenti_pre_wage_list') {
        $rate = $semesterRates[$semNo] ?? 15.0;
        if ($semNo === 1) {
            $months = min($months, 6);
            $effMonthly = ($monthlyAmount > 0) ? round($monthlyAmount, 2) : 3000.00;
            $total = round($effMonthly * $months, 2);
            if ($monthsCount > 6) {
                $note = 'السداسي الأول محدد بـ 6 أشهر كحد أقصى';
            }
        } else {
            if ($isInstEmployer || $employerScopeMode === 'all_selected') {
                $effMonthly = round(($smigAmount * $rate) / 100, 2);
                $total = round($effMonthly * $months, 2);
            } else {
                $effMonthly = 0.00;
                $total = 0.00;
                $note = 'مستخدم خارجي (السداسي ' . $semNo . ')';
            }
        }
    } elseif ($listType === 'stagiaire_grant_list') {
        $effMonthly = ($monthlyAmount > 0) ? round($monthlyAmount, 2) : 500.00;
        $effEquip = ($equipmentMonthly > 0) ? round($equipmentMonthly, 2) : 500.00;
        $total = round(($effMonthly + $effEquip) * $months, 2);
    } elseif ($listType === 'half_pension_list') {
        if ($isResident) {
            $effMonthly = ($halfPensionRate > 0) ? round($halfPensionRate, 2) : 54.00;
            $total = round($effMonthly * $months, 2);
        } else {
            $effMonthly = 0.00;
            $total = 0.00;
            $note = 'غير معني (نصف الكفالة للإقامي فقط)';
        }
    }

    return [
        'rate' => $rate,
        'months_count' => $months,
        'monthly_amount' => round($effMonthly, 2),
        'equipment_monthly' => round($effEquip, 2),
        'row_total' => round($total, 2),
        'note' => $note,
    ];
}

/**
 * حساب المدة بالأشهر بين تاريخ البداية وتاريخ النهاية
 */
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

/**
 * تحويل رقم عمود (1 => A, 2 => B, 27 => AA ...) إلى حرف عمود Excel
 */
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

/**
 * تصدير مصفوفة بيانات إلى ملف .xlsx حقيقي عبر ZipArchive (RTL)
 */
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