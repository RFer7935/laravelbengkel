<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Entity;
use App\Models\GoodsReceiving;
use App\Models\GoodsReceivingItem;
use App\Models\Product;
use App\Models\ProductBarcode;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

/** K206: Laporan Pembelian. Total keempat tab sama, filter, tunai+kredit=total, hak akses, ekspor xlsx dan PDF. */
class K206LaporanPembelianTest extends TestCase
{
    private User $admin;
    private Warehouse $wa;
    private Warehouse $wb;
    private Supplier $s1;
    private Supplier $s2;
    private Entity $e1;
    private Entity $e2;
    private Product $product;
    private Unit $unit;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-22 10:00:00');
        $this->admin = $this->user('super_admin');
        $this->wa = Warehouse::create(['name' => 'Gudang A', 'code' => 'GA', 'is_active' => true]);
        $this->wb = Warehouse::create(['name' => 'Gudang B', 'code' => 'GB', 'is_active' => true]);
        $this->s1 = Supplier::create(['name' => 'Supplier Satu']);
        $this->s2 = Supplier::create(['name' => 'Supplier Dua']);
        [$this->e1, $this->e2] = Entity::where('kind', 'owner')->orderBy('id')->take(2)->get()->all();
        $this->unit = Unit::firstOrCreate(['name' => 'Pcs'], ['abbreviation' => 'pcs']);
        $this->product = Product::create(['name' => 'Oli Mesin', 'sku' => 'OLI-1', 'category_id' => Category::firstOrCreate(['name' => 'Oli'])->id, 'base_unit_id' => $this->unit->id, 'price_tier_1' => 50000, 'is_tax_exempt' => false, 'product_type' => 'product']);
        ProductBarcode::create(['product_id' => $this->product->id, 'barcode' => '8991234567890']);
    }

    private function user(string $role): User
    {
        return User::factory()->create(['role_id' => Role::where('name', $role)->firstOrFail()->id, 'is_active' => true]);
    }

    /** Satu baris: qty x harga dengan pot 28+5%. */
    private function bon(string $number, string $date, array $head = [], int $lines = 1): GoodsReceiving
    {
        $value = 68400 * $lines; // 10 x 10.000 x 0,72 x 0,95
        $bon = GoodsReceiving::create($head + [
            'receipt_number' => $number, 'received_date' => $date, 'supplier_id' => $this->s1->id, 'entity_id' => $this->e1->id,
            'warehouse_id' => $this->wa->id, 'received_by' => $this->admin->id, 'tax_mode' => 'non', 'pot_faktur' => 0, 'pajak_nominal' => 0,
            'biaya_lain' => 0, 'total_akhir' => $value,
        ]);
        for ($i = 0; $i < $lines; $i++) {
            GoodsReceivingItem::create(['receiving_id' => $bon->id, 'product_id' => $this->product->id, 'quantity' => 10, 'unit_id' => $this->unit->id,
                'quantity_in_base_unit' => 10, 'purchase_price' => 10000, 'discount_percent' => 28, 'second_discount_percent' => 5, 'total_price' => 68400]);
        }

        return $bon;
    }

    private function pay(GoodsReceiving $bon, float $amount, string $date): void
    {
        SupplierPayment::create(['goods_receiving_id' => $bon->id, 'amount' => $amount, 'paid_at' => $date, 'account_code' => '1-1110']);
    }

    private function seedBons(): void
    {
        $a = $this->bon('GR-001', '2026-12-01');
        $this->pay($a, 68400, '2026-12-01'); // tunai penuh
        $b = $this->bon('GR-002', '2026-12-01', ['supplier_id' => $this->s2->id, 'entity_id' => $this->e2->id, 'warehouse_id' => $this->wb->id,
            'tax_mode' => 'exclude', 'pot_faktur' => 400, 'pajak_nominal' => 7480, 'biaya_lain' => 1000, 'total_akhir' => 76480, 'no_faktur' => 'INV-9']);
        $this->pay($b, 20000, '2026-11-30'); // DP sebelum faktur = tunai
        $this->pay($b, 10000, '2026-12-05'); // pelunasan sesudahnya = tetap kredit
        $this->bon('GR-003', '2026-12-10', ['tax_mode' => 'include', 'pajak_nominal' => 6778.38]);
        $this->bon('GR-004', '2026-11-30'); // di luar bulan berjalan
    }

    private function page(array $q = [], ?User $as = null)
    {
        return $this->actingAs($as ?? $this->admin)->get('/admin/laporan-pembelian?' . http_build_query($q));
    }

    private function numbers(array $q): array
    {
        return array_column($this->page($q)->assertOk()->viewData('bons'), 'number');
    }

    public function test_total_sama_di_empat_tab_dan_tunai_tambah_kredit(): void
    {
        $this->seedBons();
        $grand = 68400 + 76480 + 68400;

        $detail = $this->page()->assertOk();
        $this->assertEquals($grand, $detail->viewData('totals')['total']);
        $this->assertEquals($grand, array_sum(array_column($detail->viewData('bons'), 'total')));
        $first = $detail->viewData('bons')[0];
        $this->assertSame(['8991234567890', '28+5', 68400.0], [$first['items'][0]['barcode'], $first['items'][0]['disc'], $first['items'][0]['total']]);

        foreach (['harian', 'entitas', 'supplier'] as $tab) {
            $res = $this->page(['tab' => $tab])->assertOk();
            $this->assertEquals($grand, array_sum(array_column($res->viewData('rows'), 'total')), $tab);
            $this->assertEquals($grand, $res->viewData('totals')['total'], $tab);
        }

        $days = $this->page(['tab' => 'harian'])->viewData('rows');
        $this->assertSame(['01/12/2026', '10/12/2026'], array_column($days, 'name'));
        $this->assertEquals([2, 144880, 88400, 56480], [$days[0]['trx'], $days[0]['total'], $days[0]['tunai'], $days[0]['kredit']]);
        foreach ($days as $d) {
            $this->assertEquals($d['total'], $d['tunai'] + $d['kredit']);
        }

        // sama dengan Rekap Pembelian per Supplier yang lama
        $old = $this->actingAs($this->admin)->getJson('/api/warehouse/purchase-summary?date_from=2026-12-01&date_to=2026-12-22')->assertOk()->json();
        $new = $this->page(['tab' => 'supplier'])->viewData('rows');
        $this->assertEquals(
            array_map(fn ($r) => [$r['name'], (int) $r['total_receipts'], (float) $r['total_items'], (float) $r['total_value']], $old),
            array_map(fn ($r) => [$r['name'], $r['trx'], $r['qty'], $r['value']], $new)
        );
    }

    public function test_filter(): void
    {
        $this->seedBons();
        $this->assertSame(['GR-001', 'GR-002', 'GR-003'], $this->numbers([])); // bawaan = bulan berjalan
        $this->assertSame(['GR-004'], $this->numbers(['from' => '2026-11-01', 'to' => '2026-11-30']));
        $this->assertSame(['GR-002', 'GR-003'], $this->numbers(['no_from' => 'gr-002']));
        $this->assertSame(['GR-001', 'GR-002'], $this->numbers(['no_to' => 'GR-002']));
        $this->assertSame(['GR-002'], $this->numbers(['no_from' => 'INV-9', 'no_to' => 'INV-9']));
        $this->assertSame(['GR-002'], $this->numbers(['supplier_id' => $this->s2->id]));
        $this->assertSame(['GR-002'], $this->numbers(['warehouse_id' => $this->wb->id]));
        $this->assertSame(['GR-001', 'GR-003'], $this->numbers(['entity_id' => $this->e1->id]));
        $this->assertSame(['GR-002', 'GR-003'], $this->numbers(['taxed' => 1]));
        $this->assertEquals(76480 + 68400, $this->page(['tab' => 'supplier', 'taxed' => 1])->viewData('totals')['total']);
    }

    public function test_detail_dipaginasi_per_bon(): void
    {
        for ($i = 1; $i <= 21; $i++) {
            $this->bon(sprintf('GR-%03d', $i), '2026-12-02');
        }
        $this->assertCount(20, $this->numbers([]));
        $this->assertSame(['GR-021'], $this->numbers(['page' => 2]));
        $this->assertSame(21, $this->page(['page' => 2])->viewData('totals')['trx']);
    }

    public function test_hak_akses(): void
    {
        foreach (['kasir', 'gudang', 'pegawai'] as $role) {
            $user = $this->user($role);
            $this->actingAs($user)->withSession(['hpp_unlocked_until' => time() + 600])->get('/admin/laporan-pembelian')->assertForbidden();
            $this->actingAs($user)->get('/admin/laporan-pembelian/export?format=xlsx')->assertForbidden();
            $this->actingAs($user)->get('/admin/laporan-pembelian/export?format=pdf')->assertForbidden();
        }
        $this->actingAs($this->admin)->get('/admin/report')->assertOk()->assertSee('Laporan lengkap')->assertSee(route('admin.purchase-report'), false);
    }

    public function test_excel_detail_dan_rekap(): void
    {
        $this->seedBons();
        $sheet = $this->xlsx('detail');
        $this->assertSame(8, $sheet->getHighestRow()); // judul + 3 x (1 barang + subtotal) + total
        $this->assertSame(DataType::TYPE_INLINE, $sheet->getCell('G2')->getDataType());
        $this->assertSame('8991234567890', (string) $sheet->getCell('G2')->getValue());
        $this->assertStringContainsString('_-', $sheet->getStyle('M2')->getNumberFormat()->getFormatCode());
        $this->assertEquals(213280, $sheet->getCell('Q8')->getValue());

        foreach (['harian' => 4, 'entitas' => 4, 'supplier' => 4] as $tab => $rows) {
            $this->assertSame($rows, $this->xlsx($tab)->getHighestRow(), $tab);
        }
    }

    private function xlsx(string $tab)
    {
        $res = $this->actingAs($this->admin)->get("/admin/laporan-pembelian/export?format=xlsx&tab=$tab")->assertOk();

        return IOFactory::load($res->baseResponse->getFile()->getPathname())->getActiveSheet();
    }

    public function test_pdf_sebulan_100_bon_800_baris(): void
    {
        for ($i = 1; $i <= 100; $i++) {
            $this->bon(sprintf('GR-%03d', $i), '2026-12-' . str_pad((string) ($i % 20 + 1), 2, '0', STR_PAD_LEFT), [], 8);
        }
        memory_reset_peak_usage();
        $before = memory_get_usage();
        foreach (['detail', 'harian', 'entitas', 'supplier'] as $tab) {
            $res = $this->actingAs($this->admin)->get("/admin/laporan-pembelian/export?format=pdf&tab=$tab")->assertOk();
            $this->assertSame('application/pdf', $res->headers->get('content-type'));
            $this->assertStringStartsWith('%PDF', $res->getContent());
        }
        $this->assertLessThan(256 * 1024 * 1024, memory_get_peak_usage() - $before);
    }

    public function test_pdf_terlalu_besar_ditolak_dengan_pesan(): void
    {
        $this->bon('GR-001', '2026-12-01', [], 1501);
        $this->actingAs($this->admin)->get('/admin/laporan-pembelian/export?format=pdf')
            ->assertRedirect()->assertSessionHas('error', fn ($m) => str_contains($m, 'terlalu besar'));
    }
}
