<?php

namespace Tests\Feature;

use App\Models\Product;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Testing\File;
use Tests\TestCase;

/** Import master produk: KODE ITEM kosong dibuatkan kode otomatis. */
class ImportKodeOtomatisTest extends TestCase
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

    private function csv(array $rows): File
    {
        return File::createWithContent('t.csv', self::HEADER . "\n" . implode("\n", $rows) . "\n")->mimeType('text/plain');
    }

    private function row(string $kode, string $nama, string $barcode): string
    {
        return "$kode;$nama;Sparepart;;product;fifo;1;dijual;;;$nama;$barcode;Pcs;5000;10000;8000;7000";
    }

    public function test_blank_kode_gets_generated_sku_and_preview_counts_it(): void
    {
        $rows = [$this->row('', 'Oli A', '111')];

        $preview = $this->postJson('/api/warehouse/import-excel-preview', ['file' => $this->csv($rows)]);
        $preview->assertOk()->assertJsonPath('kode_otomatis', 1)->assertJsonPath('produk_baru', 1);

        $this->postJson('/api/warehouse/import-excel', ['file' => $this->csv($rows)])->assertOk();
        $this->assertMatchesRegularExpression('/^SKU-[A-Z0-9]+$/', Product::where('name', 'Oli A')->value('sku'));
    }

    public function test_consecutive_blank_rows_with_same_name_are_variants_of_one_product(): void
    {
        $rows = [$this->row('', 'Oli B', '121'), $this->row('', 'Oli B', '122'), $this->row('', 'Oli C', '123')];

        $this->postJson('/api/warehouse/import-excel', ['file' => $this->csv($rows)])->assertOk();

        $this->assertSame(1, Product::where('name', 'Oli B')->count());
        $this->assertSame(2, Product::where('name', 'Oli B')->first()->barcodes()->count());
        $this->assertSame(1, Product::where('name', 'Oli C')->count());
    }

    public function test_explicit_kode_is_untouched(): void
    {
        $this->postJson('/api/warehouse/import-excel', ['file' => $this->csv([$this->row('MANUAL-1', 'Oli D', '131')])])->assertOk();

        $this->assertNotNull(Product::where('sku', 'MANUAL-1')->first());
    }

    public function test_blank_kode_and_blank_name_stays_fatal(): void
    {
        $this->postJson('/api/warehouse/import-excel', ['file' => $this->csv([$this->row('', '', '141')])])
            ->assertStatus(422);
    }
}
