<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\Supplier;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Tests\TestCase;

/** K158: PPN bawaan per supplier, otomatis terpilih di Penerimaan Bon. */
class K158SupplierPpnBawaanTest extends TestCase
{
    private function admin(): User
    {
        $this->seed(RoleSeeder::class);
        $this->seed(PermissionSeeder::class);

        return User::factory()->create(['role_id' => Role::where('name', 'super_admin')->first()->id, 'is_active' => true]);
    }

    public function test_api_menyimpan_dan_mengembalikan_default_tax_mode_serta_menolak_nilai_ngawur(): void
    {
        $this->actingAs($this->admin());

        $id = $this->postJson('/api/suppliers', ['name' => 'PT Include', 'default_tax_mode' => 'include'])
            ->assertCreated()->assertJsonPath('default_tax_mode', 'include')->json('id');
        $this->putJson("/api/suppliers/$id", ['default_tax_mode' => 'exclude'])->assertOk()->assertJsonPath('default_tax_mode', 'exclude');
        $this->putJson("/api/suppliers/$id", ['default_tax_mode' => null])->assertOk()->assertJsonPath('default_tax_mode', null);
        $this->putJson("/api/suppliers/$id", ['default_tax_mode' => 'none'])->assertStatus(422);
        $this->postJson('/api/suppliers', ['name' => 'PT Salah', 'default_tax_mode' => 'ppn'])->assertStatus(422);
        $this->assertNull(Supplier::create(['name' => 'Tanpa Bawaan'])->fresh()->default_tax_mode);

        Supplier::find($id)->update(['default_tax_mode' => 'non']);
        $this->assertSame('non', collect($this->getJson('/api/warehouse/suppliers')->json())->firstWhere('id', $id)['default_tax_mode']);
        $this->assertSame('non', collect($this->getJson('/api/suppliers')->json())->firstWhere('id', $id)['default_tax_mode']);
    }

    public function test_form_penerimaan_dan_master_data_memakai_bawaan(): void
    {
        $recv = file_get_contents(resource_path('views/warehouse/receiving-create.blade.php'));
        $this->assertStringContainsString('onchange="onSupplierChange()"', $recv);
        $this->assertMatchesRegularExpression('/function onSupplierChange\(\)\s*\{\s*if \(editReceiptNumber\) return;.*?default_tax_mode.*?onTaxModeChange\(true\)/s', $recv);

        $md = file_get_contents(resource_path('views/admin/master-data.blade.php'));
        foreach (['edit-supplier-tax', 'add-supplier-tax', 'PPN Bawaan', 'item.default_tax_mode'] as $needle) {
            $this->assertStringContainsString($needle, $md);
        }
        $this->assertSame(2, substr_count($md, 'contact_person, phone, address, default_tax_mode'));
    }
}
