@include('partials.head', ['title' => 'Saldo Kas - Bengkel Pro'])
<body class="h-full bg-slate-50 flex overflow-hidden">

    @include('partials.sidebar-universal', ['active' => 'saldo-kas'])

    <main class="flex-1 flex flex-col min-w-0 overflow-y-auto">
        @include('partials.header-admin')

        <div class="p-8 space-y-8">
            <div>
                <h2 class="text-2xl font-extrabold text-slate-800 tracking-tight">Saldo Kas</h2>
                <p class="text-slate-500 text-sm mt-1">Isi saldo kas awal tiap entitas (atau tambah saldo kas). Dicatat sebagai modal: kas/bank bertambah, Modal bertambah. Saldo ini dipakai Setoran Tutup Toko dan laporan keuangan.</p>
            </div>

            <div class="bg-white border border-slate-100 rounded-3xl shadow-sm overflow-hidden">
                <div class="p-6 border-b border-slate-100"><h3 class="text-lg font-bold text-slate-800">Saldo saat ini per entitas</h3></div>
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[640px] text-sm">
                        <thead class="bg-slate-50 text-[11px] uppercase tracking-wider text-slate-500">
                            <tr>
                                <th class="text-left px-4 py-3">Entitas</th>
                                <th class="text-right px-4 py-3">Saldo Kas Awal</th>
                                <th class="text-right px-4 py-3">Kas</th>
                                <th class="text-right px-4 py-3">Bank</th>
                                <th class="text-right px-4 py-3">Saldo Kas (total)</th>
                            </tr>
                        </thead>
                        <tbody id="cards" class="divide-y divide-slate-100"></tbody>
                    </table>
                </div>
            </div>

            <form id="form" class="bg-white border border-slate-100 rounded-3xl shadow-sm p-6 grid grid-cols-1 md:grid-cols-3 gap-4">
                <h3 class="md:col-span-3 text-lg font-bold text-slate-800">Isi saldo kas</h3>
                <div>
                    <label for="f-date" class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Tanggal</label>
                    <input type="date" id="f-date" required class="w-full px-4 py-2.5 bg-white border border-slate-200 rounded-xl text-sm focus:outline-none focus:border-emerald-600">
                </div>
                <div>
                    <label for="f-entity" class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Entitas</label>
                    <select id="f-entity" required class="w-full px-4 py-2.5 bg-white border border-slate-200 rounded-xl text-sm focus:outline-none focus:border-emerald-600"></select>
                </div>
                <div>
                    <label for="f-account" class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Akun</label>
                    <select id="f-account" class="w-full px-4 py-2.5 bg-white border border-slate-200 rounded-xl text-sm focus:outline-none focus:border-emerald-600">
                        <option value="1-1110">Kas</option>
                        <option value="1-1120">Bank</option>
                    </select>
                </div>
                <div>
                    <label for="f-type" class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Jenis</label>
                    <select id="f-type" class="w-full px-4 py-2.5 bg-white border border-slate-200 rounded-xl text-sm focus:outline-none focus:border-emerald-600">
                        <option value="opening">Saldo Kas Awal</option>
                        <option value="topup">Tambah Saldo Kas</option>
                    </select>
                </div>
                <div>
                    <label for="f-amount" class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Nominal</label>
                    <input type="text" inputmode="numeric" data-rupiah id="f-amount" required class="w-full px-4 py-2.5 bg-white border border-slate-200 rounded-xl text-sm text-right focus:outline-none focus:border-emerald-600">
                </div>
                <div>
                    <label for="f-note" class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Catatan</label>
                    <input type="text" id="f-note" maxlength="255" class="w-full px-4 py-2.5 bg-white border border-slate-200 rounded-xl text-sm focus:outline-none focus:border-emerald-600">
                </div>
                <div class="md:col-span-3">
                    <button type="submit" class="px-5 py-2.5 bg-emerald-600 hover:bg-emerald-700 text-white text-sm font-bold rounded-xl transition-all">Simpan</button>
                </div>
            </form>

            <div class="bg-white border border-slate-100 rounded-3xl shadow-sm overflow-hidden">
                <div class="p-6 border-b border-slate-100"><h3 class="text-lg font-bold text-slate-800">Riwayat</h3></div>
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[760px] text-sm">
                        <thead class="bg-slate-50 text-[11px] uppercase tracking-wider text-slate-500">
                            <tr>
                                <th class="text-left px-4 py-3">Tanggal</th>
                                <th class="text-left px-4 py-3">Entitas</th>
                                <th class="text-left px-4 py-3">Jenis</th>
                                <th class="text-left px-4 py-3">Akun</th>
                                <th class="text-right px-4 py-3">Nominal</th>
                                <th class="text-left px-4 py-3">Catatan</th>
                                <th class="text-left px-4 py-3">Oleh</th>
                                <th class="px-4 py-3"></th>
                            </tr>
                        </thead>
                        <tbody id="history" class="divide-y divide-slate-100"></tbody>
                    </table>
                </div>
            </div>
        </div>
    </main>

    <script>
        const csrf = document.querySelector('meta[name="csrf-token"]').content;
        const rp = n => 'Rp ' + Math.round(Number(n) || 0).toLocaleString('id-ID');
        const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
        const hdr = { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf };
        const TYPE = { opening: 'Saldo Kas Awal', topup: 'Tambah Saldo Kas' };
        const ACCT = { '1-1110': 'Kas', '1-1120': 'Bank' };

        function errText(body, fallback) {
            return body.errors ? Object.values(body.errors).flat().join('\n') : (body.message || fallback);
        }

        function render(d) {
            document.getElementById('cards').innerHTML = d.entities.map(e => `
                <tr>
                    <td class="px-4 py-3 font-bold text-slate-800">${esc(e.label)}</td>
                    <td class="px-4 py-3 text-right text-slate-600">${rp(e.opening)}</td>
                    <td class="px-4 py-3 text-right text-slate-600">${rp(e.cash)}</td>
                    <td class="px-4 py-3 text-right text-slate-600">${rp(e.bank)}</td>
                    <td class="px-4 py-3 text-right font-semibold ${e.total < 0 ? 'text-rose-600' : 'text-slate-800'}">${rp(e.total)}</td>
                </tr>`).join('');
            const sel = document.getElementById('f-entity');
            if (!sel.options.length) {
                sel.innerHTML = d.entities.map(e => `<option value="${e.entity_id}">${esc(e.label)}</option>`).join('');
            }
            document.getElementById('history').innerHTML = d.history.map(h => `
                <tr class="${h.voided ? 'opacity-50 line-through' : ''}">
                    <td class="px-4 py-3">${esc(fmtTanggal(h.date))}</td>
                    <td class="px-4 py-3 font-semibold">${esc(h.entity)}</td>
                    <td class="px-4 py-3">${esc(TYPE[h.type] || h.type)}</td>
                    <td class="px-4 py-3">${esc(ACCT[h.account] || h.account)}</td>
                    <td class="px-4 py-3 text-right">${rp(h.amount)}</td>
                    <td class="px-4 py-3">${esc(h.note || '-')}</td>
                    <td class="px-4 py-3">${esc(h.user || '-')}</td>
                    <td class="px-4 py-3 text-right">${h.voided ? '<span class="text-xs text-slate-400">Dibatalkan</span>' : `<button type="button" data-void="${h.id}" class="px-3 py-1.5 bg-rose-50 hover:bg-rose-100 text-rose-700 text-xs font-bold rounded-lg">Batalkan</button>`}</td>
                </tr>`).join('') || '<tr><td colspan="8" class="px-4 py-6 text-center text-slate-400">Belum ada catatan.</td></tr>';
        }

        async function load() {
            const res = await fetch('/api/cash-deposits', { headers: hdr });
            if (!res.ok) { Swal.fire({ icon: 'error', title: 'Gagal memuat', text: 'Data saldo kas tidak bisa dimuat.' }); return; }
            render(await res.json());
        }

        document.getElementById('form').addEventListener('submit', async (ev) => {
            ev.preventDefault();
            const res = await fetch('/api/cash-deposits', { method: 'POST', headers: hdr, body: JSON.stringify({
                date: document.getElementById('f-date').value, entity_id: document.getElementById('f-entity').value,
                cash_account_code: document.getElementById('f-account').value, type: document.getElementById('f-type').value,
                amount: document.getElementById('f-amount').value, note: document.getElementById('f-note').value || null,
            }) });
            const body = await res.json().catch(() => ({}));
            if (!res.ok) { Swal.fire({ icon: 'error', title: 'Tidak bisa disimpan', text: errText(body, 'Penyimpanan gagal.') }); return; }
            document.getElementById('f-amount').value = '';
            document.getElementById('f-note').value = '';
            await Swal.fire({ icon: 'success', title: body.message, timer: 1400, showConfirmButton: false });
            load();
        });

        document.getElementById('history').addEventListener('click', async (ev) => {
            const btn = ev.target.closest('[data-void]');
            if (!btn) return;
            const ok = await Swal.fire({ icon: 'warning', title: 'Batalkan catatan ini?', text: 'Jurnalnya dibalik, saldo kas berkurang sebesar nominalnya.', showCancelButton: true, confirmButtonText: 'Batalkan', cancelButtonText: 'Tidak' });
            if (!ok.isConfirmed) return;
            const res = await fetch('/api/cash-deposits/' + btn.dataset.void + '/void', { method: 'POST', headers: hdr });
            const body = await res.json().catch(() => ({}));
            if (!res.ok) { Swal.fire({ icon: 'error', title: 'Gagal membatalkan', text: errText(body, 'Pembatalan gagal.') }); return; }
            load();
        });

        document.getElementById('f-date').value = new Date(Date.now() - new Date().getTimezoneOffset() * 60000).toISOString().slice(0, 10);
        load();
    </script>
@include('partials.footer-scripts')
