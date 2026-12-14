<?php

namespace Tests\Feature\Regresi;

use App\Models\Category;
use App\Models\Entity;
use App\Models\Product;
use App\Models\ProductBarcode;
use App\Models\Role;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Support\CsvExcel;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** K146: CSV ekspor harus rapi di Excel Indonesia: BOM, pemisah `;`, kutip bila perlu, angka polos, barcode panjang jadi teks. */
class RegresiBCsvExcelTest extends TestCase
{
    use RefreshDatabase;

    public function test_stock_report_csv_is_bom_semicolon_quoted_and_plain_numbers(): void
    {
        $this->seed(RoleSeeder::class);
        $e = Entity::firstOrCreate(['name' => 'Toko Utama']);
        Warehouse::create(['entity_id' => $e->id, 'name' => 'Gudang A', 'code' => 'GA']);
        $p = Product::create([
            'name' => 'Oli; Spesial "X"', 'sku' => '0123',
            'category_id' => Category::firstOrCreate(['name' => 'Sparepart'])->id,
            'base_unit_id' => Unit::firstOrCreate(['name' => 'Pcs'], ['abbreviation' => 'pcs'])->id,
            'price_tier_1' => 171000, 'price_tier_2' => 171000, 'product_type' => 'product',
        ]);
        ProductBarcode::create(['product_id' => $p->id, 'barcode' => '8991234567890']);
        $admin = User::factory()->create(['role_id' => Role::where('name', 'super_admin')->first()->id, 'is_active' => true]);

        $csv = $this->actingAs($admin)->get('/api/warehouse/stock-report-csv')->assertOk()->streamedContent();

        $this->assertStringStartsWith("\xEF\xBB\xBF" . 'SKU;Barcode;Nama Produk;Kategori;', $csv);
        $row = explode("\n", trim($csv))[1];
        $this->assertStringContainsString('"Oli; Spesial ""X"""', $row);
        $this->assertStringContainsString(';171000;', $row);          // angka polos, tanpa pemisah ribuan / .00
        $this->assertStringNotContainsString('171.000', $row);
        $this->assertStringStartsWith('="0123";="8991234567890";', $row); // tak jadi 8,99E+12 / kehilangan nol depan
    }

    public function test_import_template_csv_uses_helper_and_unit_rules(): void
    {
        $this->seed(RoleSeeder::class);
        $admin = User::factory()->create(['role_id' => Role::where('name', 'super_admin')->first()->id, 'is_active' => true]);
        $csv = $this->actingAs($admin)->get(route('warehouse.import-template', ['format' => 'csv']))->assertOk()->getContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString(';', explode("\n", $csv)[0]);

        $this->assertSame("a;\"b;c\";1500;1500,5;;\n", CsvExcel::line(['a', 'b;c', 1500.0, 1500.5, null, '']));
        $this->assertSame("15000\n", CsvExcel::line(['15000.00']));
        $this->assertSame("=\"8991234567890\";=\"0123\";123;plain\n", CsvExcel::line(['8991234567890', '0123', '123', 'plain'], [0, 1, 2]));
    }
}
