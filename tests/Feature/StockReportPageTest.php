<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Per the standing lesson from this session (dead/broken pages found in catalog and
 * cashier/attendance): proves this page actually renders real content, and that the
 * product table (migrated from per-row manual wiring to the global data-editable
 * mechanism, with data-field values switched to the real API field names --
 * category_id/brand_id/rack_location_id/min_stock_threshold/price_tier_1 -- rather
 * than the display column names) is present, not just that the route returns 200.
 */
class StockReportPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    public function test_gudang_can_open_the_page_and_it_actually_renders()
    {
        $role = Role::where('name', 'gudang')->first();
        $user = User::factory()->create(['role_id' => $role->id]);

        $res = $this->actingAs($user)->get('/warehouse/stock-report');

        $res->assertOk();
        $res->assertSee('report-tbody', false);
        $res->assertSee('js/inline-table-tools.js', false);
    }

    public function test_kasir_role_is_not_allowed()
    {
        $role = Role::where('name', 'kasir')->first();
        $user = User::factory()->create(['role_id' => $role->id]);

        $res = $this->actingAs($user)->get('/warehouse/stock-report');

        $res->assertStatus(403);
    }

    public function test_product_table_is_wired_to_the_global_click_to_edit_mechanism_with_real_field_names()
    {
        $role = Role::where('name', 'gudang')->first();
        $user = User::factory()->create(['role_id' => $role->id]);

        $res = $this->actingAs($user)->get('/warehouse/stock-report');

        $res->assertOk();
        $res->assertSee('data-editable', false);
        $res->assertSee('data-resource="/api/products"', false);
        $res->assertSee('data-field="category_id"', false);
        $res->assertSee('data-field="min_stock_threshold"', false);
        $res->assertSee('data-field="price_tier_1"', false);
        $res->assertSee('data-options="srCategoryOptions"', false);
    }
}
