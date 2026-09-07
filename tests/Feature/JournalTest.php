<?php

namespace Tests\Feature;

use App\Models\Entity;
use App\Models\JournalEntry;
use App\Models\User;
use App\Services\JournalService;
use Database\Seeders\AccountingSeeder;
use Database\Seeders\ChartOfAccountsPdfSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Pengujian JournalService untuk satu buku (entity_id nullable).
 *
 * Menguji: (1) pembuatan jurnal tanpa entity_id, (2) akun company-level
 * berfungsi sebagai jalur normal, (3) invarian integritas dasar.
 */
class JournalTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;
    protected JournalService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->actingAs($this->user);

        // Seed company-level accounts from PDF (entity_id = NULL)
        $this->seed(ChartOfAccountsPdfSeeder::class);
        $this->seed(AccountingSeeder::class);

        $this->service = new JournalService();
    }

    public function test_balanced_journal_without_entity_id_uses_company_accounts(): void
    {
        // Buat jurnal TANPA entity_id - menggunakan akun company-level
        $entry = $this->service->createEntry([
            'entry_date' => '2026-09-01',
            'posting_period' => '2026-09',
            'description' => 'Penjualan tunai',
            'created_by' => $this->user->id,
        ], [
            ['account_code' => '1-1110', 'debit' => 100000, 'credit' => 0, 'memo' => 'Kas masuk'],
            ['account_code' => '4-1100', 'debit' => 0, 'credit' => 100000, 'memo' => 'Penjualan'],
        ]);

        // Verifikasi header - entity_id boleh null
        $this->assertDatabaseHas('journal_entries', [
            'id' => $entry->id,
            'posting_period' => '2026-09',
        ]);

        // Verifikasi baris
        $this->assertCount(2, $entry->lines);
        $this->assertEqualsWithDelta(100000, $entry->lines->first()->debit, 0.01);
        $this->assertEqualsWithDelta(100000, $entry->lines->last()->credit, 0.01);
    }

    public function test_journal_with_entity_id_uses_company_accounts(): void
    {
        // entity_id: buat entitas baru (gudang utama contoh)
        $entity = Entity::create(['name' => 'Gudang Utama', 'is_active' => true]);

        $entry = $this->service->createEntry([
            'entity_id' => $entity->id,
            'entry_date' => '2026-09-01',
            'posting_period' => '2026-09',
            'description' => 'Penjualan tunai',
        ], [
            ['account_code' => '1-1110', 'debit' => 100000],
            ['account_code' => '4-1100', 'credit' => 100000],
        ]);

        $this->assertEquals(1, JournalEntry::count());
        $this->assertEquals($entity->id, $entry->entity_id);
    }

    public function test_unbalanced_journal_is_rejected(): void
    {
        try {
            $this->service->createEntry([
                'entry_date' => '2026-09-01',
            ], [
                ['account_code' => '1-1110', 'debit' => 100000],
                ['account_code' => '4-1100', 'credit' => 90000],
            ]);
            $this->fail('Expected InvalidArgumentException was not thrown.');
        } catch (\InvalidArgumentException $e) {
            $this->assertStringContainsString('seimbang', $e->getMessage());
        }

        $this->assertEquals(0, JournalEntry::count());
    }

    public function test_single_line_journal_is_rejected(): void
    {
        try {
            $this->service->createEntry([
                'entry_date' => '2026-09-01',
            ], [
                ['account_code' => '1-1110', 'debit' => 100000],
            ]);
            $this->fail('Expected InvalidArgumentException was not thrown.');
        } catch (\InvalidArgumentException $e) {
            $this->assertStringContainsString('minimal dua baris', $e->getMessage());
        }

        $this->assertEquals(0, JournalEntry::count());
    }

    public function test_negative_debit_or_credit_is_rejected(): void
    {
        try {
            $this->service->createEntry([
                'entry_date' => '2026-09-01',
                'posting_period' => '2026-09',
            ], [
                ['account_code' => '1-1110', 'debit' => 100, 'credit' => -50],
                ['account_code' => '4-1100', 'debit' => 0, 'credit' => 150],
            ]);
            $this->fail('Expected InvalidArgumentException was not thrown.');
        } catch (\InvalidArgumentException $e) {
            $this->assertStringContainsString('tidak boleh negatif', $e->getMessage());
        }

        $this->assertEquals(0, JournalEntry::count());
    }

    public function test_findAccount_returns_company_level_for_null_entity(): void
    {
        $account = $this->service->findAccount('1-1110', null);

        $this->assertNotNull($account);
        $this->assertEquals('1-1110', $account->code);
        $this->assertNull($account->entity_id, 'Akun harus company-level (entity_id = NULL)');
    }

    public function test_findAccount_falls_back_to_company_level(): void
    {
        // entity_id 999 tidak punya akun 1-1110 per-entity
        $account = $this->service->findAccount('1-1110', 999);

        $this->assertNotNull($account);
        $this->assertNull($account->entity_id, 'Harus fallback ke company-level');
    }

    public function test_line_with_both_debit_and_credit_is_rejected(): void
    {
        try {
            $this->service->createEntry([
                'entry_date' => '2026-09-01',
            ], [
                ['account_code' => '1-1110', 'debit' => 50000, 'credit' => 50000],
                ['account_code' => '4-1100', 'debit' => 50000, 'credit' => 50000],
            ]);
            $this->fail('Expected InvalidArgumentException was not thrown.');
        } catch (\InvalidArgumentException $e) {
            $this->assertStringContainsString('debit dan credit tidak boleh', $e->getMessage());
        }

        $this->assertEquals(0, JournalEntry::count());
    }

    public function test_line_with_both_debit_and_credit_zero_is_rejected(): void
    {
        try {
            $this->service->createEntry([
                'entry_date' => '2026-09-01',
            ], [
                ['account_code' => '1-1110', 'debit' => 0, 'credit' => 0],
                ['account_code' => '4-1100', 'debit' => 0, 'credit' => 0],
            ]);
            $this->fail('Expected InvalidArgumentException was not thrown.');
        } catch (\InvalidArgumentException $e) {
            $this->assertStringContainsString('setidaknya satu', $e->getMessage());
        }

        $this->assertEquals(0, JournalEntry::count());
    }

    public function test_duplicate_reference_does_not_create_double_journal(): void
    {
        // Tidak perlu membuat baris Sale — reference_type hanyalah string
        // dan reference_id hanyalah integer; tidak ada foreign key ke sales.
        // Fokus: unique index (reference_type, reference_id) menahan jurnal
        // ganda untuk referensi yang sama.
        $referenceType = 'App\Models\Sale';
        $referenceId   = 5; // id "fiktif" — tidak perlu ada di tabel sales

        // Buat jurnal pertama
        $entry = $this->service->createEntry([
            'entry_date' => '2026-09-01',
            'posting_period' => '2026-09',
            'reference_type' => $referenceType,
            'reference_id' => $referenceId,
            'description' => 'Penjualan via Sale #' . $referenceId,
        ], [
            ['account_code' => '1-1110', 'debit' => 100000],
            ['account_code' => '4-1100', 'credit' => 100000],
        ]);

        // Jurnal pertama berhasil — satu jurnal untuk referensi ini
        $this->assertEquals(1, JournalEntry::count());

        // Coba buat lagi dengan referensi yang sama → harus ditolak
        try {
            $this->service->createEntry([
                'entry_date' => '2026-09-01',
                'posting_period' => '2026-09',
                'reference_type' => $referenceType,
                'reference_id' => $referenceId,
                'description' => 'Penjualan duplikat',
            ], [
                ['account_code' => '1-1110', 'debit' => 100000],
                ['account_code' => '4-1100', 'credit' => 100000],
            ]);
            $this->fail('Expected InvalidArgumentException for duplicate reference.');
        } catch (\InvalidArgumentException $e) {
            $this->assertStringContainsString('sudah ada', $e->getMessage());
        }

        // Setelah penolakan, tetap hanya satu jurnal untuk referensi ini
        $this->assertEquals(
            1,
            JournalEntry::where('reference_type', $referenceType)
                ->where('reference_id', $referenceId)
                ->count()
        );
        $this->assertEquals(1, JournalEntry::count());
    }
}