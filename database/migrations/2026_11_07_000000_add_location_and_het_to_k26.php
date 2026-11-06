<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('warehouse_id')->nullable()->constrained('warehouses')->nullOnDelete();
        });
        Schema::table('sales', function (Blueprint $table) {
            $table->string('order_label', 100)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
        });
        Schema::table('products', function (Blueprint $table) {
            $table->decimal('het_price', 15, 2)->nullable();
        });

        // Kasir aktif yang belum punya lokasi -> Gudang 1 (Toko A), hanya jika gudang 1 ada.
        if (DB::table('warehouses')->where('id', 1)->exists()) {
            $roleId = DB::table('roles')->where('name', 'kasir')->value('id');
            if ($roleId) {
                DB::table('users')->where('role_id', $roleId)->where('is_active', true)
                    ->whereNull('warehouse_id')->update(['warehouse_id' => 1]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('products', fn (Blueprint $t) => $t->dropColumn('het_price'));
        Schema::table('sales', function (Blueprint $t) {
            $t->dropConstrainedForeignId('created_by');
            $t->dropColumn('order_label');
        });
        Schema::table('users', fn (Blueprint $t) => $t->dropConstrainedForeignId('warehouse_id'));
    }
};
