<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Entity;
use App\Models\IntercompanyEntry;
use App\Models\JournalEntry;
use App\Models\Product;
use App\Models\Role;
use App\Models\StockBatch;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use Database\Seeders\ChartOfAccountsPdfSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** K95g: penyambung lintas fitur (OPEX antar entitas, jurnal stok per pemilik, bon masuk wajib pemilik, surplus owner_entity_id). */
class K95gWiringTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected Entity $msy;
    protected Entity $blm;
    protected Entity $dnl;
    protected Entity $abc;
    protected Warehouse $wh;
    protected Product $product;
    protected Unit $unit;
    protected Supplier $sup;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->seed(ChartOfAccountsPdfSeeder::class);
        $this->admin = User::factory()->create(['role_id' => Role::where('name', 'super_admin')->first()->id, 'is_active' => true]);
        $this->msy = Entity::where('code', 'MSY')->firstOrFail();
        $this->blm = Entity::where('code', 'BLM')->firstOrFail();
        $this->dnl = Entity::where('code', 'DNL')->firstOrFail();
        $this->abc = Entity::abc();
        $legacy = Entity::firstOrCreate(['name' => 'Gudang Lama']);
        $this->wh = Warehouse::create(['entity_id' => $legacy->id, 'name' => 'Gudang A', 'code' => 'GA', 'is_active' => true]);
        $this->unit = Unit::firstOrCreate(['name' => 'Pcs'], ['abbreviation' => 'pcs']);
        $this->sup = Supplier::firstOrCreate(['name' => 'Sup'], []);
        $this->product = Product::create([
            'name' => 'Kampas', 'sku' => 'KMP-G', 'category_id' => Category::firstOrCreate(['name' => 'Sparepart'])->id,
            'base_unit_id' => $this->unit->id, 'price_tier_1' => 80000, 'is_tax_exempt' => false, 'product_type' => 'product',
        ]);
    }

    private function batch(Entity $owner, float $qty, float $cost, $at = null): StockBatch
    {
        return StockBatch::create([
            'product_id' => $this->product->id, 'entity_id' => $owner->id, 'warehouse_id' => $this->wh->id,
            'supplier_id' => $this->sup->id, 'purchase_price' => $cost, 'unit_cost' => $cost,
            'quantity_received' => $qty, 'quantity_remaining' => $qty, 'unit_id' => $this->unit->id,
            'received_at' => $at ?? now()->subDay(),
        ]);
    }

    public function test_expense_for_owner_entities_is_paid_in_cash_by_abc_with_intercompany(): void
    {
        $id = $this->actingAs($this->admin)->postJson('/api/expenses', [
            'description' => 'Listrik toko', 'category' => 'Kebersihan', 'amount' => 300000,
            'expense_date' => now()->subDays(2)->toDateString(), 'allocation_mode' => 'percent',
            'allocations' => [
                ['entity_id' => $this->msy->id, 'percent' => 50],
                ['entity_id' => $this->blm->id, 'percent' => 30],
                ['entity_id' => $this->abc->id, 'percent' => 20],
            ],
        ])->assertCreated()->json('id');
        $this->actingAs($this->admin)->postJson("/api/expenses/{$id}/approve")->assertOk();

        $cash = fn (int $entityId) => (float) DB::table('journal_lines as l')
            ->join('journal_entries as j', 'j.id', '=', 'l.journal_entry_id')
            ->join('chart_of_accounts as a', 'a.id', '=', 'l.account_id')
            ->where('j.entity_id', $entityId)->where('a.code', '1-1110')->sum('l.credit');

        $this->assertEquals(300000.0, $cash($this->abc->id));
        $this->assertEquals(0.0, $cash($this->msy->id));
        $this->assertEquals(0.0, $cash($this->blm->id));

        $this->assertEquals(150000.0, (float) IntercompanyEntry::where('debtor_entity_id', $this->msy->id)->where('creditor_entity_id', $this->abc->id)->sum('amount'));
        $this->assertEquals(90000.0, (float) IntercompanyEntry::where('debtor_entity_id', $this->blm->id)->where('creditor_entity_id', $this->abc->id)->sum('amount'));
        $this->assertSame(0, IntercompanyEntry::where('debtor_entity_id', $this->abc->id)->count());
    }

    public function test_stock_out_of_blm_batch_posts_adjustment_journal_on_blm(): void
    {
        $this->batch($this->blm, 5, 42000);

        $this->actingAs($this->admin)->postJson('/api/warehouse/stock-move', [
            'type' => 'out', 'product_id' => $this->product->id, 'quantity' => 2, 'from_warehouse_id' => $this->wh->id,
        ])->assertOk();

        $entries = JournalEntry::where('description', 'like', '%Pergerakan stok%')->get();
        $this->assertCount(1, $entries);
        $this->assertEquals($this->blm->id, $entries[0]->entity_id);
        $this->assertEquals(84000.0, (float) $entries[0]->lines()->sum('debit'));
    }

    public function test_stock_out_across_two_owners_posts_one_journal_per_owner(): void
    {
        $this->batch($this->msy, 3, 40000, now()->subDays(5));
        $this->batch($this->blm, 2, 50000, now()->subDay());

        $this->actingAs($this->admin)->postJson('/api/warehouse/stock-move', [
            'type' => 'out', 'product_id' => $this->product->id, 'quantity' => 4, 'from_warehouse_id' => $this->wh->id,
        ])->assertOk();

        $byEntity = JournalEntry::where('description', 'like', '%Pergerakan stok%')->get()->keyBy('entity_id');
        $this->assertCount(2, $byEntity);
        $this->assertEquals(100000.0, (float) $byEntity[$this->blm->id]->lines()->sum('debit'));  // 2 x 50.000 (terbaru dulu)
        $this->assertEquals(80000.0, (float) $byEntity[$this->msy->id]->lines()->sum('debit'));   // 2 x 40.000
    }

    public function test_receiving_requires_owner_entity(): void
    {
        $payload = [
            'receipt_number' => 'G-1', 'supplier_id' => $this->sup->id, 'warehouse_id' => $this->wh->id,
            'received_date' => now()->toDateString(),
            'items' => [['product_id' => $this->product->id, 'quantity' => 2, 'unit_id' => $this->unit->id, 'purchase_price' => 1000]],
        ];
        $this->actingAs($this->admin)->postJson('/api/warehouse/receiving', $payload)->assertStatus(422);
        $this->actingAs($this->admin)->postJson('/api/warehouse/receiving', $payload + ['entity_id' => $this->abc->id])->assertStatus(422);
        $this->actingAs($this->admin)->postJson('/api/warehouse/receiving', $payload + ['entity_id' => $this->wh->entity_id])->assertStatus(422);

        $id = $this->actingAs($this->admin)->postJson('/api/warehouse/receiving', $payload + ['entity_id' => $this->dnl->id])->assertOk()->json('data.receiving_id');
        $this->actingAs($this->admin)->getJson("/api/warehouse/receiving-detail/{$id}")
            ->assertOk()->assertJsonPath('receiving.entity_id', $this->dnl->id)->assertJsonPath('receiving.entity_name', $this->dnl->name);
        $this->assertEquals($this->dnl->id, StockBatch::where('receiving_id', $id)->value('entity_id'));
    }

    public function test_adjust_surplus_owner_param_is_ignored_surplus_goes_to_saldo_awal(): void
    {
        $this->batch($this->msy, 5, 40000);

        $this->actingAs($this->admin)->postJson('/api/warehouse/stock-adjust', [
            'product_id' => $this->product->id, 'stock' => 8, 'owner_entity_id' => $this->blm->id,
        ])->assertOk();

        $new = StockBatch::where('product_id', $this->product->id)->orderByDesc('id')->first();
        $opening = \App\Models\Entity::opening();
        $this->assertEquals($opening->id, $new->entity_id); // K126: pemilik dari klien diabaikan
        $this->assertEquals(3.0, (float) $new->quantity_remaining);
        $j = JournalEntry::where('reference_type', \App\Models\PhysicalStockLog::class)->firstOrFail();
        $this->assertEquals($opening->id, $j->entity_id);
    }
}
