<?php
/**
 * Generador mínimo de archivos .xlsx (OpenXML SpreadsheetML) sin dependencias
 * externas. Usa ZipArchive para empaquetar el libro.
 *
 * Uso:
 *   require_once __DIR__ . '/includes/xlsx.php';
 *   xlsx_download('reporte.xlsx', [
 *     [
 *       'name'   => 'Reporte',
 *       'cols'   => [24, 16, 16],   // ancho de columnas
 *       'freeze' => 1,               // filas congeladas
 *       'rows'   => [
 *         [ 'Texto simple', 12.5 ],
 *         [ ['v' => 'Título', 'b' => true, 'bg' => '2563EB', 'fg' => 'FFFFFF', 'span' => 3] ],
 *         [ ['v' => 'Media', 'fmt' => '0.0'], ['v' => 0.85, 'fmt' => '0%'] ],
 *       ],
 *     ],
 *   ]);
 *
 * Celda: escalar (string/número) o array con claves:
 *   v, b (negrita), fg (color texto), bg (color fondo), a (l|c|r),
 *   fmt (formato número), wrap (ajustar texto), span (combinar celdas).
 */

function xlsx_col_letter($n) {
    $s = '';
    while ($n > 0) {
        $n--;
        $s = chr(65 + ($n % 26)) . $s;
        $n = intdiv($n, 26);
    }
    return $s;
}

function xlsx_xml($s) {
    return htmlspecialchars((string)$s, ENT_QUOTES | ENT_XML1, 'UTF-8');
}

