<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('products', 'image_path')) {
            Schema::table('products', function (Blueprint $table) {
                $table->string('image_path', 500)->nullable()->after('notes');
            });
        }

        if (!Schema::hasColumn('rack_locations', 'image_path')) {
            Schema::table('rack_locations', function (Blueprint $table) {
                $table->string('image_path', 500)->nullable()->after('description');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('products', 'image_path')) {
            Schema::table('products', function (Blueprint $table) {
                $table->dropColumn('image_path');
            });
        }

        if (Schema::hasColumn('rack_locations', 'image_path')) {
            Schema::table('rack_locations', function (Blueprint $table) {
                $table->dropColumn('image_path');
            });
        }
    }
};
