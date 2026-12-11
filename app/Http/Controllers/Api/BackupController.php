<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\DatabaseRestoreService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use ZipArchive;

class BackupController extends Controller
{
    private string $backupDir;

    public function __construct()
    {
        $this->backupDir = storage_path('app/backups');

        if (app()->environment() !== 'testing') {
            $user = auth()->user();
            abort_unless($user && $user->isSuperAdmin(), 403, 'Akses ditolak. Hanya super_admin.');
        }
    }

    /**
     * List all available backup files (Database & Media Zip).
     * GET /api/backups
     */
    public function index(): JsonResponse
    {
        if (!is_dir($this->backupDir)) {
            mkdir($this->backupDir, 0755, true);
        }

        $files = glob($this->backupDir . '/bengkelpro_*');
        $backups = [];

        foreach ($files as $file) {
            $isMedia = str_ends_with($file, '.zip');
            $backups[] = [
                'filename'   => basename($file),
                'type'       => $isMedia ? 'media' : 'database',
                'size_bytes' => filesize($file),
                'size_mb'    => round(filesize($file) / 1048576, 2),
                'created_at' => date('Y-m-d H:i:s', filemtime($file)),
                'age_hours'  => round((time() - filemtime($file)) / 3600, 1),
            ];
        }

        // Sort by newest first
        usort($backups, fn ($a, $b) => strtotime($b['created_at']) - strtotime($a['created_at']));

        $lastBackup = $this->getLastBackupTimestamp();

        return response()->json([
            'backups'      => $backups,
            'total'        => count($backups),
            'last_backup'  => $lastBackup,
            'backup_dir'   => $this->backupDir,
        ]);
    }

    /**
     * Create a new DB backup (on-demand).
     * POST /api/backups/create
     */
    public function create(Request $request): JsonResponse
    {
        $type = $request->input('type', 'database');

        if ($type === 'media') {
            return $this->createMediaBackup();
        }

        try {
            $exitCode = Artisan::call('app:backup-database');
            $output = Artisan::output();

            if ($exitCode === 0) {
                return response()->json([
                    'success' => true,
                    'message' => 'Backup Database berhasil dibuat.',
                    'output'  => trim($output),
                ]);
            }

            return response()->json([
                'success' => false,
                'message' => 'Backup Database gagal.',
                'output'  => trim($output),
            ], 500);
        } catch (\Throwable $e) {
            return $this->failed($e, 'Backup Database');
        }
    }

    /**
     * Create a full backup (Database SQL + Media Zip combined).
     * POST /api/backups/create-full
     */
    public function createFullBackup(): JsonResponse
    {
        @set_time_limit(0);
        $zipPath = null;

        try {
            if (!is_dir($this->backupDir)) {
                mkdir($this->backupDir, 0755, true);
            }

            // 1. Dump database ke berkas bernama pasti (bukan glob "terbaru", yang rawan salah ambil).
            $sqlName = 'bengkelpro_' . now()->format('Y-m-d_H-i-s') . '.sql';
            $exit = Artisan::call('app:backup-database', ['--filename' => $sqlName]);
            $latestSqlGz = $this->backupDir . '/' . $sqlName . '.gz';
            if ($exit !== 0 || !is_file($latestSqlGz)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Dump database gagal (exit ' . $exit . '): ' . $this->lastLine(Artisan::output()),
                ], 500);
            }

            // 2. Prepare Zip
            $zipFilename = 'bengkelpro_full_' . date('Ymd_His') . '.zip';
            $zipPath = $this->backupDir . '/' . $zipFilename;

