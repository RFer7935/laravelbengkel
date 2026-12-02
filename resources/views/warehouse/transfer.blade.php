@include('partials.head', ['title' => 'Transfer Item Antar Gudang - Bengkel Pro'])
<body class="h-full bg-slate-50 flex overflow-hidden">

    <!-- LEFT SIDEBAR -->
    @include('partials.sidebar-universal', ['active' => 'rak'])

    <main class="flex-1 flex flex-col min-w-0 overflow-y-auto">
        @include('partials.header-warehouse', ['title' => 'Transfer Item Antar Gudang'])

        <div class="p-4 sm:p-8 space-y-6 shrink-0">

            <!-- Form transfer antar gudang (K37): stok milik gudang, bukan rak -->
            <div class="bg-white border border-slate-100 rounded-3xl p-6 shadow-[0_4px_20px_rgba(15,23,42,0.02)] space-y-6">
                <div class="flex items-center gap-2 border-b border-slate-100 pb-4">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-5 h-5 text-emerald-700">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M7.5 21 3 16.5m0 0L7.5 12M3 16.5h13.5m0-13.5L21 7.5m0 0L16.5 12M21 7.5H7.5" />
                    </svg>
                    <h2 class="text-sm font-extrabold text-slate-800 uppercase tracking-wider">Pindahkan Stok ke Gudang Lain</h2>
                </div>
                <p class="text-xs text-slate-500">Stok gudang asal berkurang dan gudang tujuan bertambah saat itu juga. Total stok perusahaan tidak berubah dan tidak ada jurnal. Satuan: satuan dasar produk.</p>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <div class="md:col-span-2">
                        <label class="block text-[10px] font-extrabold text-slate-400 uppercase tracking-wider mb-2">Pilih Suku Cadang</label>
                        <input type="search" id="prod_search" autocomplete="off" placeholder="Ketik 2 huruf: nama / SKU / barcode..." class="w-full bg-white border border-slate-200 rounded-xl px-4 py-2.5 text-xs font-semibold text-slate-700 focus:outline-none focus:border-emerald-600 mb-2">
                        <p id="prod_selected" class="mt-2 text-xs font-extrabold text-emerald-700">Belum ada produk dipilih</p>
                        <div id="prod_list" class="mt-2 border border-slate-100 rounded-xl divide-y divide-slate-50 max-h-64 overflow-y-auto text-xs"><div class="px-4 py-3 text-slate-400">Ketik minimal 2 huruf untuk mencari.</div></div>
                        <div class="mt-2 flex flex-wrap gap-2 items-center justify-between text-[11px] text-slate-500">
                            <span id="prod_page_info"></span>
                            <span class="flex gap-2">
                                <button type="button" id="prod_prev" onclick="searchProducts(prodPage - 1)" class="px-2.5 py-1 rounded-lg border border-slate-200 font-bold disabled:opacity-40 max-lg:min-h-8" disabled>Sebelumnya</button>
                                <button type="button" id="prod_next" onclick="searchProducts(prodPage + 1)" class="px-2.5 py-1 rounded-lg border border-slate-200 font-bold disabled:opacity-40 max-lg:min-h-8" disabled>Berikutnya</button>
                            </span>
                        </div>
                    </div>
                    <div>
                        <label class="block text-[10px] font-extrabold text-slate-400 uppercase tracking-wider mb-2">Gudang Asal</label>
                        <select id="from_wh" onchange="renderWhStock()" class="w-full bg-white border border-slate-200 rounded-xl px-4 py-3 text-xs font-semibold text-slate-700 focus:outline-none focus:border-emerald-600"></select>
                        <p id="info_stok_asal" class="mt-2 text-xs font-extrabold text-slate-500">Pilih produk terlebih dahulu</p>
                    </div>
                    <div>
                        <label class="block text-[10px] font-extrabold text-slate-400 uppercase tracking-wider mb-2">Gudang Tujuan</label>
                        <select id="to_wh" onchange="renderWhStock()" class="w-full bg-white border border-slate-200 rounded-xl px-4 py-3 text-xs font-semibold text-slate-700 focus:outline-none focus:border-emerald-600"></select>
                        <p id="info_stok_tujuan" class="mt-2 text-xs font-extrabold text-slate-500">Pilih produk terlebih dahulu</p>
                    </div>
                    <div>
                        <label class="block text-[10px] font-extrabold text-slate-400 uppercase tracking-wider mb-2">Jumlah</label>
                        <input type="number" id="qty" min="0" step="any" class="w-full bg-white border border-slate-200 rounded-xl px-4 py-3 text-xs font-semibold text-slate-700 focus:outline-none focus:border-emerald-600">
                    </div>
                    <div>
                        <label class="block text-[10px] font-extrabold text-slate-400 uppercase tracking-wider mb-2">Keterangan</label>
                        <input type="text" id="alasan" maxlength="300" placeholder="Misal: Isi ulang etalase toko" class="w-full bg-white border border-slate-200 rounded-xl px-4 py-3 text-xs font-semibold text-slate-700 focus:outline-none focus:border-emerald-600">
                    </div>
                </div>

                <div class="flex justify-end gap-3 pt-4 border-t border-slate-100">
                    <a href="{{ route('dashboard.warehouse') }}" class="px-6 py-3 border border-slate-200 hover:bg-slate-50 rounded-xl font-bold text-xs text-slate-650 transition-all">Batal</a>
                    <button type="button" onclick="submitTransfer()" class="bg-[#005D3F] hover:bg-[#004A32] text-white font-bold py-3 px-8 rounded-xl text-xs shadow-md shadow-emerald-950/10 hover:shadow-lg transition-all cursor-pointer">Transfer Item</button>
                </div>
            </div>

            <!-- Riwayat transfer (paginasi server) -->
            <div class="bg-white border border-slate-100 rounded-3xl shadow-[0_4px_20px_rgba(15,23,42,0.02)] overflow-hidden">
                <div class="p-6 border-b border-slate-100">
                    <h3 class="text-sm font-extrabold text-slate-800 uppercase tracking-wider">Riwayat Transfer Antar Gudang</h3>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full border-collapse text-left text-xs text-slate-600" data-readonly-table="Riwayat transfer diambil dari log stok, bukan tabel data -- jejak audit tidak boleh diedit.">
                        <thead>
                            <tr class="bg-slate-50/50 border-b border-slate-100 text-[10px] font-bold text-slate-400 tracking-wider uppercase select-none">
                                <th class="px-6 py-4">Waktu</th>
                                <th class="px-6 py-4">Suku Cadang</th>
                                <th class="px-6 py-4">Dari Gudang</th>
                                <th class="px-6 py-4">Ke Gudang</th>
                                <th class="px-6 py-4">Jumlah</th>
                                <th class="px-6 py-4">Keterangan</th>
                                <th class="px-6 py-4">Petugas</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-50 font-medium" id="history_tbody">
                            <tr><td colspan="7" class="px-6 py-8 text-center text-slate-400">Memuat data...</td></tr>
                        </tbody>
                    </table>
                </div>
                <div class="p-4 border-t border-slate-100 flex flex-wrap gap-2 items-center justify-between text-xs text-slate-500">
                    <span id="hist_info"></span>
                    <div class="flex gap-2">
                        <button type="button" id="hist_prev" onclick="loadHistory(histPage - 1)" class="px-3 py-1.5 rounded-lg border border-slate-200 font-bold disabled:opacity-40">Sebelumnya</button>
                        <button type="button" id="hist_next" onclick="loadHistory(histPage + 1)" class="px-3 py-1.5 rounded-lg border border-slate-200 font-bold disabled:opacity-40">Berikutnya</button>
                    </div>
                </div>
            </div>

            <!-- Card: Daftar & Galeri Foto Lokasi Rak (Revisi #8 & #9) -->
            <div class="bg-white border border-slate-100 rounded-3xl p-6 shadow-[0_4px_20px_rgba(15,23,42,0.02)] space-y-4">
                <div class="flex flex-wrap gap-2 items-center justify-between border-b border-slate-100 pb-4">
                    <div class="flex items-center gap-2">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-5 h-5 text-emerald-700">
                            <path stroke-linecap="round" stroke-linejoin="round" d="m2.25 15.75 5.159-5.159a2.25 2.25 0 0 1 3.182 0l5.159 5.159m-1.5-1.5 1.409-1.409a2.25 2.25 0 0 1 3.182 0l2.909 2.909m-18 3.75h16.5a1.5 1.5 0 0 0 1.5-1.5V6a1.5 1.5 0 0 0-1.5-1.5H3.75A1.5 1.5 0 0 0 2.25 6v12a1.5 1.5 0 0 0 1.5 1.5Zm10.5-11.25h.008v.008h-.008V8.25Zm.375 0a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Z" />
                        </svg>
                        <h3 class="text-sm font-extrabold text-slate-800 uppercase tracking-wider">Daftar Lokasi Rak & Foto Gudang</h3>
                    </div>
                    <a href="{{ route('admin.master-data') }}" class="text-xs font-bold text-emerald-600 hover:underline">+ Edit / Tambah Rak</a>
                </div>
                <div id="rack_gallery_grid" class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-4">
                    <div class="col-span-full text-center text-xs text-slate-400 py-6">Memuat daftar rak...</div>
                </div>
            </div>

        </div>
    </main>

    <script src="{{ asset('js/inline-table-tools.js') }}?v={{ filemtime(public_path('js/inline-table-tools.js')) }}"></script>
    <script>
        let products = [];
        let rackLocations = [];
        let warehouses = [];
        let selectedProduct = null;
        let histPage = 1;
        const esc = v => String(v ?? '-').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
        const csrf = () => document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

        // ── Cari produk lewat server: daftar hasil berhalaman, bukan dropdown ──
        let prodSearchTimer = null, prodSearchSeq = 0, prodPage = 1;
        function bindProductSearch() {
            document.getElementById('prod_search').addEventListener('input', () => {
                clearTimeout(prodSearchTimer);
                prodSearchTimer = setTimeout(() => searchProducts(1), 250);
            });
        }

        async function searchProducts(page) {
            const q = document.getElementById('prod_search').value.trim();
            const list = document.getElementById('prod_list');
            if (q.length < 2) { list.innerHTML = '<div class="px-4 py-3 text-slate-400">Ketik minimal 2 huruf untuk mencari.</div>'; document.getElementById('prod_page_info').textContent = ''; return; }
            const my = ++prodSearchSeq;
            try {
                const res = await fetch('/api/warehouse/products?per_page=10&page=' + page + '&q=' + encodeURIComponent(q), { headers: { 'Accept': 'application/json' } });
                if (!res.ok || my !== prodSearchSeq) return;
                products = await res.json();
                prodPage = page;
                const last = parseInt(res.headers.get('X-Last-Page') || '1');
                list.innerHTML = products.length ? products.map(p => `<button type="button" onclick="pickProduct(${p.id})" class="w-full text-left px-4 py-2.5 hover:bg-emerald-50 cursor-pointer ${selectedProduct && selectedProduct.id === p.id ? 'bg-emerald-50' : ''}">
                        <span class="font-bold text-slate-800">${esc(p.name)}</span>
                        <span class="block text-[10px] text-slate-400 font-mono">${esc(p.sku)} &middot; Rak ${esc(p.rack_location)}</span></button>`).join('')
                    : '<div class="px-4 py-3 text-slate-400">Tidak ada produk cocok.</div>';
                document.getElementById('prod_page_info').textContent = (res.headers.get('X-Total') || 0) + ' produk - halaman ' + page + ' dari ' + last;
                document.getElementById('prod_prev').disabled = page <= 1;
                document.getElementById('prod_next').disabled = page >= last;
            } catch (e) { console.error('cariProduk:', e); }
        }

        function pickProduct(id) {
            selectedProduct = products.find(p => p.id == id) || null;
            document.getElementById('prod_selected').textContent = selectedProduct ? 'Dipilih: ' + selectedProduct.name + ' (' + (selectedProduct.sku || '-') + ')' : 'Belum ada produk dipilih';
            searchProducts(prodPage); // sorot baris terpilih
            refreshWhStock();
        }

        // Stok produk di tiap gudang (realtime dari server), ditampilkan di bawah Gudang Asal dan Tujuan
        let stockSeq = 0, whStock = {};
        async function refreshWhStock() {
            if (!selectedProduct) { whStock = {}; return renderWhStock(); }
            const my = ++stockSeq;
            document.getElementById('info_stok_asal').textContent = document.getElementById('info_stok_tujuan').textContent = 'Memuat stok...';
            try {
                const res = await fetch('/api/warehouse/product-warehouse-stock?product_id=' + selectedProduct.id, { headers: { 'Accept': 'application/json' } });
                if (!res.ok) throw new Error('HTTP ' + res.status);
                const rows = await res.json();
                if (my !== stockSeq) return;
                whStock = {};
                rows.forEach(r => { whStock[r.warehouse_id] = r.stock; });
                selectedProduct.unit_label = selectedProduct.base_unit || 'Pcs';
                renderWhStock();
            } catch (e) {
                document.getElementById('info_stok_asal').textContent = document.getElementById('info_stok_tujuan').textContent = 'Gagal memuat stok';
            }
        }

        function renderWhStock() {
            const set = (infoId, selId) => {
                const el = document.getElementById(infoId), wh = document.getElementById(selId).value;
                if (!selectedProduct) { el.textContent = 'Pilih produk terlebih dahulu'; return null; }
                if (!wh) { el.textContent = 'Pilih gudang untuk melihat stok'; return null; }
                const v = whStock[wh] ?? 0;
                el.textContent = 'Stok di gudang ini: ' + v + ' ' + (selectedProduct.unit_label || 'Pcs');
                return v;
            };
            const src = set('info_stok_asal', 'from_wh');
            set('info_stok_tujuan', 'to_wh');
            if (selectedProduct) selectedProduct.src_stock = src;
        }

        async function loadWarehouses() {
            try {
                const res = await fetch('/api/warehouses?active=1', { headers: { 'Accept': 'application/json' } });
                warehouses = await res.json();
                const opts = warehouses.map(w => `<option value="${w.id}">${esc(w.name)}${w.code ? ' (' + esc(w.code) + ')' : ''}</option>`).join('');
                document.getElementById('from_wh').innerHTML = '<option value="">-- Pilih gudang asal --</option>' + opts;
                document.getElementById('to_wh').innerHTML = '<option value="">-- Pilih gudang tujuan --</option>' + opts;
            } catch (e) { console.error('loadWarehouses:', e); }
        }

        async function loadHistory(page = 1) {
            const tbody = document.getElementById('history_tbody');
            try {
                const res = await fetch('/api/warehouse/transfer-history?per_page=10&page=' + page, { headers: { 'Accept': 'application/json' } });
                const d = await res.json();
                histPage = d.current_page || 1;
                if (!d.data || d.data.length === 0) {
                    tbody.innerHTML = '<tr><td colspan="7" class="px-6 py-8 text-center text-slate-400">Belum ada riwayat transfer</td></tr>';
                } else {
                    tbody.innerHTML = d.data.map(h => `<tr class="hover:bg-slate-50/40">
                        <td class="px-6 py-4 text-slate-400 font-normal">${esc(h.created_at)}</td>
                        <td class="px-6 py-4 text-slate-800 font-semibold">${esc(h.product_name)}</td>
                        <td class="px-6 py-4 text-slate-500">${esc(h.from_name)}</td>
                        <td class="px-6 py-4 text-emerald-800 font-bold">${esc(h.to_name)}</td>
                        <td class="px-6 py-4">${esc(h.quantity)}</td>
                        <td class="px-6 py-4 text-slate-500 font-normal">${esc(h.notes)}</td>
                        <td class="px-6 py-4 text-slate-700">${esc(h.actor)}</td></tr>`).join('');
                }
                document.getElementById('hist_info').textContent = (d.total || 0) + ' transfer - halaman ' + histPage + ' dari ' + (d.last_page || 1);
                document.getElementById('hist_prev').disabled = histPage <= 1;
                document.getElementById('hist_next').disabled = histPage >= (d.last_page || 1);
            } catch (e) { console.error('loadHistory:', e); }
        }

        async function submitTransfer() {
            const from = document.getElementById('from_wh').value, to = document.getElementById('to_wh').value;
            const qty = parseFloat(document.getElementById('qty').value);
            if (!selectedProduct) return SwalError('Kesalahan', 'Pilih produk terlebih dahulu!');
            if (!from || !to) return SwalError('Kesalahan', 'Pilih gudang asal dan gudang tujuan!');
            if (from === to) return SwalError('Kesalahan', 'Gudang asal dan tujuan tidak boleh sama!');
            if (!(qty > 0)) return SwalError('Kesalahan', 'Jumlah harus lebih dari 0!');
            if (selectedProduct.src_stock != null && qty > selectedProduct.src_stock) {
                return SwalError('Kesalahan', 'Jumlah melebihi stok gudang asal (' + selectedProduct.src_stock + ').');
            }
            const fromName = document.getElementById('from_wh').selectedOptions[0].textContent;
            const toName = document.getElementById('to_wh').selectedOptions[0].textContent;
            const ok = await SwalConfirm('Transfer item antar gudang?', `${qty} ${selectedProduct.unit_label || ''} ${selectedProduct.name}: ${fromName} -> ${toName}. Stok langsung berpindah.`, 'question', 'Transfer');
            if (!ok) return;
            try {
                const res = await fetch('/api/warehouse/stock-move', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf() },
                    body: JSON.stringify({
                        type: 'transfer', product_id: selectedProduct.id, quantity: qty,
                        from_warehouse_id: parseInt(from), to_warehouse_id: parseInt(to),
                        notes: document.getElementById('alasan').value.trim() || null,
                    })
                });
                const data = await res.json();
                if (res.ok && data.success) {
                    SwalSuccess('Berhasil', 'Transfer item berhasil. Stok sudah berpindah.');
                    document.getElementById('qty').value = '';
                    document.getElementById('alasan').value = '';
                    refreshWhStock();
                    loadHistory(1);
                } else {
                    SwalError('Gagal', data.message || 'Kesalahan tidak diketahui');
                }
            } catch (e) {
                console.error('submitTransfer:', e);
                SwalError('Kesalahan', e.message);
            }
        }

        // ── Rack image fallback helper ──
        function rackImgFallback(img) {
            const d = document.createElement('div');
            d.className = 'w-full h-28 bg-slate-100 rounded-xl flex items-center justify-center text-slate-400 font-semibold text-xs';
            d.textContent = 'Foto tidak tersedia';
            img.replaceWith(d);
        }

        // ── Load rack locations ──
        async function loadRackLocations() {
            try {
                const res = await fetch('/api/warehouse/rack-locations');
                rackLocations = await res.json();
                // Render Rack Gallery Grid
                const grid = document.getElementById('rack_gallery_grid');
                if (grid) {
                    if (rackLocations.length === 0) {
                        grid.innerHTML = '<div class="col-span-full text-center text-xs text-slate-400 py-6">Belum ada lokasi rak terdaftar.</div>';
                        return;
                    }
                    grid.innerHTML = rackLocations.map(r => {
                        const imgUrl = r.image_url || (r.image_path && r.image_path.startsWith('http') ? r.image_path : '');
                        const imgHtml = imgUrl
                            ? `<img src="${imgUrl}" alt="${r.code}" class="w-full h-28 object-cover rounded-xl border border-slate-100" onerror="rackImgFallback(this)">`
                            : `<div class="w-full h-28 bg-slate-100 rounded-xl flex items-center justify-center text-slate-400 font-semibold text-xs">[Tanpa Foto]</div>`;
                        const entityLabel = r.entity ? r.entity.name : 'Gudang Umum';
                        return `
                            <div class="bg-slate-50 border border-slate-200/60 rounded-2xl p-3 flex flex-col justify-between space-y-2">
                                ${imgHtml}
                                <div>
                                    <div class="flex items-center justify-between">
                                        <span class="text-xs font-bold text-slate-800">${r.code}</span>
                                        <span class="text-[9px] font-semibold text-emerald-700 bg-emerald-50 px-1.5 py-0.5 rounded-md">${entityLabel}</span>
                                    </div>
                                    ${r.description ? `<p class="text-[10px] text-slate-500 font-medium mt-1 truncate">${r.description}</p>` : ''}
                                </div>
                            </div>
                        `;
                    }).join('');
                }
            } catch (e) {
                console.error('loadRackLocations:', e);
            }
        }


        document.addEventListener('DOMContentLoaded', function() {
            bindProductSearch();
            loadWarehouses();
            loadRackLocations();
            loadHistory(1);
        });
    </script>
    @include('partials.footer-scripts')
</body>
</html>
