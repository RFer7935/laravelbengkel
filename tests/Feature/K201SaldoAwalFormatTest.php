<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Entity;
use App\Models\Product;
use App\Models\ProductBarcode;
use App\Models\ProductDetail;
use App\Models\Role;
use App\Models\StockBatch;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use ZipArchive;

/** K201: "Ekspor untuk Saldo Awal" berformat seperti Laporan Stok (K164): harga akuntansi (41), KODE ITEM/BARCODE teks (49), nilai sel tak berubah. */
class K201SaldoAwalFormatTest extends TestCase
{
    use RefreshDatabase;

    private const NS = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';

    public function test_export_has_accounting_price_columns_and_text_code_columns_with_raw_values(): void
    {
        $this->seed(RoleSeeder::class);
        $this->actingAs(User::create(['name' => 'adm201', 'username' => 'adm201', 'email' => 'adm201@test.local',
            'password' => bcrypt('password123'), 'role_id' => Role::where('name', 'super_admin')->first()->id, 'is_active' => true]));
        $cat = Category::create(['name' => 'Sparepart', 'description' => 'Sparepart']);
        $pcs = Unit::create(['name' => 'Pcs', 'abbreviation' => 'Pcs']);
        $e = Entity::create(['name' => 'Billy', 'is_active' => true]);
        $w = Warehouse::create(['entity_id' => $e->id, 'name' => 'Billy', 'code' => 'ZF-A', 'is_active' => true]);

        $p = Product::create(['sku' => '000123', 'name' => 'Busi', 'category_id' => $cat->id, 'base_unit_id' => $pcs->id, 'product_type' => 'product',
            'hpp_method' => 'lifo', 'price_tier_1' => 1170000, 'price_tier_2' => 24000, 'price_tier_3' => 23000, 'price_tier_4' => 22000, 'het_price' => 30000]);
        $d = ProductDetail::create(['product_id' => $p->id, 'is_default' => true, 'title' => 'Busi', 'price_tier_1' => 1170000, 'price_tier_2' => 24000, 'price_tier_3' => 23000, 'price_tier_4' => 22000]);
        ProductBarcode::create(['product_id' => $p->id, 'product_detail_id' => $d->id, 'barcode' => '0891111111111']);
        foreach ([[3, 1000], [4, 1111]] as [$q, $cost]) { // rata-rata 7444/7 = 1063.428571
            StockBatch::create(['product_id' => $p->id, 'entity_id' => Entity::opening()->id, 'warehouse_id' => $w->id, 'unit_id' => $pcs->id,
                'purchase_price' => $cost, 'unit_cost' => $cost, 'quantity_received' => $q, 'quantity_remaining' => $q, 'received_at' => now()]);
        }

        $path = $this->get(route('warehouse.export-saldo-awal'))->assertOk()->baseResponse->getFile()->getPathname();
        $zip = new ZipArchive();
        $this->assertTrue($zip->open($path));
        $styles = simplexml_load_string($zip->getFromName('xl/styles.xml'));
        $sheet = simplexml_load_string($zip->getFromName('xl/worksheets/sheet1.xml'));
        $this->assertStringContainsString('/xl/styles.xml', $zip->getFromName('[Content_Types].xml'));
        $this->assertStringContainsString('styles.xml', $zip->getFromName('xl/_rels/workbook.xml.rels'));
        $zip->close();

        $styles->registerXPathNamespace('m', self::NS);
        $sheet->registerXPathNamespace('m', self::NS);
        $this->assertCount(1, $styles->xpath('//m:numFmt[@numFmtId="41"]'));
        $this->assertSame('49', (string) $styles->xpath('//m:cellXfs/m:xf')[1]['numFmtId']);
        $this->assertSame('41', (string) $styles->xpath('//m:cellXfs/m:xf')[2]['numFmtId']);

        $head = []; // judul => huruf kolom
        foreach ($sheet->xpath('//m:row[@r="1"]/m:c') as $c) {
            $head[(string) $c->is->t] = preg_replace('/\d+/', '', (string) $c['r']);
        }
        $cell = fn (string $h) => $sheet->xpath('//m:c[@r="' . $head[$h] . '2"]')[0];

        foreach (['HARGA MODAL', 'HARGA HET', 'HARGA JUAL', 'HARGA BENGKEL', 'HARGA LANGGANAN', 'HARGA DEALER'] as $h) {
            $this->assertSame('2', (string) $cell($h)['s'], $h);
        }
        foreach (['KODE ITEM', 'BARCODE'] as $h) {
            $this->assertSame('1', (string) $cell($h)['s'], $h);
        }
        foreach (['NAMA ITEM', 'STOK MINIMUM', 'STOK AWAL ZF-A'] as $h) {
            $this->assertNull($cell($h)['s'], "$h tetap polos");
        }
        // nilai tidak berubah: modal tetap 6 desimal, kode berawalan nol tetap string
        $this->assertSame('1063.428571', (string) $cell('HARGA MODAL')->v);
        $this->assertSame('1170000', (string) $cell('HARGA JUAL')->v);
        $this->assertSame('000123', (string) $cell('KODE ITEM')->is->t);
        $this->assertSame('0891111111111', (string) $cell('BARCODE')->is->t);
        // lebar + gaya bawaan kolom harga
        $this->assertSame('2', (string) $sheet->xpath('//m:col[@min="' . (\PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($head['HARGA MODAL'])) . '"]')[0]['style']);

        // pembaca importer (nilai mentah): angka tetap angka, kode/barcode tetap teks
        $rows = \PhpOffice\PhpSpreadsheet\IOFactory::load($path)->getSheet(0)->toArray(null, true, false, false);
        $h = array_flip($rows[0]);
        $this->assertEqualsWithDelta(1063.428571, $rows[1][$h['HARGA MODAL']], 0.0000001);
        $this->assertSame('000123', (string) $rows[1][$h['KODE ITEM']]);
        $this->assertSame('0891111111111', (string) $rows[1][$h['BARCODE']]);
    }
}
