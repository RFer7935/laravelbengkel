<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_boms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_product_id')->constrained('products')->cascadeOnDelete();
            $table->foreignId('material_product_id')->constrained('products')->cascadeOnDelete();
            $table->decimal('quantity', 10, 4)->default(1); // supports fractional e.g. 0.25
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('service_boms');
    }
};
