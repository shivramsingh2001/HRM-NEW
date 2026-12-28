<?php

namespace App\Support\Spreadsheet;

use RuntimeException;
use ZipArchive;

/**
 * Builds a minimal .xlsx (text cells unless `numbers` is on, bold header row, one or more
 * sheets) — enough for import templates and "rows that failed" files
 * without a spreadsheet package. Read back by SpreadsheetReader.
 *
 * Options (all optional), for import templates with dropdowns:
 *  - hidden:    sheet names to hide (e.g. a "Lists" sheet holding the dropdown options)
 *  - names:     named ranges, name => reference (build one with listRange())
 *  - dropdowns: sheet name => [['range' => 'C2:C1000', 'source' => ..., 'error' => ...]]
 *               source = array of values (short fixed list) or a formula / named range,
 *               e.g. 'Roles' or 'INDIRECT("City_"&B2)'. Only listed values are accepted.
 *  - text:      sheet name => 0-based column indexes formatted as Text, so Excel keeps what is
 *               typed (long numbers such as account numbers, leading zeros, dates as written).
 *  - numbers:   true = PHP int / float values become real number cells (1,234.50), so Excel can add them up.
 */
class SpreadsheetWriter
{
    /**
     * @param array<string,array<int,array<int,string|int|float|null>>> $sheets sheet name => rows (first row = header)
     * @param array{hidden?:string[], names?:array<string,string>, dropdowns?:array<string,array<int,array{range:string, source:string|string[], error?:string}>>, text?:array<string,array<int,int>>, numbers?:bool} $options
     * @return string path of a temporary .xlsx file (caller deletes it)
     */
    public function write(array $sheets, array $options = []): string
    {
        $names = array_keys($sheets);
        $hidden = $options['hidden'] ?? [];
        $definedNames = $options['names'] ?? [];
        $dropdowns = $options['dropdowns'] ?? [];
        $text = $options['text'] ?? [];
        $this->checkOptions($names, $hidden, $definedNames, $dropdowns + array_fill_keys(array_keys($text), []));

        $path = tempnam(sys_get_temp_dir(), 'xlsx');
        $zip = new ZipArchive();
        if ($path === false || $zip->open($path, ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Could not create the Excel file.');
        }

        $zip->addFromString('[Content_Types].xml', $this->contentTypes(count($names)));
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            .'</Relationships>');
        $zip->addFromString('xl/workbook.xml', $this->workbook($names, $hidden, $definedNames));
        $zip->addFromString('xl/_rels/workbook.xml.rels', $this->workbookRels(count($names)));
        $zip->addFromString('xl/styles.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts>'
            .'<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills>'
            .'<borders count="1"><border/></borders>'
            .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            .'<cellXfs count="4"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            .'<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
            .'<xf numFmtId="49" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>' // 2 = Text
            .'<xf numFmtId="4" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/></cellXfs>' // 3 = #,##0.00
            .'</styleSheet>');

        foreach ($names as $i => $name) {
            $zip->addFromString('xl/worksheets/sheet'.($i + 1).'.xml', $this->sheet($sheets[$name], $dropdowns[$name] ?? [], $text[$name] ?? [], $options['numbers'] ?? false));
        }
        $zip->close();

        return $path;
    }

    /**
     * Absolute reference to one column of cells on a sheet, for a named range:
     * listRange('Lists', 0, 2, 4) → 'Lists'!$A$2:$A$4
     */
    public static function listRange(string $sheet, int $col, int $firstRow, int $lastRow): string
    {
        $c = self::column($col);

        return "'".str_replace("'", "''", self::sheetName($sheet))."'!\$".$c.'$'.$firstRow.':$'.$c.'$'.max($firstRow, $lastRow);
    }

    /** 0 → "A", 26 → "AA" */
    public static function column(int $index): string
    {
        $name = '';
        for ($n = $index + 1; $n > 0; $n = intdiv($n - 1, 26)) {
            $name = chr(65 + ($n - 1) % 26).$name;
        }

        return $name;
    }

    /** Excel sheet name: no \ / ? * [ ] : and at most 31 characters. */
    private static function sheetName(string $name): string
    {
        return mb_substr(str_replace(['\\', '/', '?', '*', '[', ']', ':'], ' ', $name), 0, 31);
    }

    /**
     * @param string[] $sheets
     * @param string[] $hidden
     * @param array<string,string> $definedNames
     * @param array<string,array<int,array<string,mixed>>> $dropdowns
     */
    private function checkOptions(array $sheets, array $hidden, array $definedNames, array $dropdowns): void
    {
        if ($sheets && in_array($sheets[0], $hidden, true)) {
            throw new RuntimeException('The first sheet cannot be hidden.');
        }
        foreach (array_merge($hidden, array_keys($dropdowns)) as $sheet) {
            if (! in_array($sheet, $sheets, true)) {
                throw new RuntimeException("Unknown sheet: {$sheet}.");
            }
        }
        foreach (array_keys($definedNames) as $name) {
            // letters/digits/_/. starting with a letter or _, and not a cell address such as AB12
            if (! preg_match('/^[A-Za-z_][A-Za-z0-9_.]{0,254}$/', (string) $name) || preg_match('/^[A-Za-z]{1,3}\d+$/', (string) $name)) {
                throw new RuntimeException("Invalid range name: {$name}.");
            }
        }
        foreach ($dropdowns as $list) {
            foreach ($list as $dd) {
                if (! preg_match('/^[A-Z]{1,3}\d+(:[A-Z]{1,3}\d+)?$/', (string) ($dd['range'] ?? ''))) {
                    throw new RuntimeException('Invalid dropdown range: '.($dd['range'] ?? '').'.');
                }
                $this->formula($dd['source'] ?? '');
            }
        }
    }

