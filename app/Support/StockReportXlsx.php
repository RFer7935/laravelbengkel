<?php

namespace App\Support;

use RuntimeException;
use XMLWriter;
use ZipArchive;

/**
 * Streaming OOXML (.xlsx) writer for Laporan Stok.
 * Matches the client's Excel format:
 * - Pure text (@, numFmtId=49) on SKU & Barcode (no ="..." formulas)
 * - Integer numeric on Stok & Min Stok
 * - Accounting/comma format without decimals (numFmtId=41) on Harga Modal, HET, Harga Jual, Nilai Stok
 * - Auto-fitted column widths computed while streaming rows
 */
class StockReportXlsx
{
    public const HEADERS = [
        'SKU',
        'Barcode',
        'Nama Produk',
        'Kategori',
        'Merek',
        'Stok',
        'Min Stok',
        'Harga Modal',
        'HET',
        'Harga Jual',
        'Nilai Stok',
        'Lokasi Rak',
        'Status',
    ];

    private const NUM_FMT_41 = '_-* #,##0_-;\-* #,##0_-;_-* "-"_-;_-@_-';

    private string $sheetDataPath;
    private XMLWriter $writer;
    private int $rowNumber = 0;
    private int $pendingFlush = 0;

    /** @var int[] */
    private array $maxLens = [];

    /** @var int[] */
    private const MIN_WIDTHS = [12, 14, 24, 14, 12, 6, 9, 13, 11, 12, 13, 16, 10];

    /** @var int[] */
    private const MAX_WIDTHS = [24, 30, 70, 32, 28, 14, 12, 18, 18, 18, 20, 45, 14];

    /** @var int[] indeks HEADERS yang ditulis, urut kolom di sheet (K220) */
    private array $columns;

    private function __construct(string $sheetTitle, bool $withHpp)
    {
        $this->columns = array_keys(self::HEADERS);
        if (! $withHpp) {
            array_splice($this->columns, 7, 1);
        }

        $this->sheetTitle = $this->sanitizeSheetTitle($sheetTitle);
        $this->sheetDataPath = tempnam(sys_get_temp_dir(), 'sr_rows_') ?: sys_get_temp_dir() . '/sr_rows_' . uniqid('', true);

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

    private string $sheetTitle;

    public function __destruct()
    {
        if (isset($this->sheetDataPath) && is_file($this->sheetDataPath)) {
            @unlink($this->sheetDataPath);
        }
    }

    /** $withHpp=false: kolom Harga Modal tidak ditulis; addRow tetap menerima 13 sel. */
    public static function open(string $sheetTitle, bool $withHpp = true): self
    {
        return new self($sheetTitle, $withHpp);
    }

    public function addRow(array $cells): void
    {
        $this->rowNumber++;
        $this->writer->startElement('row');
        $this->writer->writeAttribute('r', (string) $this->rowNumber);
        $this->writer->writeAttribute('spans', '1:' . count($this->columns));

        foreach ($this->columns as $pos => $col) {
            $val = $cells[$col] ?? null;
            $ref = chr(65 + $pos) . $this->rowNumber;

            if ($col === 0 || $col === 1) {
                $str = $this->cleanText((string) ($val ?? ''));
                $this->trackLen($col, mb_strlen($str));
                $this->writeInlineString($ref, $str, 1);
            } elseif ($col === 5 || $col === 6) {
                $this->writeNumeric($ref, $val, null, $col, false);
            } elseif ($col >= 7 && $col <= 10) {
                $this->writeNumeric($ref, $val, 2, $col, true);
            } else {
                $str = $this->cleanText((string) ($val ?? ''));
                $this->trackLen($col, mb_strlen($str));
                $this->writeInlineString($ref, $str, null);
            }
        }

        $this->writer->endElement(); // row

        $this->pendingFlush++;
        if ($this->pendingFlush >= 500) {
            $this->writer->flush();
            $this->pendingFlush = 0;
        }
    }

    /**
     * Finalize and package the .xlsx archive, returning the temp file path.
     * Caller is responsible for deleting the returned file (e.g. deleteFileAfterSend(true)).
     */
    public function finish(): string
    {
        $sheetXmlPath = tempnam(sys_get_temp_dir(), 'sr_sheet_') ?: sys_get_temp_dir() . '/sr_sheet_' . uniqid('', true);
        $xlsxPath = tempnam(sys_get_temp_dir(), 'sr_xlsx_') ?: sys_get_temp_dir() . '/sr_xlsx_' . uniqid('', true);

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
        $this->rowNumber++;
        $this->writer->startElement('row');
        $this->writer->writeAttribute('r', '1');
        $this->writer->writeAttribute('spans', '1:' . count($this->columns));

        foreach ($this->columns as $pos => $col) {
            $title = self::HEADERS[$col];
            $ref = chr(65 + $pos) . '1';
            $style = ($col === 0 || $col === 1) ? 1 : (($col >= 7 && $col <= 10) ? 2 : null);
            $this->writeInlineString($ref, $title, $style);
        }

        $this->writer->endElement();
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
        $this->writer->endElement(); // t
        $this->writer->endElement(); // is
        $this->writer->endElement(); // c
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
        foreach ($this->columns as $pos => $i) {
            $idx = $pos + 1;
            $raw = ($this->maxLens[$i] ?? 0) + 3;
            $width = max(self::MIN_WIDTHS[$i], min(self::MAX_WIDTHS[$i], $raw));
            $styleAttr = ($i === 0 || $i === 1) ? ' style="1"' : (($i >= 7 && $i <= 10) ? ' style="2"' : '');
            $cols .= '<col min="' . $idx . '" max="' . $idx . '" width="' . $width . '"' . $styleAttr . ' bestFit="1" customWidth="1"/>';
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
        $clean = trim($clean) ?: 'Laporan Stok';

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
            . '<fonts count="1"><font><sz val="11"/><name val="Calibri"/><family val="2"/></font></fonts>'
            . '<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills>'
            . '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="3">'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            . '<xf numFmtId="49" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
            . '<xf numFmtId="41" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
            . '</cellXfs>'
            . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            . '</styleSheet>';
    }
}
