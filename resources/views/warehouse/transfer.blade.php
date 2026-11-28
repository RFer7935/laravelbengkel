@include('partials.head', ['title' => 'Perpindahan Rak - Bengkel Pro'])
<body class="h-full bg-slate-50 flex overflow-hidden">

    <!-- LEFT SIDEBAR -->
    @include('partials.sidebar-universal', ['active' => 'rak'])

    <!-- MAIN CONTENT AREA -->
    <main class="flex-1 flex flex-col min-w-0 overflow-y-auto">
        <!-- Top Bar Header -->
        @include('partials.header-warehouse', ['title' => 'Perpindahan Lokasi Rak'])

        <!-- Content Body -->
        <div class="p-8 space-y-6 shrink-0">
            
            <!-- Move Item Form Card -->
            <div class="bg-white border border-slate-100 rounded-3xl p-6 shadow-[0_4px_20px_rgba(15,23,42,0.02)] space-y-6">
                <div class="flex items-center gap-2 border-b border-slate-100 pb-4">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-5 h-5 text-emerald-700">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M7.5 21 3 16.5m0 0L7.5 12M3 16.5h13.5m0-13.5L21 7.5m0 0L16.5 12M21 7.5H7.5" />
                    </svg>
                    <h2 class="text-sm font-extrabold text-slate-800 uppercase tracking-wider">Pindahkan Produk ke Rak Lain</h2>
                </div>

                <!-- Input Fields Grid -->
                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <!-- 1. Cari Sparepart -->
                    <div>
                        <label class="block text-[10px] font-extrabold text-slate-400 uppercase tracking-wider mb-2">Pilih Suku Cadang</label>
                        <input type="search" id="prod_search" autocomplete="off" placeholder="Ketik 2 huruf: nama / SKU / barcode..." class="w-full bg-white border border-slate-200 rounded-xl px-4 py-2.5 text-xs font-semibold text-slate-700 focus:outline-none focus:border-emerald-600 mb-2">
                        <div class="relative">
                            <select id="prod_select" onchange="updateStockDetails()" class="w-full bg-white border border-slate-200 rounded-xl px-4 py-3 text-xs font-semibold text-slate-700 focus:outline-none focus:border-emerald-600 appearance-none cursor-pointer">

                            </select>
                            <span class="absolute right-4 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none">
                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" class="w-4 h-4">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="m19.5 8.25-7.5 7.5-7.5-7.5" />
                                </svg>
                            </span>
                        </div>
                    </div>

                    <!-- 2. Informasi Stok Asal (Read-only) -->
                    <div>
                        <label class="block text-[10px] font-extrabold text-slate-400 uppercase tracking-wider mb-2">Lokasi Asal & Stok Aktif</label>
                        <input type="text" id="info_stok_asal" value="Pilih produk terlebih dahulu" readonly
                            class="w-full bg-[#EFF2F6] border-0 rounded-xl px-4 py-3 text-sm font-extrabold text-slate-500">
                    </div>

                    <!-- 3. Lokasi Tujuan -->
                    <div>
                        <label class="block text-[10px] font-extrabold text-slate-400 uppercase tracking-wider mb-2">Lokasi Rak Tujuan</label>
                        <div class="relative">
                            <select id="rak_tujuan" class="w-full bg-white border border-slate-200 rounded-xl px-4 py-3 text-xs font-semibold text-slate-700 focus:outline-none focus:border-emerald-600 appearance-none cursor-pointer">
                            </select>
                            <span class="absolute right-4 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none">
                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" class="w-4 h-4">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="m19.5 8.25-7.5 7.5-7.5-7.5" />
                                </svg>
                            </span>
                        </div>
                    </div>

                    <!-- Filter Gudang Switcher (Revisi #34) -->
                    <div>
                        <label class="block text-[10px] font-extrabold text-slate-400 uppercase tracking-wider mb-2">Gudang Pemilik (Switch)</label>
                        <select id="warehouse_filter_select" onchange="filterRacksByWarehouse(this.value)" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-xs font-bold text-emerald-800 focus:outline-none focus:border-emerald-600 cursor-pointer">
                            <option value="">Semua Gudang & Entitas</option>
                        </select>
                    </div>

                    <!-- 5. Catatan / Alasan (Full Width) -->
                    <div class="md:col-span-2">
                        <label class="block text-[10px] font-extrabold text-slate-400 uppercase tracking-wider mb-2">Alasan Pemindahan Rak</label>
                        <textarea id="alasan_pindah" placeholder="Tulis alasan pemindahan, misal: Merapikan baris display depan..." rows="3"
                            class="w-full bg-white border border-slate-200 rounded-xl px-4 py-3 text-xs font-semibold text-slate-700 focus:outline-none focus:border-emerald-600 placeholder-slate-400"></textarea>
                    </div>
                </div>

                <!-- Action Button -->
                <div class="flex justify-end gap-3 pt-4 border-t border-slate-100">
                    <a href="{{ route('dashboard.warehouse') }}" class="px-6 py-3 border border-slate-200 hover:bg-slate-50 rounded-xl font-bold text-xs text-slate-650 transition-all">
                        Batal
                    </a>
                    <button type="button" onclick="submitPerpindahan()"
                        class="bg-[#005D3F] hover:bg-[#004A32] text-white font-bold py-3 px-8 rounded-xl text-xs shadow-md shadow-emerald-950/10 hover:shadow-lg transition-all cursor-pointer">
                        Pindahkan Produk
                    </button>
                </div>
            </div>

            <!-- Card: Daftar & Galeri Foto Lokasi Rak (Revisi #8 & #9) -->
            <div class="bg-white border border-slate-100 rounded-3xl p-6 shadow-[0_4px_20px_rgba(15,23,42,0.02)] space-y-4">
                <div class="flex items-center justify-between border-b border-slate-100 pb-4">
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

            <!-- Table: History of Rack Movements -->
            <div class="bg-white border border-slate-100 rounded-3xl shadow-[0_4px_20px_rgba(15,23,42,0.02)] overflow-hidden">
                <div class="p-6 border-b border-slate-100 flex justify-between items-center">
                    <h3 class="text-sm font-extrabold text-slate-800 uppercase tracking-wider">Riwayat Perpindahan Rak Terakhir</h3>
                    <button type="button" id="btn-copy-selected-rack-history" onclick="copySelectedRackHistoryRows()" disabled
                        class="px-3.5 py-2 rounded-xl text-xs font-bold border border-slate-200 text-slate-400 cursor-not-allowed transition-all">
                        Salin Baris Terpilih
                    </button>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full border-collapse text-left text-xs text-slate-600" data-paginate
                           data-readonly-table="Riwayat Perpindahan Rak diambil dari AuditLog (log), bukan tabel data -- mengedit histori mengalahkan tujuannya sebagai jejak audit.">
                        <thead>
                            <tr class="bg-slate-50/50 border-b border-slate-100 text-[10px] font-bold text-slate-400 tracking-wider uppercase select-none">
                                <th class="px-3 py-4 w-8"><input type="checkbox" id="rack-history-select-all" onchange="toggleSelectAllRackHistoryRows(this)"></th>
                                <th class="px-6 py-4">Waktu</th>
                                <th class="px-6 py-4">Nama Suku Cadang</th>
                                <th class="px-6 py-4">Dari Lokasi</th>
                                <th class="px-6 py-4">Ke Lokasi</th>
                                <th class="px-6 py-4">Jumlah</th>
                                <th class="px-6 py-4">Keterangan/Alasan</th>
                                <th class="px-6 py-4">Petugas</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-50 font-medium" id="history_tbody">
                            <tr><td colspan="7" class="px-6 py-8 text-center text-slate-400">Memuat data...</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>

        </div>
    </main>

    <!-- JS Logic -->
    <script src="{{ asset('js/inline-table-tools.js') }}?v={{ filemtime(public_path('js/inline-table-tools.js')) }}"></script>
    <script>
        // ── Global state ──
        let products = [];
        let rackLocations = [];
        let selectedProduct = null;

        // ── Cari produk lewat server (K31b: katalog tidak dimuat) ──
        let prodSearchTimer = null, prodSearchSeq = 0;
        function loadProducts() {
            products = [];
            const sel = document.getElementById('prod_select');
            sel.innerHTML = '<option value="">-- Pilih Produk --</option>';
            const box = document.getElementById('prod_search');
            if (box) box.value = '';
            if (box && box.dataset.bound !== '1') {
                box.dataset.bound = '1';
                box.addEventListener('input', () => {
                    clearTimeout(prodSearchTimer);
                    const q = box.value.trim();
                    if (q.length < 2) return;
                    const my = ++prodSearchSeq;
                    prodSearchTimer = setTimeout(async () => {
                        try {
                            const res = await fetch('/api/warehouse/products?q=' + encodeURIComponent(q), { headers: { 'Accept': 'application/json' } });
                            if (!res.ok) return;
                            const list = await res.json();
                            if (my !== prodSearchSeq) return;
                            const keep = selectedProduct && sel.value ? selectedProduct : null;
                            products = keep ? [keep] : [];
                            list.forEach(p => { if (!keep || p.id !== keep.id) products.push(p); });
                            sel.innerHTML = '<option value="">-- Pilih Produk --</option>';
                            products.forEach(p => {
                                const opt = document.createElement('option');
                                opt.value = p.id;
                                opt.textContent = p.name + (p.sku ? ' (' + p.sku + ')' : '');
                                sel.appendChild(opt);
                            });
                            if (keep) sel.value = keep.id;
                            box.title = list.length + ' produk cocok';
                        } catch (e) { console.error('cariProduk:', e); }
                    }, 250);
                });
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
                const sel = document.getElementById('rak_tujuan');
                sel.innerHTML = '<option value="">-- Pilih Rak Tujuan --</option>';
                rackLocations.forEach(r => {
                    const opt = document.createElement('option');
                    opt.value = r.id;
                    const entityLabel = r.entity ? ' (Gudang: ' + r.entity.name + ')' : '';
                    opt.textContent = r.code + entityLabel + (r.description ? ' - ' + r.description : '');
                    sel.appendChild(opt);
                });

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

        // ── Load rack history ──
        let rackHistory = [];

        async function loadHistory() {
            try {
                const res = await fetch('/api/warehouse/rack-history');
                const data = await res.json();
                rackHistory = data || [];
                const tbody = document.getElementById('history_tbody');
                if (data.length === 0) {
                    tbody.innerHTML = '<tr data-tp-ignore><td colspan="8" class="px-6 py-8 text-center text-slate-400">Belum ada riwayat perpindahan</td></tr>';
                    return;
                }
                tbody.innerHTML = '';
                data.forEach((h, idx) => {
                    const tr = document.createElement('tr');
                    tr.className = 'hover:bg-slate-50/40 transition-colors';
                    tr.dataset.historyIdx = idx;
                    tr.innerHTML =
                        '<td class="px-3 py-4" onclick="event.stopPropagation()"><input type="checkbox" class="rack-history-row-check" onchange="updateCopySelectedRackHistoryState()"></td>' +
                        '<td class="px-6 py-4 text-slate-400 font-normal" data-field="created_at">' + h.created_at + '</td>' +
                        '<td class="px-6 py-4 text-slate-800 font-semibold" data-field="product_name">' + (h.product_name || '-') + '</td>' +
                        '<td class="px-6 py-4 text-slate-500" data-field="old_rack">' + h.old_rack + '</td>' +
                        '<td class="px-6 py-4 text-emerald-800 font-bold" data-field="new_rack">' + h.new_rack + '</td>' +
                        '<td class="px-6 py-4" data-field="quantity">' + (h.quantity || '-') + '</td>' +
                        '<td class="px-6 py-4 text-slate-500 font-normal" data-field="reason">' + (h.reason || '-') + '</td>' +
                        '<td class="px-6 py-4 text-slate-700" data-field="actor">' + (h.actor || '-') + '</td>';
                    tr.querySelectorAll('[data-field]').forEach(td => {
                        TableRowTools.makeCellCopyable(td, {
                            getValue: () => td.textContent.trim(),
                        });
                    });
                    tbody.appendChild(tr);
                });
            } catch (e) {
                console.error('loadHistory:', e);
            }
        }

        // ========== Copy selected history rows (TSV, read-only log) ==========

        function toggleSelectAllRackHistoryRows(checkbox) {
            document.querySelectorAll('#history_tbody .rack-history-row-check').forEach(cb => { cb.checked = checkbox.checked; });
            updateCopySelectedRackHistoryState();
        }

        function updateCopySelectedRackHistoryState() {
            const checked = document.querySelectorAll('#history_tbody .rack-history-row-check:checked');
            const btn = document.getElementById('btn-copy-selected-rack-history');
            if (checked.length > 0) {
                btn.disabled = false;
                btn.textContent = `Salin ${checked.length} Baris Terpilih`;
                btn.classList.remove('border-slate-200', 'text-slate-400', 'cursor-not-allowed');
                btn.classList.add('border-emerald-300', 'text-emerald-700', 'hover:bg-emerald-50', 'cursor-pointer');
            } else {
                btn.disabled = true;
                btn.textContent = 'Salin Baris Terpilih';
                btn.classList.add('border-slate-200', 'text-slate-400', 'cursor-not-allowed');
                btn.classList.remove('border-emerald-300', 'text-emerald-700', 'hover:bg-emerald-50', 'cursor-pointer');
            }
        }

        function copySelectedRackHistoryRows() {
            const checked = document.querySelectorAll('#history_tbody .rack-history-row-check:checked');
            const idxs = Array.from(checked).map(cb => Number(cb.closest('tr').dataset.historyIdx));
            const rows = idxs.map(i => rackHistory[i]).filter(Boolean).map(h => [
                h.created_at, h.product_name || '', h.old_rack, h.new_rack, h.quantity || '', h.reason || '', h.actor || '',
            ]);
            TableRowTools.copyRowsTSV(
                ['Waktu', 'Nama Suku Cadang', 'Dari Lokasi', 'Ke Lokasi', 'Jumlah', 'Keterangan/Alasan', 'Petugas'],
                rows
            ).then(() => {
                if (typeof showToast === 'function') showToast(`${rows.length} baris disalin (format TSV).`);
            });
        }

        function updateStockDetails() {
            const prodSelect = document.getElementById('prod_select');
            const id = prodSelect.value;
            selectedProduct = products.find(p => p.id == id);

            const infoEl = document.getElementById('info_stok_asal');

            if (!selectedProduct) {
                infoEl.value = 'Pilih produk terlebih dahulu';
                return;
            }

            const stok = selectedProduct.stock || 0;
            const unit = selectedProduct.base_unit || 'Pcs';
            const rak = selectedProduct.rack_location || '-';
            infoEl.value = rak + ' — Stok: ' + stok + ' ' + unit;
        }

        async function submitPerpindahan() {
            if (!selectedProduct) {
                SwalError('Kesalahan', 'Pilih produk terlebih dahulu!');
                return;
            }

            const toRackId = document.getElementById('rak_tujuan').value;
            if (!toRackId) {
                SwalError('Kesalahan', 'Pilih rak tujuan!');
                return;
            }

            if (selectedProduct.rack_location_id == toRackId) {
                SwalError('Kesalahan', 'Rak tujuan tidak boleh sama dengan rak asal!');
                return;
            }

            const confirmed = await SwalConfirm('Pindahkan produk ke rak lain?', `Produk ${selectedProduct.name} akan dipindahkan ke rak yang ditentukan.`, 'question', 'Pindahkan');
            if (!confirmed) return;

            try {
                const res = await fetch('/api/warehouse/rack-transfer', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || ''
                    },
                     body: JSON.stringify({
                         product_id: selectedProduct.id,
                         to_rack_id: parseInt(toRackId),
                         reason: document.getElementById('alasan_pindah').value.trim() || null,
                     })
                });

                const data = await res.json();
                if (data.success) {
                    SwalSuccess('Berhasil', data.message);
                    loadHistory();
                    loadProducts();
                    document.getElementById('prod_select').value = '';
                    document.getElementById('rak_tujuan').value = '';
                    document.getElementById('alasan_pindah').value = '';
                    document.getElementById('info_stok_asal').value = 'Pilih produk terlebih dahulu';
                } else {
                    SwalError('Gagal', data.message || 'Kesalahan tidak diketahui');
                }
            } catch (e) {
                console.error('submitPerpindahan:', e);
                SwalError('Kesalahan', e.message);
            }
        }

        let warehouses = [];

        async function loadWarehouses() {
            try {
                const res = await fetch('/api/warehouses');
                warehouses = await res.json();
                const sel = document.getElementById('warehouse_filter_select');
                if (sel && warehouses.length > 0) {
                    sel.innerHTML = '<option value="">Semua Gudang & Entitas</option>' +
                        warehouses.map(w => `<option value="${w.id}">${w.name} (${w.code})</option>`).join('');
                }
            } catch (e) {
                console.error('loadWarehouses:', e);
            }
        }

        function filterRacksByWarehouse(warehouseId) {
            const filteredRacks = warehouseId 
                ? rackLocations.filter(r => r.warehouse_id == warehouseId)
                : rackLocations;
            renderRacksGrid(filteredRacks);
        }

        function renderRacksGrid(list) {
            const grid = document.getElementById('racks_grid');
            if (!grid) return;
            if (!list || list.length === 0) {
                grid.innerHTML = '<div class="col-span-full text-center py-6 text-slate-400 text-xs font-semibold">Tidak ada rak pada gudang ini.</div>';
                return;
            }
            grid.innerHTML = list.map(r => `
                <div class="bg-slate-50 border border-slate-200 rounded-2xl p-4 flex justify-between items-center">
                    <div>
                        <div class="font-bold text-slate-800 text-xs">${r.code}</div>
                        <div class="text-[10px] text-slate-400">${r.description || '-'}</div>
                    </div>
                    <span class="text-[10px] font-bold text-emerald-700 bg-emerald-50 px-2 py-0.5 rounded-full border border-emerald-200">${r.entity?.name || 'Umum'}</span>
                </div>
            `).join('');
        }

        // ── Init ──
        document.addEventListener('DOMContentLoaded', function() {
            loadProducts();
            loadRackLocations();
            loadHistory();
            loadWarehouses();
        });
    </script>
    @include('partials.footer-scripts')
</body>
</html>
