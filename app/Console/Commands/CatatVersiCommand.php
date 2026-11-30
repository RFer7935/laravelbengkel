<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class CatatVersiCommand extends Command
{
    protected $signature = 'app:catat-versi';

    protected $description = 'Catat versi aplikasi terpasang ke riwayat update bila berbeda dari catatan terakhir (dilewati untuk versi dev)';

    public function handle(): int
    {
        $versi = (string) config('app.version');
        if ($versi === '' || $versi === 'dev') {
            return Command::SUCCESS;
        }

        $terakhir = DB::table('app_versions')->orderByDesc('id')->value('version');
        if ($terakhir !== $versi) {
            DB::table('app_versions')->insert(['version' => $versi, 'installed_at' => now()]);
            $this->info("Versi $versi dicatat.");
        }

        return Command::SUCCESS;
    }
}
