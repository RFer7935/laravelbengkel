<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('physical_stock_logs')) {
            Schema::create('physical_stock_logs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
                $table->foreignId('entity_id')->nullable()->constrained('entities')->nullOnDelete();
                $table->foreignId('rack_id')->nullable()->constrained('rack_locations')->nullOnDelete();
                $table->string('reference_type')->nullable();
                $table->unsignedBigInteger('reference_id')->nullable();
                $table->string('event_type'); // receiving, sale, opname_surplus, opname_shortage, rack_transfer, bundle_assembly, void_sale
                $table->decimal('qty_before', 12, 2)->default(0);
                $table->decimal('qty_change', 12, 2)->default(0);
                $table->decimal('qty_after', 12, 2)->default(0);
                $table->text('notes')->nullable();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index(['product_id', 'created_at']);
                $table->index(['entity_id', 'created_at']);
                $table->index('event_type');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('physical_stock_logs');
    }
};
