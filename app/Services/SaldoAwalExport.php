<?php

namespace App\Services;

use App\Models\Product;
use App\Models\StockBatch;
use App\Support\VariantMatch;
use ZipArchive;

/**
 * K136: "Ekspor untuk Saldo Awal" = file template impor Data Master (kolom persis template) yang sudah berisi
 * stok akhir per gudang dan harga modal rata-rata tertimbang. Ditulis sebagai xlsx mentah per baris (ZipArchive),
 * bukan PhpSpreadsheet, agar ~15 ribu produk tidak menghabiskan memori. Satu sheet "Template", sel angka murni; K201: kolom harga berformat akuntansi, KODE ITEM/BARCODE teks (hanya tampilan).
 */
class SaldoAwalExport
{
    // K201: sama dengan StockReportXlsx (K164): teks '@' (numFmtId 49) dan akuntansi tanpa desimal (numFmtId 41). Hanya tampilan, nilai sel tidak berubah.
    private const NUM_FMT_41 = '_-* #,##0_-;\-* #,##0_-;_-* "-"_-;_-@_-';
    private const STYLE_TEXT = 1;
    private const STYLE_ACCOUNTING = 2;
    private const TEXT_COLUMNS = ['KODE ITEM', 'BARCODE'];
    private const PRICE_COLUMNS = ['HARGA MODAL', 'HARGA HET', 'HARGA JUAL', 'HARGA BENGKEL', 'HARGA LANGGANAN', 'HARGA DEALER'];

    /** Judul kolom template impor Data Master; dipakai juga oleh WarehouseController::importTemplate. */
    public static function headers(array $codes): array
    {
        return ['KODE ITEM', 'NAMA ITEM', 'JENIS', 'MERK', 'SPESIFIKASI', 'TIPE ITEM', 'SISTEM HPP',
            'STOK MINIMUM', 'PANTAU STOK', 'STATUS JUAL', 'PERSAMAAN', 'KATA KUNCI', 'JUDUL ITEM',
            'BARCODE', 'KEMASAN', ...array_map(fn($c) => "RAK {$c}", $codes),
            'HARGA MODAL', 'HARGA HET', 'HARGA JUAL', 'HARGA BENGKEL', 'HARGA LANGGANAN', 'HARGA DEALER',
            ...array_map(fn($c) => "STOK AWAL {$c}", $codes), 'LINK'];
    }

