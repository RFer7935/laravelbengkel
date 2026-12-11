<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Process\Process;

class BackupDatabaseCommand extends Command
{
    protected $signature = 'app:backup-database
                            {--compress : Compress the backup with gzip (default: true)}
                            {--filename= : Custom filename for the backup}';

    protected $description = 'Backup MySQL database to a compressed SQL file in storage/app/backups/';

    public function handle(): int
    {
        $this->info('Starting database backup...');

        // Ensure backup directory exists
        $backupDir = storage_path('app/backups');
        if (!is_dir($backupDir)) {
            mkdir($backupDir, 0755, true);
        }

        $filename = $this->option('filename')
            ?: 'bengkelpro_' . now()->format('Y-m-d_H-i-s') . '.sql';

        $dbHost = config('database.connections.mysql.host');
        $dbPort = config('database.connections.mysql.port', '3306');
        $dbName = config('database.connections.mysql.database');
        $dbUser = config('database.connections.mysql.username');
        $dbPass = config('database.connections.mysql.password');

        $gzPath = $backupDir . '/' . $filename . '.gz';

        // Dump dialirkan langsung ke gzip (tanpa memuat seluruh dump ke memori: DB besar dulu kehabisan memori).
        $this->info("Dumping database '{$dbName}'...");
        @set_time_limit(0);

        $gz = @gzopen($gzPath, 'wb6');
        if (!$gz) {
            $this->error("Tidak bisa menulis {$gzPath}");
            Log::error('Database backup: gagal membuka berkas tujuan', ['file' => $gzPath]);
            return Command::FAILURE;
        }

        $process = new Process(
            ['mysqldump', '--host=' . $dbHost, '--port=' . $dbPort, '--user=' . $dbUser, '--single-transaction', '--quick',
                '--routines', '--triggers', '--no-tablespaces', $dbName],
            null,
            ['MYSQL_PWD' => (string) $dbPass], // password tidak terekspos di process list
            null,
            null // tanpa batas waktu
        );
        $errors = '';
        try {
            $exitCode = $process->run(function (string $type, string $buffer) use ($gz, &$errors) {
                if ($type === Process::OUT) {
                    gzwrite($gz, $buffer);
                } elseif (strlen($errors) < 4000) {
                    $errors .= $buffer;
                }
            });
        } catch (\Throwable $e) {
            $exitCode = -1;
            $errors = $e->getMessage();
        }
        gzclose($gz);

        if ($exitCode !== 0) {
            @unlink($gzPath);
            $errorMsg = trim($errors);
            $this->error("mysqldump failed (exit code {$exitCode}): {$errorMsg}");
            Log::error("Database backup failed", ['error' => $errorMsg, 'exit_code' => $exitCode]);

            // Log ke audit_logs jika tabel ada
            $this->logAudit('backup_failed', $errorMsg);

            return Command::FAILURE;
        }

        // D4: file harus gzip sah berisi dump; kalau tidak, hapus dan gagal (jangan tinggalkan berkas 1 byte).
        if (!self::isValidBackup($gzPath)) {
            @unlink($gzPath);
            $this->error('Backup tidak valid (bukan gzip berisi CREATE TABLE), dihapus.');
            Log::error('Database backup invalid', ['file' => $gzPath]);
            $this->logAudit('backup_failed', 'File backup tidak valid');
            return Command::FAILURE;
        }

        $sizeBytes = filesize($gzPath);
        $sizeMb = round($sizeBytes / 1048576, 2);

        $this->info("✅ Backup berhasil: {$filename}.gz ({$sizeMb} MB)");
        $this->info("📁 Lokasi: {$gzPath}");

        // Log ke audit_logs
        $this->logAudit('backup_success', "Backup created: {$filename}.gz ({$sizeMb} MB)");

        // Store last backup timestamp for catch-up mechanism
        $this->storeLastBackupTimestamp();

        // Run cleanup of old backups (> 7 days)
        $this->call('app:cleanup-backups');

        return Command::SUCCESS;
    }

    /** gzip sah yang isinya memuat "CREATE TABLE" (dibaca bertahap, tidak memuat seluruh file). */
    public static function isValidBackup(string $gzPath): bool
    {
        if (!is_file($gzPath) || filesize($gzPath) < 20 || !($h = @gzopen($gzPath, 'rb'))) {
            return false;
        }
        $found = false;
        $tail = '';
        while (!gzeof($h) && ($chunk = gzread($h, 262144)) !== false && $chunk !== '') {
            if (str_contains($tail . $chunk, 'CREATE TABLE')) { $found = true; break; }
            $tail = substr($chunk, -12);
        }
        gzclose($h);
        return $found;
    }

    private function logAudit(string $action, string $details): void
    {
        try {
            DB::table('audit_logs')->insert([
                'user_id'      => null,
                'action'       => $action,
                'module'       => 'backup',
                'subject_type' => 'System',
                'subject_id'   => null,
                'old_values'   => null,
                'new_values'   => json_encode(['details' => $details]),
                'ip_address'   => '127.0.0.1',
                'user_agent'   => 'Artisan CLI',
                'created_at'   => now(),
                'updated_at'   => now(),
            ]);
        } catch (\Exception $e) {
            // Silently fail if audit_logs table doesn't exist
        }
    }

    private function storeLastBackupTimestamp(): void
    {
        $metaFile = storage_path('app/backups/.last_backup');
        file_put_contents($metaFile, now()->toIso8601String());
    }
}
