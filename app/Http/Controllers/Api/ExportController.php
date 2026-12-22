<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Support\Tanggal;
use App\Models\Sale;
use App\Models\Customer;
use App\Models\Entity;
use App\Models\Expense;
use App\Models\Payroll;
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
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ExportController extends Controller
{
    /**
     * Export all data to a single multi-sheet Excel file.
     * GET /api/export/all
     */
    public function exportAll(Request $request): BinaryFileResponse
    {
        $spreadsheet = $this->createSpreadsheet();

        $this->addProductsSheet($spreadsheet);
        $this->addSalesSheet($spreadsheet, $request);
        $this->addCustomersSheet($spreadsheet);
        $this->addInventorySheet($spreadsheet);
        $this->addExpensesSheet($spreadsheet, $request);
        $this->addPayrollSheet($spreadsheet);

        $spreadsheet->setActiveSheetIndex(0);

        return $this->downloadSpreadsheet($spreadsheet, 'bengkelpro_export_lengkap');
    }

    /**
     * Export products only.
     */
    public function exportProducts(): BinaryFileResponse
    {
        $spreadsheet = $this->createSpreadsheet();
        $this->addProductsSheet($spreadsheet);
        $spreadsheet->removeSheetByIndex(0);
        return $this->downloadSpreadsheet($spreadsheet, 'bengkelpro_produk');
    }

    /**
     * Export sales with optional date filter.
     */
    public function exportSales(Request $request): BinaryFileResponse
    {
        $spreadsheet = $this->createSpreadsheet();
        $this->addSalesSheet($spreadsheet, $request);
        $spreadsheet->removeSheetByIndex(0);
        return $this->downloadSpreadsheet($spreadsheet, 'bengkelpro_transaksi');
    }

    /**
     * Export customers.
     */
    public function exportCustomers(): BinaryFileResponse
    {
        $spreadsheet = $this->createSpreadsheet();
        $this->addCustomersSheet($spreadsheet);
        $spreadsheet->removeSheetByIndex(0);
        return $this->downloadSpreadsheet($spreadsheet, 'bengkelpro_pelanggan');
    }

    /**
     * Export inventory/stock per entity.
     */
    public function exportInventory(): BinaryFileResponse
    {
        $spreadsheet = $this->createSpreadsheet();
        $this->addInventorySheet($spreadsheet);
        $spreadsheet->removeSheetByIndex(0);
        return $this->downloadSpreadsheet($spreadsheet, 'bengkelpro_stok');
    }

    /**
     * Export expenses.
     */
    public function exportExpenses(Request $request): BinaryFileResponse
    {
        $spreadsheet = $this->createSpreadsheet();
        $this->addExpensesSheet($spreadsheet, $request);
        $spreadsheet->removeSheetByIndex(0);
        return $this->downloadSpreadsheet($spreadsheet, 'bengkelpro_pengeluaran');
    }

    /**
     * Export payroll.
     */
    public function exportPayroll(): BinaryFileResponse
    {
        $spreadsheet = $this->createSpreadsheet();
        $this->addPayrollSheet($spreadsheet);
        $spreadsheet->removeSheetByIndex(0);
        return $this->downloadSpreadsheet($spreadsheet, 'bengkelpro_payroll');
    }

    /**
     * List available export files.
     * GET /api/exports
     */
    public function index(): JsonResponse
    {
        $exportDir = storage_path('app/exports');
        if (!is_dir($exportDir)) {
            return response()->json(['exports' => [], 'total' => 0]);
        }

        $files = glob($exportDir . '/*.xlsx');
        $exports = [];

        foreach ($files as $file) {
            $exports[] = [
                'filename'   => basename($file),
                'size_bytes' => filesize($file),
                'size_mb'    => round(filesize($file) / 1048576, 2),
                'created_at' => date('Y-m-d H:i:s', filemtime($file)),
            ];
        }

        usort($exports, fn ($a, $b) => strtotime($b['created_at']) - strtotime($a['created_at']));

        return response()->json(['exports' => $exports, 'total' => count($exports)]);
    }

    /**
     * Download an export file.
     */
    public function download(string $filename): BinaryFileResponse|JsonResponse
    {
        $filename = basename($filename);
        $filepath = storage_path('app/exports/' . $filename);

        if (!file_exists($filepath)) {
            return response()->json(['message' => 'File tidak ditemukan.'], 404);
        }

        return response()->download($filepath);
    }

    /**
     * Delete an export file.
     */
    public function destroy(string $filename): JsonResponse
    {
        $filename = basename($filename);
        $filepath = storage_path('app/exports/' . $filename);

        if (!file_exists($filepath)) {
            return response()->json(['message' => 'File tidak ditemukan.'], 404);
        }

        unlink($filepath);
        return response()->json(['success' => true, 'message' => "File '{$filename}' dihapus."]);
    }

    // ═══════════════════════════════════════
    // Private helper methods
    // ═══════════════════════════════════════

    private function createSpreadsheet(): Spreadsheet
    {
        $spreadsheet = new Spreadsheet();
        $spreadsheet->getProperties()
            ->setCreator('BengkelPro v2.0')
            ->setTitle('BengkelPro Data Export')
            ->setDescription('Generated on ' . Tanggal::fmtJam(now()));

        return $spreadsheet;
    }

    private function downloadSpreadsheet(Spreadsheet $spreadsheet, string $prefix): BinaryFileResponse
    {
        $filename = $prefix . '_' . now()->format('Y-m-d') . '.xlsx';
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

    private function applyHeaderStyle($sheet, string $range): void
    {
        $sheet->getStyle($range)->applyFromArray([
            'font'      => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 11],
            'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '13B077']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
            'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]],
        ]);
    }

    /**
     * Generate kode harga modal — mirrors Product::getPriceCodeAttribute().
     * Used to populate "KODE HARGA MODAL" column for export without model accessor.
     */
    private function generateKodeHargaModal($hpp): string
    {
        $value = $hpp;
        if ($value === null || $value === '') {
            return '-';
        }
        $price = (float) $value;
        if ($price <= 0) {
            return '-';
        }
        $rounded = ceil($price / 1000) * 1000;
        $map = ['H','L','A','K','U','B','E','R','S','I'];
        if (fmod($rounded, 1000000) == 0) {
            $num = $rounded / 1000000; $suffix = '6';
        } elseif (fmod($rounded, 100000) == 0) {
            $num = $rounded / 100000; $suffix = '5';
        } elseif (fmod($rounded, 10000) == 0 && ($rounded / 10000) < 100) {
            $num = $rounded / 10000; $suffix = '4';
        } else {
            $num = $rounded / 1000; $suffix = '3';
        }
        $digits = str_split((string) (int) $num);
        $code = '';
        foreach ($digits as $d) {
            $code .= $map[(int) $d];
        }
        // Compress double letters
        $compressed = '';
        $prev = ''; $count = 1;
        for ($i = 0; $i < strlen($code); $i++) {
            if ($code[$i] === $prev && $count < 2) {
                $count++;
            } else {
                $compressed .= $prev . ($count > 1 ? '2' : '');
                $prev = $code[$i]; $count = 1;
            }
        }
        $compressed .= $prev . ($count > 1 ? '2' : '');
        return $compressed . $suffix;
    }

    private function addProductsSheet(Spreadsheet $spreadsheet): void
    {
        $sheet = $spreadsheet->createSheet();
        $sheet->setTitle('Produk');

        $headers = ['No', 'SKU', 'KODE ITEM (GENERATE)', 'ORIGINAL', 'NAMA ITEM', 'BARCODE', 'MERK', 'SPESIFIKASI', 'JENIS ITEM', 'HARGA ECERAN (T1)', 'KODE HARGA MODAL', 'HARGA BENGKEL (T2)', 'HARGA LANGGANAN (T3)', 'HARGA DEALER (T4)', 'PERSAMAAN', 'KATA KUNCI', 'Stok Total', 'Min Stok'];
        $sheet->fromArray($headers, null, 'A1');
        $this->applyHeaderStyle($sheet, 'A1:R1');

        // K99b: satu query grup untuk stok semua produk (dulu satu query per produk = 15 rb query).
        $stockByProduct = StockBatch::where('quantity_remaining', '>', 0)
            ->selectRaw('product_id, SUM(quantity_remaining) as qty')->groupBy('product_id')->pluck('qty', 'product_id');
        $products = Product::with(['category', 'brand', 'baseUnit', 'rackLocation', 'barcodes', 'aliases'])->orderBy('name')->get();

        $row = 2;
        foreach ($products as $i => $p) {
            $totalStock = $stockByProduct[$p->id] ?? 0;
            $barcodes = $p->barcodes->pluck('barcode')->join(', ');
            $aliasesList = $p->aliases->pluck('alias')->filter()->values();
            $hargaModalCode = $this->generateKodeHargaModal($p->hpp);
            $persamaan = $aliasesList->join('; ');
            $kataKunci = $aliasesList->join(', ');

            $sheet->fromArray([
                $i + 1, $p->sku, $p->price_code ?? '-', $p->is_original ? 'Ya' : 'Tidak',
                $p->name, $barcodes,
                $p->brand?->name ?? '-', $p->notes ?? '-',
                $p->product_type ?? 'standard',
                $p->price_tier_1, $hargaModalCode,
                $p->price_tier_2, $p->price_tier_3, $p->price_tier_4,
                $persamaan ?? '-', $kataKunci ?? '-',
                $totalStock, $p->min_stock_threshold,
            ], null, "A{$row}");
            $row++;
        }

        foreach (range('A', 'R') as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }
    }

    private function addSalesSheet(Spreadsheet $spreadsheet, Request $request): void
    {
        $sheet = $spreadsheet->createSheet();
        $sheet->setTitle('Transaksi');

        $headers = ['No', 'Invoice', 'Tanggal', 'Pelanggan', 'Kasir', 'Subtotal', 'Diskon', 'PPN', 'Grand Total', 'Metode Bayar', 'Status'];
        $sheet->fromArray($headers, null, 'A1');
        $this->applyHeaderStyle($sheet, 'A1:K1');

        $query = Sale::with(['customer', 'cashier', 'items'])->orderByDesc('created_at');

        if ($request->filled('date_from')) {
            $query->whereDate('created_at', '>=', $request->date_from);
        }
        if ($request->filled('date_to')) {
            $query->whereDate('created_at', '<=', $request->date_to);
        }

        $sales = $query->get();

        $row = 2;
        foreach ($sales as $i => $s) {
            $sheet->fromArray([
                $i + 1, $s->invoice_number, Tanggal::fmtJam($s->created_at), // teks dd/mm/yyyy HH:mm
                $s->customer?->name ?? 'Umum', $s->cashier?->name ?? '-',
                $s->subtotal, $s->discount_amount, $s->priceIncludesPpn() ? 'Include' : $s->tax_amount, $s->grand_total,
                $s->payment_method ?? 'cash', $s->status ?? 'completed',
            ], null, "A{$row}");
            $row++;
        }

        foreach (range('A', 'K') as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }
    }

    private function addCustomersSheet(Spreadsheet $spreadsheet): void
    {
        $sheet = $spreadsheet->createSheet();
        $sheet->setTitle('Pelanggan');

        $headers = ['No', 'Nama', 'Telepon', 'Alamat', 'Tipe Bisnis', 'Tier Harga', 'Total Transaksi'];
        $sheet->fromArray($headers, null, 'A1');
        $this->applyHeaderStyle($sheet, 'A1:G1');

        $customers = Customer::withCount('sales')->orderBy('name')->get();

        $row = 2;
        foreach ($customers as $i => $c) {
            $sheet->fromArray([
                $i + 1, $c->name, $c->phone ?? '-', $c->address ?? '-',
                $c->business_type ?? '-', \App\Support\PriceTiers::label((int) ($c->price_tier ?? 1)), $c->sales_count,
            ], null, "A{$row}");
            $row++;
        }

        foreach (range('A', 'G') as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }
    }

    private function addInventorySheet(Spreadsheet $spreadsheet): void
    {
        $sheet = $spreadsheet->createSheet();
        $sheet->setTitle('Stok per Entitas');

        $entities = Entity::orderBy('id')->get();
        $headers = ['No', 'SKU', 'Barcode', 'Nama Produk'];
        foreach ($entities as $e) {
            $headers[] = 'Stok ' . $e->name;
        }
        $headers[] = 'Total Stok';

        $sheet->fromArray($headers, null, 'A1');
        $lastColIndex = count($headers) - 1;
        $lastCol = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($lastColIndex + 1);
        $this->applyHeaderStyle($sheet, "A1:{$lastCol}1");

        $products = Product::with('barcodes')->orderBy('name')->get();
        $stocks = StockBatch::select('product_id', 'entity_id', DB::raw('SUM(quantity_remaining) as qty'))
            ->where('quantity_remaining', '>', 0)
            ->groupBy('product_id', 'entity_id')
            ->get()->groupBy('product_id');

        $row = 2;
        foreach ($products as $i => $p) {
            $barcodeStr = $p->barcodes->pluck('barcode')->join('; ');
            $data = [$i + 1, $p->sku, $barcodeStr, $p->name];
            $totalQty = 0;
            foreach ($entities as $e) {
                $qty = isset($stocks[$p->id]) ? (float) ($stocks[$p->id]->firstWhere('entity_id', $e->id)?->qty ?? 0) : 0;
                $data[] = $qty;
                $totalQty += $qty;
            }
            $data[] = $totalQty;
            $sheet->fromArray($data, null, "A{$row}");
            // Barcode column must be TEXT so Excel doesn't coerce e.g. "0123" to 123
            $sheet->setCellValueExplicit('C' . $row, $barcodeStr, DataType::TYPE_STRING);
            $row++;
        }

        for ($c = 1; $c <= $lastColIndex + 1; $c++) {
            $sheet->getColumnDimensionByColumn($c)->setAutoSize(true);
        }
    }

    private function addExpensesSheet(Spreadsheet $spreadsheet, Request $request): void
    {
        $sheet = $spreadsheet->createSheet();
        $sheet->setTitle('Pengeluaran');

        $headers = ['No', 'Tanggal', 'Deskripsi', 'Kategori', 'Jumlah', 'Alokasi', 'Status', 'Dibuat Oleh'];
        $sheet->fromArray($headers, null, 'A1');
        $this->applyHeaderStyle($sheet, 'A1:H1');

        $query = Expense::with(['creator'])->orderByDesc('expense_date');

        if ($request->filled('date_from')) {
            $query->whereDate('expense_date', '>=', $request->date_from);
        }
        if ($request->filled('date_to')) {
            $query->whereDate('expense_date', '<=', $request->date_to);
        }

        $expenses = $query->get();

        $row = 2;
        foreach ($expenses as $i => $e) {
            $sheet->fromArray([
                $i + 1, Tanggal::fmt($e->expense_date ?? $e->created_at), // teks dd/mm/yyyy
                $e->description, $e->category ?? '-', $e->amount,
                $e->allocation_type ?? '-', $e->status ?? '-', $e->creator?->name ?? '-',
            ], null, "A{$row}");
            $row++;
        }

        foreach (range('A', 'H') as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }
    }

    private function addPayrollSheet(Spreadsheet $spreadsheet): void
    {
        $sheet = $spreadsheet->createSheet();
        $sheet->setTitle('Payroll');

        $headers = ['No', 'Periode', 'Pegawai', 'Gaji Pokok', 'Komisi', 'Potongan Kasbon', 'Potongan Hutang', 'Net Salary', 'Status', 'Potongan Uang Makan'];
        $sheet->fromArray($headers, null, 'A1');
        $this->applyHeaderStyle($sheet, 'A1:J1');

        $payrolls = Payroll::with('employee')->orderByDesc('paid_at')->orderByDesc('id')->get();

        $row = 2;
        foreach ($payrolls as $i => $p) {
            $periode = ($p->period_start && $p->period_end && ($p->employee?->isHarian() || $p->daily_breakdown !== null))
                ? $p->period_start->format('d/m/Y') . ' - ' . $p->period_end->format('d/m/Y')
                : $p->period_month;
            $sheet->fromArray([
                $i + 1, $periode, $p->employee?->name ?? '-',
                $p->base_salary, $p->commission_amount,
                $p->kasbon_deduction, $p->debt_deduction, $p->net_salary,
                $p->status ?? '-', $p->meal_deduction,
            ], null, "A{$row}");
            $row++;
        }

        foreach (range('A', 'J') as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }
    }
}
