<?php

namespace Tests\Feature;

use App\Models\Product;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Testing\File;
use Tests\TestCase;

/** K51: TIPE ITEM SRV/INV menentukan Jasa/Barang saat impor + perintah jasa-dari-csv. */
class K51JasaImportTest extends TestCase
{
    use RefreshDatabase;

    private const HEADER = 'KODE ITEM;NAMA ITEM;JENIS;MERK;TIPE ITEM;SISTEM HPP;STOK MINIMUM;STATUS JUAL;PERSAMAAN;KATA KUNCI;JUDUL ITEM;BARCODE;KEMASAN;HARGA MODAL;HARGA HET;HARGA JUAL;HARGA LANGGANAN';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $role = \App\Models\Role::where('name', 'super_admin')->first();
        $this->actingAs(\App\Models\User::create([
            'name' => 'Test Admin', 'username' => 'test_admin', 'email' => 'test@test.local',
            'password' => bcrypt('password123'), 'role_id' => $role->id, 'is_active' => true,
        ]));
        \App\Models\Category::create(['name' => 'Sparepart', 'description' => 'Sparepart']);
        \App\Models\Unit::create(['name' => 'Pcs', 'abbreviation' => 'Pcs']);
    }

    private function body(array $rows): string
    {
        return self::HEADER . "\n" . implode("\n", $rows) . "\n";
    }

    private function csv(array $rows): File
    {
        return File::createWithContent('t.csv', $this->body($rows))->mimeType('text/plain');
    }

    private function row(string $kode, string $nama, string $tipe): string
    {
        return "$kode;$nama;Sparepart;;$tipe;fifo;1;dijual;;;$nama;;Pcs;0;0;5000;0";
    }

    public function test_tipe_item_mapping_and_preview_counts(): void
    {
        $rows = [$this->row('A1', 'Oli', 'INV'), $this->row('A2', 'Ganti Oli', 'SRV'), $this->row('A3', 'Servis', 'Jasa'),
            $this->row('A4', 'Kampas', ''), $this->row('A5', 'Busi', 'Barang')];

        $this->postJson('/api/warehouse/import-excel-preview', ['file' => $this->csv($rows)])
            ->assertOk()->assertJsonPath('jumlah_barang', 3)->assertJsonPath('jumlah_jasa', 2);

        $this->postJson('/api/warehouse/import-excel', ['file' => $this->csv($rows)])->assertOk();
        $this->assertSame('product', Product::where('sku', 'A1')->value('product_type'));
        $this->assertSame('service', Product::where('sku', 'A2')->value('product_type'));
        $this->assertSame('service', Product::where('sku', 'A3')->value('product_type'));
        $this->assertSame('product', Product::where('sku', 'A4')->value('product_type'));
        $this->assertSame('product', Product::where('sku', 'A5')->value('product_type'));
    }

    public function test_reimport_updates_type_of_existing_product(): void
    {
        $this->postJson('/api/warehouse/import-excel', ['file' => $this->csv([$this->row('B1', 'Pasang Rantai', 'INV')])])->assertOk();
        $this->assertSame('product', Product::where('sku', 'B1')->value('product_type'));

        $this->postJson('/api/warehouse/import-excel', ['file' => $this->csv([$this->row('B1', 'Pasang Rantai', 'SRV')])])->assertOk();
        $this->assertSame('service', Product::where('sku', 'B1')->value('product_type'));
    }

    public function test_command_dry_run_then_apply(): void
    {
        $this->postJson('/api/warehouse/import-excel', ['file' => $this->csv([
            $this->row('C1', 'Amplas', 'INV'), $this->row('C2', 'Oli', 'INV')])])->assertOk();
        $path = tempnam(sys_get_temp_dir(), 'srv') . '.csv';
        file_put_contents($path, $this->body([$this->row('C1', 'Amplas', 'SRV'), $this->row('C2', 'Oli', 'INV'), $this->row('C9', 'Tak Ada', 'SRV')]));

        $this->artisan('app:jasa-dari-csv', ['file' => $path])->expectsOutputToContain('DRY-RUN: baris SRV 2, cocok 1')->assertSuccessful();
        $this->assertSame('product', Product::where('sku', 'C1')->value('product_type'));

        $this->artisan('app:jasa-dari-csv', ['file' => $path, '--apply' => true])->expectsOutputToContain('diubah jadi jasa 1')->assertSuccessful();
        $this->assertSame('service', Product::where('sku', 'C1')->value('product_type'));
        $this->assertSame('product', Product::where('sku', 'C2')->value('product_type'));
        unlink($path);
    }

    public function test_product_form_saves_type(): void
    {
        $cat = \App\Models\Category::first()->id;
        $unit = \App\Models\Unit::first()->id;
        $this->postJson('/api/products', ['name' => 'Jasa Bubut', 'category_id' => $cat, 'base_unit_id' => $unit, 'product_type' => 'service',
            'price_tier_1' => 50000, 'price_tier_2' => 0, 'price_tier_3' => 0, 'price_tier_4' => 0, 'racks' => []])->assertCreated();
        $this->assertSame('service', Product::where('name', 'Jasa Bubut')->value('product_type'));
    }
}
