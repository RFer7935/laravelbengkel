<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use App\Services\DatabaseRestoreService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;
use ZipArchive;

/** K121b: restore (daftar backup, zip penuh) dialirkan ke mysql, tidak memuat dump ke memori. */
class K121bRestoreStreamTest extends TestCase
{
    use RefreshDatabase;

    private const HEAD = "CREATE TABLE `migrations` (`id` int);\nCREATE TABLE `users` (`id` int);\n";

    private string $oldPath;
    private string $fakeBin;
    private string $out;

    protected function setUp(): void
    {
        parent::setUp();
        $this->oldPath = (string) getenv('PATH');
        $this->fakeBin = sys_get_temp_dir() . '/k121bbin_' . uniqid();
        $this->out = $this->fakeBin . '/received.txt';
        mkdir($this->fakeBin);
        @mkdir(storage_path('app/backups'), 0755, true);
        $this->seed(RoleSeeder::class);
    }

    protected function tearDown(): void
    {
        putenv('PATH=' . $this->oldPath);
        array_map('unlink', glob($this->fakeBin . '/*') ?: []);
        @rmdir($this->fakeBin);
        foreach (glob(storage_path('app/backups/k121b*')) ?: [] as $f) { @unlink($f); }
        @unlink(storage_path('app/public/k121b-media.txt'));
        parent::tearDown();
    }

    private function admin(): User
    {
        return User::factory()->create(['role_id' => Role::where('name', 'super_admin')->first()->id]);
    }

    /** mysql palsu: menghitung byte stdin ke $this->out, lalu keluar dengan kode $exit. */
    private function fakeMysql(int $exit = 0, string $stderr = ''): void
    {
        $err = $stderr ? "echo " . escapeshellarg($stderr) . " >&2\n" : '';
        file_put_contents($this->fakeBin . '/mysql', "#!/bin/sh\nwc -c > '{$this->out}'\n{$err}exit {$exit}\n");
        chmod($this->fakeBin . '/mysql', 0755);
        putenv('PATH=' . $this->fakeBin . ':' . $this->oldPath);
    }

    /** Layanan asli, hanya backup pengaman yang dipalsukan. */
    private function fakeService(): void
    {
        $m = Mockery::mock(DatabaseRestoreService::class)->makePartial();
        $m->shouldReceive('preBackup')->andReturn('bengkelpro_sebelum-pulihkan-x.sql.gz');
        $this->instance(DatabaseRestoreService::class, $m);
    }

    /** Tulis .sql.gz per potongan 1 MB (tidak menaikkan memori tes). Mengembalikan ukuran SQL tak terkompresi. */
    private function bigGz(string $path, int $mb): int
    {
        $h = gzopen($path, 'wb1');
        $size = gzwrite($h, self::HEAD);
        for ($i = 0; $i < $mb; $i++) {
            $size += gzwrite($h, "INSERT INTO t VALUES ('" . bin2hex(random_bytes(524288)) . "');\n");
        }
        gzclose($h);

        return $size;
    }

    private function received(): int
    {
        return (int) trim((string) file_get_contents($this->out));
    }

    public function test_big_gz_restore_is_streamed_within_memory_bound(): void
    {
        $this->fakeMysql();
        $this->fakeService();
        $size = $this->bigGz(storage_path('app/backups/k121b-besar.sql.gz'), 40); // ~80 MB SQL, ~40 MB gz
        // Ukur hanya panggilan ini: puncak proses dari tes sebelumnya tidak boleh ikut terhitung.
        gc_collect_cycles();
        memory_reset_peak_usage();
        $before = memory_get_usage(false);

        $this->actingAs($this->admin())->postJson('/api/backups/restore/k121b-besar.sql.gz')
            ->assertOk()->assertJsonPath('success', true);

        $this->assertSame($size, $this->received());
        // Batas 128 MB: varian runner GitHub (pernah 65 MB utk dump 60 MB); bug lama memakai >180 MB.
        $this->assertLessThan(128 * 1048576, memory_get_peak_usage(false) - $before);
        $this->assertEmpty(glob(storage_path('app/backups/_restore_upload_*')));
    }

    public function test_full_backup_zip_restores_database_and_media_and_cleans_temp(): void
    {
        $this->fakeMysql();
        $this->fakeService();
        $gz = storage_path('app/backups/k121b-isi.sql.gz');
        $size = $this->bigGz($gz, 2);
        $zip = new ZipArchive();
        $zip->open(storage_path('app/backups/k121b-full.zip'), ZipArchive::CREATE);
        $zip->addFile($gz, 'database/bengkelpro_x.sql.gz');
        $zip->addFromString('media/k121b-media.txt', 'foto');
        $zip->close();

        $this->actingAs($this->admin())->postJson('/api/backups/restore/k121b-full.zip')
            ->assertOk()->assertJsonPath('success', true);

        $this->assertSame($size, $this->received());
        $this->assertSame('foto', file_get_contents(storage_path('app/public/k121b-media.txt')));
        $this->assertEmpty(glob(storage_path('app/backups/_restore_upload_*')));
        $this->assertEmpty(glob(storage_path('app/backups/_full_restore_tmp_*')));
    }

    public function test_corrupted_files_return_clear_json_and_never_reach_mysql(): void
    {
        $this->fakeMysql();
        $m = Mockery::mock(DatabaseRestoreService::class)->makePartial();
        $m->shouldNotReceive('preBackup');
        $this->instance(DatabaseRestoreService::class, $m);
        file_put_contents(storage_path('app/backups/k121b-rusak.sql.gz'), 'ini bukan gzip');
        file_put_contents(storage_path('app/backups/k121b-rusak.zip'), random_bytes(200));
        file_put_contents(storage_path('app/backups/k121b-potong.sql.gz'), "\x1f\x8b\x08\x00garbage-garbage-garbage");
        $admin = $this->admin();

        foreach (['k121b-rusak.sql.gz', 'k121b-rusak.zip', 'k121b-potong.sql.gz'] as $f) {
            $this->actingAs($admin)->postJson('/api/backups/restore/' . $f)
                ->assertStatus(422)
                ->assertJsonPath('success', false)
                ->assertJsonPath('message', fn ($msg) => is_string($msg) && strlen($msg) > 10);
        }
        $this->assertFileDoesNotExist($this->out);
    }

    public function test_mysql_failure_returns_real_reason_and_removes_temp(): void
    {
        $this->fakeMysql(1, 'ERROR 1064 syntax error dekat baris 7');
        $this->fakeService();
        $gz = storage_path('app/backups/k121b-isi.sql.gz');
        $this->bigGz($gz, 1);
        $zip = new ZipArchive();
        $zip->open(storage_path('app/backups/k121b-full.zip'), ZipArchive::CREATE);
        $zip->addFile($gz, 'database/bengkelpro_x.sql.gz');
        $zip->close();

        $this->actingAs($this->admin())->postJson('/api/backups/restore/k121b-full.zip')
            ->assertStatus(500)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', fn ($m) => str_contains($m, 'ERROR 1064'));
        $this->assertEmpty(glob(storage_path('app/backups/_restore_upload_*')));
    }
}
