<?php

namespace Tests\Feature;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * K124: penjaga statis. Satu-satunya pemilih/pemotong batch stok adalah App\Services\FifoStockService (LIFO).
 * Kode baru di app/ yang mengurangi stock_batches.quantity_remaining sendiri, atau mengurutkan batch dari yang
 * TERLAMA (received_at ASC), akan gagal di sini. Jalur yang sah dicatat di $allowed lengkap dengan alasannya.
 * Bila perlu memotong stok: panggil FifoStockService::consumeBatches(), jangan menulis potongan baru.
 */
class K124LifoStaticGuardTest extends TestCase
{
    /** Pola penulisan sisa batch (bukan pembuatan batch baru) dan pengurutan terlama dulu. */
    private const PATTERNS = [
        'sisa batch diubah (+=/-=)' => '/quantity_remaining[\'"]?\]?\s*(\+=|-=)/',
        'sisa batch increment/decrement' => '/(increment|decrement)\(\s*[\'"]quantity_remaining/',
        'sisa batch diisi langsung' => '/(->quantity_remaining|\[[\'"]quantity_remaining[\'"]\])\s*=(?![=>])/',
        'sisa batch lewat update()' => '/update\(.*quantity_remaining/',
        'batch diurut terlama dulu' => '/orderBy\(\s*[\'"](stock_batches\.)?received_at[\'"]\s*(\)|,\s*[\'"]asc[\'"])|->oldest\(/',
    ];

    /**
     * file (relatif ke app/) => [jumlah kecocokan maksimum, alasan]. FifoStockService dikecualikan: dialah pemotongnya.
     */
    private array $allowed = [
        'Console/Commands/RestoreOrphanedStockCommand.php' => [1, 'perintah pemulihan: MENAMBAH sisa batch yatim, tidak memilih batch untuk dipotong'],
        'Http/Controllers/ReceivingEditController.php' => [1, 'ubah bon masuk: menyesuaikan sisa batch milik bon itu sendiri (bukan potongan penjualan)'],
        'Http/Controllers/WarehouseController.php' => [2, 'retur pembelian mengurangi batch asal bon (bukan pilihan LIFO, by design) + daftar batch read-only urut terlama untuk tampilan detail produk'],
        'Services/SaleReturnService.php' => [2, 'retur penjualan MENGEMBALIKAN stok ke batch asal (kebalikan urutan potong) + K162 hapus retur MENGAMBIL lagi stok itu dari batch yang sama (bukan pilihan LIFO)'],
        'Services/StockDocumentService.php' => [1, 'pembalikan dokumen stok MENAMBAH kembali sisa batch yang dipotong dokumen itu'],
    ];

    private function scanSource(string $src): array
    {
        $hits = [];
        foreach (explode("\n", $src) as $i => $line) {
            $trim = ltrim($line);
            if ($trim === '' || str_starts_with($trim, '*') || str_starts_with($trim, '/*') || str_starts_with($trim, '//') || str_starts_with($trim, '#')) {
                continue;
            }
            $code = preg_replace('#\s//.*$#', '', $line);
            foreach (self::PATTERNS as $label => $re) {
                if (preg_match($re, $code)) {
                    $hits[] = ($i + 1) . ' [' . $label . '] ' . trim($line);
                }
            }
        }

        return $hits;
    }

    public function test_no_stock_deduction_or_oldest_first_ordering_outside_the_shared_picker(): void
    {
        $root = realpath(__DIR__ . '/../../app');
        $this->assertNotFalse($root);
        $violations = [];
        $scanned = 0;

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }
            $rel = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
            $scanned++;
            if ($rel === 'Services/FifoStockService.php') {
                continue;
            }
            $hits = $this->scanSource((string) file_get_contents($file->getPathname()));
            $max = $this->allowed[$rel][0] ?? 0;
            if (count($hits) > $max) {
                $violations[] = "app/{$rel} punya " . count($hits) . " kecocokan (diizinkan {$max}):\n    " . implode("\n    ", $hits);
            }
        }

        $this->assertGreaterThan(100, $scanned, 'pemindai harus benar-benar membaca app/');
        $this->assertSame([], $violations,
            "Pemotongan stok baru harus lewat App\\Services\\FifoStockService::consumeBatches() (LIFO). "
            . "Bila jalur ini sah (bukan memilih batch untuk dipotong), tambahkan ke \$allowed dengan alasan.\n" . implode("\n", $violations));
    }

    public function test_scanner_actually_detects_the_patterns(): void
    {
        $bad = <<<'PHP'
        $batch->decrement('quantity_remaining', 1);
        $b->quantity_remaining -= $take;
        StockBatch::where('product_id', 1)->orderBy('received_at')->get();
        StockBatch::orderBy('received_at', 'asc')->first();
        $b->update(['quantity_remaining' => 0]);
        PHP;
        $this->assertCount(5, $this->scanSource($bad));

        $ok = <<<'PHP'
        StockBatch::orderByDesc('received_at')->first();
        StockBatch::latest('received_at')->first();
        StockBatch::create(['quantity_remaining' => 5]);
        // $b->quantity_remaining -= 1;
        PHP;
        $this->assertSame([], $this->scanSource($ok));
    }

    public function test_allow_list_has_no_stale_entries(): void
    {
        $root = realpath(__DIR__ . '/../../app');
        foreach ($this->allowed as $rel => [$max, $reason]) {
            $this->assertFileExists("{$root}/{$rel}", "entri allow-list usang: {$rel}");
            $this->assertNotSame('', $reason);
        }
    }

    public function test_master_product_default_hpp_method_is_lifo_in_migration(): void
    {
        $root = realpath(__DIR__ . '/../../database/migrations');
        $this->assertStringContainsString("default('lifo')", (string) file_get_contents($root . '/2026_12_02_000250_set_hpp_method_lifo.php'));
    }
}
