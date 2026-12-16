<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use App\Models\Product;
use App\Models\Sale;
use App\Models\Customer;
use App\Models\Entity;
use App\Models\StockBatch;
use App\Models\Expense;
use App\Models\Payroll;
use Illuminate\Support\Facades\DB;

class AutoExportCommand extends Command
{
    protected $signature = 'app:auto-export
                            {--type=all : Export type: all, products, sales, customers, inventory, expenses, payroll}';

    protected $description = 'Auto-export all business data to a single Excel file (multi-sheet)';

    public function handle(): int
    {
        $this->info('Starting auto-export to Excel...');

        $exportDir = storage_path('app/exports');
        if (!is_dir($exportDir)) {
            mkdir($exportDir, 0755, true);
        }

        $spreadsheet = new Spreadsheet();
        $spreadsheet->getProperties()
            ->setCreator('BengkelPro v2.0')
            ->setTitle('BengkelPro Data Export')
            ->setDescription('Auto-generated export of all business data');

        // Remove default sheet
        $spreadsheet->removeSheetByIndex(0);

        $type = $this->option('type');

        if ($type === 'all' || $type === 'products') {
            $this->exportProducts($spreadsheet);
        }
        if ($type === 'all' || $type === 'sales') {
            $this->exportSales($spreadsheet);
        }
        if ($type === 'all' || $type === 'customers') {
            $this->exportCustomers($spreadsheet);
        }
        if ($type === 'all' || $type === 'inventory') {
            $this->exportInventory($spreadsheet);
        }
        if ($type === 'all' || $type === 'expenses') {
            $this->exportExpenses($spreadsheet);
        }
        if ($type === 'all' || $type === 'payroll') {
            $this->exportPayroll($spreadsheet);
        }

        // Set first sheet as active
        if ($spreadsheet->getSheetCount() > 0) {
            $spreadsheet->setActiveSheetIndex(0);
        }

        $filename = 'bengkelpro_export_' . now()->format('Y-m-d_H-i-s') . '.xlsx';
        $filepath = $exportDir . '/' . $filename;

        $writer = new Xlsx($spreadsheet);
        $writer->save($filepath);

        $sizeMb = round(filesize($filepath) / 1048576, 2);
        $this->info("✅ Export berhasil: {$filename} ({$sizeMb} MB)");
        $this->info("📁 Lokasi: {$filepath}");

        return Command::SUCCESS;
    }

