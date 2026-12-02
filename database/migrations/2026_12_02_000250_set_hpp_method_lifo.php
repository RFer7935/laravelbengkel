<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** K95b: stok dipotong LIFO, jadi sistem HPP produk lama dan baru = lifo. */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('products', 'hpp_method')) {
            return;
        }
        Schema::table('products', function (Blueprint $table) {
            $table->string('hpp_method', 20)->default('lifo')->change();
        });
        DB::table('products')->where('hpp_method', '!=', 'lifo')->update(['hpp_method' => 'lifo']);
    }

    public function down(): void
    {
        if (Schema::hasColumn('products', 'hpp_method')) {
            Schema::table('products', function (Blueprint $table) {
                $table->string('hpp_method', 20)->default('fifo')->change();
            });
        }
    }
};
