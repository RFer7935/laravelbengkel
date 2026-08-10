@include('partials.head', ['title' => 'Data Master - Bengkel Pro', 'allowedRoles' => ['admin']])

<body class="h-full bg-slate-50 flex overflow-hidden">

    <!-- LEFT SIDEBAR -->
    @if(auth()->user()?->hasRole('gudang'))
        @include('partials.sidebar-warehouse', ['active' => 'master-data'])
    @else
        @include('partials.sidebar-admin', ['active' => 'master-data'])
    @endif

    <!-- MAIN CONTENT AREA -->
    <main class="flex-1 flex flex-col min-w-0 overflow-y-auto">
        <!-- Top Bar Header -->
        @if(auth()->user()?->hasRole('gudang'))
            @include('partials.header-warehouse', ['title' => 'Data Master'])
        @else
            @include('partials.header-admin')
        @endif

        <!-- Content Body -->
        <div class="p-8 space-y-8">
            <!-- Toast notification -->
            <div id="toast" class="hidden fixed bottom-5 right-5 z-50 flex items-center gap-3 bg-slate-900 text-white px-5 py-3.5 rounded-2xl shadow-xl transition-all duration-300">
                <span class="w-2.5 h-2.5 rounded-full bg-emerald-400"></span>
                <span id="toast-message" class="text-sm font-semibold">Tindakan berhasil!</span>
            </div>

            <!-- Page Title -->
            <div class="flex justify-between items-center">
                <div>
                    <h2 class="text-2xl font-extrabold text-slate-800 tracking-tight">Manajemen Data Master</h2>
                    <p class="text-slate-500 text-sm mt-1">Kelola katalog produk, referensi lookup tabel, dan bundling virtual paket servis.</p>
                </div>
            </div>

            <!-- Tab Buttons -->
            <div class="flex border-b border-slate-200 gap-6 text-sm font-bold text-slate-400">
                <button onclick="switchTab('referensi')" id="tab-btn-referensi" class="pb-3 border-b-2 border-emerald-600 text-emerald-800 focus:outline-none">1. Referensi Lookup</button>
                <button onclick="switchTab('produk')" id="tab-btn-produk" class="pb-3 border-b-2 border-transparent hover:text-slate-600 focus:outline-none">2. Katalog Produk & Harga</button>
                <button onclick="switchTab('bundling')" id="tab-btn-bundling" class="pb-3 border-b-2 border-transparent hover:text-slate-600 focus:outline-none">3. Paket Bundling (BOM)</button>
            </div>

            <!-- TAB 1: REFERENSI LOOKUP -->
            <div id="tab-content-referensi" class="space-y-6">
                <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
                    <!-- Kategori -->
                    <div class="bg-white border border-slate-100 rounded-3xl p-5 shadow-sm space-y-4">
                        <div class="flex justify-between items-center">
                            <h4 class="text-xs font-extrabold text-slate-700 uppercase tracking-wider">Kategori Barang</h4>
                            <span class="text-[10px] bg-slate-100 text-slate-500 px-2 py-0.5 rounded-full font-bold">Total: 4</span>
                        </div>
                        <ul id="list-kategori" class="divide-y divide-slate-50 text-xs font-semibold text-slate-600 max-h-40 overflow-y-auto">
                            <li class="py-2.5 text-slate-400">Memuat...</li>
                        </ul>
                        <form onsubmit="addLookup(event, 'kategori')" class="flex gap-2">
                            <input type="text" id="add-kategori" placeholder="Tambah kategori..." required class="flex-1 px-3 py-1.5 bg-slate-50 border border-slate-200 rounded-lg text-xs focus:outline-none focus:border-emerald-600">
                            <button type="submit" class="bg-emerald-600 text-white px-3 py-1.5 rounded-lg text-xs font-bold shadow-sm">Tambah</button>
                        </form>
                    </div>

                    <!-- Lokasi Rak -->
                    <div class="bg-white border border-slate-100 rounded-3xl p-5 shadow-sm space-y-4">
                        <div class="flex justify-between items-center">
                            <h4 class="text-xs font-extrabold text-slate-700 uppercase tracking-wider">Lokasi Rak Gudang</h4>
                            <span class="text-[10px] bg-slate-100 text-slate-500 px-2 py-0.5 rounded-full font-bold">Total: 4</span>
                        </div>
                        <ul id="list-rak" class="divide-y divide-slate-50 text-xs font-semibold text-slate-600 max-h-40 overflow-y-auto">
                            <li class="py-2.5 text-slate-400">Memuat...</li>
                        </ul>
                        <form onsubmit="addLookup(event, 'rak')" class="flex gap-2">
                            <input type="text" id="add-rak" placeholder="Tambah lokasi rak..." required class="flex-1 px-3 py-1.5 bg-slate-50 border border-slate-200 rounded-lg text-xs focus:outline-none focus:border-emerald-600">
                            <button type="submit" class="bg-emerald-600 text-white px-3 py-1.5 rounded-lg text-xs font-bold shadow-sm">Tambah</button>
                        </form>
                    </div>

                    <!-- Supplier -->
                    <div class="bg-white border border-slate-100 rounded-3xl p-5 shadow-sm space-y-4">
                        <div class="flex justify-between items-center">
                            <h4 class="text-xs font-extrabold text-slate-700 uppercase tracking-wider">Supplier Produk</h4>
                            <span class="text-[10px] bg-slate-100 text-slate-500 px-2 py-0.5 rounded-full font-bold">Total: 3</span>
                        </div>
                        <ul id="list-supplier" class="divide-y divide-slate-50 text-xs font-semibold text-slate-600 max-h-40 overflow-y-auto">
                            <li class="py-2.5 text-slate-400">Memuat...</li>
                        </ul>
                        <form onsubmit="addLookup(event, 'supplier')" class="flex gap-2">
                            <input type="text" id="add-supplier" placeholder="Tambah supplier..." required class="flex-1 px-3 py-1.5 bg-slate-50 border border-slate-200 rounded-lg text-xs focus:outline-none focus:border-emerald-600">
                            <button type="submit" class="bg-emerald-600 text-white px-3 py-1.5 rounded-lg text-xs font-bold shadow-sm">Tambah</button>
                        </form>
                    </div>
                </div>
            </div>

            <!-- TAB 2: KATALOG PRODUK & HARGA -->
            <div id="tab-content-produk" class="hidden space-y-6">
                <!-- Toggle Form Button -->
                <div class="flex justify-between items-center">
                    <h3 class="text-lg font-bold text-slate-800">Daftar Suku Cadang & Jasa</h3>
                    <button onclick="toggleProductForm()" class="bg-[#12A26A] hover:bg-[#0e7d51] text-white font-bold py-2.5 px-4 rounded-xl text-xs flex items-center gap-1.5 transition-all cursor-pointer">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" class="w-4 h-4">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
                        </svg>
                        <span>Tambah Produk Baru</span>
                    </button>
                </div>

                <!-- Product Form (Collapsible) -->
                <div id="add-product-card" class="hidden p-6 bg-white border border-slate-100 rounded-3xl shadow-sm space-y-6">
                    <h4 class="text-sm font-bold text-slate-800 uppercase tracking-wide border-b border-slate-100 pb-3">Form Produk & Matriks Harga</h4>
                    <form onsubmit="saveProduct(event)" class="space-y-6">
                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-6">
                            <!-- Nama -->
                            <div class="sm:col-span-2">
                                <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Nama Produk</label>
                                <input type="text" id="prod-name" placeholder="Misal: Oli Shell Advance Ultra 10W-40" required class="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm focus:outline-none focus:border-emerald-600 focus:bg-white transition-all">
                            </div>
                            <!-- SKU -->
                            <div>
                                <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">SKU Internal</label>
                                <input type="text" id="prod-sku" placeholder="Opsional (auto-generated)" class="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm focus:outline-none focus:border-emerald-600 focus:bg-white transition-all">
                            </div>

                            <!-- Barcode -->
                            <div>
                                <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Barcode</label>
                                <input type="text" id="prod-barcode-0" placeholder="Misal: 8801234567" class="barcode-input w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm focus:outline-none focus:border-emerald-600 focus:bg-white transition-all">
                                <div id="barcode-list" class="mt-2 space-y-1"></div>
                                <button onclick="addBarcodeField()" class="mt-2 text-xs font-bold text-emerald-700 hover:text-emerald-900">+\u2003 Tambah Barcode</button>
                            </div>

                            <!-- ORIGINAL -->
                            <div>
                                <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Original Pabrikan</label>
                                <label class="flex items-center gap-2 cursor-pointer">
                                    <input type="checkbox" id="prod-original" class="w-4 h-4 text-emerald-600 border-slate-300 rounded">
                                    <span class="text-sm text-slate-700">Ya, barang ini original</span>
                                </label>
                            </div>
                            <!-- Kategori -->
                            <div>
                                <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Kategori</label>
                                <select id="prod-category" required class="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm focus:outline-none focus:border-emerald-600 focus:bg-white transition-all">
                                    <option value="">Memuat...</option>
                                </select>
                            </div>
                            <!-- Merk / Brand -->
                            <div>
                                <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Merk / Brand</label>
                                <select id="prod-brand" class="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm focus:outline-none focus:border-emerald-600 focus:bg-white transition-all">
                                    <option value="">Memuat...</option>
                                </select>
                            </div>

                            <!-- Rak -->
                            <div>
                                <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Lokasi Rak Gudang</label>
                                <select id="prod-rak" class="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm focus:outline-none focus:border-emerald-600 focus:bg-white transition-all">
                                    <option value="">Memuat...</option>
                                </select>
                            </div>
                            <!-- Satuan / Unit -->
                            <div>
                                <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Satuan (Unit)</label>
                                <select id="prod-unit" required class="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm focus:outline-none focus:border-emerald-600 focus:bg-white transition-all">
                                    <option value="">Memuat...</option>
                                </select>
                            </div>
                            <!-- Alias / Kata Kunci -->
                            <div>
                                <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Kata Kunci / Alias</label>
                                <input type="text" id="prod-alias" placeholder="Misal: pelumas shell, shell kuning" class="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm focus:outline-none focus:border-emerald-600 focus:bg-white transition-all">
                            </div>

                            <!-- Min Stok Alert -->
                            <div>
                                <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Stok Minimum Alert</label>
                                <input type="number" id="prod-min-stock" value="2" min="1" class="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm focus:outline-none focus:border-emerald-600 focus:bg-white transition-all">
                            </div>
                            <!-- Harga Beli (HPP) -->
                            <div>
                                <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Harga Beli Modal / HPP (Rp)</label>
                                <input type="number" id="prod-buy-price" placeholder="Contoh: 120000" required class="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm focus:outline-none focus:border-emerald-600 focus:bg-white transition-all">
                            </div>
                        </div>

                        <!-- 4-Tier Price Matrix Section -->
                        <div class="bg-slate-50 border border-slate-100 rounded-2xl p-6">
                            <h5 class="text-xs font-bold text-slate-700 uppercase tracking-wider mb-4">Matriks Harga Jual 4-Tingkat (Price Engine)</h5>
                            <div class="grid grid-cols-2 sm:grid-cols-4 gap-4">
                                <div>
                                    <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-1">Tier 1: Eceran (Rp)</label>
                                    <input type="number" id="prod-t1" placeholder="Contoh: 165000" required class="w-full px-3 py-2 bg-white border border-slate-200 rounded-xl text-sm focus:outline-none focus:border-emerald-600">
                                </div>
                                <div>
                                    <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-1">Tier 2: Grosir (Rp)</label>
                                    <input type="number" id="prod-t2" placeholder="Contoh: 155000" required class="w-full px-3 py-2 bg-white border border-slate-200 rounded-xl text-sm focus:outline-none focus:border-emerald-600">
                                </div>
                                <div>
                                    <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-1">Tier 3: Agen (Rp)</label>
                                    <input type="number" id="prod-t3" placeholder="Contoh: 145000" required class="w-full px-3 py-2 bg-white border border-slate-200 rounded-xl text-sm focus:outline-none focus:border-emerald-600">
                                </div>
                                <div>
                                    <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-1">Tier 4: Dealer Resmi (Rp)</label>
                                    <input type="number" id="prod-t4" placeholder="Contoh: 135000" required class="w-full px-3 py-2 bg-white border border-slate-200 rounded-xl text-sm focus:outline-none focus:border-emerald-600">
                                </div>
                            </div>
                        </div>

                        <!-- Form Actions -->
                        <div class="flex justify-end gap-3 border-t border-slate-100 pt-6">
                            <button type="button" onclick="toggleProductForm()" class="px-5 py-2 border border-slate-200 rounded-xl text-sm font-semibold text-slate-600 transition-all cursor-pointer">
                                Batal
                            </button>
                            <button type="submit" class="bg-[#006341] hover:bg-[#005034] text-white font-bold py-2.5 px-6 rounded-xl flex items-center gap-1.5 shadow-md transition-all cursor-pointer text-sm">
                                <span>Simpan Produk</span>
                            </button>
                        </div>
                    </form>
                </div>

                <!-- Product Catalog Table -->
                <div class="bg-white border border-slate-100 rounded-3xl shadow-sm overflow-hidden">
                    <div class="overflow-x-auto">
                        <table class="w-full border-collapse text-left text-sm text-slate-600">
                            <thead>
                                <tr class="bg-slate-50/50 border-b border-slate-100 text-[10px] font-bold text-slate-400 tracking-wider uppercase select-none">
                                    <th class="px-6 py-4">Nama Suku Cadang / SKU</th>
                                    <th class="px-6 py-4">Kategori</th>
                                    <th class="px-6 py-4">Rak Gudang</th>
                                    <th class="px-6 py-4 text-center">Stok</th>
                                    <th class="px-6 py-4 text-right">Harga Modal</th>
                                    <th class="px-6 py-4 text-right">HET (T1)</th>
                                    <th class="px-6 py-4">Kode Harga</th>
                                    <th class="px-6 py-4 text-center">Harga Jual (T1 - T4)</th>
                                    <th class="px-6 py-4">Catatan</th>
                                    <th class="px-6 py-4 text-center">Aksi</th>
                                </tr>
                            </thead>
                            <tbody id="product-table-body" class="divide-y divide-slate-50 font-medium">
                                <!-- Loaded dynamically via JS -->
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- TAB 3: PAKET BUNDLING (BOM) -->
            <div id="tab-content-bundling" class="hidden space-y-6">
                <div class="grid grid-cols-1 xl:grid-cols-3 gap-8 items-start">
                    
                    <!-- Left: Create Package form (Col Span 2) -->
                    <div class="xl:col-span-2">
                        <div class="bg-white border border-slate-100 rounded-3xl p-6 shadow-sm">
                            <h3 class="text-lg font-bold text-slate-800 mb-6">Form Bundling Baru</h3>
                            
                            <form onsubmit="saveBundling(event)" class="space-y-6">
                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-6">
                                    <div>
                                        <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Nama Paket</label>
                                        <input type="text" id="bundle-name" placeholder="Misal: Paket Servis Vario Ringan" required class="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm focus:outline-none focus:border-emerald-600 focus:bg-white transition-all">
                                    </div>
                                    <div>
                                        <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">SKU Virtual Paket</label>
                                        <input type="text" id="bundle-sku" placeholder="Opsional (auto-generated)" class="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm focus:outline-none focus:border-emerald-600 focus:bg-white transition-all">
                                    </div>
                                </div>

                                <!-- Category for bundle -->
                                <div>
                                    <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Kategori Paket</label>
                                    <select id="bundle-category" required class="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm focus:outline-none focus:border-emerald-600 focus:bg-white transition-all">
                                        <option value="">Pilih Kategori...</option>
                                    </select>
                                </div>

                                <!-- Component Selection Grid -->
                                <div class="space-y-4">
                                    <h4 class="text-xs font-bold text-slate-700 uppercase tracking-wider">Komponen & Jasa Servis Penyusun</h4>
                                    <div id="bundle-component-grid" class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                        <p class="text-xs text-slate-400 col-span-2">Memuat produk...</p>
                                    </div>
                                </div>

                                <div class="border-t border-slate-100 pt-6 flex justify-between items-center">
                                    <div>
                                        <span class="text-slate-400 text-xs font-semibold">Harga Jual Paket (Bundled Price):</span>
                                        <span id="bundle-total" class="text-xl font-extrabold text-[#12A26A] block mt-1">Rp 0</span>
                                    </div>
                                    <button type="submit" class="bg-[#006341] hover:bg-[#005034] text-white font-bold py-2.5 px-6 rounded-xl flex items-center gap-1.5 transition-all text-sm cursor-pointer shadow-md">
                                        <span>Simpan Paket Bundling</span>
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>

                    <!-- Right: Bundling List -->
                    <div class="bg-white border border-slate-100 rounded-3xl p-6 shadow-sm space-y-4">
                        <h3 class="text-sm font-bold text-slate-800 uppercase tracking-wide">Daftar Paket Aktif</h3>
                        <ul id="list-bundling" class="divide-y divide-slate-100 text-xs font-medium text-slate-600">
                            <!-- Populated dynamically -->
                        </ul>
                    </div>
                </div>
            </div>

        </div>
    </main>

    <!-- JS Master Data — API Backed (MySQL) -->
    <script>
        // CSRF token for all AJAX calls
        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '';
        const apiHeaders = {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': csrfToken,
            'Accept': 'application/json',
        };

        let products = [];
        let categories = [];
        let rackLocations = [];
        let suppliers = [];
        let brands = [];
        let units = [];
        let motorcycleTypes = [];
        let activeTab = 'referensi';

        // ========== Formatting ==========
        const formatRp = val => new Intl.NumberFormat('id-ID', {
            style: 'currency', currency: 'IDR', minimumFractionDigits: 0
        }).format(val).replace(/,00$/, '').replace('IDR', 'Rp');

        // ========== Eye toggle for Harga Modal ==========
        window.toggleHpp = function(btn) {
            const td = btn.closest('td');
            const masked = td.querySelector('.hpp-masked');
            const value = td.querySelector('.hpp-value');
            const isHidden = !value.classList.contains('hidden');
            masked.classList.toggle('hidden', !isHidden);
            value.classList.toggle('hidden', isHidden);
            btn.querySelector('svg').classList.toggle('text-slate-700');
        };

        // ========== Toast ==========
        function showToast(msg) {
            const toast = document.getElementById('toast');
            document.getElementById('toast-message').innerText = msg;
            toast.classList.remove('hidden');
            setTimeout(() => toast.classList.add('hidden'), 2500);
        }

        // ========== Init ==========
        document.addEventListener('DOMContentLoaded', async () => {
            await Promise.all([
                loadCategories(),
                loadRackLocations(),
                loadSuppliers(),
                loadBrands(),
                loadUnits(),
                loadMotorcycleTypes(),
                loadProducts(),
            ]);
            populateDropdowns();
            renderLookupLists();
        });

        // ========== API Loaders ==========
        async function loadCategories() {
            const res = await fetch('/api/categories', { headers: apiHeaders });
            categories = await res.json();
        }

        async function loadRackLocations() {
            const res = await fetch('/api/rack-locations', { headers: apiHeaders });
            rackLocations = await res.json();
        }

        async function loadSuppliers() {
            const res = await fetch('/api/suppliers', { headers: apiHeaders });
            suppliers = await res.json();
        }

        async function loadBrands() {
            const res = await fetch('/api/brands', { headers: apiHeaders });
            brands = await res.json();
        }

        async function loadUnits() {
            const res = await fetch('/api/units', { headers: apiHeaders });
            units = await res.json();
        }

        async function loadMotorcycleTypes() {
            const res = await fetch('/api/motorcycle-types', { headers: apiHeaders });
            motorcycleTypes = await res.json();
        }

        async function loadProducts() {
            const res = await fetch('/api/products', { headers: apiHeaders });
            products = await res.json();
            renderProductTable();
        }

        // ========== Populate Dropdowns ==========
        function populateDropdowns() {
            // Category dropdown
            const catSelect = document.getElementById('prod-category');
            catSelect.innerHTML = '<option value="">Pilih Kategori...</option>' +
                categories.map(c => `<option value="${c.id}">${c.name}</option>`).join('');

            // Rack dropdown
            const rakSelect = document.getElementById('prod-rak');
            rakSelect.innerHTML = '<option value="">Pilih Rak...</option>' +
                rackLocations.map(r => `<option value="${r.id}">${r.code} (${r.description || ''})</option>`).join('');

            // Brand dropdown
            const brandSelect = document.getElementById('prod-brand');
            brandSelect.innerHTML = '<option value="">Pilih Merk...</option>' +
                brands.map(b => `<option value="${b.id}">${b.name}</option>`).join('');

            // Unit dropdown
            const unitSelect = document.getElementById('prod-unit');
            unitSelect.innerHTML = units.map(u => `<option value="${u.id}" ${u.name === 'Pcs' ? 'selected' : ''}>${u.name} (${u.abbreviation})</option>`).join('');
        }

        // ========== Tab Switching ==========
        function switchTab(tabName) {
            activeTab = tabName;
            ['referensi', 'produk', 'bundling'].forEach(t => {
                document.getElementById(`tab-content-${t}`).classList.toggle('hidden', t !== tabName);
                document.getElementById(`tab-btn-${t}`).className =
                    t === tabName
                        ? 'pb-3 border-b-2 border-emerald-600 text-emerald-800 focus:outline-none'
                        : 'pb-3 border-b-2 border-transparent hover:text-slate-600 focus:outline-none';
            });

            if (tabName === 'bundling') {
                loadBundles();
            }
        }

        function toggleProductForm() {
            document.getElementById('add-product-card').classList.toggle('hidden');
        }

        // ========== TAB 1: Lookup Lists ==========
        function renderLookupLists() {
            renderList('list-kategori', categories, 'name');
            renderList('list-rak', rackLocations, 'code');
            renderList('list-supplier', suppliers, 'name');
        }

        function renderList(listId, items, field) {
            const list = document.getElementById(listId);
            list.innerHTML = items.map(item =>
                `<li class="py-2.5 flex justify-between">
                    <span>${item[field]}</span>
                    <button onclick="deleteLookup('${listId}', ${item.id})" class="text-rose-400 hover:text-rose-600 text-[10px]">Hapus</button>
                </li>`
            ).join('');
            // Update count
            const parent = list.closest('.space-y-4');
            if (parent) {
                const badge = parent.querySelector('span.rounded-full');
                if (badge) badge.innerText = `Total: ${items.length}`;
            }
        }

        async function addLookup(e, type) {
            e.preventDefault();
            const input = document.getElementById(`add-${type}`);
            const val = input.value.trim();
            if (!val) return;

            const endpoints = {
                'kategori': { url: '/api/categories', body: { name: val }, list: loadCategories, listId: 'list-kategori' },
                'rak': { url: '/api/rack-locations', body: { code: val }, list: loadRackLocations, listId: 'list-rak' },
                'supplier': { url: '/api/suppliers', body: { name: val }, list: loadSuppliers, listId: 'list-supplier' },
            };

            const cfg = endpoints[type];
            if (!cfg) return;

            const res = await fetch(cfg.url, {
                method: 'POST',
                headers: apiHeaders,
                body: JSON.stringify(cfg.body),
            });

            if (res.ok) {
                await cfg.list();
                renderLookupLists();
                populateDropdowns();
                input.value = '';
                showToast(`${type.charAt(0).toUpperCase() + type.slice(1)} "${val}" ditambahkan!`);
            } else {
                const err = await res.json();
                showToast(err.message || 'Gagal menambahkan.');
            }
        }

        async function deleteLookup(listId, id) {
            const typeMap = {
                'list-kategori': '/api/categories/',
                'list-rak': '/api/rack-locations/',
                'list-supplier': '/api/suppliers/',
            };
            const url = typeMap[listId];
            if (!url) return;

            if (!confirm('Hapus data ini?')) return;

            const res = await fetch(url + id, {
                method: 'DELETE',
                headers: apiHeaders,
            });

            if (res.ok) {
                await loadCategories();
                await loadRackLocations();
                await loadSuppliers();
                renderLookupLists();
                populateDropdowns();
                showToast('Data berhasil dihapus.');
            }
        }

        // ========== TAB 2: Product CRUD ==========
        function renderProductTable() {
            const tbody = document.getElementById('product-table-body');
            tbody.innerHTML = '';

            products.forEach(p => {
                const catName = p.category?.name || '-';
                const rakName = p.rack_location?.code || '-';
                const tr = document.createElement('tr');
                tr.className = 'hover:bg-slate-50/40 transition-colors';

                const barcodeStr = (p.barcodes && p.barcodes.length > 0)
                    ? p.barcodes.map(b => b.barcode).join(', ')
                    : '-';

                tr.innerHTML = `
                    <td class="px-6 py-4">
                        <span class="text-slate-800 font-semibold block">${p.name}</span>
                        <span class="text-[10px] text-slate-400 font-mono block mt-0.5">${p.sku} | Barcode: ${barcodeStr}</span>
                    </td>
                    <td class="px-6 py-4 text-slate-500 font-normal">${catName}</td>
                    <td class="px-6 py-4 text-slate-500 font-normal">${rakName}</td>
                    <td class="px-6 py-4 text-center">
                        <span class="text-xs font-bold text-slate-700">${p.total_stock ?? '-'}</span>
                    </td>
                    <td class="px-6 py-4 text-right font-mono">
                        <span class="hpp-masked">***</span>
                        <span class="hpp-value hidden font-semibold text-slate-800">${p.hpp ? formatRp(p.hpp) : '-'}</span>
                        <button onclick="toggleHpp(this)" type="button" class="ml-1.5 align-middle text-slate-300 hover:text-slate-500 transition-colors cursor-pointer" title="Lihat harga modal">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-4 h-4 inline">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/>
                                <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                            </svg>
                        </button>
                    </td>
                    <td class="px-6 py-4 text-right font-mono font-semibold text-slate-800">${formatRp(p.price_tier_1)}</td>
                    <td class="px-6 py-4 font-mono text-xs text-slate-700">${p.price_code || '-'}</td>
                    <td class="px-6 py-4 text-center">
                        <div class="text-[10px] text-slate-500 grid grid-cols-2 gap-x-2 gap-y-0.5 font-mono">
                            <div>T1: <b>${formatRp(p.price_tier_1)}</b></div>
                            <div>T2: <b>${formatRp(p.price_tier_2)}</b></div>
                            <div>T3: <b>${formatRp(p.price_tier_3)}</b></div>
                            <div>T4: <b>${formatRp(p.price_tier_4)}</b></div>
                        </div>
                    </td>
                    <td class="px-6 py-4 text-xs text-slate-500 italic max-w-[200px] truncate" title="${p.notes || ''}">${p.notes || '-'}</td>
                    <td class="px-6 py-4 text-center text-xs">
                        <button onclick="deleteProduct(${p.id})" class="text-rose-600 hover:text-rose-800 hover:underline">Hapus</button>
                    </td>
                `;
                tbody.appendChild(tr);
            });
        }

        let barcodeCounter = 1;
        function addBarcodeField() {
            const list = document.getElementById('barcode-list');
            const input = document.createElement('input');
            input.type = 'text';
            input.id = 'prod-barcode-' + barcodeCounter;
            input.className = 'barcode-input w-full px-3 py-2 mt-1 bg-slate-50 border border-slate-200 rounded-lg text-sm focus:outline-none focus:border-emerald-600';
            input.placeholder = 'Barcode tambahan';
            list.appendChild(input);
            barcodeCounter++;
        }

        async function saveProduct(e) {
            e.preventDefault();
            const name = document.getElementById('prod-name').value;
            const sku = document.getElementById('prod-sku').value || null;
            const barcode = document.getElementById('prod-barcode-0').value;
            const barcodeInputs = document.querySelectorAll('.barcode-input');
            const barcodes = Array.from(barcodeInputs).map(i => i.value).filter(v => v);
            const isOriginal = document.getElementById('prod-original').checked;
            const categoryId = document.getElementById('prod-category').value;
            const rakId = document.getElementById('prod-rak').value || null;
            const brandId = document.getElementById('prod-brand').value || null;
            const unitId = document.getElementById('prod-unit').value;
            const alias = document.getElementById('prod-alias').value;
            const hpp = document.getElementById('prod-buy-price').value;
            const t1 = document.getElementById('prod-t1').value;
            const t2 = document.getElementById('prod-t2').value;
            const t3 = document.getElementById('prod-t3').value;
            const t4 = document.getElementById('prod-t4').value;
            const minStock = document.getElementById('prod-min-stock').value;

            const body = {
                name,
                sku: sku || undefined,
                category_id: parseInt(categoryId),
                brand_id: brandId ? parseInt(brandId) : null,
                base_unit_id: parseInt(unitId),
                rack_location_id: rakId ? parseInt(rakId) : null,
                product_type: 'product',
                price_tier_1: parseFloat(t1),
                price_tier_2: parseFloat(t2),
                price_tier_3: parseFloat(t3),
                price_tier_4: parseFloat(t4),
                min_stock_threshold: parseInt(minStock) || 0,
                is_flagged_for_alert: false,
                hpp: parseFloat(hpp) || null,
                barcodes: barcodes.length ? barcodes : [],
                is_original: isOriginal,
                aliases: alias ? alias.split(',').map(a => a.trim()).filter(Boolean) : [],
            };

            const res = await fetch('/api/products', {
                method: 'POST',
                headers: apiHeaders,
                body: JSON.stringify(body),
            });

            if (res.ok) {
                await loadProducts();
                toggleProductForm();
                showToast(`Produk "${name}" berhasil terdaftar!`);
                e.target.reset();
            } else {
                const err = await res.json();
                showToast(err.message || 'Gagal menyimpan produk.');
            }
        }

        async function deleteProduct(id) {
            if (!confirm('Hapus produk ini?')) return;
            const res = await fetch(`/api/products/${id}`, {
                method: 'DELETE',
                headers: apiHeaders,
            });
            if (res.ok) {
                await loadProducts();
                showToast('Produk dihapus (soft delete).');
            }
        }

        // ========== TAB 3: Bundling ==========
        async function loadBundles() {
            // Populate category dropdown from loaded categories
            const bundleCatSelect = document.getElementById('bundle-category');
            if (bundleCatSelect && bundleCatSelect.options.length <= 1) {
                bundleCatSelect.innerHTML = '<option value="">Pilih Kategori...</option>' +
                    categories.map(c => `<option value="${c.id}">${c.name}</option>`).join('');
            }

            // Populate component checkboxes from loaded products
            const grid = document.getElementById('bundle-component-grid');
            grid.innerHTML = products
                .filter(p => p.product_type === 'product')
                .map(p => `
                    <div class="flex items-center gap-2">
                        <input type="checkbox" id="comp-${p.id}" value="${p.name}"
                            data-product-id="${p.id}" data-price="${p.price_tier_1}"
                            class="rounded border-slate-300 text-emerald-600 focus:ring-emerald-500 w-4 h-4"
                            onchange="calculateBundleTotal()">
                        <label for="comp-${p.id}" class="text-xs font-semibold text-slate-600">
                            ${p.name} (${formatRp(p.price_tier_1)})
                        </label>
                    </div>
                `).join('');

            // Load existing bundles list
            const res = await fetch('/api/bundles', { headers: apiHeaders });
            const bundles = await res.json();
            renderBundleList(bundles);
        }

        function renderBundleList(bundles) {
            const list = document.getElementById('list-bundling');
            list.innerHTML = bundles.map(b => {
                const compNames = (b.components || []).map(c =>
                    c.component_product?.name || '?'
                ).join(' + ');
                return `
                    <li class="py-3 flex justify-between items-center">
                        <div>
                            <span class="text-slate-800 font-bold block">${b.name} (${b.product?.sku || ''})</span>
                            <span class="text-[10px] text-slate-400 mt-0.5 block">${compNames || 'No components'}</span>
                        </div>
                        <div class="flex items-center gap-2">
                            <span class="font-extrabold text-[#12A26A]">${formatRp(b.product?.price_tier_1 || 0)}</span>
                            <button onclick="deleteBundle(${b.id})" class="text-rose-400 hover:text-rose-600 text-[10px]">Hapus</button>
                        </div>
                    </li>`;
            }).join('');
        }

        async function saveBundling(e) {
            e.preventDefault();
            const name = document.getElementById('bundle-name').value;
            const sku = document.getElementById('bundle-sku').value;
            const categoryId = document.getElementById('bundle-category')?.value;

            if (!categoryId) {
                showToast('Pilih kategori terlebih dahulu.');
                return;
            }

            // Gather checked components
            const checkboxes = document.querySelectorAll('#tab-content-bundling input[type="checkbox"][data-product-id]:checked');
            if (checkboxes.length === 0) {
                showToast('Pilih minimal satu komponen penyusun!');
                return;
            }

            const components = Array.from(checkboxes).map(cb => ({
                product_id: parseInt(cb.dataset.productId),
                quantity: 1,
            }));

            const body = {
                name,
                sku: sku || undefined,
                category_id: parseInt(categoryId),
                components,
            };

            const res = await fetch('/api/bundles', {
                method: 'POST',
                headers: apiHeaders,
                body: JSON.stringify(body),
            });

            if (res.ok) {
                await loadBundles();
                await loadProducts();
                renderProductTable();
                document.getElementById('bundle-name').value = '';
                document.getElementById('bundle-sku').value = '';
                checkboxes.forEach(cb => cb.checked = false);
                document.getElementById('bundle-total').innerText = 'Rp 0';
                showToast(`Paket "${name}" berhasil terdaftar!`);
            } else {
                const err = await res.json();
                showToast(err.message || 'Gagal menyimpan paket.');
            }
        }

        async function deleteBundle(id) {
            if (!confirm('Hapus paket bundling ini?')) return;
            const res = await fetch(`/api/bundles/${id}`, {
                method: 'DELETE',
                headers: apiHeaders,
            });
            if (res.ok) {
                await loadBundles();
                await loadProducts();
                renderProductTable();
                showToast('Paket bundling dihapus.');
            }
        }

        function calculateBundleTotal() {
            let total = 0;
            const checkboxes = document.querySelectorAll('#tab-content-bundling input[type="checkbox"][data-product-id]:checked');
            checkboxes.forEach(cb => {
                total += parseInt(cb.dataset.price || '0');
            });
            document.getElementById('bundle-total').innerText = formatRp(total);
        }
    </script>
    @include('partials.footer-scripts')
</body>
</html>
