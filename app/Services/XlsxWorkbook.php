<?php

namespace App\Services;

use Illuminate\Support\Str;
use RuntimeException;

/**
 * Writes a small, dependency-free XLSX workbook using the Open XML spreadsheet
 * format and uncompressed ZIP entries. This avoids requiring ext-zip on Railway.
 */
class XlsxWorkbook
{
    /**
     * @param  array<int, array{name: string, rows: array<int, array<int, mixed>>}>  $sheets
     */
    public function make(array $sheets): string
    {
        if ($sheets === []) {
            throw new RuntimeException('Workbook harus memiliki setidaknya satu sheet.');
        }

        $files = [
            '[Content_Types].xml' => $this->contentTypes(count($sheets)),
            '_rels/.rels' => $this->rootRelationships(),
            'xl/workbook.xml' => $this->workbook($sheets),
            'xl/_rels/workbook.xml.rels' => $this->workbookRelationships(count($sheets)),
            'xl/styles.xml' => $this->styles(),
        ];

        foreach ($sheets as $index => $sheet) {
            $files['xl/worksheets/sheet'.($index + 1).'.xml'] = $this->worksheet($sheet['rows']);
        }

        return $this->zip($files);
    }

    /** @param array<int, array<int, mixed>> $rows */
    private function worksheet(array $rows): string
    {
        $columnCount = max(1, ...array_map(static fn (array $row): int => count($row), $rows));
        $rowCount = max(1, count($rows));
        $lastColumn = $this->columnName($columnCount);
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" '
            .'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" '
            .'activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
            .'<sheetFormatPr defaultRowHeight="18"/><cols>';

        for ($column = 1; $column <= $columnCount; $column++) {
            $xml .= '<col min="'.$column.'" max="'.$column.'" width="20" customWidth="1"/>';
        }

        $xml .= '</cols><sheetData>';
        foreach ($rows as $rowIndex => $row) {
            $excelRow = $rowIndex + 1;
            $xml .= '<row r="'.$excelRow.'">';
            foreach (array_values($row) as $columnIndex => $value) {
                if ($value === null) {
                    continue;
                }

                $reference = $this->columnName($columnIndex + 1).$excelRow;
                $style = $rowIndex === 0 ? ' s="1"' : '';
                if (is_bool($value)) {
                    $xml .= '<c r="'.$reference.'"'.$style.' t="b"><v>'.($value ? '1' : '0').'</v></c>';
                } elseif (is_int($value) || is_float($value)) {
                    $numberStyle = $rowIndex === 0 ? $style : ' s="2"';
                    $xml .= '<c r="'.$reference.'"'.$numberStyle.'><v>'.$value.'</v></c>';
                } else {
                    $text = $this->xmlText((string) $value);
                    $xml .= '<c r="'.$reference.'"'.$style.' t="inlineStr"><is><t xml:space="preserve">'
                        .$text.'</t></is></c>';
                }
            }
            $xml .= '</row>';
        }
        $xml .= '</sheetData>';
        if ($rowCount > 1) {
            $xml .= '<autoFilter ref="A1:'.$lastColumn.$rowCount.'"/>';
        }

        return $xml.'</worksheet>';
    }

    /** @param array<int, array{name: string, rows: array<int, array<int, mixed>>}> $sheets */
    private function workbook(array $sheets): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" '
            .'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>';

        foreach ($sheets as $index => $sheet) {
            $name = Str::limit((string) $sheet['name'], 31, '');
            $xml .= '<sheet name="'.$this->xmlText($name).'" sheetId="'.($index + 1).'" r:id="rId'.($index + 1).'"/>';
        }

        return $xml.'</sheets></workbook>';
    }

    private function styles(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<numFmts count="1"><numFmt numFmtId="164" formatCode="#,##0"/></numFmts>'
            .'<fonts count="2"><font><name val="Calibri"/><sz val="11"/></font>'
            .'<font><name val="Calibri"/><b/><color rgb="FFFFFFFF"/><sz val="11"/></font></fonts>'
            .'<fills count="3"><fill><patternFill patternType="none"/></fill>'
            .'<fill><patternFill patternType="gray125"/></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FF6B2038"/><bgColor indexed="64"/></patternFill></fill></fills>'
            .'<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
            .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            .'<cellXfs count="3"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            .'<xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/>'
            .'<xf numFmtId="164" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/></cellXfs>'
            .'<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>';
    }

    private function contentTypes(int $sheetCount): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>';
        for ($index = 1; $index <= $sheetCount; $index++) {
            $xml .= '<Override PartName="/xl/worksheets/sheet'.$index.'.xml" '
                .'ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
        }

        return $xml.'</Types>';
    }

    private function rootRelationships(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            .'</Relationships>';
    }

    private function workbookRelationships(int $sheetCount): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">';
        for ($index = 1; $index <= $sheetCount; $index++) {
            $xml .= '<Relationship Id="rId'.$index.'" '
                .'Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" '
                .'Target="worksheets/sheet'.$index.'.xml"/>';
        }
        $xml .= '<Relationship Id="rId'.($sheetCount + 1).'" '
            .'Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>';

        return $xml.'</Relationships>';
    }

    private function columnName(int $column): string
    {
        $name = '';
        while ($column > 0) {
            $remainder = ($column - 1) % 26;
            $name = chr(65 + $remainder).$name;
            $column = intdiv($column - 1, 26);
        }

        return $name;
    }

    private function xmlText(string $text): string
    {
        $text = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', $text) ?? '';

        return htmlspecialchars($text, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    /** @param array<string, string> $files */
    private function zip(array $files): string
    {
        $localEntries = '';
        $centralEntries = '';
        $offset = 0;
        $date = ((int) date('Y') - 1980) << 9 | ((int) date('n')) << 5 | (int) date('j');
        $time = ((int) date('G')) << 11 | ((int) date('i')) << 5 | (int) (date('s') / 2);

        foreach ($files as $name => $contents) {
            $nameLength = strlen($name);
            $size = strlen($contents);
            $crc = crc32($contents);
            $localHeader = pack('VvvvvvVVVvv', 0x04034B50, 20, 0, 0, $time, $date, $crc, $size, $size, $nameLength, 0);
            $localEntry = $localHeader.$name.$contents;
            $centralHeader = pack(
                'VvvvvvvVVVvvvvvVV',
                0x02014B50,
                20,
                20,
                0,
                0,
                $time,
                $date,
                $crc,
                $size,
                $size,
                $nameLength,
                0,
                0,
                0,
                0,
                0,
                $offset,
            );
            $centralEntries .= $centralHeader.$name;
            $localEntries .= $localEntry;
            $offset += strlen($localEntry);
        }

        $entryCount = count($files);
        $end = pack('VvvvvVVv', 0x06054B50, 0, 0, $entryCount, $entryCount, strlen($centralEntries), strlen($localEntries), 0);

        return $localEntries.$centralEntries.$end;
    }
}
