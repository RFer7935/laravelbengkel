<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use App\Services\DatabaseRestoreService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Mockery;
use Tests\TestCase;

class K101aRestoreFromFileTest extends TestCase
{
    use RefreshDatabase;

    private const DUMP = "-- dump\nCREATE TABLE `migrations` (`id` int);\nCREATE TABLE `users` (`id` int);\nINSERT INTO `users` VALUES (1);\n";

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    private function userWithRole(string $role): User
    {
        return User::factory()->create(['role_id' => Role::where('name', $role)->first()->id]);
    }

    /** Layanan asli untuk validasi, tetapi backup/mysql/migrate palsu (tidak ada proses nyata). */
    private function fakeService(bool $expectRestore): void
    {
        $m = Mockery::mock(DatabaseRestoreService::class)->makePartial();
        if ($expectRestore) {
            $m->shouldReceive('preBackup')->once()->ordered()->andReturn('bengkelpro_sebelum-pulihkan-x.sql.gz');
            $m->shouldReceive('restore')->once()->ordered();
            $m->shouldReceive('postRestore')->once()->ordered();
        } else {
            $m->shouldNotReceive('preBackup');
            $m->shouldNotReceive('restore');
            $m->shouldNotReceive('postRestore');
        }
        $this->instance(DatabaseRestoreService::class, $m);
    }

    private function upload(User $u, UploadedFile $f, string $confirm = 'PULIHKAN')
    {
        return $this->actingAs($u)->postJson('/api/backups/restore-upload', ['file' => $f, 'confirm' => $confirm]);
    }

    public function test_non_super_admin_gets_403(): void
    {
        $this->fakeService(false);
        $this->upload($this->userWithRole('kasir'), UploadedFile::fake()->createWithContent('a.sql', self::DUMP))->assertForbidden();
    }

    public function test_invalid_files_are_rejected_422_without_touching_db(): void
    {
        $this->fakeService(false);
        $admin = $this->userWithRole('super_admin');

        $this->upload($admin, UploadedFile::fake()->createWithContent('x.sql', "DROP TABLE users;\n"))->assertStatus(422);
        $this->upload($admin, UploadedFile::fake()->createWithContent('x.txt', self::DUMP))->assertStatus(422);
        $this->upload($admin, UploadedFile::fake()->createWithContent('x.sql.gz', self::DUMP))->assertStatus(422); // bukan gzip
        $this->upload($admin, UploadedFile::fake()->createWithContent('x.sql', "DROP DATABASE bengkel;\n" . self::DUMP))->assertStatus(422);
        $this->upload($admin, UploadedFile::fake()->createWithContent('ok.sql', self::DUMP), 'ya')->assertStatus(422); // konfirmasi salah

        $this->assertDatabaseHas('users', ['id' => $admin->id]);
    }

    public function test_valid_sql_runs_prebackup_then_restore_then_migrate(): void
    {
        $this->fakeService(true);
        $res = $this->upload($this->userWithRole('super_admin'), UploadedFile::fake()->createWithContent('ok.sql', self::DUMP));

        $res->assertOk()->assertJson(['success' => true, 'pre_backup' => 'bengkelpro_sebelum-pulihkan-x.sql.gz']);
    }

    public function test_valid_sql_gz_is_accepted(): void
    {
        $this->fakeService(true);
        $this->upload($this->userWithRole('super_admin'), UploadedFile::fake()->createWithContent('ok.sql.gz', gzencode(self::DUMP)))->assertOk();
    }
}
