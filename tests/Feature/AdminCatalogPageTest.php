<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Per the standing lesson from this session (this exact page was found completely
 * dead for ~5 weeks in CatalogRoutesRestoredTest.php): proves the page itself
 * actually renders, and that the migrated click-to-edit markup is present. The
 * "Harga" column is deliberately NOT part of the declarative data-editable/
 * data-resource wiring (see the comment in admin/catalog.blade.php) because its
 * target field (price_tier_1..4) is chosen per-row -- it's still wired, just via
 * TableRowTools.makeCellEditable() directly, using data-manual-field instead of
 * data-field so the table's delegated handler ignores it.
 */
class AdminCatalogPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    public function test_super_admin_can_open_the_page_and_it_actually_renders()
    {
        $role = Role::where('name', 'super_admin')->first();
        $user = User::factory()->create(['role_id' => $role->id]);

        $res = $this->actingAs($user)->get('/admin/catalog');

        $res->assertOk();
        $res->assertSee('catalog-tbody', false);
        $res->assertSee('js/inline-table-tools.js', false);
    }

    public function test_kasir_role_is_not_allowed()
    {
        $role = Role::where('name', 'kasir')->first();
        $user = User::factory()->create(['role_id' => $role->id]);

        $res = $this->actingAs($user)->get('/admin/catalog');

        $res->assertStatus(403);
    }

    public function test_catalog_table_is_wired_to_the_global_click_to_edit_mechanism()
    {
        $role = Role::where('name', 'super_admin')->first();
        $user = User::factory()->create(['role_id' => $role->id]);

        $res = $this->actingAs($user)->get('/admin/catalog');

        $res->assertOk();
        $res->assertSee('data-editable', false);
        $res->assertSee('data-resource="/api/products"', false);
        $res->assertSee('data-field="category_id"', false);
        $res->assertSee('data-options="catalogCategoryOptions"', false);
        // Harga is manually wired, not delegated -- confirm the escape-hatch attribute
        // that keeps it out of the table's delegated click handler is present.
        $res->assertSee('wireCatalogPriceEditor', false);
    }
}
