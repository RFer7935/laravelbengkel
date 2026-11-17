<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\ProductBarcode;
use App\Models\ProductDetail;
use App\Models\Category;
use App\Models\Brand;
use App\Models\Unit;
use App\Models\Entity;
use App\Models\StockBatch;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Testing\File;
use Tests\TestCase;

/**
 * K30: CSV prices in Indonesian format must not be read 1000x too small.
 */
class K30CsvIndonesianNumberTest extends TestCase
{
    use RefreshDatabase;

    protected $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);

        $adminRole = \App\Models\Role::where('name', 'super_admin')->first();
        $this->user = \App\Models\User::create([
            'name' => 'Test Admin',
            'username' => 'test_admin',
            'email' => 'test@test.local',
            'password' => bcrypt('password123'),
            'role_id' => $adminRole->id,
            'is_active' => true,
        ]);

        \App\Models\Category::create(['name' => 'Sparepart', 'description' => 'Sparepart']);
        \App\Models\Brand::create(['name' => 'Honda']);
        \App\Models\Unit::create(['name' => 'Pcs', 'abbreviation' => 'Pcs']);
    }

    private const HEADER = 'KODE ITEM;NAMA ITEM;JENIS;MERK;TIPE ITEM;SISTEM HPP;STOK MINIMUM;STATUS JUAL;PERSAMAAN;KATA KUNCI;JUDUL ITEM;BARCODE;KEMASAN;HARGA MODAL;HARGA HET;HARGA JUAL;HARGA BENGKEL;HARGA LANGGANAN;HARGA DEALER';

    private function cp1252Csv(): string
    {
        $rows = [
            "K30-A;KOPLING CAF\xE9;Sparepart;Honda;INV;FIFO;;;\"alias satu\nalias dua\";;;111;;0;102.120;120.000;;;",
            "K30-B;BUSI MAHAL;Sparepart;Honda;INV;FIFO;;;;;;222;;0;27,5;1.234.567;;;",
        ];
        return self::HEADER . "\r\n" . implode("\r\n", $rows) . "\r\n";
    }

    public function test_cp1252_semicolon_csv_keeps_indonesian_numbers(): void
    {
        $this->actingAs($this->user);
        $file = File::createWithContent('master.csv', $this->cp1252Csv())->mimeType('text/csv');

        $this->postJson('/api/warehouse/import-excel', ['file' => $file])->assertOk();

        $a = Product::where('sku', 'K30-A')->first();
        $this->assertNotNull($a);
        $this->assertSame("KOPLING CAF\u{E9}", $a->name);
        $this->assertEquals(102120, $a->het_price);
        $this->assertEquals(120000, $a->price_tier_1);
        $this->assertEqualsCanonicalizing(['alias satu', 'alias dua'], $a->aliases()->pluck('alias')->all());

        $b = Product::where('sku', 'K30-B')->first();
        $this->assertEquals(27.5, $b->het_price);
        $this->assertEquals(1234567, $b->price_tier_1);
    }

    public function test_comma_utf8_csv_with_bom_still_works(): void
    {
        $this->actingAs($this->user);
        $csv = "\xEF\xBB\xBF" . str_replace(';', ',', self::HEADER) . "\n"
            . 'K30-C,Oli,Sparepart,Honda,INV,FIFO,,,,,,333,,0,10000,15000,,,' . "\n";
        $file = File::createWithContent('master.csv', $csv)->mimeType('text/plain');

        $this->postJson('/api/warehouse/import-excel', ['file' => $file])->assertOk();

        $c = Product::where('sku', 'K30-C')->first();
        $this->assertNotNull($c);
        $this->assertEquals(15000, $c->price_tier_1);
    }

    public function test_preview_then_import_via_token_works_with_compressed_cache(): void
    {
        $this->actingAs($this->user);
        $file = File::createWithContent('master.csv', $this->cp1252Csv())->mimeType('text/csv');

        $token = $this->postJson('/api/warehouse/import-excel-preview', ['file' => $file])
            ->assertOk()->json('import_token');
        $this->assertNotEmpty($token);

        $this->postJson('/api/warehouse/import-excel', ['import_token' => $token])->assertOk();
        $this->assertEquals(120000, Product::where('sku', 'K30-A')->first()->price_tier_1);

        $this->postJson('/api/warehouse/import-excel', ['import_token' => 'tidak-ada'])->assertStatus(422);
    }
}
