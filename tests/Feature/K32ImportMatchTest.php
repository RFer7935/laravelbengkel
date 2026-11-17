<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\ProductAlias;
use App\Models\ProductBarcode;
use App\Models\ProductDetail;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Testing\File;
use Tests\TestCase;

/** K32: KODE ITEM kosong -> cocokkan produk lama lewat barcode, lalu nama persis; impor ulang tidak menggandakan. */
class K32ImportMatchTest extends TestCase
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

    private function row(string $kode, string $nama, string $barcode, string $jual = '10.000', string $alias = ''): string
    {
        return "$kode;$nama;Sparepart;;product;fifo;1;dijual;$alias;;$nama;$barcode;Pcs;5.000;12.000;$jual;8.000";
    }

    private function run_(array $rows): array
    {
        $p = $this->postJson('/api/warehouse/import-excel-preview', ['file' => $this->csv($rows)]);
        $p->assertOk();
        $a = $this->postJson('/api/warehouse/import-excel', ['import_token' => $p->json('import_token')]);
        $a->assertOk();
        return [$p->json(), $a->json()];
    }

    public function test_import_twice_does_not_duplicate_and_updates_prices(): void
    {
        $this->run_([$this->row('', 'Oli A', '111', '10.000', 'oli satu'), $this->row('', 'Oli B', '', '20.000')]);
        $this->assertSame(2, Product::count());

        [$prev, $apply] = $this->run_([$this->row('', 'Oli A', '111', '15.000', 'oli satu'), $this->row('', 'Oli B', '', '25.000')]);

        $this->assertSame(2, Product::count());
        $this->assertSame(2, ProductDetail::count());
        $this->assertSame(1, ProductBarcode::count());
        $this->assertSame(1, ProductAlias::count());
        $this->assertSame(15000.0, (float) Product::where('name', 'Oli A')->first()->price_tier_1);
        $this->assertSame(25000.0, (float) Product::where('name', 'Oli B')->first()->price_tier_1);
        $this->assertSame(0, $prev['akan_dibuat']);
        $this->assertSame(2, $prev['akan_diperbarui']);
        $this->assertSame(0, $apply['summary']['produk_baru']);
        $this->assertSame(2, $apply['summary']['produk_diperbarui']);
    }

    public function test_name_match_is_case_and_space_insensitive(): void
    {
        $this->run_([$this->row('', 'Kampas Rem', '', '10.000')]);
        $this->run_([$this->row('', '  kampas   REM ', '', '11.000')]);

        $this->assertSame(1, Product::count());
        $this->assertSame(11000.0, (float) Product::first()->price_tier_1);
    }

    public function test_name_matching_two_products_is_skipped_with_message(): void
    {
        $this->run_([$this->row('K1', 'Busi', '', '10.000'), $this->row('K2', 'Busi', '', '10.000')]);

        [$prev, $apply] = $this->run_([$this->row('', 'Busi', '', '99.000')]);

        $this->assertSame(2, Product::count());
        $this->assertSame(0, Product::where('price_tier_1', 99000)->count());
        $this->assertSame(1, $prev['dilewati_baris']);
        $this->assertStringContainsString('Nama cocok dengan 2 produk', collect($prev['masalah'])->pluck('pesan')->implode('|'));
        $this->assertSame(0, $apply['summary']['produk_baru'] + $apply['summary']['produk_diperbarui']);
    }

    public function test_barcode_match_wins_over_different_name(): void
    {
        $this->run_([$this->row('', 'Filter X', '777', '10.000'), $this->row('', 'Nama Lain', '', '10.000')]);

        $this->run_([$this->row('', 'Nama Lain', '777', '30.000')]);

        $this->assertSame(2, Product::count());
        $this->assertSame(30000.0, (float) ProductBarcode::where('barcode', '777')->first()->product->price_tier_1);
    }

    public function test_same_barcode_in_two_rows_gives_one_product(): void
    {
        [$prev] = $this->run_([$this->row('', 'Aki 1', '555'), $this->row('', 'Aki 2', '555')]);

        $this->assertSame(1, Product::count());
        $this->assertSame(1, ProductBarcode::count());
        $this->assertSame(1, $prev['akan_dibuat']);
    }

    public function test_preview_counts_match_apply(): void
    {
        $this->run_([$this->row('', 'Lama', '321')]);

        [$prev, $apply] = $this->run_([$this->row('', 'Lama', '321'), $this->row('', 'Baru 1', '322'), $this->row('', 'Baru 2', '')]);

        $this->assertSame(2, $prev['akan_dibuat']);
        $this->assertSame(1, $prev['akan_diperbarui']);
        $this->assertSame($prev['akan_dibuat'], $apply['summary']['produk_baru']);
        $this->assertSame($prev['akan_diperbarui'], $apply['summary']['produk_diperbarui']);
        $this->assertSame('barcode', collect($prev['rows'])->firstWhere('nama_item', 'Lama')['cocok']);
    }

    public function test_filled_kode_still_matches_by_sku(): void
    {
        $this->run_([$this->row('KD-1', 'Ban', '901', '10.000')]);
        $this->run_([$this->row('KD-1', 'Ban', '901', '12.000')]);

        $this->assertSame(1, Product::count());
        $this->assertSame(12000.0, (float) Product::where('sku', 'KD-1')->value('price_tier_1'));
        $this->assertSame(1, ProductDetail::count());
    }
}
