<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Riwayat versi aplikasi yang pernah terpasang di PC ini (diisi perintah app:catat-versi).
    public function up(): void
    {
        if (Schema::hasTable('app_versions')) {
            return;
        }
        Schema::create('app_versions', function (Blueprint $table) {
            $table->id();
            $table->string('version', 64);
            $table->timestamp('installed_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('app_versions');
    }
};
