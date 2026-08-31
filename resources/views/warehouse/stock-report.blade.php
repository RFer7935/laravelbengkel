@include('partials.head', ['title' => 'Laporan Stok - Bengkel Pro', 'allowedRoles' => ['admin', 'gudang']])
<body class="h-full bg-slate-50 flex overflow-hidden">

    <!-- LEFT SIDEBAR -->
    @include('partials.sidebar-universal', ['active' => 'stock-report'])

    <!-- MAIN CONTENT AREA -->
    <main class="flex-1 flex flex-col min-w-0 overflow-y-auto">
        <!-- Top Bar Header -->
        @include('partials.header-warehouse', ['title' => 'Laporan Stok'])

        <!-- Content Body -->
        <div class="p-8 space-y-6">

            <!-- Summary Cards -->
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5">
                <div class="bg-white border border-slate-100 rounded-2xl p-5 shadow-[0_4px_20px_rgba(15,23,42,0.02)]">
                    <div class="flex items-center gap-3">
                        <div class="w-10 h-10 rounded-xl bg-emerald-50 flex items-center justify-center text-emerald-600 shrink-0">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-5 h-5">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M20.25 7.5l-.625 10.632a2.25 2.25 0 01-2.247 2.118H6.622a2.25 2.25 0 01-2.247-2.118L3.75 7.5m8.25 3v6.75m0 0l-3-3m3 3l3-3M3.375 7.5h17.25c.621 0 1.125-.504 1.125-1.125v-1.5c0-.621-.504-1.125-1.125-1.125H3.375c-.621 0-1.125.504-1.125 1.125v1.5c0 .621.504 1.125 1.125 1.125z" />
                            </svg>
                        </div>
                        <div>
                            <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Total Produk</span>
                            <p class="text-2xl font-extrabold text-slate-800 -mt-0.5" id="sum-total-products">—</p>
                        </div>
                    </div>
                </div>

                <div class="bg-white border border-slate-100 rounded-2xl p-5 shadow-[0_4px_20px_rgba(15,23,42,0.02)]">
                    <div class="flex items-center gap-3">
                        <div class="w-10 h-10 rounded-xl bg-blue-50 flex items-center justify-center text-blue-600 shrink-0">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-5 h-5">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 3v11.25A2.25 2.25 0 006 16.5h2.25M3.75 3h-1.5m1.5 0h16.5m0 0h1.5m-1.5 0v11.25A2.25 2.25 0 0118 16.5h-2.25m-7.5 0h7.5m-7.5 0l-1 3m8.5-3l1 3m0 0l.5 1.5m-.5-1.5h-9.5m0 0l-.5 1.5m.75-9l3-3 2.148 2.148A12.061 12.061 0 0116.5 7.605" />
                            </svg>
                        </div>
                        <div>
                            <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Total Stok</span>
                            <p class="text-2xl font-extrabold text-slate-800 -mt-0.5" id="sum-total-stock">—</p>
                        </div>
                    </div>
                </div>

                <div class="bg-white border border-slate-100 rounded-2xl p-5 shadow-[0_4px_20px_rgba(15,23,42,0.02)]">
                    <div class="flex items-center gap-3">
                        <div class="w-10 h-10 rounded-xl bg-purple-50 flex items-center justify-center text-purple-600 shrink-0">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-5 h-5">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 6v12m-3-2.818l.879.659c1.171.879 3.07.879 4.242 0 1.172-.879 1.172-2.303 0-3.182C13.536 12.219 12.768 12 12 12c-.725 0-1.45-.22-2.003-.659-1.106-.879-1.106-2.303 0-3.182s2.9-.879 4.006 0l.415.33M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                            </svg>
                        </div>
                        <div>
                            <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Total Nilai Stok</span>
                            <p class="text-2xl font-extrabold text-slate-800 -mt-0.5" id="sum-total-value">—</p>
                        </div>
                    </div>
                </div>

                <div class="bg-white border border-slate-100 rounded-2xl p-5 shadow-[0_4px_20px_rgba(15,23,42,0.02)]">
                    <div class="flex items-center gap-3">
                        <div class="w-10 h-10 rounded-xl bg-amber-50 flex items-center justify-center text-amber-600 shrink-0">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-5 h-5">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m9-.75a9 9 0 11-18 0 9 9 0 0118 0zm-9 3.75h.008v.008H12v-.008z" />
                            </svg>
                        </div>
                        <div>
                            <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Stok Menipis</span>
                            <p class="text-2xl font-extrabold text-slate-800 -mt-0.5" id="sum-low-stock">—</p>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Filter & Table Card -->
            <div class="bg-white border border-slate-100 rounded-3xl shadow-[0_4px_20px_rgba(15,23,42,0.02)] overflow-hidden">
                <!-- Header -->
                <div class="p-6 border-b border-slate-100 flex flex-wrap items-center justify-between gap-4">
                    <div class="flex items-center gap-2">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-5 h-5 text-emerald-700">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6h16.5M3.75 12h16.5m-16.5 6h16.5" />
                        </svg>
                        <h3 class="text-sm font-extrabold text-slate-800 uppercase tracking-wider">Daftar Suku Cadang</h3>
                        <span class="text-xs text-slate-400 font-semibold ml-2" id="filter-count"></span>
                    </div>
                    <div class="flex items-center gap-3">
                        <!-- Search -->
                        <div class="relative">
                            <input type="text" id="search-input" placeholder="Cari produk atau SKU..." oninput="filterTable()"
                                class="w-56 bg-slate-50 border border-slate-200 rounded-xl pl-9 pr-3 py-2 text-xs font-semibold text-slate-700 placeholder:text-slate-400 focus:outline-none focus:border-emerald-500 focus:bg-white transition-all">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="m21 21-5.197-5.197m0 0A7.5 7.5 0 1 0 5.196 5.196a7.5 7.5 0 0 0 10.607 10.607Z" />
                            </svg>
                        </div>
                        <!-- Filter: Low stock only -->
                        <label class="flex items-center gap-2 text-xs font-semibold text-slate-500 cursor-pointer select-none">
                            <input type="checkbox" id="low-stock-filter" onchange="filterTable()"
                                class="w-4 h-4 rounded border-slate-300 text-emerald-700 focus:ring-emerald-500 cursor-pointer">
                            Stok Menipis
                        </label>
                        <!-- Export CSV -->
                        <button onclick="exportCsv()"
                            class="flex items-center gap-1.5 px-3 py-2 bg-emerald-50 hover:bg-emerald-100 text-emerald-700 rounded-xl text-xs font-bold transition-all cursor-pointer">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-4 h-4">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75V16.5M16.5 12L12 16.5m0 0L7.5 12m4.5 4.5V3" />
                            </svg>
                            Export CSV
                        </button>
                        <button type="button" onclick="TableRowTools.copyTableAsTSV(document.getElementById('report-tbody').closest('table')).then(() => showToast('Tabel disalin (format TSV).'))"
                            class="px-3 py-2 rounded-xl text-xs font-bold border border-slate-200 text-slate-600 hover:bg-slate-50 transition-all cursor-pointer">
                            Salin Tabel
                        </button>
                    </div>
                </div>

                <!-- Table -->
                <div class="overflow-x-auto">
                    <table class="w-full border-collapse text-left text-xs text-slate-600">
                        <thead>
                            <tr class="bg-slate-50/50 border-b border-slate-100 text-[10px] font-bold text-slate-400 tracking-wider uppercase select-none">
                                <th class="px-5 py-4 w-10">No</th>
                                <th class="px-5 py-4">SKU</th>
                                <th class="px-5 py-4">Nama Produk</th>
                                <th class="px-5 py-4">Kategori</th>
                                <th class="px-5 py-4">Merek</th>
                                <th class="px-5 py-4 text-right">Stok</th>
                                <th class="px-5 py-4 text-right">Min. Stok</th>
                                <th class="px-5 py-4 text-right">Harga (Rp)</th>
                                <th class="px-5 py-4 text-right">Nilai Stok</th>
                                <th class="px-5 py-4">Lokasi Rak</th>
                                <th class="px-5 py-4 text-center">Status</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-50 font-medium" id="report-tbody">
                            <tr><td colspan="11" class="px-5 py-10 text-center text-slate-400">Memuat data...</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>

        </div>
    </main>

    @include('partials.footer-scripts')

    <script src="{{ asset('js/inline-table-tools.js') }}?v={{ filemtime(public_path('js/inline-table-tools.js')) }}"></script>
    <script>
        let reportData = [];
        let srCategories = [];
        let srBrands = [];
        let srRacks = [];
        let srActiveEntityId = null; // currently switched-in gudang (null = "Semua Gudang")

        // ── Load data ──
        async function loadReport() {
            try {
                const [res, catRes, brandRes, rackRes, entityRes] = await Promise.all([
                    fetch('/api/warehouse/stock-report'),
                    fetch('/api/categories'),
                    fetch('/api/brands'),
                    fetch('/api/rack-locations'),
                    fetch('/api/warehouse/active-entity'),
                ]);
                const json = await res.json();
                reportData = json.products;
                srCategories = await catRes.json();
                srBrands = await brandRes.json();
                srRacks = await rackRes.json();
                srActiveEntityId = (await entityRes.json()).entity_id ?? null;

                // Summary cards
                document.getElementById('sum-total-products').textContent = json.summary.total_products;
                document.getElementById('sum-total-stock').textContent = json.summary.total_stock.toLocaleString();
                document.getElementById('sum-total-value').textContent = 'Rp ' + Math.round(json.summary.total_value).toLocaleString();
                document.getElementById('sum-low-stock').textContent = json.summary.low_stock;

                renderTable(reportData);
            } catch (e) {
                document.getElementById('report-tbody').innerHTML =
                    '<tr><td colspan="11" class="px-5 py-10 text-center text-red-400 font-semibold">Gagal memuat data</td></tr>';
            }
        }

        // ── Render table ──
        function renderTable(data) {
            const tbody = document.getElementById('report-tbody');
            if (!data.length) {
                tbody.innerHTML = '<tr><td colspan="11" class="px-5 py-10 text-center text-slate-400">Tidak ada data</td></tr>';
                document.getElementById('filter-count').textContent = '';
                return;
            }

            document.getElementById('filter-count').textContent = data.length + ' produk';

            tbody.innerHTML = data.map((p, i) => {
                const stok = p.stock ?? 0;
                const minStok = p.min_stock ?? 0;
                const nilai = stok * p.price;
                const isLow = minStok > 0 && stok <= minStok;

                const rowClass = isLow ? 'bg-amber-50/30' : '';

                return `<tr class="${rowClass} hover:bg-slate-50/50 transition-colors" data-product-id="${p.id}">
                    <td class="px-5 py-3 text-slate-400">${i + 1}</td>
                    <td class="px-5 py-3 font-mono text-[11px] text-slate-500" data-field="sku">${p.sku || '-'}</td>
                    <td class="px-5 py-3 font-semibold text-slate-700" data-field="name">${escHtml(p.name)}</td>
                    <td class="px-5 py-3 text-slate-500" data-field="category">${escHtml(p.category)}</td>
                    <td class="px-5 py-3 text-slate-500" data-field="brand">${escHtml(p.brand)}</td>
                    <td class="px-5 py-3 text-right font-extrabold ${stok === 0 ? 'text-red-600' : 'text-slate-800'}" data-field="stock">${Math.round(stok)}</td>
                    <td class="px-5 py-3 text-right text-slate-500" data-field="min_stock">${minStok}</td>
                    <td class="px-5 py-3 text-right text-slate-600" data-field="price">${fmtRp(p.price)}</td>
                    <td class="px-5 py-3 text-right font-semibold text-slate-700" data-field="stock_value">${fmtRp(nilai)}</td>
                    <td class="px-5 py-3 text-slate-500" data-field="rack">${escHtml(p.rack)}</td>
                    <td class="px-5 py-3 text-center" data-field="status">${statusBadge(stok, minStok)}</td>
                </tr>`;
            }).join('');

            tbody.querySelectorAll('tr[data-product-id]').forEach(tr => {
                const p = reportData.find(x => x.id === Number(tr.dataset.productId));
                if (p) wireStockReportCellEditors(tr, p);
            });
        }

        // ===== Click-to-edit: SKU/Nama/Kategori/Merek/Min. Stok/Lokasi Rak/Harga are
        // real Product fields with an existing update endpoint (PUT /api/products/{id},
        // same one master-data/catalog use). Harga here is always price_tier_1 (this page
        // has no tier selector, unlike admin/catalog), so there is no ambiguity about
        // which column a save targets.
        //
        // Stok is NOT a raw column -- it's SUM(stock_batches.quantity_remaining) -- so it
        // is never PUT directly. Editing it posts to POST /api/warehouse/stock-adjust,
        // which turns the edit into a stock-opname adjustment (surplus -> new StockBatch,
        // shortage -> FIFO deduction across existing batches), the same mechanism
        // WarehouseController::storeStockOpname/executeStockOpnameSingle already use, and
        // logs an AuditLog entry server-side. When a gudang is switched in via the header
        // switcher, srActiveEntityId is sent along so the edit is scoped to that warehouse
        // (matching the scoped figure shown here) instead of the product's total stock.
        // Nilai Stok and Status are pure derivations of Stok x Harga, so they are
        // recomputed client-side after a successful save instead of being separately
        // editable.

        function statusBadge(stok, minStok) {
            const isLow = minStok > 0 && stok <= minStok;
            if (stok === 0) {
                return '<span class="inline-block px-2 py-0.5 rounded-full text-[9px] font-bold bg-red-50 text-red-600 border border-red-200">Kosong</span>';
            }
            if (isLow) {
                return '<span class="inline-block px-2 py-0.5 rounded-full text-[9px] font-bold bg-amber-50 text-amber-700 border border-amber-200">Menipis</span>';
            }
            return '<span class="inline-block px-2 py-0.5 rounded-full text-[9px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">Tersedia</span>';
        }

        async function saveProductField(p, field, value) {
            const res = await fetch(`/api/products/${p.id}`, {
                method: 'PUT',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
                    'Accept': 'application/json',
                },
                body: JSON.stringify({ [field]: value }),
            });
            if (!res.ok) {
                const err = await res.json();
                if (res.status === 422 && err.errors) {
                    const firstField = Object.keys(err.errors)[0];
                    if (firstField === 'sku') {
                        throw { message: 'SKU sudah dipakai produk lain, pilih SKU yang berbeda.' };
                    }
                    throw { message: err.errors[firstField][0] };
                }
                throw { message: err.message || 'Gagal menyimpan perubahan.' };
            }
            return res.json();
        }

        async function saveStockAdjustment(p, newStock) {
            const res = await fetch('/api/warehouse/stock-adjust', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
                    'Accept': 'application/json',
                },
                body: JSON.stringify({
                    product_id: p.id,
                    stock: newStock,
                    entity_id: srActiveEntityId,
                }),
            });
            const body = await res.json();
            if (!res.ok || !body.success) {
                throw { message: body.message || 'Gagal menyesuaikan stok.' };
            }
            return body;
        }

        function wireStockReportCellEditors(tr, p) {
            // Response merging is deliberately narrow (not a full-object Object.assign):
            // PUT /api/products/{id} returns 'category'/'brand'/'rackLocation' as loaded
            // relation objects, which would clobber this page's plain name strings (used
            // for display, search, and TSV copy) if merged wholesale.

            TableRowTools.makeCellEditable(tr.querySelector('[data-field="sku"]'), {
                getValue: () => p.sku,
                onSave: (value) => saveProductField(p, 'sku', value),
                onSaved: (value) => { p.sku = value; },
            });

            TableRowTools.makeCellEditable(tr.querySelector('[data-field="name"]'), {
                getValue: () => p.name,
                onSave: (value) => saveProductField(p, 'name', value),
                onSaved: (value) => { p.name = value; },
            });

            TableRowTools.makeCellEditable(tr.querySelector('[data-field="category"]'), {
                type: 'select',
                options: srCategories.map(c => ({ value: c.id, label: c.name })),
                getValue: () => p.category_id,
                onSave: (value) => saveProductField(p, 'category_id', Number(value)),
                onSaved: (value) => {
                    p.category_id = Number(value);
                    p.category = (srCategories.find(c => String(c.id) === String(value)) || {}).name || '-';
                },
                formatDisplay: (value) => escHtml((srCategories.find(c => String(c.id) === String(value)) || {}).name || '-'),
            });

            TableRowTools.makeCellEditable(tr.querySelector('[data-field="brand"]'), {
                type: 'select',
                options: srBrands.map(b => ({ value: b.id, label: b.name })),
                getValue: () => p.brand_id,
                onSave: (value) => saveProductField(p, 'brand_id', Number(value)),
                onSaved: (value) => {
                    p.brand_id = Number(value);
                    p.brand = (srBrands.find(b => String(b.id) === String(value)) || {}).name || '-';
                },
                formatDisplay: (value) => escHtml((srBrands.find(b => String(b.id) === String(value)) || {}).name || '-'),
            });

            TableRowTools.makeCellEditable(tr.querySelector('[data-field="min_stock"]'), {
                type: 'number',
                getValue: () => p.min_stock,
                onSave: (value) => saveProductField(p, 'min_stock_threshold', Number(value)),
                onSaved: (value) => {
                    p.min_stock = Number(value);
                    refreshDerivedStockCells(tr, p);
                },
            });

            TableRowTools.makeCellEditable(tr.querySelector('[data-field="rack"]'), {
                type: 'select',
                options: [{ value: '', label: '(Tanpa Rak)' }].concat(srRacks.map(r => ({ value: r.id, label: r.code }))),
                getValue: () => p.rack_location_id || '',
                onSave: (value) => saveProductField(p, 'rack_location_id', value ? Number(value) : null),
                onSaved: (value) => {
                    p.rack_location_id = value ? Number(value) : null;
                    p.rack = value ? ((srRacks.find(r => String(r.id) === String(value)) || {}).code || '-') : '-';
                },
                formatDisplay: (value) => escHtml(value ? ((srRacks.find(r => String(r.id) === String(value)) || {}).code || '-') : '-'),
            });

            TableRowTools.makeCellEditable(tr.querySelector('[data-field="price"]'), {
                type: 'number',
                getValue: () => p.price,
                onSave: (value) => saveProductField(p, 'price_tier_1', Number(value)),
                onSaved: (value) => {
                    p.price = Number(value);
                    refreshDerivedStockCells(tr, p);
                },
                formatDisplay: (value) => fmtRp(Number(value)),
            });

            TableRowTools.makeCellEditable(tr.querySelector('[data-field="stock"]'), {
                type: 'number',
                step: '0.0001',
                getValue: () => p.stock,
                onSave: (value) => saveStockAdjustment(p, Number(value)),
                onSaved: (value) => {
                    p.stock = Number(value);
                    refreshDerivedStockCells(tr, p);
                },
                formatDisplay: (value) => Math.round(Number(value)),
            });
        }

        // Recompute the cells that derive from Stok x Harga after either one changes,
        // without a full table reload.
        function refreshDerivedStockCells(tr, p) {
            const stok = p.stock ?? 0;
            const minStok = p.min_stock ?? 0;

            const stockTd = tr.querySelector('[data-field="stock"]');
            if (stockTd) stockTd.classList.toggle('text-red-600', stok === 0);
            if (stockTd) stockTd.classList.toggle('text-slate-800', stok !== 0);

            const valueTd = tr.querySelector('[data-field="stock_value"]');
            if (valueTd) valueTd.textContent = fmtRp(stok * p.price);

            const statusTd = tr.querySelector('[data-field="status"]');
            if (statusTd) statusTd.innerHTML = statusBadge(stok, minStok);

            tr.classList.toggle('bg-amber-50/30', minStok > 0 && stok <= minStok);
        }

        // ── Filter ──
        function filterTable() {
            const q = document.getElementById('search-input').value.toLowerCase().trim();
            const lowOnly = document.getElementById('low-stock-filter').checked;

            let filtered = reportData;

            if (q) {
                filtered = filtered.filter(p =>
                    (p.name && p.name.toLowerCase().includes(q)) ||
                    (p.sku && p.sku.toLowerCase().includes(q)) ||
                    (p.category && p.category.toLowerCase().includes(q)) ||
                    (p.brand && p.brand.toLowerCase().includes(q))
                );
            }

            if (lowOnly) {
                filtered = filtered.filter(p => {
                    const stok = p.stock ?? 0;
                    const minStok = p.min_stock ?? 0;
                    return minStok > 0 && stok <= minStok;
                });
            }

            renderTable(filtered);
        }

        // ── Export CSV ──
        function exportCsv() {
            const rows = [['SKU', 'Nama Produk', 'Kategori', 'Merek', 'Stok', 'Min Stok', 'Harga', 'Nilai Stok', 'Lokasi Rak', 'Status']];
            reportData.forEach(p => {
                const stok = p.stock ?? 0;
                const minStok = p.min_stock ?? 0;
                const isLow = minStok > 0 && stok <= minStok;
                let status = 'Tersedia';
                if (stok === 0) status = 'Kosong';
                else if (isLow) status = 'Menipis';
                rows.push([
                    p.sku || '',
                    p.name,
                    p.category,
                    p.brand,
                    Math.round(stok),
                    minStok,
                    p.price,
                    Math.round(stok * p.price),
                    p.rack,
                    status
                ]);
            });

            const csv = rows.map(r => r.map(v => '"' + String(v).replace(/"/g, '""') + '"').join(',')).join('\n');
            const blob = new Blob(['\uFEFF' + csv], { type: 'text/csv;charset=utf-8;' });
            const url = URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.href = url;
            a.download = 'laporan-stok-' + new Date().toISOString().slice(0, 10) + '.csv';
            a.click();
            URL.revokeObjectURL(url);
        }

        // ── Helpers ──
        function escHtml(t) { return (t ?? '').replace(/[&<>"']/g, ''); }
        function fmtRp(v) {
            const n = Math.round(v ?? 0);
            return n ? n.toLocaleString('id-ID') : '0';
        }

        document.addEventListener('DOMContentLoaded', loadReport);
    </script>

</body>
</html>