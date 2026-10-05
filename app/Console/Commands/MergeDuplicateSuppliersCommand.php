<?php

namespace App\Console\Commands;

use App\Models\Supplier;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class MergeDuplicateSuppliersCommand extends Command
{
    protected $signature = 'suppliers:merge-duplicates
                            {--dry-run : Show what would be merged without making changes (default)}
                            {--force : Actually perform the merge}';

    protected $description = 'Merge duplicate suppliers based on name (case/whitespace insensitive)';

    protected array $supplierTables = [
        'goods_receivings' => 'supplier_id',
        'goods_returns' => 'supplier_id',
        'product_details' => 'supplier_id',
        'product_suppliers' => 'supplier_id',
        'stock_batches' => 'supplier_id',
    ];

    public function handle(): int
    {
        $isDryRun = !$this->option('force');
        $groups = $this->findDuplicateGroups();

        if ($groups->isEmpty()) {
            $this->info('Tidak ada supplier duplikat yang ditemukan. 0 digabungkan.');

            return Command::SUCCESS;
        }

        $totalMerged = 0;

        foreach ($groups as $group) {
            $keeper = $group['keeper'];
            $twins = $group['twins'];

            if ($isDryRun) {
                $this->info("=== Grup: '" . $group['normalized_name'] . "' ===");
                $this->table(['ID', 'Nama'], [
                    [$keeper->id, $keeper->name],
                    ...collect($twins)->map(fn ($t) => [$t->id, $t->name])->toArray(),
                ]);

                $this->printDryRunSummary($keeper, $twins);
            } else {
                $this->warn('PERINGATAN: Pastikan Anda telah membuat backup database sebelum melanjutkan.');
                $mergedCount = $this->performMerge($keeper, $twins);
                $totalMerged += $mergedCount;
                $this->info("{$mergedCount} twin(s) berhasil digabungkan ke supplier ID {$keeper->id}");
            }
        }

        if ($isDryRun) {
            $this->warn('INI ADALAH DRY RUN. Gunakan --force untuk menerapkan perubahan.');
        }

        return Command::SUCCESS;
    }

    protected function findDuplicateGroups()
    {
        $suppliers = Supplier::select(['id', 'name', DB::raw('LOWER(TRIM(name)) as norm_name')])
            ->get()
            ->groupBy('norm_name')
            ->filter(fn ($group) => $group->count() > 1)
            ->values();

        return $suppliers->map(function ($group) {
            $sorted = $group->sortBy('id')->values();
            $keeper = $sorted->first();
            $twins = $sorted->skip(1)->values();

            return [
                'normalized_name' => $group->first()->norm_name,
                'keeper' => $keeper,
                'twins' => $twins,
            ];
        });
    }

    protected function printDryRunSummary(Supplier $keeper, $twins): void
    {
        foreach ($twins as $twin) {
            $this->info("  Twin ID {$twin->id} → keeper ID {$keeper->id}:");
            foreach ($this->supplierTables as $table => $column) {
                $count = DB::table($table)
                    ->where($column, $twin->id)
                    ->count();
                $this->line("    {$table}: {$count} baris");
            }
        }
    }

    protected function performMerge(Supplier $keeper, $twins): int
    {
        $merged = 0;

        DB::transaction(function () use ($keeper, $twins, &$merged) {
            foreach ($twins as $twin) {
                $this->repaintSupplierReferences($keeper->id, $twin->id);
                $twin->delete();
                $merged++;
            }
        });

        return $merged;
    }

    protected function repaintSupplierReferences(int $keeperId, int $twinId): void
    {
        foreach ($this->supplierTables as $table => $column) {
            if (!Schema::hasTable($table)) {
                continue;
            }

            if ($table === 'product_suppliers') {
                $twinRows = DB::table('product_suppliers')
                    ->where($column, $twinId)
                    ->get();

                foreach ($twinRows as $row) {
                    $exists = DB::table('product_suppliers')
                        ->where('product_id', $row->product_id)
                        ->where('supplier_id', $keeperId)
                        ->exists();

                    if ($exists) {
                        DB::table('product_suppliers')
                            ->where('id', $row->id)
                            ->delete();
                    } else {
                        DB::table('product_suppliers')
                            ->where('id', $row->id)
                            ->update(['supplier_id' => $keeperId]);
                    }
                }
            } else {
                DB::table($table)
                    ->where($column, $twinId)
                    ->update([$column => $keeperId]);
            }
        }
    }
}
