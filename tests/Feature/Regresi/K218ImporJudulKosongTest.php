<?php

namespace Tests\Feature\Regresi;

use App\Models\Category;
use App\Models\Entity;
use App\Models\Product;
use App\Models\ProductAlias;
use App\Models\ProductBarcode;
use App\Models\ProductDetail;
use App\Models\Role;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Testing\File;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

/** K218: impor ulang file ekspor tidak membuat varian kedua dan tidak mengubah harga kasir. */
class K218ImporJudulKosongTest extends TestCase
{
    use RefreshDatabase;

    private const OLD_PRICE = [100.0, 100.0, 100.0, 100.0];
    private const NEW_PRICE = [999.0, 999.0, 999.0, 999.0];
    private const DUS_PRICE = [5000.0, 4900.0, 4800.0, 4700.0];

    private Product $p;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create(['role_id' => Role::where('name', 'super_admin')->first()->id, 'is_active' => true]));
        $e = Entity::create(['name' => 'MSY', 'is_active' => true, 'kind' => 'owner']);
        Warehouse::create(['entity_id' => $e->id, 'name' => 'Gudang A', 'code' => 'K218', 'is_active' => true]);
        $this->p = Product::create(['sku' => 'ABC-1', 'name' => 'Oli X', 'category_id' => Category::firstOrCreate(['name' => 'Oli'])->id,
            'base_unit_id' => Unit::firstOrCreate(['name' => 'Pcs', 'abbreviation' => 'Pcs'])->id, 'product_type' => 'product',
            'hpp_method' => 'lifo'] + $this->tiers(self::OLD_PRICE));
    }

    private function tiers(array $v): array
    {
        return array_combine(Product::PRICE_TIERS, $v);
    }

    private function prices(object $m): array
    {
        return array_map(fn ($t) => (float) $m->{$t}, Product::PRICE_TIERS);
    }

    private function variant(?string $title, ?string $kemasan, bool $default, array $prices = self::OLD_PRICE): ProductDetail
    {
        return ProductDetail::create(['product_id' => $this->p->id, 'is_default' => $default, 'title' => $title, 'kemasan' => $kemasan] + $this->tiers($prices));
    }

    /** @return array{0: string, 1: array<int,array<string,mixed>>} isi file xlsx + baris [judul kolom => nilai] */
    private function export(): array
    {
        $path = $this->get(route('warehouse.export-saldo-awal'))->assertOk()->baseResponse->getFile()->getPathname();
        $xlsx = file_get_contents($path);
        $rows = IOFactory::load($path)->getSheet(0)->toArray(null, true, false, false);
        $header = array_shift($rows);

        return [$xlsx, array_map(fn ($r) => array_combine($header, $r), $rows)];
    }

    private function csv(array $rows): string
    {
        $f = fopen('php://temp', 'r+');
        fputcsv($f, array_keys($rows[0]), ';', '"', '');
        foreach ($rows as $r) {
            fputcsv($f, $r, ';', '"', '');
        }
        rewind($f);

        return stream_get_contents($f);
    }

    private function import(string $content, string $name = 'saldo.xlsx'): void
    {
        $this->postJson('/api/warehouse/import-excel', ['file' => File::createWithContent($name, $content)])
            ->assertOk()->assertJsonPath('summary.gagal', 0);
    }

    public static function kemasanProvider(): array
    {
        return ['dengan kemasan' => ['Pcs'], 'tanpa kemasan' => [null]];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('kemasanProvider')]
    public function test_reimport_of_blank_title_variant_keeps_one_variant_and_cashier_price(?string $kemasan): void
    {
        $main = $this->variant('Oli X', $kemasan, true);
        $this->putJson("/api/products/{$this->p->id}", ['title' => null])->assertOk();
        $check = function (array $price) use ($main) {
            $d = ProductDetail::where('product_id', $this->p->id)->sole();
            $this->assertSame($main->id, $d->id);
            $this->assertTrue($d->is_default);
            $this->assertSame('', (string) $d->title);
            $this->assertSame($price, $this->prices($d));
            $this->assertSame($price, $this->prices($this->p->fresh()));
        };

        $this->import($this->export()[0]);
        $check(self::OLD_PRICE);

        $this->putJson("/api/products/{$this->p->id}", $this->tiers(self::NEW_PRICE))->assertOk();
        [$xlsx, $rows] = $this->export();
        $this->assertCount(1, $rows);
        $this->import($xlsx);
        $check(self::NEW_PRICE);
    }

    public function test_blank_title_extra_variant_keeps_its_price(): void
    {
        $this->variant(null, 'Pcs', true);
        $this->variant(null, 'Dus', false, self::DUS_PRICE);

        $this->import($this->export()[0]);

        $this->assertSame(2, ProductDetail::count());
        $this->assertSame(self::DUS_PRICE, $this->prices(ProductDetail::where('kemasan', 'Dus')->sole()));
        $this->assertSame(self::OLD_PRICE, $this->prices($this->p->fresh()));
    }

    public function test_renaming_product_in_exported_file_does_not_add_variant(): void
    {
        $this->variant(null, 'Pcs', true);
        $rows = $this->export()[1];
        $rows[0]['NAMA ITEM'] = 'Oli Baru';

        $this->import($this->csv($rows), 'a.csv');

        $this->assertSame('Oli Baru', $this->p->fresh()->name);
        $this->assertSame('', (string) ProductDetail::sole()->title);
    }

    public function test_odd_titles_still_match_after_xlsx_and_csv(): void
    {
        $this->variant('Oli  Spasi', 'Pcs', true);
        foreach (['A' => "Oli\rCR", 'B' => "Oli\x01Kontrol", 'C' => "Oli\u{00A0}Nbsp"] as $kemasan => $title) {
            $this->variant('x', $kemasan, false, self::DUS_PRICE);
            DB::table('product_details')->where('kemasan', $kemasan)->update(['title' => $title]);
        }
        $ids = ProductDetail::orderBy('id')->pluck('id')->all();
        $before = DB::table('product_details')->orderBy('id')->get(['title', 'kemasan'])->all();

        foreach (['xlsx', 'csv'] as $format) {
            DB::table('product_details')->orderBy('id')->get()->each(fn ($d, $i) => DB::table('product_details')->where('id', $d->id)->update(['title' => $before[$i]->title]));
            [$xlsx, $rows] = $this->export();
            $format === 'xlsx' ? $this->import($xlsx) : $this->import($this->csv($rows), 'a.csv');

            $this->assertSame($ids, ProductDetail::orderBy('id')->pluck('id')->all(), $format);
            $this->assertSame(self::OLD_PRICE, $this->prices($this->p->fresh()), $format);
            foreach (ProductDetail::where('is_default', false)->get() as $d) {
                $this->assertSame(self::DUS_PRICE, $this->prices($d), $format);
            }
        }
    }

    public function test_double_space_and_single_space_titles_stay_two_variants(): void
    {
        $this->variant('A  B', 'Pcs', true);
        $this->variant('A B', 'Pcs', false, self::DUS_PRICE);

        [$xlsx, $rows] = $this->export();
        $this->assertCount(2, $rows);
        $this->import($xlsx);

        $this->assertSame(2, ProductDetail::count());
        $this->assertSame(self::OLD_PRICE, $this->prices(ProductDetail::where('title', 'A  B')->sole()));
        $this->assertSame(self::DUS_PRICE, $this->prices(ProductDetail::where('title', 'A B')->sole()));
    }

    public function test_already_doubled_main_variant_exports_as_one_row(): void
    {
        $main = $this->variant('Oli X', 'Pcs', true);
        $blank = $this->variant(null, 'Pcs', false, self::DUS_PRICE);
        foreach (['111' => $main, '222' => $blank] as $barcode => $d) {
            ProductBarcode::create(['product_id' => $this->p->id, 'product_detail_id' => $d->id, 'barcode' => (string) $barcode]);
        }

        [$xlsx, $rows] = $this->export();
        $this->assertCount(1, $rows);
        $this->assertSame('111;222', (string) $rows[0]['BARCODE']);
        $this->assertSame(100.0, (float) $rows[0]['HARGA JUAL']);
        $this->import($xlsx);

        $this->assertSame(2, ProductDetail::count());
        $this->assertSame(self::OLD_PRICE, $this->prices($this->p->fresh()));
    }

    public function test_new_variant_count_is_real_in_preview_and_import(): void
    {
        $this->variant(null, 'Pcs', true);
        $head = "KODE ITEM;NAMA ITEM;JENIS;KEMASAN;JUDUL ITEM;BARCODE;HARGA JUAL\n";
        $cases = [
            'barcode saja' => ["ABC-1;Oli X;Oli;Pcs;Oli X;999001;100\n", 0],
            'varian baru' => ["ABC-1;Oli X;Oli;Dus;Oli Dus;;5000\n", 1],
            'produk baru baris ganda' => ["NEW-1;Busi;Oli;Pcs;;999002;100\nNEW-1;Busi;Oli;Pcs;;999003;100\n", 1],
        ];

        foreach ($cases as $label => [$rows, $expected]) {
            $before = ProductDetail::count();
            $preview = $this->postJson('/api/warehouse/import-excel-preview', ['file' => File::createWithContent('a.csv', $head . $rows)])->assertOk();
            $this->assertSame($expected, $preview->json('varian_baru'), $label);
            $this->postJson('/api/warehouse/import-excel', ['import_token' => $preview->json('import_token')])
                ->assertOk()->assertJsonPath('summary.gagal', 0)->assertJsonPath('summary.varian_baru', $expected);
            $this->assertSame($expected, ProductDetail::count() - $before, $label);
        }
    }

    public function test_rolled_back_group_is_not_counted(): void
    {
        ProductAlias::creating(fn () => throw new \DomainException('gagal'));
        $csv = "KODE ITEM;NAMA ITEM;JENIS;KEMASAN;HARGA JUAL;PERSAMAAN\nNEW-2;Busi;Oli;Pcs;100;alias\n";

        $this->postJson('/api/warehouse/import-excel', ['file' => File::createWithContent('a.csv', $csv)])
            ->assertOk()->assertJsonPath('summary.gagal', 1)->assertJsonPath('summary.varian_baru', 0);
        $this->assertSame(0, ProductDetail::count());
    }
}
