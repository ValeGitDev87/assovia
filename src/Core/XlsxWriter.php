<?php
declare(strict_types=1);

namespace Assovia\Core;

use RuntimeException;
use ZipArchive;

/**
 * File Excel (.xlsx) semplice: un foglio, la prima riga in grassetto e bloccata, tutte le celle come testo.
 * Le celle sono testo anche quando iniziano con "=": Excel non le esegue come formule.
 */
final class XlsxWriter
{
    /**
     * @param list<string> $header
     * @param list<list<string|int|null>> $rows
     * @param list<int> $widths larghezza delle colonne (in caratteri)
     */
    public static function build(string $sheetName, array $header, array $rows, array $widths = []): string
    {
        $sheetName = mb_substr(preg_replace('#[\[\]:*?/\\\\]#', ' ', $sheetName) ?: 'Foglio1', 0, 31);
        $file = tempnam(sys_get_temp_dir(), 'xlsx');
        if ($file === false) throw new RuntimeException('Non riesco a preparare il file.');
        $zip = new ZipArchive();
        if ($zip->open($file, ZipArchive::OVERWRITE) !== true) throw new RuntimeException('Non riesco a preparare il file.');

        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . '</Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>');
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets><sheet name="' . self::xml($sheetName) . '" sheetId="1" r:id="rId1"/></sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            . '</Relationships>');
        $zip->addFromString('xl/styles.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts>'
            . '<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills>'
            . '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="2"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            . '<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/></cellXfs>'
            . '</styleSheet>');

        $sheet = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>';
        if ($widths !== []) {
            $sheet .= '<cols>';
            foreach ($widths as $index => $width) {
                $sheet .= '<col min="' . ($index + 1) . '" max="' . ($index + 1) . '" width="' . (int) $width . '" customWidth="1"/>';
            }
            $sheet .= '</cols>';
        }
        $sheet .= '<sheetData>' . self::row(1, $header, true);
        foreach (array_values($rows) as $index => $row) $sheet .= self::row($index + 2, $row, false);
        $sheet .= '</sheetData></worksheet>';
        $zip->addFromString('xl/worksheets/sheet1.xml', $sheet);
        $zip->close();

        $bytes = (string) file_get_contents($file);
        @unlink($file);
        return $bytes;
    }

    private static function row(int $number, array $cells, bool $bold): string
    {
        $xml = '<row r="' . $number . '">';
        foreach (array_values($cells) as $index => $value) {
            $xml .= '<c r="' . self::column($index) . $number . '" t="inlineStr"' . ($bold ? ' s="1"' : '') . '><is><t xml:space="preserve">'
                . self::xml((string) ($value ?? '')) . '</t></is></c>';
        }
        return $xml . '</row>';
    }

    /** 0 → A, 25 → Z, 26 → AA */
    private static function column(int $index): string
    {
        $name = '';
        for ($index++; $index > 0; $index = intdiv($index - 1, 26)) $name = chr(65 + ($index - 1) % 26) . $name;
        return $name;
    }

    private static function xml(string $text): string
    {
        // Via i caratteri di controllo che XML non accetta.
        $text = (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', $text);
        return htmlspecialchars($text, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
