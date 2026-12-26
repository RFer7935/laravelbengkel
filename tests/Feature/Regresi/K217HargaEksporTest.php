<?php

namespace Tests\Feature\Regresi;

use App\Models\Category;
use App\Models\Entity;
use App\Models\Product;
use App\Models\ProductDetail;
use App\Models\Role;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\DataResetService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Testing\File;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

/** K217: harga di "Ekspor untuk Saldo Awal" = harga kasir (products.price_tier_*). */
class K217HargaEksporTest extends TestCase
{
    use RefreshDatabase;

    private const NEW_PRICE = [31000.0, 30000.0, 29000.0, 0.0];
    private const DUS_PRICE = [500000.0, 490000.0, 480000.0, 470000.0];

    private Product $p;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create(['role_id' => Role::where('name', 'super_admin')->first()->id, 'is_active' => true]));
        $e = Entity::create(['name' => 'MSY', 'is_active' => true, 'kind' => 'owner']);
        Warehouse::create(['entity_id' => $e->id, 'name' => 'Gudang A', 'code' => 'K217', 'is_active' => true]);
        $this->p = $this->product('ABC-1');
    }

    private function product(string $sku): Product
    {
        return Product::create(['sku' => $sku, 'name' => "Oli $sku", 'category_id' => Category::firstOrCreate(['name' => 'Oli'])->id,
            'base_unit_id' => Unit::firstOrCreate(['name' => 'Pcs', 'abbreviation' => 'Pcs'])->id, 'product_type' => 'product',
            'hpp_method' => 'lifo'] + $this->tiers([25000, 24000, 23000, 22000]));
    }

    private function tiers(array $v): array
    {
        return array_combine(Product::PRICE_TIERS, $v);
    }

    private function prices(object $m): array
    {
        return array_map(fn ($t) => (float) $m->{$t}, Product::PRICE_TIERS);
    }

    private function variants(): void
    {
        ProductDetail::create(['product_id' => $this->p->id, 'is_default' => true, 'title' => 'Oli ABC-1', 'kemasan' => 'Pcs']);
        ProductDetail::create(['product_id' => $this->p->id, 'is_default' => false, 'title' => 'Oli Dus', 'kemasan' => 'Dus'] + $this->tiers(self::DUS_PRICE));
    }

    private function detail(string $kemasan): ProductDetail
    {
        return ProductDetail::where('product_id', $this->p->id)->where('kemasan', $kemasan)->sole();
    }

    private function putProduct(array $data): void
    {
        $this->putJson("/api/products/{$this->p->id}", $data)->assertOk();
    }

    /** @return array{0: string, 1: array} isi file + baris [kemasan => 4 harga] */
    private function export(): array
    {
        $path = $this->get(route('warehouse.export-saldo-awal'))->assertOk()->baseResponse->getFile()->getPathname();
        $xlsx = file_get_contents($path);
        $rows = IOFactory::load($path)->getSheet(0)->toArray(null, true, false, false);
        $h = array_flip(array_shift($rows));
        $prices = [];
        foreach ($rows as $r) {
            $prices[(string) $r[$h['KEMASAN']]] = array_map(fn ($c) => (float) $r[$h[$c]], ['HARGA JUAL', 'HARGA BENGKEL', 'HARGA LANGGANAN', 'HARGA DEALER']);
        }

        return [$xlsx, $prices];
    }

    private function import(string $content, string $name = 'saldo.xlsx'): void
    {
        $this->postJson('/api/warehouse/import-excel', ['file' => File::createWithContent($name, $content)])
            ->assertOk()->assertJsonPath('summary.gagal', 0);
    }

    public function test_price_change_reaches_main_variant_export_and_reimport(): void
    {
        $this->variants();
        $this->putProduct($this->tiers(self::NEW_PRICE));

        $this->assertSame(self::NEW_PRICE, $this->prices($this->detail('Pcs')));
        $this->assertSame(self::DUS_PRICE, $this->prices($this->detail('Dus')));
        [$xlsx, $rows] = $this->export();
        $this->assertSame(['Pcs' => self::NEW_PRICE, 'Dus' => self::DUS_PRICE], $rows);

        // diimpor lagi tanpa dikosongkan: harga kasir dan harga Dus tetap
        $this->import($xlsx);
        $this->assertSame(self::NEW_PRICE, $this->prices($this->p->fresh()));
        $this->assertSame(self::NEW_PRICE, $this->prices($this->detail('Pcs')));
        $this->assertSame(self::DUS_PRICE, $this->prices($this->detail('Dus')));
    }

    public function test_price_survives_export_reset_import(): void
    {
        $this->variants();
        $this->putProduct($this->tiers(self::NEW_PRICE));
        [$xlsx] = $this->export();

        Schema::disableForeignKeyConstraints();
        foreach (array_merge(DataResetService::PRODUCTS, ['stock_batches', 'batch_movements']) as $t) {
            DB::table($t)->delete();
        }
        Schema::enableForeignKeyConstraints();
        $this->import($xlsx);

        $this->p = Product::where('sku', 'ABC-1')->sole();
        $this->assertSame(self::NEW_PRICE, $this->prices($this->p));
        $this->assertSame(self::NEW_PRICE, $this->prices($this->detail('Pcs')));
        $this->assertSame(self::DUS_PRICE, $this->prices($this->detail('Dus')));
    }

    public function test_variant_created_by_title_takes_product_price(): void
    {
        $this->putProduct(['title' => 'Oli Judul']);

        $this->assertSame([25000.0, 24000.0, 23000.0, 22000.0], $this->prices(ProductDetail::where('product_id', $this->p->id)->sole()));
        $this->assertSame([25000.0, 24000.0, 23000.0, 22000.0], $this->export()[1]['']);
    }

    public function test_new_product_with_repeated_row_keeps_variant_equal(): void
    {
        $this->import("KODE ITEM;NAMA ITEM;JENIS;KEMASAN;HARGA JUAL\nNEW-1;Busi;Oli;Pcs;25000\nNEW-1;Busi;Oli;Pcs;30000\n", 'a.csv');

        $p = Product::where('sku', 'NEW-1')->sole();
        $this->assertSame(array_fill(0, 4, 25000.0), $this->prices($p));
        $this->assertSame(array_fill(0, 4, 25000.0), $this->prices(ProductDetail::where('product_id', $p->id)->sole()));
    }

    public function test_export_uses_product_price_when_variant_differs(): void
    {
        $this->variants();
        DB::table('product_details')->where('kemasan', 'Pcs')->update(['price_tier_1' => 1]);

        $this->assertSame([25000.0, 24000.0, 23000.0, 22000.0], $this->export()[1]['Pcs']);
    }

    public function test_migration_levels_only_differing_main_variants(): void
    {
        $this->variants();
        $equal = $this->product('ABC-2');
        ProductDetail::create(['product_id' => $equal->id, 'is_default' => true, 'title' => 'Sama']);
        $lone = $this->product('ABC-3'); // satu-satunya varian, tidak ditandai default
        ProductDetail::create(['product_id' => $lone->id, 'is_default' => false, 'title' => 'Tunggal'] + $this->tiers([1, 2, 3, 4]));
        DB::table('product_details')->where('product_id', $this->p->id)->where('kemasan', 'Pcs')->update(['price_tier_1' => 80000]);
        DB::table('product_details')->update(['updated_at' => '2020-01-01 00:00:00']);

        $rows = fn (string $t) => DB::table($t)->orderBy('id')->get()->map(fn ($r) => (array) $r)->all();
        $products = $rows('products');
        $before = collect($rows('product_details'))->keyBy('title');
        $migration = require database_path('migrations/2026_12_26_000200_sync_main_variant_prices.php');
        $migration->up();

        $after = collect($rows('product_details'))->keyBy('title');
        $this->assertSame($products, $rows('products'));
        $this->assertSame($before['Oli Dus'], $after['Oli Dus']);
        $this->assertSame($before['Sama'], $after['Sama']);
        foreach (['Oli ABC-1', 'Tunggal'] as $title) {
            $this->assertSame([25000.0, 24000.0, 23000.0, 22000.0], $this->prices((object) $after[$title]), $title);
        }
        $this->assertCount(4, $after);

        $this->travel(1)->minutes();
        $migration->up();
        $this->assertSame($after->all(), collect($rows('product_details'))->keyBy('title')->all());
    }
}
