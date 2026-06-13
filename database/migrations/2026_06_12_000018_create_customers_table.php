<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('phone')->nullable();
            $table->string('address')->nullable();
            $table->enum('business_type', ['retail', 'bengkel', 'langganan', 'dealer'])->default('retail');
            $table->tinyInteger('price_tier')->default(1)->comment('1-4: Eceran, Grosir, Agen, Dealer');
            $table->timestamps();
            $table->softDeletes();

            // Search indexes
            $table->index('name');
            $table->index('phone');
            $table->index('business_type');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customers');
    }
};
