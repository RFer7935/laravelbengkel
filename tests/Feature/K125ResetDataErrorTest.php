<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use App\Services\DataResetService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class K125ResetDataErrorTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        array_map('unlink', glob(storage_path('app/backups/sebelum-kosongkan_*')) ?: []);
        parent::tearDown();
    }

    private function admin(): void
    {
        $this->seed(RoleSeeder::class);
        $this->actingAs(User::factory()->create(['role_id' => Role::where('name', 'super_admin')->first()->id, 'password' => bcrypt('rahasia123')]));
    }

    private function fakeBackup(bool $ok): void
    {
        Artisan::command('app:backup-database {--filename=}', function () use ($ok) {
            if (!$ok) {
                $this->error('mysqldump: Got error: 1045 Access denied');
                return 1;
            }
            @mkdir(storage_path('app/backups'), 0755, true);
            file_put_contents(storage_path('app/backups/' . $this->option('filename') . '.gz'), gzencode('CREATE TABLE t (id int);'));
            return 0;
        });
    }

    private function doReset()
    {
        return $this->postJson('/admin/data-reset', ['confirmation' => 'KOSONGKAN', 'password' => 'rahasia123']);
    }

    public function test_success_returns_backup_name(): void
    {
        $this->fakeBackup(true);
        $this->admin();
        $res = $this->doReset()->assertOk();
        $this->assertStringStartsWith('sebelum-kosongkan_', $res->json('backup'));
    }

    public function test_non_runtime_throwable_returns_json_with_reason(): void
    {
        $this->admin();
        $this->app->bind(DataResetService::class, fn () => new class extends DataResetService {
            public function run(bool $products, bool $people, int $userId, ?string $ip = null): array
            {
                throw new \TypeError('Allowed memory size exhausted');
            }
        });
        $this->doReset()->assertStatus(500)->assertJson(fn ($j) => $j->where('message', fn ($m) => str_contains($m, 'Allowed memory size exhausted') && str_contains($m, 'Data tidak dihapus')));
    }

    public function test_backup_failure_says_so_and_deletes_nothing(): void
    {
        $this->fakeBackup(false);
        $this->admin();
        \App\Models\Supplier::create(['name' => 'Sup K125']);
        $before = [DB::table('roles')->count(), \App\Models\Supplier::count()];
        $res = $this->postJson('/admin/data-reset', ['people' => true, 'confirmation' => 'KOSONGKAN', 'password' => 'rahasia123'])->assertStatus(500);
        $this->assertStringStartsWith('Backup gagal, data tidak dihapus.', $res->json('message'));
        $this->assertStringContainsString('Access denied', $res->json('message'));
        $this->assertSame($before, [DB::table('roles')->count(), \App\Models\Supplier::count()]);
    }
}
