<?php

use App\Models\Product;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** K213: lepas barcode & kode item produk yang SUDAH dihapus. Aman diulang; produk aktif tidak disentuh. */
    public function up(): void
    {
        DB::table('products')->whereNotNull('deleted_at')->select('id')->chunkById(500, function ($rows) {
            foreach ($rows as $row) {
                DB::transaction(fn () => Product::releaseCodes((int) $row->id));
            }
        });
    }

    public function down(): void
    {
        // sengaja kosong: kode lama mungkin sudah dipakai produk lain
    }
};
