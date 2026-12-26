// K103b: Item Masuk / Item Keluar / Pindah Gudang sebagai DOKUMEN: susun daftar barang dulu, baru satu kali Simpan.
// Riwayat dokumen di bawah form (paginasi server), detail + riwayat batch, Ubah (buka kembali ke form), Batalkan.
// StockDocument.mount(root, { type: 'in' | 'out' | 'transfer' })
// Bergantung pada: ProductPicker (product-picker.js), Swal + SwalError/SwalConfirm/showToast (footer-scripts),
// Input uang data-rupiah dan select data-searchable ditangani form-ux.js.
(function () {
    'use strict';

    const esc = v => String(v ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const num = v => { const n = parseFloat(v); return isFinite(n) ? n : 0; };
    const fmt = n => new Intl.NumberFormat('id-ID', { maximumFractionDigits: 4 }).format(n);
    const rp = n => 'Rp ' + new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 }).format(n);
    const csrf = () => document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    const today = () => new Date(Date.now() + 7 * 3600 * 1000).toISOString().slice(0, 10); // WIB, seperti halaman lain
    const LABEL = { in: 'Item Masuk', out: 'Item Keluar', transfer: 'Pindah Gudang' };
    // K126: bucket stok otomatis, tanpa pilihan operator.
    const HINT = { in: 'Barang masuk tanpa faktur otomatis masuk Stok Awal (&lt;2027).', out: 'Barang keluar tanpa bon otomatis memotong Stok Awal (&lt;2027) dulu, lalu stok 2027.' };
    const MOVE = { in_stock: 'Masuk', out: 'Keluar', transfer_out: 'Keluar (pindah)', transfer_in: 'Masuk (pindah)', opening_exhausted: 'Saldo Awal dinolkan' };
    const INPUT = 'w-full bg-white border border-slate-200 rounded-xl px-3 py-2.5 text-xs font-semibold text-slate-700 focus:outline-none focus:border-emerald-600';
    const LBL = 'block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-1.5';

    let whPromise = null;
    const loadWarehouses = () => (whPromise ||= fetch('/api/warehouses?active=1', { headers: { 'Accept': 'application/json' } })
        .then(r => (r.ok ? r.json() : [])).catch(() => []));

    async function api(url, method, body) {
        const res = await fetch(url, {
            method: method || 'GET',
            headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf() },
            body: body ? JSON.stringify(body) : undefined,
        });
        let data = {};
        try { data = await res.json(); } catch (e) { /* bukan JSON */ }
        return { ok: res.ok, status: res.status, data };
    }

    function mount(root, opts) {
        const type = opts.type;
        const hasPrice = type === 'in';
        const seesCost = !(window.BengkelPro && window.BengkelPro.hppVisible === false); // K214
        const st = { editingId: null, rows: [], errors: {}, warehouses: [], hist: 1 };

        root.innerHTML = `
        <div class="space-y-4">
          <div class="bg-white border border-slate-100 rounded-2xl p-5 shadow-sm space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 pb-3">
              <h3 data-sd-title class="text-sm font-extrabold text-slate-800 uppercase tracking-wider">${LABEL[type]} Baru</h3>
              <button type="button" data-sd-stop-edit class="hidden px-3 py-1.5 rounded-lg border border-slate-200 text-[11px] font-bold text-slate-600 hover:bg-slate-50 cursor-pointer">Batal Ubah</button>
            </div>
            <div data-sd-banner class="hidden rounded-xl bg-amber-50 border border-amber-200 text-amber-800 text-xs font-semibold px-3 py-2"></div>
            ${HINT[type] ? `<p class="text-xs text-slate-500">${HINT[type]}</p>` : ''}
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
              <div><label class="${LBL}">${type === 'in' ? 'Ke Gudang' : (type === 'out' ? 'Dari Gudang' : 'Gudang Asal')}</label>
                <select data-f="wh" data-searchable class="${INPUT}"></select></div>
              ${type === 'transfer' ? `<div><label class="${LBL}">Gudang Tujuan</label><select data-f="to" data-searchable class="${INPUT}"></select></div>` : ''}
              <div><label class="${LBL}">Tanggal</label><input type="date" data-f="date" class="${INPUT}"></div>
              <div class="${type === 'transfer' ? '' : 'lg:col-span-2'}"><label class="${LBL}">Catatan</label><input type="text" data-f="note" maxlength="500" placeholder="Opsional" class="${INPUT} font-medium"></div>
            </div>
            <div>
              <label class="${LBL}">Tambah Barang (klik hasil pencarian untuk memasukkan ke daftar)</label>
              <div data-sd-picker></div>
            </div>
            <div class="border border-slate-100 rounded-xl overflow-hidden">
              <div data-sd-scroll class="overflow-auto max-h-[28rem]">
                <table class="w-full text-left text-xs text-slate-600 border-collapse" data-readonly-table="Daftar barang dokumen: ubah lewat kolom jumlah/harga, hapus lewat tombol Hapus.">
                  <thead class="bg-slate-50 sticky top-0 z-10"><tr class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">
                    <th class="px-3 py-3 w-10">No</th><th class="px-3 py-3">Barang</th>
                    ${type === 'in' ? '' : '<th class="px-3 py-3 text-right">Stok Gudang Asal</th>'}
                    <th class="px-3 py-3 w-32">Jumlah</th>
                    ${hasPrice ? '<th class="px-3 py-3 w-40">Harga Beli</th><th class="px-3 py-3 text-right">Subtotal</th>' : ''}
                    <th class="px-3 py-3 w-16 text-center">Aksi</th>
                  </tr></thead>
                  <tbody data-sd-rows class="divide-y divide-slate-50"></tbody>
                </table>
              </div>
            </div>
            <div class="flex flex-wrap items-center justify-between gap-3">
              <div data-sd-total class="text-xs font-bold text-slate-600"></div>
              <div class="flex gap-2">
                <button type="button" data-sd-clear class="px-4 py-2.5 rounded-xl border border-slate-200 text-xs font-bold text-slate-600 hover:bg-slate-50 cursor-pointer">Kosongkan Daftar</button>
                <button type="button" data-sd-save class="px-6 py-2.5 rounded-xl bg-emerald-700 hover:bg-emerald-800 text-white text-xs font-bold cursor-pointer">Simpan</button>
              </div>
            </div>
          </div>

          <div class="bg-white border border-slate-100 rounded-2xl shadow-sm overflow-hidden">
            <div class="p-5 border-b border-slate-100 space-y-3">
              <h3 class="text-sm font-extrabold text-slate-800 uppercase tracking-wider">Riwayat ${LABEL[type]}</h3>
              <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
                <input type="search" data-h="q" placeholder="Cari nomor / barang / catatan" class="${INPUT} font-medium">
                <input type="date" data-h="from" class="${INPUT}" aria-label="Dari tanggal">
                <input type="date" data-h="to" class="${INPUT}" aria-label="Sampai tanggal">
                <select data-h="wh" data-searchable class="${INPUT}"></select>
              </div>
            </div>
            <div class="overflow-x-auto">
              <table class="w-full text-left text-xs text-slate-600 border-collapse" data-readonly-table="Riwayat dokumen stok: klik Lihat untuk detail, Ubah dari detail.">
                <thead class="bg-slate-50"><tr class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">
                  <th class="px-4 py-3">Nomor</th><th class="px-4 py-3">Tanggal</th><th class="px-4 py-3">Gudang</th>
                  <th class="px-4 py-3 text-right">Barang</th><th class="px-4 py-3 text-right">Total Jumlah</th>
                  <th class="px-4 py-3">Catatan</th><th class="px-4 py-3">Oleh</th><th class="px-4 py-3 text-center">Aksi</th>
                </tr></thead>
                <tbody data-sd-hist class="divide-y divide-slate-50"><tr><td colspan="8" class="px-4 py-6 text-center text-slate-400">Memuat...</td></tr></tbody>
              </table>
            </div>
            <div class="p-4 border-t border-slate-100 flex flex-wrap gap-2 items-center justify-between text-xs text-slate-500">
              <span data-sd-hist-info></span>
              <span class="flex gap-2">
                <button type="button" data-sd-prev class="px-3 py-1.5 rounded-lg border border-slate-200 font-bold disabled:opacity-40 cursor-pointer">Sebelumnya</button>
                <button type="button" data-sd-next class="px-3 py-1.5 rounded-lg border border-slate-200 font-bold disabled:opacity-40 cursor-pointer">Berikutnya</button>
              </span>
            </div>
          </div>
        </div>`;

        const $ = s => root.querySelector(s);
        const f = n => root.querySelector(`[data-f="${n}"]`);
        const setSel = (sel, v) => { sel.value = v; sel.dispatchEvent(new Event('change', { bubbles: true })); };

        // ───────── header & gudang ─────────
        $('[data-f="date"]').value = today();
        const fillWh = async () => {
            st.warehouses = await loadWarehouses();
            const opt = st.warehouses.map(w => `<option value="${w.id}">${esc(w.name)}${w.code ? ' (' + esc(w.code) + ')' : ''}</option>`).join('');
            f('wh').innerHTML = '<option value="">-- Pilih gudang --</option>' + opt;
            if (f('to')) f('to').innerHTML = '<option value="">-- Pilih gudang tujuan --</option>' + opt;
            root.querySelector('[data-h="wh"]').innerHTML = '<option value="">Semua gudang</option>' + opt;
            const def = typeof opts.defaultWarehouseId === 'function' ? opts.defaultWarehouseId() : null;
            if (type !== 'transfer' && def && !f('wh').value) setSel(f('wh'), def);
        };

        // ───────── daftar barang ─────────
        const picker = ProductPicker.mount($('[data-sd-picker]'), {
            perPage: 8,
            warehouseId: () => f('wh').value,
            onChange: p => { if (p) { addProduct(p); picker.clear(); } },
        });

        function addProduct(p) {
            const row = st.rows.find(r => r.product_id === p.id);
            if (row) {
                row.qty = num(row.qty) + 1;
                st.errors = {};
                renderRows();
                flash(st.rows.indexOf(row));
                return;
            }
            st.rows.push({
                product_id: p.id, name: p.name, sku: p.sku, barcode: (p.barcodes || []).join(' ; '), unit: p.base_unit || 'Pcs', qty: 1,
                price: Math.round(num(p.last_unit_cost) || num(p.last_purchase_price_base) || 0) || (seesCost ? 0 : ''), stock: num(p.stock), // kosong = server pakai modal terakhir
            });
            renderRows();
            flash(st.rows.length - 1, true);
        }

        function flash(i, scrollEnd) {
            const tr = $(`[data-sd-rows] tr[data-i="${i}"]`);
            if (!tr) return;
            if (scrollEnd) $('[data-sd-scroll]').scrollTop = $('[data-sd-scroll]').scrollHeight;
            tr.classList.add('bg-emerald-50');
            setTimeout(() => tr.classList.remove('bg-emerald-50'), 900);
            const q = tr.querySelector('[data-c="qty"]');
            if (q) { q.focus(); q.select(); }
        }

        function renderRows() {
            const tbody = $('[data-sd-rows]');
            const cols = 4 + (type === 'in' ? 0 : 1) + (hasPrice ? 2 : 0);
            if (!st.rows.length) {
                tbody.innerHTML = `<tr><td colspan="${cols}" class="px-4 py-8 text-center text-slate-400">Belum ada barang. Cari barang di atas lalu klik hasilnya untuk memasukkan ke daftar.</td></tr>`;
            } else {
                tbody.innerHTML = st.rows.map((r, i) => {
                    const err = st.errors[i];
                    const over = type !== 'in' && !st.editingId && num(r.qty) > num(r.stock) + 0.0001;
                    return `<tr data-i="${i}" class="${err ? 'bg-rose-50' : ''}">
                      <td class="px-3 py-2 text-slate-400">${i + 1}</td>
                      <td class="px-3 py-2"><div class="font-bold text-slate-800">${esc(r.name)}</div>
                        ${r.barcode ? `<div class="font-mono barcode-text barcode-dense">${esc(r.barcode)}</div>` : ''}
                        <div class="text-[10px] text-slate-400 font-mono">${esc(r.sku)}${r.unit ? ' &middot; ' + esc(r.unit) : ''}</div>
                        ${err ? `<div class="text-[11px] font-bold text-rose-600 mt-0.5">${esc(err)}</div>` : ''}</td>
                      ${type === 'in' ? '' : `<td class="px-3 py-2 text-right ${over ? 'text-rose-600 font-extrabold' : ''}">${r.stock == null ? '-' : fmt(r.stock)}</td>`}
                      <td class="px-3 py-2"><input type="number" data-c="qty" min="0" step="any" value="${esc(r.qty)}" class="${INPUT} py-1.5"></td>
                      ${hasPrice ? `<td class="px-3 py-2"><input type="text" inputmode="numeric" data-rupiah data-c="price" value="${esc(r.price)}" class="${INPUT} py-1.5"></td>
                        <td class="px-3 py-2 text-right font-bold" data-c="sub">${rp(num(r.qty) * num(r.price))}</td>` : ''}
                      <td class="px-3 py-2 text-center"><button type="button" data-c="del" aria-label="Hapus baris" class="px-2 py-1 rounded-lg text-rose-600 hover:bg-rose-50 font-bold cursor-pointer">Hapus</button></td>
                    </tr>`;
                }).join('');
            }
            renderTotal();
        }

        function renderTotal() {
            const qty = st.rows.reduce((a, r) => a + num(r.qty), 0);
            let t = `${st.rows.length} barang, total jumlah ${fmt(qty)}`;
            if (hasPrice) t += `, total nilai ${rp(st.rows.reduce((a, r) => a + num(r.qty) * num(r.price), 0))}`;
            $('[data-sd-total]').textContent = t;
        }

        $('[data-sd-rows]').addEventListener('input', e => {
            const tr = e.target.closest('tr[data-i]');
            if (!tr) return;
            const r = st.rows[+tr.dataset.i], c = e.target.dataset.c;
            if (c === 'qty') r.qty = e.target.value;
            else if (c === 'price') r.price = e.target.value;
            else return;
            if (st.errors[+tr.dataset.i]) { delete st.errors[+tr.dataset.i]; tr.classList.remove('bg-rose-50'); }
            if (hasPrice) tr.querySelector('[data-c="sub"]').textContent = rp(num(r.qty) * num(r.price));
            renderTotal();
        });
        $('[data-sd-rows]').addEventListener('keydown', e => {
            if (e.key === 'Enter' && e.target.dataset.c) { e.preventDefault(); root.querySelector('[data-pp-q]')?.focus(); }
        });
        $('[data-sd-rows]').addEventListener('click', e => {
            const b = e.target.closest('[data-c="del"]');
            if (!b) return;
            st.rows.splice(+b.closest('tr').dataset.i, 1);
            st.errors = {};
            renderRows();
        });

        // Stok gudang asal tiap baris (info saja; server yang memutuskan). Dipanggil saat gudang asal diganti / dokumen dibuka untuk diubah.
        async function refreshStock() {
            const wh = f('wh').value;
            if (type === 'in' || !wh || !st.rows.length) return;
            const ids = [...new Set(st.rows.map(r => r.product_id))];
            try {
                for (let i = 0; i < ids.length; i += 100) {
                    const qs = ids.slice(i, i + 100).map(id => 'ids[]=' + id).join('&');
                    const res = await fetch('/api/warehouse/products?warehouse_id=' + wh + '&' + qs, { headers: { 'Accept': 'application/json' } });
                    if (!res.ok) continue;
                    (await res.json()).forEach(p => st.rows.forEach(r => { if (r.product_id === p.id) r.stock = num(p.stock); }));
                }
                renderRows();
            } catch (e) { /* info saja */ }
        }
        f('wh').addEventListener('change', refreshStock);

        // ───────── simpan ─────────
        function banner(msg) {
            const b = $('[data-sd-banner]');
            b.textContent = msg || '';
            b.classList.toggle('hidden', !msg);
        }

        function resetForm() {
            st.editingId = null; st.rows = []; st.errors = {};
            $('[data-sd-title]').textContent = LABEL[type] + ' Baru';
            $('[data-sd-stop-edit]').classList.add('hidden');
            f('note').value = '';
            f('date').value = today();
            banner('');
            renderRows();
        }

        async function save() {
            if (!st.rows.length) return showToast('Daftar barang masih kosong.', 'warning');
            const wh = f('wh').value, to = f('to')?.value || null;
            if (!wh) return showToast('Pilih gudang dulu.', 'warning');
            if (type === 'transfer') {
                if (!to) return showToast('Pilih gudang tujuan dulu.', 'warning');
                if (to === wh) return showToast('Gudang asal dan tujuan tidak boleh sama.', 'warning');
            }
            if (!f('date').value) return showToast('Isi tanggal dulu.', 'warning');
            const bad = st.rows.findIndex(r => !(num(r.qty) > 0));
            if (bad >= 0) { st.errors = { [bad]: 'Jumlah harus lebih dari 0.' }; renderRows(); flash(bad); return showToast('Jumlah baris ' + (bad + 1) + ' harus lebih dari 0.', 'warning'); }

            const payload = {
                type, doc_date: f('date').value, warehouse_id: +wh, to_warehouse_id: to ? +to : null,
                note: f('note').value.trim() || null,
                items: st.rows.map(r => ({ product_id: r.product_id, qty: num(r.qty), ...(hasPrice ? { unit_price: num(r.price) > 0 ? num(r.price) : null } : {}) })),
            };

            if (type === 'transfer') {
                const ok = await SwalConfirm(st.editingId ? 'Simpan perubahan dokumen?' : 'Pindahkan stok antar gudang?',
                    `${st.rows.length} barang: ${f('wh').selectedOptions[0].textContent} -> ${f('to').selectedOptions[0].textContent}. Stok langsung berpindah.`, 'question', 'Simpan');
                if (!ok) return;
            }

            const btn = $('[data-sd-save]');
            btn.disabled = true; btn.textContent = 'Menyimpan...';
            try {
                const r = st.editingId
                    ? await api('/api/warehouse/stock-documents/' + st.editingId, 'PUT', payload)
                    : await api('/api/warehouse/stock-documents', 'POST', payload);
                if (r.ok && r.data.success) {
                    showToast(`${LABEL[type]} ${r.data.number} disimpan.`, 'success');
                    resetForm();
                    loadHistory(1);
                    if (opts.onSaved) opts.onSaved(r.data);
                    return;
                }
                st.errors = {};
                (r.data.rows || []).forEach(x => { st.errors[x.row] = x.message; });
                renderRows();
                const first = Object.keys(st.errors)[0];
                if (first !== undefined) flash(+first);
                const validation = r.status === 422 && r.data.errors ? Object.values(r.data.errors).flat().join(' ') : null;
                SwalError('Gagal menyimpan', r.data.message || validation || 'Kesalahan tidak diketahui');
            } catch (e) {
                SwalError('Kesalahan', e.message);
            } finally {
                btn.disabled = false; btn.textContent = 'Simpan';
            }
        }
        $('[data-sd-save]').addEventListener('click', save);
        $('[data-sd-clear]').addEventListener('click', async () => {
            if (st.rows.length && !(await SwalConfirm('Kosongkan daftar?', 'Semua barang di daftar dihapus (belum disimpan).', 'warning', 'Kosongkan'))) return;
            if (st.editingId) return stopEdit();
            st.rows = []; st.errors = {}; renderRows();
        });
        $('[data-sd-stop-edit]').addEventListener('click', () => stopEdit());
        function stopEdit() { resetForm(); }

        // ───────── riwayat ─────────
        let histTimer = null;
        async function loadHistory(page) {
            st.hist = page || 1;
            const qs = new URLSearchParams({ type, per_page: 10, page: st.hist });
            [['q', 'q'], ['from', 'date_from'], ['to', 'date_to'], ['wh', 'warehouse_id']].forEach(([k, p]) => {
                const v = root.querySelector(`[data-h="${k}"]`).value;
                if (v) qs.set(p, v);
            });
            const tb = $('[data-sd-hist]');
            try {
                const r = await api('/api/warehouse/stock-documents?' + qs.toString());
                const d = r.data;
                if (!r.ok) throw new Error(d.message || 'HTTP ' + r.status);
                tb.innerHTML = (d.data || []).length ? d.data.map(x => `<tr class="hover:bg-slate-50/50">
                    <td class="px-4 py-3 font-bold text-slate-800">${esc(x.number)}${x.status === 'cancelled' ? ' <span class="ml-1 px-1.5 py-0.5 rounded bg-rose-100 text-rose-700 text-[10px] font-bold">BATAL</span>' : ''}${x.edited ? ' <span class="ml-1 px-1.5 py-0.5 rounded bg-amber-100 text-amber-700 text-[10px] font-bold">DIUBAH</span>' : ''}</td>
                    <td class="px-4 py-3">${esc(fmtTanggal(x.doc_date))}</td>
                    <td class="px-4 py-3">${esc(x.warehouse)}${x.to_warehouse ? ' &rarr; <b class="text-emerald-800">' + esc(x.to_warehouse) + '</b>' : ''}</td>
                    <td class="px-4 py-3 text-right">${x.items_count}</td><td class="px-4 py-3 text-right">${fmt(x.total_qty)}</td>
                    <td class="px-4 py-3 text-slate-500">${esc(x.note || '-')}</td><td class="px-4 py-3">${esc(x.updated_by || x.created_by || '-')}</td>
                    <td class="px-4 py-3 text-center"><button type="button" data-view="${x.id}" class="px-3 py-1 rounded-lg border border-slate-200 font-bold text-emerald-700 hover:bg-emerald-50 cursor-pointer">Lihat</button></td></tr>`).join('')
                    : '<tr><td colspan="8" class="px-4 py-6 text-center text-slate-400">Belum ada dokumen.</td></tr>';
                $('[data-sd-hist-info]').textContent = (d.total || 0) + ' dokumen - halaman ' + (d.current_page || 1) + ' dari ' + (d.last_page || 1);
                $('[data-sd-prev]').disabled = (d.current_page || 1) <= 1;
                $('[data-sd-next]').disabled = (d.current_page || 1) >= (d.last_page || 1);
            } catch (e) {
                tb.innerHTML = '<tr><td colspan="8" class="px-4 py-6 text-center text-rose-500">Gagal memuat riwayat: ' + esc(e.message) + '</td></tr>';
            }
        }
        $('[data-sd-prev]').addEventListener('click', () => loadHistory(st.hist - 1));
        $('[data-sd-next]').addEventListener('click', () => loadHistory(st.hist + 1));
        root.querySelectorAll('[data-h]').forEach(el => el.addEventListener(el.tagName === 'INPUT' && el.type === 'search' ? 'input' : 'change', () => {
            clearTimeout(histTimer);
            histTimer = setTimeout(() => loadHistory(1), 300);
        }));
        $('[data-sd-hist]').addEventListener('click', e => {
            const b = e.target.closest('[data-view]');
            if (b) showDetail(+b.dataset.view);
        });

        // ───────── detail, ubah, batal ─────────
        async function showDetail(id) {
            const r = await api('/api/warehouse/stock-documents/' + id);
            if (!r.ok) return SwalError('Gagal', r.data.message || 'Dokumen tidak bisa dimuat');
            const d = r.data;
            const editable = d.status !== 'cancelled' && !d.blocked_reason;
            const head = `<div class="grid grid-cols-2 gap-x-6 gap-y-1 text-left text-xs mb-3">
                <div><b>Nomor:</b> ${esc(d.number)}${d.status === 'cancelled' ? ' (BATAL)' : ''}</div><div><b>Tanggal:</b> ${esc(fmtTanggal(d.doc_date))}</div>
                <div><b>Gudang:</b> ${esc(d.warehouse)}${d.to_warehouse ? ' &rarr; ' + esc(d.to_warehouse) : ''}</div>
                <div><b>${d.type === 'in' ? 'Pemilik stok' : 'Catatan'}:</b> ${esc(d.type === 'in' ? (d.entity || 'otomatis') : (d.note || '-'))}</div>
                ${d.type === 'in' && d.note ? `<div class="col-span-2"><b>Catatan:</b> ${esc(d.note)}</div>` : ''}
                <div><b>Dibuat:</b> ${esc(d.created_by || '-')} (${esc(fmtTanggalJam(d.created_at))})</div>
                <div><b>Terakhir diubah:</b> ${esc(d.updated_by || '-')} (${esc(fmtTanggalJam(d.updated_at))})</div></div>
                ${d.blocked_reason ? `<div class="mb-3 rounded-lg bg-amber-50 border border-amber-200 text-amber-800 text-xs font-semibold px-3 py-2 text-left">${esc(d.blocked_reason)}</div>` : ''}`;
            const items = `<div class="text-left text-[10px] font-bold uppercase text-slate-400 mb-1">Barang (${d.items.length})</div>
                <div class="max-h-60 overflow-auto border border-slate-100 rounded-lg mb-3"><table class="w-full text-left text-xs"><thead class="bg-slate-50 sticky top-0"><tr>
                <th class="px-2 py-1.5">No</th><th class="px-2 py-1.5">Barang</th><th class="px-2 py-1.5">Barcode</th><th class="px-2 py-1.5 text-right">Jumlah</th>${d.type === 'in' ? '<th class="px-2 py-1.5 text-right">Harga Beli</th>' : ''}</tr></thead><tbody>
                ${d.items.map((i, n) => `<tr class="border-t border-slate-50"><td class="px-2 py-1">${n + 1}</td><td class="px-2 py-1">${esc(i.name)} <span class="text-slate-400 font-mono">${esc(i.sku)}</span></td>
                <td class="px-2 py-1 font-mono barcode-text barcode-dense">${esc(i.barcode || '-')}</td><td class="px-2 py-1 text-right">${fmt(i.qty)} ${esc(i.unit || '')}</td>${d.type === 'in' ? `<td class="px-2 py-1 text-right">${i.unit_price == null ? 'otomatis' : rp(i.unit_price)}</td>` : ''}</tr>`).join('')}</tbody></table></div>`;
            const batches = `<div class="text-left text-[10px] font-bold uppercase text-slate-400 mb-1">Riwayat batch</div>
                <div class="max-h-60 overflow-auto border border-slate-100 rounded-lg"><table class="w-full text-left text-xs"><thead class="bg-slate-50 sticky top-0"><tr>
                <th class="px-2 py-1.5">Batch</th><th class="px-2 py-1.5">Barang</th><th class="px-2 py-1.5">Jenis</th><th class="px-2 py-1.5 text-right">Jumlah</th>
                ${seesCost ? '<th class="px-2 py-1.5 text-right">HPP</th>' : ''}<th class="px-2 py-1.5">Pemilik</th><th class="px-2 py-1.5">Gudang</th><th class="px-2 py-1.5 text-right">Sisa batch</th></tr></thead><tbody>
                ${d.batches.length ? d.batches.map(b => `<tr class="border-t border-slate-50"><td class="px-2 py-1">#${b.batch_id}</td><td class="px-2 py-1">${esc(b.product)}</td><td class="px-2 py-1">${esc(MOVE[b.type] || b.type)}</td>
                <td class="px-2 py-1 text-right ${b.qty < 0 ? 'text-rose-600' : 'text-emerald-700'}">${b.qty > 0 ? '+' : ''}${fmt(b.qty)}</td>${seesCost ? `<td class="px-2 py-1 text-right">${rp(b.unit_cost)}</td>` : ''}
                <td class="px-2 py-1">${esc(b.owner || '-')}</td><td class="px-2 py-1">${esc(b.warehouse || '-')}</td><td class="px-2 py-1 text-right">${b.batch_remaining == null ? '-' : fmt(b.batch_remaining) + ' / ' + fmt(b.batch_received)}</td></tr>`).join('')
                    : '<tr><td colspan="8" class="px-2 py-3 text-center text-slate-400">Tidak ada riwayat batch.</td></tr>'}</tbody></table></div>`;
            const res = await Swal.fire({
                title: d.type_label, html: head + items + batches, width: '60rem', showCloseButton: true,
                showConfirmButton: editable, confirmButtonText: 'Ubah Dokumen', confirmButtonColor: '#10b981',
                showDenyButton: editable, denyButtonText: 'Batalkan Dokumen', denyButtonColor: '#e11d48',
                showCancelButton: true, cancelButtonText: 'Tutup',
            });
            if (res.isConfirmed) return openForEdit(d);
            if (res.isDenied) return cancelDoc(d);
        }

        async function openForEdit(d) {
            st.editingId = d.id; st.errors = {};
            await fillWhOnce;
            setSel(f('wh'), d.warehouse_id);
            if (f('to')) setSel(f('to'), d.to_warehouse_id);
            f('date').value = d.doc_date;
            f('note').value = d.note || '';
            st.rows = d.items.map(i => ({
                product_id: i.product_id, name: i.name, sku: i.sku, barcode: i.barcode || '', unit: i.unit || 'Pcs', qty: i.qty,
                price: Math.round(num(i.unit_price)), stock: null,
            }));
            $('[data-sd-title]').textContent = 'Ubah ' + LABEL[type] + ' ' + d.number;
            $('[data-sd-stop-edit]').classList.remove('hidden');
            banner('Mengubah dokumen ' + d.number + '. Saat disimpan, efek dokumen lama (stok, batch, jurnal) dibalik lebih dulu lalu daftar baru diterapkan. Kolom stok belum termasuk jumlah dokumen ini.');
            renderRows();
            refreshStock();
            root.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }

        async function cancelDoc(d) {
            const ok = await SwalConfirm('Batalkan dokumen ' + d.number + '?', 'Stok, batch, dan jurnal dokumen ini dibalik. Dokumen tetap tampil di riwayat dengan tanda BATAL.', 'warning', 'Ya, Batalkan', true);
            if (!ok) return;
            const r = await api('/api/warehouse/stock-documents/' + d.id + '/cancel', 'POST');
            if (r.ok && r.data.success) {
                showToast('Dokumen ' + d.number + ' dibatalkan.', 'success');
                if (st.editingId === d.id) resetForm();
                loadHistory(st.hist);
            } else SwalError('Gagal membatalkan', r.data.message || 'Kesalahan tidak diketahui');
        }

        async function editById(id) {
            if (!id) return;
            await fillWhOnce;
            const r = await api('/api/warehouse/stock-documents/' + encodeURIComponent(id));
            if (r.ok && r.data && r.data.status !== 'cancelled' && !r.data.blocked_reason) {
                openForEdit(r.data);
            } else {
                SwalError('Tidak bisa diubah', (r.data && (r.data.blocked_reason || r.data.message)) || 'Dokumen stok tidak dapat diubah.');
            }
        }

        renderRows();
        const fillWhOnce = fillWh().then(() => {
            loadHistory(1);
        });
        if (opts.initialEditId) editById(opts.initialEditId);
        return { reload: () => loadHistory(st.hist), editById };
    }

    window.StockDocument = { mount };
})();
