<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\User;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Product;
use App\Models\StockBatch;
use App\Models\Entity;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\Role;
use App\Services\SaleReturnService;
use Database\Seeders\RoleSeeder;
use Database\Seeders\ChartOfAccountsPdfSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;

class K23FullyReturnedBadgeTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;
    protected Product $product;
    protected StockBatch $stockBatch;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->seed(ChartOfAccountsPdfSeeder::class);
        $role = Role::where('name', 'super_admin')->first();
        $this->user = User::factory()->create(['role_id' => $role->id]);
        Auth::login($this->user);
        $g = Entity::create(['name' => 'Gudang', 'is_active' => true]);
        $cat = \App\Models\Category::firstOrCreate(['name' => 'Sparepart']);
        $u = Unit::create(['name' => 'Pcs', 'abbreviation' => 'pcs']);
        $sup = Supplier::create(['name' => 'Sup', 'phone' => '081', 'address' => 'T']);
        $this->product = Product::create([
            'name' => 'Produk', 'sku' => 'SKU-K23', 'category_id' => $cat->id,
            'base_unit_id' => $u->id, 'price_tier_1' => 100000,
        ]);
        $this->stockBatch = StockBatch::create([
            'product_id' => $this->product->id, 'entity_id' => $g->id, 'supplier_id' => $sup->id,
            'purchase_price' => 50000, 'quantity_received' => 10, 'quantity_remaining' => 10,
            'unit_id' => $u->id, 'received_at' => now(),
        ]);
    }

    protected function makeSale(float $qty = 1): Sale
    {
        $sale = Sale::create([
            'invoice_number' => 'INV-K23-' . uniqid(),
            'subtotal' => 100000 * $qty, 'discount_amount' => 0,
            'tax_rate' => 0, 'tax_amount' => 0, 'grand_total' => 100000 * $qty,
            'payment_method' => 'cash', 'cash_received' => 100000 * $qty, 'change_amount' => 0,
            'tax_mode' => 'exclude', 'status' => 'completed', 'bon_status' => 'lunas',
            'cashier_id' => $this->user->id,
        ]);
        SaleItem::create([
            'sale_id' => $sale->id, 'product_id' => $this->product->id,
            'quantity' => $qty, 'unit_price' => 100000, 'subtotal' => 100000 * $qty, 'tax_amount' => 0,
        ]);
        $sale->items()->first()->itemBatches()->create([
            'stock_batch_id' => $this->stockBatch->id, 'quantity_deducted' => $qty, 'hpp_at_sale' => 50000,
        ]);
        return $sale;
    }

    public function test_fully_returned_sale_is_fully_returned(): void
    {
        $sale = $this->makeSale();
        app(SaleReturnService::class)->processReturn($sale->id,
            [['sale_item_id' => $sale->items->first()->id, 'quantity' => 1]], 'Full return');
        $res = $this->getJson('/api/sales?date=' . now()->format('Y-m-d'));
        $res->assertStatus(200);
        $data = collect($res->json())->firstWhere('id', $sale->id);
        $this->assertTrue($data['is_fully_returned'], 'Fully returned sale should have is_fully_returned=true');
    }

    public function test_partial_return_is_not_fully_returned(): void
    {
        $sale = $this->makeSale(2);
        app(SaleReturnService::class)->processReturn($sale->id,
            [['sale_item_id' => $sale->items->first()->id, 'quantity' => 1]], 'Partial return');
        $res = $this->getJson('/api/sales?date=' . now()->format('Y-m-d'));
        $res->assertStatus(200);
        $data = collect($res->json())->firstWhere('id', $sale->id);
        $this->assertFalse($data['is_fully_returned'], 'Partially returned sale should have is_fully_returned=false');
    }

    public function test_untouched_sale_is_not_fully_returned(): void
    {
        $sale = $this->makeSale();
        $res = $this->getJson('/api/sales?date=' . now()->format('Y-m-d'));
        $res->assertStatus(200);
        $data = collect($res->json())->firstWhere('id', $sale->id);
        $this->assertFalse($data['is_fully_returned'], 'Untouched sale should have is_fully_returned=false');
    }
}