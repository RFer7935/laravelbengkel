<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Entity;
use App\Models\Product;
use App\Models\Role;
use App\Models\StockBatch;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Testing\File;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

/** K209: kolom PANTAU STOK (is_flagged_for_alert) di ekspor, template, dan impor Data Master. */
class K209PantauStokExcelTest extends TestCase
{
    use RefreshDatabase;

    private const HEADER = 'KODE ITEM;NAMA ITEM;JENIS;TIPE ITEM;SISTEM HPP;STOK MINIMUM;HARGA JUAL';

    private Category $cat;
    private Unit $pcs;
    private Warehouse $wh;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->actingAs(User::create(['name' => 'adm209', 'username' => 'adm209', 'email' => 'adm209@test.local',
            'password' => bcrypt('password123'), 'role_id' => Role::where('name', 'super_admin')->first()->id, 'is_active' => true]));
        $this->cat = Category::create(['name' => 'Sparepart', 'description' => 'Sparepart']);
        $this->pcs = Unit::create(['name' => 'Pcs', 'abbreviation' => 'Pcs']);
        $e = Entity::create(['name' => 'Billy', 'is_active' => true]);
        $this->wh = Warehouse::create(['entity_id' => $e->id, 'name' => 'Billy', 'code' => 'ZK-A', 'is_active' => true]);
    }

    private function product(string $sku, bool $pantau): Product
    {
        return Product::create(['sku' => $sku, 'name' => "Nama $sku", 'category_id' => $this->cat->id, 'base_unit_id' => $this->pcs->id,
            'product_type' => 'product', 'hpp_method' => 'lifo', 'price_tier_1' => 25000, 'min_stock_threshold' => 7,
            'is_flagged_for_alert' => $pantau]);
    }

    private function import(string $name, string $content): \Illuminate\Testing\TestResponse
    {
        $prev = $this->postJson('/api/warehouse/import-excel-preview', ['file' => File::createWithContent($name, $content)])->assertOk();
        $this->postJson('/api/warehouse/import-excel', ['import_token' => $prev->json('import_token')])
            ->assertOk()->assertJsonPath('summary.gagal', 0);
        return $prev;
    }

    private function csv(array $rows, bool $withColumn = true): string
    {
        return self::HEADER . ($withColumn ? ';PANTAU STOK' : '') . "\n" . implode("\n", $rows) . "\n";
    }

    private function row(string $sku, ?string $pantau = null): string
    {
        return "$sku;Nama $sku;Sparepart;Barang;lifo;7;25000" . ($pantau === null ? '' : ";$pantau");
    }

    private function flag(string $sku): bool
    {
        return (bool) Product::where('sku', $sku)->firstOrFail()->is_flagged_for_alert;
    }

    public function test_export_and_template_have_column_and_round_trip_keeps_flags(): void
    {
        $this->product('ON', true);
        $this->product('OFF', false);

        $res = $this->get(route('warehouse.export-saldo-awal'))->assertOk();
        $path = $res->baseResponse->getFile()->getPathname();
        $xlsx = file_get_contents($path);
        $rows = IOFactory::load($path)->getSheet(0)->toArray();
        $h = array_flip($rows[0]);
        $this->assertSame($h['STOK MINIMUM'] + 1, $h['PANTAU STOK']);
        $byKode = array_column($rows, $h['PANTAU STOK'], $h['KODE ITEM']);
        $this->assertSame('Ya', $byKode['ON']);
        $this->assertSame('Tidak', $byKode['OFF']);

        $this->import('saldo.xlsx', $xlsx);
        $this->assertTrue($this->flag('ON'));
        $this->assertFalse($this->flag('OFF'));

        $tpl = $this->get(route('warehouse.import-template'))->assertOk();
        $t = IOFactory::load($tpl->baseResponse->getFile()->getPathname())->getSheet(0)->toArray();
        $th = array_flip($t[0]);
        $this->assertSame('Ya', $t[1][$th['PANTAU STOK']]);
        $this->assertSame('Dijual', $t[1][$th['STATUS JUAL']]);
    }

    public function test_import_changes_existing_flag_and_nothing_else(): void
    {
        $p = $this->product('ON', true);
        $this->product('OFF', false);
        StockBatch::create(['product_id' => $p->id, 'entity_id' => Entity::opening()->id, 'warehouse_id' => $this->wh->id,
            'unit_id' => $this->pcs->id, 'purchase_price' => 1000, 'unit_cost' => 1000, 'quantity_received' => 9, 'quantity_remaining' => 9, 'received_at' => now()]);

        $this->import('a.csv', $this->csv([$this->row('ON', 'TIDAK'), $this->row('OFF', 'y')]));

        $this->assertFalse($this->flag('ON'));
        $this->assertTrue($this->flag('OFF'));
        $p->refresh();
        $this->assertSame(7, (int) $p->min_stock_threshold);
        $this->assertEqualsWithDelta(25000, (float) $p->price_tier_1, 0.0001);
        $this->assertEqualsWithDelta(9, (float) StockBatch::where('product_id', $p->id)->sum('quantity_remaining'), 0.0001);
    }

    public function test_missing_column_or_empty_cell_keeps_flag_and_new_product_defaults_true(): void
    {
        $this->product('ON', true);
        $this->product('OFF', false);

        $this->import('a.csv', $this->csv([$this->row('ON'), $this->row('OFF'), $this->row('NEW1')], false));
        $this->assertTrue($this->flag('ON'));
        $this->assertFalse($this->flag('OFF'));
        $this->assertTrue($this->flag('NEW1'));

        $this->import('b.csv', $this->csv([$this->row('ON', ''), $this->row('OFF', ''), $this->row('NEW2', ''), $this->row('NEW3', 'Nonaktif')]));
        $this->assertTrue($this->flag('ON'));
        $this->assertFalse($this->flag('OFF'));
        $this->assertTrue($this->flag('NEW2'));
        $this->assertFalse($this->flag('NEW3'));
    }

    public function test_excel_boolean_false_cell_is_read(): void
    {
        $this->product('ON', true);
        $book = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $book->getActiveSheet()->fromArray([explode(';', self::HEADER . ';PANTAU STOK'),
            ['ON', 'Nama ON', 'Sparepart', 'Barang', 'lifo', 7, 25000, false]], null, 'A1', true);
        $path = tempnam(sys_get_temp_dir(), 'k209_');
        (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($book))->save($path);

        $this->import('c.xlsx', file_get_contents($path));
        $this->assertFalse($this->flag('ON'));
    }

    public function test_bad_value_is_reported_and_flag_kept(): void
    {
        $this->product('OFF', false);
        $prev = $this->import('a.csv', $this->csv([$this->row('OFF', 'mungkin')]));

        $m = collect($prev->json('masalah'))->firstWhere('kolom', 'pantau_stok');
        $this->assertStringContainsString("baris 2: 'mungkin'", $m['pesan']);
        $this->assertFalse($m['fatal']);
        $this->assertFalse($this->flag('OFF'));
    }
}
