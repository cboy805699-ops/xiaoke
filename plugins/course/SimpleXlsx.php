<?php
/**
 * 极简 xlsx 生成器
 *
 * 不依赖 ZipArchive / PhpSpreadsheet：用 STORE（不压缩）方式手写 ZIP，
 * 只要 PHP 有 crc32 就能跑。适合导出几千行以内的报表。
 *
 * 用法：
 *   $bin = SimpleXlsx::build('工作表名', ['列1','列2'], [[值1, 值2], ...], [列宽...]);
 *   SimpleXlsx::output($bin, '导出.xlsx');
 */
class SimpleXlsx
{
    /**
     * @param string $sheetName 工作表名（会剔除 Excel 不允许的字符）
     * @param array  $headers   表头，空数组则不要表头行
     * @param array  $rows      数据行（二维数组）
     * @param array  $widths    每列宽度（字符数），可省略
     * @param array  $opts      可选：
     *                          'grid'     => true    给整张表加细边框（表头灰底加粗）
     *                          'merges'   => ['C1:N1'] 合并单元格
     *                          'textCols' => [3,4,5]  强制按文本写（如日期 10.10，避免被当成 10.1）
     */
    public static function build(string $sheetName, array $headers, array $rows, array $widths = [], array $opts = []): string
    {
        $sheetName = self::safeSheetName($sheetName);
        $grid      = !empty($opts['grid']);
        $merges    = array_values(array_filter((array)($opts['merges'] ?? [])));
        $textCols  = array_map('intval', (array)($opts['textCols'] ?? []));

        // 表头行占第 1 行，数据从第 2 行开始
        $all = [];
        if ($headers) {
            $all[] = $headers;
        }
        foreach ($rows as $r) {
            $all[] = array_values($r);
        }

        $sheetXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . self::colsXml($widths)
            . '<sheetData>';

        $rowNo = 0;
        foreach ($all as $row) {
            $rowNo++;
            $isHeader = ($headers && $rowNo === 1);
            $sheetXml .= '<row r="' . $rowNo . '">';
            $colNo = 0;
            foreach ($row as $val) {
                $colNo++;
                $ref = self::colName($colNo) . $rowNo;
                $sheetXml .= self::cellXml($ref, $val, $isHeader, $grid, in_array($colNo, $textCols, true));
            }
            $sheetXml .= '</row>';
        }
        $sheetXml .= '</sheetData>';

        if ($merges) {
            $sheetXml .= '<mergeCells count="' . count($merges) . '">';
            foreach ($merges as $range) {
                $sheetXml .= '<mergeCell ref="' . self::esc((string)$range) . '"/>';
            }
            $sheetXml .= '</mergeCells>';
        }

        $sheetXml .= '</worksheet>';

        $files = [
            '[Content_Types].xml' =>
                '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
                . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
                . '<Default Extension="xml" ContentType="application/xml"/>'
                . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
                . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
                . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
                . '</Types>',

            '_rels/.rels' =>
                '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
                . '</Relationships>',

            'xl/workbook.xml' =>
                '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"'
                . ' xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
                . '<sheets><sheet name="' . self::esc($sheetName) . '" sheetId="1" r:id="rId1"/></sheets>'
                . '</workbook>',

            'xl/_rels/workbook.xml.rels' =>
                '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
                . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
                . '</Relationships>',

            'xl/styles.xml' =>
                '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
                . '<fonts count="2">'
                . '<font><sz val="11"/><name val="宋体"/></font>'
                . '<font><b/><sz val="11"/><name val="宋体"/></font>'
                . '</fonts>'
                . '<fills count="3">'
                . '<fill><patternFill patternType="none"/></fill>'
                . '<fill><patternFill patternType="gray125"/></fill>'
                . '<fill><patternFill patternType="solid"><fgColor rgb="FFF1F5F9"/><bgColor indexed="64"/></patternFill></fill>'
                . '</fills>'
                . '<borders count="2">'
                . '<border><left/><right/><top/><bottom/><diagonal/></border>'
                . '<border>'
                . '<left style="thin"><color rgb="FFBFBFBF"/></left>'
                . '<right style="thin"><color rgb="FFBFBFBF"/></right>'
                . '<top style="thin"><color rgb="FFBFBFBF"/></top>'
                . '<bottom style="thin"><color rgb="FFBFBFBF"/></bottom>'
                . '<diagonal/></border>'
                . '</borders>'
                . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
                . '<cellXfs count="4">'
                . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
                . '<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
                . '<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1" applyAlignment="1">'
                . '<alignment vertical="center"/></xf>'
                . '<xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1">'
                . '<alignment horizontal="center" vertical="center"/></xf>'
                . '</cellXfs>'
                . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
                . '</styleSheet>',

            'xl/worksheets/sheet1.xml' => $sheetXml,
        ];

        return self::zip($files);
    }

