<?php

namespace Tests\Feature\Regresi;

use App\Models\Brand;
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
use App\Services\SaldoAwalExport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Testing\File;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

/** K215: impor Data Master sebagian (sel kosong = tidak diubah) + kolom SPESIFIKASI. */
class K215ImporSebagianTest extends TestCase
{
    use RefreshDatabase;

    private Product $p;
    private Warehouse $wh;

    protected function setUp(): void
    {
        parent::setUp(); // TestCase menjalankan RoleSeeder + PermissionSeeder
        $this->login('super_admin');
        $e = Entity::create(['name' => 'MSY', 'is_active' => true, 'kind' => 'owner']);
        $this->wh = Warehouse::create(['entity_id' => $e->id, 'name' => 'Gudang A', 'code' => 'K215', 'is_active' => true]);
        $unit = Unit::create(['name' => 'Pcs', 'abbreviation' => 'Pcs']);

        // jasa + tidak dijual + tidak dipantau: kebalikan semua bawaan impor, jadi sel kosong yang menimpa ketahuan
        $this->p = Product::create([
            'sku' => 'ABC-1', 'name' => 'Oli K215', 'category_id' => Category::create(['name' => 'Oli'])->id,
            'brand_id' => Brand::create(['name' => 'Honda'])->id, 'base_unit_id' => $unit->id,
            'product_type' => 'product', 'hpp_method' => 'lifo', 'min_stock_threshold' => 9, 'is_sellable' => false,
            'is_flagged_for_alert' => false, 'keywords' => 'pelumas', 'specification' => '10W-40', 'het_price' => 30000,
            'price_tier_1' => 25000, 'price_tier_2' => 24000, 'price_tier_3' => 23000, 'price_tier_4' => 22000,
        ]);
        $this->p->hpp = 6000; // bukan fillable
        $this->p->save();
        // varian default sengaja BUKAN yang id-nya terkecil
        $box = $this->variant('Oli K215 Box', 'Box', false, 90000);
        $pcs = $this->variant('Oli K215', 'Pcs', true, 25000);
        ProductBarcode::create(['product_id' => $this->p->id, 'product_detail_id' => $box->id, 'barcode' => '8990000000001']);
        ProductBarcode::create(['product_id' => $this->p->id, 'product_detail_id' => $pcs->id, 'barcode' => '8990000000002']);
        StockBatch::create([
            'product_id' => $this->p->id, 'entity_id' => $e->id, 'warehouse_id' => $this->wh->id, 'unit_id' => $unit->id,
            'quantity_received' => 7, 'quantity_remaining' => 7, 'purchase_price' => 6000, 'unit_cost' => 6000, 'received_at' => now(),
        ]);
    }

    private function login(string $role): void
    {
        $this->actingAs(User::factory()->create(['role_id' => Role::where('name', $role)->first()->id, 'is_active' => true]));
    }

    private function variant(string $title, string $kemasan, bool $default, int $price): ProductDetail
    {
        return ProductDetail::create(['product_id' => $this->p->id, 'is_default' => $default, 'title' => $title, 'kemasan' => $kemasan,
            'price_tier_1' => $price, 'price_tier_2' => $price - 1000, 'price_tier_3' => $price - 2000, 'price_tier_4' => $price - 3000]);
    }

    private function snapshot(): array
    {
        $strip = fn ($row) => array_diff_key((array) $row, ['updated_at' => 1, 'search_text' => 1, 'hpp_encrypted' => 1]);
        $rows = fn (string $t) => DB::table($t)->orderBy('id')->get()->map($strip)->all();

        return [
            'products' => $rows('products'), 'hpp' => Product::orderBy('id')->get()->map(fn ($p) => (float) $p->hpp)->all(),
            'details' => $rows('product_details'), 'barcodes' => $rows('product_barcodes'), 'batches' => $rows('stock_batches'),
            'aliases' => $rows('product_aliases'), 'racks' => $rows('product_racks'),
            'movements' => $rows('batch_movements'), 'journals' => $rows('journal_entries'), 'journal_lines' => $rows('journal_lines'),
        ];
    }

    private function csv(array $header, array ...$rows): string
    {
        return implode("\n", array_map(fn ($r) => implode(';', $r), [$header, ...$rows])) . "\n";
    }

