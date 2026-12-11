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
use App\Models\StockDocument;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use Database\Seeders\AccountingSeeder;
use Database\Seeders\ChartOfAccountsPdfSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** K118: filter kasir bon terbuka, HET sebagai modal bawaan Item Masuk tanpa faktur, izin transfer_stok kasir, aturan 3 jenis bon. */
class K118LaporanKoTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected User $kasir2;
    protected Customer $customer;
    protected Entity $entity;
    protected Unit $unit;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->seed(ChartOfAccountsPdfSeeder::class);
        $this->seed(AccountingSeeder::class);
        $this->admin = User::factory()->create(['role_id' => Role::where('name', 'super_admin')->first()->id, 'is_active' => true]);
        $this->kasir2 = User::factory()->create(['role_id' => Role::where('name', 'kasir')->first()->id, 'is_active' => true]);
        $this->entity = Entity::firstOrCreate(['name' => 'Gudang Utama']);
        $this->unit = Unit::firstOrCreate(['name' => 'Pcs'], ['abbreviation' => 'P']);
        $this->customer = Customer::create(['name' => 'Budi', 'phone' => '0811', 'price_tier' => 1]);
    }

    protected function product(float $price = 100000, ?float $het = null, float $stock = 10): Product
    {
        $p = Product::create([
            'name' => 'P ' . uniqid(), 'sku' => 'SKU-' . uniqid(),
            'category_id' => Category::firstOrCreate(['name' => 'Sparepart'])->id,
            'base_unit_id' => $this->unit->id, 'price_tier_1' => $price, 'het_price' => $het,
            'is_tax_exempt' => false, 'product_type' => 'product',
        ]);
        StockBatch::create([
            'product_id' => $p->id, 'entity_id' => $this->entity->id,
            'purchase_price' => 37000, 'unit_cost' => 37000,
            'quantity_received' => $stock, 'quantity_remaining' => $stock,
            'unit_id' => $this->unit->id, 'received_at' => '2026-12-01',
        ]);

        return $p;
    }

    protected function post(array $extra, ?Product $p = null)
    {
        $p ??= $this->product();

        return $this->actingAs($this->admin)->postJson('/api/sales', array_merge([
            'customer_id' => $this->customer->id, 'payment_method' => 'cash', 'bon_status' => 'pending',
            'items' => [['product_id' => $p->id, 'quantity' => 1]],
        ], $extra));
    }

    // ── 1. filter kasir bon terbuka ──
    public function test_open_bill_endpoint_filters_by_cashier(): void
    {
        $mine = Sale::findOrFail($this->post(['down_payment' => 0])->assertStatus(201)->json('data.id'));
        $theirs = Sale::findOrFail($this->post(['down_payment' => 0])->assertStatus(201)->json('data.id'));
        $mine->update(['cashier_id' => $this->admin->id]);
        $theirs->update(['cashier_id' => $this->kasir2->id]);

        $ids = fn (string $q) => collect($this->actingAs($this->admin)->getJson('/api/customer-payments' . $q)->assertOk()->json('data'))->pluck('sale_id')->all();

        $this->assertEqualsCanonicalizing([$mine->id, $theirs->id], $ids(''));
        $this->assertEqualsCanonicalizing([$mine->id, $theirs->id], $ids('?cashier_id=all'));
        $this->assertSame([$mine->id], $ids('?cashier_id=me'));
        $this->assertSame([$theirs->id], $ids('?cashier_id=' . $this->kasir2->id));
    }

    // ── 2. HET sebagai modal bawaan ──
    public function test_stock_in_without_price_uses_het(): void
    {
        $p = $this->product(100000, 90000);
        $wh = Warehouse::create(['name' => 'Gudang H', 'code' => 'WH-H', 'is_active' => true]);

        $this->actingAs($this->admin)->postJson('/api/warehouse/stock-move', [
            'type' => 'in', 'product_id' => $p->id, 'quantity' => 2, 'to_warehouse_id' => $wh->id, 'purchase_price' => 0,
        ])->assertOk();

        $b = StockBatch::where('warehouse_id', $wh->id)->firstOrFail();
        $this->assertEquals(90000, (float) $b->unit_cost);
        $this->assertEquals(90000, (float) $b->purchase_price);
    }

    public function test_stock_in_without_price_and_without_het_keeps_last_cost(): void
    {
        $p = $this->product(100000, null);
        $wh = Warehouse::create(['name' => 'Gudang H', 'code' => 'WH-H', 'is_active' => true]);

        $this->actingAs($this->admin)->postJson('/api/warehouse/stock-move', [
            'type' => 'in', 'product_id' => $p->id, 'quantity' => 1, 'to_warehouse_id' => $wh->id,
        ])->assertOk();

        $this->assertEquals(37000, (float) StockBatch::where('warehouse_id', $wh->id)->firstOrFail()->unit_cost);
    }

    public function test_stock_in_with_explicit_price_ignores_het(): void
    {
        $p = $this->product(100000, 90000);
        $wh = Warehouse::create(['name' => 'Gudang H', 'code' => 'WH-H', 'is_active' => true]);

        $this->actingAs($this->admin)->postJson('/api/warehouse/stock-move', [
            'type' => 'in', 'product_id' => $p->id, 'quantity' => 1, 'to_warehouse_id' => $wh->id, 'purchase_price' => 50000,
        ])->assertOk();

        $this->assertEquals(50000, (float) StockBatch::where('warehouse_id', $wh->id)->firstOrFail()->unit_cost);
    }

    public function test_stock_document_in_without_price_uses_het(): void
    {
        $p = $this->product(100000, 90000);
        $wh = Warehouse::create(['name' => 'Gudang D', 'code' => 'WH-D', 'is_active' => true]);

        $this->actingAs($this->admin)->postJson('/api/warehouse/stock-documents', [
            'type' => 'in', 'doc_date' => '2026-12-06', 'warehouse_id' => $wh->id,
            'items' => [['product_id' => $p->id, 'qty' => 3]],
        ])->assertSuccessful();

        $doc = StockDocument::firstOrFail();
        $b = StockBatch::where('stock_document_id', $doc->id)->firstOrFail();
        $this->assertEquals(90000, (float) $b->unit_cost);
    }

    // ── 3. izin transfer_stok untuk kasir ──
    public function test_migration_grants_transfer_stok_to_kasir_idempotently(): void
    {
        $perm = Permission::firstOrCreate(['name' => 'transfer_stok'], ['label' => 'Transfer', 'group' => 'Uji']);
        $kasir = Role::where('name', 'kasir')->firstOrFail();
        DB::table('role_permission')->where('permission_id', $perm->id)->delete();

        $migration = require base_path('database/migrations/2026_12_11_100000_grant_transfer_stok_to_kasir.php');
        $migration->up();
        $migration->up();

        $this->assertSame(1, DB::table('role_permission')->where(['role_id' => $kasir->id, 'permission_id' => $perm->id])->count());
        $this->assertTrue(User::factory()->create(['role_id' => $kasir->id])->hasPermission('transfer_stok'));
    }

    public function test_migration_is_quiet_when_permission_or_role_missing(): void
    {
        Permission::where('name', 'transfer_stok')->delete();
        $migration = require base_path('database/migrations/2026_12_11_100000_grant_transfer_stok_to_kasir.php');
        $migration->up();
        $this->assertSame(0, Permission::where('name', 'transfer_stok')->count());
    }

    public function test_permission_seeder_gives_transfer_stok_to_kasir(): void
    {
        $this->seed(\Database\Seeders\PermissionSeeder::class);
        $this->assertTrue(Role::where('name', 'kasir')->firstOrFail()->permissions()->where('name', 'transfer_stok')->exists());
    }

    // ── 4. aturan bon pengerjaan / tempo ──
    public function test_pengerjaan_requires_mechanic(): void
    {
        $this->post(['mode' => 'install', 'plate_number' => 'B 1 AB', 'motorcycle_type' => 'Beat', 'down_payment' => 0])
            ->assertStatus(422)->assertJsonValidationErrors('mechanic_id');
    }

    public function test_pengerjaan_open_bill_needs_no_upfront_payment(): void
    {
        $m = Employee::create(['name' => 'Montir A', 'position' => 'Montir', 'base_salary' => 1, 'commission_percent' => 0, 'is_active' => true]);
        $r = $this->post([
            'mode' => 'install', 'mechanic_id' => $m->id, 'plate_number' => 'B 1 AB', 'motorcycle_type' => 'Beat',
            'down_payment' => 0, 'cash_received' => 0,
        ])->assertStatus(201);
        $sale = Sale::findOrFail($r->json('data.id'));
        $this->assertSame(Sale::STATUS_IN_PROGRESS, $sale->status);
        $this->assertEquals(0, (float) $sale->down_payment);
    }

    public function test_tempo_requires_customer_name_and_no_upfront_payment(): void
    {
        $this->post(['customer_id' => null, 'customer_name' => 'Umum', 'down_payment' => 0])
            ->assertStatus(422)->assertJsonPath('error_code', 'credit_bon_requires_customer');

        $r = $this->post(['customer_id' => null, 'customer_name' => 'Pak Haji', 'down_payment' => 0, 'due_date' => '2026-12-31'])->assertStatus(201);
        $this->assertEquals(0, (float) Sale::findOrFail($r->json('data.id'))->down_payment);
    }

    public function test_pos_defaults_to_pending_for_pengerjaan(): void
    {
        $src = file_get_contents(resource_path('views/pos-transaction.blade.php'));
        $this->assertStringContainsString("setReceiptBon(posMode === 'install' ? 'pending' : 'lunas')", $src);
    }
}
