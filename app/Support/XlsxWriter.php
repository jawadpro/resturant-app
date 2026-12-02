<?php

namespace App\Support;

use RuntimeException;
use ZipArchive;

/**
 * Writes a report as a formatted Excel file (.xlsx) without extra libraries.
 * Input is the same row list as the CSV: a title block (rows 0–7), the table (header row first), then notes.
 */
class XlsxWriter
{
    // Cell styles (indexes into cellXfs below).
    private const TITLE = 1, SUBTITLE = 2, LABEL = 3, VALUE = 4, HEAD = 5, TEXT = 6, NUM = 7, DATE = 8, SECTION = 9,
        TOT_TEXT = 10, TOT_NUM = 11, NOTE = 12, HEAD_NUM = 13, PCT = 14, RUN_TEXT = 15, RUN_NUM = 16, NOTE_LABEL = 17;

    private const TOTALS = ['TOTAL', 'Total income', 'Total expenditure', 'Profit'];
    private const SECTIONS = ['INCOME', 'EXPENDITURE'];

    /** @param array<int, array<int, string|null>> $rows */
    public static function build(array $rows, int $headRow, string $sheetName): string
    {
        if (! class_exists(ZipArchive::class)) throw new RuntimeException('This server can’t make Excel files (the PHP zip extension is missing).');
        $last = count($rows) - 1;
        $notesFrom = $last; while ($notesFrom > $headRow && ($rows[$notesFrom][0] ?? '') !== 'Notes') $notesFrom--;
        if ($notesFrom <= $headRow) $notesFrom = $last + 1;
        $headCols = count($rows[$headRow] ?? [1]);

        $widths = []; $xmlRows = '';
        foreach ($rows as $r => $row) {
            $cells = ''; $label = (string) ($row[0] ?? '');
            $kind = $r === 0 ? 'title' : ($r === 1 ? 'subtitle' : ($r < $headRow ? 'meta' : ($r === $headRow ? 'head' : ($r >= $notesFrom ? 'note' : 'data'))));
            $isTot = $kind === 'data' && in_array($label, self::TOTALS, true);
            $isRun = $kind === 'data' && $label === 'Running profit';
            $isSec = $kind === 'data' && in_array($label, self::SECTIONS, true);
            $isPct = $kind === 'data' && $label === 'Margin %';
            // Total and section rows are shaded across the whole table width.
            $span = ($isTot || $isRun || $isSec) ? max($headCols, count($row)) : count($row);
            for ($c = 0; $c < $span; $c++) {
                $v = $row[$c] ?? '';
                $ref = self::col($c).($r + 1);
                [$style, $type] = match ($kind) {
                    'title' => [self::TITLE, 's'], 'subtitle' => [self::SUBTITLE, 's'],
                    'meta' => [$c === 0 ? self::LABEL : self::VALUE, 's'],
                    'head' => [$c === 0 || ! self::numericColumn($rows, $headRow, $notesFrom, $c) ? self::HEAD : self::HEAD_NUM, 's'],
                    'note' => [$c === 0 ? self::NOTE_LABEL : self::NOTE, 's'],
                    default => self::dataStyle($v, $c, $isTot, $isRun, $isSec, $isPct),
                };
                if ($v === '' || $v === null) { $cells .= "<c r=\"$ref\" s=\"$style\"/>"; continue; }
                if ($type === 'n') $cells .= "<c r=\"$ref\" s=\"$style\"><v>".(float) $v.'</v></c>';
                elseif ($type === 'd') $cells .= "<c r=\"$ref\" s=\"$style\"><v>".self::serial((string) $v).'</v></c>';
                else $cells .= "<c r=\"$ref\" s=\"$style\" t=\"inlineStr\"><is><t xml:space=\"preserve\">".self::esc((string) $v).'</t></is></c>';
                // Column widths come from the table only; the title and notes may run across.
                if ($kind === 'head' || $kind === 'data' || ($kind === 'meta' && $c === 0)) {
                    $len = $type === 'n' ? strlen(number_format((float) $v, 2)) + 1 : ($type === 'd' ? 16 : mb_strwidth((string) $v));
                    $widths[$c] = max($widths[$c] ?? 8, min(48, $len + 4));
                }
            }
            $ht = $kind === 'title' ? ' ht="26" customHeight="1"' : ($kind === 'head' ? ' ht="30" customHeight="1"' : '');
            $xmlRows .= '<row r="'.($r + 1).'"'.$ht.'>'.$cells.'</row>';
        }
        $cols = '';
        foreach ($widths as $c => $w) $cols .= '<col min="'.($c + 1).'" max="'.($c + 1).'" width="'.$w.'" customWidth="1"/>';
        $freeze = 'B'.($headRow + 2);
        $sheet = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<sheetPr><pageSetUpPr fitToPage="1"/></sheetPr>'
            .'<sheetViews><sheetView workbookViewId="0" showGridLines="0"><pane xSplit="1" ySplit="'.($headRow + 1).'" topLeftCell="'.$freeze.'" activePane="bottomRight" state="frozen"/></sheetView></sheetViews>'
            .'<sheetFormatPr defaultRowHeight="18"/>'
            .($cols ? "<cols>$cols</cols>" : '')
            ."<sheetData>$xmlRows</sheetData>"
            .'<pageMargins left="0.4" right="0.4" top="0.5" bottom="0.5" header="0.3" footer="0.3"/>'
            .'<pageSetup paperSize="9" orientation="landscape" fitToWidth="1" fitToHeight="0"/>'
            .'<headerFooter><oddFooter>&amp;L&amp;8&amp;F&amp;R&amp;8Page &amp;P of &amp;N</oddFooter></headerFooter>'
            .'</worksheet>';

        $tmp = tempnam(sys_get_temp_dir(), 'xlsx');
        $z = new ZipArchive();
        if ($z->open($tmp, ZipArchive::OVERWRITE) !== true) throw new RuntimeException('Could not create the Excel file.');
        $z->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>');
        $z->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
        $z->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="'.self::esc(mb_substr(preg_replace('/[\\\\\/?*\[\]:]/', '', $sheetName), 0, 31)).'" sheetId="1" r:id="rId1"/></sheets><definedNames><definedName name="_xlnm.Print_Titles" localSheetId="0">\'' .self::esc(mb_substr(preg_replace('/[\\\\\/?*\[\]:]/', '', $sheetName), 0, 31)).'\'!$'.($headRow + 1).':$'.($headRow + 1).'</definedName></definedNames></workbook>');
        $z->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>');
        $z->addFromString('xl/styles.xml', self::styles());
        $z->addFromString('xl/worksheets/sheet1.xml', $sheet);
        $z->close();
        $data = file_get_contents($tmp); @unlink($tmp);
        return $data;
    }

    private static function dataStyle($v, int $c, bool $tot, bool $run, bool $sec, bool $pct): array
    {
        $v = (string) $v;
        if ($sec) return [self::SECTION, 's'];
        $num = $c > 0 && preg_match('/^-?\d+(\.\d+)?$/', $v);
        if ($pct && $num) return [self::PCT, 'n'];
        if ($tot) return [$num ? self::TOT_NUM : self::TOT_TEXT, $num ? 'n' : 's'];
        if ($run) return [$num ? self::RUN_NUM : self::RUN_TEXT, $num ? 'n' : 's'];
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) return [self::DATE, 'd'];
        return $num ? [self::NUM, 'n'] : [self::TEXT, 's'];
    }

    /** A column is right-aligned in the header when its values are numbers. */
    private static function numericColumn(array $rows, int $head, int $notes, int $c): bool
    {
        for ($r = $head + 1; $r < $notes; $r++) {
            $v = (string) ($rows[$r][$c] ?? '');
            if ($v !== '') return (bool) preg_match('/^-?\d+(\.\d+)?$/', $v);
        }
        return false;
    }

    private static function serial(string $ymd): int
    {
        return (int) ((strtotime($ymd.' 00:00:00 UTC') - strtotime('1899-12-30 00:00:00 UTC')) / 86400);
    }

    private static function col(int $i): string
    {
        $s = ''; $i++;
        while ($i > 0) { $m = ($i - 1) % 26; $s = chr(65 + $m).$s; $i = intdiv($i - 1, 26); }
        return $s;
    }

    private static function esc(string $s): string
    {
        return htmlspecialchars(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $s), ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    private static function styles(): string
    {
        $green = 'FF1D4A35'; $soft = 'FFE8F6D4'; $grey = 'FF6A7971';
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        .'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        .'<numFmts count="3"><numFmt numFmtId="164" formatCode="#,##0.00;[Red]\-#,##0.00;\-"/><numFmt numFmtId="165" formatCode="ddd d mmm yyyy"/><numFmt numFmtId="166" formatCode="0.0&quot;%&quot;"/></numFmts>'
        .'<fonts count="9">'
            .'<font><sz val="10"/><color rgb="FF16241D"/><name val="Calibri"/><family val="2"/></font>'
            ."<font><b/><sz val=\"16\"/><color rgb=\"$green\"/><name val=\"Calibri\"/><family val=\"2\"/></font>"
            ."<font><b/><sz val=\"12\"/><color rgb=\"FF16241D\"/><name val=\"Calibri\"/><family val=\"2\"/></font>"
            ."<font><sz val=\"10\"/><color rgb=\"$grey\"/><name val=\"Calibri\"/><family val=\"2\"/></font>"
            .'<font><b/><sz val="10"/><color rgb="FFFFFFFF"/><name val="Calibri"/><family val="2"/></font>'
            .'<font><b/><sz val="10"/><color rgb="FF16241D"/><name val="Calibri"/><family val="2"/></font>'
            ."<font><i/><sz val=\"9\"/><color rgb=\"$grey\"/><name val=\"Calibri\"/><family val=\"2\"/></font>"
            ."<font><b/><sz val=\"10\"/><color rgb=\"$green\"/><name val=\"Calibri\"/><family val=\"2\"/></font>"
            ."<font><b/><sz val=\"9\"/><color rgb=\"$grey\"/><name val=\"Calibri\"/><family val=\"2\"/></font>"
        .'</fonts>'
        .'<fills count="5"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill>'
            ."<fill><patternFill patternType=\"solid\"><fgColor rgb=\"$green\"/><bgColor indexed=\"64\"/></patternFill></fill>"
            ."<fill><patternFill patternType=\"solid\"><fgColor rgb=\"$soft\"/><bgColor indexed=\"64\"/></patternFill></fill>"
            .'<fill><patternFill patternType="solid"><fgColor rgb="FFF1F4EE"/><bgColor indexed="64"/></patternFill></fill></fills>'
        .'<borders count="3"><border><left/><right/><top/><bottom/><diagonal/></border>'
            .'<border><left/><right/><top style="thin"><color rgb="FF9BB79A"/></top><bottom style="thin"><color rgb="FF9BB79A"/></bottom><diagonal/></border>'
            .'<border><left/><right/><top/><bottom style="hair"><color rgb="FFE2E8DF"/></bottom><diagonal/></border></borders>'
        .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
        .'<cellXfs count="18">'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'                                                         // 0 default
            .'<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"><alignment vertical="center"/></xf>'          // 1 title
            .'<xf numFmtId="0" fontId="2" fillId="0" borderId="0" xfId="0" applyFont="1"/>'                                            // 2 subtitle
            .'<xf numFmtId="0" fontId="3" fillId="0" borderId="0" xfId="0" applyFont="1"/>'                                            // 3 meta label
            .'<xf numFmtId="0" fontId="5" fillId="0" borderId="0" xfId="0" applyFont="1"/>'                                            // 4 meta value
            .'<xf numFmtId="0" fontId="4" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1" applyAlignment="1"><alignment vertical="center" wrapText="1" indent="1"/></xf>' // 5 header
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="2" xfId="0" applyBorder="1" applyAlignment="1"><alignment indent="1"/></xf>'                                          // 6 text
            .'<xf numFmtId="164" fontId="0" fillId="0" borderId="2" xfId="0" applyNumberFormat="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" indent="1"/></xf>'                  // 7 number
            .'<xf numFmtId="165" fontId="0" fillId="0" borderId="2" xfId="0" applyNumberFormat="1" applyBorder="1" applyAlignment="1"><alignment horizontal="left" indent="1"/></xf>' // 8 date
            .'<xf numFmtId="0" fontId="7" fillId="4" borderId="0" xfId="0" applyFont="1" applyFill="1" applyAlignment="1"><alignment indent="1"/></xf>'                               // 9 section
            .'<xf numFmtId="0" fontId="5" fillId="3" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment indent="1"/></xf>'              // 10 total text
            .'<xf numFmtId="164" fontId="5" fillId="3" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" indent="1"/></xf>' // 11 total number
            .'<xf numFmtId="0" fontId="6" fillId="0" borderId="0" xfId="0" applyFont="1" applyAlignment="1"><alignment wrapText="0"/></xf>' // 12 note
            .'<xf numFmtId="0" fontId="4" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1" applyAlignment="1"><alignment horizontal="right" vertical="center" wrapText="1" indent="1"/></xf>' // 13 header number
            .'<xf numFmtId="166" fontId="3" fillId="0" borderId="2" xfId="0" applyNumberFormat="1" applyFont="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" indent="1"/></xf>'    // 14 percent
            .'<xf numFmtId="0" fontId="7" fillId="0" borderId="2" xfId="0" applyFont="1" applyBorder="1" applyAlignment="1"><alignment indent="1"/></xf>'                            // 15 running text
            .'<xf numFmtId="164" fontId="7" fillId="0" borderId="2" xfId="0" applyNumberFormat="1" applyFont="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" indent="1"/></xf>'    // 16 running number
            .'<xf numFmtId="0" fontId="8" fillId="0" borderId="0" xfId="0" applyFont="1"/>'                                            // 17 notes label
        .'</cellXfs>'
        .'<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
        .'</styleSheet>';
    }
}
