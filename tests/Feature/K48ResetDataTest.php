<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Entity;
use App\Models\Product;
use App\Models\Role;
use App\Models\StockBatch;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class K48ResetDataTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        array_map('unlink', glob(storage_path('app/backups/sebelum-kosongkan_*')) ?: []); // K52: tes tak boleh meninggalkan berkas di backups
        parent::tearDown();
    }

    private function user(string $role): User
    {
        $this->seed(RoleSeeder::class);
        return User::factory()->create(['role_id' => Role::where('name', $role)->first()->id, 'password' => bcrypt('rahasia123')]);
    }

    /** Cadangan palsu (mysqldump tak ada di test); $ok=false meniru gagal. */
    private function fakeBackup(bool $ok = true): void
    {
        Artisan::command('app:backup-database {--filename=}', function () use ($ok) {
            if (!$ok) {
                return 1;
            }
            @mkdir(storage_path('app/backups'), 0755, true);
            file_put_contents(storage_path('app/backups/' . $this->option('filename') . '.gz'), gzencode('CREATE TABLE t (id int);'));
            return 0;
        });
    }

    private function seedData(): Product
    {
        $unit = Unit::firstOrCreate(['name' => 'Pcs'], ['abbreviation' => 'pcs']);
        $entity = Entity::firstOrCreate(['name' => 'Toko Utama']);
        $supplier = Supplier::create(['name' => 'Sup K48']);
        $product = Product::create([
            'sku' => 'K48-1', 'name' => 'Produk K48',
            'category_id' => Category::firstOrCreate(['name' => 'Sparepart'])->id,
            'brand_id' => Brand::firstOrCreate(['name' => 'BrandA'])->id,
            'base_unit_id' => $unit->id, 'product_type' => 'product',
            'price_tier_1' => 100000, 'is_active' => true,
        ]);
        DB::table('product_barcodes')->insert(['product_id' => $product->id, 'barcode' => '8999K48', 'created_at' => now(), 'updated_at' => now()]);
        StockBatch::create([
            'product_id' => $product->id, 'entity_id' => $entity->id, 'supplier_id' => $supplier->id,
            'purchase_price' => 50000, 'unit_cost' => 50000, 'quantity_received' => 10,
            'quantity_remaining' => 10, 'unit_id' => $unit->id, 'received_at' => now(),
        ]);
        Customer::create(['name' => 'Cust K48', 'phone' => '081234567890', 'address' => 'x', 'business_type' => 'bengkel', 'price_tier' => 1]);
        return $product;
    }

    private function doReset(array $extra = [])
    {
        return $this->postJson('/admin/data-reset', $extra + ['confirmation' => 'KOSONGKAN', 'password' => 'rahasia123']);
    }

    public function test_non_admin_forbidden(): void
    {
        $this->fakeBackup();
        foreach (['kasir', 'gudang'] as $role) {
            $this->actingAs($this->user($role));
            $this->doReset()->assertForbidden();
            $this->getJson('/admin/data-reset/preview')->assertForbidden();
        }
    }

    public function test_wrong_password_or_word_rejected_and_nothing_deleted(): void
    {
        $this->fakeBackup();
        $this->actingAs($this->user('super_admin'));
        $this->seedData();
        $this->doReset(['password' => 'salah'])->assertStatus(422);
        $this->doReset(['confirmation' => 'kosongkan'])->assertStatus(422);
        $this->assertSame(1, StockBatch::count());
    }

    public function test_transactions_only_keeps_products_and_people(): void
    {
        $this->fakeBackup();
        $admin = $this->user('super_admin');
        $this->actingAs($admin);
        $this->seedData();
        $res = $this->doReset()->assertOk();
        $this->assertSame(0, StockBatch::count());
        $this->assertSame(1, Product::count());
        $this->assertSame(1, Customer::count());
        $this->assertSame(1, Supplier::count());
        $this->assertSame(1, User::count());
        $this->assertSame(10, $res->json('before.stock_batches') + 9);
        $this->assertSame([], $res->json('orphans'));
        $this->assertFileExists(storage_path('app/backups/' . $res->json('backup')));
    }

    public function test_with_people_and_products(): void
    {
        $this->fakeBackup();
        $this->actingAs($this->user('super_admin'));
        $this->seedData();
        $this->doReset(['products' => true, 'people' => true])->assertOk()->assertJsonPath('orphans', []);
        $this->assertSame(0, Product::withTrashed()->count());
        $this->assertSame(0, DB::table('product_barcodes')->count());
        $this->assertSame(0, Customer::count());
        $this->assertSame(0, Supplier::count());
        $this->assertSame(1, Category::count());
        $this->assertSame(1, Unit::count());
        $this->assertSame(1, User::count());
        $this->assertSame(1, DB::table('roles')->where('name', 'super_admin')->count());
    }

    public function test_backup_failure_aborts(): void
    {
        $this->fakeBackup(false);
        $this->actingAs($this->user('super_admin'));
        $this->seedData();
        $this->doReset(['products' => true])->assertStatus(500);
        $this->assertSame(1, StockBatch::count());
        $this->assertSame(1, Product::count());
        $this->assertSame(0, AuditLog::where('action', 'reset_data')->count());
    }

    public function test_audit_log_written_and_kept(): void
    {
        $this->fakeBackup();
        $admin = $this->user('super_admin');
        $this->actingAs($admin);
        $this->seedData();
        AuditLog::create(['user_id' => $admin->id, 'action' => 'login', 'module' => 'auth', 'subject_type' => 'User']);
        $res = $this->doReset(['products' => true])->assertOk();
        $log = AuditLog::where('action', 'reset_data')->firstOrFail();
        $this->assertSame($admin->id, $log->user_id);
        $this->assertSame($res->json('backup'), $log->new_values['backup']);
        $this->assertSame('transaksi+produk', $log->new_values['opsi']);
        $this->assertSame(1, AuditLog::where('action', 'login')->count());
    }
}
