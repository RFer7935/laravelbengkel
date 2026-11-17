<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Unit;

class K31ReceivingProductPickerTest extends K26SellFromLocationTest
{
    private function mk(string $name, string $sku, array $barcodes = [], array $aliases = []): Product
    {
        $p = Product::create([
            'name' => $name, 'sku' => $sku, 'product_type' => 'product',
            'category_id' => Category::firstOrCreate(['name' => 'Sparepart'])->id,
            'base_unit_id' => Unit::firstOrCreate(['name' => 'Pcs'], ['abbreviation' => 'pcs'])->id,
            'price_tier_1' => 10000, 'price_tier_2' => 10000,
        ]);
        foreach ($barcodes as $b) { $p->barcodes()->create(['barcode' => $b]); }
        foreach ($aliases as $a) { $p->aliases()->create(['alias' => $a]); }
        $p->load(['barcodes', 'aliases'])->rebuildSearchText();
        $p->saveQuietly();
        return $p;
    }

    public function test_q_finds_by_name_alias_barcode_sku_and_is_limited(): void
    {
        $p = $this->mk('Kampas Rem Depan', 'IMP-0001', ['8991112223'], ['kanvas']);
        for ($i = 0; $i < 60; $i++) { $this->mk("Busi $i", "BUSI-$i"); }
        $u = $this->user('super_admin', null);

        foreach (['Kampas Rem', 'kanvas', '8991112223', 'IMP-0001'] as $q) {
            $ids = collect($this->actingAs($u)->getJson('/api/warehouse/products?q=' . urlencode($q))->assertOk()->json())->pluck('id');
            $this->assertContains($p->id, $ids->all(), "q=$q");
        }
        $this->assertCount(50, $this->actingAs($u)->getJson('/api/warehouse/products?q=Busi')->json());
    }

    public function test_skus_batch_matches_exact_sku_or_barcode_and_ids_work(): void
    {
        $a = $this->mk('Aki A', 'SKU-A', ['111222']);
        $b = $this->mk('Aki B', 'SKU-B');
        $this->mk('Aki C', 'SKU-C');
        $u = $this->user('super_admin', null);

        $rows = $this->actingAs($u)->getJson('/api/warehouse/products?skus[]=SKU-B&skus[]=111222')->assertOk()->json();
        $this->assertEqualsCanonicalizing([$a->id, $b->id], collect($rows)->pluck('id')->all());
        $this->assertSame(['111222'], collect($rows)->firstWhere('id', $a->id)['barcodes']);

        $rows = $this->actingAs($u)->getJson('/api/warehouse/products?ids[]=' . $b->id)->json();
        $this->assertSame([$b->id], collect($rows)->pluck('id')->all());
    }
}
