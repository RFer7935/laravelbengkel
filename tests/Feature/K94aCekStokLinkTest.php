<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class K94aCekStokLinkTest extends TestCase
{
    use RefreshDatabase;

    private function kasir(): User
    {
        $this->seed(RoleSeeder::class);

        return User::factory()->create(['role_id' => Role::where('name', 'kasir')->first()->id]);
    }

    public function test_cek_stok_dan_transaksi_baru_membuka_tampilan_transaksi(): void
    {
        $html = $this->actingAs($this->kasir())->get('/dashboard-cashier')->assertOk()->getContent();

        $this->assertStringContainsString('href="/pos-transaction?cek_stok=1#transaksi"', $html);
        $this->assertMatchesRegularExpression('#href="[^"]*/pos-transaction\#transaksi"#', $html);
    }

    public function test_halaman_pos_punya_kait_fokus_cek_stok(): void
    {
        $html = $this->actingAs($this->kasir())->get('/pos-transaction')->assertOk()->getContent();

        $this->assertStringContainsString("q.get('cek_stok') === '1'", $html);
        $this->assertStringContainsString("document.getElementById('catalog-search')", $html);
    }
}