    private function applyHeaderStyle($sheet, string $range): void
    {
        $sheet->getStyle($range)->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 11],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '13B077']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]],
        ]);
    }

    private function exportProducts(Spreadsheet $spreadsheet): void
    {
        $sheet = $spreadsheet->createSheet();
        $sheet->setTitle('Produk');

        $headers = ['No', 'SKU', 'Nama Produk', 'Kategori', 'Brand', 'Satuan', 'Lokasi Rak', 'Tipe', ...array_map(fn ($n) => 'Harga ' . \App\Support\PriceTiers::label($n), [1, 2, 3, 4]), 'Stok Total', 'Min Stok'];
        $sheet->fromArray($headers, null, 'A1');
        $this->applyHeaderStyle($sheet, 'A1:N1');

        $products = Product::with(['category', 'brand', 'baseUnit', 'rackLocation'])->orderBy('name')->get();

        $row = 2;
        foreach ($products as $i => $p) {
            $totalStock = StockBatch::where('product_id', $p->id)->where('quantity_remaining', '>', 0)->sum('quantity_remaining');

            $sheet->fromArray([
                $i + 1,
                $p->sku,
                $p->name,
                $p->category?->name ?? '-',
                $p->brand?->name ?? '-',
                $p->baseUnit?->abbreviation ?? '-',
                $p->rackLocation?->code ?? '-',
                $p->product_type ?? 'standard',
                $p->price_tier_1,
                $p->price_tier_2,
                $p->price_tier_3,
                $p->price_tier_4,
                $totalStock,
                $p->min_stock_threshold,
            ], null, "A{$row}");
            $row++;
        }

        // Auto-size columns
        foreach (range('A', 'N') as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        $this->info("  📄 Sheet 'Produk': " . ($row - 2) . " baris");
    }

    private function exportSales(Spreadsheet $spreadsheet): void
    {
        $sheet = $spreadsheet->createSheet();
        $sheet->setTitle('Transaksi');

        $headers = ['No', 'Invoice', 'Tanggal', 'Pelanggan', 'Kasir', 'Subtotal', 'Diskon', 'PPN', 'Grand Total', 'Metode Bayar', 'Status'];
        $sheet->fromArray($headers, null, 'A1');
        $this->applyHeaderStyle($sheet, 'A1:K1');

        $sales = Sale::with(['customer', 'cashier'])->orderByDesc('created_at')->get();

        $row = 2;
        foreach ($sales as $i => $s) {
            $sheet->fromArray([
                $i + 1,
                $s->invoice_number,
                \App\Support\Tanggal::fmtJam($s->created_at),
                $s->customer?->name ?? 'Umum',
                $s->cashier?->name ?? '-',
                $s->subtotal,
                $s->discount_amount,
                $s->tax_amount,
                $s->grand_total,
                $s->payment_method ?? 'cash',
                $s->status ?? 'completed',
            ], null, "A{$row}");
            $row++;
        }

        foreach (range('A', 'K') as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        $this->info("  📄 Sheet 'Transaksi': " . ($row - 2) . " baris");
    }

    private function exportCustomers(Spreadsheet $spreadsheet): void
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
                $i + 1,
                $c->name,
                $c->phone ?? '-',
                $c->address ?? '-',
                $c->business_type ?? '-',
                \App\Support\PriceTiers::label((int) ($c->price_tier ?? 1)),
                $c->sales_count,
            ], null, "A{$row}");
            $row++;
        }

        foreach (range('A', 'G') as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        $this->info("  📄 Sheet 'Pelanggan': " . ($row - 2) . " baris");
    }

    private function exportInventory(Spreadsheet $spreadsheet): void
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
        $lastCol = chr(ord('A') + count($headers) - 1);
        $this->applyHeaderStyle($sheet, "A1:{$lastCol}1");

        $products = Product::with('barcodes')->orderBy('name')->get();
        $stocks = StockBatch::select('product_id', 'entity_id', DB::raw('SUM(quantity_remaining) as qty'))
            ->where('quantity_remaining', '>', 0)
            ->groupBy('product_id', 'entity_id')
            ->get()
            ->groupBy('product_id');

        $row = 2;
        foreach ($products as $i => $p) {
            $barcodeStr = $p->barcodes->pluck('barcode')->join('; ');
            $data = [$i + 1, $p->sku, $barcodeStr, $p->name];
            $totalQty = 0;

            foreach ($entities as $e) {
                $qty = 0;
                if (isset($stocks[$p->id])) {
                    $match = $stocks[$p->id]->firstWhere('entity_id', $e->id);
                    $qty = $match ? (float) $match->qty : 0;
                }
                $data[] = $qty;
                $totalQty += $qty;
            }
            $data[] = $totalQty;

            $sheet->fromArray($data, null, "A{$row}");
            // Barcode must be TEXT so Excel doesn't coerce e.g. "0123" to 123
            $sheet->setCellValueExplicit('C' . $row, $barcodeStr, DataType::TYPE_STRING);
            $row++;
        }

        foreach (range('A', $lastCol) as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        $this->info("  📄 Sheet 'Stok per Entitas': " . ($row - 2) . " baris");
    }

    private function exportExpenses(Spreadsheet $spreadsheet): void
    {
        $sheet = $spreadsheet->createSheet();
        $sheet->setTitle('Pengeluaran');

        $headers = ['No', 'Tanggal', 'Deskripsi', 'Kategori', 'Jumlah', 'Alokasi', 'Status', 'Dibuat Oleh'];
        $sheet->fromArray($headers, null, 'A1');
        $this->applyHeaderStyle($sheet, 'A1:H1');

        $expenses = Expense::with(['creator', 'entity'])->orderByDesc('expense_date')->get();

        $row = 2;
        foreach ($expenses as $i => $e) {
            $sheet->fromArray([
                $i + 1,
                \App\Support\Tanggal::fmt($e->expense_date ?? $e->created_at),
                $e->description,
                $e->category ?? '-',
                $e->amount,
                $e->allocation_type ?? '-',
                $e->status ?? '-',
                $e->creator?->name ?? '-',
            ], null, "A{$row}");
            $row++;
        }

        foreach (range('A', 'H') as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        $this->info("  📄 Sheet 'Pengeluaran': " . ($row - 2) . " baris");
    }

    private function exportPayroll(Spreadsheet $spreadsheet): void
    {
        $sheet = $spreadsheet->createSheet();
        $sheet->setTitle('Payroll');

        $headers = ['No', 'Periode', 'Pegawai', 'Gaji Pokok', 'Komisi', 'Potongan Kasbon', 'Potongan Hutang', 'Net Salary', 'Status'];
        $sheet->fromArray($headers, null, 'A1');
        $this->applyHeaderStyle($sheet, 'A1:I1');

        $payrolls = Payroll::with('employee')->orderByDesc('paid_at')->orderByDesc('id')->get();

        $row = 2;
        foreach ($payrolls as $i => $p) {
            $periode = ($p->period_start && $p->period_end && ($p->employee?->isHarian() || $p->daily_breakdown !== null))
                ? $p->period_start->format('d/m/Y') . ' - ' . $p->period_end->format('d/m/Y')
                : $p->period_month;
            $sheet->fromArray([
                $i + 1,
                $periode,
                $p->employee?->name ?? '-',
                $p->base_salary,
                $p->commission_amount,
                $p->kasbon_deduction,
                $p->debt_deduction,
                $p->net_salary,
                $p->status ?? '-',
            ], null, "A{$row}");
            $row++;
        }

        foreach (range('A', 'I') as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        $this->info("  📄 Sheet 'Payroll': " . ($row - 2) . " baris");
    }
}
