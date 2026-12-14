<?php

namespace Tests\Feature\Regresi;

use App\Models\Entity;
use App\Models\GoodsReceiving;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\Permission;
use App\Models\Product;
use App\Models\ReceivingAttachment;
use App\Models\Role;
use App\Models\StockBatch;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\SupplierPaymentJournalService;
use Database\Seeders\ChartOfAccountsPdfSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class K142FotoBonCbdTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected User $gudangNo;
    protected User $gudangYes;
    protected Entity $entity;
    protected Warehouse $wh;
    protected Supplier $supplier;
    protected Unit $pcs;
    protected Product $p1;
    protected Product $p2;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ChartOfAccountsPdfSeeder::class);
        $this->seed(RoleSeeder::class);

        $perm = Permission::firstOrCreate(['name' => 'ubah_bon_masuk'], ['label' => 'Ubah bon masuk', 'group' => 'Hak Ubah & Batal']);
        $gudang = Role::where('name', 'gudang')->first();
        $gudangUbah = Role::firstOrCreate(['name' => 'gudang_ubah'], ['label' => 'Gudang Ubah']);
        $gudangUbah->permissions()->sync(array_merge(
            $gudang->permissions()->pluck('permissions.id')->all(),
            [$perm->id]
        ));

        $this->admin = User::factory()->create(['role_id' => Role::where('name', 'super_admin')->first()->id]);
        $this->gudangNo = User::factory()->create(['role_id' => $gudang->id]);
        $this->gudangYes = User::factory()->create(['role_id' => $gudangUbah->id]);

        $this->entity = Entity::create(['name' => 'Gudang Utama', 'is_active' => true, 'kind' => 'owner']);
        $this->wh = Warehouse::create(['entity_id' => $this->entity->id, 'name' => 'WH', 'code' => 'WH', 'is_active' => true]);
        $this->supplier = Supplier::create(['name' => 'Supplier A']);
        $this->pcs = Unit::firstOrCreate(['name' => 'Pcs'], ['abbreviation' => 'Pcs']);
        $cat = \App\Models\Category::create(['name' => 'Sparepart']);
        $mk = fn ($sku) => Product::create([
            'sku' => $sku, 'name' => 'Prod ' . $sku, 'category_id' => $cat->id, 'base_unit_id' => $this->pcs->id,
            'product_type' => 'product', 'price_tier_1' => 50000, 'price_tier_2' => 50000, 'price_tier_3' => 50000, 'price_tier_4' => 50000,
        ]);
        $this->p1 = $mk('K142-1');
        $this->p2 = $mk('K142-2');
    }

    private function create(array $over = []): GoodsReceiving
    {
        $this->actingAs($this->admin)->postJson('/api/warehouse/receiving', array_merge([
            'receipt_number' => 'K142-' . uniqid(), 'supplier_id' => $this->supplier->id, 'entity_id' => $this->entity->id, 'warehouse_id' => $this->wh->id,
            'received_date' => now()->toDateString(), 'tax_mode' => 'non', 'pot_faktur' => 1000, 'biaya_lain' => 500,
            'items' => [
                ['product_id' => $this->p1->id, 'quantity' => 10, 'unit_id' => $this->pcs->id, 'purchase_price' => 1000, 'discount_percent' => 10],
                ['product_id' => $this->p2->id, 'quantity' => 5, 'unit_id' => $this->pcs->id, 'purchase_price' => 2000],
            ],
        ], $over))->assertOk();
        return GoodsReceiving::latest('id')->first();
    }

    /** Payload PUT dari keadaan bon sekarang, lalu ditimpa. */
    private function payload(GoodsReceiving $g, array $over = [], ?callable $mutItems = null): array
    {
        $items = $g->items()->orderBy('id')->get()->map(fn ($i) => [
            'id' => $i->id, 'product_id' => $i->product_id, 'quantity' => (float) $i->quantity, 'unit_id' => $i->unit_id,
            'purchase_price' => (float) $i->purchase_price, 'discount_percent' => (float) $i->discount_percent,
        ])->all();
        if ($mutItems) {
            $items = $mutItems($items);
        }
        return array_merge([
            'supplier_id' => $g->supplier_id, 'warehouse_id' => $g->warehouse_id, 'received_date' => $g->received_date->toDateString(),
            'tax_mode' => $g->tax_mode, 'pot_faktur' => (float) $g->pot_faktur, 'biaya_lain' => (float) $g->biaya_lain,
            'pajak_persen' => (float) $g->pajak_persen, 'pajak_nominal' => (float) $g->pajak_nominal, 'no_faktur' => $g->no_faktur,
            'items' => $items,
        ], $over);
    }

    private function ledger(string $code): float
    {
        return (float) JournalLine::join('chart_of_accounts as c', 'c.id', '=', 'journal_lines.account_id')
            ->where('c.code', $code)->selectRaw('COALESCE(SUM(credit),0) - COALESCE(SUM(debit),0) as n')->value('n');
    }

    private function assertBooks(GoodsReceiving $g): void
    {
        $g = $g->fresh();
        $inv = StockBatch::where('receiving_id', $g->id)->get()->sum(fn ($b) => $b->quantity_received * $b->unit_cost);
        $this->assertEqualsWithDelta((float) $g->total_akhir - (float) $g->pajak_nominal, $inv, 0.005, 'persediaan batch = faktur - pajak');
        // buku besar neto (jurnal lama + pembalik + jurnal baru) = keadaan sekarang
        $this->assertEqualsWithDelta((float) $g->total_akhir, $this->ledger('2-1101'), 0.005, 'utang usaha jurnal neto');
        $this->assertEqualsWithDelta(-((float) $g->total_akhir - (float) $g->pajak_nominal), $this->ledger('1-2010'), 0.005, 'persediaan jurnal neto');
        foreach (JournalEntry::with('lines')->get() as $e) {
            $this->assertEqualsWithDelta($e->lines->sum('debit'), $e->lines->sum('credit'), 0.005, 'jurnal seimbang ' . $e->entry_number);
        }
        $os = app(SupplierPaymentJournalService::class)->outstandingFor($g);
        $this->assertEqualsWithDelta((float) $g->total_akhir, $os['total_payable'], 0.005, 'sisa utang bon');
    }

    public function test_in_transit_bon_accepts_photos_but_not_data_edit(): void
    {
        Storage::fake('public');
        $g = $this->create(['arrival_status' => 'in_transit']);
        $this->assertSame('in_transit', $g->arrival_status);
        $before = $g->items()->orderBy('id')->get(['id', 'quantity', 'purchase_price'])->toArray();

        $files = [UploadedFile::fake()->image('a.jpg', 300, 300), UploadedFile::fake()->image('b.png', 300, 300)];
        $this->actingAs($this->admin)->post("/api/warehouse/receiving/{$g->id}/attachments", ['photos' => $files], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonCount(2, 'attachments');
        Storage::disk('public')->assertExists(ReceivingAttachment::first()->path);
        $this->actingAs($this->admin)->getJson("/api/warehouse/receiving-detail/{$g->id}")->assertOk()->assertJsonCount(2, 'receiving.attachments');

        // pembuat bon tanpa ubah_bon_masuk tetap boleh melampirkan foto di bonnya sendiri
        $g->update(['received_by' => $this->gudangNo->id]);
        $this->actingAs($this->gudangNo)->post("/api/warehouse/receiving/{$g->id}/attachments",
            ['photos' => [UploadedFile::fake()->image('c.jpg')]], ['Accept' => 'application/json'])->assertOk();

        // data tetap terkunci selama di jalan
        $res = $this->actingAs($this->admin)->putJson("/api/warehouse/receiving/{$g->id}",
            $this->payload($g, [], function ($items) { $items[0]['quantity'] = 99; return $items; }));
        $res->assertStatus(422);
        $this->assertStringContainsString('masih dalam perjalanan', $res->json('message'));
        $this->assertSame($before, $g->items()->orderBy('id')->get(['id', 'quantity', 'purchase_price'])->toArray());
        $this->assertSame(3, ReceivingAttachment::count());
    }

    public function test_edit_page_saves_only_photos_when_in_transit(): void
    {
        $blade = file_get_contents(resource_path('views/warehouse/receiving-create.blade.php'));
        $this->assertStringContainsString('editInTransit = r.arrival_status', $blade);
        $this->assertStringContainsString('if (EDIT_ID && editInTransit)', $blade);
        $this->assertStringContainsString('hanya foto bon yang bisa disimpan', $blade);
    }
}
