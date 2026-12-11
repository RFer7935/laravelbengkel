<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class K95eEntityPickerUiTest extends TestCase
{
    use RefreshDatabase;

    private User $gudang;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->seed(PermissionSeeder::class);
        $this->gudang = User::factory()->create([
            'role_id' => Role::where('name', 'gudang')->first()->id,
            'is_active' => true,
        ]);
    }

    public function test_bon_masuk_punya_dua_picker_dan_kirim_entity_id(): void
    {
        $html = $this->actingAs($this->gudang)->get('/warehouse/receiving/create')->assertOk()->getContent();

        $this->assertStringContainsString('id="entitas_faktur_tabs"', $html);
        $this->assertStringContainsString('id="entity_faktur"', $html);
        $this->assertStringContainsString('id="gudang_tabs"', $html);
        $this->assertStringContainsString('id="warehouse_pemilik"', $html);
        $this->assertStringContainsString('Entitas Faktur', $html);
        $this->assertStringContainsString('Masuk ke Gudang', $html);
        $this->assertStringContainsString('...(entityId ? { entity_id: parseInt(entityId) } : {})', $html);
        $this->assertStringContainsString('Pilih Entitas Faktur dulu', $html);
        $this->assertStringContainsString('/api/entities/bookable', $html);
    }

    public function test_halaman_stok_memuat_popup_saldo_awal(): void
    {
        foreach (['/warehouse/stock-opname', '/warehouse/stock-report'] as $url) {
            $html = $this->actingAs($this->gudang)->get($url)->assertOk()->getContent();
            $this->assertStringNotContainsString("opening_first", $html);
            $this->assertStringContainsString('skip_opening', $html);
            $this->assertStringContainsString('potong stok 2027 dulu, Saldo Awal paling akhir', $html);
        }
    }
}
