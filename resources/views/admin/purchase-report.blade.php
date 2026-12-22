@include('partials.head', ['title' => 'Laporan Pembelian - Bengkel Pro'])
@php
    // K206: angka gaya Indonesia, nol di belakang koma dibuang.
    $num = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, ',', '.'), '0'), ',');
    $query = array_filter($f, fn ($v) => $v !== null && $v !== '' && $v !== false);
    $inputCls = 'block mt-1 bg-[#EFF2F6] rounded-lg px-3 py-2 text-sm text-slate-700';
    $selectCls = $inputCls . ' w-full sm:w-44';
    $labelCls = 'text-[10px] font-bold text-slate-400 uppercase';
@endphp
<body class="h-full bg-slate-50 flex overflow-hidden">
    @include('partials.sidebar-universal', ['active' => 'purchase-report'])

    <main class="flex-1 flex flex-col min-w-0 overflow-y-auto">
        @include('partials.header-admin')

        <div class="p-4 sm:p-8 space-y-4 shrink-0">
            <h1 class="text-lg font-extrabold text-slate-800">Laporan Pembelian</h1>
            @if(session('error'))
                <div class="bg-rose-50 border border-rose-200 text-rose-700 text-sm rounded-xl px-4 py-3" role="alert">{{ session('error') }}</div>
            @endif

            <div class="flex flex-wrap gap-2">
                @foreach($tabs as $key => $label)
                    <a href="{{ route('admin.purchase-report', ['tab' => $key] + $query) }}" data-tab="{{ $key }}"
                       class="px-4 py-2 rounded-lg text-xs font-bold border-2 transition-all {{ $key === $tab ? 'border-emerald-600 bg-emerald-50 text-emerald-800' : 'border-slate-200 text-slate-500 hover:border-slate-300' }}">{{ $label }}</a>
                @endforeach
            </div>

            <form method="GET" action="{{ route('admin.purchase-report') }}" class="bg-white border border-slate-100 rounded-2xl p-4 flex flex-wrap items-end gap-3">
                <input type="hidden" name="tab" value="{{ $tab }}">
                <label class="{{ $labelCls }}">Periode Dari
                    <input type="date" name="from" value="{{ $f['from'] }}" class="{{ $inputCls }}"></label>
                <label class="{{ $labelCls }}">s.d. Tanggal
                    <input type="date" name="to" value="{{ $f['to'] }}" class="{{ $inputCls }}"></label>
                <label class="{{ $labelCls }}">No Transaksi Dari
                    <input type="text" name="no_from" value="{{ $f['no_from'] ?? '' }}" maxlength="40" class="{{ $inputCls }} w-48"></label>
                <label class="{{ $labelCls }}">s.d. No Transaksi
                    <input type="text" name="no_to" value="{{ $f['no_to'] ?? '' }}" maxlength="40" class="{{ $inputCls }} w-48"></label>
                @foreach(['supplier_id' => ['Supplier', $suppliers], 'warehouse_id' => ['Gudang', $warehouses], 'entity_id' => ['Entitas', $entities]] as $name => [$label, $options])
                    <label class="{{ $labelCls }}">{{ $label }}
                        <select name="{{ $name }}" data-searchable data-placeholder="Semua {{ $label }}" class="{{ $selectCls }}">
                            <option value="">Semua {{ $label }}</option>
                            @foreach($options as $o)
                                <option value="{{ $o->id }}" @selected((int) ($f[$name] ?? 0) === $o->id)>{{ $o->name }}</option>
                            @endforeach
                        </select></label>
                @endforeach
                <label class="flex items-center gap-2 py-2 text-xs font-bold text-slate-600">
                    <input type="checkbox" name="taxed" value="1" @checked($f['taxed'])> Hanya tampil yang kena pajak</label>
                <button type="submit" class="px-4 py-2 rounded-lg bg-slate-800 text-white text-xs font-bold">Terapkan</button>
                <a href="{{ route('admin.purchase-report', ['tab' => $tab]) }}" class="px-4 py-2 rounded-lg border border-slate-200 text-slate-600 text-xs font-bold">Atur Ulang</a>
                <div class="ml-auto flex flex-wrap gap-2">
                    <a href="{{ route('admin.purchase-report.export', $query + ['tab' => $tab, 'format' => 'pdf']) }}" class="px-4 py-2 rounded-lg border border-slate-200 text-slate-600 text-xs font-bold">Export PDF</a>
                    <a href="{{ route('admin.purchase-report.export', $query + ['tab' => $tab, 'format' => 'xlsx']) }}" class="px-4 py-2 rounded-lg bg-emerald-600 text-white text-xs font-bold">Export Excel</a>
                </div>
            </form>

            <p class="text-xs text-slate-500">
                Tanggal = tanggal faktur. Bon CBD yang barangnya belum datang ikut dihitung; retur ke supplier tidak mengurangi.
                @if($tab === 'harian') Tunai = pembayaran supplier bertanggal sama dengan atau sebelum tanggal faktur; Kredit = sisanya. @endif
                @if($tab === 'supplier') Total Nilai = jumlah harga barang (sama dengan Rekap di halaman Laporan), sebelum pot faktur, pajak, dan biaya. @endif
            </p>

            @if($tab === 'detail')
                @forelse($bons as $b)
                    <div class="bg-white border border-slate-100 rounded-2xl overflow-hidden" data-bon="{{ $b['number'] }}">
                        <div class="px-4 py-3 flex flex-wrap gap-x-6 gap-y-1 text-xs text-slate-600 bg-slate-50">
                            <span class="font-extrabold text-slate-800">{{ $b['number'] }}@if($b['faktur'] !== '') · Faktur {{ $b['faktur'] }}@endif</span>
                            <span>{{ $b['date'] }}</span>
                            <span>Entitas: {{ $b['entity'] }}</span>
                            <span>Supplier: {{ $b['supplier'] }}</span>
                        </div>
                        <div class="overflow-x-auto">
                            <table class="w-full text-sm">
                                <thead class="text-[10px] uppercase text-slate-400 font-bold">
                                    <tr>
                                        @foreach(['No', 'Kode Item', 'Nama Item', 'Jml', 'Satuan', 'Harga', 'Pot %', 'Total'] as $h)
                                            <th class="px-3 py-2 whitespace-nowrap {{ in_array($h, ['Jml', 'Harga', 'Total'], true) ? 'text-right' : 'text-left' }}">{{ $h }}</th>
                                        @endforeach
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-50">
                                    @foreach($b['items'] as $i)
                                        <tr>
                                            <td class="px-3 py-1.5">{{ $i['no'] }}</td>
                                            <td class="px-3 py-1.5 font-mono barcode-text barcode-dense">{{ $i['barcode'] !== '' ? $i['barcode'] : '-' }}</td>
                                            <td class="px-3 py-1.5">{{ $i['name'] }}</td>
                                            <td class="px-3 py-1.5 text-right">{{ $num($i['qty']) }}</td>
                                            <td class="px-3 py-1.5">{{ $i['unit'] }}</td>
                                            <td class="px-3 py-1.5 text-right whitespace-nowrap">{{ $num($i['price']) }}</td>
                                            <td class="px-3 py-1.5 whitespace-nowrap">{{ $i['disc'] }}</td>
                                            <td class="px-3 py-1.5 text-right whitespace-nowrap">{{ $num($i['total']) }}</td>
                                        </tr>
                                    @endforeach
                                    <tr class="font-bold text-slate-800">
                                        <td colspan="3" class="px-3 py-2 text-right">Subtotal</td>
                                        <td class="px-3 py-2 text-right">{{ $num($b['qty']) }}</td>
                                        <td colspan="3"></td>
                                        <td class="px-3 py-2 text-right whitespace-nowrap">{{ $num($b['value']) }}</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                        <div class="px-4 py-2 border-t border-slate-100 flex flex-wrap justify-end gap-x-6 text-xs text-slate-600">
                            <span>Pot: {{ $num($b['pot']) }}</span>
                            <span>Pajak{{ $b['include'] ? ' (termasuk harga)' : '' }}: {{ $num($b['pajak']) }}</span>
                            <span>Biaya: {{ $num($b['biaya']) }}</span>
                            <span class="font-extrabold text-slate-800">Total Akhir: {{ $num($b['total']) }}</span>
                        </div>
                    </div>
                @empty
                    <div class="bg-white border border-slate-100 rounded-2xl px-3 py-8 text-center text-slate-400 text-sm">Tidak ada data untuk filter ini.</div>
                @endforelse

                <div class="bg-slate-800 text-white rounded-2xl px-4 py-3 flex flex-wrap justify-end gap-x-6 gap-y-1 text-xs" id="grand-total">
                    <span class="font-bold mr-auto">TOTAL KESELURUHAN ({{ $totals['trx'] }} bon)</span>
                    <span>Jml: {{ $num($totals['qty']) }}</span>
                    <span>Pot: {{ $num($totals['pot']) }}</span>
                    <span>Pajak: {{ $num($totals['pajak']) }}</span>
                    <span>Biaya: {{ $num($totals['biaya']) }}</span>
                    <span class="font-extrabold">Total Akhir: {{ $num($totals['total']) }}</span>
                </div>

                @if($page->hasPages())
                    <div class="flex items-center justify-between gap-2 text-xs text-slate-500">
                        <span>Halaman {{ $page->currentPage() }} dari {{ $page->lastPage() }}</span>
                        <span class="flex gap-2">
                            @if($page->previousPageUrl())<a href="{{ $page->previousPageUrl() }}" class="px-3 py-1.5 rounded-lg border border-slate-200 font-bold">&laquo; Sebelumnya</a>@endif
                            @if($page->nextPageUrl())<a href="{{ $page->nextPageUrl() }}" class="px-3 py-1.5 rounded-lg border border-slate-200 font-bold">Berikutnya &raquo;</a>@endif
                        </span>
                    </div>
                @endif
            @else
                <div class="bg-white border border-slate-100 rounded-2xl overflow-x-auto">
                    <table class="w-full text-sm" id="recap-table">
                        <thead class="bg-slate-50 text-[10px] uppercase text-slate-400 font-bold">
                            <tr>
                                @foreach($columns as $key => $label)
                                    <th class="px-3 py-3 whitespace-nowrap {{ $key === 'name' ? 'text-left' : 'text-right' }}">{{ $label }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-50">
                            @forelse($rows as $row)
                                <tr>
                                    @foreach($columns as $key => $label)
                                        <td class="px-3 py-2 {{ $key === 'name' ? '' : 'text-right whitespace-nowrap' }}">{{ $key === 'name' ? $row[$key] : $num($row[$key]) }}</td>
                                    @endforeach
                                </tr>
                            @empty
                                <tr><td colspan="{{ count($columns) }}" class="px-3 py-8 text-center text-slate-400">Tidak ada data untuk filter ini.</td></tr>
                            @endforelse
                        </tbody>
                        <tfoot class="bg-slate-50 font-extrabold text-slate-800">
                            <tr>
                                @foreach($columns as $key => $label)
                                    <td class="px-3 py-3 {{ $key === 'name' ? '' : 'text-right whitespace-nowrap' }}">{{ $key === 'name' ? 'TOTAL KESELURUHAN' : $num($totals[$key]) }}</td>
                                @endforeach
                            </tr>
                        </tfoot>
                    </table>
                </div>
            @endif
        </div>
    </main>

    @include('partials.footer-scripts')
</body>
</html>
