<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Product;
use App\Models\StockBatch;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Entity;
use App\Models\Employee;
use App\Models\User;
use App\Models\Role;
use App\Models\JournalEntry;
use Database\Seeders\RoleSeeder;

class PegawaiCompleteOwnJobTest extends TestCase
{
    protected User $kasirUser;
    protected User $pegawaiUser;
    protected User $pegawaiNoEmployeeUser;
    protected Employee $myEmployee;
    protected Employee $otherEmployee;
    protected Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);

        $kasirRole = Role::where('name', 'kasir')->first();
        $this->kasirUser = User::factory()->create(['role_id' => $kasirRole->id]);

        $pegawaiRole = Role::where('name', 'pegawai')->first();
        $this->pegawaiUser = User::factory()->create(['role_id' => $pegawaiRole->id]);
        $this->pegawaiNoEmployeeUser = User::factory()->create(['role_id' => $pegawaiRole->id]);

        $entity = Entity::firstOrCreate(['name' => 'Toko Utama']);
        $supplier = Supplier::firstOrCreate(['name' => 'Supplier Test']);
        $unit = Unit::firstOrCreate(['name' => 'Pcs Test'], ['abbreviation' => 'pcs']);
        $brand = Brand::firstOrCreate(['name' => 'BrandA']);
        $cat = Category::firstOrCreate(['name' => 'Sparepart']);

        $this->myEmployee = Employee::create([
            'name' => 'My Mechanic',
            'position' => 'Mechanic',
            'base_salary' => 3000000,
            'commission_percent' => 10,
            'is_active' => true,
            'user_id' => $this->pegawaiUser->id,
        ]);

        $this->otherEmployee = Employee::create([
            'name' => 'Other Mechanic',
            'position' => 'Mechanic',
            'base_salary' => 3000000,
            'commission_percent' => 10,
            'is_active' => true,
        ]);

        $this->product = Product::firstOrCreate(
            ['sku' => 'SKU-TEST-PEKERJAAN'],
            ['name' => 'Produk Test', 'unit_id' => $unit->id, 'base_unit_id' => $unit->id, 'brand_id' => $brand->id, 'category_id' => $cat->id, 'entity_id' => $entity->id, 'selling_price' => 100000, 'purchase_price' => 80000, 'is_active' => true,
             'price_tier_1' => 100000, 'price_tier_2' => 100000, 'price_tier_3' => 100000, 'price_tier_4' => 100000]
        );

        StockBatch::create([
            'product_id' => $this->product->id,
            'entity_id' => $entity->id,
            'supplier_id' => $supplier->id,
            'unit_id' => $unit->id,
            'quantity_received' => 10,
            'quantity_remaining' => 10,
            'purchase_price' => 80000,
            'received_at' => now(),
        ]);
    }

    protected function createSale(float $subtotal = 100000, string $status = 'in_progress', ?int $mechanicId = null, string $saleStatus = 'in_progress'): Sale
    {
        $taxMode = 'exclude';
        $tax = round($subtotal * 0.11, 2);
        $grandTotal = $subtotal + $tax;

        $sale = Sale::create([
            'invoice_number' => 'INV-TEST-' . uniqid(),
            'customer_id' => null,
            'subtotal' => $subtotal,
            'discount_amount' => 0,
            'discount_type' => 'fixed',
            'tax_rate' => 11,
            'tax_amount' => $tax,
            'grand_total' => $grandTotal,
            'payment_method' => 'cash',
            'cash_received' => $grandTotal,
            'change_amount' => 0,
            'status' => $saleStatus,
            'bon_status' => 'lunas',
            'mode' => 'install',
            'mechanic_id' => $mechanicId ?? $this->myEmployee->id,
            'cashier_id' => $this->kasirUser->id,
        ]);

        $saleItem = SaleItem::create([
            'sale_id' => $sale->id,
            'product_id' => $this->product->id,
            'quantity' => 1,
            'unit_price' => $subtotal,
            'discount_amount' => 0,
            'discount_type' => 'fixed',
            'subtotal' => $subtotal,
            'tax_amount' => $tax,
            'tax_rate' => 11,
        ]);

        $batch = $this->product->stockBatches()->first();
        $saleItem->itemBatches()->create([
            'stock_batch_id' => $batch->id,
            'quantity_deducted' => 1,
            'hpp_at_sale' => $batch->purchase_price,
        ]);

        return $sale;
    }

    public function test_pegawai_completes_own_in_progress_install_sale(): void
    {
        $sale = $this->createSale(100000, 'in_progress', $this->myEmployee->id, 'in_progress');

        $journalCountBefore = JournalEntry::where('reference_type', Sale::class)
            ->where('reference_id', $sale->id)->count();

        $response = $this->actingAs($this->pegawaiUser)
            ->putJson("/api/sales/{$sale->id}/status", ['status' => 'completed']);

        $response->assertStatus(200);
        $sale->refresh();
        $this->assertEquals('completed', $sale->status);

        $journal = JournalEntry::where('reference_type', Sale::class)
            ->where('reference_id', $sale->id)->first();
        $this->assertNotNull($journal, 'Completion journal should exist');

        $dr = $journal->lines()->sum('debit');
        $cr = $journal->lines()->sum('credit');
        $this->assertEqualsWithDelta(0, $dr - $cr, 0.01, 'Journal must balance');
    }

    public function test_pegawai_cannot_complete_other_mechanic_sale(): void
    {
        $sale = $this->createSale(100000, 'in_progress', $this->otherEmployee->id, 'in_progress');

        $response = $this->actingAs($this->pegawaiUser)
            ->putJson("/api/sales/{$sale->id}/status", ['status' => 'completed']);

        $response->assertStatus(403);
        $sale->refresh();
        $this->assertEquals('in_progress', $sale->status);
    }

    public function test_pegawai_cannot_complete_voided_sale(): void
    {
        $sale = $this->createSale(100000, 'in_progress', $this->myEmployee->id, 'in_progress');

        $response = $this->actingAs($this->pegawaiUser)
            ->putJson("/api/sales/{$sale->id}/status", ['status' => 'cancelled']);

        $response->assertStatus(403);
        $sale->refresh();
        $this->assertEquals('in_progress', $sale->status);
    }

    public function test_pegawai_cannot_complete_already_completed_sale(): void
    {
        $sale = $this->createSale(100000, 'completed', $this->myEmployee->id, 'completed');

        $response = $this->actingAs($this->pegawaiUser)
            ->putJson("/api/sales/{$sale->id}/status", ['status' => 'completed']);

        $response->assertStatus(403);
        $sale->refresh();
        $this->assertEquals('completed', $sale->status);
    }

    public function test_kasir_can_complete_in_progress_sale(): void
    {
        $sale = $this->createSale(100000, 'in_progress', $this->myEmployee->id, 'in_progress');

        $journalCountBefore = JournalEntry::where('reference_type', Sale::class)
            ->where('reference_id', $sale->id)->count();

        $response = $this->actingAs($this->kasirUser)
            ->putJson("/api/sales/{$sale->id}/status", ['status' => 'completed']);

        $response->assertStatus(200);
        $sale->refresh();
        $this->assertEquals('completed', $sale->status);
    }

    public function test_pegawai_with_no_employee_row_gets_403(): void
    {
        $sale = $this->createSale(100000, 'in_progress', $this->otherEmployee->id, 'in_progress');

        $response = $this->actingAs($this->pegawaiNoEmployeeUser)
            ->putJson("/api/sales/{$sale->id}/status", ['status' => 'completed']);

        $response->assertStatus(403);
    }
}