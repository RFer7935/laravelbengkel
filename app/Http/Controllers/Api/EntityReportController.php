<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Warehouse;
use App\Services\EntityMutationReportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** K95f: Laporan Mutasi per Entitas (+ bagian ABC) dengan ekspor Excel/CSV. */
class EntityReportController extends Controller
{
    public function __construct(private EntityMutationReportService $service)
    {
    }

    public function index(Request $request): JsonResponse
    {
        [$filters, $custom] = $this->filters($request);

        return response()->json([
            'filters' => $filters,
            'entities' => $this->service->orderedEntities()->map(fn ($e) => ['id' => $e->id, 'name' => $e->name])->values(),
            'warehouses' => Warehouse::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'mutation' => $this->service->mutation($filters),
            'abc' => $this->service->abc($filters, $custom),
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        [$filters, $custom] = $this->filters($request);
        $format = $request->query('format') === 'csv' ? 'csv' : 'xlsx';

        $rows = $this->service->flatten($this->service->mutation($filters));
        $abc = $this->service->abc($filters, $custom);
        $rows[] = [];
        $rows[] = ['ENTITAS ABC', \App\Support\Tanggal::fmt($filters['from']) . ' s/d ' . \App\Support\Tanggal::fmt($filters['to'])];
        $rows[] = ['Kas masuk penjualan (tunai)', $abc['kas']['cash']];
        $rows[] = ['Kas masuk penjualan (bank/QRIS/debit)', $abc['kas']['bank']];
        $rows[] = ['Uang dikembalikan (retur, tunai)', $abc['kas']['refund_cash'] ?? 0];
        $rows[] = ['Uang dikembalikan (retur, bank)', $abc['kas']['refund_bank'] ?? 0];
        $rows[] = ['Kas masuk bersih (setelah retur)', $abc['kas']['net_total'] ?? 0];
        $rows[] = ['Pendapatan jasa', $abc['jasa']['total']];
        foreach ($abc['jasa']['allocation'] ?? [] as $a) {
            $rows[] = ['Alokasi jasa ' . $a['name'] . ' (' . $a['percent'] . '%)', $a['amount']];
        }
        $rows[] = ['Utang-piutang ABC', 'Saldo awal', 'Bertambah', 'Berkurang', 'Saldo akhir'];
        foreach ($abc['intercompany'] as $i) {
            $rows[] = [$i['name'], $i['opening'], $i['increase'], $i['decrease'], $i['closing']];
        }

        if ($format === 'csv') {
            // K146: `;` + BOM + angka polos untuk Excel Indonesia (Csv writer PhpSpreadsheet memakai `,` dan mengutip semua sel).
            return response()->streamDownload(function () use ($rows) {
                echo \App\Support\CsvExcel::BOM;
                foreach ($rows as $r) {
                    echo \App\Support\CsvExcel::line($r);
                }
            }, 'laporan_mutasi_entitas_' . $filters['from'] . '_' . $filters['to'] . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
        }

        $sheet = new Spreadsheet();
        $sheet->getActiveSheet()->setTitle('Mutasi per Entitas')->fromArray($rows, null, 'A1');
        $sheet->getActiveSheet()->getStyle('A1:K1')->getFont()->setBold(true);

        $name = 'laporan_mutasi_entitas_' . $filters['from'] . '_' . $filters['to'] . '.xlsx';
        $writer = new Xlsx($sheet);

        return response()->streamDownload(fn () => $writer->save('php://output'), $name, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    private function filters(Request $request): array
    {
        $v = $request->validate([
            'from' => 'nullable|date_format:Y-m-d',
            'to' => 'nullable|date_format:Y-m-d|after_or_equal:from',
            'entity_id' => 'nullable|integer',
            'warehouse_id' => 'nullable|integer',
            'search' => 'nullable|string|max:100',
            'group' => 'nullable|in:total,day,month,year',
            'alloc' => 'nullable|array',
            'alloc.*' => 'nullable|numeric|min:0|max:100',
        ]);

        $filters = [
            'from' => $v['from'] ?? now()->startOfMonth()->toDateString(),
            'to' => $v['to'] ?? now()->toDateString(),
            'entity_id' => $v['entity_id'] ?? null,
            'warehouse_id' => $v['warehouse_id'] ?? null,
            'search' => $v['search'] ?? null,
            'group' => $v['group'] ?? 'total',
        ];

        // alokasi jasa hanya tampilan laporan (tidak dijurnal); kosong = rata ke 3 entitas
        $custom = ! empty($v['alloc']) && array_sum($v['alloc']) > 0 ? array_map('floatval', $v['alloc']) : null;

        return [$filters, $custom];
    }
}
