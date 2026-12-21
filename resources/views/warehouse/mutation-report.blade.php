@include('partials.head', ['title' => 'Laporan Mutasi Stok - Bengkel Pro'])
@php
    // K205: angka tampil gaya Indonesia (1.234,5); qty boleh pecahan jadi nol di belakang koma dibuang.
    $num = fn ($v) => rtrim(rtrim(number_format((float) $v, 4, ',', '.'), '0'), ',');
    $rupiah = fn ($v) => $v === null ? '-' : number_format((float) $v, 0, ',', '.');
    $isTransfer = $tab === 'transfer';
    $hasNo = $tab !== 'opname';
    $query = array_filter($f, fn ($v) => $v !== null && $v !== '');
    $selectCls = 'block mt-1 w-full sm:w-44 bg-[#EFF2F6] rounded-lg px-3 py-2 text-sm text-slate-700';
    $inputCls = 'block mt-1 bg-[#EFF2F6] rounded-lg px-3 py-2 text-sm text-slate-700';
@endphp
<body class="h-full bg-slate-50 flex overflow-hidden">
<style>
    @media print {
        aside, header, [data-sidebar-toggle], [data-sidebar-backdrop], .no-print { display: none !important; }
        html, body, main { height: auto !important; overflow: visible !important; }
        .print-table { overflow: visible !important; }
    }
