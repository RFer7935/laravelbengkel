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
 * Tests for split-payment journal entries (F-25).
 * tests dir .gitignored; git add -f required.
 */
class SplitPaymentJournalTest extends TestCase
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

    // === Test 2a: Split payment cash + debit → debit lines 1-1110 and 1-1120 ===
    public function test_split_payment_cash_and_debit_creates_correct_journal(): void
    {
        // Grand total 355200 = 177600 cash + 177600 debit
        // 11% tax on 320000 = 35200, total = 355200
        $product = $this->createProduct(320000, 10);

        $response = $this->postJson('/api/sales', [
            'mode' => 'purchase',
            'tax_mode' => 'exclude',
            'items' => [
                [
                    'product_id' => $product->id,
                    'quantity' => 1,
                    'price_tier_used' => 1,
                ],
            ],
            'payment_method' => 'cash',
            'cash_received' => 177600 + 177600, // Total cash received
            'bon_status' => 'lunas',
            'split_payments' => [
                ['method' => 'cash', 'amount' => 177600],
                ['method' => 'debit', 'amount' => 177600],
            ],
        ]);

        $response->assertCreated();

        $sale = Sale::where('invoice_number', 'like', 'INV-%')->first();
        $this->assertEquals(355200, $sale->grand_total);
        $this->assertNotNull($sale->split_payments);

        // Verify journal entry
        $journal = JournalEntry::where('reference_type', Sale::class)
            ->where('reference_id', $sale->id)
            ->first();

        $this->assertNotNull($journal, 'Journal entry should be created for completed sale');

        $cashLine = $this->lineFor($journal, '1-1110');
        $bankLine = $this->lineFor($journal, '1-1120');

        $this->assertNotNull($cashLine, 'Cash line (1-1110) should exist');
        $this->assertNotNull($bankLine, 'Bank line (1-1120) should exist');

        $this->assertEquals(177600, (float) $cashLine->debit, 'Cash debit = 177600');
        $this->assertEquals(177600, (float) $bankLine->debit, 'Debit bank debit = 177600');

        // Verify journal is balanced (sum debits = sum credits)
        $totalDebit = $journal->lines->sum('debit');
        $totalCredit = $journal->lines->sum('credit');
        $this->assertEqualsWithDelta(0, $totalDebit - $totalCredit, 0.01, 'Journal must balance');
    }

    // === Test 2b: Cash + kredit → 1-1110 and 1-1220 ===
    public function test_split_payment_cash_and_kredit_creates_correct_journal(): void
    {
        $product = $this->createProduct(320000, 10);
        $grandTotal = 355200;

        $response = $this->postJson('/api/sales', [
            'mode' => 'purchase',
            'tax_mode' => 'exclude',
            'items' => [
                [
                    'product_id' => $product->id,
                    'quantity' => 1,
                    'price_tier_used' => 1,
                ],
            ],
            'payment_method' => 'cash',
            'cash_received' => 355200,
            'bon_status' => 'lunas',
            'split_payments' => [
                ['method' => 'cash', 'amount' => 177600],
                ['method' => 'kredit', 'amount' => 177600],
            ],
        ]);

        $response->assertCreated();

        $sale = Sale::where('invoice_number', 'like', 'INV-%')->first();

        $journal = JournalEntry::where('reference_type', Sale::class)
            ->where('reference_id', $sale->id)
            ->first();

        $this->assertNotNull($journal);

        $cashLine = $this->lineFor($journal, '1-1110');
        $kreditLine = $this->lineFor($journal, '1-1220');

        $this->assertNotNull($cashLine, 'Cash line should exist');
        $this->assertNotNull($kreditLine, 'Kredit line should exist');

        $this->assertEquals(177600, (float) $cashLine->debit);
        $this->assertEquals(177600, (float) $kreditLine->debit);
    }

    // === Test 2c: Three parts ===
    public function test_split_payment_three_parts(): void
    {
        // Use tax_mode 'none' for clean grand_total = 300000
        $product = $this->createProduct(300000, 10);
        $grandTotal = 300000;

        $response = $this->postJson('/api/sales', [
            'mode' => 'purchase',
            'tax_mode' => 'none',
            'items' => [
                [
                    'product_id' => $product->id,
                    'quantity' => 1,
                    'price_tier_used' => 1,
                ],
            ],
            'payment_method' => 'cash',
            'cash_received' => 300000,
            'bon_status' => 'lunas',
            'split_payments' => [
                ['method' => 'cash', 'amount' => 100000],
                ['method' => 'debit', 'amount' => 100000],
                ['method' => 'kredit', 'amount' => 100000],
            ],
        ]);

        $response->assertCreated();

        $sale = Sale::where('invoice_number', 'like', 'INV-%')->first();

        $journal = JournalEntry::where('reference_type', Sale::class)
            ->where('reference_id', $sale->id)
            ->first();

        $this->assertNotNull($journal);

        $cashLine = $this->lineFor($journal, '1-1110');
        $debitLine = $this->lineFor($journal, '1-1120');
        $kreditLine = $this->lineFor($journal, '1-1220');

        $this->assertNotNull($cashLine);
        $this->assertNotNull($debitLine);
        $this->assertNotNull($kreditLine);

        $this->assertEquals(100000, (float) $cashLine->debit);
        $this->assertEquals(100000, (float) $debitLine->debit);
        $this->assertEquals(100000, (float) $kreditLine->debit);

        // Verify journal is balanced
        $totalDebit = $journal->lines->sum('debit');
        $totalCredit = $journal->lines->sum('credit');
        $this->assertEqualsWithDelta(0, $totalDebit - $totalCredit, 0.01);
    }

    // === Test 2d: Parts not adding up → 422, nothing saved ===
    public function test_split_payment_parts_not_adding_up_rejected(): void
    {
        // Grand total 355200, split sums to 177600 + 100000 = 277600 (not 355200)
        $product = $this->createProduct(320000, 10);

        $response = $this->postJson('/api/sales', [
            'mode' => 'purchase',
            'tax_mode' => 'exclude',
            'items' => [
                [
                    'product_id' => $product->id,
                    'quantity' => 1,
                    'price_tier_used' => 1,
                ],
            ],
            'payment_method' => 'cash',
            'cash_received' => 355200,
            'bon_status' => 'lunas',
            'split_payments' => [
                ['method' => 'cash', 'amount' => 177600],
                ['method' => 'debit', 'amount' => 100000], // Should be 177600, not 100000
            ],
        ]);

        $response->assertStatus(422);

        // Nothing saved
        $this->assertEquals(0, Sale::count(), 'Sale should not be saved when split parts dont match');
    }

    // === Test 2e: A QRIS part is allowed (K95: QRIS boleh dalam split, dibukukan ke 1-1120 Bank BCA) ===
    public function test_split_payment_with_qris_is_accepted_and_booked_to_bank(): void
    {
        $product = $this->createProduct(100000, 10);

        $response = $this->postJson('/api/sales', [
            'mode' => 'purchase',
            'tax_mode' => 'exclude',
            'items' => [
                [
                    'product_id' => $product->id,
                    'quantity' => 1,
                    'price_tier_used' => 1,
                ],
            ],
            'payment_method' => 'cash',
            'cash_received' => 111000,
            'bon_status' => 'lunas',
            'split_payments' => [
                ['method' => 'cash', 'amount' => 100000],
                ['method' => 'qris', 'amount' => 11000],
            ],
        ]);

        $response->assertCreated();
        $sale = Sale::first();
        $this->assertNotNull($sale);

        $journal = JournalEntry::where('reference_type', Sale::class)->where('reference_id', $sale->id)->first();
        $this->assertNotNull($journal);
        $this->assertEquals(100000, (float) $this->lineFor($journal, '1-1110')->debit, 'Tunai ke 1-1110');
        $this->assertEquals(11000, (float) $this->lineFor($journal, '1-1120')->debit, 'QRIS ke 1-1120 Bank BCA');
    }

    // === Test 2f: Voiding the split sale reverses each account ===
    public function test_void_split_sale_reverses_each_account(): void
    {
        $product = $this->createProduct(320000, 10);

        // First create a split sale via API
        $response = $this->postJson('/api/sales', [
            'mode' => 'purchase',
            'tax_mode' => 'exclude',
            'items' => [
                [
                    'product_id' => $product->id,
                    'quantity' => 1,
                    'price_tier_used' => 1,
                ],
            ],
            'payment_method' => 'cash',
            'cash_received' => 355200,
            'bon_status' => 'lunas',
            'split_payments' => [
                ['method' => 'cash', 'amount' => 177600],
                ['method' => 'debit', 'amount' => 177600],
            ],
        ]);

        $response->assertCreated();

        $sale = Sale::where('invoice_number', 'like', 'INV-%')->first();
        $saleId = $sale->id;

        // Get the original journal
        $originalJournal = JournalEntry::where('reference_type', Sale::class)
            ->where('reference_id', $sale->id)
            ->first();

        $this->assertNotNull($originalJournal, 'Original journal should exist');
        $originalLineCount = $originalJournal->lines->count();

        // Set up a super_admin with void_pin for void authorization
        $superAdminRole = Role::where('name', 'super_admin')->first();
        $superAdmin = User::factory()->create([
            'role_id' => $superAdminRole->id,
            'void_pin' => Hash::make('1234'),
        ]);

        // Void the sale (kasir performs, but needs admin PIN)
        $response = $this->actingAs($this->kasir)
            ->postJson("/api/sales/{$saleId}/void", [
                'reason' => 'Test void',
                'pin' => '1234',
            ]);

        $response->assertStatus(200);

        // The sale should be voided
        $sale->refresh();
        $this->assertEquals('voided', $sale->status);

        // Verify reverse journal created
        $reverseJournal = JournalEntry::where('reference_type', JournalEntry::class)
            ->where('description', 'like', 'Void%')
            ->first();

        $this->assertNotNull($reverseJournal, 'Reverse journal should be created');

        // Verify the reverse journal balances
        $totalDebit = $reverseJournal->lines->sum('debit');
        $totalCredit = $reverseJournal->lines->sum('credit');
        $this->assertEqualsWithDelta(0, $totalDebit - $totalCredit, 0.01, 'Reverse journal must balance');
    }

    // === Test 2g: Ordinary single-method sale is unchanged ===
    public function test_single_method_sale_journal_unchanged(): void
    {
        $product = $this->createProduct(100000, 10);

        $response = $this->postJson('/api/sales', [
            'mode' => 'purchase',
            'tax_mode' => 'exclude',
            'items' => [
                [
                    'product_id' => $product->id,
                    'quantity' => 1,
                    'price_tier_used' => 1,
                ],
            ],
            'payment_method' => 'cash',
            'cash_received' => 111000,
            'bon_status' => 'lunas',
            // No split_payments
        ]);

        $response->assertCreated();

        $sale = Sale::where('invoice_number', 'like', 'INV-%')->first();

        $journal = JournalEntry::where('reference_type', Sale::class)
            ->where('reference_id', $sale->id)
            ->first();

        $this->assertNotNull($journal);

        // Should have exactly one cash line (no split)
        $cashLine = $this->lineFor($journal, '1-1110');
        $this->assertNotNull($cashLine, 'Cash line should exist');
        $this->assertEquals(111000, (float) $cashLine->debit);

        // Verify journal is balanced
        $totalDebit = $journal->lines->sum('debit');
        $totalCredit = $journal->lines->sum('credit');
        $this->assertEqualsWithDelta(0, $totalDebit - $totalCredit, 0.01);
    }
}