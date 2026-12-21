<?php

namespace App\Http\Controllers;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\Warehouse;
use App\Services\StockMutationReportService as Report;
use App\Support\SimpleXlsx;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** K205: Laporan Mutasi Stok (Item Masuk, Item Keluar, Transfer Item, Stock Opname): layar paginasi server + ekspor Excel. */
class StockMutationReportController extends Controller
{
    public function __construct(private Report $report)
    {
    }

    public function index(Request $request)
    {
        [$tab, $f] = $this->input($request);
        $withHpp = $this->withHpp($tab);

        $page = $this->report->query($tab, $f)->paginate(50)->withQueryString();
        $rows = $this->report->rows($tab, $page->getCollection(), $withHpp);

        return view('warehouse.mutation-report', [
            'tabs' => Report::TABS,
            'tab' => $tab,
            'f' => $f,
            'columns' => $this->report->columns($tab, $withHpp),
            'numeric' => Report::NUMERIC,
            'totalKey' => $this->report->totalKey($tab),
            'total' => $this->report->total($tab, $f),
            'rows' => $rows,
            'page' => $page,
            'hppLocked' => $this->hasHppColumn($tab) && ! $withHpp && Product::hppRequiresAdminUnlock($request->user()),
            'warehouses' => Warehouse::orderBy('name')->get(['id', 'name']),
            'categories' => Category::orderBy('name')->get(['id', 'name']),
            'brands' => Brand::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function export(Request $request)
    {
        [$tab, $f] = $this->input($request);
        $withHpp = $this->withHpp($tab);
        $cols = $this->report->columns($tab, $withHpp);
        $keys = array_keys($cols);

        // BARCODE = teks, HPP = akuntansi (sama dengan Laporan Stok K164)
        $styles = [];
        foreach ($keys as $i => $k) {
            if ($k === 'barcode') {
                $styles[$i] = SimpleXlsx::TEXT;
            } elseif ($k === 'hpp') {
                $styles[$i] = SimpleXlsx::ACCOUNTING;
            }
        }
        $name = 'laporan-' . Str::slug(Report::TABS[$tab]) . '-' . now()->format('Y-m-d');
        $xlsx = new SimpleXlsx(Report::TABS[$tab], array_values($cols), $styles);

        $this->report->query($tab, $f)->chunk(1000, function ($chunk) use ($xlsx, $tab, $withHpp, $keys) {
            foreach ($this->report->rows($tab, $chunk, $withHpp) as $row) {
                $xlsx->addRow(array_map(fn ($k) => $row[$k] ?? null, $keys));
            }
        });

        $totalKey = $this->report->totalKey($tab);
        $xlsx->addRow(array_map(fn ($k) => $k === $totalKey ? $this->report->total($tab, $f) : ($k === 'name' ? 'TOTAL' : null), $keys));

        return response()->download($xlsx->finish(), $name . '.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend(true);
    }

    /** @return array{0:string,1:array<string,mixed>} tab terpilih + filter yang sudah divalidasi */
    private function input(Request $request): array
    {
        $f = $request->validate([
            'tab' => 'nullable|in:' . implode(',', array_keys(Report::TABS)),
            'from' => 'nullable|date', 'to' => 'nullable|date',
            'no_from' => 'nullable|string|max:40', 'no_to' => 'nullable|string|max:40',
            'warehouse_id' => 'nullable|integer', 'to_warehouse_id' => 'nullable|integer',
            'category_id' => 'nullable|integer', 'brand_id' => 'nullable|integer',
        ]);
        $tab = $f['tab'] ?? 'in';
        unset($f['tab']);

        return [$tab, $f];
    }

    /** Kolom HPP: aturan yang sama dengan Laporan Stok (super admin; kasir/gudang hanya setelah password admin). */
    private function withHpp(string $tab): bool
    {
        return $this->hasHppColumn($tab) && Product::hppRevealedTo(auth()->user());
    }

    private function hasHppColumn(string $tab): bool
    {
        return in_array($tab, ['in', 'out'], true);
    }
}