    /** @param array<string,int> $warehouses kode gudang (huruf besar) => id, hanya gudang aktif */
    public function build(array $warehouses): string
    {
        $codes = array_keys($warehouses);
        $headers = self::headers($codes);
        $col = array_flip($headers);
        $n = count($headers);
        $styles = []; // indeks kolom => id gaya
        foreach (self::TEXT_COLUMNS as $h) $styles[$col[$h]] = self::STYLE_TEXT;
        foreach (self::PRICE_COLUMNS as $h) $styles[$col[$h]] = self::STYLE_ACCOUNTING;
        ksort($styles);

        $sheetPath = tempnam(sys_get_temp_dir(), 'saldo_sheet_');
        $out = fopen($sheetPath, 'w');
        fwrite($out, '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">' . $this->colsXml($styles) . '<sheetData>');
        $r = 1;
        $this->writeRow($out, $r++, $headers);

        Product::query()->notBundle()->with(['details', 'barcodes', 'aliases', 'brand:id,name', 'category:id,name', 'racks.rack'])
            ->chunkById(500, function ($products) use ($out, &$r, $warehouses, $col, $n, $styles) {
                $ids = $products->pluck('id')->all();
                $stock = []; // [product_id][warehouse_id] => qty
                $cost = [];  // product_id => [sum qty, sum qty*unit_cost] semua gudang
                // unit_cost = dasar HPP; purchase_price hanya cadangan bila unit_cost kosong (sama seperti jalur FIFO)
                $rows = StockBatch::whereIn('product_id', $ids)->where('quantity_remaining', '>', 0)
                    ->selectRaw('product_id, warehouse_id, SUM(quantity_remaining) q, SUM(quantity_remaining * COALESCE(unit_cost, purchase_price, 0)) v')
                    ->groupBy('product_id', 'warehouse_id')->get();
                foreach ($rows as $b) {
                    $stock[$b->product_id][$b->warehouse_id] = (float) $b->q;
                    $cost[$b->product_id][0] = ($cost[$b->product_id][0] ?? 0) + (float) $b->q;
                    $cost[$b->product_id][1] = ($cost[$b->product_id][1] ?? 0) + (float) $b->v;
                }

                foreach ($products as $p) {
                    $type = ['service' => 'Jasa', 'non_inventory' => 'Non Inventaris'][$p->product_type] ?? 'Barang';
                    $isGoods = $type === 'Barang';
                    $modal = isset($cost[$p->id]) && $cost[$p->id][0] > 0
                        ? round($cost[$p->id][1] / $cost[$p->id][0], 6)
                        : (float) ($p->hpp ?? 0);

                    $details = $p->details->sortBy([['is_default', 'desc'], ['id', 'asc']])->values();
                    $detailIds = $details->pluck('id')->all();
                    $bcs = $p->barcodes->sortBy('id')->groupBy(fn($b) => in_array($b->product_detail_id, $detailIds) ? $b->product_detail_id : 0);
                    $title = fn($d) => VariantMatch::clean($d?->title) === '' ? $p->name : $d->title;
                    // satu baris per judul+kemasan (K218: dua baris sama akan saling menimpa saat diimpor; varian utama menang,
                    // barcode ikut digabung); tanpa varian tetap satu baris dari harga produk
                    $variants = $details->isEmpty() ? [[null]]
                        : $details->groupBy(fn($d) => VariantMatch::key($title($d), $d->kemasan))->values()->map->all()->all();

                    foreach ($variants as $i => $same) {
                        $d = $same[0];
                        $first = $i === 0;
                        $c = array_fill(0, $n, null);
                        $c[$col['KODE ITEM']] = $p->sku;
                        $c[$col['NAMA ITEM']] = $p->name;
                        $c[$col['JENIS']] = $p->category?->name ?? 'Umum';
                        $c[$col['MERK']] = $p->brand?->name;
                        $c[$col['TIPE ITEM']] = $type;
                        $c[$col['SISTEM HPP']] = 'lifo';
                        $c[$col['STOK MINIMUM']] = (int) $p->min_stock_threshold;
                        $c[$col['PANTAU STOK']] = $p->is_flagged_for_alert ? 'Ya' : 'Tidak';
                        $c[$col['STATUS JUAL']] = $p->is_sellable ? 'Dijual' : 'Tidak Dijual';
                        $c[$col['JUDUL ITEM']] = $title($d);
                        $c[$col['KEMASAN']] = $d?->kemasan;
                        $c[$col['BARCODE']] = implode(';', array_merge(
                            $d ? collect($same)->flatMap(fn($v) => ($bcs[$v->id] ?? collect())->pluck('barcode'))->all()
                                : ($bcs[0] ?? collect())->pluck('barcode')->all(),
                            $first && $d ? ($bcs[0] ?? collect())->pluck('barcode')->all() : []
                        )) ?: null;
                        $price = $first ? $p : $d; // K217: baris utama = harga kasir (produk), varian lain = harganya sendiri
                        $c[$col['HARGA JUAL']] = (float) $price->price_tier_1;
                        $c[$col['HARGA BENGKEL']] = (float) $price->price_tier_2;
                        $c[$col['HARGA LANGGANAN']] = (float) $price->price_tier_3;
                        $c[$col['HARGA DEALER']] = (float) $price->price_tier_4;
                        if ($first) { // kolom tingkat produk dibaca importer dari baris pertama saja
                            $c[$col['PERSAMAAN']] = $p->aliases->pluck('alias')->implode('; ') ?: null;
                            $c[$col['KATA KUNCI']] = $p->keywords;
                            $c[$col['SPESIFIKASI']] = $p->specification;
                            $c[$col['LINK']] = $p->link_url;
                            if ($modal > 0) $c[$col['HARGA MODAL']] = $modal;
                            if ($p->het_price !== null) $c[$col['HARGA HET']] = (float) $p->het_price;
                            foreach ($p->racks as $pr) {
                                $code = array_search($pr->warehouse_id, $warehouses, true);
                                if ($code !== false && $pr->rack) $c[$col["RAK {$code}"]] = $pr->rack->code;
                            }
                            if ($isGoods) {
                                foreach ($warehouses as $code => $wid) {
                                    $q = round($stock[$p->id][$wid] ?? 0, 4);
                                    if ($q > 0) $c[$col["STOK AWAL {$code}"]] = $q;
                                }
                            }
                        }
                        $this->writeRow($out, $r++, $c, $styles);
                    }
                }
            });

        fwrite($out, '</sheetData></worksheet>');
        fclose($out);

        $path = tempnam(sys_get_temp_dir(), 'saldo_awal_');
        $zip = new ZipArchive();
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Template" sheetId="1" r:id="rId1"/></sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>');
        $zip->addFromString('xl/styles.xml', $this->stylesXml());
        $zip->addFile($sheetPath, 'xl/worksheets/sheet1.xml');
        $zip->close();
        @unlink($sheetPath);

        return $path;
    }

    /** @param array<int,int> $styles indeks kolom => id gaya; hanya sel berisi nilai yang diberi gaya, header dan kolom lain polos */
    private function writeRow($out, int $r, array $cells, array $styles = []): void
    {
        $xml = "<row r=\"{$r}\">";
        foreach ($cells as $i => $v) {
            if ($v === null || $v === '') continue;
            $ref = $this->colName($i) . $r;
            $st = isset($styles[$i]) ? " s=\"{$styles[$i]}\"" : '';
            if (is_int($v) || is_float($v)) {
                $num = rtrim(rtrim(number_format($v, 6, '.', ''), '0'), '.');
                $xml .= "<c r=\"{$ref}\"{$st}><v>" . ($num === '' || $num === '-0' ? '0' : $num) . '</v></c>';
            } else {
                $s = htmlspecialchars(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', (string) $v), ENT_XML1 | ENT_QUOTES, 'UTF-8');
                $xml .= "<c r=\"{$ref}\"{$st} t=\"inlineStr\"><is><t xml:space=\"preserve\">{$s}</t></is></c>";
            }
        }
        fwrite($out, $xml . '</row>');
    }

    /** Lebar kolom + gaya bawaan kolom (sel kosong yang diisi pengguna ikut berformat). Kolom lain tanpa <col>. */
    private function colsXml(array $styles): string
    {
        $xml = '<cols>';
        foreach ($styles as $i => $st) {
            $idx = $i + 1;
            $w = $st === self::STYLE_ACCOUNTING ? 16 : 22;
            $xml .= "<col min=\"{$idx}\" max=\"{$idx}\" width=\"{$w}\" style=\"{$st}\" customWidth=\"1\"/>";
        }
        return $xml . '</cols>';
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

    private function colName(int $i): string
    {
        $s = '';
        for ($i++; $i > 0; $i = intdiv($i - 1, 26)) {
            $s = chr(65 + ($i - 1) % 26) . $s;
        }
        return $s;
    }
}
