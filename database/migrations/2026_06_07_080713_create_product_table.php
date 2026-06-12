<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('sku')->unique();
            $table->string('name');

            $table->decimal('selling_price', 15, 2)->default(0);

            // HPP disimpan terenkripsi (tidak langsung readable)
            $table->text('hpp_encrypted')->nullable();

            $table->integer('stock')->default(0);
            $table->integer('min_stock')->default(0);

            // fitur notifikasi selektif
            $table->boolean('low_stock_alert_enabled')->default(true);

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};