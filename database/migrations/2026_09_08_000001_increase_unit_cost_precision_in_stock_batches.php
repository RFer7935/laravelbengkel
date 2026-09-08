<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * unit_cost adalah kos perolehan PER UNIT yang sudah termasuk alokasi
     * pot_faktur/biaya_lain. Agar Σ(qty × unit_cost) sama persis dengan
     * (total_akhir − pajak_nominal) pada buku pembantu, unit_cost harus
     * menyimpan presisi melebihi 2 desimal untuk kasus kuantitas tak-habis
     * (mis. 104999.97 / 7 = 14999.995714…). decimal(15,2) memaksa rounding
     * per unit yang menyimpang dari faktur; naikkan ke decimal(15,6).
     *
     * Idempotent + reversible; data lama (2 desimal) tetap valid.
     */
    public function up(): void
    {
        if (Schema::hasColumn('stock_batches', 'unit_cost')) {
            DB::statement('ALTER TABLE stock_batches MODIFY unit_cost DECIMAL(15,6) NOT NULL DEFAULT 0');
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('stock_batches', 'unit_cost')) {
            DB::statement('ALTER TABLE stock_batches MODIFY unit_cost DECIMAL(15,2) NOT NULL DEFAULT 0');
        }
    }
};
