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
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** K122: PUT /api/sales/{sale}/items untuk bon pengerjaan (mode install), masih dikerjakan maupun sudah ditutup. */
class K122BonPengerjaanUbahTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected User $kasirJob;
    protected User $kasirNo;
    protected Customer $customer;
    protected Entity $entity;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->seed(ChartOfAccountsPdfSeeder::class);
        $this->seed(AccountingSeeder::class);

        $perm = fn (string $name) => Permission::firstOrCreate(['name' => $name], ['label' => $name, 'group' => 'Uji']);
        $role = function (string $name, array $perms) {
            $r = Role::create(['name' => $name, 'label' => $name]);
            $r->permissions()->sync(array_map(fn ($p) => $p->id, $perms));
            return $r;
        };
        $pos = $perm('module_pos');

        $this->admin = User::factory()->create(['role_id' => Role::where('name', 'super_admin')->first()->id]);
        $this->kasirJob = User::factory()->create(['role_id' => $role('kasir_kerja', [$pos, $perm('bon_pengerjaan')])->id]);
        $this->kasirNo = User::factory()->create(['role_id' => $role('kasir_polos', [$pos])->id]);
        $this->entity = Entity::firstOrCreate(['name' => 'Gudang Utama']);
        $this->customer = Customer::create(['name' => 'Budi', 'phone' => '0811', 'price_tier' => 1]);
    }

    protected function product(float $price, float $stock = 10, string $type = 'product'): Product
    {
        $p = Product::create([
            'name' => 'P ' . uniqid(), 'sku' => 'SKU-' . uniqid(),
            'category_id' => Category::firstOrCreate(['name' => 'Sparepart'])->id,
            'base_unit_id' => Unit::firstOrCreate(['name' => 'Pcs'], ['abbreviation' => 'P'])->id,
            'price_tier_1' => $price, 'is_tax_exempt' => false, 'product_type' => $type,
        ]);
        if ($type === 'product') {
            StockBatch::create([
                'product_id' => $p->id, 'entity_id' => $this->entity->id,
                'purchase_price' => $price / 2, 'unit_cost' => $price / 2,
                'quantity_received' => $stock, 'quantity_remaining' => $stock,
                'unit_id' => $p->base_unit_id, 'received_at' => now(),
            ]);
        }
        return $p;
    }

    /** Bon pengerjaan baru lewat checkout nyata (status in_progress + jurnal WIP). */
    protected function job(array $items, array $extra = []): Sale
    {
        $mech = Employee::create(['name' => 'Mekanik ' . uniqid(), 'position' => 'Mechanic']);
        $r = $this->actingAs($this->admin)->postJson('/api/sales', array_merge([
            'mode' => 'install', 'mechanic_id' => $mech->id, 'plate_number' => 'B 1234 XYZ', 'motorcycle_type' => 'Vario',
            'customer_id' => $this->customer->id, 'items' => $items, 'payment_method' => 'cash',
            'bon_status' => 'pending', 'down_payment' => 10000,
        ], $extra));
        $r->assertStatus(201);
        return Sale::findOrFail($r->json('data.id'));
    }

    protected function editItems(Sale $sale, array $items, ?User $as = null)
    {
        return $this->actingAs($as ?? $this->kasirJob)->putJson("/api/sales/{$sale->id}/items", ['items' => $items]);
    }

    protected function close(Sale $sale): void
    {
        $this->actingAs($this->admin)->putJson("/api/sales/{$sale->id}/status", ['status' => 'completed'])->assertOk();
    }

    protected function stock(Product $p): float
    {
        return (float) StockBatch::where('product_id', $p->id)->sum('quantity_remaining');
    }

    protected function net(string $code): float
    {
        $r = DB::table('journal_lines as jl')->join('chart_of_accounts as c', 'c.id', '=', 'jl.account_id')
            ->where('c.code', $code)->selectRaw('COALESCE(SUM(jl.debit),0) - COALESCE(SUM(jl.credit),0) as n')->first();
        return (float) $r->n;
    }

    protected function assertAllJournalsBalanced(): void
    {
        $bad = DB::table('journal_lines')->select('journal_entry_id')
            ->groupBy('journal_entry_id')->havingRaw('ABS(SUM(debit) - SUM(credit)) > 0.01')->count();
        $this->assertSame(0, $bad);
    }

    public function test_open_job_edit_qty_remove_and_add_keeps_stock_totals_and_books_right_after_closing(): void
    {
        $a = $this->product(100000);
        $b = $this->product(50000);
        $c = $this->product(20000);
        $sale = $this->job([['product_id' => $a->id, 'quantity' => 2], ['product_id' => $b->id, 'quantity' => 1]]);
        $this->assertSame('in_progress', $sale->status);
        $this->assertEquals(8, $this->stock($a));
        $this->assertEquals(9, $this->stock($b));
        $this->assertEquals(277500, $sale->grand_total);

        // Pelanggan berubah pikiran: A turun 2 -> 1, B dibuang, C ditambah 3.
        $r = $this->editItems($sale, [['product_id' => $a->id, 'quantity' => 1], ['product_id' => $c->id, 'quantity' => 3]]);
        $r->assertOk();

        $sale->refresh();
        $this->assertSame('in_progress', $sale->status);
        $this->assertCount(2, $sale->items);
        $this->assertEquals(9, $this->stock($a));
        $this->assertEquals(10, $this->stock($b));
        $this->assertEquals(7, $this->stock($c));
        $this->assertEquals(177600, $sale->grand_total);
        $this->assertEquals(160000, $sale->subtotal);
        $this->assertEqualsWithDelta(0, $this->net('1-3010') - (50000 + 30000), 0.01); // WIP = HPP baru (A 50.000 + C 3 x 10.000)
        $this->assertAllJournalsBalanced();

        // Tutup bon: WIP habis dipindah ke HPP, uang muka dibalik, piutang = sisa.
        $this->close($sale);
        $this->assertEqualsWithDelta(0, $this->net('1-3010'), 0.01);
        $this->assertEqualsWithDelta(80000, $this->net('5-1300'), 0.01);
        $this->assertEqualsWithDelta(-160000, $this->net('4-1100'), 0.01);
        $this->assertEqualsWithDelta(177600 - 10000, $this->net('1-1210'), 0.01);
        $this->assertEqualsWithDelta(0, $this->net('2-3100'), 0.01);
        $this->assertEqualsWithDelta(0, $this->net('2-4110') + 17600, 0.01);
        $this->assertAllJournalsBalanced();
    }

    public function test_open_job_can_be_edited_repeatedly(): void
    {
        $a = $this->product(100000);
        $sale = $this->job([['product_id' => $a->id, 'quantity' => 1]]);

        $this->editItems($sale, [['product_id' => $a->id, 'quantity' => 3]])->assertOk();
        $this->editItems($sale, [['product_id' => $a->id, 'quantity' => 2]])->assertOk();
        $this->assertEquals(8, $this->stock($a));
        $this->assertEqualsWithDelta(100000, $this->net('1-3010'), 0.01);
        $this->close($sale);
        $this->assertEqualsWithDelta(0, $this->net('1-3010'), 0.01);
        $this->assertEqualsWithDelta(100000, $this->net('5-1300'), 0.01);
        $this->assertAllJournalsBalanced();
    }

    public function test_append_endpoint_on_open_job_now_refreshes_wip_so_closing_leaves_no_wip_residue(): void
    {
        $a = $this->product(100000);
        $b = $this->product(50000);
        $sale = $this->job([['product_id' => $a->id, 'quantity' => 1]]);

        $this->actingAs($this->kasirJob)->postJson("/api/sales/{$sale->id}/items", ['items' => [['product_id' => $b->id, 'quantity' => 2]]])->assertOk();
        $this->assertEqualsWithDelta(100000, $this->net('1-3010'), 0.01); // A 50.000 + B 2 x 25.000
        $this->close($sale);
        $this->assertEqualsWithDelta(0, $this->net('1-3010'), 0.01);
        $this->assertAllJournalsBalanced();
    }

    public function test_job_edit_total_below_deposit_is_refused_and_changes_nothing(): void
    {
        $a = $this->product(100000);
        $sale = $this->job([['product_id' => $a->id, 'quantity' => 1]], ['down_payment' => 100000]);

        $this->editItems($sale, [['product_id' => $a->id, 'quantity' => 1, 'unit_price' => 20000]])
            ->assertStatus(422)->assertJsonPath('error_code', 'total_below_paid');
        $this->assertEquals(9, $this->stock($a));
        $this->assertEquals(111000, $sale->fresh()->grand_total);
    }

    public function test_job_edit_insufficient_stock_rolls_back(): void
    {
        $a = $this->product(100000, 3);
        $sale = $this->job([['product_id' => $a->id, 'quantity' => 1]]);

        $this->editItems($sale, [['product_id' => $a->id, 'quantity' => 9]])
            ->assertStatus(422)->assertJsonPath('error_code', 'insufficient_stock');
        $this->assertEquals(2, $this->stock($a));
        $this->assertEqualsWithDelta(50000, $this->net('1-3010'), 0.01);
        $this->assertCount(1, $sale->fresh()->items);
    }

    public function test_closed_job_can_be_edited_and_books_stay_balanced(): void
    {
        $a = $this->product(100000);
        $b = $this->product(50000);
        $sale = $this->job([['product_id' => $a->id, 'quantity' => 2]]);
        $this->close($sale);
        $this->assertSame('completed', $sale->fresh()->status);

        $r = $this->editItems($sale, [['product_id' => $a->id, 'quantity' => 1], ['product_id' => $b->id, 'quantity' => 2]], $this->admin);
        $r->assertOk();

        $sale->refresh();
        $this->assertSame('completed', $sale->status);
        $this->assertEquals(9, $this->stock($a));
        $this->assertEquals(8, $this->stock($b));
        $this->assertEquals(222000, $sale->grand_total);
        $this->assertEqualsWithDelta(0, $this->net('1-3010'), 0.01);
        $this->assertEqualsWithDelta(100000, $this->net('5-1300'), 0.01);
        $this->assertEqualsWithDelta(-200000, $this->net('4-1100'), 0.01);
        $this->assertEqualsWithDelta(222000 - 10000, $this->net('1-1210'), 0.01);
        $this->assertEqualsWithDelta(0, $this->net('2-3100'), 0.01);
        $this->assertAllJournalsBalanced();
    }

    public function test_closed_job_needs_ubah_bon_penjualan_not_just_bon_pengerjaan(): void
    {
        $a = $this->product(100000);
        $sale = $this->job([['product_id' => $a->id, 'quantity' => 1]]);
        $this->close($sale);

        $this->editItems($sale, [['product_id' => $a->id, 'quantity' => 2]], $this->kasirJob)->assertStatus(403);
        $this->editItems($sale, [['product_id' => $a->id, 'quantity' => 2]], $this->kasirNo)->assertStatus(403);
    }

    public function test_open_job_edit_without_any_permission_is_forbidden(): void
    {
        $a = $this->product(100000);
        $sale = $this->job([['product_id' => $a->id, 'quantity' => 1]]);

        $this->editItems($sale, [['product_id' => $a->id, 'quantity' => 2]], $this->kasirNo)->assertStatus(403);
    }

    public function test_voided_job_cannot_be_edited(): void
    {
        $a = $this->product(100000);
        $sale = $this->job([['product_id' => $a->id, 'quantity' => 1]]);
        $sale->update(['status' => Sale::STATUS_VOIDED]);

        $this->editItems($sale, [['product_id' => $a->id, 'quantity' => 2]], $this->admin)
            ->assertStatus(422)->assertJsonPath('error_code', 'sale_voided');
    }

    public function test_kredit_job_cannot_be_edited(): void
    {
        $a = $this->product(100000);
        $sale = $this->job([['product_id' => $a->id, 'quantity' => 1]]);
        $sale->update(['payment_method' => 'kredit']);

        $this->editItems($sale, [['product_id' => $a->id, 'quantity' => 2]], $this->admin)
            ->assertStatus(422)->assertJsonPath('error_code', 'sale_kredit_not_editable');
        $this->assertEquals(9, $this->stock($a));
    }

    public function test_edit_block_matches_what_the_pos_buttons_assume(): void
    {
        $a = $this->product(100000);
        $open = $this->job([['product_id' => $a->id, 'quantity' => 1]]);
        $this->assertNull($open->editBlock());

        $open->status = Sale::STATUS_COMPLETED;
        $this->assertNull($open->editBlock()); // bon pengerjaan yang sudah ditutup

        $open->status = Sale::STATUS_DRAFT;
        $this->assertSame('sale_not_editable', $open->editBlock()[1]);

        $open->status = Sale::STATUS_VOIDED;
        $this->assertSame('sale_voided', $open->editBlock()[1]);
    }
}
