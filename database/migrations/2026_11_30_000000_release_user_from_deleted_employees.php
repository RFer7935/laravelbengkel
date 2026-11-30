<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Pegawai yang dihapus sebelum K68 masih memegang user_id (indeks unik ikut menghitungnya).
    public function up(): void
    {
        if (!Schema::hasTable('employees') || !Schema::hasColumn('employees', 'deleted_at')) {
            return;
        }
        DB::table('employees')->whereNotNull('deleted_at')->whereNotNull('user_id')->update(['user_id' => null]);
    }

    public function down(): void
    {
    }
};