    /** Pratinjau lalu terapkan lewat token, seperti layar. Mengembalikan [pratinjau, hasil]. */
    private function import(string $content, string $name = 'a.csv'): array
    {
        $prev = $this->postJson('/api/warehouse/import-excel-preview', ['file' => File::createWithContent($name, $content)])->assertOk();
        $this->assertSame([], array_values(array_filter($prev->json('masalah'), fn ($m) => $m['fatal'])));
        $res = $this->postJson('/api/warehouse/import-excel', ['import_token' => $prev->json('import_token')])
            ->assertOk()->assertJsonPath('summary.gagal', 0);

        return [$prev, $res];
    }

    public function test_code_and_het_only_changes_nothing_else(): void
    {
        $short = $this->csv(['KODE ITEM', 'HARGA HET'], ['ABC-1', '41000']);
        $header = SaldoAwalExport::headers(['K215']);
        $blank = array_fill(0, count($header), '');
        $blank[0] = 'ABC-1';
        $blank[array_search('HARGA HET', $header)] = '42000';

        foreach (['super_admin' => [$short, 41000.0], 'gudang' => [$this->csv($header, $blank), 42000.0]] as $role => [$file, $het]) {
            $this->login($role);
            $expected = $this->snapshot();
            $expected['products'][0]['het_price'] = number_format($het, 2, '.', '');

            [$prev, $res] = $this->import($file);

            $this->assertSame($expected, $this->snapshot(), $role);
            $this->assertSame([], $res->json('errors'), $role);
            $this->assertSame([0, 1], [$prev->json('produk_baru'), $prev->json('produk_diperbarui')]);
            $this->assertSame([], $prev->json('new_categories'));
            $this->assertSame([], $prev->json('new_brands'));
            $this->assertNull($prev->json('rows.0.harga_jual'));
        }
    }

    public function test_explicit_zero_is_written_and_blank_tiers_kept(): void
    {
        $this->import($this->csv(['KODE ITEM', 'HARGA JUAL', 'HARGA MODAL', 'STOK MINIMUM', 'HARGA HET'], ['ABC-1', '0', '0', '0', '0']));

        $p = $this->p->fresh();
        $this->assertSame([0.0, 0.0, 0.0, 24000.0], [(float) $p->price_tier_1, (float) $p->hpp, (float) $p->het_price, (float) $p->price_tier_2]);
        $this->assertSame(0, (int) $p->min_stock_threshold);
        $default = ProductDetail::where('product_id', $p->id)->where('is_default', true)->sole();
        $this->assertSame(['Oli K215', 0.0, 24000.0], [$default->title, (float) $default->price_tier_1, (float) $default->price_tier_2]);
    }

    public function test_code_in_other_case_is_the_existing_product(): void
    {
        [$prev] = $this->import($this->csv(['KODE ITEM', 'HARGA HET'], ['abc-1', '41000']));

        $this->assertSame(0, $prev->json('produk_baru'));
        $this->assertSame(1, Product::count());
        $this->assertSame('ABC-1', $this->p->fresh()->sku);
        $this->assertSame(41000.0, (float) $this->p->fresh()->het_price);
    }

    public function test_unknown_code_with_blank_name_is_fatal(): void
    {
        $csv = $this->csv(['KODE ITEM', 'HARGA HET'], ['TIDAK-ADA', '41000']);
        $prev = $this->postJson('/api/warehouse/import-excel-preview', ['file' => File::createWithContent('a.csv', $csv)])->assertOk();
        $m = collect($prev->json('masalah'))->firstWhere('kolom', 'nama_item');
        $this->assertTrue($m['fatal']);
        $this->assertStringContainsString("'TIDAK-ADA' tidak ditemukan", $m['pesan']);

        $this->postJson('/api/warehouse/import-excel', ['file' => File::createWithContent('a.csv', $csv)])->assertStatus(422);
        // lewat token pun tidak boleh membuat produk
        $this->postJson('/api/warehouse/import-excel', ['import_token' => $prev->json('import_token')])->assertJsonPath('summary.gagal', 1);
        $this->assertSame(1, Product::count());
    }

    public function test_new_product_keeps_old_defaults_and_file_without_spesifikasi_imports(): void
    {
        $this->import($this->csv(['KODE ITEM', 'NAMA ITEM', 'JENIS', 'HARGA JUAL'], ['NEW-1', 'Busi', 'Sparepart', '500']));

        $p = Product::where('sku', 'NEW-1')->sole();
        $this->assertSame([500.0, 500.0, 500.0, 500.0], array_map('floatval', array_values($p->only('price_tier_1', 'price_tier_2', 'price_tier_3', 'price_tier_4'))));
        $this->assertSame(['product', true, true, 0], [$p->product_type, $p->is_sellable, $p->is_flagged_for_alert, (int) $p->min_stock_threshold]);
        $this->assertNull($p->specification);
        $this->assertTrue((bool) ProductDetail::where('product_id', $p->id)->sole()->is_default);
    }

