<?php

namespace Tests\Feature;

use App\Models\Entity;
use App\Models\Product;
use App\Models\ProductRack;
use App\Models\RackLocation;
use App\Models\Role;
use App\Models\StockBatch;
use App\Models\User;
use App\Models\Warehouse;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class K52FindingsTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        array_map('unlink', glob(storage_path('app/backups/k52-*')) ?: []);
        array_map('unlink', glob(storage_path('app/backups/sebelum-kosongkan_*')) ?: []);
        parent::tearDown();
    }

    private function admin(): User
    {
        $this->seed(RoleSeeder::class);
        $u = User::factory()->create(['role_id' => Role::where('name', 'super_admin')->first()->id, 'password' => bcrypt('rahasia123')]);
        $this->actingAs($u);
        return $u;
    }

    private function whs(): array
    {
        $out = [];
        foreach (['A', 'B', 'C'] as $c) {
            $e = Entity::create(['name' => "G$c", 'is_active' => true]);
            $w = Warehouse::create(['entity_id' => $e->id, 'name' => "G$c", 'code' => "WH-$c", 'is_active' => true]);
            $out[] = [$w, RackLocation::create(['code' => "R-$c", 'entity_id' => $e->id, 'warehouse_id' => $w->id])];
        }
        return $out;
    }

    private function payload(array $racks): array
    {
        $cat = \App\Models\Category::firstOrCreate(['name' => 'Sparepart']);
        $unit = \App\Models\Unit::firstOrCreate(['name' => 'Pcs'], ['abbreviation' => 'Pcs']);
        return ['name' => 'Busi K52', 'category_id' => $cat->id, 'base_unit_id' => $unit->id, 'product_type' => 'product',
            'price_tier_1' => 1000, 'price_tier_2' => 0, 'price_tier_3' => 0, 'price_tier_4' => 0,
            'min_stock_threshold' => 0, 'racks' => $racks];
    }

    public function test_product_create_and_update_with_partial_racks(): void
    {
        $this->admin();
        $w = $this->whs();
        $row = fn ($i, $on) => ['warehouse_id' => $w[$i][0]->id, 'rack_location_id' => $on ? $w[$i][1]->id : null];

        // buat: rak hanya gudang 1 dari 3, lalu tanpa rak sama sekali
        $id = $this->postJson('/api/products', $this->payload([$row(0, 1), $row(1, 0), $row(2, 0)]))->assertSuccessful()->json('id') ?? Product::first()->id;
        $this->assertSame(1, ProductRack::where('product_id', $id)->count());

        // ubah: semua kosong => baris dihapus; 1 dari 3; lalu lengkap
        $this->putJson("/api/products/$id", $this->payload([$row(0, 0), $row(1, 0), $row(2, 0)]))->assertOk();
        $this->assertSame(0, ProductRack::where('product_id', $id)->count());
        $this->putJson("/api/products/$id", $this->payload([$row(0, 0), $row(1, 1), $row(2, 0)]) + ['rack_location_id' => $w[1][1]->id])->assertOk();
        $this->assertSame([$w[1][0]->id], ProductRack::where('product_id', $id)->pluck('warehouse_id')->all());
        $this->putJson("/api/products/$id", $this->payload([$row(0, 1), $row(1, 1), $row(2, 1)]))->assertOk();
        $this->assertSame(3, ProductRack::where('product_id', $id)->count());
    }

    public function test_multipart_update_with_empty_racks_like_formdata(): void
    {
        $this->admin();
        $w = $this->whs();
        $id = Product::create(['sku' => 'K52-M', 'name' => 'M', 'category_id' => \App\Models\Category::firstOrCreate(['name' => 'S'])->id,
            'base_unit_id' => \App\Models\Unit::firstOrCreate(['name' => 'Pcs'], ['abbreviation' => 'Pcs'])->id, 'price_tier_1' => 1])->id;
        // FormData klien: kunci rack_location_id dilewati untuk "Tanpa rak"; "" juga harus lolos
        $this->post("/api/products/$id", ['_method' => 'PUT', 'racks' => [
            ['warehouse_id' => $w[0][0]->id, 'rack_location_id' => $w[0][1]->id],
            ['warehouse_id' => $w[1][0]->id],
            ['warehouse_id' => $w[2][0]->id, 'rack_location_id' => ''],
        ]], ['Accept' => 'application/json'])->assertOk();
        $this->assertSame(1, ProductRack::where('product_id', $id)->count());
    }

    public function test_low_stock_is_one_query_and_correct(): void
    {
        $this->admin();
        $cat = \App\Models\Category::firstOrCreate(['name' => 'Sparepart']);
        $unit = \App\Models\Unit::firstOrCreate(['name' => 'Pcs'], ['abbreviation' => 'Pcs']);
        $e = Entity::create(['name' => 'T', 'is_active' => true]);
        $mk = fn ($sku, $min, $qty) => tap(Product::create(['sku' => $sku, 'name' => $sku, 'category_id' => $cat->id,
            'base_unit_id' => $unit->id, 'price_tier_1' => 1, 'is_flagged_for_alert' => true, 'min_stock_threshold' => $min]),
            fn ($p) => $qty === null ?: StockBatch::create(['product_id' => $p->id, 'entity_id' => $e->id, 'purchase_price' => 1,
                'unit_cost' => 1, 'quantity_received' => $qty, 'quantity_remaining' => $qty, 'unit_id' => $unit->id, 'received_at' => now()]));
        $mk('RENDAH', 5, 3); $mk('KOSONG', 0, null); $mk('AMAN', 2, 10);

        \DB::enableQueryLog();
        $res = $this->getJson('/api/notifications/low-stock')->assertOk();
        $this->assertLessThanOrEqual(8, count(\DB::getQueryLog())); // tidak per produk
        $this->assertEqualsCanonicalizing(['RENDAH'] /* K59: min 0 = tak dipantau */, array_column($res->json('data'), 'sku'));
        $this->assertSame(1, $res->json('total'));
        $this->assertSame(3.0, (float) collect($res->json('data'))->firstWhere('sku', 'RENDAH')['stock']);
    }

    public function test_backup_validity_check(): void
    {
        $d = storage_path('app/backups');
        @mkdir($d, 0755, true);
        file_put_contents("$d/k52-ok.sql.gz", gzencode("-- x\nCREATE TABLE a (id int);"));
        file_put_contents("$d/k52-1byte.sql.gz", 'x');
        file_put_contents("$d/k52-nodump.sql.gz", gzencode(str_repeat('INSERT INTO a;', 200)));
        $c = \App\Console\Commands\BackupDatabaseCommand::class;
        $this->assertTrue($c::isValidBackup("$d/k52-ok.sql.gz"));
        $this->assertFalse($c::isValidBackup("$d/k52-1byte.sql.gz"));
        $this->assertFalse($c::isValidBackup("$d/k52-nodump.sql.gz"));
        $this->assertFalse($c::isValidBackup("$d/k52-missing.sql.gz"));
    }

    public function test_reset_aborts_and_cleans_up_when_backup_is_invalid_or_mysqldump_fails(): void
    {
        // 1) perintah cadangan menulis berkas 1 byte -> reset berhenti, berkas dihapus, data utuh
        Artisan::command('app:backup-database {--filename=}', function () {
            @mkdir(storage_path('app/backups'), 0755, true);
            file_put_contents(storage_path('app/backups/' . $this->option('filename') . '.gz'), 'x');
            return 0;
        });
        $this->admin(); // setelah fake didaftarkan (seed mem-boot kernel Artisan)
        $this->postJson('/admin/data-reset', ['confirmation' => 'KOSONGKAN', 'password' => 'rahasia123'])->assertStatus(500);
        $this->assertSame([], glob(storage_path('app/backups/sebelum-kosongkan_*')));
        $this->assertSame(0, \App\Models\AuditLog::where('action', 'reset_data')->count());
    }

    public function test_real_backup_command_fails_cleanly_when_mysqldump_fails(): void
    {
        config(['database.connections.mysql.host' => '127.0.0.1', 'database.connections.mysql.port' => '1']);
        $code = Artisan::call('app:backup-database', ['--filename' => 'k52-gagal.sql']);
        $this->assertSame(1, $code);
        $this->assertFileDoesNotExist(storage_path('app/backups/k52-gagal.sql.gz'));
        $this->assertFileDoesNotExist(storage_path('app/backups/k52-gagal.sql'));
    }

    public function test_wrong_password_never_creates_backup(): void
    {
        $this->admin();
        $this->postJson('/admin/data-reset', ['confirmation' => 'KOSONGKAN', 'password' => 'salah'])
            ->assertStatus(422)->assertJsonPath('errors.password.0', 'Password salah.');
        $this->assertSame([], glob(storage_path('app/backups/sebelum-kosongkan_*')));
    }

    public function test_admin_grid_uses_min_card_width_and_suggestions_use_chips(): void
    {
        $src = file_get_contents(resource_path('views/admin/master-data.blade.php'));
        $this->assertStringContainsString('id="product-view-grid" class="hidden grid gap-4" style="grid-template-columns:repeat(auto-fill,minmax(', $src);
        $this->assertStringNotContainsString('xl:grid-cols-5 gap-4">', substr($src, strpos($src, 'id="product-view-grid"') - 20, 200));
        $this->assertStringNotContainsString("join(' | ')", $src); // saran pencarian: chip bersama, bukan teks polos
    }
}
