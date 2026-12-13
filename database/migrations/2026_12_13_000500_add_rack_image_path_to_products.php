<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // K134: foto rak yang menempel pada produk (menimpa foto rak bila ada).
    public function up(): void
    {
        if (! Schema::hasColumn('products', 'rack_image_path')) {
            Schema::table('products', fn (Blueprint $t) => $t->string('rack_image_path', 500)->nullable()->after('image_path'));
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('products', 'rack_image_path')) {
            Schema::table('products', fn (Blueprint $t) => $t->dropColumn('rack_image_path'));
        }
    }
};