    public function test_variant_rows_do_not_move_the_default(): void
    {
        $this->import($this->csv(['KODE ITEM', 'JUDUL ITEM', 'KEMASAN', 'HARGA JUAL'],
            ['ABC-1', 'Oli K215 Box', 'Box', '99000'], ['ABC-1', 'Oli K215 Dus', 'Dus', '500000']));

        $d = ProductDetail::where('product_id', $this->p->id)->get()->keyBy('kemasan');
        $this->assertCount(3, $d);
        $this->assertSame([false, true, false], [$d['Box']->is_default, $d['Pcs']->is_default, $d['Dus']->is_default]);
        $this->assertSame([99000.0, 89000.0], [(float) $d['Box']->price_tier_1, (float) $d['Box']->price_tier_2]);
        $this->assertSame(500000.0, (float) $d['Dus']->price_tier_4); // varian baru: bawaan lama
        $this->assertSame(25000.0, (float) $this->p->fresh()->price_tier_1);
    }

    public function test_full_row_creating_a_new_variant_still_becomes_default(): void
    {
        $this->import($this->csv(['KODE ITEM', 'NAMA ITEM', 'JENIS', 'JUDUL ITEM', 'HARGA JUAL'],
            ['ABC-1', 'Oli Baru', 'Oli', 'Oli Baru', '31000']));

        $default = ProductDetail::where('product_id', $this->p->id)->where('is_default', true)->sole();
        $this->assertSame('Oli Baru', $default->title);
        $tiers = fn ($m) => array_map('floatval', array_values($m->only('price_tier_1', 'price_tier_2', 'price_tier_3', 'price_tier_4')));
        // K216: sel harga kosong tetap harga tersimpan, bukan ikut HARGA JUAL
        $this->assertSame([31000.0, 24000.0, 23000.0, 22000.0], $tiers($this->p->fresh()));
        $this->assertSame([31000.0, 24000.0, 23000.0, 22000.0], $tiers($default));

        // KEMASAN baru, hanya HARGA JUAL
        $this->import($this->csv(['KODE ITEM', 'NAMA ITEM', 'KEMASAN', 'HARGA JUAL'], ['ABC-1', 'Oli K215', 'Botol', '26000']));
        $default = ProductDetail::where('product_id', $this->p->id)->where('is_default', true)->sole();
        $this->assertSame('Botol', $default->kemasan);
        $this->assertSame([26000.0, 24000.0, 23000.0, 22000.0], $tiers($this->p->fresh()));
        $this->assertSame([26000.0, 24000.0, 23000.0, 22000.0], $tiers($default));
    }

    public function test_product_without_variant_gets_none_from_blank_row(): void
    {
        ProductDetail::query()->delete();
        $this->import($this->csv(['KODE ITEM', 'HARGA JUAL'], ['ABC-1', '27000']));

        $this->assertSame(0, ProductDetail::count());
        $this->assertSame([27000.0, 24000.0], [(float) $this->p->fresh()->price_tier_1, (float) $this->p->fresh()->price_tier_2]);
    }

    public function test_new_product_repeated_row_per_barcode_keeps_first_row_price(): void
    {
        $header = ['KODE ITEM', 'NAMA ITEM', 'JENIS', 'BARCODE', 'HARGA JUAL'];
        $tiers = fn ($m) => array_map('floatval', array_values($m->only('price_tier_1', 'price_tier_2', 'price_tier_3', 'price_tier_4')));

        $this->import($this->csv($header, ['NEW-1', 'Busi', 'Sparepart', '111', '25000'], ['NEW-1', '', '', '222', '']));
        $p = Product::where('sku', 'NEW-1')->sole();
        $this->assertSame(array_fill(0, 4, 25000.0), $tiers($p));
        $this->assertSame(array_fill(0, 4, 25000.0), $tiers(ProductDetail::where('product_id', $p->id)->sole()));

        // baris ulang berharga lain: harga produk tetap dari baris pertama
        $this->import($this->csv($header, ['NEW-2', 'Karet', 'Sparepart', '333', '25000'], ['NEW-2', '', '', '333', '30000']));
        $this->assertSame(array_fill(0, 4, 25000.0), $tiers(Product::where('sku', 'NEW-2')->sole()));
    }

