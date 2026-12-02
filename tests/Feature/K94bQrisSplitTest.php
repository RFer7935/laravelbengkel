<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Product;
use App\Models\Category;
use App\Models\StockBatch;
use App\Models\Unit;
use App\Models\Entity;
use App\Models\Supplier;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\User;
use App\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

/**
 * K94b: Split Pembayaran menerima QRIS (dibukukan ke 1-1120 seperti QRIS tunggal).
 * tests dir .gitignored; git add -f required.
 */
class K94bQrisSplitTest extends TestCase
{
    use RefreshDatabase;

    protected User $kasir;
    protected Entity $entity;
    protected Supplier $supplier;
    protected Unit $unit;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(\Database\Seeders\RoleSeeder::class);
        $this->seed(\Database\Seeders\ChartOfAccountsPdfSeeder::class);
        $this->seed(\Database\Seeders\AccountingSeeder::class);

        $kasirRole = Role::where('name', 'kasir')->first();
        $this->kasir = User::factory()->create([
            'password' => 'password123',
            'role_id' => $kasirRole->id,
        ]);
        Auth::login($this->kasir);

        $this->entity = Entity::firstOrCreate(['name' => 'Toko Utama']);
        $this->supplier = Supplier::firstOrCreate(['name' => 'Supplier Test'], []);
        $this->unit = Unit::firstOrCreate(['name' => 'Pcs'], ['abbreviation' => 'P']);
    }

    protected function createProduct(float $price, float $stock = 10): Product
    {
        $category = Category::firstOrCreate(['name' => 'Sparepart']);

        $product = Product::create([
            'name' => 'Test Product ' . uniqid(),
            'sku'  => 'SKU-' . uniqid(),
            'category_id'   => $category->id,
            'base_unit_id'  => $this->unit->id,
            'price_tier_1'  => $price,
            'is_tax_exempt' => false,
            'product_type'  => 'product',
        ]);

        StockBatch::create([
            'product_id' => $product->id,
            'entity_id' => $this->entity->id,
            'supplier_id' => $this->supplier->id,
            'purchase_price' => round($price / 2, 2),
            'unit_cost' => round($price / 2, 2),
            'quantity_received' => $stock,
            'quantity_remaining' => $stock,
            'unit_id' => $this->unit->id,
            'received_at' => now(),
        ]);

        return $product;
    }

    protected function lineFor(JournalEntry $journal, string $code): ?JournalLine
    {
        $journal->loadMissing('lines.account');
        return $journal->lines->first(fn ($l) => $l->account?->code === $code);
    }

    protected function payload(Product $product, array $parts): array
    {
        return [
            'mode' => 'purchase',
            'tax_mode' => 'exclude',
            'items' => [['product_id' => $product->id, 'quantity' => 1, 'price_tier_used' => 1]],
            'payment_method' => 'cash',
            'cash_received' => 355200,
            'bon_status' => 'lunas',
            'split_payments' => $parts,
        ];
    }

    public function test_split_cash_and_qris_books_qris_to_bank_account(): void
    {
        $product = $this->createProduct(320000, 10);

        $this->postJson('/api/sales', $this->payload($product, [
            ['method' => 'cash', 'amount' => 177600],
            ['method' => 'qris', 'amount' => 177600],
        ]))->assertCreated();

        $sale = Sale::first();
        $this->assertEquals('qris', $sale->split_payments[1]['method']);

        $journal = JournalEntry::where('reference_type', Sale::class)->where('reference_id', $sale->id)->first();
        $this->assertNotNull($journal);
        $this->assertEquals(177600, (float) $this->lineFor($journal, '1-1110')->debit);
        $this->assertEquals(177600, (float) $this->lineFor($journal, '1-1120')->debit);
        $this->assertEqualsWithDelta(0, $journal->lines->sum('debit') - $journal->lines->sum('credit'), 0.01);
    }

    public function test_split_with_unknown_method_is_rejected(): void
    {
        $product = $this->createProduct(320000, 10);

        $this->postJson('/api/sales', $this->payload($product, [
            ['method' => 'cash', 'amount' => 177600],
            ['method' => 'ovo', 'amount' => 177600],
        ]))->assertStatus(422);
    }
}
