<?php

namespace Tests\Feature;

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

class K92cReceivingEditTest extends TestCase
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
        $this->p1 = $mk('K92C-1');
        $this->p2 = $mk('K92C-2');
    }

    private function create(array $over = []): GoodsReceiving
    {
        $this->actingAs($this->admin)->postJson('/api/warehouse/receiving', array_merge([
            'receipt_number' => 'K92C-' . uniqid(), 'supplier_id' => $this->supplier->id, 'entity_id' => $this->entity->id, 'warehouse_id' => $this->wh->id,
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

    public function test_edit_changes_qty_price_discount_and_books_stay_balanced(): void
    {
        $g = $this->create();
        $this->assertBooks($g);
        $before = GoodsReceiving::sum('total_akhir');

        $r = $this->actingAs($this->admin)->putJson("/api/warehouse/receiving/{$g->id}", $this->payload($g, ['pot_faktur' => 200, 'biaya_lain' => 0, 'no_faktur' => 'F-9'], function ($items) {
            $items[0]['quantity'] = 20;
            $items[0]['purchase_price'] = 1500;
            $items[0]['discount_percent'] = 5;
            $items[0]['second_discount_percent'] = 2;
            $items[1]['purchase_price'] = 2500;
            return $items;
        }));
        $r->assertOk()->assertJson(['success' => true]);

        $g = $g->fresh();
        $expectItems = round(20 * 1500 * 0.95 * 0.98, 2) + round(5 * 2500, 2);
        $this->assertEqualsWithDelta($expectItems - 200, (float) $g->total_akhir, 0.01);
        $this->assertSame('F-9', $g->no_faktur);
        $this->assertNotNull($g->updated_by);
        $b1 = StockBatch::where('receiving_id', $g->id)->where('product_id', $this->p1->id)->first();
        $this->assertEquals(20, (float) $b1->quantity_received);
        $this->assertEquals(20, (float) $b1->quantity_remaining);
        $this->assertBooks($g);
        $this->assertNotEquals($before, GoodsReceiving::sum('total_akhir'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'Ubah Bon Masuk', 'subject_id' => $g->id]);

        // sekali lagi: referensi jurnal lama tidak boleh bentrok
        $this->actingAs($this->admin)->putJson("/api/warehouse/receiving/{$g->id}", $this->payload($g->fresh(), [], function ($items) {
            $items[1]['quantity'] = 8;
            return $items;
        }))->assertOk();
        $this->assertBooks($g);
        $this->assertEquals(8, (float) StockBatch::where('receiving_id', $g->id)->where('product_id', $this->p2->id)->value('quantity_remaining'));
    }

    public function test_edit_after_item_patch_correction_does_not_double_count(): void
    {
        $g = $this->create(['pot_faktur' => 0, 'biaya_lain' => 0]);
        $item = $g->items()->first();
        $this->actingAs($this->admin)->patchJson("/api/warehouse/receiving-item/{$item->id}", ['purchase_price' => 1200])->assertOk();
        $this->actingAs($this->admin)->putJson("/api/warehouse/receiving/{$g->id}", $this->payload($g->fresh(), [], function ($items) {
            $items[1]['quantity'] = 6;
            return $items;
        }))->assertOk();
        $this->assertBooks($g);
    }

    public function test_cannot_reduce_below_consumed_or_remove_consumed_item(): void
    {
        $g = $this->create();
        $b1 = StockBatch::where('receiving_id', $g->id)->where('product_id', $this->p1->id)->first();
        $b1->update(['quantity_remaining' => 3]); // 7 terjual
        $totalBefore = (float) $g->fresh()->total_akhir;

        $this->actingAs($this->admin)->putJson("/api/warehouse/receiving/{$g->id}", $this->payload($g, [], function ($items) {
            $items[0]['quantity'] = 6;
            return $items;
        }))->assertStatus(422)->assertJsonPath('success', false);
        $this->assertEquals(10, (float) $b1->fresh()->quantity_received);
        $this->assertEqualsWithDelta($totalBefore, (float) $g->fresh()->total_akhir, 0.001);

        $this->actingAs($this->admin)->putJson("/api/warehouse/receiving/{$g->id}", $this->payload($g, [], fn ($items) => [$items[1]]))
            ->assertStatus(422);
        $this->assertSame(2, $g->items()->count());

        // tepat sebesar yang terjual masih boleh; sisa menjadi 0
        $this->actingAs($this->admin)->putJson("/api/warehouse/receiving/{$g->id}", $this->payload($g, [], function ($items) {
            $items[0]['quantity'] = 7;
            return $items;
        }))->assertOk();
        $this->assertEquals(0, (float) $b1->fresh()->quantity_remaining);
    }

    public function test_add_and_remove_unconsumed_items(): void
    {
        $g = $this->create();
        $this->actingAs($this->admin)->putJson("/api/warehouse/receiving/{$g->id}", $this->payload($g, [], function ($items) {
            return [$items[0], ['product_id' => $this->p2->id, 'quantity' => 3, 'unit_id' => $this->pcs->id, 'purchase_price' => 4000]];
        }))->assertOk();
        $this->assertSame(2, $g->items()->count());
        $this->assertSame(2, StockBatch::where('receiving_id', $g->id)->count());
        $this->assertEquals(3, (float) StockBatch::where('receiving_id', $g->id)->where('product_id', $this->p2->id)->value('quantity_remaining'));
        $this->assertBooks($g);
    }

    public function test_total_cannot_go_below_already_paid(): void
    {
        $g = $this->create(['pot_faktur' => 0, 'biaya_lain' => 0]);
        $this->actingAs($this->admin)->postJson('/api/warehouse/supplier-payments', [
            'goods_receiving_id' => $g->id, 'amount' => 15000, 'paid_at' => now()->toDateString(), 'account_code' => '1-1110',
        ])->assertSuccessful();
        $jeCount = JournalEntry::count();

        $this->actingAs($this->admin)->putJson("/api/warehouse/receiving/{$g->id}", $this->payload($g, [], function ($items) {
            $items[0]['quantity'] = 1;
            return $items;
        }))->assertStatus(422);
        $this->assertEquals($jeCount, JournalEntry::count());
        $this->assertEquals(10, (float) $g->items()->first()->quantity);

        // total baru masih >= yang dibayar: boleh, sisa utang = total baru - bayar
        $this->actingAs($this->admin)->putJson("/api/warehouse/receiving/{$g->id}", $this->payload($g, [], function ($items) {
            $items[0]['quantity'] = 20;
            return $items;
        }))->assertOk();
        $os = app(SupplierPaymentJournalService::class)->outstandingFor($g->fresh());
        $this->assertEqualsWithDelta((float) $g->fresh()->total_akhir - 15000, $os['outstanding'], 0.01);
    }

    public function test_permission_gate(): void
    {
        $g = $this->create();
        $this->actingAs($this->gudangNo)->putJson("/api/warehouse/receiving/{$g->id}", $this->payload($g))->assertStatus(403);
        $this->actingAs($this->gudangNo)->patchJson("/api/warehouse/receiving-item/{$g->items()->first()->id}", ['delta_quantity' => 1])->assertStatus(403);
        $this->actingAs($this->gudangYes)->putJson("/api/warehouse/receiving/{$g->id}", $this->payload($g, ['no_faktur' => 'OK']))->assertStatus(200);
        $this->assertSame('OK', $g->fresh()->no_faktur);
    }

    public function test_photos_upload_list_delete(): void
    {
        Storage::fake('public');
        $g = $this->create();
        $files = [UploadedFile::fake()->image('a.jpg', 300, 300), UploadedFile::fake()->image('b.png', 300, 300)];

        $r = $this->actingAs($this->admin)->post("/api/warehouse/receiving/{$g->id}/attachments", ['photos' => $files], ['Accept' => 'application/json']);
        $r->assertOk()->assertJsonCount(2, 'attachments');
        $att = ReceivingAttachment::first();
        Storage::disk('public')->assertExists($att->path);

        $d = $this->actingAs($this->admin)->getJson("/api/warehouse/receiving-detail/{$g->id}")->assertOk();
        $d->assertJsonCount(2, 'receiving.attachments');
        $this->assertStringStartsWith('/media/receipts/bon/', $d->json('receiving.attachments.0.url'));

        // bukan gambar ditolak
        $this->actingAs($this->admin)->post("/api/warehouse/receiving/{$g->id}/attachments",
            ['photos' => [UploadedFile::fake()->create('x.pdf', 10, 'application/pdf')]], ['Accept' => 'application/json'])->assertStatus(422);

        // hapus butuh ubah_bon_masuk
        $this->actingAs($this->gudangNo)->deleteJson("/api/warehouse/receiving-attachment/{$att->id}")->assertStatus(403);
        $this->actingAs($this->gudangYes)->deleteJson("/api/warehouse/receiving-attachment/{$att->id}")->assertOk();
        Storage::disk('public')->assertMissing($att->path);
        $this->assertSame(1, ReceivingAttachment::count());
    }

    public function test_photo_upload_by_other_gudang_user_without_permission_is_forbidden(): void
    {
        Storage::fake('public');
        $g = $this->create(); // dibuat admin
        $this->actingAs($this->gudangNo)->post("/api/warehouse/receiving/{$g->id}/attachments",
            ['photos' => [UploadedFile::fake()->image('a.jpg')]], ['Accept' => 'application/json'])->assertStatus(403);
    }

    public function test_pages_render_with_deep_links_and_pos_like_search(): void
    {
        $create = file_get_contents(resource_path('views/warehouse/receiving-create.blade.php'));
        $this->assertStringNotContainsString('<select id="prod_select"', $create);
        $this->assertStringContainsString('id="prod_search"', $create);
        $this->assertStringContainsString("onItemField(", $create);
        $this->assertStringContainsString("get('edit')", $create);
        $list = file_get_contents(resource_path('views/warehouse/receiving.blade.php'));
        $this->assertStringContainsString("get('detail')", $list);
        $this->assertStringContainsString('CAN_EDIT_RECEIVING', $list);

        $g = $this->create();
        $this->actingAs($this->gudangYes)->get('/warehouse/receiving/create?edit=' . $g->id)->assertOk()
            ->assertSee('const CAN_EDIT_RECEIVING = true', false);
        $this->actingAs($this->gudangNo)->get('/warehouse/receiving?detail=' . $g->id)->assertOk()
            ->assertSee('const CAN_EDIT_RECEIVING = false', false);
    }
}