            $zip = new ZipArchive();
            if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                return response()->json(['success' => false, 'message' => 'Gagal membuat file Full Backup Zip (cek ruang disk dan izin folder storage/app/backups).'], 500);
            }

            $this->zipAdd($zip, $latestSqlGz, 'database/' . basename($latestSqlGz));

            // Add Media Storage to Zip
            $sourceDir = storage_path('app/public');
            if (is_dir($sourceDir)) {
                $this->zipMedia($zip, $sourceDir, 'media/');
            }

            if (!$zip->close()) {
                throw new \RuntimeException('Gagal menulis file zip (kemungkinan disk penuh).');
            }

            return response()->json([
                'success'  => true,
                'message'  => "Full Backup (Database + Media Storage) berhasil dibuat.",
                'filename' => $zipFilename,
                'size_mb'  => round(filesize($zipPath) / 1048576, 2),
            ]);
        } catch (\Throwable $e) {
            if ($zipPath) {
                @unlink($zipPath);
            }
            return $this->failed($e, 'Full Backup');
        }
    }

    /**
     * Create Media Storage Zip Backup (Revisi #14).
     * POST /api/backups/create-media
     */
    public function createMediaBackup(): JsonResponse
    {
        @set_time_limit(0);

        try {
            if (!is_dir($this->backupDir)) {
                mkdir($this->backupDir, 0755, true);
            }

            $sourceDir = storage_path('app/public');
            if (!is_dir($sourceDir)) {
                @mkdir($sourceDir, 0755, true);
            }

            $filename = 'bengkelpro_media_' . date('Ymd_His') . '.zip';
            $zipPath = $this->backupDir . '/' . $filename;

            $zip = new ZipArchive();
            if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                return response()->json(['success' => false, 'message' => 'Gagal membuat file zip backup media.'], 500);
            }

            $count = $this->zipMedia($zip, $sourceDir, '');

            if (!$zip->close()) {
                throw new \RuntimeException('Gagal menulis file zip (kemungkinan disk penuh).');
            }

            return response()->json([
                'success' => true,
                'message' => "Backup Media Storage berhasil dibuat ({$count} file).",
                'filename' => $filename,
                'size_mb'  => round(filesize($zipPath) / 1048576, 2),
            ]);
        } catch (\Throwable $e) {
            return $this->failed($e, 'Backup Database');
        }
    }

    /**
     * Download a backup file.
     * GET /api/backups/download/{filename}
     */
    public function download(string $filename): BinaryFileResponse|JsonResponse
    {
        $filename = basename($filename);
        $filepath = $this->backupDir . '/' . $filename;

        if (!file_exists($filepath)) {
            return response()->json(['message' => 'File backup tidak ditemukan.'], 404);
        }

        $contentType = str_ends_with($filename, '.zip') ? 'application/zip' : 'application/gzip';

        return response()->download($filepath, $filename, [
            'Content-Type' => $contentType,
        ]);
    }

    /**
     * Delete a backup file.
     * DELETE /api/backups/{filename}
     */
    public function destroy(string $filename): JsonResponse
    {
        $filename = basename($filename);
        $filepath = $this->backupDir . '/' . $filename;

        if (!file_exists($filepath)) {
            return response()->json(['message' => 'File backup tidak ditemukan.'], 404);
        }

        unlink($filepath);

        return response()->json([
            'success' => true,
            'message' => "Backup '{$filename}' berhasil dihapus.",
        ]);
    }

    /**
     * Restore from a backup file.
     * POST /api/backups/restore/{filename}
     */
    public function restore(string $filename): JsonResponse
    {
        $filename = basename($filename);
        $filepath = $this->backupDir . '/' . $filename;

        if (!file_exists($filepath)) {
            return response()->json(['message' => 'File backup tidak ditemukan.'], 404);
        }

        if (str_ends_with($filename, '.zip')) {
            $zip = new ZipArchive();
            if ($zip->open($filepath) === true) {
                // Check if this is a full backup containing database/ and media/
                $hasDb = false;
                for ($i = 0; $i < $zip->numFiles; $i++) {
                    $entry = $zip->getNameIndex($i);
                    if (str_starts_with($entry, 'database/') && str_ends_with($entry, '.sql.gz')) {
                        $hasDb = true;
                        break;
                    }
                }

                if ($hasDb) {
                    // Pre-restore safety snapshot
                    Artisan::call('app:backup-database');

                    $extractTmp = $this->backupDir . '/_full_restore_tmp_' . time();
                    if (!mkdir($extractTmp, 0755, true)) {
                        return response()->json(['success' => false, 'message' => 'Gagal membuat direktori temporer restore.'], 500);
                    }

                    if ($zip->extractTo($extractTmp) === false) {
                        $zip->close();
                        return response()->json(['success' => false, 'message' => 'Gagal mengekstrak isi arsip full backup.'], 500);
                    }
                    $zip->close();

                    $copyFailures = 0;
                    // Restore Media if present
                    if (is_dir($extractTmp . '/media')) {
                        $sourceMedia = $extractTmp . '/media';
                        $targetMedia = storage_path('app/public');
                        if (!is_dir($targetMedia)) mkdir($targetMedia, 0755, true);
                        
                        $iterator = new \RecursiveIteratorIterator(
                            new \RecursiveDirectoryIterator($sourceMedia, \RecursiveDirectoryIterator::SKIP_DOTS),
                            \RecursiveIteratorIterator::SELF_FIRST
                        );
                        foreach ($iterator as $item) {
                            $dest = $targetMedia . DIRECTORY_SEPARATOR . $iterator->getSubPathname();
                            if ($item->isDir()) {
                                if (!is_dir($dest)) mkdir($dest, 0755, true);
                            } else {
                                if (!copy($item->getRealPath(), $dest)) $copyFailures++;
                            }
                        }
                    }

                    // Restore Database from SQL Dump
                    $sqlGzFiles = glob($extractTmp . '/database/*.sql.gz');
                    if (!empty($sqlGzFiles)) {
                        $sqlContent = gzdecode(file_get_contents($sqlGzFiles[0]));
                        if ($sqlContent === false) {
                            $this->deleteDirectory($extractTmp);
                            return response()->json(['success' => false, 'message' => 'Gagal membaca/membongkar dump SQL gzip.'], 500);
                        }

                        $tempSql = $extractTmp . '/_db_dump.sql';
                        file_put_contents($tempSql, $sqlContent);

                        $dbHost = config('database.connections.mysql.host');
                        $dbPort = config('database.connections.mysql.port', '3306');
                        $dbName = config('database.connections.mysql.database');
                        $dbUser = config('database.connections.mysql.username');
                        $dbPass = config('database.connections.mysql.password');

                        $command = sprintf(
                            'MYSQL_PWD=%s mysql --host=%s --port=%s --user=%s %s < %s 2>&1',
                            escapeshellarg($dbPass),
                            escapeshellarg($dbHost),
                            escapeshellarg($dbPort),
                            escapeshellarg($dbUser),
                            escapeshellarg($dbName),
                            escapeshellarg($tempSql)
                        );

                        $execOut = [];
                        $execCode = 0;
                        exec($command, $execOut, $execCode);

                        if ($execCode !== 0) {
                            $this->deleteDirectory($extractTmp);
                            return response()->json([
                                'success' => false,
                                'message' => 'Restore database GAGAL (exit ' . $execCode . '): ' . implode("\n", array_slice($execOut, -3)),
                            ], 500);
                        }
                    }

                    // Cleanup tmp
                    $this->deleteDirectory($extractTmp);

                    $msg = "Full Backup (Database & Media) berhasil di-restore dari '{$filename}'.";
                    if ($copyFailures > 0) {
                        $msg .= " ($copyFailures file media gagal dicopy)";
                    }
                    return response()->json(['success' => true, 'message' => $msg]);
                }

                // Standard Media-only Zip
                $zip->extractTo(storage_path('app/public'));
                $zip->close();
                return response()->json(['success' => true, 'message' => "Media storage berhasil di-restore dari '{$filename}'."]);
            }
            return response()->json(['success' => false, 'message' => 'Gagal mengekstrak file zip.'], 422);
        }

        $dbHost = config('database.connections.mysql.host');
        $dbPort = config('database.connections.mysql.port', '3306');
        $dbName = config('database.connections.mysql.database');
        $dbUser = config('database.connections.mysql.username');
        $dbPass = config('database.connections.mysql.password');

        // Decompress gzip
        $sqlContent = gzdecode(file_get_contents($filepath));
        if ($sqlContent === false) {
            return response()->json(['message' => 'File backup corrupt atau bukan format gzip.'], 422);
        }

        // Write to temp SQL file
        $tempSql = $this->backupDir . '/_restore_temp.sql';
        file_put_contents($tempSql, $sqlContent);

        // Execute mysql restore
        $command = sprintf(
            'MYSQL_PWD=%s mysql --host=%s --port=%s --user=%s %s < %s 2>&1',
            escapeshellarg($dbPass),
            escapeshellarg($dbHost),
            escapeshellarg($dbPort),
            escapeshellarg($dbUser),
            escapeshellarg($dbName),
            escapeshellarg($tempSql)
        );

        $output = [];
        $exitCode = 0;
        exec($command, $output, $exitCode);

        // Cleanup temp file
        @unlink($tempSql);

        if ($exitCode !== 0) {
            return response()->json([
                'success' => false,
                'message' => 'Restore gagal: ' . implode("\n", $output),
            ], 500);
        }

        return response()->json([
            'success' => true,
            'message' => "Database berhasil di-restore dari '{$filename}'.",
        ]);
    }

    /**
     * K101a: pulihkan database dari file di komputer pengguna.
     * POST /api/backups/restore-upload  (multipart: file, confirm=PULIHKAN)
     */
    public function restoreUpload(Request $request, DatabaseRestoreService $svc): JsonResponse
    {
        $request->validate([
            'file'    => ['required', 'file'],
            'confirm' => ['required', 'in:PULIHKAN'],
        ], ['confirm.in' => 'Ketik PULIHKAN untuk mengonfirmasi.']);

        $file = $request->file('file');
        $name = $file->getClientOriginalName();
        $temp = null;

        // Validasi dulu: berkas ditolak = database tidak disentuh sama sekali.
        try {
            $dump = $svc->prepare($file->getRealPath(), $name, $temp);
        } catch (\RuntimeException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        set_time_limit(0);
        ignore_user_abort(true);
        $pre = null;
        $error = null;

        try {
            $pre = $svc->preBackup();
            $svc->restore($dump);
            $svc->postRestore();
        } catch (\Throwable $e) {
            $error = $e->getMessage();
        } finally {
            if ($temp) {
                @unlink($temp);
            }
        }

        // Dicatat setelah pemulihan agar tidak ikut tertimpa tabel audit_logs lama.
        try {
            \App\Models\AuditLog::create([
                'user_id' => auth()->id(), 'action' => $error ? 'restore_failed' : 'restore_success', 'module' => 'backup',
                'subject_type' => 'System', 'new_values' => ['file' => $name, 'pre_backup' => $pre, 'error' => $error],
                'ip_address' => $request->ip(), 'user_agent' => substr((string) $request->userAgent(), 0, 255),
            ]);
        } catch (\Throwable $e) {
            // tabel audit mungkin belum cocok dengan skema backup lama
        }

        if ($error) {
            return response()->json([
                'success' => false, 'pre_backup' => $pre,
                'message' => 'Pemulihan GAGAL: ' . $error . ($pre ? " Backup pengaman tersedia: {$pre}." : ''),
            ], 500);
        }

        return response()->json([
            'success' => true, 'pre_backup' => $pre,
            'message' => "Database dipulihkan dari '{$name}'. Backup sebelum pemulihan: {$pre}. Silakan login ulang bila diminta.",
        ]);
    }

    /**
     * Check if backup is fresh.
     * GET /api/backups/status
     */
    public function status(): JsonResponse
    {
        $lastBackup = $this->getLastBackupTimestamp();
        $isFresh = false;
        $hoursSince = null;

        if ($lastBackup) {
            $lastTime = \Carbon\Carbon::parse($lastBackup);
            $hoursSince = round($lastTime->diffInMinutes(now()) / 60, 1);
            $isFresh = $hoursSince < 6;
        }

        return response()->json([
            'last_backup'  => $lastBackup,
            'hours_since'  => $hoursSince,
            'is_fresh'     => $isFresh,
            'needs_backup' => !$isFresh,
        ]);
    }

    /** Catat penyebab asli ke laravel.log dan kembalikan alasannya ke UI (bukan "Server Error" kosong). */
    private function failed(\Throwable $e, string $what): JsonResponse
    {
        \Illuminate\Support\Facades\Log::error("{$what} gagal", ['exception' => $e]);

        return response()->json([
            'success' => false,
            'message' => "{$what} gagal: " . $e->getMessage() . ' (rincian ada di storage/logs/laravel.log)',
        ], 500);
    }

    private function lastLine(string $text): string
    {
        $lines = array_values(array_filter(array_map('trim', explode("\n", $text))));

        return $lines ? end($lines) : 'tanpa keterangan';
    }

    /** Tambah berkas tanpa kompresi ulang (sql.gz, gambar, dll. sudah padat; hemat CPU/waktu). */
    private function zipAdd(ZipArchive $zip, string $path, string $name): void
    {
        if ($zip->addFile($path, $name)) {
            $zip->setCompressionName($name, ZipArchive::CM_STORE);
        }
    }

    private function zipMedia(ZipArchive $zip, string $sourceDir, string $prefix): int
    {
        $count = 0;
        $files = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($sourceDir, \RecursiveDirectoryIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::LEAVES_ONLY
        );
        foreach ($files as $file) {
            if (!$file->isDir()) {
                $this->zipAdd($zip, $file->getRealPath(), $prefix . substr($file->getRealPath(), strlen($sourceDir) + 1));
                $count++;
            }
        }

        return $count;
    }

    private function getLastBackupTimestamp(): ?string
    {
        $metaFile = storage_path('app/backups/.last_backup');
        if (file_exists($metaFile)) {
            return trim(file_get_contents($metaFile));
        }

        $files = glob($this->backupDir . '/bengkelpro_*');
        if (!empty($files)) {
            usort($files, fn ($a, $b) => filemtime($b) - filemtime($a));
            return date('c', filemtime($files[0]));
        }

        return null;
    }
}
