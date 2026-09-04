<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductBarcode;
use App\Models\Unit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Fase 2 tahap 1 (item 13): product_details adalah skema paralel non-breaking.
 * RefreshDatabase sudah menjalankan migration create+backfill+FK di atas
 * database kosong, jadi untuk menguji backfill secara nyata, test ini me-rollback
 * ketiga migration tersebut, menaruh data "lama" (seolah sebelum migration
 * pernah jalan), lalu menjalankan up() lagi dan memverifikasi hasilnya.
 */
class ProductDetailBackfillTest extends TestCase
{
    use RefreshDatabase;

    private const CREATE_DETAILS_MIGRATION = '2026_08_31_000001_create_product_details_table.php';
    private const BACKFILL_MIGRATION = '2026_08_31_000002_backfill_default_product_details.php';
    private const BARCODE_FK_MIGRATION = '2026_08_31_000003_add_product_detail_id_to_product_barcodes_table.php';
    private const STOCK_FK_MIGRATION = '2026_09_05_000001_add_product_detail_id_to_stock_tables.php';

    private function loadMigration(string $filename): object
    {
        return require database_path('migrations/' . $filename);
    }

    public function test_backfill_creates_default_detail_for_every_product_and_moves_barcode_fk(): void
    {
        $barcodeFk = $this->loadMigration(self::BARCODE_FK_MIGRATION);
        $stockFk = $this->loadMigration(self::STOCK_FK_MIGRATION);
        $backfill = $this->loadMigration(self::BACKFILL_MIGRATION);
        $createDetails = $this->loadMigration(self::CREATE_DETAILS_MIGRATION);

        // Roll back to a state as if these migrations never ran.
        // Drop stockFk first: its FK back to product_details would otherwise prevent
        // dropping the product_details table below.
        $stockFk->down();
        $barcodeFk->down();
        $backfill->down();
        $createDetails->down();

        $this->assertFalse(Schema::hasTable('product_details'));
        $this->assertFalse(Schema::hasColumn('product_barcodes', 'product_detail_id'));
        $this->assertFalse(Schema::hasColumn('goods_receiving_items', 'product_detail_id'));
        $this->assertFalse(Schema::hasColumn('stock_batches', 'product_detail_id'));

        $category = Category::create(['name' => 'Oli Mesin']);
        $brand = Brand::create(['name' => 'Shell']);
        $unit = Unit::create(['name' => 'Pcs', 'abbreviation' => 'pcs']);

        $withBarcode = Product::create([
            'sku' => 'SKU-VARIAN-A1',
            'name' => 'Barang A - Varian a1',
            'category_id' => $category->id,
            'brand_id' => $brand->id,
            'base_unit_id' => $unit->id,
            'product_type' => 'product',
            'price_tier_1' => 100000,
            'price_tier_2' => 95000,
            'price_tier_3' => 90000,
            'price_tier_4' => 85000,
        ]);
        $withBarcode->hpp = 70000;
        $withBarcode->save();

        // Legacy row: product_id only, exactly how it looked before this phase.
        DB::table('product_barcodes')->insert([
            'product_id' => $withBarcode->id,
            'barcode' => '8991234567890',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $withoutBarcode = Product::create([
            'sku' => 'SKU-NO-BARCODE',
            'name' => 'Barang Tanpa Barcode',
            'category_id' => $category->id,
            'brand_id' => $brand->id,
            'base_unit_id' => $unit->id,
            'product_type' => 'product',
        ]);

        // Now run the migrations forward, exactly as they would on a real deploy.
        // Order matters: createDetails+backfill first (table + default rows),
        // then the FK migrations that backfill those rows.
        $createDetails->up();
        $backfill->up();
        $barcodeFk->up();
        $stockFk->up();

        $this->assertSame(2, DB::table('product_details')->count());

        $detailA = DB::table('product_details')->where('product_id', $withBarcode->id)->first();
        $this->assertNotNull($detailA);
        $this->assertTrue((bool) $detailA->is_default);
        $this->assertEquals(100000, $detailA->price_tier_1);
        $this->assertEquals(85000, $detailA->price_tier_4);
        $this->assertSame($withBarcode->fresh()->hpp_encrypted, $detailA->hpp_encrypted);

        $detailB = DB::table('product_details')->where('product_id', $withoutBarcode->id)->first();
        $this->assertNotNull($detailB, 'Product without any barcode must still get a default detail row.');

        // No orphan barcodes: every row must resolve to a product_detail_id.
        $orphanCount = DB::table('product_barcodes')->whereNull('product_detail_id')->count();
        $this->assertSame(0, $orphanCount);

        $barcodeRow = DB::table('product_barcodes')->where('product_id', $withBarcode->id)->first();
        $this->assertSame($detailA->id, $barcodeRow->product_detail_id);

        // Existing product_id-based relation must still work untouched.
        $this->assertTrue($withBarcode->barcodes()->where('barcode', '8991234567890')->exists());

        // Rollback must be clean. Reverse of the forward order: drop the FK
        // migrations that point at product_details first, so the table itself
        // can be dropped without "Cannot drop table ... referenced by FK" error.
        $stockFk->down();
        $barcodeFk->down();
        $backfill->down();
        $createDetails->down();

        $this->assertFalse(Schema::hasTable('product_details'));
        $this->assertFalse(Schema::hasColumn('product_barcodes', 'product_detail_id'));
        $this->assertFalse(Schema::hasColumn('goods_receiving_items', 'product_detail_id'));
        $this->assertFalse(Schema::hasColumn('stock_batches', 'product_detail_id'));
        $this->assertSame(2, Product::count(), 'Rollback must not touch products data.');
        $this->assertSame(1, DB::table('product_barcodes')->count(), 'Rollback must not touch product_barcodes data.');
    }

    public function test_product_barcode_can_still_be_created_via_legacy_relation_after_migration(): void
    {
        $category = Category::create(['name' => 'Oli Mesin']);
        $brand = Brand::create(['name' => 'Shell']);
        $unit = Unit::create(['name' => 'Pcs', 'abbreviation' => 'pcs']);

        $product = Product::create([
            'sku' => 'SKU-LEGACY-01',
            'name' => 'Barang Legacy',
            'category_id' => $category->id,
            'brand_id' => $brand->id,
            'base_unit_id' => $unit->id,
            'product_type' => 'product',
        ]);

        $barcode = $product->barcodes()->create(['barcode' => '8999999999999']);

        $this->assertInstanceOf(ProductBarcode::class, $barcode);
        $this->assertSame($product->id, $barcode->product_id);
        $this->assertNull($barcode->product_detail_id, 'New barcodes are not auto-linked to a detail in this phase.');
    }
}
