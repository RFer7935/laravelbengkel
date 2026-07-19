<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class BackupController extends Controller
{
    private string $backupDir;

    public function __construct()
    {
        $this->backupDir = storage_path('app/backups');
    }

    /**
     * List all available backup files.
     * GET /api/backups
     */
    public function index(): JsonResponse
    {
        if (!is_dir($this->backupDir)) {
            return response()->json(['backups' => [], 'total' => 0]);
        }

        $files = glob($this->backupDir . '/bengkelpro_*.sql.gz');
        $backups = [];

        foreach ($files as $file) {
            $backups[] = [
                'filename'   => basename($file),
                'size_bytes' => filesize($file),
                'size_mb'    => round(filesize($file) / 1048576, 2),
                'created_at' => date('Y-m-d H:i:s', filemtime($file)),
                'age_hours'  => round((time() - filemtime($file)) / 3600, 1),
            ];
        }

        // Sort by newest first
        usort($backups, fn ($a, $b) => strtotime($b['created_at']) - strtotime($a['created_at']));

        // Last backup info for catch-up
        $lastBackup = $this->getLastBackupTimestamp();

        return response()->json([
            'backups'      => $backups,
            'total'        => count($backups),
            'last_backup'  => $lastBackup,
            'backup_dir'   => $this->backupDir,
        ]);
    }

    /**
     * Create a new backup (on-demand).
     * POST /api/backups/create
     */
    public function create(): JsonResponse
    {
        try {
            $exitCode = Artisan::call('app:backup-database');
            $output = Artisan::output();

            if ($exitCode === 0) {
                return response()->json([
                    'success' => true,
                    'message' => 'Backup berhasil dibuat.',
                    'output'  => trim($output),
                ]);
            }

            return response()->json([
                'success' => false,
                'message' => 'Backup gagal.',
                'output'  => trim($output),
            ], 500);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Download a backup file.
     * GET /api/backups/{filename}/download
     */
    public function download(string $filename): BinaryFileResponse|JsonResponse
    {
        // Sanitize filename to prevent directory traversal
        $filename = basename($filename);
        $filepath = $this->backupDir . '/' . $filename;

        if (!file_exists($filepath)) {
            return response()->json(['message' => 'File backup tidak ditemukan.'], 404);
        }

        return response()->download($filepath, $filename, [
            'Content-Type' => 'application/gzip',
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
     * POST /api/backups/{filename}/restore
     */
    public function restore(string $filename): JsonResponse
    {
        $filename = basename($filename);
        $filepath = $this->backupDir . '/' . $filename;

        if (!file_exists($filepath)) {
            return response()->json(['message' => 'File backup tidak ditemukan.'], 404);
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
            'mysql --host=%s --port=%s --user=%s --password=%s %s < %s 2>&1',
            escapeshellarg($dbHost),
            escapeshellarg($dbPort),
            escapeshellarg($dbUser),
            escapeshellarg($dbPass),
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
     * Check if backup is fresh (for catch-up mechanism).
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

    private function getLastBackupTimestamp(): ?string
    {
        $metaFile = storage_path('app/backups/.last_backup');
        if (file_exists($metaFile)) {
            return trim(file_get_contents($metaFile));
        }

        // Fallback: check most recent backup file
        $files = glob($this->backupDir . '/bengkelpro_*.sql.gz');
        if (!empty($files)) {
            usort($files, fn ($a, $b) => filemtime($b) - filemtime($a));
            return date('c', filemtime($files[0]));
        }

        return null;
    }
}