    /** Dropdown source → <formula1> text: a quoted "a,b,c" list for an array, else the formula as given. */
    private function formula(mixed $source): string
    {
        if (is_array($source)) {
            foreach ($source as $value) {
                if (str_contains((string) $value, ',')) {
                    throw new RuntimeException('A dropdown value cannot contain a comma; use a named range.');
                }
            }
            $list = implode(',', array_map('strval', $source));
            // Excel allows at most 255 characters in a typed list
            if ($source === [] || mb_strlen($list) > 255) {
                throw new RuntimeException('A fixed dropdown list must have 1-255 characters; use a named range.');
            }

            return '"'.str_replace('"', '""', $list).'"';
        }
        $formula = ltrim(trim((string) $source), '=');
        if ($formula === '') {
            throw new RuntimeException('A dropdown needs a source.');
        }

        return $formula;
    }

    /** @param array<int,array<string,mixed>> $dropdowns */
    private function validations(array $dropdowns): string
    {
        if (! $dropdowns) {
            return '';
        }
        $xml = '<dataValidations count="'.count($dropdowns).'">';
        foreach ($dropdowns as $dd) {
            $error = htmlspecialchars((string) ($dd['error'] ?? 'Please pick a value from the list.'), ENT_XML1 | ENT_QUOTES, 'UTF-8');
            $xml .= '<dataValidation type="list" allowBlank="1" showInputMessage="1" showErrorMessage="1" errorStyle="stop"'
                .' errorTitle="Not in the list" error="'.$error.'" sqref="'.$dd['range'].'">'
                .'<formula1>'.htmlspecialchars($this->formula($dd['source']), ENT_XML1 | ENT_QUOTES, 'UTF-8').'</formula1>'
                .'</dataValidation>';
        }

        return $xml.'</dataValidations>';
    }

    /**
     * @param array<int,array<int,string|int|float|null>> $rows
     * @param array<int,array<string,mixed>> $dropdowns
     * @param array<int,int> $text column indexes formatted as Text
     */
    private function sheet(array $rows, array $dropdowns = [], array $text = [], bool $numbers = false): string
    {
        $width = max(1, ...array_map('count', $rows ?: [[]]));
        $cols = '';
        if ($text) {
            for ($c = 1; $c <= $width; $c++) {
                $style = in_array($c - 1, $text, true) ? ' style="2"' : '';
                $cols .= '<col min="'.$c.'" max="'.$c.'" width="24"'.$style.' customWidth="1"/>';
            }
        } else {
            $cols = '<col min="1" max="'.$width.'" width="24" customWidth="1"/>';
        }
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<cols>'.$cols.'</cols><sheetData>';

        foreach (array_values($rows) as $r => $cells) {
            $rowNo = $r + 1;
            $xml .= '<row r="'.$rowNo.'">';
            foreach (array_values($cells) as $c => $value) {
                if ($numbers && $r > 0 && (is_int($value) || is_float($value))) {
                    $xml .= '<c r="'.self::column($c).$rowNo.'" s="3"><v>'.$value.'</v></c>';
                    continue;
                }
                $style = $r === 0 ? ' s="1"' : (in_array($c, $text, true) ? ' s="2"' : '');
                $escaped = htmlspecialchars((string) $value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
                $xml .= '<c r="'.self::column($c).$rowNo.'" t="inlineStr"'.$style.'><is><t xml:space="preserve">'.$escaped.'</t></is></c>';
            }
            $xml .= '</row>';
        }

        // dataValidations must follow sheetData in the worksheet schema
        return $xml.'</sheetData>'.$this->validations($dropdowns).'</worksheet>';
    }

    /**
     * @param string[] $names
     * @param string[] $hidden
     * @param array<string,string> $definedNames
     */
    private function workbook(array $names, array $hidden = [], array $definedNames = []): string
    {
        $sheets = '';
        foreach ($names as $i => $name) {
            $safe = htmlspecialchars(self::sheetName($name), ENT_XML1 | ENT_QUOTES, 'UTF-8');
            $state = in_array($name, $hidden, true) ? ' state="hidden"' : '';
            $sheets .= '<sheet name="'.$safe.'" sheetId="'.($i + 1).'"'.$state.' r:id="rId'.($i + 1).'"/>';
        }
        $defined = '';
        foreach ($definedNames as $name => $ref) {
            $defined .= '<definedName name="'.$name.'">'.htmlspecialchars($ref, ENT_XML1 | ENT_QUOTES, 'UTF-8').'</definedName>';
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<bookViews><workbookView activeTab="0"/></bookViews>'
            .'<sheets>'.$sheets.'</sheets>'
            .($defined !== '' ? '<definedNames>'.$defined.'</definedNames>' : '')
            .'</workbook>';
    }

    private function workbookRels(int $count): string
    {
        $rels = '';
        for ($i = 1; $i <= $count; $i++) {
            $rels .= '<Relationship Id="rId'.$i.'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet'.$i.'.xml"/>';
        }
        $rels .= '<Relationship Id="rId'.($count + 1).'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>';

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'.$rels.'</Relationships>';
    }

    private function contentTypes(int $count): string
    {
        $overrides = '';
        for ($i = 1; $i <= $count; $i++) {
            $overrides .= '<Override PartName="/xl/worksheets/sheet'.$i.'.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            .$overrides.'</Types>';
    }
}
