<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Customer;
use App\Models\Employee;
use App\Models\Entity;
use App\Models\Permission;
use App\Models\Product;
use App\Models\Role;
use App\Models\Sale;
use App\Models\StockBatch;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\AccountingSeeder;
use Database\Seeders\ChartOfAccountsPdfSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * K203a: Ubah Bon (PUT /api/sales/{id}/items) menyimpan pelanggan & motor yang diketik kasir.
 * Keluhan Ko 21 Des: "ubah nama pelanggan dan nama motor lalu disimpan, hasilnya tetap yang lama".
 * Penyebab: layar tidak mengirim plat/motor, server tidak menyimpannya, dan nama/pelanggan baru dibuang bila bon sudah berpelanggan.
 */
class K203UbahBonPelangganMotorTest extends TestCase
{
    use RefreshDatabase;

    protected User $kasir;
    protected Customer $a;
    protected Customer $b;
    protected Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->seed(ChartOfAccountsPdfSeeder::class);
        $this->seed(AccountingSeeder::class);

        $perm = fn (string $name) => Permission::firstOrCreate(['name' => $name], ['label' => $name, 'group' => 'Uji']);
        $role = Role::create(['name' => 'kasir_k203', 'label' => 'Kasir K203']);
        $role->permissions()->sync([$perm('module_pos')->id, $perm('ubah_bon_penjualan')->id, $perm('bon_pengerjaan')->id]);
        $this->kasir = User::factory()->create(['role_id' => $role->id]);

        $this->a = Customer::create(['name' => 'Pelanggan A', 'phone' => '0811', 'price_tier' => 1]);
        $this->b = Customer::create(['name' => 'Pelanggan B', 'phone' => '0822', 'price_tier' => 1]);

