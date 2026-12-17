<?php

namespace App\Support;

use RuntimeException;
use XMLWriter;
use ZipArchive;

/**
 * Streaming OOXML (.xlsx) writer for Laporan Mutasi per Entitas.
 * Avoids PhpSpreadsheet cell-object overhead on large product catalogs while preserving:
 * - Pure text (@, numFmtId=49) on SKU
 * - Accounting/comma format without decimals (numFmtId=41) on monetary columns
 * - Bold headers & subtotal rows
 * - Auto-fitted column widths
 */
class EntityReportXlsx
{
    public const HEADERS = [
        'Entitas',
        'Periode',
        'SKU',
        'Barang',
        'Qty Masuk',
        'Nilai Masuk',
        'Qty Keluar (Jual)',
        'Qty Keluar Lain',
        'Nilai Keluar (HPP)',
        'Qty Sisa',
        'Nilai Sisa',
    ];

    private const COL_COUNT = 11;
    private const NUM_FMT_41 = '_-* #,##0_-;\-* #,##0_-;_-* "-"_-;_-@_-';

    private const MIN_WIDTHS = [24, 16, 14, 28, 12, 16, 16, 15, 18, 12, 16];
    private const MAX_WIDTHS = [36, 26, 24, 65, 16, 22, 18, 18, 22, 16, 22];

    private string $sheetTitle;
    private string $sheetDataPath;
    private XMLWriter $writer;
    private int $rowNumber = 0;
    private int $pendingFlush = 0;

    /** @var int[] */
    private array $maxLens = [];

    private function __construct(string $sheetTitle)
    {
        $this->sheetTitle = $this->sanitizeSheetTitle($sheetTitle);
        $this->sheetDataPath = tempnam(sys_get_temp_dir(), 'er_rows_') ?: sys_get_temp_dir() . '/er_rows_' . uniqid('', true);

        $this->writer = new XMLWriter();
        if (! $this->writer->openUri($this->sheetDataPath)) {
            throw new RuntimeException('Gagal membuka file sementara XML untuk ekspor Excel.');
        }
        $this->writer->startElement('sheetData');

        foreach (self::HEADERS as $i => $h) {
            $this->maxLens[$i] = mb_strlen($h);
        }

        $this->writeHeaderRow();
    }

    public function __destruct()
    {
        if (isset($this->sheetDataPath) && is_file($this->sheetDataPath)) {
            @unlink($this->sheetDataPath);
        }
    }

    public static function open(string $sheetTitle): self
    {
        return new self($sheetTitle);
    }

    public function addMutationRow(array $cells, bool $isSubtotal = false): void
    {
        $this->startRow(self::COL_COUNT);
        for ($col = 0; $col < self::COL_COUNT; $col++) {
            $val = $cells[$col] ?? null;
            $ref = $this->cellRef($col);
            if ($col === 2) {
                $this->writeTextCell($ref, $col, $val, $isSubtotal ? 3 : 1);
            } elseif (in_array($col, [4, 6, 7, 9], true)) {
                $this->writeNumeric($ref, $val, $isSubtotal ? 5 : 0, $col, false);
            } elseif (in_array($col, [5, 8, 10], true)) {
                $this->writeNumeric($ref, $val, $isSubtotal ? 4 : 2, $col, true);
            } else {
                $this->writeTextCell($ref, $col, $val, $isSubtotal ? 3 : null);
            }
        }
        $this->endRow();
    }

    public function addBlankRow(): void
    {
        $this->rowNumber++;
        $this->writer->startElement('row');
        $this->writer->writeAttribute('r', (string) $this->rowNumber);
        $this->writer->endElement();
        $this->tickFlush();
    }

    public function addSectionHeader(array $cells): void
    {
        $count = max(1, count($cells));
        $this->startRow($count);
        foreach (array_values($cells) as $col => $val) {
            $this->writeTextCell($this->cellRef($col), $col, $val, 3);
        }
        $this->endRow();
    }

    public function addSummaryRow(string $label, float|int $amount, bool $bold = false): void
    {
        $this->startRow(2);
        $this->writeTextCell($this->cellRef(0), 0, $label, $bold ? 3 : null);
        $this->writeNumeric($this->cellRef(1), $amount, $bold ? 4 : 2, 1, true);
        $this->endRow();
    }

