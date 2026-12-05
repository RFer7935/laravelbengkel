<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * K99b: indeks untuk kueri panas halaman berdata banyak (daftar produk urut nama, stok per produk,
 * riwayat penjualan per tanggal, jurnal per tanggal, log audit). Idempotent: tiap indeks dilewati bila
 * tabel/kolom belum ada atau indeks (kolom yang sama) sudah ada; kegagalan satu indeks tidak menggagalkan migrasi.
 */
return new class extends Migration
{
    private const INDEXES = [
        'products'          => [['name'], ['product_type', 'name']],
        'stock_batches'     => [['product_id', 'quantity_remaining'], ['product_id', 'received_at']],
        'sales'             => [['created_at'], ['status', 'created_at']],
        'journal_entries'   => [['entry_date'], ['entity_id', 'entry_date']],
        'journal_lines'     => [['account_id', 'journal_entry_id']],
        'audit_logs'        => [['created_at'], ['subject_type', 'subject_id']],
        'expenses'          => [['expense_date']],
    ];

    public function up(): void
    {
        foreach (self::INDEXES as $table => $sets) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            foreach ($sets as $columns) {
                try {
                    if (! Schema::hasColumns($table, $columns) || Schema::hasIndex($table, $columns)) {
                        continue;
                    }
                    Schema::table($table, fn (Blueprint $t) => $t->index($columns, $this->name($table, $columns)));
                } catch (\Throwable $e) {
                    report($e); // indeks hanya mempercepat; jangan gagalkan pembaruan aplikasi
                }
            }
        }
    }

    public function down(): void
    {
        foreach (self::INDEXES as $table => $sets) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            foreach ($sets as $columns) {
                try {
                    if (Schema::hasIndex($table, $this->name($table, $columns))) {
                        Schema::table($table, fn (Blueprint $t) => $t->dropIndex($this->name($table, $columns)));
                    }
                } catch (\Throwable $e) {
                    report($e);
                }
            }
        }
    }

    private function name(string $table, array $columns): string
    {
        return 'idx_k99b_' . $table . '_' . implode('_', $columns);
    }
};
