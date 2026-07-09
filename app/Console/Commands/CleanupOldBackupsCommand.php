<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

class CleanupOldBackupsCommand extends Command
{
    protected $signature = 'app:cleanup-backups
                            {--days=7 : Delete backups older than N days}';

    protected $description = 'Delete old database backups beyond the retention period (default: 7 days)';

    public function handle(): int
    {
        $retentionDays = (int) $this->option('days');
        $backupDir = storage_path('app/backups');

        if (!is_dir($backupDir)) {
            $this->info('No backup directory found. Nothing to clean.');
            return Command::SUCCESS;
        }

        $cutoff = Carbon::now()->subDays($retentionDays);
        $deleted = 0;
        $kept = 0;

        $files = glob($backupDir . '/bengkelpro_*.sql.gz');

        foreach ($files as $file) {
            $fileTime = Carbon::createFromTimestamp(filemtime($file));

            if ($fileTime->lt($cutoff)) {
                unlink($file);
                $deleted++;
                $this->line("  🗑️  Deleted: " . basename($file));
            } else {
                $kept++;
            }
        }

        $this->info("Cleanup selesai: {$deleted} dihapus, {$kept} dipertahankan (retensi {$retentionDays} hari).");

        return Command::SUCCESS;
    }
}