        $entity = Entity::firstOrCreate(['name' => 'Gudang Utama']);
        $this->product = Product::create([
            'name' => 'P ' . uniqid(), 'sku' => 'SKU-' . uniqid(),
            'category_id' => Category::firstOrCreate(['name' => 'Sparepart'])->id,
            'base_unit_id' => Unit::firstOrCreate(['name' => 'Pcs'], ['abbreviation' => 'P'])->id,
            'price_tier_1' => 100000, 'is_tax_exempt' => false, 'product_type' => 'product',
        ]);
        StockBatch::create([
            'product_id' => $this->product->id, 'entity_id' => $entity->id,
            'purchase_price' => 50000, 'unit_cost' => 50000, 'quantity_received' => 20, 'quantity_remaining' => 20,
            'unit_id' => $this->product->base_unit_id, 'received_at' => now(),
        ]);
    }

    /** Bon pending (DP 10.000) atas Pelanggan A, motor Vario B 1111 AA, dibuat kasir lewat checkout nyata. */
    protected function pending(array $extra = []): Sale
    {
        $r = $this->actingAs($this->kasir)->postJson('/api/sales', array_merge([
            'customer_id' => $this->a->id, 'customer_name' => 'Pelanggan A', 'customer_phone' => '0811',
            'plate_number' => 'B 1111 AA', 'motorcycle_type' => 'Vario',
            'items' => [['product_id' => $this->product->id, 'quantity' => 1]],
            'payment_method' => 'cash', 'bon_status' => 'pending', 'down_payment' => 10000,
        ], $extra));
        $r->assertStatus(201);

        return Sale::findOrFail($r->json('data.id'));
    }

    /** Pengerjaan (mode install) yang masih dikerjakan, DP 10.000. */
    protected function job(): Sale
    {
        $mech = Employee::create(['name' => 'Mekanik ' . uniqid(), 'position' => 'Mechanic']);

        return $this->pending(['mode' => 'install', 'mechanic_id' => $mech->id]);
    }

    /** Persis yang dikirim layar Ubah Bon (saveEditedSale): item sama, pelanggan + motor hasil ketikan. */
    protected function edit(Sale $sale, array $screen)
    {
        return $this->actingAs($this->kasir)->putJson("/api/sales/{$sale->id}/items", array_merge([
            'items' => [['product_id' => $this->product->id, 'quantity' => 1, 'unit_price' => 100000]],
            'tax_mode' => $sale->tax_mode,
        ], $screen));
    }

    /** Baris bon seperti yang dibaca layar Riwayat (GET /api/sales). */
    protected function historyRow(Sale $sale): array
    {
        $rows = $this->actingAs($this->kasir)->getJson('/api/sales?date_from=' . now()->toDateString() . '&date_to=' . now()->toDateString())
            ->assertOk()->json();

        return collect($rows)->firstWhere('id', $sale->id);
    }

    public function test_pending_bon_new_customer_and_motor_are_saved_and_read_back_by_history(): void
    {
        $sale = $this->pending();
        $before = $sale->fresh();

        $this->edit($sale, [
            'customer_id' => $this->b->id, 'customer_name' => 'Pelanggan B', 'customer_phone' => '0822',
            'plate_number' => 'D 2222 BB', 'motorcycle_type' => 'Beat',
        ])->assertOk();

        $sale->refresh();
        $this->assertSame($this->b->id, $sale->customer_id);
        $this->assertSame('Pelanggan B', $sale->customer_name);
        $this->assertSame('D 2222 BB', $sale->plate_number);
        $this->assertSame('Beat', $sale->motorcycle_type);

        $row = $this->historyRow($sale);
        $this->assertSame('Pelanggan B', $row['customer_name']);
        $this->assertSame('D 2222 BB', $row['plate_number']);
        $this->assertSame('Beat', $row['motorcycle_type']);
        $this->actingAs($this->kasir)->getJson("/api/sales/{$sale->id}")->assertOk()
            ->assertJsonPath('customer_name', 'Pelanggan B')->assertJsonPath('customer.id', $this->b->id)
            ->assertJsonPath('plate_number', 'D 2222 BB')->assertJsonPath('motorcycle_type', 'Beat');

        // Isi, pembayaran, dan status tidak ikut berubah.
        $this->assertSame($before->status, $sale->status);
        $this->assertSame('pending', $sale->bon_status);
        $this->assertEquals($before->grand_total, $sale->grand_total);
        $this->assertEquals(10000, $sale->down_payment);
        $this->assertEquals(19, StockBatch::where('product_id', $this->product->id)->sum('quantity_remaining'));
        $this->assertSame('Pelanggan A', $this->a->fresh()->name);
    }

    public function test_open_job_new_customer_and_motor_are_saved_and_job_stays_open(): void
    {
        $sale = $this->job();

        $this->edit($sale, [
            'customer_id' => $this->b->id, 'customer_name' => 'Pelanggan B',
            'plate_number' => 'D 2222 BB', 'motorcycle_type' => 'Beat',
        ])->assertOk();

        $row = $this->historyRow($sale);
        $this->assertSame('Pelanggan B', $row['customer_name']);
        $this->assertSame('D 2222 BB', $row['plate_number']);
        $this->assertSame('Beat', $row['motorcycle_type']);
        $this->assertSame('in_progress', $row['status']);
        $this->assertSame(Sale::MODE_INSTALL, $sale->fresh()->mode);
        $this->assertNotNull($sale->fresh()->mechanic_id);
    }

    public function test_retyped_name_on_same_registered_customer_changes_bon_name_but_not_the_customer_record(): void
    {
        $sale = $this->pending();

        $this->edit($sale, ['customer_id' => $this->a->id, 'customer_name' => 'Pak Budi Bengkel Jaya', 'plate_number' => 'B 1111 AA', 'motorcycle_type' => 'Vario'])->assertOk();

        $sale->refresh();
        $this->assertSame($this->a->id, $sale->customer_id);
        $this->assertSame('Pak Budi Bengkel Jaya', $sale->customer_name);
        $this->assertSame('Pak Budi Bengkel Jaya', $this->historyRow($sale)['customer_name']);
        $this->assertSame('Pelanggan A', $this->a->fresh()->name);
        $this->assertSame(2, Customer::count());
    }

    public function test_picking_another_customer_without_typed_name_uses_that_customers_name(): void
    {
        $sale = $this->pending();

        $this->edit($sale, ['customer_id' => $this->b->id, 'customer_name' => null])->assertOk();

        $this->assertSame('Pelanggan B', $sale->fresh()->customer_name);
        $this->assertSame($this->b->id, $sale->fresh()->customer_id);
    }

    public function test_cleared_customer_with_new_typed_name_on_pending_bon_links_a_new_customer_not_the_old_phone_owner(): void
    {
        $sale = $this->pending();

        // Kasir menekan X lalu mengetik nama baru; kolom telepon masih berisi telepon Pelanggan A.
        $this->edit($sale, ['customer_id' => null, 'customer_name' => 'Rudi Baru', 'customer_phone' => '0811'])->assertOk();

        $sale->refresh();
        $this->assertNotNull($sale->customer_id);
        $this->assertNotSame($this->a->id, $sale->customer_id);
        $this->assertSame('Rudi Baru', Customer::find($sale->customer_id)->name);
        $this->assertSame('Rudi Baru', $sale->customer_name);
        $this->assertSame('Pelanggan A', $this->a->fresh()->name);
        $this->assertSame('pending', $sale->bon_status);
    }

    public function test_cleared_customer_with_new_typed_name_on_paid_bon_unlinks_customer_and_keeps_typed_name(): void
    {
        $r = $this->actingAs($this->kasir)->postJson('/api/sales', [
            'customer_id' => $this->a->id, 'customer_name' => 'Pelanggan A',
            'items' => [['product_id' => $this->product->id, 'quantity' => 1]],
            'payment_method' => 'cash', 'cash_received' => 111000, 'bon_status' => 'lunas',
        ])->assertStatus(201);
        $sale = Sale::findOrFail($r->json('data.id'));

        $this->edit($sale, ['customer_id' => null, 'customer_name' => 'Tamu Jalan'])->assertOk();

        $sale->refresh();
        $this->assertNull($sale->customer_id);
        $this->assertSame('Tamu Jalan', $sale->customer_name);
        $this->assertSame('lunas', $sale->bon_status);
        $this->assertSame(2, Customer::count());
    }

    public function test_job_edit_with_blank_plate_or_motor_is_refused_and_changes_nothing(): void
    {
        $sale = $this->job();

        $this->edit($sale, ['customer_id' => $this->b->id, 'customer_name' => 'Pelanggan B', 'plate_number' => null, 'motorcycle_type' => 'Beat'])
            ->assertStatus(422)->assertJsonPath('error_code', 'motor_required');

        $sale->refresh();
        $this->assertSame($this->a->id, $sale->customer_id);
        $this->assertSame('B 1111 AA', $sale->plate_number);
        $this->assertSame('Vario', $sale->motorcycle_type);
        $this->assertEquals(19, StockBatch::where('product_id', $this->product->id)->sum('quantity_remaining'));
    }

    public function test_callers_without_customer_or_motor_fields_keep_old_behaviour(): void
    {
        $sale = $this->pending();

        $this->edit($sale, ['customer_name' => 'Orang Lain'])->assertOk();

        $sale->refresh();
        $this->assertSame($this->a->id, $sale->customer_id);
        $this->assertSame('Pelanggan A', $sale->customer_name);
        $this->assertSame('B 1111 AA', $sale->plate_number);
        $this->assertSame('Vario', $sale->motorcycle_type);
    }

    public function test_edit_screen_sends_plate_and_motor_in_payload(): void
    {
        $src = file_get_contents(resource_path('views/pos-transaction.blade.php'));
        $start = strpos($src, 'async function saveEditedSale()');
        $this->assertNotFalse($start);
        $body = substr($src, $start, 3500);

        $this->assertStringContainsString("plate_number: document.getElementById('pos-plate-number').value.trim() || null", $body);
        $this->assertStringContainsString("motorcycle_type: document.getElementById('pos-motor-type').value.trim() || null", $body);
        $this->assertStringContainsString('customer_id: selectedCustomer ? selectedCustomer.id : null', $body);
    }
}