    public function addIntercompanyRow(string $name, float $opening, float $increase, float $decrease, float $closing): void
    {
        $this->startRow(5);
        $this->writeTextCell($this->cellRef(0), 0, $name, null);
        $this->writeNumeric($this->cellRef(1), $opening, 2, 1, true);
        $this->writeNumeric($this->cellRef(2), $increase, 2, 2, true);
        $this->writeNumeric($this->cellRef(3), $decrease, 2, 3, true);
        $this->writeNumeric($this->cellRef(4), $closing, 4, 4, true);
        $this->endRow();
    }

    public function finish(): string
    {
        $sheetXmlPath = tempnam(sys_get_temp_dir(), 'er_sheet_') ?: sys_get_temp_dir() . '/er_sheet_' . uniqid('', true);
        $xlsxPath = tempnam(sys_get_temp_dir(), 'er_xlsx_') ?: sys_get_temp_dir() . '/er_xlsx_' . uniqid('', true);

        try {
            $this->writer->endElement(); // sheetData
            $this->writer->flush();

            $sheetOut = fopen($sheetXmlPath, 'wb');
            $rowsIn = fopen($this->sheetDataPath, 'rb');
            if ($sheetOut === false || $rowsIn === false) {
                throw new RuntimeException('Gagal menyusun worksheet Excel.');
            }

            try {
                fwrite($sheetOut, '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n");
                fwrite($sheetOut, '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">');
                fwrite($sheetOut, '<sheetViews><sheetView tabSelected="1" workbookViewId="0"/></sheetViews>');
                fwrite($sheetOut, $this->buildColsXml());
                stream_copy_to_stream($rowsIn, $sheetOut);
                fwrite($sheetOut, '</worksheet>');
            } finally {
                fclose($rowsIn);
                fclose($sheetOut);
            }

            $zip = new ZipArchive();
            if ($zip->open($xlsxPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Gagal membuat arsip .xlsx.');
            }

            $zip->addFromString('[Content_Types].xml', $this->contentTypesXml());
            $zip->addFromString('_rels/.rels', $this->rootRelsXml());
            $zip->addFromString('xl/workbook.xml', $this->workbookXml());
            $zip->addFromString('xl/_rels/workbook.xml.rels', $this->workbookRelsXml());
            $zip->addFromString('xl/styles.xml', $this->stylesXml());
            $zip->addFile($sheetXmlPath, 'xl/worksheets/sheet1.xml');

            if (! $zip->close()) {
                throw new RuntimeException('Gagal menutup arsip .xlsx.');
            }

            return $xlsxPath;
        } finally {
            @unlink($this->sheetDataPath);
            @unlink($sheetXmlPath);
        }
    }

    private function writeHeaderRow(): void
    {
        $this->startRow(self::COL_COUNT);
        foreach (self::HEADERS as $col => $title) {
            $this->writeInlineString($this->cellRef($col), $title, 3);
        }
        $this->endRow();
    }

    private function startRow(int $spans): void
    {
        $this->rowNumber++;
        $this->writer->startElement('row');
        $this->writer->writeAttribute('r', (string) $this->rowNumber);
        $this->writer->writeAttribute('spans', '1:' . $spans);
    }

    private function endRow(): void
    {
        $this->writer->endElement();
        $this->tickFlush();
    }

    private function tickFlush(): void
    {
        $this->pendingFlush++;
        if ($this->pendingFlush >= 500) {
            $this->writer->flush();
            $this->pendingFlush = 0;
        }
    }

    private function cellRef(int $col): string
    {
        return chr(65 + $col) . $this->rowNumber;
    }

    private function writeTextCell(string $ref, int $col, mixed $val, ?int $style): void
    {
        $str = $this->cleanText((string) ($val ?? ''));
        $this->trackLen($col, mb_strlen($str));
        $this->writeInlineString($ref, $str, $style);
    }

    private function writeInlineString(string $ref, string $text, ?int $style): void
    {
        $this->writer->startElement('c');
        $this->writer->writeAttribute('r', $ref);
        if ($style !== null) {
            $this->writer->writeAttribute('s', (string) $style);
        }
        $this->writer->writeAttribute('t', 'inlineStr');
        $this->writer->startElement('is');
        $this->writer->startElement('t');
        if ($text !== '' && (str_starts_with($text, ' ') || str_ends_with($text, ' ') || str_contains($text, "\n"))) {
            $this->writer->writeAttribute('xml:space', 'preserve');
        }
        $this->writer->text($text);
        $this->writer->endElement();
        $this->writer->endElement();
        $this->writer->endElement();
    }

    private function writeNumeric(string $ref, mixed $val, ?int $style, int $col, bool $commaFormatted): void
    {
        if ($val === null || $val === '') {
            if ($style !== null) {
                $this->writer->startElement('c');
                $this->writer->writeAttribute('r', $ref);
                $this->writer->writeAttribute('s', (string) $style);
                $this->writer->endElement();
            }

            return;
        }

        $num = is_numeric($val) ? (0 + $val) : 0;
        $strNum = is_float($num) && $num == floor($num) && abs($num) < 1e15
            ? (string) (int) $num
            : (string) $num;

        $displayLen = $commaFormatted
            ? strlen(number_format((float) $num, 0, '.', ',')) + 2
            : strlen($strNum);
        $this->trackLen($col, $displayLen);

        $this->writer->startElement('c');
        $this->writer->writeAttribute('r', $ref);
        if ($style !== null) {
            $this->writer->writeAttribute('s', (string) $style);
        }
        $this->writer->writeElement('v', $strNum);
        $this->writer->endElement();
    }

    private function trackLen(int $col, int $len): void
    {
        if ($len > ($this->maxLens[$col] ?? 0)) {
            $this->maxLens[$col] = $len;
        }
    }

    private function buildColsXml(): string
    {
        $cols = '<cols>';
        for ($i = 0; $i < self::COL_COUNT; $i++) {
            $idx = $i + 1;
            $raw = ($this->maxLens[$i] ?? 0) + 3;
            $width = max(self::MIN_WIDTHS[$i], min(self::MAX_WIDTHS[$i], $raw));
            $cols .= '<col min="' . $idx . '" max="' . $idx . '" width="' . $width . '" bestFit="1" customWidth="1"/>';
        }

        return $cols . '</cols>';
    }

    private function cleanText(string $s): string
    {
        return preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $s) ?? $s;
    }

    private function sanitizeSheetTitle(string $title): string
    {
        $clean = str_replace(['\\', '/', '?', '*', '[', ']', ':'], '-', $title);
        $clean = trim($clean) ?: 'Mutasi per Entitas';

        return mb_substr($clean, 0, 31);
    }

    private function contentTypesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . '</Types>';
    }

