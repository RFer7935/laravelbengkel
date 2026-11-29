<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\ProductAlias;

/** K65: pencarian produk satu pintu (nama, SKU, keterangan, kata kunci, alias; semua kata harus cocok) + opname bilangan bulat. */
class K65SearchTest extends K26SellFromLocationTest
{
    private function admin()
    {
        return $this->actingAs($this->user('super_admin', null));
    }

    private function names(string $q): array
    {
        return array_column($this->admin()->getJson('/api/products?' . $q)->assertOk()->json('data'), 'name');
    }

    public function test_search_matches_name_keterangan_kata_kunci_alias_and_all_words(): void
    {
        $a = $this->product([$this->w1->id => 1]);
        $a->update(['name' => 'Kampas Rem Depan', 'specification' => 'RASIO SET ADV 150, HONDA']);
        $b = $this->product([$this->w1->id => 1]);
        $b->update(['name' => 'Busi Standar', 'keywords' => 'spark plug iridium']);
        $c = $this->product([$this->w1->id => 1]);
        $c->update(['name' => 'Oli Mesin']);
        ProductAlias::create(['product_id' => $c->id, 'alias' => 'pelumas']);

        $this->assertSame(['Kampas Rem Depan'], $this->names('q=adv'));            // keterangan
        $this->assertSame(['Busi Standar'], $this->names('q=iridium'));             // kata kunci
        $this->assertSame(['Oli Mesin'], $this->names('q=pelumas'));                // alias
        $row = $this->admin()->getJson('/api/products?q=pelumas')->assertOk()->json('data.0'); // Keterangan kosong -> tabel pakai alias
        $this->assertEmpty($row['specification']);
        $this->assertSame(['pelumas'], array_column($row['aliases'], 'alias'));
        $this->assertSame(['Kampas Rem Depan'], $this->names('q=rasio+honda'));     // multi kata, keduanya di keterangan
        $this->assertSame(['Kampas Rem Depan'], $this->names('q=KAMPAS+adv'));      // nama + keterangan, tak peka huruf besar
        $this->assertSame([], $this->names('q=kampas+iridium'));                    // satu kata tak cocok = tidak muncul
    }

    public function test_search_combines_with_brand_filter(): void
    {
        $b1 = Brand::create(['name' => 'Aspira']);
        $b2 = Brand::create(['name' => 'Federal']);
        $a = $this->product([$this->w1->id => 1]); $a->update(['name' => 'Rantai A', 'brand_id' => $b1->id, 'keywords' => 'rantai motor']);
        $b = $this->product([$this->w1->id => 1]); $b->update(['name' => 'Rantai B', 'brand_id' => $b2->id, 'keywords' => 'rantai motor']);

        $this->assertSame(['Rantai A', 'Rantai B'], $this->names('q=motor'));
        $this->assertSame(['Rantai B'], $this->names('q=motor&brand_id=' . $b2->id));
        $suggest = array_column($this->admin()->getJson('/api/products/search?q=motor&brand_id=' . $b1->id)->assertOk()->json(), 'name');
        $this->assertSame(['Rantai A'], $suggest);
    }

    public function test_opname_rejects_decimal_physical_stock(): void
    {
        $p = $this->product([$this->w1->id => 5]);
        $row = fn ($qty) => ['warehouse_id' => $this->w1->id, 'adjustments' => [['product_id' => $p->id, 'actual_stock' => $qty]]];

        $this->admin()->postJson('/api/warehouse/stock-opname', $row(0.81))->assertStatus(422)->assertJsonValidationErrors('adjustments.0.actual_stock');
        $this->admin()->postJson('/api/warehouse/stock-opname', $row(4))->assertOk();
    }

    public function test_warehouse_dashboard_low_stock_uses_same_rule_as_report(): void
    {
        $a = $this->product([$this->w1->id => 1]); $a->update(['min_stock_threshold' => 5, 'is_flagged_for_alert' => true]); // menipis
        $b = $this->product([$this->w1->id => 1]); $b->update(['min_stock_threshold' => 0, 'is_flagged_for_alert' => true]); // min 0: bukan
        $c = $this->product([$this->w1->id => 1]); $c->update(['min_stock_threshold' => 5, 'is_flagged_for_alert' => false]); // tak dipantau

        $this->assertSame(1, $this->admin()->getJson('/api/warehouse/dashboard-stats')->assertOk()->json('low_stock_count'));
    }
}
