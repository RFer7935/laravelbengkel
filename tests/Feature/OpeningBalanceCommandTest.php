<?php

namespace Tests\Feature;

use App\Console\Commands\OpeningBalanceCommand;
use App\Models\ChartOfAccount;
use App\Models\Customer;
use App\Models\Entity;
use App\Models\JournalEntry;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\StockBatch;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Services\DerivedBalanceService;
use Database\Seeders\ChartOfAccountsPdfSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Tests\TestCase;

class OpeningBalanceCommandTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;
    protected Entity $entity;
    protected Unit $unit;
    protected Supplier $supplier;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();

        $this->entity = Entity::create(['name' => 'Gudang Utama', 'is_active' => true]);

        $this->unit = Unit::create(['name' => 'Pcs', 'abbreviation' => 'pcs']);

        $this->supplier = Supplier::create([
            'name' => 'Supplier Test',
            'phone' => '08123456789',
            'address' => 'Jl. Test 1',
        ]);
    }

    /**
     * Run the opening balance command and return [exitCode, output].
     */
    protected function runOpeningBalance(string $date, bool $dryRun = false): array
    {
        $command = $this->app->make(OpeningBalanceCommand::class);
        $command->setLaravel($this->app);

        $params = ['--date' => $date];
        if ($dryRun) {
            $params['--dry-run'] = true;
        }

        $input = new ArrayInput($params);
        $output = new BufferedOutput();

        $exitCode = $command->run($input, $output);

        return [(int) $exitCode, $output->fetch()];
    }

    protected function createServiceProduct(): Product
    {
        $category = \App\Models\Category::firstOrCreate(['name' => 'Sparepart']);

        return Product::create([
            'name' => 'Test Service Product',
            'sku' => 'SKU-SVC-' . uniqid(),
            'category_id' => $category->id,
            'base_unit_id' => $this->unit->id,
            'is_tax_exempt' => false,
            'product_type' => 'service',
            'price_tier_1' => 50000,
            'price_tier_2' => 50000,
            'price_tier_3' => 50000,
            'price_tier_4' => 50000,
        ]);
    }

    protected function createServiceSale(float $amount): Sale
    {
        $product = $this->createServiceProduct();

        $customer = Customer::create([
            'name' => 'Customer Test',
            'phone' => '08123456788',
            'address' => 'Jl. Customer 1',
        ]);

        // Use DB::table to ensure created_at is set correctly (Eloquent timestamps override)
        $saleId = DB::table('sales')->insertGetId([
            'invoice_number' => 'INV-SERV-' . uniqid(),
            'customer_id' => $customer->id,
            'subtotal' => $amount,
            'discount_amount' => 0,
            'tax_amount' => 0,
            'grand_total' => $amount,
            'payment_method' => 'cash',
            'cash_received' => $amount,
            'change_amount' => 0,
            'status' => Sale::STATUS_COMPLETED,
            'bon_status' => 'lunas',
            'cashier_id' => $this->user->id,
            'created_at' => '2026-09-14 10:00:00',
            'updated_at' => now(),
        ]);

        SaleItem::create([
            'sale_id' => $saleId,
            'product_id' => $product->id,
            'quantity' => 1,
            'unit_price' => $amount,
            'subtotal' => $amount,
        ]);

        return Sale::find($saleId);
    }

    protected function bookBalance(string $accountCode, string $date): float
    {
        $account = ChartOfAccount::where('code', $accountCode)->first();
        if (! $account) {
            return 0.0;
        }

        $row = DB::table('journal_lines')
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->where('journal_lines.account_id', $account->id)
            ->where('journal_entries.entry_date', '<=', $date)
            ->selectRaw('COALESCE(SUM(debit), 0) as total_debit, COALESCE(SUM(credit), 0) as total_credit')
            ->first();

        $raw = (float) ($row->total_debit ?? 0) - (float) ($row->total_credit ?? 0);

        return $account->normal_balance === 'debit' ? $raw : -$raw;
    }

    protected function derivedBalance(string $accountCode, string $date): float
    {
        $service = app(DerivedBalanceService::class);
        $balances = $service->balancesToDate($date);

        return (float) ($balances[$accountCode] ?? 0.0);
    }

    public function test_dry_run_does_not_create_journal_entries(): void
    {
        $this->createServiceSale(100000);

        $initialCount = JournalEntry::count();

        [$exitCode, $output] = $this->runOpeningBalance('2026-09-15', true);

        $this->assertEquals(0, $exitCode, 'Dry run harus exit 0');

        $this->assertEquals($initialCount, JournalEntry::count(), 'Dry run tidak boleh buat journal entry');
    }

    public function test_real_run_creates_balanced_journal(): void
    {
        $this->createServiceSale(150000);

        [$exitCode, $output] = $this->runOpeningBalance('2026-09-15', false);

        $this->assertEquals(0, $exitCode, 'Real run harus exit 0 ' . $output);

        $this->assertEquals(1, JournalEntry::count(), 'Harus ada satu journal entry');

        $entry = JournalEntry::where('entry_number', 'JSA-TRANSISI-001')->first();
        $this->assertNotNull($entry, 'Entry JSA-TRANSISI-001 harus ada');
        $this->assertGreaterThanOrEqual(2, $entry->lines()->count(), 'Minimal 2 baris jurnal');

        $totalDebit = $entry->lines()->sum('debit');
        $totalCredit = $entry->lines()->sum('credit');

        $this->assertEqualsWithDelta($totalDebit, $totalCredit, 0.01, 'Jurnal harus seimbang');
    }

    public function test_book_balance_equals_derived_balance_for_all_accounts(): void
    {
        $this->createServiceSale(200000);

        $date = '2026-09-15';

        [$exitCode, $output] = $this->runOpeningBalance($date, false);

        $this->assertEquals(0, $exitCode);

        $accounts = ChartOfAccount::where('is_active', true)
            ->where('code', '!=', '3-9000')
            ->get();

        foreach ($accounts as $account) {
            $bookBalance = $this->bookBalance($account->code, $date);
            $derivedBalance = $this->derivedBalance($account->code, $date);

            $this->assertEqualsWithDelta(
                $derivedBalance,
                $bookBalance,
                0.01,
                "Saldo buku vs turunan tidak cocok untuk akun {$account->code}"
            );
        }
    }

    public function test_idempotent_prevents_duplicate_entry(): void
    {
        $this->createServiceSale(100000);

        [$exitCode, $output] = $this->runOpeningBalance('2026-09-15', false);

        $this->assertEquals(0, $exitCode);

        $this->assertEquals(1, JournalEntry::count());

        [$exitCode2, $output2] = $this->runOpeningBalance('2026-09-15', false);

        $this->assertEquals(1, $exitCode2, 'Second run harus exit 1 (gagal)');

        $this->assertEquals(1, JournalEntry::count());
    }

    public function test_no_difference_creates_no_entry(): void
    {
        $date = '2026-09-15';

        $initialCount = JournalEntry::count();

        [$exitCode, $output] = $this->runOpeningBalance($date, false);

        $this->assertEquals(0, $exitCode);

        $this->assertEquals($initialCount, JournalEntry::count());
    }

    public function test_command_is_registered(): void
    {
        $command = $this->app->make(OpeningBalanceCommand::class);
        $this->assertStringContainsString('accounting:opening-balance', $command->getName());
    }
}