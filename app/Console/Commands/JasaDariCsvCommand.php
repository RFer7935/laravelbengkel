<?php

namespace App\Console\Commands;

use App\Http\Controllers\WarehouseController;
use App\Models\Product;
use App\Models\ProductBarcode;
use Illuminate\Console\Command;
use Illuminate\Http\UploadedFile;

/** K51: tandai produk yang berstatus SRV di file iPOS sebagai jasa, tanpa impor ulang penuh. */
class JasaDariCsvCommand extends Command
{
    protected $signature = 'app:jasa-dari-csv {file : CSV/Excel master produk} {--apply : Tulis perubahan (default hanya dry-run)}';

    protected $description = 'Set product_type=service untuk produk yang cocok dengan baris TIPE ITEM SRV di file';

    public function handle(): int
    {
        $path = $this->argument('file');
        if (!is_file($path)) {
            $this->error("File tidak ditemukan: {$path}");
            return self::FAILURE;
        }
        $ctrl = app(WarehouseController::class);
        $m = new \ReflectionMethod($ctrl, 'parseExcelFile');
        $m->setAccessible(true);
        $rows = $m->invoke($ctrl, new UploadedFile($path, basename($path), null, null, true));

        $srv = 0; $cocok = 0; $sudah = 0; $tidak = 0; $ids = [];
        foreach ($rows as $r) {
            if ($r['tipe_item'] !== 'service') continue;
            $srv++;
            $p = null;
            if (empty($r['kode_otomatis'])) {
                $p = Product::where('sku', $r['kode_item'])->first();
            } else { // kode kosong: barcode dulu, lalu nama persis (sama seperti impor)
                foreach ($r['barcodes'] ?? [] as $bc) {
                    $pid = ProductBarcode::where('barcode', $bc)->value('product_id');
                    if ($pid && ($p = Product::find($pid))) break;
                }
                if (!$p && $r['nama_item'] !== '') {
                    $c = Product::where('name', $r['nama_item'])->get();
                    $p = $c->count() === 1 ? $c->first() : null;
                }
            }
            if (!$p) { $tidak++; continue; }
            $cocok++;
            if ($p->product_type === 'service') { $sudah++; continue; }
            $ids[$p->id] = true;
        }

        if ($this->option('apply') && $ids) {
            Product::whereIn('id', array_keys($ids))->update(['product_type' => 'service']);
        }
        $this->info(sprintf('%s: baris SRV %d, cocok %d, sudah jasa %d, tidak ditemukan %d, %s %d produk.',
            $this->option('apply') ? 'APPLY' : 'DRY-RUN', $srv, $cocok, $sudah, $tidak,
            $this->option('apply') ? 'diubah jadi jasa' : 'akan diubah jadi jasa', count($ids)));
        return self::SUCCESS;
    }
}
