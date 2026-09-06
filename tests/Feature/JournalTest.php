<?php

namespace Tests\Feature;

use App\Models\ChartOfAccount;
use App\Models\Entity;
use App\Models\JournalEntry;
use App\Models\Sale;
use App\Models\User;
use App\Services\JournalService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class JournalTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;
    protected Entity $entity;
    protected JournalService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->actingAs($this->user);

        $this->entity = Entity::create([
            'name' => 'Toko Utama',
            'is_active' => true,
        ]);

        // Buat akun untuk entitas ini (kode format 4-1100 seperti PDF standar)
        ChartOfAccount::create([
            'entity_id' => $this->entity->id,
            'code' => '1-1110',
            'name' => 'Kas Kecil',
            'type' => 'asset',
            'normal_balance' => 'debit',
            'is_active' => true,
        ]);

        ChartOfAccount::create([
            'entity_id' => $this->entity->id,
            'code' => '4-1100',
            'name' => 'Pendapatan Jual',
            'type' => 'revenue',
            'normal_balance' => 'credit',
            'is_active' => true,
        ]);

        $this->service = new JournalService();
    }

    public function test_balanced_journal_is_saved_with_correct_header_and_lines()
    {
        $entry = $this->service->createEntry([
            'entity_id' => $this->entity->id,
            'entry_date' => '2026-09-01',
            'posting_period' => '2026-09',
            'description' => 'Penjualan tunai',
            'created_by' => $this->user->id,
        ], [
            ['account_code' => '1-1110', 'debit' => 100000, 'credit' => 0, 'memo' => 'Kas masuk'],
            ['account_code' => '4-1100', 'debit' => 0, 'credit' => 100000, 'memo' => 'Penjualan'],
        ]);

        // Verifikasi header
        $this->assertDatabaseHas('journal_entries', [
            'id' => $entry->id,
            'entity_id' => $this->entity->id,
            'posting_period' => '2026-09',
        ]);

        // Verifikasi baris
        $this->assertCount(2, $entry->lines);
        $this->assertEqualsWithDelta(100000, $entry->lines->first()->debit, 0.01);
        $this->assertEqualsWithDelta(100000, $entry->lines->last()->credit, 0.01);
    }

    public function test_unbalanced_journal_is_rejected()
    {
        try {
            $this->service->createEntry([
                'entity_id' => $this->entity->id,
                'entry_date' => '2026-09-01',
                'posting_period' => '2026-09',
                'description' => 'Salah seimbang',
            ], [
                ['account_code' => '1-1110', 'debit' => 100000, 'credit' => 0],
                ['account_code' => '4-1100', 'debit' => 0, 'credit' => 90000],
            ]);
            $this->fail('Expected InvalidArgumentException was not thrown.');
        } catch (\InvalidArgumentException $e) {
            $this->assertStringContainsString('seimbang', $e->getMessage());
        }

        $this->assertEquals(0, JournalEntry::count());
    }

    public function test_line_with_both_debit_and_credit_is_rejected()
    {
        try {
            $this->service->createEntry([
                'entity_id' => $this->entity->id,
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

    public function test_line_with_both_debit_and_credit_zero_is_rejected()
    {
        try {
            $this->service->createEntry([
                'entity_id' => $this->entity->id,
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

    public function test_single_line_journal_is_rejected()
    {
        try {
            $this->service->createEntry([
                'entity_id' => $this->entity->id,
                'entry_date' => '2026-09-01',
            ], [
                ['account_code' => '1-1110', 'debit' => 100000, 'credit' => 0],
            ]);
            $this->fail('Expected InvalidArgumentException was not thrown.');
        } catch (\InvalidArgumentException $e) {
            $this->assertStringContainsString('minimal dua baris', $e->getMessage());
        }

        $this->assertEquals(0, JournalEntry::count());
    }

    public function test_negative_debit_or_credit_is_rejected()
    {
        // Skenario krusial: sebelum penegakan nilai negatif, baris ini
        // menyebabkan total debit = 100, total kredit = 100 — tampak seimbang,
        // tetapi kredit negatif pada baris pertama membuat jurnal tidak valid.
        try {
            $this->service->createEntry([
                'entity_id' => $this->entity->id,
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

        // Pastikan tidak ada jurnal yang tersimpan meski tampak "seimbang".
        $this->assertEquals(0, JournalEntry::count());
    }

    public function test_duplicate_reference_does_not_create_double_journal()
    {
        // Tidak perlu membuat baris Sale — reference_type hanyalah string
        // dan reference_id hanyalah integer; tidak ada foreign key ke sales.
        // Fokus tes: unique index (reference_type, reference_id) pada
        // journal_entries menahan jurnal ganda untuk referensi yang sama.
        $referenceType = Sale::class;
        $referenceId   = 5; // id “fiktif” — tidak perlu ada di tabel sales

        // Buat jurnal pertama dengan referensi Sale::class + id
        $entry = $this->service->createEntry([
            'entity_id' => $this->entity->id,
            'entry_date' => '2026-09-01',
            'posting_period' => '2026-09',
            'reference_type' => $referenceType,
            'reference_id' => $referenceId,
            'description' => 'Penjualan via Sale #' . $referenceId,
        ], [
            ['account_code' => '1-1110', 'debit' => 100000, 'credit' => 0],
            ['account_code' => '4-1100', 'debit' => 0, 'credit' => 100000],
        ]);

        // Jurnal pertama berhasil — satu jurnal untuk referensi ini
        $this->assertEquals(1, JournalEntry::count());

        // Coba buat lagi dengan referensi yang sama → harus ditolak
        try {
            $this->service->createEntry([
                'entity_id' => $this->entity->id,
                'entry_date' => '2026-09-01',
                'posting_period' => '2026-09',
                'reference_type' => $referenceType,
                'reference_id' => $referenceId,
                'description' => 'Penjualan duplikat',
            ], [
                ['account_code' => '1-1110', 'debit' => 100000, 'credit' => 0],
                ['account_code' => '4-1100', 'debit' => 0, 'credit' => 100000],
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

    public function test_find_account_by_code_respects_entity()
    {
        // Buat entitas lain dengan akun kode yang sama
        $otherEntity = Entity::create([
            'name' => 'Toko Cabang',
            'is_active' => true,
        ]);

        ChartOfAccount::create([
            'entity_id' => $otherEntity->id,
            'code' => '4-1100',
            'name' => 'Pendapatan Jual Cabang',
            'type' => 'revenue',
            'normal_balance' => 'credit',
            'is_active' => true,
        ]);

        // Untuk entitas utama → akun miliknya
        $foundMain = $this->service->findAccount('4-1100', $this->entity->id);
        $this->assertNotNull($foundMain);
        $this->assertEquals($this->entity->id, $foundMain->entity_id);
        $this->assertEquals('Pendapatan Jual', $foundMain->name);

        // Untuk entitas cabang → akun cabangnya
        $foundBranch = $this->service->findAccount('4-1100', $otherEntity->id);
        $this->assertNotNull($foundBranch);
        $this->assertEquals($otherEntity->id, $foundBranch->entity_id);
        $this->assertEquals('Pendapatan Jual Cabang', $foundBranch->name);
    }
}