    public function test_added_variant_does_not_take_over_price_of_product_without_variant(): void
    {
        $header = ['KODE ITEM', 'JUDUL ITEM', 'KEMASAN', 'HARGA JUAL'];
        $main = ['ABC-1', '', '', '27000'];
        $dus = ['ABC-1', 'Busi Dus', 'Dus', '270000'];
        foreach ([[$main, $dus], [$dus, $main]] as $rows) {
            ProductDetail::query()->delete();
            $this->p->fresh()->update(['price_tier_1' => 25000]);
            $this->import($this->csv($header, ...$rows));

            $d = ProductDetail::where('product_id', $this->p->id)->get()->keyBy('kemasan');
            $this->assertCount(2, $d);
            $this->assertSame([true, 27000.0, 24000.0], [$d['']->is_default, (float) $d['']->price_tier_1, (float) $d['']->price_tier_2]);
            $this->assertSame([false, 270000.0], [$d['Dus']->is_default, (float) $d['Dus']->price_tier_1]);
            $this->assertSame(27000.0, (float) $this->p->fresh()->price_tier_1);
        }
    }

    public function test_spesifikasi_round_trip_template_and_reimport_of_export(): void
    {
        $path = $this->get(route('warehouse.export-saldo-awal'))->assertOk()->baseResponse->getFile()->getPathname();
        $xlsx = file_get_contents($path);
        $rows = IOFactory::load($path)->getSheet(0)->toArray();
        $h = array_flip($rows[0]);
        $this->assertSame($h['MERK'] + 1, $h['SPESIFIKASI']);
        $this->assertSame('10W-40', $rows[1][$h['SPESIFIKASI']]);

        $before = $this->snapshot();
        $this->import($xlsx, 'saldo.xlsx');
        $this->assertSame($before, $this->snapshot());

        $this->p->update(['specification' => null]);
        $this->import($xlsx, 'saldo.xlsx');
        $this->assertSame('10W-40', $this->p->fresh()->specification);

        $this->import($this->csv(['KODE ITEM', 'KETERANGAN'], ['ABC-1', '1 liter']));
        $this->assertSame('1 liter', $this->p->fresh()->specification);

        $tpl = $this->get(route('warehouse.import-template'))->assertOk();
        $t = IOFactory::load($tpl->baseResponse->getFile()->getPathname())->getSheet(0)->toArray();
        $th = array_flip($t[0]);
        $this->assertSame($th['MERK'] + 1, $th['SPESIFIKASI']);
        $this->assertSame(['Busi motor bebek', 'Barang', 'Dijual'], [$t[1][$th['SPESIFIKASI']], $t[1][$th['TIPE ITEM']], $t[1][$th['STATUS JUAL']]]);
    }

    public function test_blank_title_with_kemasan_updates_that_variant(): void
    {
        $this->p->update(['name' => 'Oli K215 Ganti Nama']); // judul varian tidak ikut berganti
        $expected = $this->snapshot();
        $expected['products'][0]['het_price'] = '41000.00';
        $this->import($this->csv(['KODE ITEM', 'KEMASAN', 'HARGA HET'], ['ABC-1', 'Pcs', '41000']));
        $this->assertSame($expected, $this->snapshot());

        // varian non-default yang sendirian dengan kemasan itu, huruf besar/kecil diabaikan
        $this->import($this->csv(['KODE ITEM', 'KEMASAN', 'HARGA JUAL'], ['ABC-1', 'box', '91000']));
        $d = ProductDetail::where('product_id', $this->p->id)->get();
        $this->assertCount(2, $d);
        $this->assertSame(91000.0, (float) $d->firstWhere('title', 'Oli K215 Box')->price_tier_1);
        $this->assertSame('Oli K215', $d->firstWhere('is_default', true)->title);
    }

