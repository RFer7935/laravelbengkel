<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Unit;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Tests for F-13: Product audit noise reduction.
 * Creating a product should yield exactly ONE "created" audit row.
 * Editing one field should yield exactly ONE "updated" row with that field.
 * tests/Feature/ProductAuditNoiseTest.php
 */
class ProductAuditNoiseTest extends TestCase
{
    use RefreshDatabase;

    protected User $superAdmin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);

        $superAdminRole = Role::where('name', 'super_admin')->first();
        $this->superAdmin = User::create([
            'name' => 'Admin',
            'username' => 'admin_audit',
            'email' => 'admin_audit@test.local',
            'password' => bcrypt('password'),
            'role_id' => $superAdminRole->id,
            'is_active' => true,
        ]);

        Category::firstOrCreate(['name' => 'Sparepart']);
        Unit::firstOrCreate(['name' => 'Pcs'], ['abbreviation' => 'P']);
    }

    public function test_create_product_yields_exactly_one_create_audit(): void
    {
        $this->actingAs($this->superAdmin);

        $response = $this->postJson('/api/products', [
            'name' => 'Produk Baru',
            'sku' => 'PB-001',
            'category_id' => Category::first()->id,
            'brand_id' => null,
            'base_unit_id' => Unit::first()->id,
            'product_type' => 'product',
            'price_tier_1' => 100000,
            'price_tier_2' => 90000,
            'price_tier_3' => 80000,
            'price_tier_4' => 70000,
            'is_tax_exempt' => false,
            'notes' => 'Test product',
        ]);

        $response->assertCreated();

        $auditLogs = AuditLog::where('subject_type', Product::class)
            ->where('created_at', '>', now()->subMinute())
            ->get();

        $createCount = $auditLogs->where('action', 'create')->count();
        $updateCount = $auditLogs->where('action', 'update')->count();

        $this->assertEquals(1, $createCount, 'There should be exactly ONE create audit log');
        $this->assertEquals(0, $updateCount, 'There should be ZERO update audit logs on create');
    }

    public function test_update_single_field_yields_exactly_one_update_audit_with_changed_field(): void
    {
        $this->actingAs($this->superAdmin);

        $product = Product::create([
            'name' => 'Produk Asal',
            'sku' => 'SKU-ORIG',
            'category_id' => Category::first()->id,
            'base_unit_id' => Unit::first()->id,
            'product_type' => 'product',
            'price_tier_1' => 100000,
            'price_tier_2' => 100000,
            'price_tier_3' => 100000,
            'price_tier_4' => 100000,
            'is_sellable' => true,
        ]);

        AuditLog::where('subject_type', Product::class)->delete();

        $response = $this->putJson("/api/products/{$product->id}", [
            'name' => 'Produk Diubah',
        ]);

        $response->assertOk();

        $auditLogs = AuditLog::where('subject_type', Product::class)
            ->where('subject_id', $product->id)
            ->get();

        $updateCount = $auditLogs->where('action', 'update')->count();
        $this->assertEquals(1, $updateCount, 'There should be exactly ONE update audit log');

        $updateLog = $auditLogs->where('action', 'update')->first();
        $this->assertNotNull($updateLog, 'Update audit log should exist');

        $changes = $updateLog->new_values;
        $this->assertArrayHasKey('name', $changes, 'The audit log should contain the changed field "name"');
        $this->assertEquals('Produk Diubah', $changes['name']);

        $oldValues = $updateLog->old_values;
        $this->assertArrayHasKey('name', $oldValues, 'Old value should be recorded');
        $this->assertEquals('Produk Asal', $oldValues['name']);
    }

    public function test_create_product_with_barcodes_no_extra_update_logs(): void
    {
        $this->actingAs($this->superAdmin);

        AuditLog::query()->delete();

        $response = $this->postJson('/api/products', [
            'name' => 'Produk Barcode',
            'sku' => 'PB-BARCODE',
            'category_id' => Category::first()->id,
            'base_unit_id' => Unit::first()->id,
            'product_type' => 'product',
            'price_tier_1' => 100000,
            'price_tier_2' => 90000,
            'price_tier_3' => 80000,
            'price_tier_4' => 70000,
            'barcodes' => ['BARCODE001', 'BARCODE002'],
        ]);

        $response->assertCreated();

        $auditLogs = AuditLog::where('subject_type', Product::class)->get();
        $createCount = $auditLogs->where('action', 'create')->count();
        $updateCount = $auditLogs->where('action', 'update')->count();

        $this->assertEquals(1, $createCount, 'There should be exactly ONE create audit log');
        $this->assertEquals(0, $updateCount, 'There should be ZERO update audit logs on create');
    }

    public function test_create_product_with_hpp_no_extra_update_logs(): void
    {
        $this->actingAs($this->superAdmin);

        AuditLog::query()->delete();

        $response = $this->postJson('/api/products', [
            'name' => 'Produk HPP',
            'sku' => 'PB-HPP',
            'category_id' => Category::first()->id,
            'base_unit_id' => Unit::first()->id,
            'product_type' => 'product',
            'price_tier_1' => 100000,
            'price_tier_2' => 90000,
            'price_tier_3' => 80000,
            'price_tier_4' => 70000,
            'hpp' => 50000,
        ]);

        $response->assertCreated();

        $auditLogs = AuditLog::where('subject_type', Product::class)->get();
        $createCount = $auditLogs->where('action', 'create')->count();
        $updateCount = $auditLogs->where('action', 'update')->count();

        $this->assertEquals(1, $createCount, 'There should be exactly ONE create audit log');
        $this->assertEquals(0, $updateCount, 'There should be ZERO update audit logs even when hpp is provided');
    }
}
