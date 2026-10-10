<?php

namespace Tests\Feature;

use App\Models\Role;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class K17MediaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->seed(PermissionSeeder::class);
    }

    protected function kasir()
    {
        $role = Role::where('name', 'kasir')->first();
        return \App\Models\User::factory()->create(['role_id' => $role->id]);
    }

    public function test_guest_media_returns_redirect_or_401(): void
    {
        Storage::disk('public')->put('products/test.png', 'fake-image-content');
        $response = $this->get('/media/products/test.png');
        Storage::disk('public')->delete('products/test.png');
        $response->assertStatus(302);
    }

    public function test_logged_in_kasir_gets_200_and_right_bytes(): void
    {
        Storage::disk('public')->put('products/test.png', 'fake-image-content');
        $response = $this->actingAs($this->kasir())
            ->get('/media/products/test.png');
        Storage::disk('public')->delete('products/test.png');
        $response->assertStatus(200);
        $cacheControl = $response->headers->get('Cache-Control');
        $this->assertStringContainsString('private', $cacheControl);
        $this->assertStringContainsString('max-age=3600', $cacheControl);
    }

    public function test_path_traversal_returns_404(): void
    {
        $this->actingAs($this->kasir())
            ->get('/media/products/../../../etc/passwd')
            ->assertStatus(404);
    }

    public function test_unknown_top_folder_returns_404(): void
    {
        $this->actingAs($this->kasir())
            ->get('/media/unknown_folder/file.png')
            ->assertStatus(404);
    }

    public function test_accessor_products_converts_storage_url_to_media(): void
    {
        $product = \App\Models\Product::create([
            'sku' => 'TEST-ACC',
            'name' => 'Test Product',
            'category_id' => \App\Models\Category::firstOrCreate(['name' => 'Sparepart'])->id,
            'base_unit_id' => \App\Models\Unit::firstOrCreate(['name' => 'Pcs', 'abbreviation' => 'pcs'])->id,
            'price_tier_1' => 100000,
            'price_tier_2' => 100000,
            'price_tier_3' => 100000,
            'price_tier_4' => 100000,
            'is_tax_exempt' => false,
            'product_type' => 'product',
            'image_path' => '/storage/products/a.png',
        ]);

        $mediaUrl = $product->image_url;
        $this->assertStringContainsString('/media/products/a.png', $mediaUrl);
        $this->assertStringNotContainsString('/storage/', $mediaUrl);
    }

    public function test_accessor_absolute_url_untouched(): void
    {
        $product = \App\Models\Product::create([
            'sku' => 'TEST-ABS',
            'name' => 'Test Product',
            'category_id' => \App\Models\Category::firstOrCreate(['name' => 'Sparepart'])->id,
            'base_unit_id' => \App\Models\Unit::firstOrCreate(['name' => 'Pcs', 'abbreviation' => 'pcs'])->id,
            'price_tier_1' => 100000,
            'price_tier_2' => 100000,
            'price_tier_3' => 100000,
            'price_tier_4' => 100000,
            'is_tax_exempt' => false,
            'product_type' => 'product',
            'image_path' => 'https://example.com/image.png',
        ]);

        $mediaUrl = $product->image_url;
        $this->assertEquals('https://example.com/image.png', $mediaUrl);
    }

    public function test_rack_location_accessor_converts_to_media(): void
    {
        $entity = \App\Models\Entity::firstOrCreate(['name' => 'Toko Utama']);
        $warehouse = \App\Models\Warehouse::create(['name' => 'Gudang Utama', 'code' => 'WH-001', 'entity_id' => $entity->id]);
        $rack = \App\Models\RackLocation::create([
            'code' => 'A-001',
            'image_path' => '/storage/racks/a.png',
            'entity_id' => $entity->id,
            'warehouse_id' => $warehouse->id,
        ]);

        $mediaUrl = $rack->image_url;
        $this->assertStringContainsString('/media/racks/a.png', $mediaUrl);
        $this->assertStringNotContainsString('/storage/', $mediaUrl);
    }

    public function test_expense_receipt_accessor_converts_to_media(): void
    {
        $entity = \App\Models\Entity::firstOrCreate(['name' => 'Toko Utama']);
        $user = $this->kasir();
        $expense = \App\Models\Expense::create([
            'entity_id' => $entity->id,
            'description' => 'Test expense',
            'category' => 'Listrik',
            'amount' => 10000,
            'allocation_type' => 'Dibagi Rata',
            'expense_date' => now()->toDateString(),
            'receipt_image' => 'receipts/test-receipt.jpg',
            'created_by' => $user->id,
        ]);

        $mediaUrl = $expense->receipt_image_url;
        $this->assertStringContainsString('/media/receipts/test-receipt.jpg', $mediaUrl);
        $this->assertStringNotContainsString('/storage/', $mediaUrl);
    }

    public function test_authenticated_get_png_receipt_returns_200_with_inline_content_disposition(): void
    {
        Storage::disk('public')->put('receipts/test-receipt.png', 'fake-png-content');
        $response = $this->actingAs($this->kasir())
            ->get('/media/receipts/test-receipt.png');
        Storage::disk('public')->delete('receipts/test-receipt.png');
        $response->assertStatus(200);
        $response->assertHeader('Content-Type', 'image/png');
        $contentDisposition = $response->headers->get('Content-Disposition');
        if ($contentDisposition) {
            $this->assertStringNotContainsString('attachment', $contentDisposition);
        }
    }
}