function xlsx_download($filename, array $sheets) {
    $numFmts = [];
    $nextNumFmt = 164;
    $fonts = [['b' => false, 'color' => '1F2937']];
    $fontKey = ['0|1F2937'];
    $fills = [['kind' => 'none'], ['kind' => 'gray125']];
    $fillKey = ['none', 'gray125'];
    $cellXfs = [['font' => 0, 'fill' => 0, 'numFmt' => 0, 'a' => '', 'wrap' => false]];
    $xfKey = ['0|0|0||0'];

    $style = function ($cell) use (&$numFmts, &$nextNumFmt, &$fonts, &$fontKey, &$fills, &$fillKey, &$cellXfs, &$xfKey) {
        $b = !empty($cell['b']);
        $fg = isset($cell['fg']) ? strtoupper(ltrim($cell['fg'], '#')) : '';
        $bg = isset($cell['bg']) ? strtoupper(ltrim($cell['bg'], '#')) : '';
        $a = isset($cell['a']) ? $cell['a'] : '';
        $fmt = isset($cell['fmt']) ? $cell['fmt'] : '';
        $wrap = !empty($cell['wrap']);

        $fkey = ($b ? '1' : '0') . '|' . ($fg ?: '1F2937');
        $fi = array_search($fkey, $fontKey, true);
        if ($fi === false) {
            $fonts[] = ['b' => $b, 'color' => $fg ?: '1F2937'];
            $fi = count($fonts) - 1;
            $fontKey[] = $fkey;
        }
        $fl = 0;
        if ($bg) {
            $fl = array_search($bg, $fillKey, true);
            if ($fl === false) {
                $fills[] = ['kind' => 'solid', 'color' => $bg];
                $fl = count($fills) - 1;
                $fillKey[] = $bg;
            }
        }
        $nf = 0;
        if ($fmt !== '') {
            if (isset($numFmts[$fmt])) {
                $nf = $numFmts[$fmt];
            } else {
                $nf = $nextNumFmt++;
                $numFmts[$fmt] = $nf;
            }
        }
        $xkey = $fi . '|' . $fl . '|' . $nf . '|' . $a . '|' . ($wrap ? '1' : '0');
        $xi = array_search($xkey, $xfKey, true);
        if ($xi === false) {
            $cellXfs[] = ['font' => $fi, 'fill' => $fl, 'numFmt' => $nf, 'a' => $a, 'wrap' => $wrap];
            $xi = count($cellXfs) - 1;
            $xfKey[] = $xkey;
        }
        return $xi;
    };

    $sheetXmls = [];
    foreach ($sheets as $sheet) {
        $rowsXml = '';
        $merges = [];
        $r = 0;
        foreach (($sheet['rows'] ?? []) as $row) {
            $r++;
            $cellsXml = '';
            $c = 0;
            $len = count($row);
            foreach ($row as $cell) {
                $c++;
                $ref = xlsx_col_letter($c) . $r;
                $span = 0;
                if (is_array($cell) && array_key_exists('v', $cell)) {
                    $val = $cell['v'];
                    $s = $style($cell);
                    $span = (int)($cell['span'] ?? 0);
                } else {
                    $val = $cell;
                    $s = 0;
                }
                if ($span > 1) {
                    $merges[] = $ref . ':' . xlsx_col_letter($c + $span - 1) . $r;
                    $c += $span - 1;
                }
                if ($val === null || $val === '') {
                    $cellsXml .= '<c r="' . $ref . '" s="' . $s . '"/>';
                } elseif (is_int($val) || is_float($val) || (is_string($val) && is_numeric($val))) {
                    $cellsXml .= '<c r="' . $ref . '" s="' . $s . '"><v>' . xlsx_xml($val) . '</v></c>';
                } else {
                    $cellsXml .= '<c r="' . $ref . '" s="' . $s . '" t="inlineStr"><is><t xml:space="preserve">' . xlsx_xml($val) . '</t></is></c>';
                }
            }
            $rowsXml .= '<row r="' . $r . '">' . $cellsXml . '</row>';
        }

        $colsXml = '';
        foreach (($sheet['cols'] ?? []) as $i => $w) {
            $colsXml .= '<col min="' . ($i + 1) . '" max="' . ($i + 1) . '" width="' . (float)$w . '" customWidth="1"/>';
        }
        if ($colsXml !== '') $colsXml = '<cols>' . $colsXml . '</cols>';

        $freeze = (int)($sheet['freeze'] ?? 0);
        $viewXml = '<sheetViews><sheetView workbookViewId="0">';
        if ($freeze > 0) {
            $viewXml .= '<pane ySplit="' . $freeze . '" topLeftCell="A' . ($freeze + 1) . '" activePane="bottomLeft" state="frozen"/>';
        }
        $viewXml .= '</sheetView></sheetViews>';

        $mergeXml = '';
        if ($merges) {
            $mergeXml = '<mergeCells count="' . count($merges) . '">';
            foreach ($merges as $m) $mergeXml .= '<mergeCell ref="' . $m . '"/>';
            $mergeXml .= '</mergeCells>';
        }

        $sheetXmls[] = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . $viewXml . $colsXml . '<sheetData>' . $rowsXml . '</sheetData>' . $mergeXml
            . '</worksheet>';
    }

    $numFmtXml = '';
    foreach ($numFmts as $code => $id) {
        $numFmtXml .= '<numFmt numFmtId="' . $id . '" formatCode="' . xlsx_xml($code) . '"/>';
    }
    $fontsXml = '';
    foreach ($fonts as $f) {
        $fontsXml .= '<font><sz val="11"/><color rgb="FF' . str_pad($f['color'], 6, '0', STR_PAD_LEFT) . '"/>' . ($f['b'] ? '<b/>' : '') . '<name val="Calibri"/></font>';
    }
    $fillsXml = '';
    foreach ($fills as $f) {
        if ($f['kind'] === 'solid') {
            $fillsXml .= '<fill><patternFill patternType="solid"><fgColor rgb="FF' . str_pad($f['color'], 6, '0', STR_PAD_LEFT) . '"/><bgColor indexed="64"/></patternFill></fill>';
        } else {
            $fillsXml .= '<fill><patternFill patternType="' . $f['kind'] . '"/></fill>';
        }
    }
    $xfsXml = '';
    foreach ($cellXfs as $xf) {
        $attrs = 'numFmtId="' . $xf['numFmt'] . '" fontId="' . $xf['font'] . '" fillId="' . $xf['fill'] . '" borderId="0" xfId="0"'
            . ($xf['numFmt'] ? ' applyNumberFormat="1"' : '')
            . ($xf['font'] ? ' applyFont="1"' : '')
            . ($xf['fill'] ? ' applyFill="1"' : '');
        $inner = '';
        if ($xf['a'] || $xf['wrap']) {
            $attrs .= ' applyAlignment="1"';
            $inner = '<alignment'
                . ($xf['a'] ? ' horizontal="' . $xf['a'] . '"' : '')
                . ($xf['wrap'] ? ' wrapText="1"' : '')
                . '/>';
        }
        $xfsXml .= '<xf ' . $attrs . ($inner ? '>' . $inner . '</xf>' : '/>');
    }
    $stylesXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        . ($numFmtXml ? '<numFmts count="' . count($numFmts) . '">' . $numFmtXml . '</numFmts>' : '')
        . '<fonts count="' . count($fonts) . '">' . $fontsXml . '</fonts>'
        . '<fills count="' . count($fills) . '">' . $fillsXml . '</fills>'
        . '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
        . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
        . '<cellXfs count="' . count($cellXfs) . '">' . $xfsXml . '</cellXfs>'
        . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
        . '</styleSheet>';

    $sheetCount = count($sheetXmls);
    $sheetsXml = '';
    $relsXml = '';
    $ctXml = '';
    for ($i = 0; $i < $sheetCount; $i++) {
        $safeName = preg_replace('/[\\\\\/\?\*\[\]:]/', ' ', (string)($sheets[$i]['name'] ?? ('Hoja' . ($i + 1))));
        $safeName = mb_substr($safeName, 0, 31);
        $sheetsXml .= '<sheet name="' . xlsx_xml($safeName) . '" sheetId="' . ($i + 1) . '" r:id="rId' . ($i + 1) . '"/>';
        $relsXml .= '<Relationship Id="rId' . ($i + 1) . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' . ($i + 1) . '.xml"/>';
        $ctXml .= '<Override PartName="/xl/worksheets/sheet' . ($i + 1) . '.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
    }
    $relsXml .= '<Relationship Id="rId' . ($sheetCount + 1) . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>';

    $workbookXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
        . '<sheets>' . $sheetsXml . '</sheets></workbook>';

    $workbookRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' . $relsXml . '</Relationships>';

    $rootRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
        . '</Relationships>';

    $contentTypes = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
        . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
        . '<Default Extension="xml" ContentType="application/xml"/>'
        . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
        . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
        . $ctXml
        . '</Types>';

    $tmp = tempnam(sys_get_temp_dir(), 'xlsx');
    $zip = new ZipArchive();
    if ($zip->open($tmp, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        http_response_code(500);
        exit('No se pudo generar el archivo.');
    }
    $zip->addFromString('[Content_Types].xml', $contentTypes);
    $zip->addFromString('_rels/.rels', $rootRels);
    $zip->addFromString('xl/workbook.xml', $workbookXml);
    $zip->addFromString('xl/_rels/workbook.xml.rels', $workbookRels);
    $zip->addFromString('xl/styles.xml', $stylesXml);
    for ($i = 0; $i < $sheetCount; $i++) {
        $zip->addFromString('xl/worksheets/sheet' . ($i + 1) . '.xml', $sheetXmls[$i]);
    }
    $zip->close();

    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Content-Length: ' . filesize($tmp));
    header('Cache-Control: no-store');
    readfile($tmp);
    @unlink($tmp);
    exit;
}
