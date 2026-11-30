<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** K27: kerangka tampilan kasir (riwayat dulu, top bar, kartu produk baru, grid/list, pintasan). */
class K27PosLayoutTest extends TestCase
{
    use RefreshDatabase;

    private function html(): string
    {
        $this->seed(RoleSeeder::class);
        $kasir = User::factory()->create(['role_id' => Role::where('name', 'kasir')->first()->id]);
        $res = $this->actingAs($kasir)->get('/pos-transaction');
        $res->assertStatus(200);

        return $res->getContent();
    }

    public function test_pos_page_has_history_first_and_top_bar_hooks(): void
    {
        $html = $this->html();
        foreach ([
            'id="view-history"', 'Riwayat Penjualan', 'Transaksi Baru', "showView('transaksi')", '#transaksi',
            'id="pos-cashier-select"', 'id="pos-mechanic-select"', '— Tanpa montir —', 'id="pos-topbar-total"',
            '/api/pos/context', 'cashier_id', 'order_label', 'startRename', 'id="pos-customer-card"',
        ] as $hook) {
            $this->assertStringContainsString($hook, $html, "missing hook: $hook");
        }
        // kartu pelanggan ada di dalam kartu keranjang (setelah daftar item, sebelum total)
        $this->assertLessThan(strpos($html, 'id="pos-customer-card"'), strpos($html, 'id="cart-items-container"'));
        $this->assertLessThan(strpos($html, 'Totals and discount section'), strpos($html, 'id="pos-customer-card"'));
    }

    public function test_pos_page_has_new_card_fields_toggle_and_shortcuts(): void
    {
        $html = $this->html();
        foreach ([
            'het_price', 'stock_by_warehouse', 'saleable_stock', 'Habis di lokasi ini',
            'id="catalog-view-grid"', 'id="catalog-view-list"', 'id="catalog-list"', 'pos_catalog_view',
            "case 'F9'", "case 'End'", 'Alt+H', 'id="pos-hint-bar"',
        ] as $hook) {
            $this->assertStringContainsString($hook, $html, "missing hook: $hook");
        }
        $this->assertStringNotContainsString("case 'F5'", $html);
        // K86: bilah petunjuk jadi baris footer di luar <main> (tidak menimpa input), bukan sticky
        $this->assertStringNotContainsString('lg:sticky lg:bottom-0', $html);
        $this->assertGreaterThan(strpos($html, '</main>'), strpos($html, 'id="pos-hint-bar"'));
        // K46: label HET/Harga Jual pindah ke renderer bersama
        $js = file_get_contents(public_path('js/product-card.js'));
        // K74: tiga harga berdampingan, tiap label di kolomnya sendiri
        foreach (['Harga Modal', 'HET', 'Harga Jual'] as $label) {
            $this->assertStringContainsString('>' . $label . '</span>', $js);
        }
    }

    public function test_list_table_markup_never_shows_cost(): void
    {
        $html = $this->html();
        $start = strpos($html, 'function renderCatalogList');
        $end = strpos($html, 'function renderCatalog()');
        $this->assertNotFalse($start);
        $list = strtolower(substr($html, $start, $end - $start));
        $this->assertStringNotContainsString('harga pokok', $list);
        $this->assertStringNotContainsString('hpp', $list);
        $this->assertStringNotContainsString('nilai stok', $list);
        $this->assertStringContainsString('stok min.', $list);
    }

    public function test_k28_storage_per_user_toast_and_history_reset(): void
    {
        $html = $this->html();
        $this->assertStringContainsString('"pos_tabs_u" + (CURRENT_USER_ID || 0)', $html);
        $this->assertStringNotContainsString('const STORAGE_KEY = "pos_tabs";', $html);
        $this->assertStringContainsString('!Swal.getPopup().classList.contains("swal2-toast")', $html);
        $this->assertStringContainsString('resetHistoryFilter(); // E8-04', $html);
        $this->assertStringContainsString("classList.remove('border-transparent', 'text-slate-500')", $html);
        $this->assertStringContainsString("tax_mode", file_get_contents(base_path('app/Http/Controllers/Api/SaleController.php')));
    }
}
