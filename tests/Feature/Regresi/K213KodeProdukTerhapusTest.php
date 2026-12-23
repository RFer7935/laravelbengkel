<?php

namespace Tests\Feature\Regresi;

use App\Models\Product;
use App\Models\User;
use Illuminate\Http\Testing\File;
use Illuminate\Support\Facades\DB;
use Tests\Feature\K26SellFromLocationTest;

/** K213: produk yang sudah dihapus tidak lagi menahan barcode & kode itemnya. */
class K213KodeProdukTerhapusTest extends K26SellFromLocationTest
{
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->user('super_admin', null);
        $this->actingAs($this->admin);
    }

    private function coded(string $sku, string $barcode, array $stock = []): Product
    {
        $p = $this->product($stock);
        $p->update(['sku' => $sku]);
        $p->barcodes()->create(['barcode' => $barcode]);

        return $p;
    }

    private function payload(Product $like, array $extra): array
    {
        return $extra + [
            'name' => 'Baru', 'category_id' => $like->category_id, 'base_unit_id' => $like->base_unit_id, 'product_type' => 'product',
            'price_tier_1' => 1, 'price_tier_2' => 0, 'price_tier_3' => 0, 'price_tier_4' => 0,
        ];
    }

    private function rawCodes(int $id): array
    {
        return [
            DB::table('products')->where('id', $id)->value('sku'),
            DB::table('product_barcodes')->where('product_id', $id)->orderBy('id')->pluck('barcode')->all(),
        ];
    }

    public function test_deleted_product_releases_sku_and_barcode(): void
    {
        $old = $this->coded('KODE-1', 'BC-1');
        $this->deleteJson("/api/products/{$old->id}")->assertOk();

        $this->assertSame(["KODE-1~dihapus-{$old->id}", ["BC-1~dihapus-{$old->id}"]], $this->rawCodes($old->id));
        $this->assertSame('KODE-1', Product::withTrashed()->find($old->id)->sku);

        $this->postJson('/api/products', $this->payload($old, ['sku' => 'KODE-1', 'barcodes' => ['BC-1']]))->assertSuccessful();
    }

    public function test_released_codes_can_be_given_to_another_product(): void
    {
        $old = $this->coded('KODE-2', 'BC-2');
        $old->barcodes()->create(['barcode' => 'BC-2B']);
        $other = $this->coded('LAIN-2', 'BC-LAIN');
        $this->deleteJson("/api/products/{$old->id}")->assertOk();

        $this->putJson("/api/products/{$other->id}", ['sku' => 'KODE-2', 'barcodes' => ['BC-2']])->assertOk();
        $this->postJson("/api/products/{$other->id}/barcodes", ['barcode' => 'BC-2B'])->assertStatus(201);
    }

    public function test_live_codes_are_still_refused(): void
    {
        $live = $this->coded('KODE-3', 'BC-3');
        $other = $this->coded('LAIN-3', 'BC-LAIN-3');

        $this->postJson('/api/products', $this->payload($live, ['sku' => 'KODE-3']))->assertStatus(422)->assertJsonValidationErrors('sku');
        $this->postJson('/api/products', $this->payload($live, ['barcodes' => ['BC-3']]))->assertStatus(422)->assertJsonValidationErrors('barcodes.0');
        $this->postJson("/api/products/{$other->id}/barcodes", ['barcode' => 'BC-3'])->assertStatus(422);
    }

    public function test_emptying_barcodes_from_formdata_releases_them(): void
    {
        $p = $this->coded('KODE-4', 'BC-4');

        $this->post("/api/products/{$p->id}", ['_method' => 'PUT', 'barcodes' => ''], ['Accept' => 'application/json'])->assertOk();

        $this->assertSame(0, $p->barcodes()->count());
    }

    public function test_deleting_a_bundle_releases_its_codes(): void
    {
        $part = $this->coded('KOMP-5', 'BC-KOMP-5');
        $body = ['name' => 'Paket', 'sku' => 'PKT-5', 'category_id' => $part->category_id, 'components' => [['product_id' => $part->id, 'quantity' => 1]]];
        $id = $this->postJson('/api/bundles', $body)->assertCreated()->json('id');
        $product = Product::where('sku', 'PKT-5')->firstOrFail();
        $product->barcodes()->create(['barcode' => 'BC-PKT-5']);

        $this->deleteJson("/api/bundles/{$id}")->assertOk();

        $this->assertSame(["PKT-5~dihapus-{$product->id}", ["BC-PKT-5~dihapus-{$product->id}"]], $this->rawCodes($product->id));
        $this->postJson('/api/bundles', $body)->assertCreated();
        $this->assertSame(['KOMP-5', ['BC-KOMP-5']], $this->rawCodes($part->id));
    }

    public function test_excel_import_creates_a_new_product_for_released_codes(): void
    {
        $old = $this->coded('KODE-6', 'BC-6');
        $blank = $this->coded('KODE-7', 'BC-7');
        $this->deleteJson("/api/products/{$old->id}")->assertOk();
        $this->deleteJson("/api/products/{$blank->id}")->assertOk();

        $csv = "KODE ITEM;NAMA ITEM;JENIS;MERK;TIPE ITEM;SISTEM HPP;STOK MINIMUM;STATUS JUAL;PERSAMAAN;KATA KUNCI;JUDUL ITEM;BARCODE;KEMASAN;HARGA MODAL;HARGA HET;HARGA JUAL;HARGA LANGGANAN\n"
            . "KODE-6;Impor Enam;Sparepart;;product;fifo;1;dijual;;;Impor Enam;BC-6;Pcs;5000;10000;8000;7000\n"
            . ";Impor Tujuh;Sparepart;;product;fifo;1;dijual;;;Impor Tujuh;BC-7;Pcs;5000;10000;8000;7000\n";
        $this->postJson('/api/warehouse/import-excel', ['file' => File::createWithContent('t.csv', $csv)->mimeType('text/plain')])->assertOk();

        $this->assertSame('BC-6', Product::where('sku', 'KODE-6')->firstOrFail()->barcodes()->value('barcode'));
        $this->assertSame('BC-7', Product::where('name', 'Impor Tujuh')->firstOrFail()->barcodes()->first()->barcode);
        $this->assertSame("BC-6~dihapus-{$old->id}", $this->rawCodes($old->id)[1][0]);
    }

    public function test_migration_releases_only_already_deleted_products_and_can_rerun(): void
    {
        $long = str_repeat('a', 255);
        $old = $this->coded('KODE-8', $long);
        $live = $this->coded('KODE-9', 'BC-9');
        Product::whereKey($old->id)->update(['deleted_at' => now()]); // terhapus sebelum K213: tanpa event

        $migration = require database_path('migrations/2026_12_23_000100_release_codes_of_deleted_products.php');
        $migration->up();
        $migration->up();

        $suffix = "~dihapus-{$old->id}";
        $this->assertSame(["KODE-8{$suffix}", [substr($long, 0, 255 - strlen($suffix)) . $suffix]], $this->rawCodes($old->id));
        $this->assertSame(['KODE-9', ['BC-9']], $this->rawCodes($live->id));
    }

    public function test_old_stock_document_shows_the_original_codes(): void
    {
        $p = $this->coded('KODE-10', 'BC-10');
        $id = $this->postJson('/api/warehouse/stock-documents', [
            'type' => 'in', 'doc_date' => now()->toDateString(), 'warehouse_id' => $this->w1->id, 'entity_id' => $this->w1->entity_id,
            'items' => [['product_id' => $p->id, 'qty' => 1, 'unit_price' => 500]],
        ])->assertOk()->json('id');
        $this->deleteJson("/api/products/{$p->id}")->assertOk();

        $res = $this->getJson("/api/warehouse/stock-documents/{$id}")->assertOk();
        $this->assertStringContainsString('"KODE-10"', $res->getContent());
        $this->assertStringContainsString('BC-10', $res->getContent());
        $this->assertStringNotContainsString('~dihapus-', $res->getContent());
    }
}
