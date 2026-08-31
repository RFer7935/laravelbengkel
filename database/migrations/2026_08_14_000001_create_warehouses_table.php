<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('warehouses')) {
            Schema::create('warehouses', function (Blueprint $table) {
                $table->id();
                $table->foreignId('entity_id')->nullable()->constrained('entities')->nullOnDelete();
                $table->string('name');
                $table->string('code')->unique();
                $table->string('address')->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        if (!Schema::hasColumn('rack_locations', 'warehouse_id')) {
            Schema::table('rack_locations', function (Blueprint $table) {
                $table->foreignId('warehouse_id')->nullable()->after('entity_id')->constrained('warehouses')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('rack_locations', 'warehouse_id')) {
            Schema::table('rack_locations', function (Blueprint $table) {
                $table->dropForeign(['warehouse_id']);
                $table->dropColumn('warehouse_id');
            });
        }
        Schema::dropIfExists('warehouses');
    }
};
