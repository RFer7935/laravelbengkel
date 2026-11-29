<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\Product;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class K59PosFindingsTest extends TestCase
{
    use RefreshDatabase;

    private function login(string $role = 'kasir'): User
    {
        $this->seed(RoleSeeder::class);
        $u = User::factory()->create(['role_id' => Role::where('name', $role)->first()->id]);
        $this->actingAs($u);
        return $u;
    }

    public function test_pos_context_lists_active_mechanics_without_attendance(): void
    {
        $this->login();
        Employee::create(['name' => 'Ujang', 'position' => 'Montir', 'base_salary' => 1, 'commission_percent' => 0, 'is_active' => true]);
        Employee::create(['name' => 'Kepala', 'position' => 'Kepala Mekanik', 'base_salary' => 1, 'commission_percent' => 0, 'is_active' => true]);
        Employee::create(['name' => 'Off', 'position' => 'Montir', 'base_salary' => 1, 'commission_percent' => 0, 'is_active' => false]);
        Employee::create(['name' => 'Kasir', 'position' => 'Kasir', 'base_salary' => 1, 'commission_percent' => 5, 'is_active' => true]);

        $names = collect($this->getJson('/api/pos/context')->assertOk()->json('mechanics'))->pluck('name')->sort()->values()->all();
        $this->assertSame(['Kepala', 'Ujang'], $names);
    }

    public function test_low_stock_count_ignores_products_without_min_threshold(): void
    {
        $this->login();
        $cat = \App\Models\Category::firstOrCreate(['name' => 'Sparepart']);
        $unit = \App\Models\Unit::firstOrCreate(['name' => 'Pcs'], ['abbreviation' => 'Pcs']);
        $mk = fn ($n, $min) => Product::create(['name' => $n, 'sku' => "SKU-$n", 'category_id' => $cat->id, 'base_unit_id' => $unit->id,
            'price_tier_1' => 1000, 'product_type' => 'product', 'is_flagged_for_alert' => true, 'min_stock_threshold' => $min]);
        $mk('NolMin', 0);
        $mk('Menipis', 5);
        $this->assertSame(1, $this->getJson('/api/notifications/low-stock')->assertOk()->json('total'));
    }
}
