<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Fase 2 tahap 1 (item 13): skema paralel product_details, belum dipakai
     * oleh alur manapun. products tetap sumber kebenaran untuk stok & base_unit_id.
     */
    public function up(): void
    {
        Schema::create('product_details', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->boolean('is_default')->default(false);

            // Mengikuti harga: disalin dari products, akan jadi sumber kebenaran
            // per-varian di fase berikutnya.
            $table->decimal('price_tier_1', 15, 2)->default(0);
            $table->decimal('price_tier_2', 15, 2)->default(0);
            $table->decimal('price_tier_3', 15, 2)->default(0);
            $table->decimal('price_tier_4', 15, 2)->default(0);
            $table->text('hpp_encrypted')->nullable();

            $table->foreignId('supplier_id')->nullable()->constrained('suppliers')->nullOnDelete();
            $table->string('kemasan')->nullable();

            $table->timestamps();

            $table->index(['product_id', 'is_default']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_details');
    }
};
