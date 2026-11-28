<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Entity;
use App\Models\Product;
use App\Models\Role;
use App\Models\SaleItem;
use App\Models\StockBatch;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Support\PriceTiers;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class K39PriceTierSettingsTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role): User
    {
        $this->seed(RoleSeeder::class);
        return User::factory()->create(['role_id' => Role::where('name', $role)->first()->id]);
    }

    private function payload(bool $active2 = true): array
    {
        return ['tiers' => [
            ['tier' => 1, 'label' => 'Umum', 'active' => false], // tier 1 dipaksa aktif
            ['tier' => 2, 'label' => 'Montir', 'active' => $active2],
            ['tier' => 3, 'label' => 'Agen', 'active' => true],
            ['tier' => 4, 'label' => 'Dealer', 'active' => true],
        ]];
    }

    public function test_defaults(): void
    {
        $this->actingAs($this->user('kasir'));
        $res = $this->getJson('/api/price-tiers')->assertOk();
        $this->assertCount(4, $res->json('data'));
        $this->assertSame('Tier 2 - Grosir', $res->json('data.1.label'));
        $this->assertTrue($res->json('data.3.active'));
    }

    public function test_admin_can_update_and_tier1_stays_active(): void
    {
        $this->actingAs($this->user('super_admin'));
        $this->putJson('/api/price-tiers', $this->payload(false))->assertOk();
        $this->assertSame('Montir', PriceTiers::label(2));
        $this->assertFalse(PriceTiers::isActive(2));
        $this->assertTrue(PriceTiers::isActive(1));
        $this->assertSame([1, 3, 4], array_keys(PriceTiers::active()));
    }

    public function test_label_too_long_rejected(): void
    {
        $this->actingAs($this->user('super_admin'));
        $p = $this->payload();
        $p['tiers'][0]['label'] = str_repeat('x', 31);
        $this->putJson('/api/price-tiers', $p)->assertStatus(422);
    }

    public function test_kasir_cannot_update(): void
    {
        $this->actingAs($this->user('kasir'));
        $this->putJson('/api/price-tiers', $this->payload())->assertStatus(403);
    }

    public function test_inactive_tier_is_priced_at_tier_1(): void
    {
        $this->actingAs($this->user('kasir'));
        PriceTiers::save($this->payload(false)['tiers']);

        $unit = Unit::firstOrCreate(['name' => 'Pcs K39'], ['abbreviation' => 'pcs']);
        $entity = Entity::firstOrCreate(['name' => 'Toko Utama']);
        $product = Product::create([
            'sku' => 'K39-1', 'name' => 'Produk K39',
            'category_id' => Category::firstOrCreate(['name' => 'Sparepart'])->id,
            'brand_id' => Brand::firstOrCreate(['name' => 'BrandA'])->id,
            'base_unit_id' => $unit->id, 'product_type' => 'product',
            'price_tier_1' => 100000, 'price_tier_2' => 90000, 'price_tier_3' => 80000, 'price_tier_4' => 70000,
            'is_active' => true,
        ]);
        StockBatch::create([
            'product_id' => $product->id, 'entity_id' => $entity->id,
            'supplier_id' => Supplier::firstOrCreate(['name' => 'Sup K39'], [])->id,
            'purchase_price' => 50000, 'unit_cost' => 50000, 'quantity_received' => 10,
            'quantity_remaining' => 10, 'unit_id' => $unit->id, 'received_at' => now(),
        ]);
        $customer = Customer::create([
            'name' => 'Cust K39', 'phone' => '081234567890', 'address' => 'x',
            'business_type' => 'bengkel', 'price_tier' => 2,
        ]);

        $sale = fn (array $extra) => $this->postJson('/api/sales', $extra + [
            'customer_name' => 'X', 'mode' => 'purchase', 'tax_mode' => 'exclude',
            'items' => [['product_id' => $product->id, 'quantity' => 1, 'price_tier_used' => 2,
                'discount_amount' => 0, 'discount_type' => 'fixed', 'custom_print_name' => 'T']],
            'payment_method' => 'cash', 'cash_received' => 200000, 'bon_status' => 'lunas',
        ])->assertCreated();

        $sale(['customer_id' => $customer->id]);   // pelanggan tier nonaktif
        $sale([]);                                  // tier kiriman browser nonaktif

        foreach (SaleItem::all() as $item) {
            $this->assertEquals(100000, $item->unit_price);
            $this->assertEquals(1, $item->price_tier_used);
        }
        $this->assertSame(2, SaleItem::count());
    }

    public function test_views_use_custom_labels_and_hide_inactive_tier(): void
    {
        $admin = $this->user('super_admin');
        PriceTiers::save([
            ['tier' => 1, 'label' => 'LabelSatu', 'active' => true],
            ['tier' => 2, 'label' => 'LabelDua', 'active' => false],
            ['tier' => 3, 'label' => 'LabelTiga', 'active' => true],
            ['tier' => 4, 'label' => 'LabelEmpat', 'active' => true],
        ]);
        $this->actingAs($admin);
        foreach (['/pos-transaction', '/admin/customer', '/admin/catalog', '/admin/master-data'] as $url) {
            $html = $this->get($url)->assertOk()->getContent();
            $this->assertStringContainsString('LabelSatu', $html, $url);
            $this->assertStringContainsString('LabelTiga', $html, $url);
            $this->assertStringNotContainsString('Tier 3 - Agen', $html, $url);
        }
        $pos = $this->get('/pos-transaction')->getContent();
        $this->assertStringNotContainsString('id="tab-bengkel"', $pos);
        $this->assertStringContainsString('id="tab-langganan"', $pos);
        $cust = $this->get('/admin/customer')->getContent();
        $this->assertStringNotContainsString('<option value="2">LabelDua', $cust);
        $this->assertStringContainsString('<option value="3">LabelTiga', $cust);
        $settings = $this->get('/admin/settings')->assertOk()->getContent();
        $this->assertStringContainsString('id="tier-label-2"', $settings);
    }
}