    public function test_title_with_blank_kemasan_updates_that_variant(): void
    {
        $state = fn () => [
            ProductDetail::where('product_id', $this->p->id)->count(),
            ProductDetail::where('product_id', $this->p->id)->where('is_default', true)->sole()->kemasan,
            array_map('floatval', array_values($this->p->fresh()->only('price_tier_1', 'price_tier_2', 'price_tier_3', 'price_tier_4'))),
        ];
        $expected = [2, 'Pcs', [26000.0, 24000.0, 23000.0, 22000.0]];

        // tanpa kolom KEMASAN, dengan dan tanpa NAMA ITEM
        $this->import($this->csv(['KODE ITEM', 'NAMA ITEM', 'JUDUL ITEM', 'HARGA JUAL'], ['ABC-1', 'Oli K215', 'Oli K215', '26000']));
        $this->assertSame($expected, $state());

        $this->p->update(['price_tier_1' => 25000]);
        ProductDetail::where('product_id', $this->p->id)->where('is_default', true)->update(['price_tier_1' => 25000]);
        $this->import($this->csv(['KODE ITEM', 'JUDUL ITEM', 'HARGA JUAL'], ['ABC-1', 'Oli K215', '26000']));
        $this->assertSame($expected, $state());

        // hanya HET; varian non-default yang sendirian dengan judul itu
        $this->import($this->csv(['KODE ITEM', 'NAMA ITEM', 'JUDUL ITEM', 'HARGA HET'],
            ['ABC-1', 'Oli K215', 'oli k215 box', '41000']));
        $this->assertSame($expected, $state());
    }

    public function test_barcode_clash_moves_to_product_without_variant(): void
    {
        $other = Product::create(['sku' => 'TANPA-VARIAN', 'name' => 'Busi', 'category_id' => $this->p->category_id,
            'base_unit_id' => $this->p->base_unit_id, 'product_type' => 'product']);
        [, $res] = $this->import($this->csv(['KODE ITEM', 'BARCODE'], ['TANPA-VARIAN', '8990000000001']));
        $clash = $res->json('clashes.0');
        $this->assertNull($clash['row_product_detail_id']);

        $this->postJson('/api/warehouse/import-excel-clashes', ['choices' => [['barcode' => '8990000000001', 'choice' => 'move_new',
            'row_product_id' => (string) $clash['row_product_id'], 'row_product_detail_id' => 'null']]])
            ->assertOk()->assertJsonPath('moved', 1);

        $bc = ProductBarcode::where('barcode', '8990000000001')->sole();
        $this->assertSame([$other->id, null], [(int) $bc->product_id, $bc->product_detail_id]);

        // tanpa produk tujuan: tidak dipindah
        $this->postJson('/api/warehouse/import-excel-clashes', ['choices' => [['barcode' => '8990000000001', 'choice' => 'move_new',
            'row_product_id' => 'null', 'row_product_detail_id' => 'null']]])->assertOk()->assertJsonPath('moved', 0);
    }

    public function test_template_marks_every_column_and_petunjuk_lists_them(): void
    {
        $book = IOFactory::load($this->get(route('warehouse.import-template'))->assertOk()->baseResponse->getFile()->getPathname());
        $sheet = $book->getSheetByName('Template');
        $headers = SaldoAwalExport::headers(['K215']);
        $this->assertSame($headers, $sheet->toArray()[0]);

        $color = fn (string $h) => $sheet->getStyle([array_search($h, $headers) + 1, 1])->getFill()->getStartColor()->getRGB();
        $this->assertSame(['F4B183', 'BFBFBF', 'C6E0B4'], [$color('KODE ITEM'), $color('STOK AWAL K215'), $color('HARGA HET')]);
        foreach ($headers as $i => $h) {
            $this->assertStringContainsString('Ubah produk lama:', $sheet->getComment([$i + 1, 1])->getText()->getPlainText(), $h);
        }

        $help = $book->getSheetByName('Petunjuk')->toArray();
        $start = array_search('Kolom', array_column($help, 0), true);
        $this->assertSame($headers, array_column(array_slice($help, $start + 1), 0));
    }

    public function test_initial_stock_blank_touches_no_stock_and_filled_only_adds_to_warehouse_without_batch(): void
    {
        $b = Warehouse::create(['entity_id' => $this->wh->entity_id, 'name' => 'Gudang B', 'code' => 'K216', 'is_active' => true]);
        $header = ['KODE ITEM', 'HARGA HET', 'STOK AWAL K215', 'STOK AWAL K216'];
        $stock = fn () => array_intersect_key($this->snapshot(), ['batches' => 1, 'movements' => 1, 'journals' => 1, 'journal_lines' => 1]);

        $before = $stock();
        $this->import($this->csv($header, ['ABC-1', '41000', '', '']));
        $this->assertSame($before, $stock());

        $this->import($this->csv($header, ['ABC-1', '41000', '5', '3']));
        $this->assertSame(7.0, (float) StockBatch::where('product_id', $this->p->id)->where('warehouse_id', $this->wh->id)->sum('quantity_remaining'));
        $this->assertSame(3.0, (float) StockBatch::where('product_id', $this->p->id)->where('warehouse_id', $b->id)->sum('quantity_remaining'));
    }
}
