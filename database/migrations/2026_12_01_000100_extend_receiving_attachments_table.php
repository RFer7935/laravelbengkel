<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// K92c: tabel receiving_attachments dulu hanya kerangka (id + timestamps). Lengkapi untuk foto bon masuk (banyak per bon).
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('receiving_attachments')) {
            return;
        }
        Schema::table('receiving_attachments', function (Blueprint $table) {
            if (! Schema::hasColumn('receiving_attachments', 'goods_receiving_id')) {
                $table->unsignedBigInteger('goods_receiving_id')->nullable()->index();
            }
            if (! Schema::hasColumn('receiving_attachments', 'path')) {
                $table->string('path')->nullable();
            }
            if (! Schema::hasColumn('receiving_attachments', 'original_name')) {
                $table->string('original_name')->nullable();
            }
            if (! Schema::hasColumn('receiving_attachments', 'size')) {
                $table->unsignedInteger('size')->nullable();
            }
            if (! Schema::hasColumn('receiving_attachments', 'uploaded_by')) {
                $table->unsignedBigInteger('uploaded_by')->nullable();
            }
        });
    }

    public function down(): void
    {
        // Kolom dibiarkan: tabel lama dibuat migrasi 2026_07_20_141508.
    }
};
