<?php

namespace App\Services;

use App\Models\Setting;
use Carbon\Carbon;
use Illuminate\Support\Facades\Artisan;

class BackupSchedulerService
{
    private array $defaults = [
        'backup_enabled'        => 'true',
        'backup_interval_hours' => '6',
        'backup_daily_time'     => '03:00',
        'backup_retention_days' => '7',
        'export_enabled'        => 'true',
        'export_time'           => '23:59',
    ];

    public function tick(): void
    {
        $this->tickBackup();
        $this->tickCleanup();
        $this->tickExport();
    }

    private function tickBackup(): void
    {
        $enabled = Setting::get('backup_enabled', $this->defaults['backup_enabled']) === 'true';
        if (!$enabled) {
            return;
        }

        $now = Carbon::now('Asia/Jakarta');
        $intervalHours = (int) Setting::get('backup_interval_hours', $this->defaults['backup_interval_hours']);
        $dailyTime = Setting::get('backup_daily_time', $this->defaults['backup_daily_time']);

        $lastBackup = Setting::get('last_backup_at');
        $shouldRun = false;

        if (!$lastBackup) {
            $shouldRun = true;
        } else {
            $lastTime = Carbon::parse($lastBackup, 'Asia/Jakarta');

            // Check interval
            if ($now->diffInHours($lastTime) >= $intervalHours) {
                $shouldRun = true;
            }

            // Check daily schedule
            list($hour, $minute) = explode(':', $dailyTime);
            $dailyThreshold = $now->copy()->setTime((int) $hour, (int) $minute, 0);

            if ($now->gte($dailyThreshold) && $lastTime->lt($dailyThreshold)) {
                $shouldRun = true;
            }
        }

        if ($shouldRun) {
            Artisan::call('app:backup-database');
            Setting::set('last_backup_at', $now->toIso8601String());
        }
    }

    private function tickCleanup(): void
    {
        $enabled = Setting::get('cleanup_enabled', 'true') === 'true';
        if (!$enabled) {
            return;
        }

        $now = Carbon::now('Asia/Jakarta');
        $lastCleanup = Setting::get('last_cleanup_at');

        if ($lastCleanup) {
            $lastTime = Carbon::parse($lastCleanup, 'Asia/Jakarta');
            if ($now->diffInHours($lastTime) < 23) {
                return;
            }
        }

        $retentionDays = (int) Setting::get('backup_retention_days', $this->defaults['backup_retention_days']);
        Artisan::call('app:cleanup-backups --days=' . $retentionDays);
        Setting::set('last_cleanup_at', $now->toIso8601String());
    }

    private function tickExport(): void
    {
        $enabled = Setting::get('export_enabled', $this->defaults['export_enabled']) === 'true';
        if (!$enabled) {
            return;
        }

        $now = Carbon::now('Asia/Jakarta');
        $exportTime = Setting::get('export_time', $this->defaults['export_time']);

        list($hour, $minute) = explode(':', $exportTime);
        $threshold = $now->copy()->setTime((int) $hour, (int) $minute, 0);

        // Only trigger if current time is within 1 minute of threshold
        if ($now->gte($threshold) && $now->diffInMinutes($threshold) <= 1) {
            $lastExport = Setting::get('last_export_at');
            if ($lastExport) {
                $lastTime = Carbon::parse($lastExport, 'Asia/Jakarta');
                if ($lastTime->gte($threshold->copy()->subMinutes(30))) {
                    return;
                }
            }

            Artisan::call('app:auto-export');
            Setting::set('last_export_at', $now->toIso8601String());
        }
    }
}
