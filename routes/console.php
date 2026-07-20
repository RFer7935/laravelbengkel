<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// ═══════════ M11: Dynamic Scheduler (settings-driven) ═══════════

// Single ticker every minute — checks DB settings and dispatches backup/cleanup/export when due
Schedule::call(function () {
    app(\App\Services\BackupSchedulerService::class)->tick();
})->everyMinute()
    ->name('backup-scheduler-tick')
    ->withoutOverlapping()
    ->onOneServer()
    ->appendOutputTo(storage_path('logs/scheduler.log'));