    private function rootRelsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>';
    }

    private function workbookXml(): string
    {
        $escaped = htmlspecialchars($this->sheetTitle, ENT_XML1 | ENT_QUOTES, 'UTF-8');

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets><sheet name="' . $escaped . '" sheetId="1" r:id="rId1"/></sheets>'
            . '</workbook>';
    }

    private function workbookRelsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            . '</Relationships>';
    }

    private function stylesXml(): string
    {
        $fmt = htmlspecialchars(self::NUM_FMT_41, ENT_XML1 | ENT_QUOTES, 'UTF-8');

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<numFmts count="1"><numFmt numFmtId="41" formatCode="' . $fmt . '"/></numFmts>'
            . '<fonts count="2">'
            . '<font><sz val="11"/><name val="Calibri"/><family val="2"/></font>'
            . '<font><b/><sz val="11"/><name val="Calibri"/><family val="2"/></font>'
            . '</fonts>'
            . '<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills>'
            . '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="6">'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            . '<xf numFmtId="49" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
            . '<xf numFmtId="41" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
            . '<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
            . '<xf numFmtId="41" fontId="1" fillId="0" borderId="0" xfId="0" applyNumberFormat="1" applyFont="1"/>'
            . '<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
            . '</cellXfs>'
            . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            . '</styleSheet>';
    }
}
