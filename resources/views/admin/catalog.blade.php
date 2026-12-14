@include('partials.head', ['title' => 'Katalog Produk - Bengkel Pro'])

@php $PT = \App\Support\PriceTiers::all(); @endphp
<body class="h-full bg-slate-50 flex overflow-hidden">

    @include('partials.sidebar-universal', ['active' => 'katalog'])

    <main class="flex-1 flex flex-col min-w-0 overflow-y-auto">
        @include('partials.header-admin')

        <div class="p-8 space-y-8">

            <!-- Page Title -->
            <div>
                <h2 class="text-2xl font-extrabold text-slate-800 tracking-tight">Katalog Harga & Stok</h2>
                <p class="text-slate-400 text-sm mt-1">Generate katalog produk dalam format PDF atau Excel. Bisa difilter per kategori dan brand.</p>
            </div>

            <!-- Configuration Section -->
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
                <!-- Filters -->
                <div class="lg:col-span-2 bg-white border border-slate-100 rounded-2xl p-6 shadow-sm">
                    <div class="flex items-center gap-2 mb-4">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-5 h-5 text-emerald-700">
                            <path stroke-linecap="round" stroke-linejoin="round" d="m21 21-5.197-5.197m0 0A7.5 7.5 0 1 0 5.196 5.196a7.5 7.5 0 0 0 10.607 10.607Z" />
                        </svg>
                        <h3 class="text-sm font-bold text-slate-800">Filter & Konfigurasi</h3>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <!-- Search bar (live, debounced) — inline with the other filters -->
                        <div class="md:col-span-2">
                            <label class="text-xs font-semibold text-slate-500 block mb-1.5">Cari Produk</label>
                            <div class="relative" id="search-wrap">
                                <input type="text" id="filter-search"
                                       placeholder="Ketik nama, SKU, atau barcode..."
                                       class="w-full pl-10 pr-4 py-2.5 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-emerald-300 bg-white"
                                       autocomplete="off" spellcheck="false">
                                <svg class="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-slate-400"
                                     xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round"
                                          d="M21 21l-4.35-4.35m1.14-4.65A7.5 7.5 0 1 1 10.5 3a7.5 7.5 0 0 1 7.5 7.5Z" />
                                </svg>
                                <ul id="search-dropdown"
                                    class="hidden absolute z-40 mt-1 w-full max-h-72 overflow-y-auto bg-white border border-slate-200 rounded-xl shadow-lg text-sm py-1 divide-y divide-slate-100">
                                </ul>
                            </div>
                        </div>

                        <div>
                            <label class="text-xs font-semibold text-slate-500 block mb-1.5">Kategori</label>
                            <select id="filter-category" data-searchable class="w-full border border-slate-200 rounded-xl px-3 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-emerald-300 bg-white">
                                <option value="">Semua Kategori</option>
                            </select>
                        </div>

                        <div>
                            <label class="text-xs font-semibold text-slate-500 block mb-1.5">Brand</label>
                            <select id="filter-brand" data-searchable class="w-full border border-slate-200 rounded-xl px-3 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-emerald-300 bg-white">
                                <option value="">Semua Brand</option>
                            </select>
                        </div>

                        <div>
                            <label class="text-xs font-semibold text-slate-500 block mb-1.5">Gudang</label>
                            <select id="filter-warehouse" data-searchable onchange="previewCatalog()" class="w-full border border-slate-200 rounded-xl px-3 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-emerald-300 bg-white">
                                <option value="">Semua Gudang</option>
                            </select>
                        </div>

                        <div>
                            <label class="text-xs font-semibold text-slate-500 block mb-1.5">Supplier</label>
                            <select id="filter-supplier" data-searchable onchange="previewCatalog()" class="w-full border border-slate-200 rounded-xl px-3 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-emerald-300 bg-white">
                                <option value="">Semua Supplier</option>
                            </select>
                        </div>

                        <div>
                            <label class="text-xs font-semibold text-slate-500 block mb-1.5">Tier Harga Tampil</label>
                            <select id="filter-tier" class="w-full border border-slate-200 rounded-xl px-3 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-emerald-300 bg-white">
                                @foreach($PT as $t)
                                    @if($t['active'])<option value="{{ $t['tier'] }}">{{ $t['label'] }}</option>@endif
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <label class="text-xs font-semibold text-slate-500 block mb-1.5">Stok</label>
                            <select id="filter-instock" class="w-full border border-slate-200 rounded-xl px-3 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-emerald-300 bg-white">
                                <option value="0">Tampilkan Semua</option>
                                <option value="1">Hanya Stok Tersedia</option>
                            </select>
                        </div>
                    </div>

                    <!-- Bengkel Info -->
                    <div class="mt-5 pt-5 border-t border-slate-100">
                        <div class="flex items-center gap-2 mb-3">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-4 h-4 text-emerald-600">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6h16.5M3.75 12h16.5m-16.5 6h16.5" />
                            </svg>
                            <h4 class="text-xs font-semibold text-slate-500">Info Header Katalog (untuk PDF)</h4>
                        </div>
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                            <div>
                                <label class="text-[11px] font-semibold text-slate-400 block mb-1">Nama Bengkel</label>
                                <input type="text" id="bengkel-name" value="BengkelPro" class="w-full border border-slate-200 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-emerald-300">
                            </div>
                            <div>
                                <label class="text-[11px] font-semibold text-slate-400 block mb-1">Alamat</label>
                                <input type="text" id="bengkel-address" placeholder="Jl. Contoh No. 123" class="w-full border border-slate-200 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-emerald-300">
                            </div>
                            <div>
                                <label class="text-[11px] font-semibold text-slate-400 block mb-1">Telepon</label>
                                <input type="text" id="bengkel-phone" placeholder="0812-xxxx-xxxx" class="w-full border border-slate-200 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-emerald-300">
                            </div>
                        </div>
                    </div>

                    <!-- Action Buttons -->
                    <div class="mt-5 pt-4 border-t border-slate-100 flex flex-wrap justify-end gap-3">
                        <button onclick="previewCatalog()" class="bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold py-2.5 px-5 rounded-xl text-sm transition-all flex items-center gap-1.5">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-4 h-4">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 0 1 0-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178Z M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z" />
                            </svg>
                            Preview
                        </button>
                        <button onclick="downloadCatalog('pdf')" class="bg-rose-500 hover:bg-rose-600 text-white font-bold py-2.5 px-5 rounded-xl text-sm transition-all flex items-center gap-1.5">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-4 h-4">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 0 0-3.375-3.375h-1.5A1.125 1.125 0 0 1 13.5 7.125v-1.5A3.375 3.375 0 0 0 10.125 2.25H8.25m0 12.75h7.5m-7.5 3H12M10.5 2.25H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 0 0-9-9Z" />
                            </svg>
                            Download PDF
                        </button>
                        <button onclick="downloadCatalog('excel')" class="bg-[#13B077] hover:bg-[#0f9966] text-white font-bold py-2.5 px-5 rounded-xl text-sm transition-all flex items-center gap-1.5">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-4 h-4">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75V16.5M16.5 12 12 16.5m0 0L7.5 12m4.5 4.5V3" />
                            </svg>
                            Download Excel
                        </button>
                    </div>
                </div>

                <!-- Quick Stats -->
                <div class="space-y-4">
                    <div class="bg-white border border-slate-100 rounded-2xl p-6 shadow-sm">
                        <span class="text-xs font-semibold text-slate-400 uppercase tracking-wider">Total Produk</span>
                        <span id="stat-total-products" class="text-3xl font-extrabold text-slate-800 block mt-1">-</span>
                    </div>
                    <div class="bg-white border border-slate-100 rounded-2xl p-6 shadow-sm">
                        <span class="text-xs font-semibold text-slate-400 uppercase tracking-wider">Hasil Filter</span>
                        <span id="stat-filtered-products" class="text-3xl font-extrabold text-[#13B077] block mt-1">-</span>
                    </div>
                    <div class="bg-white border border-slate-100 rounded-2xl p-6 shadow-sm">
                        <span class="text-xs font-semibold text-slate-400 uppercase tracking-wider">Kategori</span>
                        <span id="stat-categories" class="text-3xl font-extrabold text-slate-800 block mt-1">-</span>
                    </div>
                </div>
            </div>

            <!-- Preview Table -->
            <div class="bg-white border border-slate-100 rounded-2xl p-6 shadow-sm">
                <!-- K100b: tab Produk / Non-Inventaris / Bundling (jasa tidak masuk katalog); PDF/Excel mengikuti tab aktif -->
                <div id="catalog-type-tabs" class="flex flex-wrap gap-1.5 mb-4">
                    <button type="button" data-ptype="product" onclick="setCatalogType('product')" class="px-4 py-2 rounded-xl text-xs font-bold border cursor-pointer">Produk</button>
                    <button type="button" data-ptype="non_inventory" onclick="setCatalogType('non_inventory')" class="px-4 py-2 rounded-xl text-xs font-bold border cursor-pointer">Non-Inventaris</button>
                    <button type="button" data-ptype="bundle" onclick="setCatalogType('bundle')" class="px-4 py-2 rounded-xl text-xs font-bold border cursor-pointer">Bundling</button>
                </div>
                <div class="flex justify-between items-center mb-4">
                    <h3 class="text-lg font-bold text-slate-800">Preview Katalog</h3>
                    <div class="flex items-center gap-3">
                        <span id="preview-count" class="text-xs text-slate-400"></span>
                        <button type="button" onclick="TableRowTools.copyTableAsTSV(document.getElementById('catalog-tbody').closest('table')).then(() => showToast('Tabel disalin (format TSV).'))"
                            class="px-3 py-1.5 rounded-lg text-[11px] font-bold border border-slate-200 text-slate-600 hover:bg-slate-50 transition-all cursor-pointer">
                            Salin Tabel
                        </button>
                    </div>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-sm" data-editable data-resource="/api/products">
                        <thead>
                            <tr class="text-left text-xs text-slate-400 uppercase tracking-wider border-b border-slate-100">
                                <th class="pb-3 pr-4" data-readonly>No</th>
                                <th class="pb-3 pr-4" data-field="sku" data-type="text">SKU</th>
                                <th class="pb-3 pr-4" data-readonly>Barcode</th>
                                <th class="pb-3 pr-4" data-field="name" data-type="text">Nama Produk</th>
                                <th class="pb-3 pr-4" data-field="category_id" data-type="select" data-options="catalogCategoryOptions">Kategori</th>
                                <th class="pb-3 pr-4" data-field="brand_id" data-type="select" data-options="catalogBrandOptions">Brand</th>
                                <!-- Harga is intentionally NOT wired through the delegated
                                mechanism: the field it must PUT to (price_tier_1..4) is
                                decided per-row by p.price_tier, which the declarative
                                contract can't express (one static data-field per column).
                                Marked data-field here only so verify-editable-tables.js
                                accounts for it; the <td> below uses data-manual-field
                                instead of data-field so delegation ignores it, and it's
                                wired directly via TableRowTools.makeCellEditable(). -->
                                <th class="pb-3 pr-4 text-right" data-field="price" data-type="number" data-money>Harga</th>
                                <th class="pb-3 text-center" data-readonly>Stok</th>
                            </tr>
                        </thead>
                        <tbody id="catalog-tbody">
                            <tr><td colspan="8" class="py-8 text-center text-slate-400">Klik "Preview" untuk melihat data katalog.</td></tr>
                        </tbody>
                    </table>
                </div>
                <div id="catalog-pager" class="hidden flex flex-wrap items-center justify-between gap-2 pt-4 text-xs text-slate-500"></div>
            </div>

        </div>
    </main>

    <script src="{{ asset('js/inline-table-tools.js') }}?v={{ filemtime(public_path('js/inline-table-tools.js')) }}"></script>
    <script src="{{ asset('js/server-pager.js') }}?v={{ filemtime(public_path('js/server-pager.js')) }}"></script>
    <script>
        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content;
        let catalogProducts = {}; // id -> product row data, kept in sync with edits
        let catalogCategories = [];
        let catalogBrands = [];
        // K99b: pratinjau dimuat per halaman dari server (15 rb+ produk); filter/cari/urut dikerjakan server.
        let catalogPage = 1;
        const CATALOG_PER_PAGE = 50;
        const catalogPager = ServerPager.mount(document.getElementById('catalog-pager'), n => { catalogPage = n; loadCatalog(); });

        function formatRp(val) {
            return new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', minimumFractionDigits: 0 }).format(val).replace('IDR', 'Rp');
        }

        function getFilterParams() {
            const params = new URLSearchParams();
            const cat = document.getElementById('filter-category').value;
            const brand = document.getElementById('filter-brand').value;
            const tier = document.getElementById('filter-tier').value;
            const inStock = document.getElementById('filter-instock').value;
            const q = document.getElementById('filter-search') ? document.getElementById('filter-search').value.trim() : '';
            const name = document.getElementById('bengkel-name').value;
            const address = document.getElementById('bengkel-address').value;
            const phone = document.getElementById('bengkel-phone').value;

            params.append('product_type', catalogType);
            if (cat) params.append('category_id', cat);
            if (brand) params.append('brand_id', brand);
            const wh = document.getElementById('filter-warehouse').value;
            const sup = document.getElementById('filter-supplier').value;
            if (wh) params.append('warehouse_id', wh);
            if (sup) params.append('supplier_id', sup);
            params.append('price_tier', tier);
             if (inStock === '1') params.append('in_stock', '1');
             if (q) params.append('q', q);
            if (name) params.append('bengkel_name', name);
            if (address) params.append('bengkel_address', address);
            if (phone) params.append('bengkel_phone', phone);

            return params.toString();
        }

        // ------------------------------------------------------------------
        // Catalog search autocomplete. Deliberately NOT built on
        // public/js/searchable-select.js: that helper wraps a native <select>
        // and renders each option as a single plain-text label, whereas the
        // catalog search needs rich, free-text suggestions (name + SKU +
        // category + brand + tier price + stock, zero-stock marker, match
        // highlighting, keyboard nav). Its header also says "do not edit in
        // place", so a dedicated, self-contained combobox is used instead.
        // One data source: it reuses /api/catalog/preview (which now accepts q=).
        // ------------------------------------------------------------------
        let searchDebounce = null;
        let lastSuggestions = [];
        let dropdownHighlight = -1;

        function escapeHtml(s) {
            return String(s == null ? '' : s).replace(/[&<>"']/g, c =>
                ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
        }
        function highlightMatch(text, term) {
            const t = escapeHtml(text);
            const q = (term || '').trim();
            if (!q) return t;
            const esc = q.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
            try {
                return t.replace(new RegExp('(' + esc + ')', 'gi'),
                    '<mark class="bg-emerald-200 text-emerald-900 rounded px-0.5">$1</mark>');
            } catch (e) { return t; }
        }

        function closeSearchDropdown() {
            const ul = document.getElementById('search-dropdown');
            if (ul) ul.classList.add('hidden');
            lastSuggestions = [];
            dropdownHighlight = -1;
        }

        function renderSearchDropdown(products, term) {
            const ul = document.getElementById('search-dropdown');
            if (!ul) return;
            lastSuggestions = (products || []).slice(0, 10);
            dropdownHighlight = -1;
            ul.innerHTML = '';

            if (!lastSuggestions.length) {
                const li = document.createElement('li');
                li.className = 'px-3 py-3 text-xs text-slate-400';
                li.innerHTML = 'Tidak ada hasil untuk <span class="font-semibold">"' + escapeHtml(term) + '"</span>.';
                ul.appendChild(li);
            } else {
                lastSuggestions.forEach((p, idx) => {
                    const stockChip = p.stock > 10
                        ? 'bg-emerald-100 text-emerald-700'
                        : (p.stock > 0 ? 'bg-amber-100 text-amber-700' : 'bg-rose-100 text-rose-700');
                    const li = document.createElement('li');
                    li.className = 'px-3 py-2 cursor-pointer hover:bg-emerald-50 last:border-0';
                    li.dataset.idx = String(idx);
                    li.innerHTML =
                        '<div class="flex items-center justify-between gap-2">' +
                        '  <div class="min-w-0 flex-1">' +
                        '    <div class="font-medium text-slate-800 leading-tight">' + highlightMatch(p.name, term) + '</div>' +
                        '    <div class="text-xs text-slate-400 font-mono">' + escapeHtml(p.sku) + '</div>' +
                        '    <div class="text-xs text-slate-400">' + escapeHtml(p.category || '-') + ' \u00b7 ' + escapeHtml(p.brand || '-') + '</div>' +
                        '  </div>' +
                        '  <div class="text-right shrink-0">' +
                        '    <div class="text-sm font-semibold text-slate-800">' + formatRp(p.price) + '</div>' +
                        '    <span class="inline-block px-1.5 py-0.5 rounded text-[10px] font-bold ' + stockChip + '">' + (p.stock > 0 ? p.stock : 'Habis') + '</span>' +
                        '  </div>' +
                        '</div>';
                    li.addEventListener('mousedown', function (e) {
                        e.preventDefault(); // keep input focus so selection isn't lost
                        chooseSuggestionFromDropdown(p);
                    });
                    ul.appendChild(li);
                });
            }
            ul.classList.remove('hidden');
        }

        function updateDropdownHighlight(items) {
            items.forEach((li, i) => li.classList.toggle('bg-emerald-100', i === dropdownHighlight));
            if (items[dropdownHighlight]) items[dropdownHighlight].scrollIntoView({ block: 'nearest' });
        }

        function chooseSuggestionFromDropdown(p) {
            const input = document.getElementById('filter-search');
            input.value = p.name;
            closeSearchDropdown();
            clearTimeout(searchDebounce);
            loadCatalog({ withDropdown: false });
        }

        // Core loader: fetch filtered products, refresh stats + filter dropdowns,
        // render the table (re-wiring every data-manual-field Harga/Stok cell so
        // editing survives every re-render, including after a search) and, when
        // requested, the autocomplete dropdown.
        async function loadCatalog(opts) {
            opts = opts || {};
            try {
                const res = await fetch('/api/catalog/preview?' + getFilterParams() + '&per_page=' + CATALOG_PER_PAGE + '&page=' + catalogPage);
                const data = await res.json();
                const meta = data.meta || { current_page: 1, last_page: 1, from: 0, to: 0, total: data.products.length };
                if (meta.last_page && catalogPage > meta.last_page) { catalogPage = meta.last_page; return loadCatalog(opts); }

                // Update stats
                document.getElementById('stat-total-products').textContent = data.all_total ?? data.total;
                document.getElementById('stat-filtered-products').textContent = data.total;
                document.getElementById('stat-categories').textContent = data.categories.length;
                document.getElementById('preview-count').textContent = data.total + ' produk ditemukan';
                catalogPager.update(meta, 'produk');

                // Populate filter dropdowns (only first time)
                const catSelect = document.getElementById('filter-category');
                if (catSelect.options.length <= 1) {
                    data.categories.forEach(c => {
                        const opt = document.createElement('option');
                        opt.value = c.id;
                        opt.textContent = c.name;
                        catSelect.appendChild(opt);
                    });
                }

                [['filter-warehouse', data.warehouses], ['filter-supplier', data.suppliers]].forEach(([id, rows]) => {
                    const sel = document.getElementById(id);
                    if (sel.options.length <= 1) (rows || []).forEach(r => sel.appendChild(new Option(r.name, r.id)));
                });

                const brandSelect = document.getElementById('filter-brand');
                if (brandSelect.options.length <= 1) {
                    data.brands.forEach(b => {
                        const opt = document.createElement('option');
                        opt.value = b.id;
                        opt.textContent = b.name;
                        brandSelect.appendChild(opt);
                    });
                }

                catalogCategories = data.categories;
                catalogBrands = data.brands;

                // Render table (table render re-wires manual editors every time)
                renderCatalogTable(data, (meta.from || 1) - 1);

                if (opts.withDropdown) {
                    renderSearchDropdown(data.products, document.getElementById('filter-search').value.trim());
                } else {
                    closeSearchDropdown();
                }
            } catch (e) {
                console.error('Preview failed:', e);
            }
        }

        function renderCatalogTable(data, offset) {
            offset = offset || 0;
            const tbody = document.getElementById('catalog-tbody');
            if (data.products.length === 0) {
                tbody.innerHTML = '<tr><td colspan="8" class="py-8 text-center text-slate-400">Tidak ada produk yang sesuai filter.</td></tr>';
                return;
            }

            catalogProducts = {};
            data.products.forEach(p => { catalogProducts[p.id] = p; });

            tbody.innerHTML = data.products.map((p, i) => {
                return `
                <tr class="border-b border-slate-50 hover:bg-slate-50/50 transition-all ${i % 2 === 1 ? 'bg-slate-50/30' : ''}" data-product-id="${p.id}" data-id="${p.id}">
                    <td class="py-2.5 pr-4 text-slate-400">${offset + i + 1}</td>
                    <td class="py-2.5 pr-4 font-mono text-xs text-slate-600" data-field="sku">${p.sku}</td>
                    <td class="py-2.5 pr-4 font-mono barcode-text barcode-dense">${escapeHtml(p.barcode || '-')}</td>
                    <td class="py-2.5 pr-4 font-medium text-slate-800" data-field="name">${p.name}</td>
                    <td class="py-2.5 pr-4 text-slate-500" data-field="category_id" data-value="${p.category_id ?? ''}">${p.category}</td>
                    <td class="py-2.5 pr-4 text-slate-500" data-field="brand_id" data-value="${p.brand_id ?? ''}">${p.brand}</td>
                    <td class="py-2.5 pr-4 text-right font-semibold text-slate-800" data-manual-field="price">${formatRp(p.price)}</td>
                    <td class="py-2.5 text-center ${stockClass(p.stock)}" data-manual-field="stock">${p.stock}</td>
                </tr>`;
            }).join('');

            registerCatalogOptions();

            // CRITICAL: re-wire every manual editor after the tbody is rebuilt so
            // Harga (data-manual-field=price) and Stok (data-manual-field=stock)
            // stay editable after a search re-render — this is the bug class that
            // previously broke klik-sel editing after a filter/search reload.
            tbody.querySelectorAll('tr[data-product-id]').forEach(tr => {
                const p = catalogProducts[Number(tr.dataset.productId)];
                if (p) {
                    wireCatalogPriceEditor(tr, p);
                    wireCatalogStockEditor(tr, p);
                }
            });
        }

        let catalogType = 'product';
        function paintCatalogTypeTabs() {
            document.querySelectorAll('#catalog-type-tabs [data-ptype]').forEach(b => {
                b.className = 'px-4 py-2 rounded-xl text-xs font-bold border cursor-pointer ' + (b.dataset.ptype === catalogType
                    ? 'bg-emerald-600 border-emerald-600 text-white'
                    : 'bg-white border-slate-200 text-slate-600 hover:bg-slate-50');
            });
        }
        window.setCatalogType = function (t) {
            if (t === catalogType) return;
            catalogType = t;
            paintCatalogTypeTabs();
            previewCatalog();
        };
        paintCatalogTypeTabs();

        window.previewCatalog = function () {
            closeSearchDropdown();
            catalogPage = 1;
            loadCatalog({ withDropdown: false });
        };

        // Live search: each keystroke schedules a debounced (300ms) reload that
        // includes q in getFilterParams, so the preview table narrows AND the
        // autocomplete dropdown updates from the very same response.
        const searchInput = document.getElementById('filter-search');
        if (searchInput) {
            searchInput.addEventListener('input', function () {
                clearTimeout(searchDebounce);
                const term = this.value;
                if (term.trim() === '') {
                    closeSearchDropdown();
                }
                searchDebounce = setTimeout(function () {
                    catalogPage = 1;
                    loadCatalog({ withDropdown: term.trim().length > 0 });
                }, 300);
            });

            searchInput.addEventListener('keydown', function (e) {
                const ul = document.getElementById('search-dropdown');
                const isOpen = ul && !ul.classList.contains('hidden');
                const items = isOpen ? ul.querySelectorAll('li[data-idx]') : [];
                if (!isOpen && (e.key === 'ArrowDown' || e.key === 'ArrowUp') && lastSuggestions.length) {
                    renderSearchDropdown(lastSuggestions, this.value.trim());
                    return;
                }
                if (e.key === 'ArrowDown') {
                    e.preventDefault();
                    dropdownHighlight = Math.min(dropdownHighlight + 1, items.length - 1);
                    updateDropdownHighlight(items);
                } else if (e.key === 'ArrowUp') {
                    e.preventDefault();
                    dropdownHighlight = Math.max(dropdownHighlight - 1, 0);
                    updateDropdownHighlight(items);
                } else if (e.key === 'Enter') {
                    if (isOpen && dropdownHighlight >= 0 && lastSuggestions[dropdownHighlight]) {
                        e.preventDefault();
                        chooseSuggestionFromDropdown(lastSuggestions[dropdownHighlight]);
                    }
                } else if (e.key === 'Escape') {
                    closeSearchDropdown();
                }
            });

            const wrap = document.getElementById('search-wrap');
            if (wrap) {
                wrap.addEventListener('click', function (e) { e.stopPropagation(); });
            }
        }
        // Click-away closes the autocomplete dropdown
        document.addEventListener('click', function () { closeSearchDropdown(); });

        // ===== Click-to-edit: SKU/Nama/Kategori/Brand/Harga are real product fields
        // with an existing update endpoint (PUT /api/products/{id}, same one master-data
        // uses). "No" is a row number, not data.
        //
        // SKU/Nama/Kategori/Brand are wired via the global data-editable mechanism.
        // Harga and Stok are the two exceptions, wired manually:
        // - Harga shows whichever price_tier_N the "Tier Harga Tampil" filter selected
        //   for this preview, and p.price_tier (from the API response, not re-read from
        //   the filter dropdown) says exactly which column an edit must write back to --
        //   a per-row dynamic API field name the declarative data-field contract has no
        //   way to express (one static field name per column).
        // - Stok is NOT a raw column -- CatalogController sums it live from stock_batches
        //   across every warehouse (this page has no per-warehouse switcher, unlike
        //   warehouse/stock-report). Editing it POSTs to /api/warehouse/stock-adjust
        //   tanpa warehouse_id atau entity_id, yang diproses sebagai Mode B "aggregate":
        //   "stock" ditreat sebagai TOTAL lintas semua gudang. surplus tambahan
        //   ditambahkan satu batch baru di gudang default (id=1), shortage dikurangi
        //   LIFO lintas semua batch. Karena tidak ada warehouse_id yang disebut,
        //   endpoint tidak "meminjam" stok dari gudang lain bila satu gudang kosong.
        //   Mode A ("warehouse") hanya dipakai bila caller mengirim warehouse_id atau
        //   entity_id eksplisit (mis. stock-report saat gudang tertentu dipilih).
        // Both <td>s use data-manual-field instead of data-field so the table's delegated
        // click handler ignores them, and call TableRowTools.makeCellEditable() directly.

        function stockClass(stock) {
            return stock > 10 ? 'text-emerald-600 font-semibold' : (stock > 0 ? 'text-amber-600 font-semibold' : 'text-rose-600 font-semibold');
        }

        function registerCatalogOptions() {
            TableRowTools.setOptions('catalogCategoryOptions', catalogCategories.map(c => ({ value: c.id, label: c.name })));
            TableRowTools.setOptions('catalogBrandOptions', catalogBrands.map(b => ({ value: b.id, label: b.name })));
        }

        document.getElementById('catalog-tbody').closest('table').addEventListener('trt:saved', (e) => {
            const { field, value, recordId } = e.detail;
            const p = catalogProducts[Number(recordId)];
            if (!p) return;
            // Deliberately NOT merging the full PUT /api/products/{id} response into `p`
            // -- it returns 'category'/'brand' as loaded relation objects, which would
            // clobber p.category/p.brand (plain name strings used for display and TSV).
            if (field === 'sku') p.sku = value;
            else if (field === 'name') p.name = value;
            else if (field === 'category_id') {
                p.category_id = Number(value);
                p.category = (catalogCategories.find(c => String(c.id) === String(value)) || {}).name || '-';
            } else if (field === 'brand_id') {
                p.brand_id = Number(value);
                p.brand = (catalogBrands.find(b => String(b.id) === String(value)) || {}).name || '-';
            }
        });

        async function saveProductField(p, field, value) {
            const res = await fetch(`/api/products/${p.id}`, {
                method: 'PUT',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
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
                    'X-CSRF-TOKEN': csrfToken,
                    'Accept': 'application/json',
                },
                body: JSON.stringify({ product_id: p.id, stock: newStock }),
            });
            const body = await res.json();
            if (!res.ok || !body.success) {
                throw { message: body.message || 'Gagal menyesuaikan stok.' };
            }
            return body;
        }

        function wireCatalogPriceEditor(tr, p) {
            TableRowTools.makeCellEditable(tr.querySelector('[data-manual-field="price"]'), {
                type: 'number',
                money: true,
                getValue: () => p.price,
                onSave: (value) => saveProductField(p, 'price_tier_' + p.price_tier, Number(value)),
                onSaved: (value) => { p.price = Number(value); },
                formatDisplay: (value) => formatRp(Number(value)),
            });
        }

        function wireCatalogStockEditor(tr, p) {
            TableRowTools.makeCellEditable(tr.querySelector('[data-manual-field="stock"]'), {
                type: 'number',
                step: '0.0001',
                getValue: () => p.stock,
                onSave: (value) => saveStockAdjustment(p, Number(value)),
                onSaved: (value) => {
                    p.stock = Number(value);
                    const stockTd = tr.querySelector('[data-manual-field="stock"]');
                    if (stockTd) {
                        stockTd.classList.remove('text-emerald-600', 'text-amber-600', 'text-rose-600', 'font-semibold');
                        stockClass(p.stock).split(' ').forEach(c => stockTd.classList.add(c));
                    }
                },
                formatDisplay: (value) => value,
            });
        }

        window.downloadCatalog = function(format) {
            const params = getFilterParams();
            if (format === 'pdf') {
                window.location.href = '/api/catalog/pdf?' + params;
            } else {
                window.location.href = '/api/catalog/excel?' + params;
            }
        };

        // ── Init: auto-preview ──
        document.addEventListener('DOMContentLoaded', () => {
            // K63: pilihan filter dari endpoint ringan, tak menunggu pratinjau 15 rb produk
            fetch('/api/catalog/preview?options_only=1').then(r => r.json()).then(d => {
                [['filter-category', d.categories], ['filter-brand', d.brands], ['filter-warehouse', d.warehouses], ['filter-supplier', d.suppliers]].forEach(([id, rows]) => {
                    const sel = document.getElementById(id);
                    if (sel && sel.options.length <= 1) (rows || []).forEach(r => sel.appendChild(new Option(r.name, r.id)));
                });
            }).catch(() => {});
            previewCatalog();
        });
    </script>

    @include('partials.footer-scripts')
</body>
</html>
