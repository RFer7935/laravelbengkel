<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class K57ReceiptSettingTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role): User
    {
        $this->seed(RoleSeeder::class);
        return User::factory()->create(['role_id' => Role::where('name', $role)->first()->id]);
    }

    private function payload(array $o = []): array
    {
        return array_merge([
            'paper_width' => 58, 'content_width' => 46, 'margin_left' => 1, 'margin_right' => 1, 'font_size' => 11,
            'shop_name' => 'Bengkel Koko', 'address' => 'Jl. Uji 1', 'phone' => '0812', 'line1' => 'Buka 08-17', 'line2' => '', 'footer' => 'Makasih',
        ], $o);
    }

    public function test_defaults_readable_by_kasir(): void
    {
        $this->actingAs($this->user('kasir'));
        $d = $this->getJson('/api/receipt-settings')->assertOk()->json('data');
        $this->assertSame(58, $d['paper_width']);
        $this->assertSame(48, $d['content_width']);
        $this->assertSame('BENGKEL PRO V2.0', $d['shop_name']);
    }

    public function test_admin_saves_and_kasir_cannot(): void
    {
        $this->actingAs($this->user('kasir'));
        $this->putJson('/api/receipt-settings', $this->payload())->assertForbidden();

        $this->actingAs($this->user('super_admin'));
        $this->putJson('/api/receipt-settings', $this->payload())->assertOk()->assertJsonPath('data.content_width', 46);
        $this->assertSame('Bengkel Koko', $this->getJson('/api/receipt-settings')->json('data.shop_name'));
    }

    public function test_content_wider_than_paper_is_rejected(): void
    {
        $this->actingAs($this->user('super_admin'));
        $this->putJson('/api/receipt-settings', $this->payload(['content_width' => 60]))->assertStatus(422)->assertJsonValidationErrors('content_width');
    }

    public function test_pos_page_embeds_settings(): void
    {
        $this->actingAs($this->user('super_admin'));
        $this->putJson('/api/receipt-settings', $this->payload(['shop_name' => 'Toko Uji K57']));
        $this->get('/pos-transaction')->assertOk()->assertSee('Toko Uji K57', false);
    }
}
