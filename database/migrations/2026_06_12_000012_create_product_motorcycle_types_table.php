<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_motorcycle_types', function (Blueprint $table) {
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->foreignId('motorcycle_type_id')->constrained('motorcycle_types')->cascadeOnDelete();
            $table->primary(['product_id', 'motorcycle_type_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_motorcycle_types');
    }
};
