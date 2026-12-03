<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** K97c: saklar PKP per entitas. Default true = perilaku lama (semua entitas memungut PPN). */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('entities') || Schema::hasColumn('entities', 'is_pkp')) {
            return;
        }
        Schema::table('entities', function (Blueprint $table) {
            $table->boolean('is_pkp')->default(true);
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('entities', 'is_pkp')) {
            Schema::table('entities', fn (Blueprint $table) => $table->dropColumn('is_pkp'));
        }
    }
};
