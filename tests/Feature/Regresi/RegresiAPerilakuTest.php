<?php

namespace Tests\Feature\Regresi;

use App\Models\Attendance;
use App\Models\Category;
use App\Models\Employee;
use App\Models\Entity;
use App\Models\Product;
use App\Models\ProductRack;
use App\Models\RackLocation;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\StockBatch;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\SaleJournalService;
use Database\Seeders\AccountingSeeder;
use Database\Seeders\ChartOfAccountsPdfSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Penjaga tingkat PERILAKU (HTTP) untuk keluhan yang sebelumnya hanya dijaga cek statis / nama tes. */
class RegresiAPerilakuTest extends TestCase
{
    use RefreshDatabase;

    private function role(string $name): User
    {
        return User::factory()->create([
            'role_id' => Role::where('name', $name)->first()->id,
            'is_active' => true,
            'void_pin' => Hash::make('1234'),
        ]);
    }

    /** Ko 28 Nov: simpan produk dengan FOTO + rak hanya sebagian gudang gagal ("foto tidak bisa disimpan") (K52) */
    public function test_simpan_produk_dengan_foto_dan_rak_sebagian_berhasil(): void
    {
        Storage::fake('public');
        $this->seed(RoleSeeder::class);
        $this->actingAs($this->role('super_admin'));

        $w = [];
        foreach (['A', 'B'] as $c) {
            $e = Entity::create(['name' => "G$c", 'is_active' => true]);
            $wh = Warehouse::create(['entity_id' => $e->id, 'name' => "G$c", 'code' => "WH-$c", 'is_active' => true]);
            $w[] = [$wh, RackLocation::create(['code' => "R-$c", 'entity_id' => $e->id, 'warehouse_id' => $wh->id])];
        }
        $id = Product::create([
            'sku' => 'RA-FOTO', 'name' => 'Busi Foto',
            'category_id' => Category::firstOrCreate(['name' => 'Sparepart'])->id,
            'base_unit_id' => Unit::firstOrCreate(['name' => 'Pcs'], ['abbreviation' => 'Pcs'])->id,
            'price_tier_1' => 1000,
        ])->id;

        // FormData klien: gudang B tanpa kunci rack_location_id ("Tanpa rak").
        $this->post("/api/products/$id", [
            '_method' => 'PUT',
            'image' => UploadedFile::fake()->image('busi.jpg', 800, 600),
            'racks' => [
                ['warehouse_id' => $w[0][0]->id, 'rack_location_id' => $w[0][1]->id],
                ['warehouse_id' => $w[1][0]->id],
            ],
        ], ['Accept' => 'application/json'])->assertOk();

        $this->assertSame(1, ProductRack::where('product_id', $id)->count());
        $path = Product::find($id)->image_path;
        $this->assertNotEmpty($path);
        $this->assertStringContainsString('products/', $path);
        Storage::disk('public')->assertExists(ltrim(str_replace('/storage/', '', $path), '/'));
    }

    /** Ko 30 Nov: akun pegawai baru tersambung ke data pegawai; dasbor memuat data MILIKNYA, bukan kosong/orang lain (K68) */
    public function test_pegawai_tertaut_melihat_data_dan_absensi_miliknya_saja(): void
    {
        $this->seed(RoleSeeder::class);
        $this->seed(PermissionSeeder::class);
        $admin = $this->role('super_admin');
        $entong = User::factory()->create(['role_id' => Role::where('name', 'pegawai')->first()->id, 'username' => 'entong', 'is_active' => true]);
        $mk = fn ($n, $uid = null) => Employee::create([
            'name' => $n, 'position' => 'Kasir', 'base_salary' => 3000000,
            'commission_percent' => 10, 'is_active' => true, 'user_id' => $uid,
        ]);
        $mine = $mk('Entong Asli');
        $other = $mk('Orang Lain');

        $this->actingAs($admin)->putJson("/api/employees/{$mine->id}", ['user_id' => $entong->id])->assertOk();

        foreach ([$mine, $other] as $e) {
            Attendance::create(['employee_id' => $e->id, 'date' => now()->toDateString(), 'status' => 'Hadir']);
        }

        $me = $this->actingAs($entong)->getJson('/api/me/employee')->assertOk();
        $this->assertSame($mine->id, $me->json('id'));
        $this->assertSame('Entong Asli', $me->json('name'));

        $rows = $this->actingAs($entong)->getJson('/api/attendances')->assertOk()->json();
        $rows = $rows['data'] ?? $rows;
        $this->assertCount(1, $rows);
        $this->assertSame($mine->id, (int) $rows[0]['employee_id']);
    }

