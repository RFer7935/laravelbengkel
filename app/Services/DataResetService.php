<?php

namespace App\Services;

use App\Models\AuditLog;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

/**
 * Kosongkan data (K48). Sumber kebenaran daftar tabel; deploy/windows/buat-db-master.sh
 * memakai daftar TRUNC yang sama (ditambah audit_logs & sessions yang di sini SENGAJA dipertahankan).
 */
class DataResetService
{
    /** True setelah transaksi hapus ter-commit; dipakai controller untuk melaporkan apakah data sudah terhapus. */
    public bool $dataDeleted = false;

    /** Opsi A: tabel transaksi + sampah antrean/cache. audit_logs & sessions tidak disentuh. */
    public const TRANSACTIONS = [
        'sales', 'sale_items', 'sale_item_batches', 'returns', 'return_items', 'return_item_batches',
        'goods_receivings', 'goods_receiving_items', 'receiving_attachments', 'goods_returns', 'goods_return_items',
        'batch_movements', 'stock_batches', 'physical_stock_logs', 'stock_opnames', 'stock_opname_items', 'stock_documents', 'stock_document_items',
        'owner_settlements', 'cash_deposits', 'closed_periods', 'intercompany_entries', 'journal_entries', 'journal_lines', 'expense_allocations', 'expenses', 'debts', 'debt_installments',
        'customer_payments', 'supplier_payments', 'kasbons', 'commissions', 'payrolls', 'attendances',
        'announcements', 'cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs', 'password_reset_tokens',
        'product_notes', 'product_suppliers', 'service_boms', 'damaged_items',
    ];

    /** Tambahan bila "termasuk pelanggan & supplier" dicentang. */
    public const PEOPLE = ['customers', 'suppliers'];

    /** Opsi B: produk + semua anak tabelnya (kategori, merek, satuan, gudang, rak tetap). */
    public const PRODUCTS = [
        'bundle_components', 'bundles', 'product_aliases', 'product_barcodes', 'product_details',
        'product_motorcycle_types', 'product_racks', 'product_unit_conversions', 'product_substitutes', 'products',
    ];

    public function tables(bool $products, bool $people): array
    {
        return array_merge(
            self::TRANSACTIONS,
            $people ? self::PEOPLE : [],
            $products ? self::PRODUCTS : [],
        );
    }

    public function counts(array $tables): array
    {
        $out = [];
        foreach ($tables as $t) {
            $out[$t] = DB::table($t)->count();
        }
        return $out;
    }

    /** @return array{backup:string,before:array,after:array,orphans:array} */
    public function run(bool $products, bool $people, int $userId, ?string $ip = null): array
    {
        @set_time_limit(0); // cadangan + hapus ribuan produk bisa melewati max_execution_time
        $this->dataDeleted = false;
        $tables = $this->tables($products, $people);
        $before = $this->counts($tables);

        // Cadangan dulu; gagal = berhenti sebelum menghapus apa pun.
        $filename = 'sebelum-kosongkan_' . now()->format('Y-m-d_H-i-s') . '.sql';
        $code = Artisan::call('app:backup-database', ['--filename' => $filename]);
        $backup = $filename . '.gz';
        $path = storage_path('app/backups/' . $backup);
        if ($code !== 0 || !\App\Console\Commands\BackupDatabaseCommand::isValidBackup($path)) {
            @unlink($path); // jangan tinggalkan berkas rusak/1 byte
            $last = trim(collect(preg_split('/\R/', trim(Artisan::output())))->filter()->last() ?? '');
            throw new \RuntimeException('Backup gagal, data tidak dihapus.' . ($last !== '' ? " Penyebab: {$last}" : ''));
        }

        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        try {
            DB::transaction(function () use ($tables) {
                foreach ($tables as $t) {
                    DB::table($t)->delete();
                }
            });
            $this->dataDeleted = true;
            // DDL (implicit commit) sengaja di luar transaksi.
            foreach ($tables as $t) {
                if ($t !== 'cache' && $t !== 'cache_locks') {
                    DB::statement("ALTER TABLE `{$t}` AUTO_INCREMENT = 1");
                }
            }
        } finally {
            DB::statement('SET FOREIGN_KEY_CHECKS=1');
        }

        $after = $this->counts($tables);
        $orphans = $this->orphans();

        AuditLog::create([
            'user_id' => $userId,
            'action' => 'reset_data',
            'module' => 'system',
            'subject_type' => 'System',
            'new_values' => [
                'opsi' => $products ? 'transaksi+produk' : 'transaksi',
                'pelanggan_supplier' => $people,
                'backup' => $backup,
                'tabel' => count($tables),
            ],
            'ip_address' => $ip,
        ]);

        return compact('backup', 'before', 'after', 'orphans');
    }

    /** Anak FK non-null tanpa induk (setelah reset). */
    public function orphans(): array
    {
        $bad = [];
        $fks = DB::select('SELECT table_name t, column_name c, referenced_table_name pt, referenced_column_name pc
            FROM information_schema.key_column_usage
            WHERE table_schema = DATABASE() AND referenced_table_name IS NOT NULL');
        foreach ($fks as $f) {
            $n = DB::selectOne("SELECT COUNT(*) n FROM `{$f->t}` c LEFT JOIN `{$f->pt}` p ON p.`{$f->pc}` = c.`{$f->c}`
                WHERE c.`{$f->c}` IS NOT NULL AND p.`{$f->pc}` IS NULL")->n;
            if ($n > 0) {
                $bad[] = "{$f->t}.{$f->c} -> {$f->pt}.{$f->pc}: {$n}";
            }
        }
        return $bad;
    }
}
