<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // K137: tautan per produk (katalog supplier, video, dll) yang tampil di sebelah Kartu Stok.
    public function up(): void
    {
        if (! Schema::hasColumn('products', 'link_url')) {
            Schema::table('products', fn (Blueprint $t) => $t->string('link_url', 1000)->nullable()->after('rack_image_path'));
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('products', 'link_url')) {
            Schema::table('products', fn (Blueprint $t) => $t->dropColumn('link_url'));
        }
    }
};
