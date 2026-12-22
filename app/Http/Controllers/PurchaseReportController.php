<?php

namespace App\Http\Controllers;

use App\Models\Entity;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\Warehouse;
use App\Services\PurchaseReportService as Report;
use App\Support\SimpleXlsx;
use App\Support\Tanggal;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** K206: Laporan Pembelian (Detail, Harian, Rekap per Entitas, Rekap per Supplier): layar, Excel, PDF. */
class PurchaseReportController extends Controller
{
    /** Batas baris barang PDF Detail (~2 bulan); di atas ini dompdf kehabisan memori/waktu. */
    public const PDF_MAX_LINES = 1500;

    public function __construct(private Report $report)
    {
    }

    public function index(Request $request)
    {
        [$tab, $f] = $this->input($request);
        $page = $tab === 'detail' ? $this->report->detail($f)->paginate(20)->withQueryString() : null;

        return view('admin.purchase-report', [
            'tabs' => Report::TABS,
            'tab' => $tab,
            'f' => $f,
            'columns' => Report::COLUMNS[$tab] ?? [],
            'money' => Report::MONEY,
            'page' => $page,
            'bons' => $page ? $this->report->bonBlocks($page->getCollection()) : [],
            'rows' => $page ? [] : $this->report->recap($tab, $f),
            'totals' => $this->report->totals($f),
            'suppliers' => Supplier::withTrashed()->orderBy('name')->get(['id', 'name']),
            'warehouses' => Warehouse::orderBy('name')->get(['id', 'name']),
            'entities' => Entity::where('kind', 'owner')->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function export(Request $request)
    {
        [$tab, $f] = $this->input($request);
        $name = 'laporan-pembelian-' . Str::slug(Report::TABS[$tab]) . '-' . $f['from'] . '-sd-' . $f['to'];

        return $request->query('format') === 'pdf' ? $this->pdf($tab, $f, $name) : $this->xlsx($tab, $f, $name);
    }

    private function xlsx(string $tab, array $f, string $name)
    {
        $path = $tab === 'detail' ? $this->detailXlsx($f) : $this->recapXlsx($tab, $f);

        return response()->download($path, $name . '.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend(true);
    }

    private function recapXlsx(string $tab, array $f): string
    {
        $cols = Report::COLUMNS[$tab];
        $keys = array_keys($cols);
        $styles = [];
        foreach ($keys as $i => $k) {
            if (in_array($k, Report::MONEY, true)) {
                $styles[$i] = SimpleXlsx::ACCOUNTING;
            }
        }
        $xlsx = new SimpleXlsx(Report::TABS[$tab], array_values($cols), $styles);
        $rows = $this->report->recap($tab, $f);
        $rows[] = ['name' => 'TOTAL KESELURUHAN'] + $this->report->totals($f);
        foreach ($rows as $row) {
            $xlsx->addRow(array_map(fn ($k) => $row[$k], $keys));
        }

        return $xlsx->finish();
    }

    private function detailXlsx(array $f): string
    {
        $headers = ['No Transaksi', 'No Faktur', 'Tanggal', 'Entitas', 'Supplier', 'No', 'Kode Item', 'Nama Item', 'Jml', 'Satuan', 'Harga', 'Pot %', 'Total', 'Pot Faktur', 'Pajak', 'Biaya', 'Total Akhir'];
        $styles = [6 => SimpleXlsx::TEXT, 10 => SimpleXlsx::ACCOUNTING];
        foreach ([12, 13, 14, 15, 16] as $i) {
            $styles[$i] = SimpleXlsx::ACCOUNTING;
        }
        $xlsx = new SimpleXlsx('Detail Pembelian', $headers, $styles);

        $this->report->detail($f)->chunk(200, function ($chunk) use ($xlsx) {
            foreach ($this->report->bonBlocks($chunk) as $b) {
                $head = [$b['number'], $b['faktur'], $b['date'], $b['entity'], $b['supplier']];
                foreach ($b['items'] as $i) {
                    $xlsx->addRow([...$head, $i['no'], $i['barcode'], $i['name'], $i['qty'], $i['unit'], $i['price'], $i['disc'], $i['total']]);
                }
                $xlsx->addRow([...$head, null, null, 'SUBTOTAL' . ($b['include'] ? ' (pajak sudah termasuk harga)' : ''), $b['qty'], null, null, null, $b['value'], $b['pot'], $b['pajak'], $b['biaya'], $b['total']]);
            }
        });
        $t = $this->report->totals($f);
        $xlsx->addRow([null, null, null, null, null, null, null, 'TOTAL KESELURUHAN', $t['qty'], null, null, null, $t['value'], $t['pot'], $t['pajak'], $t['biaya'], $t['total']]);

        return $xlsx->finish();
    }

    private function pdf(string $tab, array $f, string $name)
    {
        if ($tab === 'detail' && ($lines = $this->report->lineCount($f)) > self::PDF_MAX_LINES) {
            return redirect()->route('admin.purchase-report', ['tab' => $tab] + $f)->with('error',
                "PDF Detail terlalu besar ($lines baris barang, maksimal " . self::PDF_MAX_LINES . '). Persempit periode/filter, atau pakai Export Excel.');
        }
        set_time_limit(180);

        $used = ['Periode' => Tanggal::fmt($f['from']) . ' s.d. ' . Tanggal::fmt($f['to'])];
        if (($f['no_from'] ?? '') !== '' || ($f['no_to'] ?? '') !== '') {
            $used['No Transaksi'] = ($f['no_from'] ?? '') . ' s.d. ' . ($f['no_to'] ?? '');
        }
        foreach (['supplier_id' => ['Supplier', Supplier::withTrashed()], 'warehouse_id' => ['Gudang', Warehouse::query()], 'entity_id' => ['Entitas', Entity::query()]] as $key => [$label, $query]) {
            if ($f[$key] ?? null) {
                $used[$label] = $query->find($f[$key])?->name ?? '-';
            }
        }
        if ($f['taxed']) {
            $used['Pajak'] = 'Hanya yang kena pajak';
        }

        $pdf = Pdf::loadView('exports.purchase-report-pdf', [
            'tab' => $tab,
            'title' => 'Laporan Pembelian - ' . Report::TABS[$tab],
            'used' => $used,
            'columns' => Report::COLUMNS[$tab] ?? [],
            'money' => Report::MONEY,
            'bons' => $tab === 'detail' ? $this->report->bonBlocks($this->report->detail($f)->get()) : [],
            'rows' => $tab === 'detail' ? [] : $this->report->recap($tab, $f),
            'totals' => $this->report->totals($f),
            'printedAt' => Tanggal::fmtJam(now()),
            'printedBy' => auth()->user()->name,
        ])->setPaper('a4', 'portrait')->setOption('isRemoteEnabled', false)->setOption('defaultFont', 'sans-serif');

        // "Halaman x dari y" hanya bisa lewat canvas dompdf setelah render (counter(pages) CSS tidak didukung)
        $pdf->render();
        $dom = $pdf->getDomPDF();
        $dom->getCanvas()->page_text(500, 815, 'Halaman {PAGE_NUM}/{PAGE_COUNT}', $dom->getFontMetrics()->getFont('sans-serif'), 7);

        return $pdf->download($name . '.pdf');
    }

    /** @return array{0:string,1:array<string,mixed>} tab terpilih + filter yang sudah divalidasi */
    private function input(Request $request): array
    {
        abort_unless(Product::hppRevealedTo($request->user()), 403); // isi laporan = harga beli

        $f = $request->validate([
            'tab' => 'nullable|in:' . implode(',', array_keys(Report::TABS)),
            'from' => 'nullable|date', 'to' => 'nullable|date',
            'no_from' => 'nullable|string|max:40', 'no_to' => 'nullable|string|max:40',
            'supplier_id' => 'nullable|integer', 'warehouse_id' => 'nullable|integer', 'entity_id' => 'nullable|integer',
            'taxed' => 'nullable|boolean',
        ]);
        $tab = $f['tab'] ?? 'detail';
        unset($f['tab']);
        $f['from'] = date('Y-m-d', strtotime($f['from'] ?? now()->startOfMonth()->toDateString()));
        $f['to'] = date('Y-m-d', strtotime($f['to'] ?? now()->toDateString()));
        $f['taxed'] = (bool) ($f['taxed'] ?? false);

        return [$tab, $f];
    }
}
