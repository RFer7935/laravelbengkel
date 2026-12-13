<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** K98b: kasir di HP (pelanggan + pembayaran di atas), versi image build manual, entri changelog. */
class K98bPosMobileTest extends TestCase
{
    use RefreshDatabase;

    public function test_pos_mobile_order_classes_and_desktop_classes_unchanged(): void
    {
        $this->seed(RoleSeeder::class);
        $kasir = User::factory()->create(['role_id' => Role::where('name', 'kasir')->first()->id]);
        $html = $this->actingAs($kasir)->get('/pos-transaction')->assertStatus(200)->getContent();

        // urutan HP: keranjang (paling atas, K133), pelanggan+pembayaran (1), katalog (2)
        $this->assertStringContainsString('id="pos-pay-part" class="max-lg:order-1', $html);
        $this->assertStringContainsString('xl:col-span-8 min-w-0 space-y-6 max-lg:order-2', $html);
        $this->assertStringContainsString('id="pos-cart-part" class="max-lg:order-first', $html);
        $this->assertStringContainsString('xl:col-span-4 min-w-0 space-y-6 max-lg:contents', $html);
        // kelas desktop tetap
        $this->assertStringContainsString('p-4 sm:p-8 grid grid-cols-1 lg:grid-cols-[minmax(0,1fr)_300px] xl:grid-cols-12 gap-6 items-start', $html);
        // id input tidak digandakan
        foreach (['pos-customer-name', 'pos-phone', 'cart-total', 'pos-notes'] as $id) {
            $this->assertSame(1, substr_count($html, 'id="' . $id . '"'), $id);
        }
        // urutan DOM lama dipertahankan (keranjang -> pelanggan -> total)
        $this->assertLessThan(strpos($html, 'id="pos-pay-part"'), strpos($html, 'id="cart-items-container"'));
        $this->assertLessThan(strpos($html, 'Totals and discount section'), strpos($html, 'id="pos-customer-card"'));
    }

    public function test_image_workflow_uses_latest_tag_for_manual_builds_and_changelog_entry(): void
    {
        $yml = file_get_contents(base_path('.github/workflows/image.yml'));
        $this->assertStringContainsString('fetch-depth: 0', $yml);
        $this->assertStringContainsString("git describe --tags --match 'v*' --abbrev=0", $yml);
        $this->assertStringContainsString('APP_VERSION=${{ steps.ver.outputs.version }}', $yml);
        $this->assertStringNotContainsString('APP_VERSION=${{ github.ref_name }}', $yml);

        $log = require resource_path('data/changelog.php');
        // K99b menambah entri v2026.12.06 di atas; entri v2026.12.05 tetap ada di bawahnya.
        $entry = collect($log)->firstWhere('version', 'v2026.12.05');
        $this->assertSame('2026-12-05', $entry['date']);
        $this->assertContains('Tampilan kasir di HP: informasi pelanggan dan pembayaran dipindah ke atas.', $entry['items']);
    }
}
