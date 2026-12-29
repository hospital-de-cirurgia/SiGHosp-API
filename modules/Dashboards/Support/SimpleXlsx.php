<?php

namespace Modules\Dashboards\Support;

use RuntimeException;
use ZipArchive;

/**
 * Gerador leve de planilhas OOXML (.xlsx) usando apenas `ZipArchive` nativo do PHP.
 * Suporta múltiplas abas, cabeçalho estilizado, zebra, linha de total, freeze pane,
 * números inteiros e percentuais (0.0%) e ajuste automático de largura das colunas.
 */
final class SimpleXlsx
{
    /** @var array<int, array{name: string, rows: array<int, array<int, array{type: 's'|'n'|'p'|'e', value: string|int|float|null, style: int}>>, widths: array<int, int>, freezeRow: int}> */
    private array $sheets = [];

    // Índices de estilo em styles.xml
    public const STYLE_DEFAULT = 0;

    public const STYLE_TITLE = 1;

    public const STYLE_SUBTITLE = 2;

    public const STYLE_HEADER = 3;

    public const STYLE_TEXT = 4;

    public const STYLE_TEXT_ALT = 5;

    public const STYLE_INT = 6;

    public const STYLE_INT_ALT = 7;

    public const STYLE_PCT = 8;

    public const STYLE_PCT_ALT = 9;

    public const STYLE_TOTAL_TEXT = 10;

    public const STYLE_TOTAL_INT = 11;

    public const STYLE_TOTAL_PCT = 12;

    public const STYLE_LABEL = 13;

    /**
     * @param  array<int, array<int, array{v: string|int|float|null, t?: 's'|'n'|'p', s?: int}>>  $rows
     * @param  array<int, int>  $widths
     */
    public function addSheet(string $name, array $rows, array $widths = [], int $freezeRow = 0): self
    {
        $cleanName = $this->sanitizeSheetName($name);
        $normalized = [];
        $maxWidths = $widths;

        foreach ($rows as $rowIndex => $row) {
            $outRow = [];
            foreach ($row as $colIndex => $cell) {
                $val = $cell['v'] ?? null;
                $type = $cell['t'] ?? ($val === null || $val === '' ? 'e' : (is_int($val) || is_float($val) ? 'n' : 's'));
                $style = $cell['s'] ?? self::STYLE_DEFAULT;
                if ($val === null || $val === '') {
                    $type = 'e';
                }
                $outRow[$colIndex] = ['type' => $type, 'value' => $val, 'style' => $style];

                if ($val !== null && $val !== '' && ! isset($widths[$colIndex]) && $style !== self::STYLE_TITLE && $style !== self::STYLE_SUBTITLE) {
                    $len = $type === 'p' ? 8 : mb_strlen((string) $val);
                    $maxWidths[$colIndex] = max($maxWidths[$colIndex] ?? 10, min(68, $len + 4));
                }
            }
            $normalized[$rowIndex] = $outRow;
        }

        $this->sheets[] = [
            'name' => $cleanName,
            'rows' => $normalized,
            'widths' => $maxWidths,
            'freezeRow' => $freezeRow,
        ];

        return $this;
    }

    public function toBinary(): string
    {
        if (! class_exists(ZipArchive::class)) {
            throw new RuntimeException('Extensão ZipArchive não disponível no PHP.');
        }

        $tmp = tempnam(sys_get_temp_dir(), 'sighosp_xlsx_');
        if ($tmp === false) {
            throw new RuntimeException('Não foi possível criar arquivo temporário.');
        }

        $zip = new ZipArchive;
        if ($zip->open($tmp, ZipArchive::OVERWRITE | ZipArchive::CREATE) !== true) {
            @unlink($tmp);
            throw new RuntimeException('Não foi possível inicializar o arquivo XLSX.');
        }

        $sheetCount = count($this->sheets);
        $zip->addFromString('[Content_Types].xml', $this->contentTypesXml($sheetCount));
        $zip->addFromString('_rels/.rels', $this->rootRelsXml());
        $zip->addFromString('xl/workbook.xml', $this->workbookXml());
        $zip->addFromString('xl/_rels/workbook.xml.rels', $this->workbookRelsXml($sheetCount));
        $zip->addFromString('xl/styles.xml', $this->stylesXml());

        foreach ($this->sheets as $index => $sheet) {
            $zip->addFromString('xl/worksheets/sheet'.($index + 1).'.xml', $this->sheetXml($sheet));
        }

        $zip->close();
        $binary = file_get_contents($tmp);
        @unlink($tmp);

        if ($binary === false) {
            throw new RuntimeException('Não foi possível ler o arquivo XLSX gerado.');
        }

        return $binary;
    }

