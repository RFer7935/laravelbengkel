<?php

namespace App\Services;

use Illuminate\Support\Facades\Artisan;
use RuntimeException;
use Symfony\Component\Process\Process;
use ZipArchive;

/**
 * K101a: pulihkan database dari file unggahan (.sql / .sql.gz / zip Full Backup).
 * Semua dibaca bertahap (stream), tidak pernah memuat seluruh dump ke memori PHP.
 */
class DatabaseRestoreService
{
    public const EXTENSIONS = ['.sql.gz', '.sql', '.zip'];

    /**
     * Validasi unggahan lalu kembalikan jalur dump yang siap dipulihkan (.sql atau .sql.gz).
     * Untuk .zip, dump di dalamnya diekstrak ke berkas sementara ($temp = berkas yang harus dihapus pemanggil).
     *
     * @throws RuntimeException pesan Indonesia yang aman ditampilkan
     */
    public function prepare(string $path, string $originalName, ?string &$temp = null): string
    {
        $name = strtolower($originalName);
        $head = (string) @file_get_contents($path, false, null, 0, 4);

        if (str_ends_with($name, '.zip')) {
            if (!str_starts_with($head, 'PK')) {
                throw new RuntimeException('Berkas bukan zip yang sah.');
            }
            $path = $temp = $this->extractDumpFromZip($path);
            $head = (string) @file_get_contents($path, false, null, 0, 2);
            $name = '.sql.gz';
        }

        if (str_ends_with($name, '.gz')) {
            if (!str_starts_with($head, "\x1f\x8b")) {
                throw new RuntimeException('Berkas bukan gzip yang sah.');
            }
        } elseif (str_ends_with($name, '.sql')) {
            if (str_contains($head, "\0") || str_starts_with($head, "\x1f\x8b") || str_starts_with($head, 'PK')) {
                throw new RuntimeException('Berkas .sql ini bukan teks SQL.');
            }
        } else {
            throw new RuntimeException('Format tidak didukung. Gunakan .sql, .sql.gz, atau zip Full Backup.');
        }

        $this->assertLooksLikeThisApp($path);

        return $path;
    }

    /** Dump harus memuat tabel `migrations` dan `users`, dan tidak boleh mengganti database lain. */
    private function assertLooksLikeThisApp(string $path): void
    {
        $h = @fopen('compress.zlib://' . $path, 'rb'); // juga membaca berkas teks biasa apa adanya
        if (!$h) {
            throw new RuntimeException('Berkas tidak bisa dibaca.');
        }
        $found = ['migrations' => false, 'users' => false];
        $tail = '';
        while (!feof($h) && ($chunk = fread($h, 1048576)) !== false && $chunk !== '') {
            $buf = $tail . $chunk;
            if (preg_match('/^\s*(CREATE\s+DATABASE|DROP\s+DATABASE|USE\s)/mi', $buf)) {
                fclose($h);
                throw new RuntimeException('Dump ditolak: memuat perintah CREATE/DROP DATABASE atau USE.');
            }
            foreach ($found as $t => $ok) {
                if (!$ok && preg_match('/CREATE\s+TABLE\s+(IF\s+NOT\s+EXISTS\s+)?`?' . $t . '`?\s*\(/i', $buf)) {
                    $found[$t] = true;
                }
            }
            $tail = substr($buf, -200); // shortcut: pola yang terbelah di batas lebih dari 200 byte tidak terdeteksi
        }
        fclose($h);

        if (in_array(false, $found, true)) {
            throw new RuntimeException('Bukan dump database aplikasi ini (tabel migrations/users tidak ditemukan).');
        }
    }

    private function extractDumpFromZip(string $zipPath): string
    {
        $zip = new ZipArchive();
        if ($zip->open($zipPath) !== true) {
            throw new RuntimeException('Zip tidak bisa dibuka.');
        }
        $entry = null;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $n = $zip->getNameIndex($i);
            if (preg_match('#^(database/)?[^/]+\.sql\.gz$#i', $n)) {
                $entry = $n;
                break;
            }
        }
        if (!$entry) {
            $zip->close();
            throw new RuntimeException('Zip ini tidak berisi dump database (database/*.sql.gz). Zip Backup Media tidak bisa dipakai di sini.');
        }
        $in = $zip->getStream($entry);
        $dir = storage_path('app/backups');
        @mkdir($dir, 0755, true);
        $out = $dir . '/_restore_upload_' . bin2hex(random_bytes(4)) . '.sql.gz';
        $w = fopen($out, 'wb');
        stream_copy_to_stream($in, $w);
        fclose($w);
        fclose($in);
        $zip->close();

        return $out;
    }

    /** Backup pengaman DB saat ini; mengembalikan nama berkas (muncul di daftar backup). */
    public function preBackup(): string
    {
        $stamp = now()->format('Y-m-d_H-i-s');
        $base = 'bengkelpro_sebelum-pulihkan-' . $stamp . '.sql';
        if (Artisan::call('app:backup-database', ['--filename' => $base]) !== 0) {
            throw new RuntimeException('Backup pengaman gagal, pemulihan dibatalkan.');
        }

        return $base . '.gz';
    }

    /** Alirkan dump ke klien mysql. */
    public function restore(string $path): void
    {
        $c = config('database.connections.mysql');
        $p = new Process(
            ['mysql', '--host=' . $c['host'], '--port=' . ($c['port'] ?? '3306'), '--user=' . $c['username'], $c['database']],
            null,
            ['MYSQL_PWD' => (string) $c['password']],
        );
        $p->setTimeout(3600);
        $p->setInput(fopen('compress.zlib://' . $path, 'rb'));
        $p->run();

        if (!$p->isSuccessful()) {
            $err = str_replace((string) $c['password'], '***', trim($p->getErrorOutput()));
            throw new RuntimeException('mysql gagal (exit ' . $p->getExitCode() . '): ' . implode("\n", array_slice(explode("\n", $err), -3)));
        }
    }

    /** Naikkan skema backup lama ke skema terkini lalu bersihkan cache. */
    public function postRestore(): void
    {
        if (Artisan::call('migrate', ['--force' => true]) !== 0) {
            throw new RuntimeException('Data terpulihkan tetapi migrate gagal: ' . trim(Artisan::output()));
        }
        Artisan::call('optimize:clear');
    }
}
