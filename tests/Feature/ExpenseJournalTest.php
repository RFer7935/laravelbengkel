<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\User;
use App\Models\Entity;
use App\Models\Expense;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Services\ExpenseJournalService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\Auth;
use App\Exceptions\JournalException;

/**
 * Tests untuk ExpenseJournalService dan integrasi dengan ExpenseController::approve.
 * tests dir .gitignored; git add -f required.
 */
class ExpenseJournalTest extends TestCase
{
    use RefreshDatabase;

    protected ExpenseJournalService $journalService;
    protected User $user;
    protected Entity $entity;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $role = \App\Models\Role::where('name', 'super_admin')->first();
        $this->user = User::factory()->create(['role_id' => $role->id]);
        Auth::login($this->user);

        $this->entity = Entity::create(['name' => 'Lokasi Utama', 'type' => 'warehouse']);

        $this->journalService = app(ExpenseJournalService::class);
    }

    protected function createExpense(array $overrides = []): Expense
    {
        return Expense::create(array_merge([
            'description'     => 'Pengeluaran test',
            'category'        => 'Kebersihan',
            'amount'          => 100000,
            'allocation_type' => 'Dibagi Rata',
            'expense_date'    => now()->subDays(3)->format('Y-m-d'),
            'entity_id'       => $this->entity->id,
            'created_by'      => $this->user->id,
            'status'          => 'approved',
        ], $overrides));
    }

    protected function assertJournalBalanced(JournalEntry $journal): void
    {
        $dr = $journal->lines->sum('debit');
        $cr = $journal->lines->sum('credit');
        $this->assertEqualsWithDelta(0, $dr - $cr, 0.01,
            "Jurnal tidak seimbang: debit={$dr}, credit={$cr}");
    }

    protected function lineFor(JournalEntry $journal, string $code): ?JournalLine
    {
        $journal->loadMissing('lines.account');

        return $journal->lines->first(fn (JournalLine $line) => $line->account?->code === $code);
    }

    // === Test 1: Approve pengeluaran -> jurnal terbentuk, seimbang, debit beban, kredit 1-1110 ===
    public function test_expense_journal_created_on_approval(): void
    {
        $expense = $this->createExpense(['status' => 'approved']);

        $journal = $this->journalService->createForApproval($expense);

        $this->assertNotNull($journal);
        $this->assertJournalBalanced($journal);
        $this->assertEquals(1, JournalEntry::count());

        // Debit di akun beban (6-4002 untuk 'Kebersihan')
        $beban = $this->lineFor($journal, '6-4002');
        $this->assertNotNull($beban, 'Baris beban harus ada');
        $this->assertEquals(100000, $beban->debit);

        // Kredit di 1-1110 KAS KECIL
        $kas = $this->lineFor($journal, '1-1110');
        $this->assertNotNull($kas);
        $this->assertEquals(100000, $kas->credit);
    }

    // === Test 2: entry_date = expense_date (bukan tanggal approve) ===
    public function test_journal_entry_date_equals_expense_date_not_approve_date(): void
    {
        $expenseDate = now()->subDays(10)->format('Y-m-d');
        $expense = $this->createExpense([
            'status' => 'approved',
            'expense_date' => $expenseDate,
            'amount' => 50000,
        ]);

        $journal = $this->journalService->createForApproval($expense);

        $this->assertNotNull($journal);
        $this->assertEquals($expenseDate, $journal->entry_date->format('Y-m-d'));
        $this->assertEquals(substr($expenseDate, 0, 7), $journal->posting_period);
    }

    // === Test 3: Kategori tak dikenal -> JournalException, status tidak berubah ===
    public function test_unknown_category_throws_exception_status_not_changed(): void
    {
        $expense = Expense::create([
            'description'     => 'Test unknown category',
            'category'        => 'UnknownCategoryThatDoesNotExist',
            'amount'          => 100000,
            'allocation_type' => 'Dibagi Rata',
            'expense_date'    => now()->format('Y-m-d'),
            'entity_id'       => $this->entity->id,
            'created_by'      => $this->user->id,
            'status'          => 'pending',
        ]);

        $response = $this->actingAs($this->user)
            ->postJson("/api/expenses/{$expense->id}/approve");

        $response->assertStatus(500);
        $response->assertJsonPath('error_code', 'journal_failed');
        $response->assertJsonPath('details', 'Kategori pengeluaran \'UnknownCategoryThatDoesNotExist\' tidak dikenali — tidak ada pemetaan akun.');

        // Status tetap pending (rollback karena journal gagal)
        $expense->refresh();
        $this->assertEquals('pending', $expense->status);

        // Tidak ada jurnal
        $this->assertEquals(0, JournalEntry::count());
    }

    // === Test 4: Approve dua kali tidak bikin jurnal ganda ===
    public function test_approve_twice_no_duplicate_journal(): void
    {
        $expense = $this->createExpense([
            'status' => 'pending',
            'amount' => 200000,
        ]);

        // Approve pertama — sukses
        $response1 = $this->actingAs($this->user)
            ->postJson("/api/expenses/{$expense->id}/approve");

        $response1->assertStatus(200);
        $this->assertEquals(1, JournalEntry::count());

        // Approve kedua — status sudah approved, return 422
        $response2 = $this->actingAs($this->user)
            ->postJson("/api/expenses/{$expense->id}/approve");

        $response2->assertStatus(422);
        $response2->assertJsonStructure(['message']);

        // Masih hanya 1 jurnal
        $this->assertEquals(1, JournalEntry::count());
    }

    // === Test 5: Expense pending/rejected tidak punya jurnal ===
    public function test_pending_and_rejected_expense_creates_no_journal(): void
    {
        // Pending expense
        $pendingExpense = $this->createExpense(['status' => 'pending', 'amount' => 75000]);

        $this->expectException(JournalException::class);
        $this->journalService->createForApproval($pendingExpense);
    }

    public function test_rejected_expense_creates_no_journal(): void
    {
        $rejectedExpense = $this->createExpense(['status' => 'rejected', 'amount' => 75000]);

        $this->expectException(JournalException::class);
        $this->journalService->createForApproval($rejectedExpense);
    }

    // === Bonus: idempotensi service createForApproval ===
    public function test_service_create_for_approval_is_idempotent(): void
    {
        $expense = $this->createExpense(['status' => 'approved', 'amount' => 150000]);

        // Call service twice
        $journal1 = $this->journalService->createForApproval($expense);
        $this->assertNotNull($journal1);
        $this->assertEquals(1, JournalEntry::count());

        // Second call throws JournalException (duplicate reference)
        $this->expectException(JournalException::class);
        $this->journalService->createForApproval($expense->fresh());
    }

    // === Test: Kategori 'Alat Tulis' pakai akun 6-1102 ===
    public function test_category_alat_tulis_uses_account_6_1102(): void
    {
        $expense = $this->createExpense([
            'category' => 'Alat Tulis',
            'status'   => 'approved',
            'amount'   => 25000,
        ]);

        $journal = $this->journalService->createForApproval($expense);

        $beban = $this->lineFor($journal, '6-1102');
        $this->assertNotNull($beban, 'Alat Tulis harus pakai akun 6-1102');
        $this->assertEquals(25000, $beban->debit);
    }

    // === Test: Kategori 'Utilitas' pakai akun 6-1100 ===
    public function test_category_utilitas_uses_account_6_1100(): void
    {
        $expense = $this->createExpense([
            'category' => 'Utilitas',
            'status'   => 'approved',
            'amount'   => 120000,
        ]);

        $journal = $this->journalService->createForApproval($expense);

        $beban = $this->lineFor($journal, '6-1100');
        $this->assertNotNull($beban);
        $this->assertEquals(120000, $beban->debit);
    }

    // === Test: Kategori 'Suku Cadang Urgent' pakai akun 6-9001 ===
    public function test_category_suku_cadang_urgent_uses_account_6_9001(): void
    {
        $expense = $this->createExpense([
            'category' => 'Suku Cadang Urgent',
            'status'   => 'approved',
            'amount'   => 175000,
        ]);

        $journal = $this->journalService->createForApproval($expense);

        $this->assertNotNull($this->lineFor($journal, '6-9001'));
        $this->assertEquals(175000, $this->lineFor($journal, '6-9001')->debit);
    }

    // === Test: Service menolak akun header (non-postable) ===
    // Verifikasi penjagaan agar akun header seperti 6-1000 tidak bisa diposting
    public function test_account_header_throws_exception_not_postable(): void
    {
        $expense = $this->createExpense([
            'category' => 'Kebersihan',
            'status'   => 'approved',
            'amount'   => 100000,
        ]);

        // Mock JournalService::findAccount untuk mengembalikan akun HEADER (bukan detail)
        $mockService = $this->createMock(\App\Services\JournalService::class);

        // Buat objek akun HEADER (6-1000 = BIAYA UMUM) — node_type header tidak postable
        $headerAccount = new \App\Models\ChartOfAccount();
        $headerAccount->code = '6-1000';
        $headerAccount->name = 'BIAYA UMUM';
        $headerAccount->node_type = 'header';
        $headerAccount->is_active = true;

        $mockService->method('findAccount')
            ->with('6-4002', $this->entity->id)
            ->willReturn($headerAccount);

        app()->instance(\App\Services\JournalService::class, $mockService);

        $service = app(ExpenseJournalService::class);

        $this->expectException(JournalException::class);
        $this->expectExceptionMessage('akun HEADER');

        $service->createForApproval($expense);
    }
}