@include('partials.head', ['title' => 'Data Master - Bengkel Pro', 'allowedRoles' => ['admin']])

<body class="h-full bg-slate-50 flex overflow-hidden">

    <!-- LEFT SIDEBAR -->
    @include('partials.sidebar-admin', ['active' => 'master-data'])

    <!-- MAIN CONTENT AREA -->
    <main class="flex-1 flex flex-col min-w-0 overflow-y-auto">
        <!-- Top Bar Header -->
        @include('partials.header-admin')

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
                            <li class="py-2.5 flex justify-between"><span>Oli Mesin</span> <span class="text-slate-400 font-normal">Lookup</span></li>
                            <li class="py-2.5 flex justify-between"><span>Ban & Velg</span> <span class="text-slate-400 font-normal">Lookup</span></li>
                            <li class="py-2.5 flex justify-between"><span>Kampas Rem</span> <span class="text-slate-400 font-normal">Lookup</span></li>
                            <li class="py-2.5 flex justify-between"><span>Transmisi & Rantai</span> <span class="text-slate-400 font-normal">Lookup</span></li>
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
                            <li class="py-2.5 flex justify-between"><span>Rak A-1 (Oli)</span> <span class="text-slate-400 font-normal">Lookup</span></li>
                            <li class="py-2.5 flex justify-between"><span>Rak A-2 (Rem)</span> <span class="text-slate-400 font-normal">Lookup</span></li>
                            <li class="py-2.5 flex justify-between"><span>Rak B-1 (Ban)</span> <span class="text-slate-400 font-normal">Lookup</span></li>
                            <li class="py-2.5 flex justify-between"><span>Rak C-1 (Aksesoris)</span> <span class="text-slate-400 font-normal">Lookup</span></li>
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
                            <li class="py-2.5 flex justify-between"><span>PT Astra Otoparts</span> <span class="text-slate-400 font-normal">Lookup</span></li>
                            <li class="py-2.5 flex justify-between"><span>Sinar Jaya Motor</span> <span class="text-slate-400 font-normal">Lookup</span></li>
                            <li class="py-2.5 flex justify-between"><span>Yamaha Genuine Parts</span> <span class="text-slate-400 font-normal">Lookup</span></li>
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
                                <input type="text" id="prod-sku" placeholder="Misal: SKU-SHELL-01" class="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm focus:outline-none focus:border-emerald-600 focus:bg-white transition-all">
                            </div>

                            <!-- Barcode -->
                            <div>
                                <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Barcode Eceran</label>
                                <input type="text" id="prod-barcode" placeholder="Misal: 8801234567" class="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm focus:outline-none focus:border-emerald-600 focus:bg-white transition-all">
                            </div>
                            <!-- Kategori -->
                            <div>
                                <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Kategori</label>
                                <select id="prod-category" class="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm focus:outline-none focus:border-emerald-600 focus:bg-white transition-all">
                                    <option value="Oli Mesin">Oli Mesin</option>
                                    <option value="Ban & Velg">Ban & Velg</option>
                                    <option value="Kampas Rem">Kampas Rem</option>
                                    <option value="Transmisi">Transmisi</option>
                                </select>
                            </div>
                            <!-- Rak -->
                            <div>
                                <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Lokasi Rak Gudang</label>
                                <select id="prod-rak" class="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm focus:outline-none focus:border-emerald-600 focus:bg-white transition-all">
                                    <option value="Rak A-1">Rak A-1 (Oli)</option>
                                    <option value="Rak A-2">Rak A-2 (Rem)</option>
                                    <option value="Rak B-1">Rak B-1 (Ban)</option>
                                    <option value="Rak C-1">Rak C-1 (Aksesoris)</option>
                                </select>
                            </div>

                            <!-- Stok Awal -->
                            <div>
                                <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Jumlah Stok Awal</label>
                                <input type="number" id="prod-stock" value="10" min="0" required class="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm focus:outline-none focus:border-emerald-600 focus:bg-white transition-all">
                            </div>
                            <!-- Kompatibilitas Motor -->
                            <div>
                                <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Kompatibilitas Motor</label>
                                <input type="text" id="prod-motor" placeholder="Misal: Honda Vario 150, Beat" class="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm focus:outline-none focus:border-emerald-600 focus:bg-white transition-all">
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
                            <!-- Harga Beli -->
                            <div>
                                <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Harga Beli Modal (Rp)</label>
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
                                    <th class="px-6 py-4 text-center">Harga Jual (T1 - T4)</th>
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
                                        <input type="text" id="bundle-sku" placeholder="Misal: BND-VARIO-01" required class="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm focus:outline-none focus:border-emerald-600 focus:bg-white transition-all">
                                    </div>
                                </div>

                                <!-- Component Selection Grid -->
                                <div class="space-y-4">
                                    <h4 class="text-xs font-bold text-slate-700 uppercase tracking-wider">Komponen & Jasa Servis Penyusun</h4>
                                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                        <div class="flex items-center gap-2">
                                            <input type="checkbox" id="comp-oli" value="Oli Shell" class="rounded border-slate-300 text-emerald-600 focus:ring-emerald-500 w-4 h-4" onchange="calculateBundleTotal()">
                                            <label for="comp-oli" class="text-xs font-semibold text-slate-600">Oli Shell (Rp165.000)</label>
                                        </div>
                                        <div class="flex items-center gap-2">
                                            <input type="checkbox" id="comp-pad" value="Brake Pad" class="rounded border-slate-300 text-emerald-600 focus:ring-emerald-500 w-4 h-4" onchange="calculateBundleTotal()">
                                            <label for="comp-pad" class="text-xs font-semibold text-slate-600">Brake Pad Honda (Rp55.000)</label>
                                        </div>
                                        <div class="flex items-center gap-2">
                                            <input type="checkbox" id="comp-jasa" value="Jasa Servis" class="rounded border-slate-300 text-emerald-600 focus:ring-emerald-500 w-4 h-4" onchange="calculateBundleTotal()">
                                            <label for="comp-jasa" class="text-xs font-semibold text-slate-600">Jasa Servis Ringan (Rp35.000)</label>
                                        </div>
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
                            <li class="py-3 flex justify-between items-center">
                                <div>
                                    <span class="text-slate-800 font-bold block">Paket Tune Up Shell (BND-01)</span>
                                    <span class="text-[10px] text-slate-400 mt-0.5 block">Oli Shell + Jasa Ganti Oli</span>
                                </div>
                                <span class="font-extrabold text-[#12A26A]">Rp190.000</span>
                            </li>
                        </ul>
                    </div>
                </div>
            </div>

        </div>
    </main>

    <!-- JS Master Data & Storage Sync Logic -->
    <script>
        // Default catalog datastore (Syncs with LocalStorage)
        const defaultProducts = [
            { id: "shell", name: "Oli Shell Advance 10W-40", sku: "SKU-SHELL-01", barcode: "88012345", category: "Oli Mesin", rak: "Rak A-1", stock: 24, min: 2, motor: "Vario 150, Beat", alias: "oli shell, pelumas shell", buyPrice: 120000, t1: 165000, t2: 155000, t3: 145000, t4: 135000 },
            { id: "pad", name: "Brake Pad Honda Vario Depan", sku: "SKU-HON-PAD01", barcode: "88056789", category: "Kampas Rem", rak: "Rak A-2", stock: 12, min: 2, motor: "Vario 125, Vario 150", alias: "rem vario, kampas rem depan", buyPrice: 350000, t1: 55000, t2: 50000, t3: 45000, t4: 40000 },
            { id: "rantai", name: "Rantai Motor Honda Tiger", sku: "SKU-HON-RNT01", barcode: "88022334", category: "Transmisi", rak: "Rak C-1", stock: 2, min: 1, motor: "Tiger, GL Pro", alias: "rantai tiger, chain tiger", buyPrice: 200000, t1: 285000, t2: 270000, t3: 255000, t4: 240000 },
            { id: "aki", name: "Aki GS Astra Dry MF", sku: "SKU-GS-ASTRA01", barcode: "88077889", category: "Kelistrikan", rak: "Rak B-1", stock: 0, min: 1, motor: "NMax, PCX", alias: "aki gs, aki kering nmax", buyPrice: 220000, t1: 285000, t2: 270000, t3: 255000, t4: 240000 },
            { id: "pirelli", name: "Ban Pirelli Diablo Rosso 90/80", sku: "SKU-PIR- Rosso01", barcode: "88099887", category: "Ban & Velg", rak: "Rak B-1", stock: 8, min: 2, motor: "Vario, Mio, Beat", alias: "ban pirelli, ban balap rosso", buyPrice: 260000, t1: 340000, t2: 320000, t3: 300000, t4: 280000 },
            { id: "filter", name: "Filter Udara Honda Genuine", sku: "SKU-HON-FLT01", barcode: "88044556", category: "Suku Cadang", rak: "Rak A-2", stock: 15, min: 3, motor: "Vario 150, PCX 150", alias: "saringan udara, filter vario", buyPrice: 28000, t1: 45000, t2: 40000, t3: 36000, t4: 32000 }
        ];

        let products = [];
        let activeTab = "referensi";

        // Load data on start
        document.addEventListener("DOMContentLoaded", () => {
            const stored = localStorage.getItem("bengkel_products");
            if (stored) {
                products = JSON.parse(stored);
            } else {
                products = defaultProducts;
                localStorage.setItem("bengkel_products", JSON.stringify(products));
            }
            renderProductTable();
        });

        function switchTab(tabName) {
            activeTab = tabName;
            
            // Hide all tab content
            document.getElementById("tab-content-referensi").classList.add("hidden");
            document.getElementById("tab-content-produk").classList.add("hidden");
            document.getElementById("tab-content-bundling").classList.add("hidden");
            
            // Remove active classes
            document.getElementById("tab-btn-referensi").className = "pb-3 border-b-2 border-transparent hover:text-slate-600 focus:outline-none";
            document.getElementById("tab-btn-produk").className = "pb-3 border-b-2 border-transparent hover:text-slate-600 focus:outline-none";
            document.getElementById("tab-btn-bundling").className = "pb-3 border-b-2 border-transparent hover:text-slate-600 focus:outline-none";
            
            // Show active content
            document.getElementById(`tab-content-${tabName}`).classList.remove("hidden");
            
            // Set active class
            document.getElementById(`tab-btn-${tabName}`).className = "pb-3 border-b-2 border-emerald-600 text-emerald-800 focus:outline-none";
        }

        function toggleProductForm() {
            const card = document.getElementById("add-product-card");
            card.classList.toggle("hidden");
        }

        function renderProductTable() {
            const tbody = document.getElementById("product-table-body");
            tbody.innerHTML = "";

            const formatRp = val => new Intl.NumberFormat('id-ID', {
                style: 'currency', currency: 'IDR', minimumFractionDigits: 0
            }).format(val).replace(/,00$/, '').replace('IDR', 'Rp');

            products.forEach(p => {
                const tr = document.createElement("tr");
                tr.className = `hover:bg-slate-50/40 transition-colors ${p.stock <= p.min ? 'bg-rose-50/20' : ''}`;
                
                tr.innerHTML = `
                    <td class="px-6 py-4">
                        <span class="text-slate-800 font-semibold block">${p.name}</span>
                        <span class="text-[10px] text-slate-400 font-mono block mt-0.5">${p.sku} | Barcode: ${p.barcode}</span>
                    </td>
                    <td class="px-6 py-4 text-slate-500 font-normal">${p.category}</td>
                    <td class="px-6 py-4 text-slate-500 font-normal">${p.rak}</td>
                    <td class="px-6 py-4 text-center">
                        <span class="text-xs font-bold block ${p.stock <= p.min ? 'text-rose-600 font-extrabold' : 'text-slate-700'}">${p.stock} Pcs</span>
                        ${p.stock <= p.min ? '<span class="text-[8px] font-bold text-rose-700 bg-rose-50 border border-rose-100 rounded px-1.5 uppercase mt-1 inline-block">Kritis</span>' : ''}
                    </td>
                    <td class="px-6 py-4 text-right text-slate-800">${(localStorage.getItem("bengkel_role") === "kasir" || localStorage.getItem("bengkel_role") === "gudang") ? '***' : formatRp(p.buyPrice)}</td>
                    <td class="px-6 py-4 text-center">
                        <div class="text-[10px] text-slate-500 grid grid-cols-2 gap-x-2 gap-y-0.5 font-mono">
                            <div>T1: <b>${formatRp(p.t1)}</b></div>
                            <div>T2: <b>${formatRp(p.t2)}</b></div>
                            <div>T3: <b>${formatRp(p.t3)}</b></div>
                            <div>T4: <b>${formatRp(p.t4)}</b></div>
                        </div>
                    </td>
                    <td class="px-6 py-4 text-center text-xs">
                        <button onclick="deleteProduct('${p.id}')" class="text-rose-600 hover:text-rose-800 hover:underline">Hapus</button>
                    </td>
                `;
                tbody.appendChild(tr);
            });
        }

        function saveProduct(e) {
            e.preventDefault();
            const name = document.getElementById("prod-name").value;
            const sku = document.getElementById("prod-sku").value || `SKU-${Date.now()}`;
            const barcode = document.getElementById("prod-barcode").value || `BC-${Date.now()}`;
            const category = document.getElementById("prod-category").value;
            const rak = document.getElementById("prod-rak").value;
            const stock = parseInt(document.getElementById("prod-stock").value);
            const motor = document.getElementById("prod-motor").value;
            const alias = document.getElementById("prod-alias").value;
            const min = parseInt(document.getElementById("prod-min-stock").value);
            const buyPrice = parseInt(document.getElementById("prod-buy-price").value);
            const t1 = parseInt(document.getElementById("prod-t1").value);
            const t2 = parseInt(document.getElementById("prod-t2").value);
            const t3 = parseInt(document.getElementById("prod-t3").value);
            const t4 = parseInt(document.getElementById("prod-t4").value);

            const newProduct = {
                id: `prod_${Date.now()}`,
                name: name,
                sku: sku,
                barcode: barcode,
                category: category,
                rak: rak,
                stock: stock,
                min: min,
                motor: motor,
                alias: alias,
                buyPrice: buyPrice,
                t1: t1,
                t2: t2,
                t3: t3,
                t4: t4
            };

            products.push(newProduct);
            localStorage.setItem("bengkel_products", JSON.stringify(products));

            renderProductTable();
            toggleProductForm();
            showToast(`Suku cadang "${name}" berhasil terdaftar!`);
            document.getElementById("add-product-card").querySelector("form").reset();
        }

        function deleteProduct(id) {
            products = products.filter(p => p.id !== id);
            localStorage.setItem("bengkel_products", JSON.stringify(products));
            renderProductTable();
            showToast("Produk dihapus.");
        }

        function addLookup(e, type) {
            e.preventDefault();
            const input = document.getElementById(`add-${type}`);
            const val = input.value;
            if (!val) return;

            const list = document.getElementById(`list-${type}`);
            const li = document.createElement("li");
            li.className = "py-2.5 flex justify-between animate-pulse";
            li.innerHTML = `<span>${val}</span> <span class="text-slate-400 font-normal">Lookup baru</span>`;
            list.appendChild(li);

            input.value = "";
            showToast(`${type.charAt(0).toUpperCase() + type.slice(1)} "${val}" ditambahkan!`);
        }

        function calculateBundleTotal() {
            let total = 0;
            if (document.getElementById("comp-oli").checked) total += 165000;
            if (document.getElementById("comp-pad").checked) total += 55000;
            if (document.getElementById("comp-jasa").checked) total += 35000;

            const formatRp = val => new Intl.NumberFormat('id-ID', {
                style: 'currency', currency: 'IDR', minimumFractionDigits: 0
            }).format(val).replace(/,00$/, '').replace('IDR', 'Rp');

            document.getElementById("bundle-total").innerText = formatRp(total);
        }

        function saveBundling(e) {
            e.preventDefault();
            const name = document.getElementById("bundle-name").value;
            const sku = document.getElementById("bundle-sku").value;
            const total = document.getElementById("bundle-total").innerText;

            if (total === "Rp 0") {
                showToast("Pilih minimal satu komponen penyusun!");
                return;
            }

            const list = document.getElementById("list-bundling");
            const li = document.createElement("li");
            li.className = "py-3 flex justify-between items-center animate-pulse";
            li.innerHTML = `
                <div>
                    <span class="text-slate-800 font-bold block">${name} (${sku})</span>
                    <span class="text-[10px] text-slate-400 mt-0.5 block">Paket Bundling Virtual</span>
                </div>
                <span class="font-extrabold text-[#12A26A]">${total}</span>
            `;
            list.appendChild(li);

            // Add virtual product to local db catalog
            const val = parseInt(total.replace(/[^0-9]/g, ''));
            const newVirtualProduct = {
                id: `bundle_${Date.now()}`,
                name: name,
                sku: sku,
                barcode: `BND-${sku}`,
                category: "Paket Bundling",
                rak: "Rak A-1",
                stock: 99, // Virtual SKU
                min: 0,
                motor: "Vario, Tiger, Beat",
                alias: "paket, bundling, paket hemat",
                buyPrice: val * 0.8,
                t1: val, t2: val * 0.95, t3: val * 0.9, t4: val * 0.85
            };

            products.push(newVirtualProduct);
            localStorage.setItem("bengkel_products", JSON.stringify(products));
            renderProductTable();

            // Clear form
            document.getElementById("bundle-name").value = "";
            document.getElementById("bundle-sku").value = "";
            document.getElementById("comp-oli").checked = false;
            document.getElementById("comp-pad").checked = false;
            document.getElementById("comp-jasa").checked = false;
            document.getElementById("bundle-total").innerText = "Rp 0";

            showToast(`Paket "${name}" berhasil terdaftar di katalog!`);
        }

        }
    </script>
    @include('partials.footer-scripts')
</body>
</html>