    private function sanitizeSheetName(string $name): string
    {
        $clean = preg_replace('/[\\\\\\/\\?\\*\\[\\]:]/', ' ', trim($name)) ?? 'Planilha';
        $clean = trim(preg_replace('/\s+/', ' ', $clean) ?? 'Planilha');
        if ($clean === '') {
            $clean = 'Planilha';
        }
        $clean = mb_substr($clean, 0, 31);
        $existing = array_column($this->sheets, 'name');
        $candidate = $clean;
        $i = 2;
        while (in_array($candidate, $existing, true)) {
            $suffix = " {$i}";
            $candidate = mb_substr($clean, 0, 31 - mb_strlen($suffix)).$suffix;
            $i++;
        }

        return $candidate;
    }

    private function esc(string $text): string
    {
        $clean = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', $text) ?? $text;

        return htmlspecialchars($clean, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    private function colLetter(int $index): string
    {
        $letter = '';
        $n = $index;
        while ($n >= 0) {
            $letter = chr(($n % 26) + 65).$letter;
            $n = intdiv($n, 26) - 1;
        }

        return $letter;
    }

    private function contentTypesXml(int $sheetCount): string
    {
        $overrides = '';
        for ($i = 1; $i <= $sheetCount; $i++) {
            $overrides .= '<Override PartName="/xl/worksheets/sheet'.$i.'.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            .$overrides
            .'</Types>';
    }

    private function rootRelsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            .'</Relationships>';
    }

    private function workbookXml(): string
    {
        $items = '';
        foreach ($this->sheets as $index => $sheet) {
            $id = $index + 1;
            $items .= '<sheet name="'.$this->esc($sheet['name']).'" sheetId="'.$id.'" r:id="rId'.$id.'"/>';
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<sheets>'.$items.'</sheets>'
            .'</workbook>';
    }

    private function workbookRelsXml(int $sheetCount): string
    {
        $items = '';
        for ($i = 1; $i <= $sheetCount; $i++) {
            $items .= '<Relationship Id="rId'.$i.'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet'.$i.'.xml"/>';
        }
        $styleId = $sheetCount + 1;
        $items .= '<Relationship Id="rId'.$styleId.'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>';

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .$items
            .'</Relationships>';
    }

    /** @param array{name: string, rows: array<int, array<int, array{type: 's'|'n'|'p'|'e', value: string|int|float|null, style: int}>>, widths: array<int, int>, freezeRow: int} $sheet */
    private function sheetXml(array $sheet): string
    {
        $views = $sheet['freezeRow'] > 0
            ? '<sheetViews><sheetView workbookViewId="0"><pane ySplit="'.$sheet['freezeRow'].'" topLeftCell="A'.($sheet['freezeRow'] + 1).'" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
            : '<sheetViews><sheetView workbookViewId="0"/></sheetViews>';

        $colsXml = '';
        if ($sheet['widths'] !== []) {
            ksort($sheet['widths']);
            $cols = '';
            foreach ($sheet['widths'] as $colIndex => $width) {
                $colNum = $colIndex + 1;
                $cols .= '<col min="'.$colNum.'" max="'.$colNum.'" width="'.$width.'" customWidth="1"/>';
            }
            $colsXml = '<cols>'.$cols.'</cols>';
        }

        $rowsXml = '';
        foreach ($sheet['rows'] as $rowIndex => $row) {
            $rowNum = $rowIndex + 1;
            $heightAttr = '';
            if (isset($row[0]) && $row[0]['style'] === self::STYLE_HEADER) {
                $heightAttr = ' ht="24" customHeight="1"';
            } elseif (isset($row[0]) && $row[0]['style'] === self::STYLE_TITLE) {
                $heightAttr = ' ht="24" customHeight="1"';
            }
            $cellsXml = '';
            foreach ($row as $colIndex => $cell) {
                $ref = $this->colLetter($colIndex).$rowNum;
                $s = $cell['style'];
                if ($cell['type'] === 'e') {
                    $cellsXml .= '<c r="'.$ref.'" s="'.$s.'"/>';
                } elseif ($cell['type'] === 'n' || $cell['type'] === 'p') {
                    $num = is_float($cell['value']) ? rtrim(rtrim(sprintf('%.6F', $cell['value']), '0'), '.') : (string) $cell['value'];
                    $cellsXml .= '<c r="'.$ref.'" s="'.$s.'"><v>'.$num.'</v></c>';
                } else {
                    $cellsXml .= '<c r="'.$ref.'" s="'.$s.'" t="inlineStr"><is><t xml:space="preserve">'.$this->esc((string) $cell['value']).'</t></is></c>';
                }
            }
            $rowsXml .= '<row r="'.$rowNum.'"'.$heightAttr.'>'.$cellsXml.'</row>';
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .$views
            .$colsXml
            .'<sheetData>'.$rowsXml.'</sheetData>'
            .'</worksheet>';
    }

    private function stylesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<numFmts count="2">'
            .'<numFmt numFmtId="164" formatCode="#,##0"/>'
            .'<numFmt numFmtId="165" formatCode="0.0%"/>'
            .'</numFmts>'
            .'<fonts count="5">'
            .'<font><sz val="10"/><color rgb="FF10182B"/><name val="Calibri"/></font>'
            .'<font><b/><sz val="14"/><color rgb="FF10182B"/><name val="Calibri"/></font>'
            .'<font><sz val="10"/><color rgb="FF5C6472"/><name val="Calibri"/></font>'
            .'<font><b/><sz val="10"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>'
            .'<font><b/><sz val="10"/><color rgb="FF10182B"/><name val="Calibri"/></font>'
            .'</fonts>'
            .'<fills count="5">'
            .'<fill><patternFill patternType="none"/></fill>'
            .'<fill><patternFill patternType="gray125"/></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FF10182B"/></patternFill></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FFF4F6F8"/></patternFill></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FFE8F1FA"/></patternFill></fill>'
            .'</fills>'
            .'<borders count="3">'
            .'<border><left/><right/><top/><bottom/><diagonal/></border>'
            .'<border><left/><right/><top/><bottom style="thin"><color rgb="FFDCE1E8"/></bottom><diagonal/></border>'
            .'<border><left/><right/><top style="medium"><color rgb="FF10182B"/></top><bottom style="thin"><color rgb="FF10182B"/></bottom><diagonal/></border>'
            .'</borders>'
            .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            .'<cellXfs count="14">'
            // 0: default
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            // 1: title
            .'<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1" applyAlignment="1"><alignment vertical="center"/></xf>'
            // 2: subtitle
            .'<xf numFmtId="0" fontId="2" fillId="0" borderId="0" xfId="0" applyFont="1" applyAlignment="1"><alignment vertical="center"/></xf>'
            // 3: header (navy)
            .'<xf numFmtId="0" fontId="3" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1" applyAlignment="1"><alignment vertical="center" wrapText="1"/></xf>'
            // 4: text
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1" applyAlignment="1"><alignment vertical="center" wrapText="1"/></xf>'
            // 5: text alt
            .'<xf numFmtId="0" fontId="0" fillId="3" borderId="1" xfId="0" applyFill="1" applyBorder="1" applyAlignment="1"><alignment vertical="center" wrapText="1"/></xf>'
            // 6: int
            .'<xf numFmtId="164" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
            // 7: int alt
            .'<xf numFmtId="164" fontId="0" fillId="3" borderId="1" xfId="0" applyNumberFormat="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
            // 8: pct
            .'<xf numFmtId="165" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
            // 9: pct alt
            .'<xf numFmtId="165" fontId="0" fillId="3" borderId="1" xfId="0" applyNumberFormat="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
            // 10: total text
            .'<xf numFmtId="0" fontId="4" fillId="4" borderId="2" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment vertical="center"/></xf>'
            // 11: total int
            .'<xf numFmtId="164" fontId="4" fillId="4" borderId="2" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
            // 12: total pct
            .'<xf numFmtId="165" fontId="4" fillId="4" borderId="2" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
            // 13: label bold
            .'<xf numFmtId="0" fontId="4" fillId="0" borderId="0" xfId="0" applyFont="1" applyAlignment="1"><alignment vertical="center"/></xf>'
            .'</cellXfs>'
            .'</styleSheet>';
    }
}
