<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Entity;
use App\Models\Product;
use App\Models\Role;
use App\Models\StockBatch;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\EntityMutationReportService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** K95f: contoh Kampas Ko: BLM masuk 4@42.000, SALDO-AWAL masuk 10@40.000, jual 4 BLM dan 2 SALDO-AWAL. */
class K95fEntityReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_aggregate_kampas_example_is_pure(): void
    {
        $rows = [
            ['entity_id' => 1, 'product_id' => 9, 'd' => '2027-01-05', 'type' => 'in_receiving', 'q' => 4, 'v' => 168000],
            ['entity_id' => 1, 'product_id' => 9, 'd' => '2027-01-06', 'type' => 'sale', 'q' => -4, 'v' => -168000],
            ['entity_id' => 2, 'product_id' => 9, 'd' => '2027-01-01', 'type' => 'in_stock', 'q' => 10, 'v' => 400000],
            ['entity_id' => 2, 'product_id' => 9, 'd' => '2027-01-06', 'type' => 'sale', 'q' => -2, 'v' => -80000],
        ];
        $agg = (new EntityMutationReportService())->aggregate([], $rows, 'total');

        $this->assertEquals(0, $agg[1]['total']['end_qty']);
        $this->assertEquals(4, $agg[1]['total']['sale_qty']);
        $this->assertEquals(168000, $agg[1]['total']['out_val']);
        $this->assertEquals(8, $agg[2]['total']['end_qty']);
        $this->assertEquals(320000, $agg[2]['total']['end_val']);
    }

    public function test_aggregate_month_buckets_carry_closing_balance_and_opening(): void
    {
        $rows = [
            ['entity_id' => 1, 'product_id' => 9, 'd' => '2027-01-31', 'type' => 'sale', 'q' => -1, 'v' => -40000],
            ['entity_id' => 1, 'product_id' => 9, 'd' => '2027-02-01', 'type' => 'out', 'q' => -2, 'v' => -80000],
        ];
        $agg = (new EntityMutationReportService())->aggregate(['1|9' => [10.0, 400000.0]], $rows, 'month');

        $this->assertSame(['2027-01', '2027-02'], array_column($agg[1]['buckets'], 'label'));
        $this->assertEquals(9, $agg[1]['buckets'][0]['subtotal']['end_qty']);
        $this->assertEquals(7, $agg[1]['buckets'][1]['subtotal']['end_qty']);
        $this->assertEquals(7, $agg[1]['total']['end_qty']);
        $this->assertEquals(2, $agg[1]['total']['out_qty']);
    }

    public function test_allocate_rounds_to_total(): void
    {
        $r = (new EntityMutationReportService())->allocate(100000, ['MSY' => 1, 'BLM' => 1, 'DNL' => 1]);
        $this->assertEquals(100000, array_sum($r));
    }

    public function test_paginate_mutation_slices_rows_and_preserves_totals(): void
    {
        $rows = [];
        for ($i = 1; $i <= 60; $i++) {
            $rows[] = ['entity_id' => 1, 'product_id' => $i, 'd' => '2027-01-05', 'type' => 'in_receiving', 'q' => 2, 'v' => 20000];
        }
        $svc = new EntityMutationReportService();
        $agg = $svc->aggregate([], $rows, 'total');
        $report = [
            'ready' => true,
            'group' => 'total',
            'sections' => [
                ['entity' => ['id' => 1, 'code' => 'BLM', 'name' => 'BILIAM', 'kind' => 'owner']] + $agg[1],
            ],
        ];

        $p1 = $svc->paginateMutation($report, 25, [1 => 1]);
        $this->assertSame(25, $p1['per_page']);
        $this->assertCount(25, $p1['sections'][0]['buckets'][0]['rows']);
        $this->assertSame(['page' => 1, 'per_page' => 25, 'total' => 60, 'last_page' => 3, 'from' => 1, 'to' => 25], $p1['sections'][0]['pagination']);
        $this->assertEquals(120, $p1['sections'][0]['total']['in_qty']);

        $p3 = $svc->paginateMutation($report, 25, [1 => 3]);
        $this->assertCount(10, $p3['sections'][0]['buckets'][0]['rows']);
        $this->assertSame(['page' => 3, 'per_page' => 25, 'total' => 60, 'last_page' => 3, 'from' => 51, 'to' => 60], $p3['sections'][0]['pagination']);
    }

    public function test_page_and_csv_export_with_real_movements(): void
    {
        if (! Schema::hasTable('batch_movements')) {
            $this->markTestSkipped('batch_movements (K95b) belum ada');
        }
        $this->seed(RoleSeeder::class);
        $user = User::factory()->create(['role_id' => Role::where('name', 'super_admin')->first()->id]);

        $blm = Entity::where('code', 'BLM')->first();
        $opening = Entity::where('code', 'SALDO-AWAL')->first();
        $wh = Warehouse::create(['name' => 'Gudang Uji', 'code' => 'WH-K95F']);
        $unit = Unit::firstOrCreate(['name' => 'Pcs'], ['abbreviation' => 'P']);
        $product = Product::create([
            'name' => 'Kampas Rem', 'sku' => 'KMP-1',
            'category_id' => Category::firstOrCreate(['name' => 'Sparepart'])->id,
            'base_unit_id' => $unit->id, 'price_tier_1' => 60000, 'product_type' => 'product',
        ]);

        $move = function (Entity $e, string $type, float $qty, float $cost) use ($product, $wh, $unit) {
            $batch = StockBatch::create([
                'product_id' => $product->id, 'entity_id' => $e->id, 'warehouse_id' => $wh->id,
                'supplier_id' => null, 'purchase_price' => $cost, 'unit_cost' => $cost,
                'quantity_received' => 10, 'quantity_remaining' => 10, 'unit_id' => $unit->id, 'received_at' => now(),
            ]);
            $row = [
                'stock_batch_id' => $batch->id, 'product_id' => $product->id, 'entity_id' => $e->id,
                'warehouse_id' => $wh->id, 'qty' => $qty, 'unit_cost' => $cost, 'type' => $type,
                'moved_at' => now(), 'created_at' => now(), 'updated_at' => now(),
            ];
            DB::table('batch_movements')->insert(array_filter($row, fn ($k) => Schema::hasColumn('batch_movements', $k), ARRAY_FILTER_USE_KEY));
        };
        $move($blm, 'in_receiving', 4, 42000);
        $move($blm, 'sale', -4, 42000);
        $move($opening, 'in_stock', 10, 40000);
        $move($opening, 'sale', -2, 40000);

        $json = $this->actingAs($user)->getJson('/api/reports/entity-mutation')->assertOk()->json('mutation.sections');
        $byCode = collect($json)->keyBy('entity.code');
        $this->assertEquals(0, $byCode['BLM']['total']['end_qty']);
        $this->assertEquals(8, $byCode['SALDO-AWAL']['total']['end_qty']);
        $this->assertEquals(320000, $byCode['SALDO-AWAL']['total']['end_val']);

        $this->actingAs($user)->get('/admin/entity-report')->assertOk();

        $csv = $this->actingAs($user)->get('/api/reports/entity-mutation/export?format=csv');
        $csv->assertOk();
        $this->assertStringContainsString('Qty Masuk', $csv->streamedContent());

        $xlsx = $this->actingAs($user)->get('/api/reports/entity-mutation/export?format=xlsx');
        $xlsx->assertOk();
        $this->assertSame('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', $xlsx->headers->get('Content-Type'));
        $path = $xlsx->baseResponse->getFile()->getPathname();
        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($path) === true);
        $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();
        $this->assertIsString($sheetXml);
        $this->assertStringContainsString('Qty Masuk', $sheetXml);
        $this->assertStringContainsString('ENTITAS ABC', $sheetXml);
    }
}
