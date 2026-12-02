<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * K95b: buku mutasi batch. Satu baris per stok masuk / keluar / kembali, lengkap dengan
 * pemilik batch (entity_id) saat itu, dasar laporan per entitas.
 * Backfill: satu baris in_stock per batch lama dan satu baris sale per sale_item_batches.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('batch_movements')) {
            Schema::create('batch_movements', function (Blueprint $table) {
                $table->id();
                $table->foreignId('stock_batch_id')->constrained('stock_batches')->cascadeOnDelete();
                $table->unsignedBigInteger('product_id');
                $table->unsignedBigInteger('entity_id')->nullable();
                $table->unsignedBigInteger('warehouse_id')->nullable();
                $table->decimal('qty', 15, 4); // bertanda: + masuk, - keluar
                $table->decimal('unit_cost', 15, 6)->default(0);
                $table->string('type', 24);
                $table->string('reference_type')->nullable();
                $table->unsignedBigInteger('reference_id')->nullable();
                $table->unsignedBigInteger('user_id')->nullable();
                $table->timestamp('moved_at')->useCurrent()->index();
                $table->timestamps();

                $table->index(['entity_id', 'moved_at']);
                $table->index(['product_id', 'moved_at']);
            });
        }

        if (DB::table('batch_movements')->exists()) {
            return; // sudah pernah diisi: jangan gandakan
        }

        DB::statement("
            INSERT INTO batch_movements
                (stock_batch_id, product_id, entity_id, warehouse_id, qty, unit_cost, type, reference_type, reference_id, moved_at, created_at, updated_at)
            SELECT id, product_id, entity_id, warehouse_id, quantity_received,
                   CASE WHEN COALESCE(unit_cost, 0) > 0 THEN unit_cost ELSE COALESCE(purchase_price, 0) END,
                   'in_stock', NULL, NULL, COALESCE(received_at, created_at), CURRENT_TIMESTAMP, CURRENT_TIMESTAMP
            FROM stock_batches
        ");

        DB::insert("
            INSERT INTO batch_movements
                (stock_batch_id, product_id, entity_id, warehouse_id, qty, unit_cost, type, reference_type, reference_id, user_id, moved_at, created_at, updated_at)
            SELECT sib.stock_batch_id, sb.product_id, sb.entity_id, sb.warehouse_id, -sib.quantity_deducted, sib.hpp_at_sale,
                   'sale', ?, s.id, s.cashier_id, s.created_at, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP
            FROM sale_item_batches sib
            JOIN stock_batches sb ON sb.id = sib.stock_batch_id
            JOIN sale_items si ON si.id = sib.sale_item_id
            JOIN sales s ON s.id = si.sale_id
        ", [\App\Models\Sale::class]);
    }

    public function down(): void
    {
        Schema::dropIfExists('batch_movements');
    }
};
