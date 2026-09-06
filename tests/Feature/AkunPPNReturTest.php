<?php

namespace Tests\Feature;

use App\Models\ChartOfAccount;
use Database\Seeders\AccountingSeeder;
use Database\Seeders\ChartOfAccountsPdfSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Pengujian akun PPN & Retur (bank-level company-wide).
 *
 * Semua 6 akun ini ada dengan entity_id = NULL (company-level).
 */
class AkunPPNReturTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Seed company-level accounts
        $this->seed(ChartOfAccountsPdfSeeder::class);
        $this->seed(AccountingSeeder::class);
    }

    public function test_semua_akun_ppn_retur_ada_entity_id_null(): void
    {
        // 5 akun yang diminta
        $expectedCodes = [
            '1-1410' => 'PPN MASukan',
            '2-4110' => 'PPN KELUARAN',
            '4-1500' => 'POTONGAN JUAL',
            '4-1600' => 'RETUR JUAL',
            '5-199X01' => 'POTONGAN PEMBELIAN',
        ];

        foreach ($expectedCodes as $code => $name) {
            $count = ChartOfAccount::where('code', $code)
                ->whereNull('entity_id')
                ->count();

            $this->assertEquals(1, $count, "Akun {$name} ($code) harus ada tepat 1 dengan entity_id=NULL.");
        }
    }

    public function test_retur_pembelian_baru_ada_dengan_normal_credit(): void
    {
        $account = ChartOfAccount::where('code', '5-1600')
            ->whereNull('entity_id')
            ->first();

        $this->assertNotNull($account, 'Akun 5-1600 RETUR PEMBELIAN harus ada.');
        $this->assertEquals('RETUR PEMBELIAN', $account->name);
        $this->assertEquals('expense', $account->type);
        $this->assertEquals('credit', $account->normal_balance, 'Retur Pembelian harus normal balance CREDIT (kontra-HPP).');
        $this->assertNull($account->entity_id, 'Akun harus company-level (entity_id = NULL).');
        $this->assertTrue($account->is_active, 'Akun harus aktif.');
    }

    public function test_normal_balance_akun_kontra_benar(): void
    {
        // PPN Masukan: asset, normal debit
        $ppnMasukan = ChartOfAccount::where('code', '1-1410')->whereNull('entity_id')->first();
        $this->assertEquals('debit', $ppnMasukan->normal_balance);

        // PPN Keluaran: liability, normal credit
        $ppnKeluar = ChartOfAccount::where('code', '2-4110')->whereNull('entity_id')->first();
        $this->assertEquals('credit', $ppnKeluar->normal_balance);

        // Potongan Jual: revenue (kontra), normal debit
        $potonganJual = ChartOfAccount::where('code', '4-1500')->whereNull('entity_id')->first();
        $this->assertEquals('debit', $potonganJual->normal_balance);

        // Retur Jual: revenue (kontra), normal debit
        $returJual = ChartOfAccount::where('code', '4-1600')->whereNull('entity_id')->first();
        $this->assertEquals('debit', $returJual->normal_balance);

        // Potongan Pembelian: expense (kontra), normal credit
        $potonganBeli = ChartOfAccount::where('code', '5-199X01')->whereNull('entity_id')->first();
        $this->assertEquals('credit', $potonganBeli->normal_balance);

        // Retur Pembelian: expense (kontra), normal credit
        $returBeli = ChartOfAccount::where('code', '5-1600')->whereNull('entity_id')->first();
        $this->assertEquals('credit', $returBeli->normal_balance);
    }

    public function test_seeder_idempotent(): void
    {
        $initialCount = ChartOfAccount::whereNull('entity_id')
            ->whereIn('code', ['5-1600'])
            ->count();

        $this->seed(AccountingSeeder::class);

        $finalCount = ChartOfAccount::whereNull('entity_id')
            ->whereIn('code', ['5-1600'])
            ->count();

        $this->assertEquals(
            $initialCount,
            $finalCount,
            "Seeder idempotent gagal: jumlah baris berubah dari {$initialCount} ke {$finalCount}"
        );
    }

    public function test_akun_5_1600_parent_resolved_correctly(): void
    {
        $account = ChartOfAccount::where('code', '5-1600')
            ->whereNull('entity_id')
            ->first();

        $expectedParentCode = '5-1000';
        $this->assertNotNull($account->parent, '5-1600 harus punya parent.');
        $this->assertEquals($expectedParentCode, $account->parent->code);
    }
}