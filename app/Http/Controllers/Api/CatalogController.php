<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\Category;
use App\Models\Brand;
use App\Models\StockBatch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use Barryvdh\DomPDF\Facade\Pdf;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class CatalogController extends Controller
{
    /**
     * Preview catalog data (JSON).
     * GET /api/catalog/preview
     */
    public function preview(Request $request): JsonResponse
    {
        // K63: hanya daftar pilihan filter, tanpa memuat 15 rb+ produk.
        // K99b: pratinjau selalu satu halaman dari server (default 50, maks 100), stok satu query grup per halaman.
        $page = null;
        $products = collect();
        if (! $request->boolean('options_only')) {
            $perPage = max(1, min(100, (int) $request->input('per_page', 50)));
            $page = $this->filteredQuery($request)->paginate($perPage);
            $products = $this->mapRows($page->getCollection(), $request);
        }

        return response()->json([
            'products'   => $products,
            'total'      => $page?->total() ?? 0,
            'all_total'  => $page ? Product::where('product_type', '!=', 'service')->count() : 0,
            'meta'       => $page ? [
                'current_page' => $page->currentPage(),
                'last_page'    => $page->lastPage(),
                'per_page'     => $page->perPage(),
                'from'         => $page->firstItem(),
                'to'           => $page->lastItem(),
                'total'        => $page->total(),
            ] : null,
            'categories' => Category::orderBy('name')->get(['id', 'name']),
            'brands'     => Brand::orderBy('name')->get(['id', 'name']),
            'warehouses' => \App\Models\Warehouse::orderBy('code')->get(['id', 'name']),
            'suppliers'  => \App\Models\Supplier::orderBy('name')->get(['id', 'name']),
            'filters'    => [
                'category_id' => $request->category_id,
                'brand_id'    => $request->brand_id,
                'in_stock'    => $request->boolean('in_stock', false),
                'price_tier'  => $request->input('price_tier', 1),
            ],
        ]);
    }

    /**
     * Generate catalog as PDF.
     * GET /api/catalog/pdf
     */
    public function generatePdf(Request $request)
    {
        $products = $this->getFilteredProducts($request);
        $priceTier = (int) $request->input('price_tier', 1);

        $data = [
            'products'    => $products,
            'price_tier'  => $priceTier,
            'bengkel_name' => $request->input('bengkel_name', 'BengkelPro'),
            'bengkel_address' => $request->input('bengkel_address', ''),
            'bengkel_phone'   => $request->input('bengkel_phone', ''),
            'generated_at'    => \App\Support\Tanggal::fmtJam(now()),
            'filters'         => [
                'category' => $request->category_id ? Category::find($request->category_id)?->name : 'Semua',
                'brand'    => $request->brand_id ? Brand::find($request->brand_id)?->name : 'Semua',
                'in_stock' => $request->boolean('in_stock') ? 'Ya' : 'Semua',
            ],
        ];

        $pdf = Pdf::loadView('exports.catalog-pdf', $data)
            ->setPaper('a4', 'portrait')
            ->setOption('isRemoteEnabled', false)
            ->setOption('defaultFont', 'sans-serif');

        $filename = 'katalog_bengkelpro_' . now()->format('Y-m-d') . '.pdf';

        return $pdf->download($filename);
    }

    /**
     * Generate catalog as Excel.
     * GET /api/catalog/excel
     */
    public function generateExcel(Request $request): BinaryFileResponse
    {
        $products = $this->getFilteredProducts($request);
        $priceTier = (int) $request->input('price_tier', 1);
        $bengkelName = $request->input('bengkel_name', 'BengkelPro');

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Katalog Produk');

        // Title row
        $sheet->setCellValue('A1', 'KATALOG PRODUK - ' . strtoupper($bengkelName));
        $sheet->mergeCells('A1:H1');
        $sheet->getStyle('A1')->applyFromArray([
            'font'      => ['bold' => true, 'size' => 16, 'color' => ['rgb' => '13B077']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
        ]);

        // Info row
        $sheet->setCellValue('A2', 'Dicetak: ' . \App\Support\Tanggal::fmtJam(now()) . ' | Tier Harga: ' . $priceTier);
        $sheet->mergeCells('A2:H2');
        $sheet->getStyle('A2')->applyFromArray([
            'font'      => ['italic' => true, 'size' => 9, 'color' => ['rgb' => '666666']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
        ]);

        // Headers
        $headers = ['No', 'SKU', 'Barcode', 'Nama Produk', 'Kategori', 'Brand', 'Harga Jual', 'Stok'];
        $sheet->fromArray($headers, null, 'A4');
        $sheet->getStyle('A4:H4')->applyFromArray([
            'font'      => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 11],
            'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '13B077']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
            'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]],
        ]);

        $row = 5;
        foreach ($products as $i => $p) {
            $sheet->setCellValue('A' . $row, $i + 1);
            $sheet->setCellValue('B' . $row, $p['sku']);
            $sheet->setCellValueExplicit('C' . $row, $p['barcode'], DataType::TYPE_STRING);
            $sheet->setCellValue('D' . $row, $p['name']);
            $sheet->setCellValue('E' . $row, $p['category']);
            $sheet->setCellValue('F' . $row, $p['brand']);
            $sheet->setCellValue('G' . $row, $p['price']);
            $sheet->setCellValue('H' . $row, $p['stock']);

            // Alternate row color
            if ($i % 2 === 1) {
                $sheet->getStyle("A{$row}:H{$row}")->applyFromArray([
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'F0FDF4']],
                ]);
            }

            $row++;
        }

        // Auto-size columns
        foreach (range('A', 'H') as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        // Footer
        $sheet->setCellValue("A{$row}", '');
        $row++;
        $sheet->setCellValue("A{$row}", "Total: {$products->count()} produk | Generated by BengkelPro v2.0");
        $sheet->mergeCells("A{$row}:H{$row}");
        $sheet->getStyle("A{$row}")->applyFromArray([
            'font'      => ['italic' => true, 'size' => 9, 'color' => ['rgb' => '999999']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
        ]);

        $filename = 'katalog_bengkelpro_' . now()->format('Y-m-d') . '.xlsx';
        $tempPath = storage_path('app/exports/' . $filename);

        if (!is_dir(dirname($tempPath))) {
            mkdir(dirname($tempPath), 0755, true);
        }

        $writer = new Xlsx($spreadsheet);
        $writer->save($tempPath);

        return response()->download($tempPath, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /**
     * Query produk katalog dengan semua filter (K99b: stok menipis/ada stok jadi EXISTS di SQL, bukan hitung per produk).
     */
    private function filteredQuery(Request $request)
    {
        $query = Product::with(['category:id,name', 'brand:id,name', 'baseUnit:id,name,abbreviation', 'barcodes:id,product_id,barcode'])
            ->where('product_type', '!=', 'service')
            ->orderBy('name');

        if ($request->filled('category_id')) {
            $query->where('category_id', $request->category_id);
        }

        if ($request->filled('brand_id')) {
            $query->where('brand_id', $request->brand_id);
        }

        // K100b: tab Produk / Non-Inventaris (jasa memang tak pernah masuk katalog); kosong = keduanya.
        if ($request->filled('product_type')) {
            $request->validate(['product_type' => 'in:product,non_inventory,bundle']);
            // K102a: tab Bundling = produk punya baris bundles; tab Produk tidak memuat paket.
            if ($request->input('product_type') === 'bundle') {
                $query->where('product_type', 'product')->bundles();
            } else {
                $query->where('product_type', $request->input('product_type'));
                if ($request->input('product_type') === 'product') {
                    $query->notBundle();
                }
            }
        }

        // K55: Gudang = hanya produk yang punya stok di gudang itu; Supplier = pernah dipasok
        // (tabel product_suppliers atau batch stok bersupplier itu).
        $warehouseId = $request->filled('warehouse_id') ? (int) $request->input('warehouse_id') : null;
        if ($warehouseId) {
            $query->whereHas('stockBatches', fn ($b) => $b->where('warehouse_id', $warehouseId)->where('quantity_remaining', '>', 0));
        }
        if ($request->filled('supplier_id')) {
            $sid = (int) $request->input('supplier_id');
            $query->where(fn ($w) => $w
                ->whereHas('suppliers', fn ($s) => $s->where('suppliers.id', $sid))
                ->orWhereHas('stockBatches', fn ($b) => $b->where('supplier_id', $sid)));
        }

        // Search term (nama / SKU / alias / barcode). Uses Product::scopeSearch
        // (FULLTEXT on mysql, LIKE fallback elsewhere). AND-combined with the
        // category/brand filters above — search narrows, it does not replace them.
        if ($request->filled('q') && trim((string) $request->input('q')) !== '') {
            $query->search($request->input('q'));
        }

        // Hanya produk ber-stok (di gudang terpilih bila ada).
        if ($request->boolean('in_stock', false)) {
            $query->whereExists(fn ($e) => $e->selectRaw('1')->from('stock_batches')
                ->whereColumn('stock_batches.product_id', 'products.id')
                ->where('stock_batches.quantity_remaining', '>', 0)
                ->when($warehouseId, fn ($q) => $q->where('stock_batches.warehouse_id', $warehouseId)));
        }

        return $query->orderBy('products.id');
    }

    /** Ubah koleksi produk (satu halaman / satu potongan) jadi baris katalog; stok = satu query grup. */
    private function mapRows($products, Request $request)
    {
        $priceTier = (int) $request->input('price_tier', 1);
        $priceField = 'price_tier_' . min(max($priceTier, 1), 4);
        $warehouseId = $request->filled('warehouse_id') ? (int) $request->input('warehouse_id') : null;

        $stock = StockBatch::whereIn('product_id', $products->pluck('id'))
            ->where('quantity_remaining', '>', 0)
            ->when($warehouseId, fn ($q) => $q->where('warehouse_id', $warehouseId))
            ->selectRaw('product_id, SUM(quantity_remaining) as qty')
            ->groupBy('product_id')
            ->pluck('qty', 'product_id');

        return $products->map(fn ($p) => [
            'id'          => $p->id,
            'sku'         => $p->sku,
            'barcode'     => $p->barcodes->pluck('barcode')->join('; '),
            'name'        => $p->name,
            'category'    => $p->category?->name ?? '-',
            'category_id' => $p->category_id,
            'brand'       => $p->brand?->name ?? '-',
            'brand_id'    => $p->brand_id,
            'unit'        => $p->baseUnit?->abbreviation ?? '-',
            'price'       => (float) $p->{$priceField},
            'price_tier'  => min(max($priceTier, 1), 4),
            'stock'       => (float) ($stock[$p->id] ?? 0),
        ])->values();
    }

    /** Semua baris katalog untuk PDF/Excel, dibaca per 1000 produk agar memori tidak membengkak. */
    private function getFilteredProducts(Request $request)
    {
        $rows = collect();
        $this->filteredQuery($request)->chunk(1000, function ($chunk) use ($request, &$rows) {
            $rows = $rows->concat($this->mapRows($chunk, $request));
        });

        return $rows->values();
    }
}
