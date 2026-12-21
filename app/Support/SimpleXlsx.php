<?php

namespace App\Support;

use RuntimeException;
use ZipArchive;

/**
 * K205: penulis .xlsx mentah per baris (ZipArchive, tanpa PhpSpreadsheet) untuk laporan yang bisa panjang.
 * Satu sheet; baris pertama = judul kolom. Gaya sama dengan Laporan Stok (K164/K201): teks '@' dan akuntansi tanpa desimal;
 * hanya tampilan, nilai sel tidak berubah. $styles = indeks kolom => TEXT|ACCOUNTING (header dibiarkan polos).
 */
class SimpleXlsx
{
    public const TEXT = 1;
    public const ACCOUNTING = 2;
    private const NUM_FMT_41 = '_-* #,##0_-;\-* #,##0_-;_-* "-"_-;_-@_-';

    /** @var resource */
    private $out;
    private string $rowsPath;
    private int $r = 0;
    /** @var array<int,int> */
    private array $len = [];

    /** @param array<int,string> $headers @param array<int,int> $styles */
    public function __construct(private string $title, array $headers, private array $styles = [])
    {
        $this->rowsPath = tempnam(sys_get_temp_dir(), 'xl_rows_');
        $out = fopen($this->rowsPath, 'w');
        if ($out === false) {
            throw new RuntimeException('Gagal membuka file sementara untuk ekspor Excel.');
        }
        $this->out = $out;
        $this->addRow($headers);
    }

    public function __destruct()
    {
        @unlink($this->rowsPath);
    }

    public function addRow(array $cells): void
    {
        $this->r++;
        $xml = "<row r=\"{$this->r}\">";
        foreach (array_values($cells) as $i => $v) {
            $this->len[$i] = max($this->len[$i] ?? 0, mb_strlen(is_scalar($v) ? (string) $v : ''));
            if ($v === null || $v === '') {
                continue;
            }
            $ref = self::colName($i) . $this->r;
            $st = $this->r > 1 && isset($this->styles[$i]) ? " s=\"{$this->styles[$i]}\"" : '';
            if (is_int($v) || is_float($v)) {
                $num = rtrim(rtrim(number_format($v, 6, '.', ''), '0'), '.');
                $xml .= "<c r=\"{$ref}\"{$st}><v>" . ($num === '' || $num === '-0' ? '0' : $num) . '</v></c>';
            } else {
                $s = htmlspecialchars(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', (string) $v), ENT_XML1 | ENT_QUOTES, 'UTF-8');
                $xml .= "<c r=\"{$ref}\"{$st} t=\"inlineStr\"><is><t xml:space=\"preserve\">{$s}</t></is></c>";
            }
        }
        fwrite($this->out, $xml . '</row>');
    }

    /** Menutup berkas dan mengembalikan jalur .xlsx sementara; pemanggil menghapusnya (deleteFileAfterSend). */
    public function finish(): string
    {
        fclose($this->out);
        $sheetPath = tempnam(sys_get_temp_dir(), 'xl_sheet_');
        $sheet = fopen($sheetPath, 'w');
        $rows = fopen($this->rowsPath, 'r');
        fwrite($sheet, '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><cols>');
        foreach ($this->len as $i => $l) {
            $w = max(10, min(60, $l + 3));
            $st = isset($this->styles[$i]) ? " style=\"{$this->styles[$i]}\"" : '';
            fwrite($sheet, '<col min="' . ($i + 1) . '" max="' . ($i + 1) . "\" width=\"{$w}\"{$st} customWidth=\"1\"/>");
        }
        fwrite($sheet, '</cols><sheetData>');
        stream_copy_to_stream($rows, $sheet);
        fwrite($sheet, '</sheetData></worksheet>');
        fclose($rows);
        fclose($sheet);

        $path = tempnam(sys_get_temp_dir(), 'xl_book_');
        $zip = new ZipArchive();
        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Gagal membuat arsip .xlsx.');
        }
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
        $name = htmlspecialchars(mb_substr(str_replace(['\\', '/', '?', '*', '[', ']', ':'], '-', $this->title), 0, 31), ENT_XML1 | ENT_QUOTES, 'UTF-8');
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="' . $name . '" sheetId="1" r:id="rId1"/></sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>');
        $zip->addFromString('xl/styles.xml', $this->stylesXml());
        $zip->addFile($sheetPath, 'xl/worksheets/sheet1.xml');
        if (! $zip->close()) {
            throw new RuntimeException('Gagal menutup arsip .xlsx.');
        }
        @unlink($sheetPath);

        return $path;
    }

    private function stylesXml(): string
    {
        $fmt = htmlspecialchars(self::NUM_FMT_41, ENT_XML1 | ENT_QUOTES, 'UTF-8');

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<numFmts count="1"><numFmt numFmtId="41" formatCode="' . $fmt . '"/></numFmts>'
            . '<fonts count="1"><font><sz val="11"/><name val="Calibri"/><family val="2"/></font></fonts>'
            . '<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills>'
            . '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="3">'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            . '<xf numFmtId="49" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
            . '<xf numFmtId="41" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
            . '</cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>';
    }

    private static function colName(int $i): string
    {
        $s = '';
        for ($i++; $i > 0; $i = intdiv($i - 1, 26)) {
            $s = chr(65 + ($i - 1) % 26) . $s;
        }

        return $s;
    }
}