    /** 直接输出下载（会自动 exit） */
    public static function output(string $binary, string $filename): void
    {
        $ascii = preg_replace('/[^A-Za-z0-9._-]+/', '_', $filename);
        // 中文名经上面替换后只剩一串下划线，老浏览器会存成「__20261110.xlsx」，
        // 这种情况直接用英文名 + 时间戳兜底
        $hasCjk = (bool)preg_match('/[\x{4e00}-\x{9fa5}]/u', $filename);
        if ($hasCjk || $ascii === '' || $ascii === '.xlsx' || strlen(preg_replace('/[^A-Za-z]/', '', $ascii)) < 2) {
            $ascii = 'export_' . date('Ymd_His') . '.xlsx';
        }

        while (ob_get_level() > 0) {
            ob_end_clean();
        }

        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="' . $ascii . '"; filename*=UTF-8\'\'' . rawurlencode($filename));
        header('Content-Length: ' . strlen($binary));
        header('Cache-Control: no-store');
        echo $binary;
        exit;
    }

    // ---------- 内部 ----------

    private static function cellXml(string $ref, $val, bool $header, bool $grid = false, bool $forceText = false): string
    {
        // 样式：0 默认 / 1 表头加粗 / 2 细边框 / 3 表头（灰底加粗 + 细边框）
        $style = '';
        if ($grid) {
            $style = $header ? ' s="3"' : ' s="2"';
        } elseif ($header) {
            $style = ' s="1"';
        }

        if ($val === null || $val === '') {
            return '<c r="' . $ref . '"' . $style . '/>';
        }

        // 纯数字写成数值单元格，Excel 里可直接求和排序；
        // 文本列（如 10.10 这类日期）必须按文本写，否则会被吃掉末尾的 0
        if (!$forceText && (is_int($val) || is_float($val) || (is_string($val) && preg_match('/^-?\d+(\.\d+)?$/', $val)))) {
            $num = (float)$val;
            $out = rtrim(rtrim(number_format($num, 6, '.', ''), '0'), '.');
            if ($out === '' || $out === '-') {
                $out = '0';
            }
            return '<c r="' . $ref . '"' . $style . '><v>' . $out . '</v></c>';
        }

        return '<c r="' . $ref . '"' . $style . ' t="inlineStr"><is><t xml:space="preserve">'
            . self::esc((string)$val) . '</t></is></c>';
    }

    private static function colsXml(array $widths): string
    {
        if (!$widths) {
            return '';
        }
        $out = '<cols>';
        foreach (array_values($widths) as $i => $w) {
            $out .= '<col min="' . ($i + 1) . '" max="' . ($i + 1) . '" width="'
                . (float)$w . '" customWidth="1"/>';
        }
        return $out . '</cols>';
    }

    /** 列号转 Excel 列名：1 → A，27 → AA */
    public static function colName(int $n): string
    {
        $s = '';
        while ($n > 0) {
            $m = ($n - 1) % 26;
            $s = chr(65 + $m) . $s;
            $n = intdiv($n - 1, 26);
        }
        return $s;
    }

    private static function safeSheetName(string $name): string
    {
        $name = preg_replace('/[\\\\\\/\\?\\*\\[\\]:]+/u', '', $name);
        $name = trim((string)$name);
        if ($name === '') {
            $name = 'Sheet1';
        }
        return mb_substr($name, 0, 31, 'UTF-8');
    }

    private static function esc(string $s): string
    {
        return htmlspecialchars($s, ENT_QUOTES | ENT_XML1, 'UTF-8');
    }

    /** 用 STORE 方式打包 ZIP（不压缩，无需 zip 扩展） */
    private static function zip(array $files): string
    {
        $local = '';
        $central = '';
        $offset = 0;

        foreach ($files as $name => $data) {
            $crc = crc32($data);
            $len = strlen($data);
            $nameLen = strlen($name);

            $header = "PK\x03\x04"
                . pack('v', 20)          // version needed
                . pack('v', 0)           // flags
                . pack('v', 0)           // method: store
                . pack('v', 0)           // mod time
                . pack('v', 0)           // mod date
                . pack('V', $crc)
                . pack('V', $len)
                . pack('V', $len)
                . pack('v', $nameLen)
                . pack('v', 0)
                . $name;

            $local .= $header . $data;

            $central .= "PK\x01\x02"
                . pack('v', 20)          // version made by
                . pack('v', 20)          // version needed
                . pack('v', 0)
                . pack('v', 0)
                . pack('v', 0)
                . pack('v', 0)
                . pack('V', $crc)
                . pack('V', $len)
                . pack('V', $len)
                . pack('v', $nameLen)
                . pack('v', 0)
                . pack('v', 0)
                . pack('v', 0)
                . pack('v', 0)
                . pack('V', 0)
                . pack('V', $offset)
                . $name;

            $offset += strlen($header) + $len;
        }

        $count = count($files);
        $eocd = "PK\x05\x06"
            . pack('v', 0)
            . pack('v', 0)
            . pack('v', $count)
            . pack('v', $count)
            . pack('V', strlen($central))
            . pack('V', $offset)
            . pack('v', 0);

        return $local . $central . $eocd;
    }
}
