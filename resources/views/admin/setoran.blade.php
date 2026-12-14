@include('partials.head', ['title' => 'Setoran Tutup Toko - Bengkel Pro'])
@php($isAdmin = auth()->user()->hasRole('super_admin'))
<body class="h-full bg-slate-50 flex overflow-hidden">

    @include('partials.sidebar-universal', ['active' => 'setoran'])

    <main class="flex-1 flex flex-col min-w-0 overflow-y-auto">
        @if($isAdmin)
            @include('partials.header-admin')
        @else
            @include('partials.header-cashier')
        @endif

        <div class="p-8 space-y-8">
            <div class="flex justify-between items-center flex-wrap gap-3">
                <div>
                    <h2 class="text-2xl font-extrabold text-slate-800 tracking-tight">Setoran Tutup Toko</h2>
                    <p class="text-slate-500 text-sm mt-1">Uang di kas bersama (ENTITAS ABC) diserahkan ke pemilik barang, plus bagian jasa. Uang stok Saldo Awal masuk Modal Awal.</p>
                </div>
                <div class="flex items-end gap-3">
                    <div>
                        <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Rincian tanggal</label>
                        <input type="date" id="f-date" class="px-4 py-2.5 bg-white border border-slate-200 rounded-xl text-sm focus:outline-none focus:border-emerald-600">
                    </div>
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
                <div class="bg-white border border-slate-100 rounded-2xl p-5 shadow-sm">
                    <span class="text-[10px] text-slate-400 font-bold block uppercase tracking-wider">Kas ABC (tunai)</span>
                    <span id="abc-cash" class="text-xl font-extrabold text-slate-800 mt-1 block">Rp 0</span>
                </div>
                <div class="bg-white border border-slate-100 rounded-2xl p-5 shadow-sm">
                    <span class="text-[10px] text-slate-400 font-bold block uppercase tracking-wider">Bank ABC (QRIS/debit)</span>
                    <span id="abc-bank" class="text-xl font-extrabold text-slate-800 mt-1 block">Rp 0</span>
                </div>
                <div class="bg-white border border-slate-100 rounded-2xl p-5 shadow-sm">
                    <span class="text-[10px] text-slate-400 font-bold block uppercase tracking-wider">Total Modal Awal (semua kantong)</span>
                    <span id="modal-total" class="text-xl font-extrabold text-slate-800 mt-1 block">Rp 0</span>
                </div>
                <div class="bg-white border border-slate-100 rounded-2xl p-5 shadow-sm">
                    <span class="text-[10px] text-slate-400 font-bold block uppercase tracking-wider">Total sisa setoran (hak pemilik)</span>
                    <span id="total-out" class="text-xl font-extrabold text-rose-600 mt-1 block">Rp 0</span>
                    <span id="total-out-note" class="hidden text-[11px] font-semibold text-amber-700 mt-1 block"></span>
                </div>
            </div>

            <div class="bg-white border border-slate-100 rounded-3xl shadow-sm overflow-hidden">
                <div class="p-6 border-b border-slate-100 flex items-center justify-between flex-wrap gap-3">
                    <h3 class="text-lg font-bold text-slate-800">Sisa setoran per penerima</h3>
                    @if($isAdmin)
                    <div class="flex flex-col sm:flex-row sm:items-center gap-3 w-full sm:w-auto">
                        <select id="cash-account" data-searchable class="w-full sm:w-auto px-3 py-2 bg-white border border-slate-200 rounded-xl text-sm">
                            <option value="1-1110">Dari kas tunai (1-1110)</option>
                            <option value="1-1120">Transfer dari bank (1-1120)</option>
                        </select>
                        <button type="button" id="btn-post" class="w-full sm:w-auto px-5 py-2.5 bg-emerald-600 hover:bg-emerald-700 text-white text-sm font-bold rounded-xl transition-all">Posting Setoran</button>
                    </div>
                    @endif
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[640px] text-sm">
                        <thead class="bg-slate-50 text-[11px] uppercase tracking-wider text-slate-500">
                            <tr>
                                <th class="text-left px-4 py-3">Penerima</th>
                                <th class="text-right px-4 py-3">Modal (HPP)</th>
                                <th class="text-right px-4 py-3">Omzet barang</th>
                                <th class="text-right px-4 py-3">Jasa</th>
                                <th class="text-right px-4 py-3">Total hari ini</th>
                                <th class="text-right px-4 py-3">Sisa setoran</th>
                                @if($isAdmin)<th class="text-right px-4 py-3">Setor sekarang</th>@endif
                            </tr>
                        </thead>
                        <tbody id="rows" class="divide-y divide-slate-100"></tbody>
                    </table>
                </div>
                <p class="px-6 py-3 text-[11px] text-slate-400">Modal sudah termasuk di dalam omzet barang bila dasar tagihan = harga jual. Hitung uang yang diserahkan dari kolom "Sisa setoran" (semua hari yang belum disetor).</p>
            </div>

            <div class="bg-white border border-slate-100 rounded-3xl shadow-sm overflow-hidden">
                <div class="p-6 border-b border-slate-100"><h3 class="text-lg font-bold text-slate-800">Riwayat setoran</h3></div>
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead class="bg-slate-50 text-[11px] uppercase tracking-wider text-slate-500">
                            <tr>
                                <th class="text-left px-4 py-3">Tanggal</th>
                                <th class="text-left px-4 py-3">Penerima</th>
                                <th class="text-right px-4 py-3">Jumlah</th>
                                <th class="text-left px-4 py-3">Akun</th>
                                <th class="text-left px-4 py-3">Petugas</th>
                                <th class="text-right px-4 py-3">Aksi</th>
                            </tr>
                        </thead>
                        <tbody id="history" class="divide-y divide-slate-100"></tbody>
                    </table>
                </div>
            </div>
        </div>
    </main>

    <script>
        const IS_ADMIN = @json($isAdmin);
        const csrf = document.querySelector('meta[name="csrf-token"]').content;
        const rp = n => 'Rp ' + Math.round(Number(n) || 0).toLocaleString('id-ID');
        const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
        const hdr = { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf };

        // K145: angka bukan nol bisa diklik untuk melihat dari nota mana asalnya
        const cell = (c, col) => Math.abs(c.today[col]) < 0.005 ? rp(c.today[col])
            : `<button type="button" data-src="${c.entity_id}|${col}" title="Lihat asal angka ini" class="underline decoration-dotted underline-offset-4 hover:text-emerald-700">${rp(c.today[col])}</button>`;
        const COL_LABEL = { modal: 'Modal (HPP)', omzet: 'Omzet barang', jasa: 'Jasa', total: 'Total hari ini' };

        async function showSource(entityId, col) {
            const date = document.getElementById('f-date').value;
            const res = await fetch('/api/owner-settlements/breakdown?entity_id=' + entityId + '&column=' + col + '&date=' + encodeURIComponent(date), { headers: hdr });
            if (!res.ok) { Swal.fire({ icon: 'error', title: 'Gagal memuat', text: 'Rincian tidak bisa dimuat.' }); return; }
            const d = await res.json();
            let ni = false;
            const body = d.lines.map(l => {
                const items = l.items.map(i => { ni = ni || !!i.non_inventory; return `
                    <tr class="text-slate-600">
                        <td class="pl-6 pr-2 py-1">${esc(i.name)}${i.sku ? ` <span class="text-slate-400">(${esc(i.sku)})</span>` : ''}<div class="text-[11px] text-slate-400">${esc(i.reason)}</div></td>
                        <td class="px-2 py-1">${esc(i.kind)}</td>
                        <td class="px-2 py-1 text-right">${i.qty === null ? '' : esc(Number(i.qty).toLocaleString('id-ID'))}</td>
                        <td class="px-2 py-1 text-right">${i.omzet === null ? '' : rp(i.omzet)}</td>
                        <td class="px-2 py-1 text-right">${i.modal === null ? '' : rp(i.modal)}</td>
                    </tr>`; }).join('');
                return `<tr class="bg-slate-50 font-semibold text-slate-800 border-t border-slate-200">
                        <td class="px-2 py-2" colspan="4">${esc(fmtTanggal(l.at.slice(0, 10)))} ${esc(l.at.slice(11))} &middot; ${esc(l.invoice)}</td>
                        <td class="px-2 py-2 text-right">${rp(l.amount)}</td>
                    </tr>${items}`;
            }).join('');
            const hint = ni ? `<p class="mt-3 text-[12px] text-amber-700 bg-amber-50 rounded-lg p-2">Barang Non-Inventaris tidak punya stok sehingga modalnya Rp 0, dan masuk ke pemilik yang tercatat di produk. Pemilik bisa diubah di Data Master (kolom Pemilik NPWP / pemilik produk).</p>` : '';
            Swal.fire({
                width: 860, showConfirmButton: false, showCloseButton: true,
                title: esc(d.name) + ' - ' + COL_LABEL[col],
                html: `<div class="text-left text-sm max-h-[60vh] overflow-y-auto">
                    <table class="w-full"><thead class="text-[11px] uppercase text-slate-500"><tr>
                        <th class="text-left px-2 py-1">Nota / barang</th><th class="text-left px-2 py-1">Jenis</th><th class="text-right px-2 py-1">Qty</th>
                        <th class="text-right px-2 py-1">Omzet</th><th class="text-right px-2 py-1">Modal / nilai nota</th></tr></thead>
                        <tbody>${body || '<tr><td colspan="5" class="py-4 text-center text-slate-400">Tidak ada rincian.</td></tr>'}</tbody></table>
                    <p class="mt-3 text-right font-extrabold text-slate-800">Total ${rp(d.total)}</p>${hint}
                    <p class="mt-2 text-[11px] text-slate-400">Angka per barang adalah penjelasan; nilai yang dipakai tabel adalah nilai per nota.</p></div>`,
            });
        }

        async function load() {
            const date = document.getElementById('f-date').value;
            const res = await fetch('/api/owner-settlements/overview?date=' + encodeURIComponent(date), { headers: hdr });
            if (!res.ok) { Swal.fire({ icon: 'error', title: 'Gagal memuat', text: 'Data setoran tidak bisa dimuat.' }); return; }
            const d = await res.json();
            document.getElementById('abc-cash').innerText = rp(d.abc_cash.cash);
            document.getElementById('abc-bank').innerText = rp(d.abc_cash.bank);
            document.getElementById('modal-total').innerText = rp(d.modal_awal_total);
            // Saldo negatif = pemilik berutang ke ABC: tidak ikut total, tampil redup.
            const totalOut = d.creditors.reduce((a, c) => a + Math.max(0, c.outstanding), 0);
            const abcAvail = (Number(d.abc_cash.cash) || 0) + (Number(d.abc_cash.bank) || 0);
            document.getElementById('total-out').innerText = rp(totalOut);
            const note = document.getElementById('total-out-note');
            note.classList.toggle('hidden', totalOut <= abcAvail);
            note.innerText = 'Kas ABC hanya ' + rp(abcAvail) + ' — setor sebagian dulu';
            document.getElementById('rows').innerHTML = d.creditors.map(c => `
                <tr data-id="${c.entity_id}">
                    <td class="px-4 py-3 font-bold text-slate-800">${esc(c.name)}</td>
                    <td class="px-4 py-3 text-right text-slate-600">${cell(c, 'modal')}</td>
                    <td class="px-4 py-3 text-right text-slate-600">${cell(c, 'omzet')}</td>
                    <td class="px-4 py-3 text-right text-slate-600">${cell(c, 'jasa')}</td>
                    <td class="px-4 py-3 text-right font-semibold text-slate-800">${cell(c, 'total')}</td>
                    ${c.outstanding < 0
                        ? `<td class="px-4 py-3 text-right text-xs font-semibold text-slate-400">Pemilik berutang ke ABC ${rp(-c.outstanding)}</td>`
                        : `<td class="px-4 py-3 text-right font-extrabold text-rose-600">${rp(c.outstanding)}</td>`}
                    ${IS_ADMIN ? `<td class="px-4 py-3 text-right"><input type="number" data-rupiah min="0" step="0.01" class="amt w-36 px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-sm text-right" value="${Math.max(0, c.outstanding)}"></td>` : ''}
                </tr>`).join('');
            loadHistory();
        }

        async function loadHistory() {
            const res = await fetch('/api/owner-settlements', { headers: hdr });
            if (!res.ok) return;
            const list = await res.json();
            document.getElementById('history').innerHTML = list.map(s => `
                <tr class="${s.voided ? 'opacity-50 line-through' : ''}">
                    <td class="px-4 py-3">${esc(fmtTanggal(s.date))}</td>
                    <td class="px-4 py-3 font-semibold">${esc(s.to)}</td>
                    <td class="px-4 py-3 text-right font-bold">${rp(s.amount)}</td>
                    <td class="px-4 py-3">${esc(s.cash_account_code)}</td>
                    <td class="px-4 py-3">${esc(s.user || '-')}</td>
                    <td class="px-4 py-3 text-right whitespace-nowrap">
                        <a href="/admin/setoran/${s.id}/slip" target="_blank" class="px-3 py-1.5 text-xs font-bold text-slate-700 bg-slate-100 rounded-lg hover:bg-slate-200">Cetak</a>
                        ${IS_ADMIN && !s.voided ? `<button type="button" data-void="${s.id}" class="px-3 py-1.5 text-xs font-bold text-rose-700 bg-rose-50 rounded-lg hover:bg-rose-100">Batalkan</button>` : ''}
                    </td>
                </tr>`).join('') || '<tr><td colspan="6" class="px-4 py-6 text-center text-slate-400">Belum ada setoran.</td></tr>';
        }

        async function postSetoran() {
            const rows = [...document.querySelectorAll('#rows tr')].map(tr => ({
                to_entity_id: Number(tr.dataset.id), amount: parseFloat(tr.querySelector('.amt').value) || 0,
            })).filter(r => r.amount > 0);
            if (!rows.length) { Swal.fire({ icon: 'info', title: 'Tidak ada setoran', text: 'Isi jumlah setoran minimal satu penerima.' }); return; }
            const total = rows.reduce((a, r) => a + r.amount, 0);
            const ok = await Swal.fire({ icon: 'question', title: 'Posting setoran?', text: 'Total ' + rp(total) + ' akan dikeluarkan dari kas ABC.', showCancelButton: true, confirmButtonText: 'Posting', cancelButtonText: 'Batal' });
            if (!ok.isConfirmed) return;
            const res = await fetch('/api/owner-settlements', {
                method: 'POST', headers: hdr,
                body: JSON.stringify({ date: document.getElementById('f-date').value, cash_account_code: document.getElementById('cash-account').value, rows }),
            });
            const body = await res.json().catch(() => ({}));
            if (!res.ok) {
                const msg = body.errors ? Object.values(body.errors).flat().join('\n') : (body.message || 'Setoran gagal.');
                Swal.fire({ icon: 'error', title: 'Setoran ditolak', text: msg });
                return;
            }
            await Swal.fire({ icon: 'success', title: 'Setoran tercatat', timer: 1400, showConfirmButton: false });
            (body.settlements || []).forEach(s => window.open('/admin/setoran/' + s.id + '/slip', '_blank'));
            load();
        }

        async function voidSetoran(id) {
            const ok = await Swal.fire({ icon: 'warning', title: 'Batalkan setoran?', text: 'Jurnal dibalik dan sisa setoran kembali.', showCancelButton: true, confirmButtonText: 'Batalkan', cancelButtonText: 'Tutup' });
            if (!ok.isConfirmed) return;
            const res = await fetch('/api/owner-settlements/' + id + '/void', { method: 'POST', headers: hdr });
            if (!res.ok) { Swal.fire({ icon: 'error', title: 'Gagal', text: 'Setoran tidak bisa dibatalkan.' }); return; }
            load();
        }

        document.getElementById('f-date').value = new Date(Date.now() - new Date().getTimezoneOffset() * 60000).toISOString().slice(0, 10);
        document.getElementById('f-date').addEventListener('change', load);
        document.getElementById('rows').addEventListener('click', e => { const b = e.target.closest('[data-src]'); if (b) showSource(...b.dataset.src.split('|')); });
        document.getElementById('history').addEventListener('click', e => { const b = e.target.closest('[data-void]'); if (b) voidSetoran(b.dataset.void); });
        const bp = document.getElementById('btn-post');
        if (bp) bp.addEventListener('click', postSetoran);
        load();
    </script>
@include('partials.footer-scripts')