</style>

    @include('partials.sidebar-universal', ['active' => 'mutation-report'])

    <main class="flex-1 flex flex-col min-w-0 overflow-y-auto">
        @include('partials.header-warehouse', ['title' => 'Laporan Mutasi Stok'])

        <div class="p-4 sm:p-8 space-y-4 shrink-0">
            <p class="text-slate-500 text-sm no-print">
                Riwayat barang masuk, keluar, transfer antar gudang, dan stock opname, satu baris per barang.
                Item Masuk di sini = dokumen Item Masuk tanpa faktur; faktur dari Penerimaan Barang tidak ikut.
            </p>

            <div class="flex flex-wrap gap-2 no-print">
                @foreach($tabs as $key => $label)
                    <a href="{{ route('warehouse.mutation-report', ['tab' => $key]) }}" data-tab="{{ $key }}"
                       class="px-4 py-2 rounded-lg text-xs font-bold border-2 transition-all {{ $key === $tab ? 'border-emerald-600 bg-emerald-50 text-emerald-800' : 'border-slate-200 text-slate-500 hover:border-slate-300' }}">{{ $label }}</a>
                @endforeach
            </div>

            <form method="GET" action="{{ route('warehouse.mutation-report') }}" class="bg-white border border-slate-100 rounded-2xl p-4 flex flex-wrap items-end gap-3 no-print">
                <input type="hidden" name="tab" value="{{ $tab }}">
                <label class="text-[10px] font-bold text-slate-400 uppercase">Periode Dari
                    <input type="date" name="from" value="{{ $f['from'] ?? '' }}" class="{{ $inputCls }}"></label>
                <label class="text-[10px] font-bold text-slate-400 uppercase">s.d. Tanggal
                    <input type="date" name="to" value="{{ $f['to'] ?? '' }}" class="{{ $inputCls }}"></label>
                @if($hasNo)
                    <label class="text-[10px] font-bold text-slate-400 uppercase">No Transaksi Dari
                        <input type="text" name="no_from" value="{{ $f['no_from'] ?? '' }}" maxlength="40" placeholder="mis. MSK-20261221-001" class="{{ $inputCls }} w-48"></label>
                    <label class="text-[10px] font-bold text-slate-400 uppercase">s.d. No Transaksi
                        <input type="text" name="no_to" value="{{ $f['no_to'] ?? '' }}" maxlength="40" class="{{ $inputCls }} w-48"></label>
                @endif
                <label class="text-[10px] font-bold text-slate-400 uppercase">{{ $isTransfer ? 'Gudang Asal' : 'Gudang' }}
                    <select name="warehouse_id" data-searchable data-placeholder="Semua Gudang" class="{{ $selectCls }}">
                        <option value="">Semua Gudang</option>
                        @foreach($warehouses as $w)
                            <option value="{{ $w->id }}" @selected((int) ($f['warehouse_id'] ?? 0) === $w->id)>{{ $w->name }}</option>
                        @endforeach
                    </select></label>
                @if($isTransfer)
                    <label class="text-[10px] font-bold text-slate-400 uppercase">Gudang Tujuan
                        <select name="to_warehouse_id" data-searchable data-placeholder="Semua Gudang" class="{{ $selectCls }}">
                            <option value="">Semua Gudang</option>
                            @foreach($warehouses as $w)
                                <option value="{{ $w->id }}" @selected((int) ($f['to_warehouse_id'] ?? 0) === $w->id)>{{ $w->name }}</option>
                            @endforeach
                        </select></label>
                @endif
                <label class="text-[10px] font-bold text-slate-400 uppercase">Jenis
                    <select name="category_id" data-searchable data-placeholder="Semua Jenis" class="{{ $selectCls }}">
                        <option value="">Semua Jenis</option>
                        @foreach($categories as $c)
                            <option value="{{ $c->id }}" @selected((int) ($f['category_id'] ?? 0) === $c->id)>{{ $c->name }}</option>
                        @endforeach
                    </select></label>
                <label class="text-[10px] font-bold text-slate-400 uppercase">Merek
                    <select name="brand_id" data-searchable data-placeholder="Semua Merek" class="{{ $selectCls }}">
                        <option value="">Semua Merek</option>
                        @foreach($brands as $b)
                            <option value="{{ $b->id }}" @selected((int) ($f['brand_id'] ?? 0) === $b->id)>{{ $b->name }}</option>
                        @endforeach
                    </select></label>
                <button type="submit" class="px-4 py-2 rounded-lg bg-slate-800 text-white text-xs font-bold">Terapkan</button>
                <a href="{{ route('warehouse.mutation-report', ['tab' => $tab]) }}" class="px-4 py-2 rounded-lg border border-slate-200 text-slate-600 text-xs font-bold">Atur Ulang</a>
                <div class="ml-auto flex flex-wrap gap-2">
                    @if($hppLocked)
                        <button type="button" onclick="window.HppAccess.promptUnlock().then(ok => ok && location.reload())"
                            class="px-4 py-2 rounded-lg border border-slate-200 text-slate-600 text-xs font-bold">Tampilkan HPP</button>
                    @endif
                    <button type="button" onclick="window.print()" class="px-4 py-2 rounded-lg border border-slate-200 text-slate-600 text-xs font-bold">Cetak</button>
                    <a href="{{ route('warehouse.mutation-report.export', $query + ['tab' => $tab]) }}" id="mutation-export"
                       class="px-4 py-2 rounded-lg bg-emerald-600 text-white text-xs font-bold">Export Excel</a>
                </div>
            </form>

            <div class="bg-white border border-slate-100 rounded-2xl overflow-x-auto print-table">
                <h2 class="hidden print:block px-4 pt-4 font-extrabold text-slate-800">Laporan {{ $tabs[$tab] }}</h2>
                <table class="w-full text-sm" id="mutation-table">
                    <thead class="bg-slate-50 text-[10px] uppercase text-slate-400 font-bold">
                        <tr>
                            @foreach($columns as $key => $label)
                                <th class="px-3 py-3 whitespace-nowrap {{ in_array($key, $numeric, true) ? 'text-right' : 'text-left' }}">{{ $label }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-50">
                        @forelse($rows as $row)
                            <tr>
                                @foreach($columns as $key => $label)
                                    @if($key === 'barcode')
                                        <td class="px-3 py-2 font-mono barcode-text barcode-dense">{{ $row[$key] !== '' ? $row[$key] : '-' }}</td>
                                    @elseif($key === 'hpp')
                                        <td class="px-3 py-2 text-right whitespace-nowrap">{{ $rupiah($row[$key] ?? null) }}</td>
                                    @elseif(in_array($key, $numeric, true))
                                        <td class="px-3 py-2 text-right whitespace-nowrap {{ $key === 'diff' && $row[$key] < 0 ? 'text-rose-600 font-bold' : '' }}">{{ $num($row[$key]) }}</td>
                                    @else
                                        <td class="px-3 py-2 {{ in_array($key, ['at', 'number'], true) ? 'whitespace-nowrap' : '' }}">{{ ($row[$key] ?? '') !== '' ? $row[$key] : '-' }}</td>
                                    @endif
                                @endforeach
                            </tr>
                        @empty
                            <tr><td colspan="{{ count($columns) }}" class="px-3 py-8 text-center text-slate-400">Tidak ada data untuk filter ini.</td></tr>
                        @endforelse
                    </tbody>
                    @if($rows)
                        <tfoot class="bg-slate-50 font-extrabold text-slate-800">
                            <tr id="mutation-total">
                                @foreach($columns as $key => $label)
                                    <td class="px-3 py-3 {{ in_array($key, $numeric, true) ? 'text-right whitespace-nowrap' : '' }}">
                                        @if($key === $totalKey){{ $num($total) }}@elseif($key === 'name')TOTAL (semua baris sesuai filter)@endif
                                    </td>
                                @endforeach
                            </tr>
                        </tfoot>
                    @endif
                </table>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-2 text-xs text-slate-500 no-print">
                <span>{{ $page->total() }} baris @if($page->hasPages())· halaman {{ $page->currentPage() }} dari {{ $page->lastPage() }}@endif</span>
                @if($page->hasPages())
                    <span class="flex gap-2">
                        @if($page->previousPageUrl())<a href="{{ $page->previousPageUrl() }}" class="px-3 py-1.5 rounded-lg border border-slate-200 font-bold">&laquo; Sebelumnya</a>@endif
                        @if($page->nextPageUrl())<a href="{{ $page->nextPageUrl() }}" class="px-3 py-1.5 rounded-lg border border-slate-200 font-bold">Berikutnya &raquo;</a>@endif
                    </span>
                @endif
            </div>
        </div>
    </main>

    <script src="{{ asset('js/hpp-toggle.js') }}?v={{ filemtime(public_path('js/hpp-toggle.js')) }}"></script>
</body>
</html>
