<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Warehouse;
use App\Services\EntityMutationReportService;
use App\Support\CsvExcel;
use App\Support\EntityReportXlsx;
use App\Support\Tanggal;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** K95f: Laporan Mutasi per Entitas (+ bagian ABC) dengan ekspor Excel/CSV. */
class EntityReportController extends Controller
{
    public function __construct(private EntityMutationReportService $service)
    {
    }

    public function index(Request $request): JsonResponse
    {
        [$filters, $custom, $perPage, $pages] = $this->filters($request);

        return response()->json([
            'filters' => $filters,
            'entities' => $this->service->orderedEntities()->map(fn ($e) => ['id' => $e->id, 'name' => $e->name])->values(),
            'warehouses' => Warehouse::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'mutation' => $this->service->paginateMutation($this->service->mutation($filters), $perPage, $pages),
            'abc' => $this->service->abc($filters, $custom),
        ]);
    }

    public function export(Request $request): Response
    {
        [$filters, $custom] = $this->filters($request);
        $format = $request->query('format') === 'csv' ? 'csv' : 'xlsx';

        $mutation = $this->service->mutation($filters);
        $abc = $this->service->abc($filters, $custom);

        if ($format === 'csv') {
            $rows = $this->service->flatten($mutation);
            $rows[] = [];
            $rows[] = ['ENTITAS ABC', Tanggal::fmt($filters['from']) . ' s/d ' . Tanggal::fmt($filters['to'])];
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
            $rows[] = ['Saldo kas Modal Awal per kantong', 'Saldo kas'];
            foreach ($abc['modal_awal']['pools'] ?? [] as $p) {
                $rows[] = [$p['name'], $p['cash']];
            }
            $rows[] = ['Total Modal Awal', $abc['modal_awal']['total'] ?? 0];

            // K146: `;` + BOM + angka polos untuk Excel Indonesia (Csv writer PhpSpreadsheet memakai `,` dan mengutip semua sel).
            return response()->streamDownload(function () use ($rows) {
                echo CsvExcel::BOM;
                foreach ($rows as $r) {
                    echo CsvExcel::line($r);
                }
            }, 'laporan_mutasi_entitas_' . $filters['from'] . '_' . $filters['to'] . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
        }

        $xlsx = EntityReportXlsx::open('Mutasi per Entitas');
        foreach ($mutation['sections'] ?? [] as $s) {
            foreach ($s['buckets'] as $b) {
                foreach ($b['rows'] as $r) {
                    $xlsx->addMutationRow([
                        $s['entity']['name'], $b['label'], $r['sku'], $r['name'],
                        $r['in_qty'], $r['in_val'], $r['sale_qty'], $r['out_qty'], $r['out_val'], $r['end_qty'], $r['end_val'],
                    ]);
                }
            }
            $t = $s['total'];
            $xlsx->addMutationRow([
                'Subtotal ' . $s['entity']['name'], '', '', '',
                $t['in_qty'], $t['in_val'], $t['sale_qty'], $t['out_qty'], $t['out_val'], $t['end_qty'], $t['end_val'],
            ], true);
        }

        $xlsx->addBlankRow();
        $xlsx->addSectionHeader(['ENTITAS ABC', Tanggal::fmt($filters['from']) . ' s/d ' . Tanggal::fmt($filters['to'])]);
        $xlsx->addSummaryRow('Kas masuk penjualan (tunai)', $abc['kas']['cash']);
        $xlsx->addSummaryRow('Kas masuk penjualan (bank/QRIS/debit)', $abc['kas']['bank']);
        $xlsx->addSummaryRow('Uang dikembalikan (retur, tunai)', $abc['kas']['refund_cash'] ?? 0);
        $xlsx->addSummaryRow('Uang dikembalikan (retur, bank)', $abc['kas']['refund_bank'] ?? 0);
        $xlsx->addSummaryRow('Kas masuk bersih (setelah retur)', $abc['kas']['net_total'] ?? 0, true);
        $xlsx->addSummaryRow('Pendapatan jasa', $abc['jasa']['total'], true);
        foreach ($abc['jasa']['allocation'] ?? [] as $a) {
            $xlsx->addSummaryRow('Alokasi jasa ' . $a['name'] . ' (' . $a['percent'] . '%)', $a['amount']);
        }
        $xlsx->addSectionHeader(['Utang-piutang ABC', 'Saldo awal', 'Bertambah', 'Berkurang', 'Saldo akhir']);
        foreach ($abc['intercompany'] as $i) {
            $xlsx->addIntercompanyRow($i['name'], (float) $i['opening'], (float) $i['increase'], (float) $i['decrease'], (float) $i['closing']);
        }
        $xlsx->addSectionHeader(['Saldo kas Modal Awal per kantong', 'Saldo kas']);
        foreach ($abc['modal_awal']['pools'] ?? [] as $p) {
            $xlsx->addSummaryRow($p['name'], $p['cash']);
        }
        $xlsx->addSummaryRow('Total Modal Awal', $abc['modal_awal']['total'] ?? 0, true);

        $path = $xlsx->finish();
        $name = 'laporan_mutasi_entitas_' . $filters['from'] . '_' . $filters['to'] . '.xlsx';

        return response()->download($path, $name, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend(true);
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
            'per_page' => 'nullable|integer|in:25,50,100',
            'pages' => 'nullable|array',
            'pages.*' => 'nullable|integer|min:1',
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
        $perPage = (int) ($v['per_page'] ?? 25);
        $pages = $v['pages'] ?? [];

        return [$filters, $custom, $perPage, $pages];
    }
}
