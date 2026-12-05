@include('partials.head', ['title' => 'Mutasi per Entitas - Bengkel Pro'])
<body class="h-full bg-slate-50 flex overflow-hidden">

    @include('partials.sidebar-universal', ['active' => 'entity-report'])

    <main class="flex-1 flex flex-col min-w-0 overflow-y-auto">
        @include('partials.header-admin')

        <div class="p-8 space-y-8">
            <div class="flex justify-between items-center flex-wrap gap-3">
                <div>
                    <h2 class="text-2xl font-extrabold text-slate-800 tracking-tight">Laporan Mutasi per Entitas</h2>
                    <p class="text-slate-500 text-sm mt-1">Mutasi stok per pemilik (NPWP), saldo awal, dan posisi Entitas ABC</p>
                </div>
                <div class="flex gap-2">
                    <a id="export-xlsx" href="#" class="px-4 py-2.5 bg-emerald-600 hover:bg-emerald-700 text-white text-sm font-bold rounded-xl transition-all">Excel (.xlsx)</a>
                    <a id="export-csv" href="#" class="px-4 py-2.5 bg-white border border-slate-200 hover:bg-slate-50 text-slate-700 text-sm font-bold rounded-xl transition-all">CSV</a>
                </div>
            </div>

            <div class="bg-white border border-slate-100 rounded-3xl p-6 shadow-sm">
                <div class="grid grid-cols-1 md:grid-cols-3 lg:grid-cols-6 gap-4">
                    <div>
                        <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Dari</label>
                        <input type="date" id="f-from" class="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm focus:outline-none focus:border-emerald-600">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Sampai</label>
                        <input type="date" id="f-to" class="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm focus:outline-none focus:border-emerald-600">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Entitas</label>
                        <select id="f-entity" data-searchable class="w-full px-4 py-2.5 bg-white border border-slate-200 rounded-xl text-sm focus:outline-none focus:border-emerald-600"><option value="">Semua</option></select>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Gudang</label>
                        <select id="f-warehouse" data-searchable class="w-full px-4 py-2.5 bg-white border border-slate-200 rounded-xl text-sm focus:outline-none focus:border-emerald-600"><option value="">Semua</option></select>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Cari Barang</label>
                        <input type="text" id="f-search" placeholder="Nama / SKU..." class="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm focus:outline-none focus:border-emerald-600">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Kelompok</label>
                        <select id="f-group" class="w-full px-4 py-2.5 bg-white border border-slate-200 rounded-xl text-sm focus:outline-none focus:border-emerald-600">
                            <option value="total">Total periode</option>
                            <option value="day">Per hari</option>
                            <option value="month">Per bulan</option>
                            <option value="year">Per tahun</option>
                        </select>
                    </div>
                </div>
                <div class="mt-4">
                    <button id="btn-load" type="button" class="px-5 py-2.5 bg-slate-800 hover:bg-slate-900 text-white text-sm font-bold rounded-xl transition-all">Tampilkan</button>
                </div>
            </div>

            <div id="mutation-area" class="space-y-6"></div>

            <div id="abc-area" class="bg-white border border-slate-100 rounded-3xl p-6 shadow-sm space-y-6">
                <h3 class="text-lg font-extrabold text-slate-800">ENTITAS ABC</h3>
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4" id="abc-kas"></div>
                <div>
                    <div class="flex items-center gap-4 flex-wrap mb-3">
                        <h4 class="font-bold text-slate-700">Pendapatan jasa per pemilik (dibagi rata saat penjualan; alokasi persen hanya berlaku bila pengaturan jasa = tetap di ABC)</h4>
                        <select id="alloc-mode" class="px-3 py-2 bg-white border border-slate-200 rounded-xl text-sm">
                            <option value="rata">Rata ke 3 entitas</option>
                            <option value="custom">Persentase sendiri</option>
                        </select>
                    </div>
                    <div id="alloc-inputs" style="display:none" class="gap-3 flex-wrap mb-3"></div>
                    <div id="abc-jasa" class="overflow-x-auto"></div>
                </div>
                <div>
                    <h4 class="font-bold text-slate-700 mb-3">Posisi utang-piutang ABC (bersih dua arah, termasuk Setoran Tutup Toko)</h4>
                    <div id="abc-ic" class="overflow-x-auto"></div>
                </div>
                <div>
                    <h4 class="font-bold text-slate-700 mb-3">Saldo kas Modal Awal per kantong</h4>
                    <div id="abc-modal" class="overflow-x-auto"></div>
                </div>
            </div>
        </div>
    </main>

    <script>
        const rp = n => new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 }).format(n || 0);
        const qty = n => new Intl.NumberFormat('id-ID', { maximumFractionDigits: 2 }).format(n || 0);
        const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
        const $ = id => document.getElementById(id);

        function params(extra) {
            const p = new URLSearchParams();
            ['from', 'to', 'entity', 'warehouse', 'search', 'group'].forEach(k => {
                const v = $('f-' + k).value;
                if (v) p.set(k === 'entity' ? 'entity_id' : k === 'warehouse' ? 'warehouse_id' : k, v);
            });
            if ($('alloc-mode').value === 'custom') {
                document.querySelectorAll('#alloc-inputs input').forEach(i => p.set('alloc[' + i.dataset.code + ']', i.value || 0));
            }
            if (extra) Object.entries(extra).forEach(([k, v]) => p.set(k, v));
            return p.toString();
        }

        function table(head, body) {
            return '<table class="w-full text-sm"><thead><tr class="text-left text-[11px] uppercase tracking-wider text-slate-400">' +
                head.map((h, i) => `<th class="py-2 px-2 ${i > 0 ? 'text-right' : ''}">${h}</th>`).join('') +
                '</tr></thead><tbody>' + body + '</tbody></table>';
        }

        function renderMutation(m) {
            const area = $('mutation-area');
            if (!m.ready) {
                area.innerHTML = '<div class="bg-white border border-slate-100 rounded-3xl p-6 text-slate-500 text-sm">Data mutasi stok belum tersedia (menunggu pembaruan sistem).</div>';
                return;
            }
            if (!m.sections.length) {
                area.innerHTML = '<div class="bg-white border border-slate-100 rounded-3xl p-6 text-slate-500 text-sm">Tidak ada mutasi pada filter ini.</div>';
                return;
            }
            const head = ['Barang', 'Qty Masuk', 'Nilai Masuk', 'Qty Jual', 'Qty Keluar Lain', 'Nilai Keluar (HPP)', 'Qty Sisa', 'Nilai Sisa'];
            const cells = r => [r.in_qty, r.in_val, r.sale_qty, r.out_qty, r.out_val, r.end_qty, r.end_val]
                .map((v, i) => `<td class="py-2 px-2 text-right">${[1, 4, 6].includes(i) ? rp(v) : qty(v)}</td>`).join('');
            area.innerHTML = m.sections.map(s => {
                const multi = s.buckets.length > 1;
                const body = s.buckets.map(b => {
                    let h = multi || m.group !== 'total' ? `<tr class="bg-slate-50"><td colspan="8" class="py-2 px-2 font-bold text-slate-600">${esc(b.label)}</td></tr>` : '';
                    h += b.rows.map(r => `<tr class="border-t border-slate-50"><td class="py-2 px-2"><span class="text-slate-400 text-xs">${esc(r.sku)}</span> ${esc(r.name)}</td>${cells(r)}</tr>`).join('');
                    if (multi) h += `<tr class="border-t border-slate-200 font-semibold text-slate-600"><td class="py-2 px-2">Subtotal ${esc(b.label)}</td>${cells(b.subtotal)}</tr>`;
                    return h;
                }).join('') + `<tr class="border-t-2 border-slate-300 font-extrabold text-slate-800"><td class="py-2 px-2">Subtotal ${esc(s.entity.name)}</td>${cells(s.total)}</tr>`;
                return `<div class="bg-white border border-slate-100 rounded-3xl p-6 shadow-sm overflow-x-auto"><h3 class="text-lg font-extrabold text-slate-800 mb-3">${esc(s.entity.name)}</h3>${table(head, body)}</div>`;
            }).join('');
        }

        function renderAbc(a) {
            const card = (t, v) => `<div class="bg-slate-50 rounded-2xl p-4"><span class="text-[10px] text-slate-400 font-bold uppercase tracking-wider block">${t}</span><span class="text-lg font-extrabold text-slate-800">Rp ${rp(v)}</span></div>`;
            $('abc-kas').innerHTML = card('Kas masuk penjualan (tunai)', a.kas.cash) + card('Kas masuk (bank / QRIS / debit)', a.kas.bank) + card('Pendapatan jasa', a.jasa.total)
                + card('Uang dikembalikan (retur, tunai)', a.kas.refund_cash) + card('Uang dikembalikan (retur, bank)', a.kas.refund_bank) + card('Kas masuk bersih (setelah retur)', a.kas.net_total);
            const al = a.jasa.allocation || [];
            if (!$('alloc-inputs').children.length && al.length) {
                $('alloc-inputs').innerHTML = al.map(x => `<label class="text-xs text-slate-500">${esc(x.name)} %<input type="number" min="0" max="100" step="0.01" data-code="${esc(x.code)}" value="${(100 / al.length).toFixed(2)}" class="block mt-1 w-28 px-3 py-2 border border-slate-200 rounded-xl text-sm"></label>`).join('');
            }
            $('abc-jasa').innerHTML = table(['Entitas', 'Persen', 'Jasa'], al.map(x => `<tr class="border-t border-slate-50"><td class="py-2 px-2">${esc(x.name)}</td><td class="py-2 px-2 text-right">${qty(x.percent)}%</td><td class="py-2 px-2 text-right">${rp(x.amount)}</td></tr>`).join(''));
            const ic = a.intercompany || [];
            $('abc-ic').innerHTML = ic.length
                ? table(['Pihak (positif = ABC berutang)', 'Saldo Awal', 'Bertambah', 'Berkurang', 'Saldo Akhir'], ic.map(x => `<tr class="border-t border-slate-50"><td class="py-2 px-2">${esc(x.name)}</td><td class="py-2 px-2 text-right">${rp(x.opening)}</td><td class="py-2 px-2 text-right">${rp(x.increase)}</td><td class="py-2 px-2 text-right">${rp(x.decrease)}</td><td class="py-2 px-2 text-right font-bold">${rp(x.closing)}</td></tr>`).join(''))
                : '<p class="text-sm text-slate-500">Belum ada catatan utang-piutang antar entitas.</p>';
            const ma = a.modal_awal || { pools: [], total: 0 };
            $('abc-modal').innerHTML = ma.pools.length
                ? table(['Kantong Modal Awal', 'Saldo kas'], ma.pools.map(p => `<tr class="border-t border-slate-50"><td class="py-2 px-2">${esc(p.name)}</td><td class="py-2 px-2 text-right">${rp(p.cash)}</td></tr>`).join('')
                    + `<tr class="border-t-2 border-slate-300 font-extrabold text-slate-800"><td class="py-2 px-2">Total Modal Awal</td><td class="py-2 px-2 text-right">${rp(ma.total)}</td></tr>`)
                : '<p class="text-sm text-slate-500">Belum ada kantong Modal Awal.</p>';
        }

        function load() {
            const q = params();
            $('export-xlsx').href = '/api/reports/entity-mutation/export?' + q + '&format=xlsx';
            $('export-csv').href = '/api/reports/entity-mutation/export?' + q + '&format=csv';
            fetch('/api/reports/entity-mutation?' + q, { headers: { 'Accept': 'application/json' } })
                .then(r => r.ok ? r.json() : Promise.reject(r))
                .then(d => {
                    if (!$('f-entity').dataset.ready) {
                        $('f-entity').innerHTML += d.entities.map(e => `<option value="${e.id}">${esc(e.name)}</option>`).join('');
                        $('f-warehouse').innerHTML += d.warehouses.map(w => `<option value="${w.id}">${esc(w.name)}</option>`).join('');
                        $('f-entity').dataset.ready = '1';
                    }
                    renderMutation(d.mutation);
                    renderAbc(d.abc);
                })
                .catch(() => { $('mutation-area').innerHTML = '<div class="bg-white rounded-3xl p-6 text-rose-500 text-sm">Gagal memuat laporan</div>'; });
        }

        document.addEventListener('DOMContentLoaded', () => {
            const now = new Date();
            const pad = n => String(n).padStart(2, '0');
            $('f-from').value = `${now.getFullYear()}-${pad(now.getMonth() + 1)}-01`;
            $('f-to').value = `${now.getFullYear()}-${pad(now.getMonth() + 1)}-${pad(now.getDate())}`;
            $('btn-load').addEventListener('click', load);
            $('alloc-mode').addEventListener('change', () => { $('alloc-inputs').style.display = $('alloc-mode').value === 'custom' ? 'flex' : 'none'; load(); });
            $('alloc-inputs').addEventListener('change', load);
            load();
        });
    </script>
@include('partials.footer-scripts')
</body>
</html>