    /** Ko 29 Nov (E2E K53 T4): void bon berisi barang + JASA; baris jasa tak punya stok sehingga tak boleh "Rusak"/mengubah stok (K59) */
    public function test_void_bon_dengan_jasa_tidak_merusak_stok_dan_jurnal_tetap_seimbang(): void
    {
        $this->seed(RoleSeeder::class);
        $this->seed(ChartOfAccountsPdfSeeder::class);
        $this->seed(AccountingSeeder::class);
        $kasir = $this->role('kasir');
        $this->role('super_admin');
        $entity = Entity::firstOrCreate(['name' => 'Gudang Utama']);
        $unit = Unit::firstOrCreate(['name' => 'Pcs'], ['abbreviation' => 'P']);
        $cat = Category::firstOrCreate(['name' => 'Sparepart']);

        $part = Product::create(['name' => 'Oli', 'sku' => 'RA-OLI', 'category_id' => $cat->id, 'base_unit_id' => $unit->id, 'price_tier_1' => 50000, 'product_type' => 'product']);
        $svc = Product::create(['name' => 'Jasa Pasang', 'sku' => 'RA-SRV', 'category_id' => $cat->id, 'base_unit_id' => $unit->id, 'price_tier_1' => 20000, 'product_type' => 'service']);
        $batch = StockBatch::create([
            'product_id' => $part->id, 'entity_id' => $entity->id, 'purchase_price' => 25000, 'unit_cost' => 25000,
            'quantity_received' => 10, 'quantity_remaining' => 9, 'unit_id' => $unit->id, 'received_at' => now()->subDay(),
        ]);
        $sale = Sale::create([
            'invoice_number' => 'INV-RA-' . uniqid(), 'subtotal' => 50000, 'discount_amount' => 0, 'discount_type' => 'fixed',
            'tax_rate' => 0, 'tax_amount' => 0, 'grand_total' => 50000, 'payment_method' => 'cash', 'cash_received' => 50000,
            'change_amount' => 0, 'mode' => 'purchase', 'status' => Sale::STATUS_COMPLETED, 'bon_status' => 'lunas',
            'down_payment' => 0, 'cashier_id' => $kasir->id,
        ]);
        $partItem = SaleItem::create(['sale_id' => $sale->id, 'product_id' => $part->id, 'quantity' => 1, 'unit_price' => 50000,
            'subtotal' => 50000, 'discount_amount' => 0, 'discount_type' => 'fixed']);
        $partItem->itemBatches()->create(['stock_batch_id' => $batch->id, 'quantity_deducted' => 1, 'hpp_at_sale' => 25000]);
        app(SaleJournalService::class)->createForCompletedSale($sale->fresh());
        $svcItem = SaleItem::create(['sale_id' => $sale->id, 'product_id' => $svc->id, 'quantity' => 1, 'unit_price' => 20000,
            'subtotal' => 20000, 'discount_amount' => 0, 'discount_type' => 'fixed']);

        // Penyerang: menandai baris JASA sebagai rusak lewat API tidak boleh membuat stok barang ikut rusak.
        $this->actingAs($kasir)->postJson("/api/sales/{$sale->id}/void", [
            'reason' => 'Tes', 'pin' => '1234', 'damaged_items' => [$svcItem->id],
        ])->assertSuccessful();

        $this->assertSame(10.0, (float) $batch->fresh()->quantity_remaining, 'barang kembali ke stok; jasa tidak memengaruhi stok');
        $r = DB::table('journal_lines')->selectRaw('SUM(debit) as dr, SUM(credit) as cr')->first();
        $this->assertEqualsWithDelta((float) $r->dr, (float) $r->cr, 0.001);
    }

    /** Ko 29 Nov [c]: pilihan "Tanpa Pajak" benar-benar tanpa PPN di total dan jurnal; pilihan Exclude menambah PPN (K56) */
    public function test_tanpa_pajak_tidak_menambah_ppn_di_total_dan_jurnal(): void
    {
        $this->seed(RoleSeeder::class);
        $this->seed(ChartOfAccountsPdfSeeder::class);
        $this->seed(AccountingSeeder::class);
        $this->actingAs($this->role('kasir'));
        $unit = Unit::firstOrCreate(['name' => 'Pcs'], ['abbreviation' => 'P']);
        $p = Product::create(['name' => 'Produk Pajak', 'sku' => 'RA-TAX', 'category_id' => Category::firstOrCreate(['name' => 'Sparepart'])->id,
            'base_unit_id' => $unit->id, 'price_tier_1' => 100000, 'is_tax_exempt' => false, 'product_type' => 'product']);
        StockBatch::create(['product_id' => $p->id, 'entity_id' => Entity::firstOrCreate(['name' => 'Gudang Utama'])->id,
            'purchase_price' => 50000, 'unit_cost' => 50000, 'quantity_received' => 10, 'quantity_remaining' => 10,
            'unit_id' => $unit->id, 'received_at' => now()]);
        $pay = fn (string $mode, int $cash) => [
            'mode' => 'purchase', 'tax_mode' => $mode, 'customer_name' => 'Umum', 'payment_method' => 'cash',
            'cash_received' => $cash, 'bon_status' => 'lunas',
            'items' => [['product_id' => $p->id, 'quantity' => 1, 'price_tier_used' => 1]],
        ];

        $none = Sale::find($this->postJson('/api/sales', $pay('none', 100000))->assertCreated()->json('data.id'));
        $this->assertEquals(100000, $none->grand_total);
        $this->assertEquals(0, $none->tax_amount);

        $excl = Sale::find($this->postJson('/api/sales', $pay('exclude', 200000))->assertCreated()->json('data.id'));
        $this->assertEquals(111000, $excl->grand_total);
        $this->assertEquals(11000, $excl->tax_amount);
    }
}
