<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('brands') && ! Schema::hasColumn('brands', 'image_path')) {
            Schema::table('brands', function (Blueprint $table) {
                $table->string('image_path', 500)->nullable()->after('name');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('brands') && Schema::hasColumn('brands', 'image_path')) {
            Schema::table('brands', function (Blueprint $table) {
                $table->dropColumn('image_path');
            });
        }
    }
};
