<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;
use ZipArchive;

class K121BackupFullTest extends TestCase
{
    use RefreshDatabase;

    private string $oldPath;
    private string $fakeBin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->oldPath = (string) getenv('PATH');
        $this->fakeBin = sys_get_temp_dir() . '/k121bin_' . uniqid();
        mkdir($this->fakeBin);
    }

    protected function tearDown(): void
    {
        putenv('PATH=' . $this->oldPath);
        @unlink($this->fakeBin . '/mysqldump');
        @rmdir($this->fakeBin);
        foreach (glob(storage_path('app/backups/*k121*')) ?: [] as $f) { @unlink($f); }
        foreach (glob(storage_path('app/backups/bengkelpro_full_*.zip')) ?: [] as $f) { @unlink($f); }
        foreach (glob(storage_path('app/backups/bengkelpro_20*.sql.gz')) ?: [] as $f) { @unlink($f); }
        @unlink(storage_path('app/public/k121-media.txt'));
        parent::tearDown();
    }

    private function admin(): User
    {
        $this->seed(RoleSeeder::class);
        return User::factory()->create(['role_id' => Role::where('name', 'super_admin')->first()->id]);
    }

    /** mysqldump palsu di PATH: $body = isi skrip sh. */
    private function fakeMysqldump(string $body): void
    {
        file_put_contents($this->fakeBin . '/mysqldump', "#!/bin/sh\n$body\n");
        chmod($this->fakeBin . '/mysqldump', 0755);
        putenv('PATH=' . $this->fakeBin . ':' . $this->oldPath);
    }

    public function test_dump_is_streamed_to_gzip_without_loading_into_memory(): void
    {
        // ~60 MB dump; versi lama menampung semua baris di array + implode + gzencode (>3x ukuran) -> kehabisan memori.
        $this->fakeMysqldump('echo "CREATE TABLE t (id int);"; yes "INSERT INTO t VALUES (1,\'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa\');" | head -n 800000');
        // Ukur hanya panggilan ini: puncak proses dari tes sebelumnya tidak boleh ikut terhitung.
        gc_collect_cycles();
        memory_reset_peak_usage();
        $before = memory_get_usage(false);

        $code = Artisan::call('app:backup-database', ['--filename' => 'k121-stream.sql']);

        $this->assertSame(0, $code);
        $gz = storage_path('app/backups/k121-stream.sql.gz');
        $this->assertFileExists($gz);
        $this->assertTrue(\App\Console\Commands\BackupDatabaseCommand::isValidBackup($gz));
        // Batas 128 MB: varian runner GitHub (pernah 65 MB utk dump 60 MB); bug lama memakai >180 MB.
        $this->assertLessThan(128 * 1048576, memory_get_peak_usage(false) - $before);
        $h = gzopen($gz, 'rb'); $size = 0;
        while (!gzeof($h)) { $size += strlen(gzread($h, 1048576)); }
        gzclose($h);
        $this->assertGreaterThan(50 * 1048576, $size);
    }

    public function test_failed_mysqldump_leaves_no_file_and_reports_stderr(): void
    {
        $this->fakeMysqldump('echo "Access denied for user" >&2; exit 2');

        $code = Artisan::call('app:backup-database', ['--filename' => 'k121-gagal.sql']);

        $this->assertSame(1, $code);
        $this->assertStringContainsString('Access denied', Artisan::output());
        $this->assertFileDoesNotExist(storage_path('app/backups/k121-gagal.sql.gz'));
    }

    public function test_full_backup_zip_contains_database_and_media(): void
    {
        $this->fakeMysqldump('echo "CREATE TABLE t (id int);"');
        @mkdir(storage_path('app/public'), 0755, true);
        file_put_contents(storage_path('app/public/k121-media.txt'), 'foto');

        $res = $this->actingAs($this->admin())->postJson('/api/backups/create-full')->assertOk()->assertJsonPath('success', true);

        $zip = new ZipArchive();
        $this->assertTrue($zip->open(storage_path('app/backups/' . $res->json('filename'))));
        $names = [];
        for ($i = 0; $i < $zip->numFiles; $i++) { $names[] = $zip->getNameIndex($i); }
        $zip->close();
        $this->assertNotEmpty(preg_grep('#^database/bengkelpro_.*\.sql\.gz$#', $names));
        $this->assertContains('media/k121-media.txt', $names);
    }

    public function test_full_backup_failure_returns_json_message_not_bare_500(): void
    {
        $this->fakeMysqldump('echo "Unknown database bengkel" >&2; exit 2');

        $this->actingAs($this->admin())->postJson('/api/backups/create-full')
            ->assertStatus(500)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', fn ($m) => str_contains($m, 'Dump database gagal') && str_contains($m, 'Unknown database'));
    }

    public function test_throwable_error_in_backup_is_caught_and_explained(): void
    {
        Artisan::command('app:backup-database {--filename=}', function () {
            throw new \TypeError('memori habis');
        });
        $admin = $this->admin();

        foreach (['/api/backups/create-full', '/api/backups/create'] as $url) {
            $this->actingAs($admin)->postJson($url)
                ->assertStatus(500)
                ->assertJsonPath('success', false)
                ->assertJsonPath('message', fn ($m) => str_contains($m, 'gagal') && str_contains($m, 'memori habis'));
        }
    }
}
