@php $seesCost = \App\Models\Product::hppVisibleTo(auth()->user()); @endphp {{-- K214 --}}
@include('partials.head', ['title' => 'Barang Rusak (Retur) - Bengkel Pro'])
<body class="h-full bg-slate-50 flex overflow-hidden">

    @include('partials.sidebar-universal', ['active' => 'barang-rusak'])

    <main class="flex-1 flex flex-col min-w-0 overflow-y-auto">
        @include('partials.header-warehouse', ['title' => 'Barang Rusak (Retur)'])

        <div class="p-4 sm:p-8 space-y-4 shrink-0">
            <p class="text-slate-500 text-sm">Dua sumber barang di halaman ini. Barang Rusak (Void): barang dari void bon penjualan yang ditandai Rusak; tidak kembali ke stok dan menunggu diretur ke supplier atau dibuang. Retur dari Bon: barang yang diretur lewat tombol Retur di Penerimaan Barang; hanya untuk dilihat.</p>

            {{-- K225 --}}
            <div class="flex flex-wrap gap-2" role="tablist">
                <button type="button" role="tab" id="tab-void" aria-selected="true" class="px-4 py-2 rounded-lg text-xs font-bold border-2 border-emerald-600 bg-emerald-50 text-emerald-800 cursor-pointer">Barang Rusak (Void)</button>
                <button type="button" role="tab" id="tab-retur" aria-selected="false" class="px-4 py-2 rounded-lg text-xs font-bold border-2 border-slate-200 text-slate-500 cursor-pointer">Retur dari Bon</button>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3" id="br-cards"></div>

            <div class="bg-white border border-slate-100 rounded-2xl p-4 flex flex-wrap items-end gap-3">
                <label id="f-status-wrap" class="text-[10px] font-bold text-slate-400 uppercase">Status
                    <select id="f-status" class="block mt-1 bg-[#EFF2F6] rounded-lg px-3 py-2 text-sm text-slate-700">
                        <option value="">Semua</option>
                        <option value="menunggu_retur" selected>Menunggu Retur</option>
                        <option value="diretur">Diretur</option>
                        <option value="dibuang">Dibuang</option>
                    </select></label>
                <label class="text-[10px] font-bold text-slate-400 uppercase">Dari
                    <input type="date" id="f-from" class="block mt-1 bg-[#EFF2F6] rounded-lg px-3 py-2 text-sm text-slate-700"></label>
                <label class="text-[10px] font-bold text-slate-400 uppercase">Sampai
                    <input type="date" id="f-to" class="block mt-1 bg-[#EFF2F6] rounded-lg px-3 py-2 text-sm text-slate-700"></label>
                <label class="text-[10px] font-bold text-slate-400 uppercase">Supplier
                    <select id="f-supplier" data-searchable class="block mt-1 bg-[#EFF2F6] rounded-lg px-3 py-2 text-sm text-slate-700 max-w-[180px]"><option value="">Semua</option></select></label>
                <label class="text-[10px] font-bold text-slate-400 uppercase">Produk / No. Bon
                    <input type="search" id="f-q" placeholder="Cari..." class="block mt-1 bg-[#EFF2F6] rounded-lg px-3 py-2 text-sm text-slate-700"></label>
                <button type="button" id="btn-filter" class="px-4 py-2 rounded-lg bg-slate-800 text-white text-xs font-bold">Terapkan</button>
                <div id="br-actions" class="ml-auto flex gap-2">
                    <button type="button" id="btn-retur" class="px-4 py-2 rounded-lg bg-emerald-600 text-white text-xs font-bold disabled:opacity-40" disabled>Retur ke Supplier</button>
                    <button type="button" id="btn-buang" class="px-4 py-2 rounded-lg bg-rose-600 text-white text-xs font-bold disabled:opacity-40" disabled>Buang (Tidak Bisa Diretur)</button>
                </div>
            </div>

            <div id="pane-void" class="space-y-4">
            <div class="bg-white border border-slate-100 rounded-2xl overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="bg-slate-50 text-[10px] uppercase text-slate-400 font-bold">
                        <tr>
                            <th class="p-3 w-8"><input type="checkbox" id="chk-all"></th>
                            <th class="p-3 text-left">Tanggal</th><th class="p-3 text-left">Bon</th><th class="p-3 text-left">Produk</th>
                            <th class="p-3 text-left">Gudang</th><th class="p-3 text-left">Supplier</th>
                            <th class="p-3 text-right">Qty</th>@if($seesCost)<th class="p-3 text-right">HPP</th><th class="p-3 text-right">Nilai</th>@endif
                            <th class="p-3 text-left">Status</th><th class="p-3 text-left">Keterangan</th>
                        </tr>
                    </thead>
                    <tbody id="br-body" class="divide-y divide-slate-50"></tbody>
                </table>
            </div>
            <div class="flex items-center justify-between text-xs text-slate-500">
                <span id="br-info"></span>
                <span><button type="button" id="pg-prev" class="px-3 py-1 rounded bg-white border">Sebelumnya</button>
                    <button type="button" id="pg-next" class="px-3 py-1 rounded bg-white border">Berikutnya</button></span>
            </div>
            </div>

            <div id="pane-retur" class="space-y-4 hidden">
                <div class="bg-white border border-slate-100 rounded-2xl overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead class="bg-slate-50 text-[10px] uppercase text-slate-400 font-bold">
                            <tr>
                                <th class="p-3 text-left">Tanggal</th><th class="p-3 text-left">No. Bon</th><th class="p-3 text-left">Produk</th>
                                <th class="p-3 text-left">Gudang</th><th class="p-3 text-left">Supplier</th>
                                <th class="p-3 text-right">Jumlah</th>@if($seesCost)<th class="p-3 text-right" title="Nilai barang yang diretur (jumlah x modal bon), belum termasuk PPN">Nilai</th>@endif
                                <th class="p-3 text-left">Alasan</th><th class="p-3 text-left">Pengguna</th>
                            </tr>
                        </thead>
                        <tbody id="rt-body" class="divide-y divide-slate-50"></tbody>
                    </table>
                </div>
                <div class="flex items-center justify-between text-xs text-slate-500">
                    <span id="rt-info"></span>
                    <span><button type="button" id="rt-prev" class="px-3 py-1 rounded bg-white border">Sebelumnya</button>
                        <button type="button" id="rt-next" class="px-3 py-1 rounded bg-white border">Berikutnya</button></span>
                </div>
            </div>
        </div>
    </main>

    @include('partials.footer-scripts')
    <script>
        const SEES_COST = @json($seesCost);
        const rp = v => 'Rp ' + new Intl.NumberFormat('id-ID').format(Math.round(v || 0));
        const qtyFmt = v => new Intl.NumberFormat('id-ID', { maximumFractionDigits: 4 }).format(v || 0);
        const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
        const dmy = d => d ? String(d).slice(0, 10).split('-').reverse().join('/') : '-';
        const LABEL = { menunggu_retur: ['Menunggu Retur', 'bg-amber-100 text-amber-700'], diretur: ['Diretur', 'bg-emerald-100 text-emerald-700'], dibuang: ['Dibuang', 'bg-slate-200 text-slate-600'] };
        let rows = [], page = 1, last = 1, suppliers = [];
        const $ = id => document.getElementById(id);

        async function load() {
            const p = new URLSearchParams({ page });
            [['status', 'f-status'], ['from', 'f-from'], ['to', 'f-to'], ['supplier_id', 'f-supplier'], ['q', 'f-q']].forEach(([k, id]) => { if ($(id).value) p.set(k, $(id).value); });
            const res = await fetch('/api/warehouse/damaged-items?' + p);
            const j = await res.json();
            if (!res.ok) { SwalError('Gagal', j.message || 'Gagal memuat data.'); return; }
            last = j.meta.last_page;
            if (page > last) { page = last; return load(); } // K225: filter berubah saat berada di halaman belakang
            rows = j.data;
            if (!suppliers.length) {
                suppliers = j.suppliers;
                $('f-supplier').innerHTML = '<option value="">Semua</option>' + suppliers.map(s => `<option value="${s.id}">${esc(s.name)}</option>`).join('');
            }
            $('br-cards').innerHTML = Object.entries(LABEL).map(([k, [t, c]]) => {
                const x = j.totals[k];
                return `<div class="bg-white border border-slate-100 rounded-2xl p-4"><span class="text-[10px] font-bold uppercase px-2 py-0.5 rounded ${c}">${t}</span>
                    ${SEES_COST ? `<p class="text-xl font-extrabold text-slate-800 mt-2">${rp(x.value)}</p>` : ''}
                    <p class="text-xs text-slate-400">${qtyFmt(x.qty)} unit &middot; ${x.count} baris</p></div>`;
            }).join('');
            $('br-body').innerHTML = rows.length ? rows.map(r => {
                const [t, c] = LABEL[r.status];
                const ket = r.status === 'diretur' ? `Diretur ke ${esc(r.resolved_supplier?.name || '-')} ${dmy(r.resolved_at)}` : r.status === 'dibuang' ? `Dibuang ${dmy(r.resolved_at)}` : '';
                return `<tr><td class="p-3">${r.status === 'menunggu_retur' ? `<input type="checkbox" class="chk" value="${r.id}">` : ''}</td>
                    <td class="p-3 whitespace-nowrap text-slate-500">${dmy(r.created_at)}</td>
                    <td class="p-3 font-mono font-bold text-slate-700">${esc(r.invoice_number)}</td>
                    <td class="p-3 text-slate-800">${esc(r.product?.name)}<div class="text-[10px] text-slate-400">${esc(r.product?.sku)}</div></td>
                    <td class="p-3 text-slate-500">${esc(r.warehouse?.name || '-')}</td>
                    <td class="p-3 text-slate-500">${esc(r.supplier?.name || '-')}</td>
                    <td class="p-3 text-right font-bold">${qtyFmt(r.quantity)}</td>
                    ${SEES_COST ? `<td class="p-3 text-right text-slate-500">${rp(r.unit_cost)}</td>
                    <td class="p-3 text-right font-bold">${rp(r.total_cost)}</td>` : ''}
                    <td class="p-3"><span class="text-[10px] font-bold uppercase px-2 py-0.5 rounded ${c}">${t}</span></td>
                    <td class="p-3 text-xs text-slate-500">${ket}${r.note ? `<div class="italic">${esc(r.note)}</div>` : ''}</td></tr>`;
            }).join('') : '<tr><td colspan="11" class="p-6 text-center text-slate-400">Tidak ada barang rusak untuk filter ini.</td></tr>';
            $('br-info').textContent = `Halaman ${j.meta.current_page} dari ${last} (${j.meta.total} baris)`;
            $('chk-all').checked = false; sync();
        }

        const picked = () => [...document.querySelectorAll('.chk:checked')].map(c => +c.value);
        function sync() { const n = picked().length; $('btn-retur').disabled = $('btn-buang').disabled = !n; }
        document.addEventListener('change', e => {
            if (e.target.id === 'chk-all') document.querySelectorAll('.chk').forEach(c => c.checked = e.target.checked);
            if (e.target.id === 'chk-all' || e.target.classList.contains('chk')) sync();
        });

        async function send(url, body) {
            const res = await fetch(url, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body) });
            const j = await res.json().catch(() => ({}));
            if (!res.ok) { SwalError('Gagal', j.message || 'Gagal menyimpan.'); return; }
            SwalToast(j.message, 'success'); load();
        }

        $('btn-retur').onclick = async () => {
            const ids = picked(); const first = rows.find(r => r.id === ids[0]);
            const today = new Date().toISOString().slice(0, 10);
            const r = await Swal.fire({
                title: `Retur ${ids.length} baris ke supplier`,
                html: `<div class="text-left space-y-2 text-sm">
                    <label>Supplier<select id="sw-sup" class="swal2-input" style="margin:4px 0;width:100%">${suppliers.map(s => `<option value="${s.id}" ${s.id === first?.supplier_id ? 'selected' : ''}>${esc(s.name)}</option>`).join('')}</select></label>
                    <label>Tanggal<input id="sw-date" type="date" class="swal2-input" style="margin:4px 0;width:100%" value="${today}"></label>
                    <label>Catatan<input id="sw-note" class="swal2-input" style="margin:4px 0;width:100%" maxlength="500"></label></div>`,
                showCancelButton: true, confirmButtonText: 'Retur', cancelButtonText: 'Batal', confirmButtonColor: '#10b981',
                preConfirm: () => ({ supplier_id: +$('sw-sup').value, date: $('sw-date').value, note: $('sw-note').value }),
            });
            if (r.isConfirmed) send('/api/warehouse/damaged-items/retur', { ids, ...r.value });
        };
        $('btn-buang').onclick = async () => {
            const ids = picked();
            const r = await Swal.fire({
                title: `Buang ${ids.length} baris?`, text: 'Nilainya dibukukan sebagai Beban Barang Rusak dan tidak bisa diretur lagi.',
                input: 'text', inputPlaceholder: 'Catatan (opsional)', showCancelButton: true, confirmButtonText: 'Buang', cancelButtonText: 'Batal', confirmButtonColor: '#e11d48',
            });
            if (r.isConfirmed) send('/api/warehouse/damaged-items/buang', { ids, note: r.value || null });
        };
        // K225: tab "Retur dari Bon" (hanya baca); tiap tab menulis ke elemennya sendiri.
        let tab = 'void', rtPage = 1, rtLast = 1, rtSeq = 0;
        async function loadReturns() {
            const seq = ++rtSeq;
            const p = new URLSearchParams({ page: rtPage });
            [['from', 'f-from'], ['to', 'f-to'], ['supplier_id', 'f-supplier'], ['q', 'f-q']].forEach(([k, id]) => { if ($(id).value) p.set(k, $(id).value); });
            const res = await fetch('/api/warehouse/damaged-items/retur-bon?' + p);
            const j = await res.json();
            if (seq !== rtSeq) return;
            if (!res.ok) { SwalError('Gagal', j.message || 'Gagal memuat data.'); return; }
            rtLast = j.meta.last_page;
            if (rtPage > rtLast) { rtPage = rtLast; return loadReturns(); }
            $('rt-body').innerHTML = j.data.length ? j.data.map(r => `<tr>
                    <td class="p-3 whitespace-nowrap text-slate-500">${dmy(r.return_date)}</td>
                    <td class="p-3 font-mono font-bold text-slate-700">${esc(r.receipt_number || '-')}</td>
                    <td class="p-3 text-slate-800">${esc(r.product_name)}<div class="text-[10px] text-slate-400">${esc(r.sku)}</div></td>
                    <td class="p-3 text-slate-500">${esc(r.warehouse || '-')}</td>
                    <td class="p-3 text-slate-500">${esc(r.supplier || '-')}</td>
                    <td class="p-3 text-right font-bold whitespace-nowrap">${qtyFmt(r.quantity)} ${esc(r.base_unit)}</td>
                    ${SEES_COST ? `<td class="p-3 text-right font-bold whitespace-nowrap">${rp(r.value)}</td>` : ''}
                    <td class="p-3 text-xs text-slate-500"><div class="min-w-[12rem] max-w-xs break-words">${esc(r.reason || '-')}</div></td>
                    <td class="p-3 text-slate-500">${esc(r.user_name || '-')}</td></tr>`).join('')
                : `<tr><td colspan="${SEES_COST ? 9 : 8}" class="p-6 text-center text-slate-400">Tidak ada retur dari bon untuk filter ini.</td></tr>`;
            $('rt-info').textContent = `Halaman ${j.meta.current_page} dari ${rtLast} (${j.meta.total} baris)`;
        }

        const reload = () => tab === 'void' ? load() : loadReturns();
        function setTab(name) {
            tab = name; page = 1; rtPage = 1;
            ['void', 'retur'].forEach(t => {
                const on = t === name, b = $('tab-' + t);
                b.setAttribute('aria-selected', on);
                ['border-emerald-600', 'bg-emerald-50', 'text-emerald-800'].forEach(c => b.classList.toggle(c, on));
                ['border-slate-200', 'text-slate-500'].forEach(c => b.classList.toggle(c, !on));
                $('pane-' + t).classList.toggle('hidden', !on);
            });
            ['br-cards', 'f-status-wrap', 'br-actions'].forEach(id => $(id).classList.toggle('hidden', name !== 'void'));
            reload();
        }
        $('tab-void').onclick = () => setTab('void');
        $('tab-retur').onclick = () => setTab('retur');
        $('rt-prev').onclick = () => { if (rtPage > 1) { rtPage--; loadReturns(); } };
        $('rt-next').onclick = () => { if (rtPage < rtLast) { rtPage++; loadReturns(); } };
        $('btn-filter').onclick = () => { page = 1; rtPage = 1; reload(); };
        $('pg-prev').onclick = () => { if (page > 1) { page--; load(); } };
        $('pg-next').onclick = () => { if (page < last) { page++; load(); } };
        document.addEventListener('DOMContentLoaded', load);
    </script>
</body>
</html>
