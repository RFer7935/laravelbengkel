@include('partials.head', ['title' => 'Data Master - Bengkel Pro'])

@php $PT = \App\Support\PriceTiers::all(); $canSeeHpp = \App\Models\Product::hppVisibleTo(auth()->user()); $canEditHpp = (bool) auth()->user()?->isSuperAdmin(); $canUnlockHpp = \App\Models\Product::hppRequiresAdminUnlock(auth()->user()); $canDelRef = auth()->user()->hasAnyPermission(['hapus_data_referensi']); @endphp
<body class="h-full bg-slate-50 flex overflow-hidden">

    <!-- LEFT SIDEBAR -->
    @include('partials.sidebar-universal', ['active' => 'master-data'])

    <!-- MAIN CONTENT AREA -->
    <main class="flex-1 flex flex-col min-w-0 overflow-y-auto">
        <!-- Top Bar Header -->
        @if(auth()->user()?->hasRole('gudang'))
            @include('partials.header-warehouse', ['title' => 'Data Master'])
        @else
            @include('partials.header-admin')
        @endif
        @include('partials.announcement-banner')

        <!-- Content Body -->
        <div class="p-4 sm:p-8 space-y-8">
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
                <!-- E1: Import trigger button (always visible) -->
                <button type="button" onclick="toggleMasterImport()" class="bg-emerald-50 border border-emerald-200 hover:bg-emerald-100 text-emerald-700 font-bold py-2.5 px-4 rounded-xl text-xs flex items-center gap-1.5 transition-all cursor-pointer">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-4 h-4 text-emerald-600">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625A2.625 2.625 0 0017 9.75h-1.5A2.625 2.625 0 0114.5 7.125V5.25a2.625 2.625 0 00-2.625-2.625H10.5a2.625 2.625 0 00-2.625 2.625v2.625" />
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 11.25v6.75M9.75 15.75h4.5" />
                    </svg>
                    <span>Impor Master Produk (Excel)</span>
                </button>
            </div>

            <!-- E1: Master Import Excel UI Block (always visible, not hidden behind tab) -->
            <div id="master-import-card" class="bg-white border border-slate-100 rounded-3xl shadow-sm p-6 space-y-4 hidden">
                <h4 class="text-sm font-bold text-slate-800 uppercase tracking-wide">Impor Master Produk (Excel)</h4>
                <p class="text-xs text-slate-500">Unggah file Excel/CSV untuk membuat atau perbarui produk massal. Barcode boleh kosong dan bisa dipisah titik koma (;). Kolom PERSAMAAN bisa dipisah koma/titik koma/baris baru (tiap alias disimpan terpisah). Rak diisi lewat kolom RAK &lt;KODE GUDANG&gt; (contoh: RAK WH-A); kode rak yang belum ada dibuat otomatis. KODE ITEM boleh kosong (dibuat otomatis).</p>

                <!-- File selection row -->
                <div class="flex items-center gap-3">
                    <input type="file" id="master-import-file" accept=".xlsx,.xls,.csv"
                           class="block w-full text-xs text-slate-500 file:mr-3 file:py-2 file:px-3 file:rounded-xl file:border-0 file:text-xs file:font-semibold file:bg-emerald-50 file:text-emerald-700 hover:file:bg-emerald-100 cursor-pointer border border-slate-200 rounded-xl">
                    <button type="button" onclick="previewMasterImport()"
                            id="btn-preview-master"
                            class="px-4 py-2.5 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl text-xs font-bold whitespace-nowrap transition-colors">
                        Pratinjau File
                    </button>
                </div>

                <!-- Download template link -->
                <a href="#" onclick="downloadMasterTemplate()" class="text-xs font-bold text-emerald-700 hover:underline max-lg:inline-flex max-lg:items-center max-lg:min-h-8">Download Template Master</a>
                <!-- K136: ekspor stok akhir + modal sebagai template impor -->
                <div @class(['flex flex-wrap items-center gap-2', 'hidden' => ! $canSeeHpp])>
                    <a href="{{ route('warehouse.export-saldo-awal') }}" class="px-3 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-xl text-xs font-bold max-lg:min-h-8">Ekspor untuk Saldo Awal</a>
                    <span class="text-[11px] text-slate-500">File template master berisi stok akhir per gudang dan harga modal, untuk diimpor lagi setelah Reset Data.</span>
                </div>

                <!-- Progress -->
                <div id="master-progress-wrap" class="hidden space-y-1">
                    <div class="flex justify-between text-[11px] text-slate-600"><span id="master-progress-label">Menyiapkan...</span><span id="master-progress-pct">0%</span></div>
                    <div class="w-full h-2 bg-slate-100 rounded-full overflow-hidden"><div id="master-progress-bar" class="h-2 bg-emerald-600 rounded-full transition-all" style="width:0%"></div></div>
                </div>

                <!-- Preview & Apply Section -->
                <div id="master-preview-section" class="hidden border border-slate-100 rounded-2xl overflow-hidden">
                    <!-- Problems/Warnings table -->
                    <div id="master-problems-container" class="max-h-40 overflow-y-auto"></div>

                    <!-- Statistics row -->
                    <div id="master-stats-row" class="p-4 bg-slate-50 border-t border-slate-100 text-xs text-slate-600 hidden">
                        <span id="master-stats">Pratinjau belum dijalankan.</span>
                    </div>

                    <!-- Apply button -->
                    <div class="p-4 border-t border-slate-100 flex justify-end gap-2">
                        <button type="button" onclick="closeMasterImport()" class="px-4 py-2 border border-slate-200 rounded-xl text-xs font-bold text-slate-600 hover:bg-slate-50 cursor-pointer">
                            Batal
                        </button>
                        <button type="button" onclick="applyMasterImport()" id="btn-apply-master"
                                class="px-5 py-2.5 bg-emerald-600 hover:bg-emerald-700 disabled:opacity-50 text-white rounded-xl text-xs font-bold shadow-md transition-colors cursor-pointer disabled:cursor-not-allowed">
                            Terapkan
                        </button>
                    </div>
                </div>
            </div>

            <!-- Master Import Result Modal -->
            <div id="master-import-result-modal" class="hidden fixed inset-0 z-[110] bg-slate-900/70 backdrop-blur-sm flex items-center justify-center p-4" onclick="if(event.target===this)closeMasterImportResult()">
                <div class="bg-white w-full max-w-2xl rounded-3xl shadow-2xl max-h-[calc(100dvh-2rem)] overflow-y-auto border border-slate-100">
                    <div class="px-6 py-4 border-b border-slate-100 flex justify-between items-center bg-slate-50/60">
                        <div>
                            <h3 class="text-base font-extrabold text-slate-800">Hasil Impor</h3>
                            <p id="import-result-summary" class="text-xs text-slate-500 mt-0.5"></p>
                        </div>
                        <button onclick="closeMasterImportResult()" class="shrink-0 p-1.5 -m-1.5 text-slate-400 hover:text-slate-600">✕</button>
                    </div>
                    <div class="p-6 space-y-4 max-h-[70vh] overflow-y-auto">
                        <div id="import-result-counts" class="grid grid-cols-3 gap-3"></div>
                        <div>
                            <div class="text-xs font-bold text-slate-700 mb-2 uppercase tracking-wider">Alasan per baris (gagal/dilewati)</div>
                            <div id="import-result-errors" class="border border-slate-100 rounded-xl overflow-hidden max-h-64 overflow-y-auto text-xs"></div>
                        </div>
                    </div>
                    <div class="px-6 py-4 border-t border-slate-100 bg-slate-50 flex justify-end">
                        <button onclick="closeMasterImportResult()" class="px-5 py-2.5 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl text-xs font-bold cursor-pointer">Tutup</button>
                    </div>
                </div>
            </div>
            <!-- End E1: Master Import Excel UI Block -->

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
                    <div class="bg-white border border-slate-100 rounded-3xl p-5 shadow-sm space-y-4 flex flex-col justify-between min-w-0">
                        <div class="space-y-4">
                            <div class="flex justify-between items-center">
                                <h4 class="text-xs font-extrabold text-slate-700 uppercase tracking-wider">Kategori Barang</h4>
                                @if($canDelRef)<button type="button" onclick="deleteAllLookup('categories', 'Kategori')" class="ml-auto mr-2 text-rose-500 hover:text-rose-700 text-[10px] font-bold hover:underline max-lg:min-h-8 max-lg:px-2 cursor-pointer">Hapus semua</button>@endif
                                <span class="text-[10px] bg-slate-100 text-slate-500 px-2 py-0.5 rounded-full font-bold">Total: 4</span>
                            </div>
                            <div class="overflow-x-auto">
                            <table id="table-kategori" class="w-full border-collapse text-xs text-slate-600 min-w-[320px] sm:min-w-0" data-paginate data-page-size="10" data-editable data-resource="/api/categories">
                                <thead class="bg-slate-50/50 border-b border-slate-100 text-[10px] font-bold text-slate-500 uppercase select-none">
                                    <tr>
                                        <th class="px-3 py-2" data-field="name" data-type="text">Nama</th>
                                        <th class="px-3 py-2" data-field="description" data-type="text">Deskripsi</th>
                                        <th class="px-2 py-2 text-center" data-readonly>Aksi</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-50" id="table-kategori-body">
                                    <tr><td colspan="3" class="py-2.5 text-slate-400">Memuat...</td></tr>
                                </tbody>
                            </table>
                            </div>
                        </div>
                        <button onclick="openCategoryAddModal()" type="button" class="w-full py-2.5 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl text-xs font-bold shadow-sm transition-all text-center cursor-pointer">+ Tambah Kategori Baru</button>
                    </div>

                    <!-- Merk / Brand (Revisi #1) -->
                    <div class="bg-white border border-slate-100 rounded-3xl p-5 shadow-sm space-y-4 flex flex-col justify-between min-w-0">
                        <div class="space-y-4">
                            <div class="flex justify-between items-center">
                                <h4 class="text-xs font-extrabold text-slate-700 uppercase tracking-wider">Merk / Brand Produk</h4>
                                @if($canDelRef)<button type="button" onclick="deleteAllLookup('brands', 'Merk')" class="ml-auto mr-2 text-rose-500 hover:text-rose-700 text-[10px] font-bold hover:underline max-lg:min-h-8 max-lg:px-2 cursor-pointer">Hapus semua</button>@endif
                                <span class="text-[10px] bg-slate-100 text-slate-500 px-2 py-0.5 rounded-full font-bold">Total: 0</span>
                            </div>
                            <div class="overflow-x-auto">
                            <table class="w-full border-collapse text-xs font-semibold text-slate-600" data-paginate data-page-size="10">
                                <tbody id="list-brand" class="divide-y divide-slate-50">
                                    <tr><td colspan="2" class="py-2.5 text-slate-400">Memuat...</td></tr>
                                </tbody>
                            </table>
                            </div>
                        </div>
                        <button onclick="openBrandAddModal()" type="button" class="w-full py-2.5 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl text-xs font-bold shadow-sm transition-all text-center cursor-pointer">+ Tambah Merk / Brand Baru</button>
                    </div>

                    <!-- Satuan Barang (Revisi #1) -->
                    <div class="bg-white border border-slate-100 rounded-3xl p-5 shadow-sm space-y-4 flex flex-col justify-between min-w-0">
                        <div class="space-y-4">
                            <div class="flex justify-between items-center">
                                <h4 class="text-xs font-extrabold text-slate-700 uppercase tracking-wider">Satuan Barang (Units)</h4>
                                @if($canDelRef)<button type="button" onclick="deleteAllLookup('units', 'Satuan')" class="ml-auto mr-2 text-rose-500 hover:text-rose-700 text-[10px] font-bold hover:underline max-lg:min-h-8 max-lg:px-2 cursor-pointer">Hapus semua</button>@endif
                                <span class="text-[10px] bg-slate-100 text-slate-500 px-2 py-0.5 rounded-full font-bold">Total: 0</span>
                            </div>
                            <div class="overflow-x-auto">
                            <table class="w-full border-collapse text-xs font-semibold text-slate-600" data-paginate data-page-size="10">
                                <tbody id="list-unit" class="divide-y divide-slate-50">
                                    <tr><td colspan="2" class="py-2.5 text-slate-400">Memuat...</td></tr>
                                </tbody>
                            </table>
                            </div>
                        </div>
                        <button onclick="openUnitAddModal()" type="button" class="w-full py-2.5 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl text-xs font-bold shadow-sm transition-all text-center cursor-pointer">+ Tambah Satuan Baru</button>
                    </div>

                    <!-- Tipe Motor (Revisi) -->
                    <div class="bg-white border border-slate-100 rounded-3xl p-5 shadow-sm space-y-4 flex flex-col justify-between min-w-0">
                        <div class="space-y-4">
                            <div class="flex justify-between items-center">
                                <h4 class="text-xs font-extrabold text-slate-700 uppercase tracking-wider">Tipe Motor</h4>
                                <span class="text-[10px] bg-slate-100 text-slate-500 px-2 py-0.5 rounded-full font-bold">Total: 0</span>
                            </div>
                            <div class="overflow-x-auto">
                            <table class="w-full border-collapse text-xs font-semibold text-slate-600" data-paginate data-page-size="10">
                                <tbody id="list-motorcycle-type" class="divide-y divide-slate-50">
                                    <tr><td colspan="2" class="py-2.5 text-slate-400">Memuat...</td></tr>
                                </tbody>
                            </table>
                            </div>
                        </div>
                        <button onclick="openMotorcycleTypeAddModal()" type="button" class="w-full py-2.5 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl text-xs font-bold shadow-sm transition-all text-center cursor-pointer">+ Tambah Tipe Motor Baru</button>
                    </div>

                    <!-- Lokasi Rak -->
                    <div class="bg-white border border-slate-100 rounded-3xl p-5 shadow-sm space-y-4 flex flex-col justify-between min-w-0 lg:col-span-3">
                        <div class="space-y-4">
                            <div class="flex justify-between items-center">
                                <h4 class="text-xs font-extrabold text-slate-700 uppercase tracking-wider">Lokasi Rak Gudang</h4>
                                @if($canDelRef)<button type="button" onclick="deleteAllRacks()" class="ml-auto mr-2 text-rose-500 hover:text-rose-700 text-[10px] font-bold hover:underline max-lg:min-h-8 max-lg:px-2 cursor-pointer">Hapus Semua</button>@endif
                                <span id="rak-total" class="text-[10px] bg-slate-100 text-slate-500 px-2 py-0.5 rounded-full font-bold">Total: 4</span>
                            </div>
                            <div class="flex flex-wrap gap-2">
                                <input type="search" id="rak-search" oninput="onRakSearch()" placeholder="Cari kode / deskripsi rak..." class="flex-1 min-w-[10rem] px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs focus:outline-none focus:border-emerald-600 focus:bg-white">
                                <select id="rak-filter-wh" data-searchable onchange="onRakFilter()" class="min-w-0 max-w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold text-slate-700 focus:outline-none focus:border-emerald-600"><option value="">Semua Gudang</option></select>
                            </div>
                            <div class="overflow-x-auto">
<table id="table-rak" class="w-full border-collapse text-xs text-slate-600 min-w-[440px] sm:min-w-0" data-editable data-resource="/api/rack-locations">
                                <thead class="bg-slate-50/50 border-b border-slate-100 text-[10px] font-bold text-slate-500 uppercase select-none">
                                    <tr>
                                        <th class="px-2 py-1.5 min-w-0 whitespace-nowrap" data-field="code" data-type="text">Kode</th>
                                        <th class="px-2 py-1.5 min-w-0 truncate" data-field="entity_id" data-type="select" data-options="entities">Gudang</th>
                                        <th class="px-2 py-2 text-center min-w-[100px]" data-field="description" data-type="text">Deskripsi & Foto</th>
                                        <th class="px-2 py-2 text-center" data-readonly>Link</th>
                                        <th class="px-2 py-2 text-center" data-readonly>Aksi</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-50" id="table-rak-body">
                                    <tr><td colspan="5" class="py-2.5 text-slate-400">Memuat...</td></tr>
                                </tbody>
                            </table>
                            </div>
                            <div id="rak-pager" class="hidden flex flex-wrap items-center justify-between gap-2 text-xs text-slate-500"></div>
                        </div>
                        <button onclick="openRackAddModal()" type="button" class="w-full py-2.5 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl text-xs font-bold shadow-sm transition-all text-center cursor-pointer">+ Tambah Rak Gudang Baru</button>
                    </div>

                    <!-- Supplier -->
                    <div class="bg-white border border-slate-100 rounded-3xl p-5 shadow-sm space-y-4 flex flex-col justify-between min-w-0 lg:col-span-3">
                        <div class="space-y-4">
                            <div class="flex justify-between items-center">
                                <h4 class="text-xs font-extrabold text-slate-700 uppercase tracking-wider">Supplier Produk</h4>
                                <span class="text-[10px] bg-slate-100 text-slate-500 px-2 py-0.5 rounded-full font-bold">Total: 3</span>
                            </div>
                            <div class="overflow-x-auto">
<table id="table-supplier" class="w-full border-collapse text-xs text-slate-600 min-w-[380px] sm:min-w-0" data-paginate data-editable data-resource="/api/suppliers">
                                <thead class="bg-slate-50/50 border-b border-slate-100 text-[10px] font-bold text-slate-500 uppercase select-none">
                                    <tr>
                                        <th class="px-2 py-1.5 min-w-0 truncate" data-field="name" data-type="text">Nama</th>
                                        <th class="px-2 py-1.5 min-w-0 truncate" data-field="contact_person" data-type="text">Contact Info</th>
                                        <th class="px-2 py-1.5 min-w-0 truncate" data-readonly>PPN Bawaan</th>
                                        <th class="px-2 py-2 text-center" data-readonly>Aksi</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-50" id="table-supplier-body">
                                    <tr><td colspan="4" class="py-2.5 text-slate-400">Memuat...</td></tr>
                                </tbody>
                            </table>
                            </div>
                        </div>
                        <button onclick="openSupplierAddModal()" type="button" class="w-full py-2.5 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl text-xs font-bold shadow-sm transition-all text-center cursor-pointer">+ Tambah Supplier Baru</button>
                    </div>

                    <!-- Konversi Satuan (Revisi #29) -->
                    <div class="bg-white border border-slate-100 rounded-3xl p-5 shadow-sm space-y-4 lg:col-span-3">
                        <div class="flex justify-between items-center">
                            <div>
                                <h4 class="text-xs font-extrabold text-slate-700 uppercase tracking-wider">Konversi Satuan (Aturan Satuan Grosir)</h4>
                                <p class="text-[11px] text-slate-400 font-medium">Satuan dasar (mis. Pcs) dikonversi ke satuan grosir (mis. Dus, Karton, Lusin) lewat aturan global di bawah, atau per-produk lewat form di Tab 2.</p>
                            </div>
                            <span class="text-[10px] bg-emerald-50 text-emerald-700 border border-emerald-200 px-2.5 py-1 rounded-full font-bold">Bisa dikustomisasi per produk</span>
                        </div>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4 bg-slate-50 p-4 rounded-2xl border border-slate-100">
                            <div>
                                <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-1">Satuan dasar (satuan terkecil, mis. PCS)</label>
                                <input type="text" value="Pcs" readonly class="w-full px-3 py-2 bg-white border border-slate-200 rounded-xl text-xs font-bold text-slate-700">
                            </div>
                            <div>
                                <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-1">Aturan Global (konversi satuan)</label>
                                <input type="text" value="Dikelola via API / migration" readonly class="w-full px-3 py-2 bg-white border border-slate-200 rounded-xl text-xs font-bold text-slate-700">
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- TAB 2: KATALOG PRODUK & HARJA -->
            <div id="tab-content-produk" class="hidden space-y-6">
                <!-- E1: Removed - import UI now at top level (always visible) -->

                <!-- Toggle Form Button -->
                <div class="flex justify-between items-center">
                    <h3 class="text-lg font-bold text-slate-800">Daftar Suku Cadang & Jasa</h3>
                    <div class="flex items-center gap-3">
                        <button onclick="toggleProductForm()" class="bg-[#12A26A] hover:bg-[#0e7d51] text-white font-bold py-2.5 px-4 rounded-xl text-xs flex items-center gap-1.5 transition-all cursor-pointer">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" class="w-4 h-4">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
                            </svg>
                            <span>Tambah Produk Baru</span>
                        </button>
                    </div>
                </div>

                <!-- Product Form (Collapsible) -->
                <div id="add-product-card" class="hidden p-6 bg-white border border-slate-100 rounded-3xl shadow-sm space-y-6">
                    <h4 id="product-form-title" class="text-sm font-bold text-slate-800 uppercase tracking-wide border-b border-slate-100 pb-3">Form Produk & Matriks Harga</h4>
                    <form onsubmit="saveProduct(event)" class="space-y-6">
                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-6">
                            <!-- Nama -->
                            <div class="sm:col-span-2">
                                <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Nama Produk</label>
                                <textarea id="prod-name" rows="1" onkeydown="if(event.key==='Enter')event.preventDefault()" placeholder="Misal: Oli Shell Advance Ultra 10W-40" required class="w-full block resize-none [field-sizing:content] break-words px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm focus:outline-none focus:border-emerald-600 focus:bg-white transition-all"></textarea>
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
                                <button type="button" onclick="addBarcodeField()" class="mt-2 text-xs font-bold text-emerald-700 hover:text-emerald-900 cursor-pointer max-lg:min-h-8 max-lg:px-2">+ Tambah Barcode</button>
                            </div>

                            <!-- K51: Tipe Item -->
                            <div>
                                <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Tipe Item</label>
                                <select id="prod-type" required onchange="toggleProdType()" class="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm focus:outline-none focus:border-emerald-600 focus:bg-white transition-all">
                                    <option value="product">Barang</option>
                                    <option value="service">Jasa</option>
                                    <option value="non_inventory">Non-Inventaris</option>
                                </select>
                                <!-- K98a: pemilik NPWP barang Non-Inventaris (baut, mur, skrup); kosong = bon masuk terakhir, lalu MSY -->
                                <div id="prod-owner-wrap" class="hidden mt-3">
                                    <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Pemilik Barang (Entitas)</label>
                                    <select id="prod-owner" data-searchable class="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm focus:outline-none focus:border-emerald-600 focus:bg-white transition-all"></select>
                                    <p class="mt-1 text-[11px] text-slate-400">Barang Non-Inventaris dijual tanpa cek stok. Hasil penjualannya masuk ke pemilik ini.</p>
                                @if(\App\Services\IntercompanyService::nonInventorySplit() === 'equal_owners')
                                    <p id="prod-owner-global-note" class="mt-1 text-[11px] font-semibold text-emerald-700">Pengaturan: semua Non-Inventaris dibagi rata 3 pemilik</p>
                                @endif
                                </div>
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
                            <div class="prod-stock-only">
                                <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Lokasi Rak per Gudang</label>
                                <div id="prod-racks" class="space-y-2"><span class="text-xs text-slate-400">Memuat...</span></div>
                            </div>
                            <!-- Satuan / Unit -->
                            <div>
                                <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Satuan (Unit)</label>
                                <select id="prod-unit" required class="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm focus:outline-none focus:border-emerald-600 focus:bg-white transition-all">
                                    <option value="">Memuat...</option>
                                </select>
                            </div>
                            <!-- Persamaan (aliases) & Kata Kunci (keywords) -->
                            <div>
                                <label for="prod-alias" class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Persamaan</label>
                                <input type="text" id="prod-alias" placeholder="Misal: 14610KWB600, 14502086001 (pisahkan dengan koma)" class="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm focus:outline-none focus:border-emerald-600 focus:bg-white transition-all">
                            </div>
                            <div>
                                <label for="prod-keywords" class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Kata Kunci</label>
                                <input type="text" id="prod-keywords" maxlength="1000" placeholder="Misal: rantai keteng, cam chain, blade" class="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm focus:outline-none focus:border-emerald-600 focus:bg-white transition-all">
                            </div>

                            <!-- Min Stok Alert -->
                            <div class="prod-stock-only">
                                <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Stok Minimum Alert</label>
                                <input type="number" id="prod-min-stock" value="2" min="0" class="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm focus:outline-none focus:border-emerald-600 focus:bg-white transition-all">
                            </div>
                            <!-- Pantau Stok Minimum -->
                            <div class="prod-stock-only">
                                <label class="flex items-center gap-2 cursor-pointer">
                                    <input type="checkbox" id="prod-alert-flag" class="w-4 h-4 text-emerald-600 border-slate-300 rounded" checked>
                                    <span class="text-sm text-slate-700">Pantau stok minimum</span>
                                </label>
                            </div>
                            <!-- Harga Beli Modal / HPP (Rp) — K178: hanya admin yang bisa ubah; gudang/kasir pakai eye-toggle + password admin -->
                            @if($canSeeHpp)
                            <div>
                                <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Harga Beli Modal / HPP (Rp)</label>
                                <div class="flex items-center gap-2">
                                    @if($canEditHpp)
                                    <input type="number" data-rupiah id="prod-buy-price" placeholder="Contoh: 120.000" class="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm focus:outline-none focus:border-emerald-600 focus:bg-white transition-all">
                                    @else
                                    <input type="text" id="prod-buy-price" placeholder="••••••" @disabled(!$canEditHpp) class="w-full px-4 py-2.5 bg-slate-100 border border-slate-200 rounded-xl text-sm text-slate-500 cursor-not-allowed">
                                    @endif
                                    @if($canUnlockHpp)
                                    <button type="button" id="btn-prod-hpp-eye" onclick="window.HppAccess && (window.HppAccess.isUnlocked() ? window.HppAccess.lock() : window.HppAccess.promptUnlock())" class="shrink-0 p-2.5 rounded-xl border border-slate-200 bg-white text-slate-500 hover:text-emerald-700 hover:bg-emerald-50 focus:outline-none focus:ring-1 focus:ring-emerald-600 cursor-pointer transition-colors" aria-label="Lihat Harga Modal" title="Masukkan password admin untuk melihat Harga Modal">
                                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" class="w-4 h-4"><path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 0 1 0-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178Z"/><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z"/></svg>
                                    </button>
                                    @endif
                                </div>
                                @if($canEditHpp)
                                    <div class="mt-2 flex items-center gap-1"><input type="number" id="pct-hpp" data-het-pct step="any" placeholder="%" disabled class="w-20 px-2 py-1 bg-white border border-slate-200 rounded-lg text-xs focus:outline-none focus:border-emerald-600 disabled:bg-slate-100"><span class="text-[10px] text-slate-400">% diskon HET</span></div>
                                @else
                                    <p class="mt-1 text-[11px] text-slate-400">Hanya admin yang dapat mengubah harga modal</p>
                                @endif
                            </div>
                            @endif
                            <!-- Kode Harga (Price Code) — otomatis ter-generate dari HPP, bersifat read-only -->
                            @if(auth()->user()?->hasRole('super_admin'))
                            <div>
                                <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Kode Harga (Price Code)</label>
                                <input type="text" id="prod-price-code" readonly placeholder="Otomatis dari HPP" class="w-full px-4 py-2.5 bg-slate-100 border border-slate-200 rounded-xl text-sm font-mono text-slate-600 cursor-default">
                            </div>
                            @endif
                            <!-- Spesifikasi Produk -->
                            <div class="sm:col-span-3">
                                <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Spesifikasi</label>
                                <textarea id="prod-specification" placeholder="Misal: Ø40mm, 10W-40, 1 liter" rows="2" class="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm focus:outline-none focus:border-emerald-600 focus:bg-white transition-all resize-y"></textarea>
                            </div>
                         </div>

                        <!-- 4-Tier Price Matrix Section -->
                        <div class="bg-slate-50 border border-slate-100 rounded-2xl p-6">
                            <h5 class="text-xs font-bold text-slate-700 uppercase tracking-wider mb-4">Matriks Harga Jual 4-Tingkat (Price Engine)</h5>
                            <div class="grid grid-cols-2 sm:grid-cols-4 gap-4">
                                <div>
                                    <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-1">Harga HET (Rp, opsional)</label>
                                    <input type="number" data-rupiah id="prod-het" min="0" placeholder="Acuan harga pabrik" class="w-full px-3 py-2 bg-white border border-slate-200 rounded-xl text-sm focus:outline-none focus:border-emerald-600">
                                    <p id="het-pct-hint" class="text-[10px] text-slate-400 mt-1">Isi HET dulu untuk memakai kolom % di bawah harga lain.</p>
                                </div>
                                <div>
                                    <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-1">{{ $PT[1]['label'] }} (Rp)</label>
                                    <input type="number" data-rupiah id="prod-t1" placeholder="Contoh: 165.000" required class="w-full px-3 py-2 bg-white border border-slate-200 rounded-xl text-sm focus:outline-none focus:border-emerald-600">
                                    <div class="mt-1 flex items-center gap-1"><input type="number" id="pct-t1" data-het-pct step="any" placeholder="%" disabled class="w-20 px-2 py-1 bg-white border border-slate-200 rounded-lg text-xs focus:outline-none focus:border-emerald-600 disabled:bg-slate-100"><span class="text-[10px] text-slate-400">% di atas HET</span></div>
                                </div>
                                <div @unless($PT[2]['active']) class="hidden" @endunless>
                                    <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-1">{{ $PT[2]['label'] }} (Rp)</label>
                                    <input type="number" data-rupiah id="prod-t2" placeholder="Contoh: 155.000" @if($PT[2]['active']) required @endif class="w-full px-3 py-2 bg-white border border-slate-200 rounded-xl text-sm focus:outline-none focus:border-emerald-600">
                                    <div class="mt-1 flex items-center gap-1"><input type="number" id="pct-t2" data-het-pct step="any" placeholder="%" disabled class="w-20 px-2 py-1 bg-white border border-slate-200 rounded-lg text-xs focus:outline-none focus:border-emerald-600 disabled:bg-slate-100"><span class="text-[10px] text-slate-400">% di atas HET</span></div>
                                </div>
                                <div @unless($PT[3]['active']) class="hidden" @endunless>
                                    <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-1">{{ $PT[3]['label'] }} (Rp)</label>
                                    <input type="number" data-rupiah id="prod-t3" placeholder="Contoh: 145.000" @if($PT[3]['active']) required @endif class="w-full px-3 py-2 bg-white border border-slate-200 rounded-xl text-sm focus:outline-none focus:border-emerald-600">
                                    <div class="mt-1 flex items-center gap-1"><input type="number" id="pct-t3" data-het-pct step="any" placeholder="%" disabled class="w-20 px-2 py-1 bg-white border border-slate-200 rounded-lg text-xs focus:outline-none focus:border-emerald-600 disabled:bg-slate-100"><span class="text-[10px] text-slate-400">% di atas HET</span></div>
                                </div>
                                <div @unless($PT[4]['active']) class="hidden" @endunless>
                                    <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-1">{{ $PT[4]['label'] }} (Rp)</label>
                                    <input type="number" data-rupiah id="prod-t4" placeholder="Contoh: 135.000" @if($PT[4]['active']) required @endif class="w-full px-3 py-2 bg-white border border-slate-200 rounded-xl text-sm focus:outline-none focus:border-emerald-600">
                                    <div class="mt-1 flex items-center gap-1"><input type="number" id="pct-t4" data-het-pct step="any" placeholder="%" disabled class="w-20 px-2 py-1 bg-white border border-slate-200 rounded-lg text-xs focus:outline-none focus:border-emerald-600 disabled:bg-slate-100"><span class="text-[10px] text-slate-400">% di atas HET</span></div>
                                </div>
                                <div class="sm:col-span-2">
                                    <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-1">Link Produk (opsional)</label>
                                    <input type="url" id="prod-link" maxlength="1000" placeholder="https://... (tampil sebagai tombol Link di sebelah Kartu Stok)" class="w-full px-3 py-2 bg-white border border-slate-200 rounded-xl text-sm focus:outline-none focus:border-emerald-600">
                                </div>
                            </div>
                        </div>

                        <!-- Konversi Satuan per Produk (Revisi Baru #3) -->
                        <div class="bg-slate-50 border border-slate-100 rounded-2xl p-6">
                            <div class="flex items-center justify-between mb-4">
                                <h5 class="text-xs font-bold text-slate-700 uppercase tracking-wider">Konversi Satuan (Khusus Produk Ini)</h5>
                                <button type="button" onclick="addUnitConversionRow()" class="text-xs font-bold text-emerald-700 hover:text-emerald-900 cursor-pointer">+ Tambah Konversi</button>
                            </div>
                             <p class="text-[11px] text-slate-400 mb-3">Misal: 1 Dus = 12 Pcs, atau 1 Karton = 24 Pcs. Bisa untuk pasangan satuan apa saja. Jika tidak diisi, sistem pakai konversi satuan global (jika ada).</p>
                            <div id="unit-conversion-rows" class="space-y-2">
                                <!-- Rows injected via JS -->
                            </div>
                        </div>

                        <!-- Image Upload (Revisi #9) -->
                        <div class="border-t border-slate-100 pt-4">
                            <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-1.5">Gambar Produk</label>
                            <div class="flex items-center gap-3">
                                <img id="prod-image-preview" src="" alt="" class="hidden w-16 h-16 object-cover rounded-lg border border-slate-200">
                                <input type="file" id="prod-image" accept="image/*" class="text-xs text-slate-600 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-emerald-50 file:text-emerald-700 hover:file:bg-emerald-100 cursor-pointer">
                                <label id="prod-image-remove-wrap" class="hidden items-center gap-1.5 text-xs text-rose-600 cursor-pointer"><input type="checkbox" id="prod-image-remove" class="w-3.5 h-3.5"> Hapus gambar produk</label>
                            </div>
                        </div>

                        <!-- K134: foto rak milik produk; kosong = pakai foto rak -->
                        <div class="border-t border-slate-100 pt-4">
                            <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-1.5">Foto Rak Produk</label>
                            <div class="flex items-center gap-3 flex-wrap">
                                <img id="prod-rack-image-preview" src="" alt="" class="hidden w-16 h-16 object-cover rounded-lg border border-slate-200">
                                <input type="file" id="prod-rack-image" accept="image/*" class="text-xs text-slate-600 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-emerald-50 file:text-emerald-700 hover:file:bg-emerald-100 cursor-pointer">
                                <label id="prod-rack-image-remove-wrap" class="hidden items-center gap-1.5 text-xs text-rose-600 cursor-pointer"><input type="checkbox" id="prod-rack-image-remove" class="w-3.5 h-3.5"> Hapus foto rak produk</label>
                            </div>
                            <p class="text-[11px] text-slate-400 mt-1">Bila diisi, foto ini yang tampil di daftar gudang menggantikan foto rak. Bila kosong, dipakai foto rak biasa.</p>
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

                <!-- View mode toggle + copy toolbar (Revisi item 1 & 5) -->
                <div class="flex flex-wrap items-center justify-between gap-3 max-lg:pl-12">
                    <div class="flex flex-wrap items-center gap-2">
                        <button type="button" id="btn-copy-selected" onclick="copySelectedProductRows()" disabled
                            class="px-3 py-2 rounded-xl text-xs font-bold border border-slate-200 text-slate-400 disabled:cursor-not-allowed flex items-center gap-1.5 whitespace-nowrap transition-all cursor-pointer">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-3.5 h-3.5"><path stroke-linecap="round" stroke-linejoin="round" d="M15.75 17.25v3.375c0 .621-.504 1.125-1.125 1.125h-9.75a1.125 1.125 0 01-1.125-1.125V7.875c0-.621.504-1.125 1.125-1.125H6.75a9.06 9.06 0 011.5.124m7.5 10.376h3.375c.621 0 1.125-.504 1.125-1.125V11.25c0-4.46-3.243-8.161-7.5-8.876a9.06 9.06 0 00-1.5-.124H9.375c-.621 0-1.125.504-1.125 1.125v3.5m7.5 10.375H9.375a1.125 1.125 0 01-1.125-1.125v-9.25m12 6.625v-1.875a3.375 3.375 0 00-3.375-3.375h-1.5a1.125 1.125 0 01-1.125-1.125v-1.5a3.375 3.375 0 00-3.375-3.375H9.75" /></svg>
                            <span id="copy-selected-label">Salin Baris Terpilih</span>
                        </button>
                        <span class="text-[10px] text-slate-400">Klik sel untuk salin satu nilai &middot; centang baris lalu salin untuk format TSV (siap tempel ke Excel/Sheets)</span>
                    </div>
                    <div class="inline-flex rounded-xl border border-slate-200 overflow-hidden text-xs font-bold">
                        <button type="button" id="btn-view-table" onclick="setProductViewMode('table')"
                            class="px-3.5 py-2 flex items-center gap-1.5 cursor-pointer transition-all">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-3.5 h-3.5"><path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6.75h16.5M3.75 12h16.5m-16.5 5.25h16.5" /></svg>
                            Tabel
                        </button>
                        <button type="button" id="btn-view-grid" onclick="setProductViewMode('grid')"
                            class="px-3.5 py-2 flex items-center gap-1.5 cursor-pointer transition-all border-l border-slate-200">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-3.5 h-3.5"><path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6A2.25 2.25 0 016 3.75h2.25A2.25 2.25 0 0110.5 6v2.25a2.25 2.25 0 01-2.25 2.25H6a2.25 2.25 0 01-2.25-2.25V6zM3.75 15.75A2.25 2.25 0 016 13.5h2.25a2.25 2.25 0 012.25 2.25V18a2.25 2.25 0 01-2.25 2.25H6A2.25 2.25 0 013.75 18v-2.25zM13.5 6a2.25 2.25 0 012.25-2.25H18A2.25 2.25 0 0120.25 6v2.25A2.25 2.25 0 0118 10.5h-2.25a2.25 2.25 0 01-2.25-2.25V6zM13.5 15.75a2.25 2.25 0 012.25-2.25H18a2.25 2.25 0 012.25 2.25V18A2.25 2.25 0 0118 20.25h-2.25A2.25 2.25 0 0113.5 18v-2.25z" /></svg>
                            Gambar
                        </button>
                    </div>
                </div>

                <!-- Search bar + autocomplete for Tab 2 (product table) only.
                     Reuses the combobox pattern from catalog.blade.php but is
                     self-contained: data via /api/products/search (scopeSearch),
                     filters the `products` array, then re-renders product-table-body
                     so the existing data-editable inline-edit cells stay wired. -->
                <div class="relative" id="product-search-wrap">
                    <input type="text" id="product-search"
                           placeholder="Cari nama, SKU, barcode, keterangan, kata kunci..."
                           class="w-full pl-10 pr-10 py-2.5 border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-emerald-300 bg-white"
                           autocomplete="off" spellcheck="false">
                    <svg class="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-slate-400"
                         xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24"
                         stroke-width="2" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round"
                              d="M21 21l-4.35-4.35m1.14-4.65A7.5 7.5 0 1 1 10.5 3a7.5 7.5 0 0 1 7.5 7.5Z" />
                    </svg>
                    <button type="button" id="btn-product-search-clear"
                            onclick="clearProductSearch()" title="Hapus filter"
                            class="absolute right-2 top-1/2 -translate-y-1/2 w-5 h-5 rounded-full text-slate-400 hover:text-slate-600 hidden items-center justify-center">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24"
                             stroke-width="2" stroke="currentColor" class="w-3.5 h-3.5">
                            <path stroke-linecap="round" stroke-linejoin="round"
                                  d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                    <span id="product-search-info"
                          class="mt-1 block text-[10px] text-slate-400">Ketik untuk menyaring tabel langsung: nama, SKU, barcode, keterangan, kata kunci, atau persamaan.</span>
                </div>

                <!-- K100b/K102a: daftar dibagi Produk / Jasa / Non-Inventaris / Bundling (server-side product_type; paket tidak ikut tab Produk) -->
                <div id="product-type-tabs" class="flex flex-wrap gap-1.5">
                    <button type="button" data-ptype="product" onclick="setProductType('product')" class="px-4 py-2 rounded-xl text-xs font-bold border cursor-pointer">Produk <span class="ptype-count font-semibold opacity-70"></span></button>
                    <button type="button" data-ptype="service" onclick="setProductType('service')" class="px-4 py-2 rounded-xl text-xs font-bold border cursor-pointer">Jasa <span class="ptype-count font-semibold opacity-70"></span></button>
                    <button type="button" data-ptype="non_inventory" onclick="setProductType('non_inventory')" class="px-4 py-2 rounded-xl text-xs font-bold border cursor-pointer">Non-Inventaris <span class="ptype-count font-semibold opacity-70"></span></button>
                    <button type="button" data-ptype="bundle" onclick="setProductType('bundle')" class="px-4 py-2 rounded-xl text-xs font-bold border cursor-pointer">Bundling <span class="ptype-count font-semibold opacity-70"></span></button>
                </div>

                <!-- K55/K178: filter Jenis + Merk (termasuk Tanpa Kategori / Merk), urutan lewat klik header kolom -->
                <div class="flex flex-wrap items-center gap-2">
                    <select id="product-filter-category" data-searchable onchange="productMissing='';paintProductMissingPills();applyProductFilter()" class="px-3 py-2 border border-slate-200 rounded-xl text-sm bg-white focus:outline-none focus:ring-2 focus:ring-emerald-300"><option value="">Semua Jenis</option></select>
                    <select id="product-filter-brand" data-searchable onchange="productMissing='';paintProductMissingPills();applyProductFilter()" class="px-3 py-2 border border-slate-200 rounded-xl text-sm bg-white focus:outline-none focus:ring-2 focus:ring-emerald-300"><option value="">Semua Merk</option></select>
                    <!-- K134: urut barcode untuk tampilan Tabel maupun Gambar -->
                    <select id="product-sort-barcode" onchange="setProductBarcodeSort(this.value)" class="px-3 py-2 border border-slate-200 rounded-xl text-sm bg-white focus:outline-none focus:ring-2 focus:ring-emerald-300"><option value="">Urutan: Nama</option><option value="asc">Barcode A-Z</option><option value="desc">Barcode Z-A</option></select>
                    <button type="button" onclick="resetProductFilter()" class="px-3 py-2 border border-slate-200 rounded-xl text-xs font-semibold text-slate-600 hover:bg-slate-50 cursor-pointer">Reset filter &amp; urutan</button>
                </div>
                <!-- K178: Modul filter kelengkapan kategori & merk -->
                <div id="product-missing-filters" class="flex flex-wrap items-center gap-1.5">
                    <span class="text-[11px] font-bold text-slate-500 uppercase tracking-wider mr-1">Kelengkapan Data:</span>
                    <button type="button" data-missing="category" onclick="toggleProductMissing('category')" class="px-3 py-1.5 rounded-xl text-xs font-bold border border-slate-200 bg-white text-slate-600 hover:bg-amber-50 hover:border-amber-200 hover:text-amber-800 cursor-pointer transition-colors">Belum Ada Kategori <span class="missing-count font-semibold opacity-80"></span></button>
                    <button type="button" data-missing="brand" onclick="toggleProductMissing('brand')" class="px-3 py-1.5 rounded-xl text-xs font-bold border border-slate-200 bg-white text-slate-600 hover:bg-amber-50 hover:border-amber-200 hover:text-amber-800 cursor-pointer transition-colors">Belum Ada Merk <span class="missing-count font-semibold opacity-80"></span></button>
                    <button type="button" data-missing="any" onclick="toggleProductMissing('any')" class="px-3 py-1.5 rounded-xl text-xs font-bold border border-slate-200 bg-white text-slate-600 hover:bg-amber-50 hover:border-amber-200 hover:text-amber-800 cursor-pointer transition-colors">Belum Ada Kategori / Merk <span class="missing-count font-semibold opacity-80"></span></button>
                    <button type="button" data-missing="both" onclick="toggleProductMissing('both')" class="px-3 py-1.5 rounded-xl text-xs font-bold border border-slate-200 bg-white text-slate-600 hover:bg-amber-50 hover:border-amber-200 hover:text-amber-800 cursor-pointer transition-colors">Belum Ada Keduanya <span class="missing-count font-semibold opacity-80"></span></button>
                </div>

                <!-- Product Catalog Table (mode: teks/tabel) -->
                <div id="product-view-table" class="bg-white border border-slate-100 rounded-3xl shadow-sm overflow-hidden">
                    <div class="overflow-x-auto">
                        <style>#product-view-table th[data-sort]{cursor:pointer}#product-view-table th[data-sort]:hover{color:#047857}#product-view-table th[data-sort].sort-asc::after{content:" \25B2"}#product-view-table th[data-sort].sort-desc::after{content:" \25BC"}</style>
                        <table class="w-full border-collapse text-left text-sm text-slate-600" data-editable data-resource="/api/products">
                            <thead>
                                <tr class="bg-slate-50/50 border-b border-slate-100 text-[10px] font-bold text-slate-500 tracking-wider uppercase select-none">
                                    <th class="px-3 py-3 w-8" data-readonly><input type="checkbox" id="product-select-all" onchange="toggleSelectAllProductRows(this)" class="w-3.5 h-3.5 cursor-pointer"></th>
                                    <!-- 1. Kode Item: SKU — ProductController::update() menerima field sku -> inline-edit -->
                                    <th class="px-4 py-3 font-mono" data-field="sku" data-sort="sku" data-type="text">Kode Item</th>
                                    <!-- 2. Barcode: diterima update() lewat field string barcode -> di-merge ke barcodes[] -> inline-edit -->
                                    <th class="px-4 py-3 font-mono" data-field="barcode" data-sort="barcode" data-type="text">Barcode</th>
                                    <!-- 3. Nama Item -->
                                    <th class="px-4 py-3 min-w-[180px]" data-field="name" data-sort="name" data-type="text">Nama Item</th>
                                     <!-- 4. Judul Item: dari varian (product_details.title).
                                           API /api/products menerima field title di update(),
                                           menulis ke ProductDetail varian utama (is_default). -->
                                     <th class="px-4 py-3" data-field="title" data-type="text">Judul Item</th>
                      <!-- 5. Stok: total_stock adalah computed accessor yang menjumlahkan stok lintas
                                           gudang, BUKAN kolom products. Tidak bisa diedit lewat
                                           PUT /api/products; endpoint /api/warehouse/stock-adjust
                                           bekerja per-gudang, tidak cocok dengan total yang
                                           ditampilkan di sini (akan menghasilkan nilai salah).
                                           Penyesuaian stok yang benar ada di warehouse/stock-report
                                           (mengirim srActiveWarehouseId agar cocok). -->
                      <th class="px-4 py-3 text-center" data-readonly>Stok</th>
                                    <!-- 6 Jenis: kategori -->
                                    <th class="px-4 py-3" data-field="category_id" data-sort="category" data-type="select" data-options="categories">Jenis</th>
                                    <!-- 7 Merk: brand -->
                                    <th class="px-4 py-3" data-field="brand_id" data-sort="brand" data-type="select" data-options="brands">Merk</th>
                                    <!-- K74: Harga Modal, HET, Harga Jual (tier 1) dan tier lain aktif masing-masing satu kolom, tidak digabung -->
                                    @if($canSeeHpp)
                                    <th class="px-4 py-3 text-right" data-readonly>Harga Modal</th>
                                    <th class="px-4 py-3 text-right" data-readonly>Harga Modal Faktur</th>
                                    @endif
                                    <th class="px-4 py-3 text-right" data-field="het_price" data-type="number" data-money>HET</th>
                                    <th class="px-4 py-3 text-right" data-field="price_tier_1" data-sort="price_tier_1" data-type="number" data-money>Harga Jual</th>
                                    @foreach([2,3,4] as $n)
                                    @if($PT[$n]['active'])
                                    <th class="px-4 py-3 text-right" data-field="price_tier_{{ $n }}" @if($n === 3) data-sort="price_tier_3" @endif data-type="number" data-money>{{ $PT[$n]['label'] }}</th>
                                    @endif
                                    @endforeach
                                    <!-- 10 Tipe Item -->
                                    <th class="px-4 py-3" data-field="product_type" data-sort="product_type" data-type="text">Tipe Item</th>
                                    <!-- 11 Sistem HPP -->
                                    <th class="px-4 py-3" data-field="hpp_method" data-sort="hpp_method" data-type="text">Sistem HPP</th>
                                    <!-- 12 Stok Minimum -->
                                    <th class="px-4 py-3 text-center" data-field="min_stock_threshold" data-sort="min_stock_threshold" data-type="number">Stok Min</th>
                                    <!-- 13 Pantau Stok Minimum (is_flagged_for_alert) -->
                                    <th class="px-4 py-3 text-center" data-field="is_flagged_for_alert" data-sort="is_flagged_for_alert" data-type="select" data-options="alertOptions">Pantau Stok</th>
                                    <!-- 14 Status Jual -->
                                    <th class="px-4 py-3 text-center" data-field="is_sellable" data-sort="is_sellable" data-type="select" data-options="sellableOptions">Status Jual</th>
                                    <!-- 15 Persamaan: aliases[].alias -->
                                    <th class="px-4 py-3" data-readonly>Persamaan</th>
                                    <!-- 16 Kata Kunci -->
                                    <th class="px-4 py-3" data-field="keywords" data-type="text">Kata Kunci</th>
                                    <!-- K65: Keterangan (= Spesifikasi di form) -->
                                    <th class="px-4 py-3" data-readonly>Keterangan</th>
                                    <!-- 17 Aksi -->
                                    <th class="px-4 py-3 text-center" data-readonly>Aksi</th>
                                </tr>
                            </thead>
                            <tbody id="product-table-body" class="divide-y divide-slate-50 font-medium">
                                <!-- Loaded dynamically via JS -->
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Product Catalog Grid (mode: gambar) -->
                <div id="product-view-grid" class="hidden grid gap-4" style="grid-template-columns:repeat(auto-fill,minmax(min(100%,22rem),1fr))"><!-- D1: lebar minimum kartu agar chip rak/harga muat -->
                    <!-- Loaded dynamically via JS -->
                </div>

                <!-- K31: paginasi sisi server untuk katalog (menggantikan data-paginate) -->
                <div id="product-server-pager" class="hidden flex flex-wrap items-center justify-between gap-2 text-xs text-slate-500"></div>
            </div>

            <!-- TAB 3: PAKET BUNDLING (BOM) -->
            <div id="tab-content-bundling" class="hidden space-y-6">
                <div class="space-y-6">
                    <!-- K154: formulir di atas, daftar paket di bawahnya selebar halaman -->
                    <div>
                        <div class="bg-white border border-slate-100 rounded-3xl p-6 shadow-sm">
                            <h3 id="bundle-form-title" class="text-lg font-bold text-slate-800 mb-6">Form Bundling Baru</h3>
                            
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
                                    <input type="search" id="bundle-comp-search" autocomplete="off" placeholder="Ketik 2 huruf: nama / SKU / barcode untuk mencari komponen..." oninput="onBundleCompSearch()" class="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm focus:outline-none focus:border-emerald-600 focus:bg-white transition-all">
                                    <div id="bundle-component-grid" class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                        <p class="text-xs text-slate-400 col-span-2">Ketik nama atau kode produk untuk memilih komponen.</p>
                                    </div>
                                </div>

                                <div class="border-t border-slate-100 pt-6 flex justify-between items-center">
                                    <div>
                                        <span class="text-slate-400 text-xs font-semibold">Harga Jual Paket (Bundled Price):</span>
                                        <span id="bundle-total" class="text-xl font-extrabold text-[#12A26A] block mt-1">Rp 0</span>
                                    </div>
                                    <div class="flex items-center gap-2">
                                        <button type="button" id="bundle-cancel-edit" onclick="resetBundleForm()" class="hidden px-4 py-2.5 border border-slate-200 rounded-xl text-sm font-bold text-slate-600 hover:bg-slate-50 cursor-pointer">Batal Ubah</button>
                                        <button type="submit" class="bg-[#006341] hover:bg-[#005034] text-white font-bold py-2.5 px-6 rounded-xl flex items-center gap-1.5 transition-all text-sm cursor-pointer shadow-md">
                                            <span id="bundle-submit-label">Simpan Paket Bundling</span>
                                        </button>
                                    </div>
                                </div>
                            </form>
                        </div>
                    </div>

                    <!-- Bawah: daftar paket (lebar penuh) -->
                    <div class="bg-white border border-slate-100 rounded-3xl p-6 shadow-sm space-y-4 min-w-0">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <h3 class="text-sm font-bold text-slate-800 uppercase tracking-wide">Daftar Paket Aktif</h3>
                            <button type="button" id="bundle-sort-btn" onclick="toggleBundleSort()" class="px-3 py-1.5 rounded-xl border border-slate-200 bg-slate-50 hover:bg-slate-100 text-xs font-bold text-slate-700 cursor-pointer">Urut Nama: A-Z</button>
                        </div>
                            <div class="overflow-x-auto">
                        <table id="table-bundling" class="w-full border-collapse text-xs text-slate-600 min-w-[360px] sm:min-w-0" data-paginate data-page-size="10" data-editable data-resource="/api/bundles">
                            <thead class="bg-slate-50/50 border-b border-slate-100 text-[10px] font-bold text-slate-500 uppercase select-none">
                                <tr>
                                    <th class="px-3 py-2 cursor-pointer hover:text-slate-800" data-field="name" data-type="text" onclick="toggleBundleSort()">Nama Paket <span id="bundle-sort-indicator" class="ml-1 text-emerald-700">▲</span></th>
                                    <th class="px-3 py-2 text-right font-mono" data-readonly>HET</th>
                                    <th class="px-3 py-2 text-right font-mono" data-readonly>Harga Jual</th>
                                    <th class="px-3 py-2" data-readonly>Komponen</th>
                                    <th class="px-2 py-2 text-center" data-readonly>Aksi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100" id="table-bundling-body">
                                <tr><td colspan="5" class="py-3 text-slate-400">Memuat...</td></tr>
                            </tbody>
                        </table>
                            </div>
                    </div>
                </div>
            </div>

        </div>
    </main>

    <!-- E3: Barcode Manager Modal for multi-barcode management -->
    <div id="barcode-manager-modal" class="hidden fixed inset-0 z-[100] bg-slate-900/70 backdrop-blur-sm flex items-center justify-center p-4" onclick="if(event.target===this)closeBarcodeManager()">
        <div class="w-full max-w-lg bg-white rounded-3xl border border-slate-100 shadow-2xl max-h-[calc(100dvh-2rem)] overflow-y-auto" onclick="event.stopPropagation()">
            <div class="flex justify-between items-center px-6 py-4 border-b border-slate-100 shrink-0">
                <div>
                    <h4 id="bm-modal-title" class="text-sm font-bold text-slate-800">Kelola Barcode</h4>
                    <p class="text-xs text-slate-500 font-medium mt-0.5" id="bm-modal-subtitle">Produk</p>
                </div>
                <button onclick="closeBarcodeManager()" class="shrink-0 p-1.5 -m-1.5 text-slate-400 hover:text-slate-600 cursor-pointer">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" class="w-5 h-5"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" /></svg>
                </button>
            </div>
            <!-- E3: inline error message (Indonesian, shown without closing modal) -->
            <div id="bm-error-msg" class="hidden mx-6 mt-2 text-xs text-rose-600 font-semibold px-3 py-1.5 bg-rose-50 border border-rose-200 rounded-xl">
                Error message
            </div>
            <div class="px-6 py-4 bg-slate-50 border-b border-slate-100">
                <div class="flex gap-2 mb-4">
                    <input type="text" id="bm-new-barcode" placeholder="Barcode baru" 
                        class="flex-1 px-4 py-2.5 bg-white border border-slate-200 rounded-xl text-sm focus:outline-none focus:border-emerald-600">
                    <button type="button" onclick="addBarcodeToProduct()" 
                        class="bg-emerald-600 hover:bg-emerald-700 text-white font-bold py-2.5 px-4 rounded-xl text-xs shadow-md transition-all cursor-pointer">
                        Tambah
                    </button>
                </div>
                <div id="bm-barcode-list" class="space-y-2 max-h-64 overflow-y-auto">
                    <div class="text-center text-sm text-slate-400 py-4">Memuat barcode...</div>
                </div>
            </div>
        </div>
    </div>

    <!-- D14: Barcode Clash Resolution Modal (shown after an import with clashes) -->
    <div id="barcode-clash-modal" class="hidden fixed inset-0 z-[100] bg-slate-900/70 backdrop-blur-sm flex items-center justify-center p-4" onclick="if(event.target===this)closeBarcodeClashModal()">
        <div class="w-full max-w-2xl bg-white rounded-3xl border border-slate-100 shadow-2xl max-h-[calc(100dvh-2rem)] overflow-y-auto" onclick="event.stopPropagation()">
            <div class="flex justify-between items-center px-6 py-4 border-b border-slate-100 shrink-0">
                <div>
                    <h4 id="clash-modal-title" class="text-sm font-bold text-slate-800">Barcode Bertindih</h4>
                    <p class="text-xs text-slate-500 font-medium mt-0.5">Beberapa barcode sudah dimiliki oleh produk lain. Pilih tujuan tiap barcode.</p>
                </div>
                <button onclick="closeBarcodeClashModal()" class="shrink-0 p-1.5 -m-1.5 text-slate-400 hover:text-slate-600 cursor-pointer">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" class="w-5 h-5"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" /></svg>
                </button>
            </div>
            <input type="hidden" id="clash-import-id" value="">
            <div class="px-6 pt-4 flex flex-wrap items-center gap-4 text-xs">
                <span class="font-bold text-slate-600">Tetapkan semua:</span>
                <label class="flex items-center gap-1.5 cursor-pointer">
                    <input type="radio" name="clash_all" value="keep_old" onchange="setAllClashChoices(this.value)" class="w-3.5 h-3.5 text-emerald-600 border-slate-300">
                    <span class="text-slate-700">Tetap di produk lama</span>
                </label>
                <label class="flex items-center gap-1.5 cursor-pointer">
                    <input type="radio" name="clash_all" value="move_new" onchange="setAllClashChoices(this.value)" class="w-3.5 h-3.5 text-emerald-600 border-slate-300">
                    <span class="text-slate-700">Pindahkan ke produk baru</span>
                </label>
            </div>
            <div id="clash-modal-body" class="px-6 py-4 space-y-2 max-h-96 overflow-y-auto">
                <!-- Clash rows injected by showBarcodeClashModal() -->
            </div>
            <div class="p-4 border-t border-slate-100 flex justify-end gap-2">
                <button type="button" onclick="closeBarcodeClashModal()" class="px-4 py-2 border border-slate-200 rounded-xl text-xs font-bold text-slate-600 hover:bg-slate-50 cursor-pointer">
                    Batal
                </button>
                <button type="button" onclick="applyBarcodeClashResolution()" class="px-5 py-2.5 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl text-xs font-bold shadow-md transition-colors cursor-pointer">
                    Terapkan Pilihan
                </button>
            </div>
        </div>
    </div>

    <!-- 3. Image Lightbox Modal (Revisi #9) -->
    <div id="image-preview-modal" class="hidden fixed inset-0 z-[100] bg-slate-900/80 backdrop-blur-md flex items-center justify-center p-4" onclick="closeImagePreviewModal()">
        <div class="relative max-w-3xl w-full bg-white rounded-3xl max-h-[calc(100dvh-2rem)] overflow-y-auto shadow-2xl border border-slate-100 flex flex-col items-center" onclick="event.stopPropagation()">
            <div class="w-full px-6 py-4 bg-white border-b border-slate-100 flex justify-between items-center">
                <h4 id="preview-modal-title" class="text-sm font-bold text-slate-800 truncate max-w-md">Foto Produk</h4>
                <button onclick="closeImagePreviewModal()" class="shrink-0 p-1.5 -m-1.5 text-slate-400 hover:text-slate-600 cursor-pointer">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" class="w-5 h-5"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" /></svg>
                </button>
            </div>
            <div class="p-6 bg-slate-50 flex items-center justify-center min-h-[300px] max-h-[70vh] w-full overflow-hidden">
                <img id="preview-modal-img" src="" alt="Preview" class="max-h-[60vh] max-w-full object-contain rounded-2xl shadow-md border border-slate-200">
            </div>
        </div>
    </div>

    <!-- 4. Product Notes Modal (Revisi #7) -->
    <div id="product-notes-modal" class="hidden fixed inset-0 z-[100] bg-slate-900/70 backdrop-blur-sm flex items-center justify-center p-4" onclick="if(event.target===this)closeNotesModal()">
        <div class="w-full max-w-lg bg-white rounded-3xl border border-slate-100 shadow-2xl max-h-[calc(100dvh-2rem)] overflow-y-auto" onclick="event.stopPropagation()">
            <div class="flex justify-between items-center px-6 py-4 border-b border-slate-100">
                <div>
                    <h4 class="text-sm font-bold text-slate-800">Catatan Produk</h4>
                    <p class="text-xs text-slate-500 font-medium mt-0.5" id="notes-modal-subtitle">Produk</p>
                </div>
                <button onclick="closeNotesModal()" class="shrink-0 p-1.5 -m-1.5 text-slate-400 hover:text-slate-600 cursor-pointer">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" class="w-5 h-5"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" /></svg>
                </button>
            </div>
            <!-- Master Note Section (Revisi #7 & #8 Harmonization) -->
            <div class="px-6 py-3 border-b border-slate-100 bg-amber-50/50">
                <div class="flex items-center justify-between mb-1">
                    <span class="text-[10px] font-extrabold uppercase tracking-wider text-amber-800">Catatan Master / Deskripsi Produk</span>
                    <button onclick="toggleEditMasterNote()" id="btn-edit-master-note" class="text-[10px] font-bold text-amber-700 hover:underline cursor-pointer">Ubah</button>
                </div>
                <div id="master-note-view" class="text-xs text-slate-700 font-medium italic">--</div>
                <div id="master-note-edit" class="hidden mt-2 flex gap-2">
                    <input type="text" id="master-note-input" class="flex-1 px-3 py-1.5 bg-white border border-slate-200 rounded-xl text-xs focus:outline-none focus:border-amber-600" placeholder="Ketik catatan master...">
                    <button onclick="saveMasterNote()" class="px-3 py-1.5 bg-amber-700 hover:bg-amber-800 text-white font-bold rounded-xl text-xs shadow-sm cursor-pointer">Simpan</button>
                </div>
            </div>
            <!-- Notes List -->
            <div id="notes-list" class="max-h-[40vh] overflow-y-auto px-6 py-4 space-y-3">
                <div class="text-center text-sm text-slate-400 py-8">Memuat catatan...</div>
            </div>
            <!-- Add Note Form -->
            <div class="border-t border-slate-100 px-6 py-4">
                <form onsubmit="saveProductNote(event)" class="flex gap-2">
                    <input type="hidden" id="notes-modal-prod-id" value="">
                    <input type="text" id="notes-modal-input" placeholder="Tulis catatan aktivitas baru..." required class="flex-1 px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm focus:outline-none focus:border-emerald-600 focus:bg-white transition-all">
                    <button type="submit" class="bg-[#006341] hover:bg-[#005034] text-white font-bold py-2.5 px-5 rounded-xl text-xs shadow-md transition-all cursor-pointer shrink-0">Kirim</button>
                </form>
            </div>
        </div>
    </div>

    <!-- 5. Product Audit Log Modal (Revisi #18) -->
    <div id="product-log-modal" class="hidden fixed inset-0 z-[100] bg-slate-900/70 backdrop-blur-sm flex items-center justify-center p-4 sm:p-6" onclick="if(event.target===this)closeLogModal()">
        <div class="w-full max-w-lg sm:max-w-xl md:max-w-2xl bg-white rounded-3xl border border-slate-100 shadow-2xl overflow-hidden mx-auto my-auto relative transform transition-all max-h-[calc(100dvh-2rem)] flex flex-col" onclick="event.stopPropagation()">
            <div class="flex justify-between items-center px-6 py-4 border-b border-slate-100 shrink-0 bg-white">
                <div>
                    <h4 class="text-sm font-bold text-slate-800">Riwayat Aktivitas Produk</h4>
                    <p class="text-xs text-slate-500 font-medium mt-0.5" id="log-modal-subtitle">Produk</p>
                </div>
                <button onclick="closeLogModal()" class="text-slate-400 hover:text-slate-600 cursor-pointer p-1.5 rounded-full hover:bg-slate-100 transition-colors">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" class="w-5 h-5"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" /></svg>
                </button>
            </div>
            <div id="log-list" class="overflow-y-auto px-6 py-4 space-y-0 flex-1 min-h-0">
                <div class="text-center text-sm text-slate-400 py-8">Memuat riwayat...</div>
            </div>
        </div>
    </div>

    <!-- 6. Edit Rack Modal (Revisi #8 & #9 Full Rack CRUD & Image) -->
    <div id="rack-edit-modal" class="hidden fixed inset-0 z-[100] bg-slate-900/70 backdrop-blur-sm flex items-center justify-center p-4" onclick="if(event.target===this)closeRackEditModal()">
        <div class="w-full max-w-md bg-white rounded-3xl border border-slate-100 shadow-2xl max-h-[calc(100dvh-2rem)] overflow-y-auto p-6 space-y-5" onclick="event.stopPropagation()">
            <div class="flex justify-between items-center border-b border-slate-100 pb-3">
                <h4 class="text-sm font-bold text-slate-800 uppercase tracking-wide">Edit Lokasi Rak Gudang</h4>
                <button onclick="closeRackEditModal()" class="shrink-0 p-1.5 -m-1.5 text-slate-400 hover:text-slate-600 cursor-pointer">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" class="w-5 h-5"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" /></svg>
                </button>
            </div>
            <form onsubmit="saveRackEdit(event)" class="space-y-4">
                <input type="hidden" id="edit-rack-id" value="">
                <div>
                    <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-1">Kode Rak</label>
                    <input type="text" id="edit-rack-code" required class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm font-bold text-slate-800 focus:outline-none focus:border-emerald-600 focus:bg-white">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-1">Gudang Pemilik (Entitas)</label>
                    <select id="edit-rack-entity" data-searchable class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm font-semibold text-slate-700 focus:outline-none focus:border-emerald-600 focus:bg-white">
                        <option value="">-- Tanpa Gudang (Umum) --</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-1">Deskripsi / Detail Lokasi</label>
                    <input type="text" id="edit-rack-desc" placeholder="Misal: Rak Depan Suku Cadang Motor Metik" class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm font-medium text-slate-800 focus:outline-none focus:border-emerald-600 focus:bg-white">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-1">Foto Rak</label>
                    <div id="edit-rack-img-preview-wrap" class="hidden mb-2">
                        <img id="edit-rack-img-preview" src="" alt="Foto Rak" class="w-20 h-20 object-cover rounded-xl border border-slate-200 shadow-sm">
                    </div>
                    <input type="file" id="edit-rack-image" accept="image/*" class="w-full text-xs text-slate-600 file:mr-3 file:py-2 file:px-3 file:rounded-xl file:border-0 file:text-xs file:font-semibold file:bg-emerald-50 file:text-emerald-700 hover:file:bg-emerald-100 cursor-pointer">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-1">Link Foto (Opsional)</label>
                    <input type="url" id="edit-rack-link" maxlength="500" placeholder="https://... (dipakai bila tidak ada file diunggah)" class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm font-medium text-slate-800 focus:outline-none focus:border-emerald-600 focus:bg-white">
                </div>
                <div class="flex justify-end gap-2 pt-2 border-t border-slate-100">
                    <button type="button" onclick="closeRackEditModal()" class="px-4 py-2 border border-slate-200 rounded-xl text-xs font-bold text-slate-600 hover:bg-slate-50 cursor-pointer">Batal</button>
                    <button type="submit" class="px-5 py-2 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl text-xs font-bold shadow-md cursor-pointer">Simpan Perubahan</button>
                </div>
            </form>
        </div>
    </div>

    <!-- 7. Edit Category Modal -->
    <div id="category-edit-modal" class="hidden fixed inset-0 z-[100] bg-slate-900/70 backdrop-blur-sm flex items-center justify-center p-4" onclick="if(event.target===this)closeCategoryEditModal()">
        <div class="w-full max-w-md bg-white rounded-3xl border border-slate-100 shadow-2xl max-h-[calc(100dvh-2rem)] overflow-y-auto p-6 space-y-5" onclick="event.stopPropagation()">
            <div class="flex justify-between items-center border-b border-slate-100 pb-3">
                <h4 class="text-sm font-bold text-slate-800 uppercase tracking-wide">Edit Kategori Barang</h4>
                <button onclick="closeCategoryEditModal()" class="shrink-0 p-1.5 -m-1.5 text-slate-400 hover:text-slate-600 cursor-pointer">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" class="w-5 h-5"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" /></svg>
                </button>
            </div>
            <form onsubmit="saveCategoryEdit(event)" class="space-y-4">
                <input type="hidden" id="edit-category-id" value="">
                <div>
                    <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-1">Nama Kategori</label>
                    <input type="text" id="edit-category-name" required class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm font-bold text-slate-800 focus:outline-none focus:border-emerald-600 focus:bg-white">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-1">Deskripsi (Opsional)</label>
                    <input type="text" id="edit-category-desc" placeholder="Misal: Suku cadang kategori Oli Mesin" class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm font-medium text-slate-800 focus:outline-none focus:border-emerald-600 focus:bg-white">
                </div>
                <div class="flex justify-end gap-2 pt-2 border-t border-slate-100">
                    <button type="button" onclick="closeCategoryEditModal()" class="px-4 py-2 border border-slate-200 rounded-xl text-xs font-bold text-slate-600 hover:bg-slate-50 cursor-pointer">Batal</button>
                    <button type="submit" class="px-5 py-2 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl text-xs font-bold shadow-md cursor-pointer">Simpan Perubahan</button>
                </div>
            </form>
        </div>
    </div>

    <!-- 8. Edit Supplier Modal -->
    <div id="supplier-edit-modal" class="hidden fixed inset-0 z-[100] bg-slate-900/70 backdrop-blur-sm flex items-center justify-center p-4" onclick="if(event.target===this)closeSupplierEditModal()">
        <div class="w-full max-w-md bg-white rounded-3xl border border-slate-100 shadow-2xl max-h-[calc(100dvh-2rem)] overflow-y-auto p-6 space-y-5" onclick="event.stopPropagation()">
            <div class="flex justify-between items-center border-b border-slate-100 pb-3">
                <h4 class="text-sm font-bold text-slate-800 uppercase tracking-wide">Edit Supplier Produk</h4>
                <button onclick="closeSupplierEditModal()" class="shrink-0 p-1.5 -m-1.5 text-slate-400 hover:text-slate-600 cursor-pointer">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" class="w-5 h-5"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" /></svg>
                </button>
            </div>
            <form onsubmit="saveSupplierEdit(event)" class="space-y-4">
                <input type="hidden" id="edit-supplier-id" value="">
                <div>
                    <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-1">Nama Supplier</label>
                    <input type="text" id="edit-supplier-name" required class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm font-bold text-slate-800 focus:outline-none focus:border-emerald-600 focus:bg-white">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-1">Contact Person (Opsional)</label>
                    <input type="text" id="edit-supplier-contact" placeholder="Misal: Bapak Budi" class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm font-medium text-slate-800 focus:outline-none focus:border-emerald-600 focus:bg-white">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-1">No. Telepon (Opsional)</label>
                    <input type="tel" id="edit-supplier-phone" placeholder="Misal: 0812-3456-7890" class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm font-medium text-slate-800 focus:outline-none focus:border-emerald-600 focus:bg-white">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-1">Alamat (Opsional)</label>
                    <input type="text" id="edit-supplier-address" placeholder="Misal: Jl. Industry Raya No. 12" class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm font-medium text-slate-800 focus:outline-none focus:border-emerald-600 focus:bg-white">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-1">PPN Bawaan (Penerimaan Bon)</label>
                    <select id="edit-ppn-bawaan" class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm font-medium text-slate-800 focus:outline-none focus:border-emerald-600 focus:bg-white">
                        <option value="">Kosong (tanpa bawaan)</option>
                        <option value="non">Non PPN</option>
                        <option value="include">Include (harga sudah termasuk PPN)</option>
                        <option value="exclude">Exclude (PPN ditambahkan)</option>
                    </select>
                </div>
                <div class="flex justify-end gap-2 pt-2 border-t border-slate-100">
                    <button type="button" onclick="closeSupplierEditModal()" class="px-4 py-2 border border-slate-200 rounded-xl text-xs font-bold text-slate-600 hover:bg-slate-50 cursor-pointer">Batal</button>
                    <button type="submit" class="px-5 py-2 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl text-xs font-bold shadow-md cursor-pointer">Simpan Perubahan</button>
                </div>
            </form>
        </div>
    </div>

    <!-- 9. Add Category Modal -->
    <div id="category-add-modal" class="hidden fixed inset-0 z-[100] bg-slate-900/70 backdrop-blur-sm flex items-center justify-center p-4" onclick="if(event.target===this)closeCategoryAddModal()">
        <div class="w-full max-w-md bg-white rounded-3xl border border-slate-100 shadow-2xl max-h-[calc(100dvh-2rem)] overflow-y-auto p-6 space-y-5" onclick="event.stopPropagation()">
            <div class="flex justify-between items-center border-b border-slate-100 pb-3">
                <h4 class="text-sm font-bold text-slate-800 uppercase tracking-wide">Tambah Kategori Barang</h4>
                <button onclick="closeCategoryAddModal()" class="shrink-0 p-1.5 -m-1.5 text-slate-400 hover:text-slate-600 cursor-pointer">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" class="w-5 h-5"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" /></svg>
                </button>
            </div>
            <form onsubmit="saveCategoryAdd(event)" class="space-y-4">
                <div>
                    <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-1">Nama Kategori</label>
                    <input type="text" id="add-category-name" required placeholder="Misal: Suku Cadang Metik" class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm font-bold text-slate-800 focus:outline-none focus:border-emerald-600 focus:bg-white">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-1">Deskripsi (Opsional)</label>
                    <input type="text" id="add-category-desc" placeholder="Misal: Kategori untuk semua suku cadang otomatis" class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm font-medium text-slate-800 focus:outline-none focus:border-emerald-600 focus:bg-white">
                </div>
                <div class="flex justify-end gap-2 pt-2 border-t border-slate-100">
                    <button type="button" onclick="closeCategoryAddModal()" class="px-4 py-2 border border-slate-200 rounded-xl text-xs font-bold text-slate-600 hover:bg-slate-50 cursor-pointer">Batal</button>
                    <button type="submit" class="px-5 py-2 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl text-xs font-bold shadow-md cursor-pointer">Tambah Kategori</button>
                </div>
            </form>
        </div>
    </div>

    <!-- 10. Add Rack Modal -->
    <div id="rack-add-modal" class="hidden fixed inset-0 z-[100] bg-slate-900/70 backdrop-blur-sm flex items-center justify-center p-4" onclick="if(event.target===this)closeRackAddModal()">
        <div class="w-full max-w-md bg-white rounded-3xl border border-slate-100 shadow-2xl max-h-[calc(100dvh-2rem)] overflow-y-auto p-6 space-y-5" onclick="event.stopPropagation()">
            <div class="flex justify-between items-center border-b border-slate-100 pb-3">
                <h4 class="text-sm font-bold text-slate-800 uppercase tracking-wide">Tambah Lokasi Rak Gudang</h4>
                <button onclick="closeRackAddModal()" class="shrink-0 p-1.5 -m-1.5 text-slate-400 hover:text-slate-600 cursor-pointer">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" class="w-5 h-5"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" /></svg>
                </button>
            </div>
            <form onsubmit="saveRackAdd(event)" class="space-y-4">
                <div>
                    <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-1">Kode Rak</label>
                    <input type="text" id="add-rack-code" required placeholder="Misal: RAK-A1" class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm font-bold text-slate-800 focus:outline-none focus:border-emerald-600 focus:bg-white">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-1">Gudang Pemilik (Entitas)</label>
                    <select id="add-rack-entity" data-searchable class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm font-semibold text-slate-700 focus:outline-none focus:border-emerald-600 focus:bg-white">
                        <option value="">-- Tanpa Gudang (Umum) --</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-1">Deskripsi / Detail Lokasi</label>
                    <input type="text" id="add-rack-desc" placeholder="Misal: Rak Depan Suku Cadang Motor Metik" class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm font-medium text-slate-800 focus:outline-none focus:border-emerald-600 focus:bg-white">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-1">Foto Rak (Opsional)</label>
                    <input type="file" id="add-rack-image" accept="image/*" class="w-full text-xs text-slate-600 file:mr-3 file:py-2 file:px-3 file:rounded-xl file:border-0 file:text-xs file:font-semibold file:bg-emerald-50 file:text-emerald-700 hover:file:bg-emerald-100 cursor-pointer">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-1">Link Foto (Opsional)</label>
                    <input type="url" id="add-rack-link" maxlength="500" placeholder="https://... (dipakai bila tidak ada file diunggah)" class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm font-medium text-slate-800 focus:outline-none focus:border-emerald-600 focus:bg-white">
                </div>
                <div class="flex justify-end gap-2 pt-2 border-t border-slate-100">
                    <button type="button" onclick="closeRackAddModal()" class="px-4 py-2 border border-slate-200 rounded-xl text-xs font-bold text-slate-600 hover:bg-slate-50 cursor-pointer">Batal</button>
                    <button type="submit" class="px-5 py-2 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl text-xs font-bold shadow-md cursor-pointer">Tambah Rak</button>
                </div>
            </form>
        </div>
    </div>

    <!-- 11. Add Supplier Modal -->
    <div id="supplier-add-modal" class="hidden fixed inset-0 z-[100] bg-slate-900/70 backdrop-blur-sm flex items-center justify-center p-4" onclick="if(event.target===this)closeSupplierAddModal()">
        <div class="w-full max-w-md bg-white rounded-3xl border border-slate-100 shadow-2xl max-h-[calc(100dvh-2rem)] overflow-y-auto p-6 space-y-5" onclick="event.stopPropagation()">
            <div class="flex justify-between items-center border-b border-slate-100 pb-3">
                <h4 class="text-sm font-bold text-slate-800 uppercase tracking-wide">Tambah Supplier Produk</h4>
                <button onclick="closeSupplierAddModal()" class="shrink-0 p-1.5 -m-1.5 text-slate-400 hover:text-slate-600 cursor-pointer">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" class="w-5 h-5"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" /></svg>
                </button>
            </div>
            <form onsubmit="saveSupplierAdd(event)" class="space-y-4">
                <div>
                    <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-1">Nama Supplier</label>
                    <input type="text" id="add-supplier-name" required placeholder="Misal: PT Astra Otoparts" class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm font-bold text-slate-800 focus:outline-none focus:border-emerald-600 focus:bg-white">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-1">Contact Person (Opsional)</label>
                    <input type="text" id="add-supplier-contact" placeholder="Misal: Bapak Budi" class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm font-medium text-slate-800 focus:outline-none focus:border-emerald-600 focus:bg-white">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-1">No. Telepon (Opsional)</label>
                    <input type="tel" id="add-supplier-phone" placeholder="Misal: 0812-3456-7890" class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm font-medium text-slate-800 focus:outline-none focus:border-emerald-600 focus:bg-white">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-1">Alamat (Opsional)</label>
                    <input type="text" id="add-supplier-address" placeholder="Misal: Jl. Industry Raya No. 12" class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm font-medium text-slate-800 focus:outline-none focus:border-emerald-600 focus:bg-white">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-1">PPN Bawaan (Penerimaan Bon)</label>
                    <select id="add-ppn-bawaan" class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm font-medium text-slate-800 focus:outline-none focus:border-emerald-600 focus:bg-white">
                        <option value="">Kosong (tanpa bawaan)</option>
                        <option value="non">Non PPN</option>
                        <option value="include">Include (harga sudah termasuk PPN)</option>
                        <option value="exclude">Exclude (PPN ditambahkan)</option>
                    </select>
                </div>
                <div class="flex justify-end gap-2 pt-2 border-t border-slate-100">
                    <button type="button" onclick="closeSupplierAddModal()" class="px-4 py-2 border border-slate-200 rounded-xl text-xs font-bold text-slate-600 hover:bg-slate-50 cursor-pointer">Batal</button>
                    <button type="submit" class="px-5 py-2 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl text-xs font-bold shadow-md cursor-pointer">Tambah Supplier</button>
                </div>
            </form>
        </div>
</div>

    <!-- Reusable UI helpers: searchable selectors (item 2) + row copy/inline-edit (item 1) -->
    <script src="{{ asset('js/product-card.js') }}?v={{ filemtime(public_path('js/product-card.js')) }}"></script>
    <script src="{{ asset('js/searchable-select.js') }}?v={{ filemtime(public_path('js/searchable-select.js')) }}"></script>
    <script src="{{ asset('js/inline-table-tools.js') }}?v={{ filemtime(public_path('js/inline-table-tools.js')) }}"></script>

    <!-- 12. Add Brand Modal -->
    <div id="brand-add-modal" class="hidden fixed inset-0 z-[100] bg-slate-900/70 backdrop-blur-sm flex items-center justify-center p-4" onclick="if(event.target===this)closeBrandAddModal()">
        <div class="w-full max-w-md bg-white rounded-3xl border border-slate-100 shadow-2xl max-h-[calc(100dvh-2rem)] overflow-y-auto p-6 space-y-5" onclick="event.stopPropagation()">
            <div class="flex justify-between items-center border-b border-slate-100 pb-3">
                <h4 class="text-sm font-bold text-slate-800 uppercase tracking-wide">Tambah Merk / Brand Baru</h4>
                <button type="button" onclick="closeBrandAddModal()" aria-label="Tutup modal tambah merk" class="shrink-0 p-1.5 -m-1.5 text-slate-400 hover:text-slate-600 cursor-pointer">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" class="w-5 h-5"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" /></svg>
                </button>
            </div>
            <form onsubmit="saveBrandAdd(event)" class="space-y-4">
                <div>
                    <label for="add-brand-name" class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-1">Nama Merk / Brand</label>
                    <input type="text" id="add-brand-name" required placeholder="Misal: Honda, Shell, Yamaha" class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm font-bold text-slate-800 focus:outline-none focus:border-emerald-600 focus:bg-white">
                </div>
                <div>
                    <label for="add-brand-image" class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-1">Icon / Logo Merk (Opsional)</label>
                    <input type="file" id="add-brand-image" accept="image/*" class="w-full text-xs text-slate-600 file:mr-3 file:py-2 file:px-3 file:rounded-xl file:border-0 file:text-xs file:font-semibold file:bg-emerald-50 file:text-emerald-700 hover:file:bg-emerald-100 cursor-pointer">
                </div>
                <div>
                    <label for="add-brand-link" class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-1">Link Icon (Opsional)</label>
                    <input type="url" id="add-brand-link" maxlength="500" placeholder="https://... (dipakai bila tidak ada file diunggah)" class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm font-medium text-slate-800 focus:outline-none focus:border-emerald-600 focus:bg-white">
                </div>
                <div class="flex justify-end gap-2 pt-2 border-t border-slate-100">
                    <button type="button" onclick="closeBrandAddModal()" class="px-4 py-2 border border-slate-200 rounded-xl text-xs font-bold text-slate-600 hover:bg-slate-50 cursor-pointer">Batal</button>
                    <button type="submit" class="px-5 py-2 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl text-xs font-bold shadow-md cursor-pointer">Tambah Merk</button>
                </div>
            </form>
        </div>
    </div>

    <!-- 12b. Edit Brand Modal -->
    <div id="brand-edit-modal" class="hidden fixed inset-0 z-[100] bg-slate-900/70 backdrop-blur-sm flex items-center justify-center p-4" onclick="if(event.target===this)closeBrandEditModal()">
        <div class="w-full max-w-md bg-white rounded-3xl border border-slate-100 shadow-2xl max-h-[calc(100dvh-2rem)] overflow-y-auto p-6 space-y-5" onclick="event.stopPropagation()">
            <div class="flex justify-between items-center border-b border-slate-100 pb-3">
                <h4 class="text-sm font-bold text-slate-800 uppercase tracking-wide">Ubah Merk / Brand</h4>
                <button type="button" onclick="closeBrandEditModal()" aria-label="Tutup modal ubah merk" class="shrink-0 p-1.5 -m-1.5 text-slate-400 hover:text-slate-600 cursor-pointer">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" class="w-5 h-5"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" /></svg>
                </button>
            </div>
            <form onsubmit="saveBrandEdit(event)" class="space-y-4">
                <input type="hidden" id="edit-brand-id" value="">
                <div>
                    <label for="edit-brand-name" class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-1">Nama Merk / Brand</label>
                    <input type="text" id="edit-brand-name" required class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm font-bold text-slate-800 focus:outline-none focus:border-emerald-600 focus:bg-white">
                </div>
                <div>
                    <label for="edit-brand-image" class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-1">Icon / Logo Merk</label>
                    <div id="edit-brand-img-preview-wrap" class="hidden mb-2 flex items-center gap-3">
                        <img id="edit-brand-img-preview" src="" alt="Icon Merk" width="56" height="56" class="w-14 h-14 object-contain rounded-xl border border-slate-200 bg-white p-1 shadow-sm">
                        <label class="inline-flex items-center gap-1.5 text-xs font-semibold text-rose-600 cursor-pointer">
                            <input type="checkbox" id="edit-brand-remove-image" class="rounded border-slate-300 text-rose-600 focus:ring-rose-500 cursor-pointer">
                            Hapus icon gambar
                        </label>
                    </div>
                    <input type="file" id="edit-brand-image" accept="image/*" class="w-full text-xs text-slate-600 file:mr-3 file:py-2 file:px-3 file:rounded-xl file:border-0 file:text-xs file:font-semibold file:bg-emerald-50 file:text-emerald-700 hover:file:bg-emerald-100 cursor-pointer">
                </div>
                <div>
                    <label for="edit-brand-link" class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-1">Link Icon (Opsional)</label>
                    <input type="url" id="edit-brand-link" maxlength="500" placeholder="https://... (dipakai bila tidak ada file diunggah)" class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm font-medium text-slate-800 focus:outline-none focus:border-emerald-600 focus:bg-white">
                </div>
                <div class="flex justify-end gap-2 pt-2 border-t border-slate-100">
                    <button type="button" onclick="closeBrandEditModal()" class="px-4 py-2 border border-slate-200 rounded-xl text-xs font-bold text-slate-600 hover:bg-slate-50 cursor-pointer">Batal</button>
                    <button type="submit" class="px-5 py-2 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl text-xs font-bold shadow-md cursor-pointer">Simpan Perubahan</button>
                </div>
            </form>
        </div>
    </div>

    <!-- 13. Add Unit Modal -->
    <div id="unit-add-modal" class="hidden fixed inset-0 z-[100] bg-slate-900/70 backdrop-blur-sm flex items-center justify-center p-4" onclick="if(event.target===this)closeUnitAddModal()">
        <div class="w-full max-w-md bg-white rounded-3xl border border-slate-100 shadow-2xl max-h-[calc(100dvh-2rem)] overflow-y-auto p-6 space-y-5" onclick="event.stopPropagation()">
            <div class="flex justify-between items-center border-b border-slate-100 pb-3">
                <h4 class="text-sm font-bold text-slate-800 uppercase tracking-wide">Tambah Satuan Barang Baru</h4>
                <button onclick="closeUnitAddModal()" class="shrink-0 p-1.5 -m-1.5 text-slate-400 hover:text-slate-600 cursor-pointer">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" class="w-5 h-5"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" /></svg>
                </button>
            </div>
            <form onsubmit="saveUnitAdd(event)" class="space-y-4">
                <div>
                    <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-1">Nama Satuan</label>
                    <input type="text" id="add-unit-name" required placeholder="Misal: Liter, Dus, Botol" class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm font-bold text-slate-800 focus:outline-none focus:border-emerald-600 focus:bg-white">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-1">Singkatan</label>
                    <input type="text" id="add-unit-abbr" required placeholder="Misal: Ltr, Dus, Btl" class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm font-medium text-slate-800 focus:outline-none focus:border-emerald-600 focus:bg-white">
                </div>
                <div class="flex justify-end gap-2 pt-2 border-t border-slate-100">
                    <button type="button" onclick="closeUnitAddModal()" class="px-4 py-2 border border-slate-200 rounded-xl text-xs font-bold text-slate-600 hover:bg-slate-50 cursor-pointer">Batal</button>
                    <button type="submit" class="px-5 py-2 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl text-xs font-bold shadow-md cursor-pointer">Tambah Satuan</button>
                </div>
            </form>
        </div>
    </div>
    
    <!-- 14. Add Motorcycle Type Modal -->
    <div id="motorcycle-type-add-modal" class="hidden fixed inset-0 z-[100] bg-slate-900/70 backdrop-blur-sm flex items-center justify-center p-4" onclick="if(event.target===this)closeMotorcycleTypeAddModal()">
        <div class="w-full max-w-md bg-white rounded-3xl border border-slate-100 shadow-2xl max-h-[calc(100dvh-2rem)] overflow-y-auto p-6 space-y-5" onclick="event.stopPropagation()">
            <div class="flex justify-between items-center border-b border-slate-100 pb-3">
                <h4 class="text-sm font-bold text-slate-800 uppercase tracking-wide">Tambah Tipe Motor Baru</h4>
                <button onclick="closeMotorcycleTypeAddModal()" class="shrink-0 p-1.5 -m-1.5 text-slate-400 hover:text-slate-600 cursor-pointer">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 50 24 24" stroke-width="2.5" stroke="currentColor" class="w-5 h-5"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" /></svg>
                </button>
            </div>
            <form onsubmit="saveMotorcycleTypeAdd(event)" class="space-y-4">
                <div>
                    <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-1">Nama Tipe Motor</label>
                    <input type="text" id="add-motorcycle-type-name" required placeholder="Misal: Vario, Sonic, Bike" class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm font-bold text-slate-800 focus:outline-none focus:border-emerald-600 focus:bg-white">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-1">Merk / Brand (Opsional)</label>
                    <select id="add-motorcycle-type-brand" data-searchable class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm font-medium text-slate-700 focus:outline-none focus:border-emerald-600">
                        <option value="">Tidak Spesifik</option>
                    </select>
                </div>
                <div class="flex justify-end gap-2 pt-2 border-t border-slate-100">
                    <button type="button" onclick="closeMotorcycleTypeAddModal()" class="px-4 py-2 border border-slate-200 rounded-xl text-xs font-bold text-slate-600 hover:bg-slate-50 cursor-pointer">Batal</button>
                    <button type="submit" class="px-5 py-2 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl text-xs font-bold shadow-md cursor-pointer">Tambah Tipe</button>
                </div>
            </form>
        </div>
    </div>

    <!-- 15. Edit Motorcycle Type Modal -->
    <div id="motorcycle-type-edit-modal" class="hidden fixed inset-0 z-[100] bg-slate-900/70 backdrop-blur-sm flex items-center justify-center p-4" onclick="if(event.target===this)closeMotorcycleTypeEditModal()">
        <div class="w-full max-w-md bg-white rounded-3xl border border-slate-100 shadow-2xl max-h-[calc(100dvh-2rem)] overflow-y-auto p-6 space-y-5" onclick="event.stopPropagation()">
            <div class="flex justify-between items-center border-b border-slate-100 pb-3">
                <h4 class="text-sm font-bold text-slate-800 uppercase tracking-wide">Ubah Tipe Motor</h4>
                <button onclick="closeMotorcycleTypeEditModal()" class="shrink-0 p-1.5 -m-1.5 text-slate-400 hover:text-slate-600 cursor-pointer">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 50 24 24" stroke-width="2.5" stroke="currentColor" class="w-5 h-5"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" /></svg>
                </button>
            </div>
            <form onsubmit="saveMotorcycleTypeEdit(event)" class="space-y-4">
                <input type="hidden" id="edit-motorcycle-type-id" value="">
                <div>
                    <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-1">Nama Tipe Motor</label>
                    <input type="text" id="edit-motorcycle-type-name" required class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm font-bold text-slate-800 focus:outline-none focus:border-emerald-600 focus:bg-white">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-1">Merk / Brand (Opsional)</label>
                    <select id="edit-motorcycle-type-brand" data-searchable class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm font-medium text-slate-700 focus:outline-none focus:border-emerald-600">
                        <option value="">Tidak Spesifik</option>
                    </select>
                </div>
                <div class="flex justify-end gap-2 pt-2 border-t border-slate-100">
                    <button type="button" onclick="closeMotorcycleTypeEditModal()" class="px-4 py-2 border border-slate-200 rounded-xl text-xs font-bold text-slate-600 hover:bg-slate-50 cursor-pointer">Batal</button>
                    <button type="submit" class="px-5 py-2 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl text-xs font-bold shadow-md cursor-pointer">Simpan Perubahan</button>
                </div>
            </form>
        </div>
    </div>

    <!-- JS Master Data — API Backed (MySQL) -->
    <script>
        const PRICE_TIERS = @json(\App\Support\PriceTiers::all());
        const CAN_SEE_HPP = @json($canSeeHpp); // K74: kolom Harga Modal
        const CAN_DEL_REF = @json($canDelRef); // K110: izin Hapus Data Referensi (lookup & rak)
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
        let warehouseList = [];
        let suppliers = [];
        const SUPPLIER_TAX_LABEL = { non: 'Non PPN', include: 'Include', exclude: 'Exclude' }; // K158
        let brands = [];
        let units = [];
        let motorcycleTypes = [];
        let bundles = [];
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

        // ========== Init ==========
        document.addEventListener('DOMContentLoaded', async () => {
            await Promise.all([
                loadCategories(),
                loadRackLocations(),
                loadWarehouseList(),
                loadSuppliers(),
                loadBrands(),
                loadUnits(),
                loadMotorcycleTypes(),
                // K99c: katalog produk (tab 2) baru dimuat saat tab dibuka; tab pertama tak memerlukannya.
            ]);
            populateDropdowns();
            renderLookupLists();
            fillProductFilters();

            // Item 2 — searchable/typeahead selectors (progressive enhancement over
            // the native <select> already rendered above; degrades gracefully if
            // this script fails to load, since it just never wraps the <select>).
            if (window.SearchableSelect) {
                ['prod-category', 'prod-brand', 'prod-unit', 'bundle-category'].forEach(function (id) {
                    const el = document.getElementById(id);
                    if (el) SearchableSelect.enhance(el);
                });
            }

            // Item 5 — restore remembered table/grid view preference.
            setProductViewMode(localStorage.getItem('masterData.produkViewMode') || 'table');

            // Tab 2 product search autocomplete (read-only filter + inline-edit safe).
            wireProductSearch();

            // Mark the full product list so emptying the search input restores the
            // complete set rather than re-fetching unnecessarily.
            products.__wasFullList = true;

            const editParam = new URLSearchParams(location.search).get('edit');
            if (editParam && /^\d+$/.test(editParam)) {
                try {
                    const res = await fetch(`/api/products/${editParam}`, { headers: apiHeaders });
                    if (res.ok) {
                        const targetProd = await res.json();
                        if (targetProd.bundle && targetProd.bundle.id) {
                            switchTab('bundling');
                            await loadBundles();
                            editBundle(targetProd.bundle.id);
                        } else {
                            switchTab('produk');
                            await editProduct(targetProd.id, targetProd);
                        }
                        history.replaceState(null, '', location.pathname);
                    } else if (typeof showToast === 'function') {
                        showToast('Produk tidak ditemukan.', 'warning');
                    }
                } catch (e) {
                    console.error('Auto open edit product fail:', e);
                }
            }
        });

        // ========== API Loaders ==========
        async function loadCategories() {
            const res = await fetch('/api/categories', { headers: apiHeaders });
            categories = await res.json();
            if (window.TableRowTools) TableRowTools.setOptions('categories', categories.map(c => ({ value: c.id, label: c.name })));
        }

        async function loadRackLocations() {
            const res = await fetch('/api/rack-locations', { headers: apiHeaders });
            rackLocations = await res.json();
        }

        // K81: tabel Lokasi Rak dimuat per halaman dari server (1241 rak), dengan pencarian + filter gudang.
        let rakPage = 1, rakQ = '', rakDebounce = null;
        async function loadRackTable() {
            const sel = document.getElementById('rak-filter-wh');
            if (sel && sel.options.length === 1 && warehouseList.length) {
                sel.innerHTML += warehouseList.map(w => `<option value="${w.id}">${escapeHtml(w.name || w.code)}</option>`).join('');
            }
            const p = new URLSearchParams({ per_page: 25, page: rakPage });
            if (rakQ) p.set('q', rakQ);
            if (sel && sel.value) p.set('warehouse_id', sel.value);
            const res = await fetch('/api/rack-locations?' + p, { headers: apiHeaders });
            const json = await res.json();
            if (json.last_page && rakPage > json.last_page) { rakPage = json.last_page; return loadRackTable(); }
            renderLookupTable('table-rak', json.data || []);
            document.getElementById('rak-total').innerText = `Total: ${json.total || 0}`;
            const el = document.getElementById('rak-pager');
            if (!json.total) { el.classList.add('hidden'); el.innerHTML = ''; return; }
            const b = 'h-8 px-2.5 rounded-lg border text-xs font-bold whitespace-nowrap ';
            const cur = json.current_page, last = json.last_page;
            el.classList.remove('hidden');
            el.innerHTML = `<span>${json.from}\u2013${json.to} dari <b class="text-slate-700">${json.total}</b></span><div class="flex flex-wrap items-center gap-1.5">` +
                `<button type="button" ${cur <= 1 ? 'disabled' : `onclick="goRakPage(${cur - 1})"`} class="${b}${cur <= 1 ? 'border-slate-200 text-slate-300 cursor-not-allowed' : 'border-slate-200 bg-white text-slate-600 hover:bg-slate-50 cursor-pointer'}">Sebelumnya</button>` +
                `<span class="px-1 whitespace-nowrap">Hal. <b class="text-slate-700">${cur}</b> / ${last}</span>` +
                `<button type="button" ${cur >= last ? 'disabled' : `onclick="goRakPage(${cur + 1})"`} class="${b}${cur >= last ? 'border-slate-200 text-slate-300 cursor-not-allowed' : 'border-slate-200 bg-white text-slate-600 hover:bg-slate-50 cursor-pointer'}">Berikutnya</button></div>`;
        }
        // K105c: Hapus Semua rak sesuai filter gudang + pencarian; harus ketik HAPUS.
        async function deleteAllRacks() {
            const p = new URLSearchParams();
            if (rakQ) p.set('q', rakQ);
            const wh = document.getElementById('rak-filter-wh');
            if (wh && wh.value) p.set('warehouse_id', wh.value);
            const sum = await (await fetch('/api/rack-locations-bulk?' + p, { headers: apiHeaders })).json();
            if (!sum.empty) { showToast(sum.racks ? 'Semua ' + sum.racks + ' rak masih dipakai barang, tidak ada yang dihapus.' : 'Tidak ada lokasi rak untuk dihapus.', 'error'); return; }
            const scope = (wh && wh.value ? 'gudang ' + wh.options[wh.selectedIndex].text : 'semua gudang') + (rakQ ? ' dengan pencarian "' + rakQ + '"' : '');
            const r = await Swal.fire({
                icon: 'warning', title: 'Hapus semua lokasi rak?',
                html: `<b>${sum.empty}</b> rak kosong (${escapeHtml(scope)}) akan dihapus.<br><b>${sum.used}</b> rak masih dipakai barang dan dilewati.<br>Ketik <b>HAPUS</b> untuk melanjutkan.`,
                input: 'text', showCancelButton: true, confirmButtonText: 'Hapus Semua', cancelButtonText: 'Batal', confirmButtonColor: '#e11d48',
                preConfirm: v => (v || '').trim() === 'HAPUS' ? true : Swal.showValidationMessage('Ketik HAPUS persis.'),
            });
            if (!r.isConfirmed) return;
            p.set('confirm', 'HAPUS');
            const res = await fetch('/api/rack-locations-bulk?' + p, { method: 'DELETE', headers: apiHeaders });
            const json = await res.json().catch(() => ({}));
            if (!res.ok) { showToast(json.message || 'Gagal menghapus lokasi rak.', 'error'); return; }
            rakPage = 1;
            await Promise.all([loadRackLocations(), loadRackTable()]);
            showToast(json.message);
        }
        function goRakPage(n) { rakPage = n; loadRackTable(); }
        function onRakFilter() { rakPage = 1; loadRackTable(); }
        function onRakSearch() {
            clearTimeout(rakDebounce);
            rakDebounce = setTimeout(() => { rakQ = document.getElementById('rak-search').value.trim(); rakPage = 1; loadRackTable(); }, 300);
        }

        async function loadWarehouseList() {
            const res = await fetch('/api/warehouses', { headers: apiHeaders });
            warehouseList = (await res.json()).filter(w => w.is_active !== false && w.is_active !== 0)
                .sort((a, b) => String(a.code).localeCompare(String(b.code)));
        }

        async function loadSuppliers() {
            const res = await fetch('/api/suppliers', { headers: apiHeaders });
            suppliers = await res.json();
        }

        async function loadBrands() {
            const res = await fetch('/api/brands', { headers: apiHeaders });
            brands = await res.json();
            if (window.TableRowTools) TableRowTools.setOptions('brands', brands.map(b => ({ value: b.id, label: b.name })));
        }

        async function loadUnits() {
            const res = await fetch('/api/units', { headers: apiHeaders });
            units = await res.json();
        }

        async function loadMotorcycleTypes() {
            const res = await fetch('/api/motorcycle-types', { headers: apiHeaders });
            motorcycleTypes = await res.json();
        }

        // K31: katalog dipaginasi di server (15 rb+ produk); hanya satu halaman dimuat.
        let productPage = 1;
        const PRODUCT_PAGE_SIZE = 50;
        let productSort = { sort: '', dir: 'asc' };
        let productType = 'product'; // K100b: tab aktif
        let productMissing = ''; // K178: '' | 'category' | 'brand' | 'any' | 'both'
        function productQuery() {
            const p = new URLSearchParams({ per_page: PRODUCT_PAGE_SIZE, page: productPage, product_type: productType, counts: 1 });
            const c = document.getElementById('product-filter-category').value;
            const b = document.getElementById('product-filter-brand').value;
            if (c) p.set('category_id', c);
            if (b) p.set('brand_id', b);
            if (productMissing) p.set('missing', productMissing);
            if (productSearchQ) p.set('q', productSearchQ);
            if (productSort.sort) { p.set('sort', productSort.sort); p.set('dir', productSort.dir); }
            return p.toString();
        }
        function setProductBarcodeSort(dir) {
            productSort = dir ? { sort: 'barcode', dir } : { sort: '', dir: 'asc' };
            paintProductSort();
            productPage = 1;
            loadProducts();
        }
        function paintProductSort() {
            const sel = document.getElementById('product-sort-barcode');
            if (sel) sel.value = productSort.sort === 'barcode' ? productSort.dir : '';
            document.querySelectorAll('#product-view-table th[data-sort]').forEach(th => {
                th.classList.toggle('sort-asc', th.dataset.sort === productSort.sort && productSort.dir === 'asc');
                th.classList.toggle('sort-desc', th.dataset.sort === productSort.sort && productSort.dir === 'desc');
            });
        }
        function paintProductTypeTabs(counts) {
            document.querySelectorAll('#product-type-tabs [data-ptype]').forEach(b => {
                const on = b.dataset.ptype === productType;
                b.className = 'px-4 py-2 rounded-xl text-xs font-bold border cursor-pointer ' + (on
                    ? 'bg-emerald-600 border-emerald-600 text-white'
                    : 'bg-white border-slate-200 text-slate-600 hover:bg-slate-50');
                if (counts) b.querySelector('.ptype-count').textContent = '(' + (counts[b.dataset.ptype] ?? 0).toLocaleString('id-ID') + ')';
            });
        }
        function setProductType(t) {
            if (t === productType) return;
            productType = t;
            productPage = 1;
            paintProductTypeTabs();
            loadProducts();
        }
        function applyProductFilter() { productPage = 1; loadProducts(); }
        function paintProductMissingPills(counts) {
            const countMap = counts ? { category: counts.no_category, brand: counts.no_brand, any: counts.no_any, both: counts.no_both } : null;
            document.querySelectorAll('#product-missing-filters [data-missing]').forEach(btn => {
                const mode = btn.dataset.missing;
                const active = productMissing === mode;
                btn.className = 'px-3 py-1.5 rounded-xl text-xs font-bold border cursor-pointer transition-colors ' + (active
                    ? 'bg-amber-600 border-amber-600 text-white'
                    : 'bg-white border-slate-200 text-slate-600 hover:bg-amber-50 hover:border-amber-200 hover:text-amber-800');
                btn.setAttribute('aria-pressed', active ? 'true' : 'false');
                if (countMap) {
                    const span = btn.querySelector('.missing-count');
                    if (span) span.textContent = '(' + Number(countMap[mode] ?? 0).toLocaleString('id-ID') + ')';
                }
            });
        }
        function toggleProductMissing(mode) {
            productMissing = productMissing === mode ? '' : mode;
            if (productMissing) {
                ['product-filter-category', 'product-filter-brand'].forEach(id => {
                    const el = document.getElementById(id);
                    if (el) { el.value = ''; if (typeof el.__searchableRefresh === 'function') el.__searchableRefresh(); }
                });
            }
            paintProductMissingPills();
            applyProductFilter();
        }
        function resetProductFilter() {
            ['product-filter-category', 'product-filter-brand'].forEach(id => {
                const el = document.getElementById(id);
                if (el) { el.value = ''; if (typeof el.__searchableRefresh === 'function') el.__searchableRefresh(); }
            });
            productMissing = '';
            paintProductMissingPills();
            productSearchQ = '';
            const si = document.getElementById('product-search'); if (si) si.value = '';
            document.getElementById('btn-product-search-clear')?.classList.add('hidden');
            productSort = { sort: '', dir: 'asc' };
            paintProductSort();
            applyProductFilter();
        }
        function fillProductFilters() {
            [['product-filter-category', categories, 'Tanpa Jenis / Kategori'], ['product-filter-brand', brands, 'Tanpa Merk']].forEach(([id, rows, noneLabel]) => {
                const el = document.getElementById(id), cur = el.value;
                el.innerHTML = el.options[0].outerHTML + `<option value="none">${noneLabel}</option>` + rows.map(r => `<option value="${r.id}">${escapeHtml(r.name)}</option>`).join('');
                el.value = cur;
                if (typeof el.__searchableRefresh === 'function') el.__searchableRefresh();
            });
        }
        document.addEventListener('click', e => {
            const th = e.target.closest('#product-view-table th[data-sort]');
            if (!th) return;
            productSort = { sort: th.dataset.sort, dir: productSort.sort === th.dataset.sort && productSort.dir === 'asc' ? 'desc' : 'asc' };
            paintProductSort();
            productPage = 1;
            loadProducts();
        });
        let productsLoaded = false; // K99c: katalog dimuat sekali saat tab Produk dibuka
        function syncProdBuyPriceInput(hppVal, serverLocked) {
            const hppEl = document.getElementById('prod-buy-price');
            const eyeBtn = document.getElementById('btn-prod-hpp-eye');
            if (serverLocked === true && window.BengkelPro) {
                window.BengkelPro.hppUnlocked = false;
            }
            const isLocked = window.HppAccess && window.HppAccess.isProtected() && (serverLocked === true || !window.HppAccess.isUnlocked());
            if (hppEl) {
                if (isLocked) {
                    hppEl.type = 'text';
                    hppEl.value = '••••••';
                } else if (hppEl.disabled) {
                    hppEl.type = 'text';
                    hppEl.value = (hppVal !== null && hppVal !== undefined && hppVal !== '') ? formatRp(hppVal) : '-';
                } else {
                    hppEl.value = hppVal ? Math.round(parseFloat(hppVal)) : '';
                }
            }
            if (eyeBtn && window.HppAccess) {
                const unlocked = window.HppAccess.isUnlocked();
                eyeBtn.innerHTML = unlocked ? window.HppAccess.icons.off : window.HppAccess.icons.open;
                eyeBtn.setAttribute('aria-label', unlocked ? 'Sembunyikan Harga Modal' : 'Lihat Harga Modal');
                eyeBtn.title = unlocked ? 'Sembunyikan Harga Modal' : 'Masukkan password admin untuk melihat Harga Modal';
            }
        }
        window.addEventListener('hpp:changed', async () => {
            if (productsLoaded) await loadProducts();
            const card = document.getElementById('add-product-card');
            if (card && !card.classList.contains('hidden')) {
                if (editId) {
                    const found = products.find(pr => pr.id == editId);
                    if (found) syncProdBuyPriceInput(found.hpp, !!found.hpp_locked);
                    else {
                        try {
                            const r = await fetch(`/api/products/${editId}`, { headers: apiHeaders });
                            if (r.ok) { const d = await r.json(); syncProdBuyPriceInput(d.hpp, !!d.hpp_locked); }
                        } catch (e) { syncProdBuyPriceInput(null, false); }
                    }
                } else {
                    syncProdBuyPriceInput(null, !window.HppAccess?.isUnlocked());
                }
            }
        });
        async function loadProducts() {
            productsLoaded = true;
            const res = await fetch('/api/products?' + productQuery(), { headers: apiHeaders });
            const json = await res.json();
            if (json.last_page && productPage > json.last_page) { productPage = json.last_page; return loadProducts(); }
            products = json.data || [];
            paintProductTypeTabs(json.type_counts);
            paintProductMissingPills(json.missing_counts);
            products.__wasFullList = true;
            renderProductTable();
            renderProductPager(json);
        }
        function renderProductPager(json) {
            const el = document.getElementById('product-server-pager');
            if (!el) return;
            if (!json || !json.total) { el.classList.add('hidden'); el.innerHTML = ''; return; }
            const btn = 'min-w-[2rem] h-8 px-2.5 rounded-lg border text-xs font-bold ';
            const idle = 'border-slate-200 bg-white text-slate-600 hover:bg-slate-50 cursor-pointer';
            const off = 'border-slate-200 bg-white text-slate-300 cursor-not-allowed';
            const cur = json.current_page, last = json.last_page;
            el.classList.remove('hidden');
            el.innerHTML = '<span>Menampilkan <b class="text-slate-700">' + json.from + '\u2013' + json.to + '</b> dari <b class="text-slate-700">' + json.total + '</b> produk</span>' +
                '<div class="flex flex-wrap items-center gap-1.5">' +
                '<button type="button" ' + (cur <= 1 ? 'disabled' : 'onclick="goProductPage(' + (cur - 1) + ')"') + ' class="' + btn + (cur <= 1 ? off : idle) + 'whitespace-nowrap">Sebelumnya</button>' +
                '<label class="flex items-center gap-1 px-1 whitespace-nowrap">ke halaman <input type="number" min="1" max="' + last + '" value="' + cur + '" onkeydown="if(event.key===\'Enter\')goProductPage(Math.min(' + last + ',this.value))" class="w-16 h-8 px-1.5 rounded-lg border border-slate-200 text-xs text-center"></label>' +
                '<span class="px-2 whitespace-nowrap">Halaman <b class="text-slate-700">' + cur + '</b> / ' + last + '</span>' +
                '<button type="button" ' + (cur >= last ? 'disabled' : 'onclick="goProductPage(' + (cur + 1) + ')"') + ' class="' + btn + (cur >= last ? off : idle) + 'whitespace-nowrap">Berikutnya</button></div>';
        }
        function goProductPage(n) {
            n = parseInt(n, 10);
            if (!n || n < 1) return;
            productPage = n;
            loadProducts();
        }

        // ========== Tab 2 pencarian produk (K65) ==========
        // Mengetik langsung menyaring TABEL (server, tertunda 300 ms) bersama filter Jenis/Merk, urutan, halaman.
        // Server mencari di nama, SKU, barcode, Keterangan, Kata Kunci, alias (Product::scopeSearch). Tanpa dropdown saran.
        let productSearchDebounce = null;
        let productSearchQ = '';

        function escapeHtmlProduct(s) {
            return String(s == null ? '' : s).replace(/[&<>"']/g, c =>
                ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
        }
        async function fetchProductSuggestions(term) { // dipakai pemilih komponen bundling
            const f = new URLSearchParams({ q: term });
            const res = await fetch('/api/products/search?' + f, { headers: apiHeaders });
            if (!res.ok) return [];
            return await res.json();
        }
        function clearProductSearch() {
            document.getElementById('product-search').value = '';
            clearTimeout(productSearchDebounce);
            productSearchQ = '';
            productPage = 1;
            loadProducts();
            document.getElementById('btn-product-search-clear').classList.add('hidden');
        }
        function wireProductSearch() {
            const input = document.getElementById('product-search');
            if (!input || input.__productSearchWired) return;
            input.__productSearchWired = true;
            const run = () => {
                productSearchQ = input.value.trim();
                productPage = 1;
                document.getElementById('btn-product-search-clear').classList.toggle('hidden', !productSearchQ);
                loadProducts();
            };
            input.addEventListener('input', function () {
                clearTimeout(productSearchDebounce);
                productSearchDebounce = setTimeout(run, 300);
            });
            input.addEventListener('keydown', function (e) {
                if (e.key === 'Enter') { e.preventDefault(); clearTimeout(productSearchDebounce); run(); }
            });
        }

        // ========== Populate Dropdowns ==========
        function populateDropdowns() {
            fillProductFilters();
            // Category dropdown
            const catSelect = document.getElementById('prod-category');
            catSelect.innerHTML = '<option value="">Pilih Kategori...</option>' +
                categories.map(c => `<option value="${c.id}">${c.name}</option>`).join('');

            renderRackSelects();

            // Brand dropdown
            const brandSelect = document.getElementById('prod-brand');
            brandSelect.innerHTML = '<option value="">Pilih Merk...</option>' +
                brands.map(b => `<option value="${b.id}">${b.name}</option>`).join('');

            // Unit dropdown
            const unitSelect = document.getElementById('prod-unit');
            // K113: satuan bawaan = PCS (nama/singkatan, abaikan huruf besar-kecil); tak ada -> satuan pertama
            const pcsUnit = units.find(u => [u.name, u.abbreviation].some(x => String(x || '').trim().toLowerCase() === 'pcs'));
            unitSelect.innerHTML = units.map(u => `<option value="${u.id}" ${pcsUnit && u.id === pcsUnit.id ? 'selected' : ''}>${u.name} (${u.abbreviation})</option>`).join('');
            refreshProductSelects();
        }

        // K113: nilai <select> diisi lewat kode tidak memicu change, jadi teks kotak pencarian harus disegarkan manual.
        // K114: sama untuk kategori paket bundling.
        function refreshBundleCategory() {
            const el = document.getElementById('bundle-category');
            if (el && el.__searchableRefresh) el.__searchableRefresh();
        }
        function refreshProductSelects() {
            ['prod-category', 'prod-brand', 'prod-unit'].forEach(id => {
                const el = document.getElementById(id);
                if (el && el.__searchableRefresh) el.__searchableRefresh();
            });
        }

        // T3 (K55): rak & gudang dimuat ulang tiap form produk dibuka, jadi rak yang baru dibuat langsung tampil.
        async function refreshRackOptions() {
            await Promise.all([loadRackLocations(), loadWarehouseList()]);
            renderRackSelects();
        }

        function renderRackSelects() {
            // K36: satu pilihan rak per gudang (opsi = rak milik gudang itu saja)
            document.getElementById('prod-racks').innerHTML = warehouseList.map(w => `
                <div class="flex items-center gap-2 max-sm:flex-col max-sm:items-stretch max-sm:gap-1">
                    <span class="w-40 shrink-0 text-xs font-semibold text-slate-600 sm:truncate max-sm:w-auto max-sm:break-words" title="${w.name}">${w.name} <span class="text-slate-400">(${w.code})</span></span>
                    <select data-searchable data-rack-wh="${w.id}" class="min-w-0 w-full sm:w-auto flex-1 px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-sm focus:outline-none focus:border-emerald-600 focus:bg-white transition-all">
                        <option value="">- Tanpa rak -</option>
                        ${rackLocations.filter(r => String(r.warehouse_id) === String(w.id)).map(r => `<option value="${r.id}">${r.code}${r.description ? ' (' + r.description + ')' : ''}</option>`).join('')}
                    </select>
                </div>`).join('') || '<span class="text-xs text-slate-400">Belum ada gudang.</span>';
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

            if (tabName === 'produk' && !productsLoaded) {
                loadProducts();
            }
            if (tabName === 'bundling') {
                loadBundles();
            }
        }

        // K212: pratinjau + centang hapus gambar produk; sekaligus mengosongkan pilihan file produk sebelumnya.
        function paintProductImage(url) {
            const img = document.getElementById('prod-image-preview');
            img.src = url || '';
            img.classList.toggle('hidden', !url);
            document.getElementById('prod-image-remove-wrap').classList.toggle('hidden', !url);
            document.getElementById('prod-image-remove-wrap').classList.toggle('flex', !!url);
            document.getElementById('prod-image-remove').checked = false;
            document.getElementById('prod-image').value = '';
            document.getElementById('prod-rack-image').value = '';
        }
        // K134: pratinjau foto rak milik produk di form (kosong untuk produk baru).
        function paintProductRackImage(url) {
            const img = document.getElementById('prod-rack-image-preview');
            img.src = url || '';
            img.classList.toggle('hidden', !url);
            document.getElementById('prod-rack-image-remove-wrap').classList.toggle('hidden', !url);
            document.getElementById('prod-rack-image-remove-wrap').classList.toggle('flex', !!url);
            document.getElementById('prod-rack-image-remove').checked = false;
        }
        function toggleProductForm() {
            editId = null;
            originalBarcodes = [];
            duplicateSource = null;
            setProductFormTitle();
            const card = document.getElementById('add-product-card');
            card.classList.toggle('hidden');
            if (!card.classList.contains('hidden')) {
                paintProductImage(null);
                paintProductRackImage(null);
                refreshRackOptions();
                document.getElementById('prod-type').value = productType; // K100b: tipe awal = tab aktif
                hetPctSync();
                toggleProdType();
            }
            if (card.classList.contains('hidden')) {
                const form = card.querySelector('form');
                if (form) form.reset();
                toggleProdType();
                resetUnitConversionRows();
                hetPctSync();
            }
            refreshProductSelects();
        }

         // ========== TAB 1: Lookup Lists ==========
        function attachSavedListeners() {
            ['table-kategori', 'table-rak', 'table-supplier'].forEach(id => {
                const t = document.getElementById(id);
                if (t && !t.__trtSaved) {
                    t.__trtSaved = true;
                    t.addEventListener('trt:saved', e => {
                        const { record, recordId } = e.detail;
                        const arr = id === 'table-kategori' ? categories : id === 'table-rak' ? rackLocations : suppliers;
                        const idx = arr.findIndex(x => x.id == recordId);
                        if (idx >= 0 && record) arr[idx] = Object.assign({}, arr[idx], record);
                        renderLookupLists();
                    });
                }
            });
            const bt = document.getElementById('table-bundling');
            if (bt && !bt.__trtSaved) {
                bt.__trtSaved = true;
                bt.addEventListener('trt:saved', e => {
                    const { record, recordId } = e.detail;
                    const idx = bundles.findIndex(x => x.id == recordId);
                    if (idx >= 0 && record) bundles[idx] = Object.assign({}, bundles[idx], record);
                    renderBundleList(bundles);
                });
            }
        }

        function renderLookupLists() {
            renderLookupTable('table-kategori', categories);
            loadRackTable();
            renderLookupTable('table-supplier', suppliers);
            renderList('list-brand', brands, 'name');
            renderList('list-unit', units, 'name');
            renderList('list-motorcycle-type', motorcycleTypes, 'name');
            // Derive unique entities from rack locations for the entity_id select options
            const entityMap = new Map();
            rackLocations.forEach(r => { if (r.entity?.id) entityMap.set(r.entity.id, r.entity); });
            TableRowTools.setOptions('entities', Array.from(entityMap.values()).map(e => ({
                value: e.id,
                label: e.name || e.code || 'Gudang'
            })));
            attachSavedListeners();
        }

        function renderList(listId, items, field) {
            const list = document.getElementById(listId);
            const typeMap = {
                'list-kategori': 'kategori',
                'list-brand': 'brand',
                'list-unit': 'unit',
                'list-motorcycle-type': 'motorcycle-type',
                'list-rak': 'rak',
                'list-supplier': 'supplier'
            };
            const type = typeMap[listId];

            list.innerHTML = items.map(item => {
                let imgHtml = '';
                let editHtml = '';
                let labelHtml = escapeHtmlProduct(item[field] ?? '');
                if (listId === 'list-rak') {
                    if (item.image_url || (item.image_path && item.image_path.startsWith('http'))) {
                        const imgUrl = item.image_url || (item.image_path && item.image_path.startsWith('http') ? item.image_path : '');
                        imgHtml = `<button data-src="${escapeHtmlProduct(imgUrl)}" data-t="Foto Rak: ${escapeHtmlProduct(item.code)}" onclick="openImagePreviewModal(this.dataset.src, this.dataset.t)" type="button" class="text-emerald-600 hover:text-emerald-800 text-xs font-semibold hover:underline mr-1 cursor-pointer max-lg:min-h-8 max-lg:px-2" title="Lihat Foto Rak">Foto</button>`;
                    }
                    editHtml = `<button onclick="openRackEditModal(${item.id})" type="button" class="text-sky-600 hover:text-sky-800 text-xs font-semibold hover:underline max-lg:min-h-8 max-lg:px-2 mr-1 cursor-pointer">Ubah</button>`;
                } else if (listId === 'list-brand') {
                    const brandImg = item.image_url || (item.image_path && /^https?:\/\//i.test(item.image_path) ? item.image_path : '');
                    if (brandImg) {
                        imgHtml = `<button type="button" data-src="${escapeHtmlProduct(brandImg)}" data-title="Icon Merk: ${escapeHtmlProduct(item.name)}" onclick="openImagePreviewModal(this.dataset.src, this.dataset.title)" class="text-emerald-600 hover:text-emerald-800 text-xs font-semibold hover:underline mr-1 cursor-pointer max-lg:min-h-8 max-lg:px-2" title="Lihat Icon Merk">Foto</button>`;
                    }
                    labelHtml = `<span class="inline-flex items-center gap-2 font-bold text-slate-900">${brandImg ? `<img src="${escapeHtmlProduct(brandImg)}" alt="${escapeHtmlProduct(item.name)}" width="20" height="20" class="w-5 h-5 object-contain rounded border border-slate-200 bg-white shrink-0" onerror="this.remove()">` : ''}${escapeHtmlProduct(item.name)}</span>`;
                    editHtml = `<button onclick="editLookup('${type}', ${item.id})" type="button" class="text-sky-600 hover:text-sky-800 text-xs font-semibold hover:underline max-lg:min-h-8 max-lg:px-2 mr-1 cursor-pointer">Ubah</button>`;
                } else {
                    editHtml = `<button onclick="editLookup('${type}', ${item.id})" type="button" class="text-sky-600 hover:text-sky-800 text-xs font-semibold hover:underline max-lg:min-h-8 max-lg:px-2 mr-1 cursor-pointer">Ubah</button>`;
                }
                const entityName = (listId === 'list-rak' && item.entity) ? ` <span class="text-[10px] text-slate-400 font-normal">(${item.entity.name})</span>` : '';
                return `<tr>
                    <td class="py-2.5 break-words min-w-0">${labelHtml}${entityName}</td>
                    <td class="py-2.5"><div class="flex items-center justify-end gap-1.5 max-lg:gap-3">
                        ${imgHtml}
                        ${editHtml}
                        ${CAN_DEL_REF ? `<button onclick="deleteLookup('${listId}', ${item.id})" class="text-rose-500 hover:text-rose-700 text-xs font-semibold hover:underline max-lg:min-h-8 max-lg:px-2 cursor-pointer">Hapus</button>` : ''}
                    </div></td>
                </tr>`;
            }).join('');
            // Update count
            const parent = list.closest('.space-y-4');
            if (parent) {
                const badge = parent.querySelector('span.rounded-full');
                if (badge) badge.innerText = `Total: ${items.length}`;
            }
        }

        function renderLookupTable(tableId, items) {
            const tbody = document.getElementById(tableId + '-body');
            const table = document.getElementById(tableId);
            tbody.innerHTML = items.map(item => {
                const id = item.id;
                if (tableId === 'table-kategori') {
                    return `<tr data-id="${id}">
                        <td data-field="name" data-value="${item.name || ''}">${item.name || '-'}</td>
                        <td data-field="description" data-value="${item.description ?? ''}">${item.description || '-'}</td>
                        <td class="px-2 py-2 text-center"><div class="flex items-center justify-center gap-1.5 max-lg:gap-3"><button onclick="openCategoryEditModal(${id})" class="text-sky-600 hover:text-sky-800 text-xs font-semibold hover:underline max-lg:min-h-8 max-lg:px-2">Ubah</button>${CAN_DEL_REF ? `<button onclick="deleteLookup('list-kategori', ${id})" class="text-rose-500 hover:text-rose-700 text-xs font-semibold hover:underline max-lg:min-h-8 max-lg:px-2">Hapus</button>` : ''}</div></td>
                    </tr>`;
                } else if (tableId === 'table-rak') {
                    const entityName = item.entity?.name || item.entity?.code || 'Gudang Umum';
                    const photoBtn = item.image_url || (item.image_path && item.image_path.startsWith('http'))
                        ? `<button data-src="${escapeHtmlProduct(item.image_url || (item.image_path && item.image_path.startsWith('http') ? item.image_path : ''))}" data-t="Foto Rak: ${escapeHtmlProduct(item.code)}" onclick="openImagePreviewModal(this.dataset.src, this.dataset.t)" class="text-emerald-600 hover:text-emerald-800 text-xs font-semibold hover:underline cursor-pointer max-lg:min-h-8 max-lg:px-2" title="Lihat Foto Rak">Foto</button>`
                        : '<span class="text-slate-400 text-xs">–</span>';
                    const descText = item.description || '-';
                    // K137: kolom Link = foto rak yang berupa tautan http(s); unggahan tidak punya link.
                    const rackLink = /^https?:\/\//i.test(item.image_path || '')
                        ? `<a href="${escapeHtmlProduct(item.image_path)}" target="_blank" rel="noopener noreferrer" class="text-sky-600 hover:underline text-xs font-semibold">Buka</a>`
                        : '<span class="text-slate-400 text-xs">–</span>';
                    return `<tr data-id="${id}">
                        <td data-field="code" data-value="${item.code || ''}" class="min-w-0 whitespace-nowrap">${item.code || '-'}</td>
                        <td data-field="entity_id" data-value="${item.entity?.id ?? item.entity_id ?? ''}" class="min-w-0 truncate">${entityName}</td>
                        <td class="px-2 py-1">
                            <div class="text-xs">
                                <div class="truncate font-medium text-slate-700">${descText}</div>
                                <div class="text-slate-400 mt-0.5">${photoBtn}</div>
                            </div>
                        </td>
                        <td class="px-2 py-2 text-center">${rackLink}</td>
                        <td class="px-2 py-2 text-center min-w-[100px]"><div class="flex items-center justify-center gap-1.5 max-lg:gap-3"><button onclick="openRackEditModal(${id})" class="text-sky-600 hover:text-sky-800 text-xs font-semibold hover:underline max-lg:min-h-8 max-lg:px-2">Ubah</button>${CAN_DEL_REF ? `<button onclick="deleteLookup('list-rak', ${id})" class="text-rose-500 hover:text-rose-700 text-xs font-semibold hover:underline max-lg:min-h-8 max-lg:px-2">Hapus</button>` : ''}</div></td>
                    </tr>`;
                } else if (tableId === 'table-supplier') {
                    const nameText = item.name || '-';
                    const contactText = item.contact_person || '-';
                    const phoneText = item.phone || '-';
                    const addressText = item.address || '-';
                    return `<tr data-id="${id}">
                        <td data-field="name" data-value="${item.name || ''}" class="min-w-0 truncate">${nameText}</td>
                        <td data-field="contact_person" data-value="${item.contact_person ?? ''}" class="min-w-0">
                            <div class="text-xs">
                                <div class="font-medium text-slate-700 truncate">${contactText}</div>
                                <div class="text-slate-500 mt-0.5">${phoneText}</div>
                                <div class="text-slate-400 text-[11px] truncate mt-0.5">${addressText}</div>
                            </div>
                        </td>
                        <td class="px-2 py-2 min-w-0 text-xs">${SUPPLIER_TAX_LABEL[item.default_tax_mode] || '-'}</td>
                        <td class="px-2 py-2 text-center min-w-[100px]"><div class="flex items-center justify-center gap-1.5 max-lg:gap-3"><button onclick="openSupplierEditModal(${id})" class="text-sky-600 hover:text-sky-800 text-xs font-semibold hover:underline max-lg:min-h-8 max-lg:px-2">Ubah</button>${CAN_DEL_REF ? `<button onclick="deleteLookup('list-supplier', ${id})" class="text-rose-500 hover:text-rose-700 text-xs font-semibold hover:underline max-lg:min-h-8 max-lg:px-2">Hapus</button>` : ''}</div></td>
                    </tr>`;
                }
                return '';
            }).join('');
            // Update count badge
            const parent = table.closest('.space-y-4');
            if (parent) {
                const badge = parent.querySelector('span.rounded-full');
                if (badge) badge.innerText = `Total: ${items.length}`;
            }
        }

        function editLookup(type, id) {
            if (type === 'kategori') {
                openCategoryEditModal(id);
            } else if (type === 'supplier') {
                openSupplierAddModal(id);
            } else if (type === 'rak') {
                openRackEditModal(id);
            } else if (type === 'brand') {
                openBrandEditModal(id);
            } else if (type === 'unit') {
                openUnitEditModal(id);
            } else if (type === 'motorcycle-type') {
                openMotorcycleTypeEditModal(id);
            }
        }

        // ========== Brand Add / Edit Modal ==========
        function openBrandAddModal() {
            document.getElementById('add-brand-name').value = '';
            const fileEl = document.getElementById('add-brand-image');
            if (fileEl) fileEl.value = '';
            const linkEl = document.getElementById('add-brand-link');
            if (linkEl) linkEl.value = '';
            document.getElementById('brand-add-modal').classList.remove('hidden');
        }

        function closeBrandAddModal() {
            document.getElementById('brand-add-modal').classList.add('hidden');
        }

        async function saveBrandAdd(e) {
            e.preventDefault();
            const name = document.getElementById('add-brand-name').value.trim();
            const fileInput = document.getElementById('add-brand-image');
            const link = (document.getElementById('add-brand-link')?.value || '').trim();

            if (!name) {
                showToast('Nama merk tidak boleh kosong', 'warning');
                return;
            }

            const formData = new FormData();
            formData.append('name', name);
            if (fileInput && fileInput.files[0]) {
                formData.append('image', window.FormUX ? await FormUX.shrinkImage(fileInput.files[0]) : fileInput.files[0]);
            } else if (link) {
                formData.append('image_path', link);
            }

            try {
                const res = await fetch('/api/brands', {
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' },
                    body: formData
                });
                if (res.ok) {
                    closeBrandAddModal();
                    await loadBrands();
                    renderLookupLists();
                    populateDropdowns();
                    showToast(`Merk "${name}" berhasil ditambahkan!`, 'success');
                } else {
                    const err = await res.json();
                    showToast(err.message || 'Gagal menambahkan merk.', 'error');
                }
            } catch(ex) {
                showToast('Error: ' + ex.message, 'error');
            }
        }

        function openBrandEditModal(id) {
            const b = brands.find(item => item.id === id);
            if (!b) return;
            document.getElementById('edit-brand-id').value = b.id;
            document.getElementById('edit-brand-name').value = b.name || '';
            const imgWrap = document.getElementById('edit-brand-img-preview-wrap');
            const imgPreview = document.getElementById('edit-brand-img-preview');
            const imgUrl = b.image_url || (b.image_path && /^https?:\/\//i.test(b.image_path) ? b.image_path : '');
            if (imgUrl) {
                imgPreview.src = imgUrl;
                imgWrap.classList.remove('hidden');
            } else {
                imgPreview.src = '';
                imgWrap.classList.add('hidden');
            }
            document.getElementById('edit-brand-remove-image').checked = false;
            document.getElementById('edit-brand-image').value = '';
            const linkEl = document.getElementById('edit-brand-link');
            linkEl.value = /^https?:\/\//i.test(b.image_path || '') ? b.image_path : '';
            linkEl.dataset.initial = linkEl.value;
            document.getElementById('brand-edit-modal').classList.remove('hidden');
        }

        function closeBrandEditModal() {
            document.getElementById('brand-edit-modal').classList.add('hidden');
        }

        async function saveBrandEdit(e) {
            e.preventDefault();
            const id = document.getElementById('edit-brand-id').value;
            const name = document.getElementById('edit-brand-name').value.trim();
            const fileInput = document.getElementById('edit-brand-image');
            const removeImg = document.getElementById('edit-brand-remove-image').checked;
            if (!name) {
                showToast('Nama merk tidak boleh kosong', 'warning');
                return;
            }
            const formData = new FormData();
            formData.append('_method', 'PUT');
            formData.append('name', name);
            if (removeImg) {
                formData.append('remove_image', '1');
            } else if (fileInput && fileInput.files[0]) {
                formData.append('image', window.FormUX ? await FormUX.shrinkImage(fileInput.files[0]) : fileInput.files[0]);
            } else {
                const linkEl = document.getElementById('edit-brand-link');
                const link = linkEl.value.trim();
                if (link !== (linkEl.dataset.initial || '')) formData.append('image_path', link);
            }

            try {
                const res = await fetch(`/api/brands/${id}`, {
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' },
                    body: formData
                });
                if (res.ok) {
                    closeBrandEditModal();
                    await loadBrands();
                    renderLookupLists();
                    populateDropdowns();
                    showToast('Merk berhasil diperbarui!', 'success');
                } else {
                    const err = await res.json();
                    showToast(err.message || 'Gagal mengubah merk.', 'error');
                }
            } catch(ex) {
                showToast('Error: ' + ex.message, 'error');
            }
        }

        // ========== Motorcycle Type Add / Edit Modal ==========
        async function loadBrandsForModal() {
            if (brands.length) return brands;
            try {
                const res = await fetch('/api/brands', { headers: apiHeaders });
                const data = await res.json();
                brands.push(...data.filter(b => !brands.some(existing => existing.id === b.id)));
                return brands;
            } catch(e) {
                return [];
            }
        }

        function populateMotorcycleTypeBrandDropdown() {
            const select = document.getElementById('add-motorcycle-type-brand');
            loadBrandsForModal().then(allBrands => {
                select.innerHTML = '<option value="">Tidak Spesifik</option>' +
                    allBrands.map(b => `<option value="${b.id}">${b.name}</option>`).join('');
            });
        }

        function openMotorcycleTypeAddModal() {
            document.getElementById('add-motorcycle-type-name').value = '';
            document.getElementById('add-motorcycle-type-brand').value = '';
            populateMotorcycleTypeBrandDropdown();
            document.getElementById('motorcycle-type-add-modal').classList.remove('hidden');
        }

        function closeMotorcycleTypeAddModal() {
            document.getElementById('motorcycle-type-add-modal').classList.add('hidden');
        }

        async function saveMotorcycleTypeAdd(e) {
            e.preventDefault();
            const name = document.getElementById('add-motorcycle-type-name').value.trim();
            const brandId = document.getElementById('add-motorcycle-type-brand').value;
            const brandName = brandId ? (brands.find(b => String(b.id) === String(brandId))?.name || '') : '';

            if (!name) {
                showToast('Nama tipe motor tidak boleh kosong', 'warning');
                return;
            }

            try {
                const res = await fetch('/api/motorcycle-types', {
                    method: 'POST',
                    headers: apiHeaders,
                    body: JSON.stringify({ name, brand: brandName || null })
                });
                if (res.ok) {
                    closeMotorcycleTypeAddModal();
                    await loadMotorcycleTypes();
                    renderLookupLists();
                    showToast(`Tipe motor "${name}" berhasil ditambahkan!`, 'success');
                } else {
                    const err = await res.json();
                    showToast(err.message || 'Gagal menambahkan tipe motor.', 'error');
                }
            } catch(ex) {
                showToast('Error: ' + ex.message, 'error');
            }
        }

        async function openMotorcycleTypeEditModal(id) {
            const mt = motorcycleTypes.find(item => item.id === id);
            if (!mt) return;
            
            await loadBrandsForModal();
            const brandSelect = document.getElementById('edit-motorcycle-type-brand');
            brandSelect.innerHTML = '<option value="">Tidak Spesifik</option>' +
                brands.map(b => `<option value="${b.id}">${b.name}</option>`).join('');
            const brandOption = Array.from(brandSelect.options).find(opt => opt.textContent === (mt.brand || ''));
            brandSelect.value = brandOption ? brandOption.value : '';

            document.getElementById('edit-motorcycle-type-id').value = mt.id;
            document.getElementById('edit-motorcycle-type-name').value = mt.name || '';
            document.getElementById('motorcycle-type-edit-modal').classList.remove('hidden');
        }

        function closeMotorcycleTypeEditModal() {
            document.getElementById('motorcycle-type-edit-modal').classList.add('hidden');
        }

        async function saveMotorcycleTypeEdit(e) {
            e.preventDefault();
            const id = document.getElementById('edit-motorcycle-type-id').value;
            const name = document.getElementById('edit-motorcycle-type-name').value.trim();
            const brandId = document.getElementById('edit-motorcycle-type-brand').value;
            const brandName = brandId ? (brands.find(b => String(b.id) === String(brandId))?.name || '') : '';

            if (!name) {
                showToast('Nama tipe motor tidak boleh kosong', 'warning');
                return;
            }

            try {
                const res = await fetch(`/api/motorcycle-types/${id}`, {
                    method: 'PUT',
                    headers: apiHeaders,
                    body: JSON.stringify({ name, brand: brandName || null })
                });
                if (res.ok) {
                    closeMotorcycleTypeEditModal();
                    await loadMotorcycleTypes();
                    renderLookupLists();
                    populateDropdowns();
                    showToast('Tipe motor berhasil diperbarui!', 'success');
                } else {
                    const err = await res.json();
                    showToast(err.message || 'Gagal memperbarui tipe motor.', 'error');
                }
            } catch(ex) {
                showToast('Error: ' + ex.message, 'error');
            }
        }

        // ========== Unit Add / Edit Modal ==========
        function openUnitAddModal() {
            document.getElementById('add-unit-name').value = '';
            document.getElementById('add-unit-abbr').value = '';
            document.getElementById('unit-add-modal').classList.remove('hidden');
        }

        function closeUnitAddModal() {
            document.getElementById('unit-add-modal').classList.add('hidden');
        }

        async function saveUnitAdd(e) {
            e.preventDefault();
            const name = document.getElementById('add-unit-name').value.trim();
            const abbreviation = document.getElementById('add-unit-abbr').value.trim();

            if (!name || !abbreviation) {
                showToast('Nama dan Singkatan satuan wajib diisi!', 'warning');
                return;
            }

            try {
                const res = await fetch('/api/units', {
                    method: 'POST',
                    headers: apiHeaders,
                    body: JSON.stringify({ name, abbreviation })
                });
                if (res.ok) {
                    closeUnitAddModal();
                    await loadUnits();
                    renderLookupLists();
                    populateDropdowns();
                    showToast(`Satuan "${name}" berhasil ditambahkan!`, 'success');
                } else {
                    const err = await res.json();
                    showToast(err.message || 'Gagal menambahkan satuan.', 'error');
                }
            } catch(ex) {
                showToast('Error: ' + ex.message, 'error');
            }
        }

        async function openUnitEditModal(id) {
            const u = units.find(item => item.id === id);
            if (!u) return;
            const { value: formValues } = await Swal.fire({
                title: 'Ubah Satuan Barang',
                html:
                    `<input id="swal-unit-name" class="swal2-input" value="${u.name}" placeholder="Nama Satuan">` +
                    `<input id="swal-unit-abbr" class="swal2-input" value="${u.abbreviation}" placeholder="Singkatan">`,
                focusConfirm: false,
                showCancelButton: true,
                confirmButtonText: 'Simpan Perubahan',
                cancelButtonText: 'Batal',
                confirmButtonColor: '#10b981',
                preConfirm: () => {
                    const name = document.getElementById('swal-unit-name').value;
                    const abbr = document.getElementById('swal-unit-abbr').value;
                    if (!name || !abbr) {
                        Swal.showValidationMessage('Nama dan Singkatan wajib diisi!');
                    }
                    return { name, abbreviation: abbr };
                }
            });
            if (formValues) {
                const res = await fetch(`/api/units/${id}`, {
                    method: 'PUT',
                    headers: apiHeaders,
                    body: JSON.stringify(formValues)
                });
                if (res.ok) {
                    await loadUnits();
                    renderLookupLists();
                    populateDropdowns();
                    showToast('Satuan berhasil diperbarui!', 'success');
                } else {
                    showToast('Gagal mengubah satuan.', 'error');
                }
            }
        }

        // ========== Category Edit Modal ==========
        function openCategoryEditModal(id) {
            const cat = categories.find(c => c.id === id);
            if (!cat) return;
            document.getElementById('edit-category-id').value = cat.id;
            document.getElementById('edit-category-name').value = cat.name || '';
            document.getElementById('edit-category-desc').value = cat.description || '';
            document.getElementById('category-edit-modal').classList.remove('hidden');
        }

        function closeCategoryEditModal() {
            document.getElementById('category-edit-modal').classList.add('hidden');
        }

        async function saveCategoryEdit(e) {
            e.preventDefault();
            const id = document.getElementById('edit-category-id').value;
            const name = document.getElementById('edit-category-name').value.trim();
            const description = document.getElementById('edit-category-desc').value.trim();

            if (!name) {
                showToast('Nama kategori tidak boleh kosong', 'warning');
                return;
            }

            try {
                const res = await fetch(`/api/categories/${id}`, {
                    method: 'PUT',
                    headers: apiHeaders,
                    body: JSON.stringify({ name, description }),
                });
                if (res.ok) {
                    closeCategoryEditModal();
                    await loadCategories();
                    renderLookupLists();
                    populateDropdowns();
                    showToast('Kategori barang berhasil diperbarui!', 'success');
                } else {
                    const err = await res.json();
                    showToast(err.message || 'Gagal memperbarui kategori.', 'error');
                }
            } catch(ex) {
                showToast('Error: ' + ex.message, 'error');
            }
        }

        // ========== Supplier Edit Modal ==========
        function openSupplierEditModal(id) {
            const sup = suppliers.find(s => s.id === id);
            if (!sup) return;
            document.getElementById('edit-supplier-id').value = sup.id;
            document.getElementById('edit-supplier-name').value = sup.name || '';
            document.getElementById('edit-supplier-contact').value = sup.contact_person || '';
            document.getElementById('edit-supplier-phone').value = sup.phone || '';
            document.getElementById('edit-supplier-address').value = sup.address || '';
            document.getElementById('edit-ppn-bawaan').value = sup.default_tax_mode || '';
            document.getElementById('supplier-edit-modal').classList.remove('hidden');
        }

        function closeSupplierEditModal() {
            document.getElementById('supplier-edit-modal').classList.add('hidden');
        }

        async function saveSupplierEdit(e) {
            e.preventDefault();
            const id = document.getElementById('edit-supplier-id').value;
            const name = document.getElementById('edit-supplier-name').value.trim();
            const contact_person = document.getElementById('edit-supplier-contact').value.trim();
            const phone = document.getElementById('edit-supplier-phone').value.trim();
            const address = document.getElementById('edit-supplier-address').value.trim();
            const default_tax_mode = document.getElementById('edit-ppn-bawaan').value || null;

            if (!name) {
                showToast('Nama supplier tidak boleh kosong', 'warning');
                return;
            }

            try {
                const res = await fetch(`/api/suppliers/${id}`, {
                    method: 'PUT',
                    headers: apiHeaders,
                    body: JSON.stringify({ name, contact_person, phone, address, default_tax_mode }),
                });
                if (res.ok) {
                    closeSupplierEditModal();
                    await loadSuppliers();
                    renderLookupLists();
                    populateDropdowns();
                    showToast('Supplier produk berhasil diperbarui!', 'success');
                } else {
                    const err = await res.json();
                    showToast(err.message || 'Gagal memperbarui supplier.', 'error');
                }
            } catch(ex) {
                showToast('Error: ' + ex.message, 'error');
            }
        }

        async function openRackEditModal(id) {
            const rack = rackLocations.find(r => r.id === id);
            if (!rack) return;
            document.getElementById('edit-rack-id').value = rack.id;
            document.getElementById('edit-rack-code').value = rack.code || '';
            document.getElementById('edit-rack-desc').value = rack.description || '';

            const select = document.getElementById('edit-rack-entity');
            try {
                const res = await fetch('/api/warehouse/entities');
                const entities = await res.json();
                // Show only active entities, but also keep the rack's current entity if deactivated
                const activeEntities = entities.filter(e => e.is_active !== false);
                const currentEntityId = rack.entity_id;
                const currentIsDeactivated = entities.find(e => e.id == currentEntityId && e.is_active === false);
                const displayEntities = currentIsDeactivated
                    ? [...activeEntities, currentIsDeactivated]
                    : activeEntities;
                select.innerHTML = '<option value="">-- Tanpa Gudang (Umum) --</option>' +
                    displayEntities.map(e => `<option value="${e.id}">${e.name}</option>`).join('');
                select.value = rack.entity_id || '';
            } catch(e) {
                select.innerHTML = '<option value="">-- Tanpa Gudang (Umum) --</option>';
            }

            const imgWrap = document.getElementById('edit-rack-img-preview-wrap');
            const imgPreview = document.getElementById('edit-rack-img-preview');
            const imgUrl = rack.image_url || (rack.image_path && rack.image_path.startsWith('http') ? rack.image_path : '');
            if (imgUrl) {
                imgPreview.src = imgUrl;
                imgWrap.classList.remove('hidden');
            } else {
                imgPreview.src = '';
                imgWrap.classList.add('hidden');
            }

            document.getElementById('edit-rack-image').value = '';
            const linkEl = document.getElementById('edit-rack-link');
            linkEl.value = /^https?:\/\//i.test(rack.image_path || '') ? rack.image_path : '';
            linkEl.dataset.initial = linkEl.value;
            document.getElementById('rack-edit-modal').classList.remove('hidden');
        }

        function closeRackEditModal() {
            document.getElementById('rack-edit-modal').classList.add('hidden');
        }

        async function saveRackEdit(e) {
            e.preventDefault();
            const id = document.getElementById('edit-rack-id').value;
            const code = document.getElementById('edit-rack-code').value.trim();
            const entityId = document.getElementById('edit-rack-entity').value;
            const desc = document.getElementById('edit-rack-desc').value.trim();
            const fileInput = document.getElementById('edit-rack-image');

            if (!code) {
                showToast('Kode rak tidak boleh kosong', 'warning');
                return;
            }

            const formData = new FormData();
            formData.append('_method', 'PUT');
            formData.append('code', code);
            formData.append('description', desc);
            if (entityId) formData.append('entity_id', entityId);
            if (fileInput && fileInput.files[0]) {
                formData.append('image', window.FormUX ? await FormUX.shrinkImage(fileInput.files[0]) : fileInput.files[0]);
            } else {
                // K137: link hanya dikirim bila berubah, agar foto unggahan lama tak terhapus
                const linkEl = document.getElementById('edit-rack-link');
                const link = linkEl.value.trim();
                if (link !== (linkEl.dataset.initial || '')) formData.append('image_path', link);
            }

            try {
                const res = await fetch(`/api/rack-locations/${id}`, {
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' },
                    body: formData,
                });
                if (res.ok) {
                    closeRackEditModal();
                    await loadRackLocations();
                    renderLookupLists();
                    populateDropdowns();
                    showToast('Lokasi rak berhasil diperbarui!', 'success');
                } else {
                    const err = await res.json();
                    showToast(err.message || 'Gagal memperbarui rak.', 'error');
                }
            } catch(ex) {
                showToast('Error: ' + ex.message, 'error');
            }
        }

        // ========== Category Add Modal ==========
        function openCategoryAddModal() {
            document.getElementById('add-category-name').value = '';
            document.getElementById('add-category-desc').value = '';
            document.getElementById('category-add-modal').classList.remove('hidden');
        }

        function closeCategoryAddModal() {
            document.getElementById('category-add-modal').classList.add('hidden');
        }

        async function saveCategoryAdd(e) {
            e.preventDefault();
            const name = document.getElementById('add-category-name').value.trim();
            const description = document.getElementById('add-category-desc').value.trim();

            if (!name) {
                showToast('Nama kategori tidak boleh kosong', 'warning');
                return;
            }

            try {
                const res = await fetch('/api/categories', {
                    method: 'POST',
                    headers: apiHeaders,
                    body: JSON.stringify({ name, description }),
                });
                if (res.ok) {
                    closeCategoryAddModal();
                    await loadCategories();
                    renderLookupLists();
                    populateDropdowns();
                    showToast(`Kategori "${name}" berhasil ditambahkan!`, 'success');
                } else {
                    const err = await res.json();
                    showToast(err.message || 'Gagal menambahkan kategori.', 'error');
                }
            } catch(ex) {
                showToast('Error: ' + ex.message, 'error');
            }
        }

        // ========== Rack Add Modal ==========
        async function openRackAddModal() {
            document.getElementById('add-rack-code').value = '';
            document.getElementById('add-rack-desc').value = '';
            document.getElementById('add-rack-image').value = '';
            document.getElementById('add-rack-link').value = '';

            const select = document.getElementById('add-rack-entity');
            try {
                const res = await fetch('/api/warehouse/entities');
                const entities = await res.json();
                select.innerHTML = '<option value="">-- Tanpa Gudang (Umum) --</option>' +
                    entities.filter(e => e.is_active !== false).map(e => `<option value="${e.id}">${e.name}</option>`).join('');
            } catch(e) {
                select.innerHTML = '<option value="">-- Tanpa Gudang (Umum) --</option>';
            }

            document.getElementById('rack-add-modal').classList.remove('hidden');
        }

        function closeRackAddModal() {
            document.getElementById('rack-add-modal').classList.add('hidden');
        }

        async function saveRackAdd(e) {
            e.preventDefault();
            const code = document.getElementById('add-rack-code').value.trim();
            const entityId = document.getElementById('add-rack-entity').value;
            const desc = document.getElementById('add-rack-desc').value.trim();
            const fileInput = document.getElementById('add-rack-image');

            if (!code) {
                showToast('Kode rak tidak boleh kosong', 'warning');
                return;
            }

            const formData = new FormData();
            formData.append('code', code);
            formData.append('description', desc);
            if (entityId) formData.append('entity_id', entityId);
            if (fileInput && fileInput.files[0]) {
                formData.append('image', window.FormUX ? await FormUX.shrinkImage(fileInput.files[0]) : fileInput.files[0]);
            } else if (document.getElementById('add-rack-link').value.trim()) {
                formData.append('image_path', document.getElementById('add-rack-link').value.trim());
            }

            try {
                const res = await fetch('/api/rack-locations', {
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' },
                    body: formData,
                });
                if (res.ok) {
                    closeRackAddModal();
                    await loadRackLocations();
                    renderLookupLists();
                    populateDropdowns();
                    showToast(`Lokasi Rak "${code}" berhasil ditambahkan!`, 'success');
                } else {
                    const err = await res.json();
                    showToast(err.message || 'Gagal menambahkan rak.', 'error');
                }
            } catch(ex) {
                showToast('Error: ' + ex.message, 'error');
            }
        }

        // ========== Supplier Add Modal ==========
        function openSupplierAddModal() {
            document.getElementById('add-supplier-name').value = '';
            document.getElementById('add-supplier-contact').value = '';
            document.getElementById('add-supplier-phone').value = '';
            document.getElementById('add-supplier-address').value = '';
            document.getElementById('add-ppn-bawaan').value = '';
            document.getElementById('supplier-add-modal').classList.remove('hidden');
        }

        function closeSupplierAddModal() {
            document.getElementById('supplier-add-modal').classList.add('hidden');
        }

        async function saveSupplierAdd(e) {
            e.preventDefault();
            const name = document.getElementById('add-supplier-name').value.trim();
            const contact_person = document.getElementById('add-supplier-contact').value.trim();
            const phone = document.getElementById('add-supplier-phone').value.trim();
            const address = document.getElementById('add-supplier-address').value.trim();
            const default_tax_mode = document.getElementById('add-ppn-bawaan').value || null;

            if (!name) {
                showToast('Nama supplier tidak boleh kosong', 'warning');
                return;
            }

            try {
                const res = await fetch('/api/suppliers', {
                    method: 'POST',
                    headers: apiHeaders,
                    body: JSON.stringify({ name, contact_person, phone, address, default_tax_mode }),
                });
                if (res.ok) {
                    closeSupplierAddModal();
                    await loadSuppliers();
                    renderLookupLists();
                    populateDropdowns();
                    showToast(`Supplier "${name}" berhasil ditambahkan!`, 'success');
                } else {
                    const err = await res.json();
                    showToast(err.message || 'Gagal menambahkan supplier.', 'error');
                }
            } catch(ex) {
                showToast('Error: ' + ex.message, 'error');
            }
        }

        // K55/K178: "Hapus semua" per daftar; hanya menghapus baris yang tidak memiliki produk sama sekali (termasuk produk stok 0).
        async function deleteAllLookup(type, label) {
            const n = ({ categories: categories, brands: brands, units: units })[type].length;
            if (!n) { showToast('Daftar ' + label + ' sudah kosong.', 'error'); return; }
            const ok = await SwalConfirm('Hapus semua ' + label + '?', n + ' data ' + label + ' akan diperiksa. Hanya yang tidak memiliki produk (produk stok 0 tetap dipertahankan) yang akan dihapus.', 'warning', 'Hapus semua', true);
            if (!ok) return;
            const res = await fetch('/api/lookups/' + type, { method: 'DELETE', headers: apiHeaders });
            const json = await res.json().catch(() => ({}));
            if (!res.ok) { showToast(json.message || 'Gagal menghapus data.', 'error'); return; }
            await Promise.all([loadCategories(), loadBrands(), loadUnits()]);
            renderLookupLists();
            populateDropdowns();
            showToast(json.message);
        }

        async function deleteLookup(listId, id) {
            const typeMap = {
                'list-kategori': '/api/categories/',
                'list-rak': '/api/rack-locations/',
                'list-supplier': '/api/suppliers/',
                'list-brand': '/api/brands/',
                'list-unit': '/api/units/',
                'list-motorcycle-type': '/api/motorcycle-types/',
            };
            const url = typeMap[listId];
            if (!url) return;

            const confirmed = await SwalConfirm('Hapus Data?', 'Data ini akan dihapus.', 'warning', 'Hapus', true);
            if (!confirmed) return;

            const res = await fetch(url + id, {
                method: 'DELETE',
                headers: apiHeaders,
            });

            if (res.ok) {
                await loadCategories();
                await loadRackLocations();
                await loadSuppliers();
                await loadBrands();
                await loadUnits();
                await loadMotorcycleTypes();
                renderLookupLists();
                populateDropdowns();
                showToast('Data berhasil dihapus.');
            } else {
                const err = await res.json().catch(() => ({}));
                showToast(err.message || 'Gagal menghapus data. Mungkin data sedang digunakan.', 'error');
            }
        }

        // ========== TAB 2: Product CRUD ==========
        const PLACEHOLDER_IMAGE = '{{ asset('images/placeholder-item.svg') }}';

        // Helper — escapeHtml (mirrors inline-table-tools.js escapeHtml, kept local
        // so renderProductTable doesn't depend on the global for safety).
        function escapeHtml(s) {
            const div = document.createElement('div');
            div.textContent = (s == null ? '' : s).toString();
            return div.innerHTML;
        }

        // Helper — extract the primary variant info from p.details[].
        // Main variant = is_default === true, else the first detail, else fallback
        // to the legacy flat p.barcodes array + p.name for barcode/title.
        // details[].barcodes is an ARRAY of { barcode } objects -> we flatten to
        // the first barcode string and expose a count indicator for extras.
        function getPrimaryVariant(p) {
            const details = p.details && p.details.length ? p.details : null;
            if (details) {
                const main = details.find(d => d.is_default) || details[0];
                let barcodes = [];
                if (main?.barcodes && Array.isArray(main.barcodes)) {
                    barcodes = main.barcodes.map(b => b.barcode).filter(Boolean);
                } else if (main?.barcode) {
                    barcodes = [main.barcode];
                }
                let barcode = '';
                let barcodeCount = 0;
                if (barcodes.length > 0) {
                    barcode = barcodes[0];
                    barcodeCount = barcodes.length;
                }
                return { barcode: barcode, title: main?.title || '', barcodeCount: barcodeCount };
            }
            // Fallback: legacy flat p.barcodes array at the product level.
            let barcode = '', barcodeCount = 0;
            if (p.barcodes && p.barcodes.length > 0) {
                barcode = p.barcodes[0].barcode || '';
                barcodeCount = p.barcodes.length;
            }
            return { barcode: barcode, title: '', barcodeCount: barcodeCount };
        }

        // Helper — extra variants (non-default) for the expand child row.
        function getExtraVariants(p) {
            const details = p.details && p.details.length ? p.details : [];
            const main = details.find(d => d.is_default) || details[0];
            if (!main) return [];
            return details.filter(d => d !== main && d.is_default === false);
        }

        // Helper — resolve barcode from a variant detail object (array of {barcode} or single).
        function resolveVariantBarcode(d) {
            if (d?.barcodes && Array.isArray(d.barcodes) && d.barcodes.length) {
                return d.barcodes[0].barcode || '';
            }
            return d?.barcode || '';
        }

        function renderProductTable() {
            const tbody = document.getElementById('product-table-body');
            tbody.innerHTML = '';

            // Register is_sellable options for the inline-select column.
            if (window.TableRowTools) {
                TableRowTools.setOptions('sellableOptions', [
                    { value: 1, label: 'Dijual' },
                    { value: 0, label: 'Tidak Dijual' },
                ]);
                TableRowTools.setOptions('alertOptions', [
                    { value: 1, label: 'Aktif' },
                    { value: 0, label: 'Non-aktif' },
                ]);
            }

            if (!products.length) {
                tbody.innerHTML = '<tr data-tp-ignore><td colspan="22" class="px-4 py-10 text-center text-xs text-slate-400">Tidak ada produk yang cocok dengan filter ini.</td></tr>';
            }
            products.forEach(p => {
                const tr = document.createElement('tr');
                tr.className = 'hover:bg-slate-50/40 transition-colors';
                tr.dataset.productId = p.id;
                tr.dataset.id = p.id;

                // --- Resolve variant info (barcode & title live at variant level) ---
                const pv = getPrimaryVariant(p);
                const barcodeVal = pv.barcode || '';
                let barcodeStr = pv.barcode || '-';
                // First barcode + small count indicator when a variant has >1 barcode
                if (pv.barcodeCount > 1) {
                    barcodeStr = pv.barcode + ' +' + (pv.barcodeCount - 1);
                }
                const titleStr = pv.title || '-';
                const titleVal = pv.title || '';
                const extraVariants = getExtraVariants(p);

                // --- Field resolvers ---
                const brandName = p.brand?.name || '-';
                const brandId = p.brand?.id ?? p.brand_id ?? '';
                const jenisItem = p.category?.name || '-';
                const catId = p.category?.id ?? p.category_id ?? '';
                const stockVal = p.total_stock != null ? p.total_stock : (p.stock != null ? p.stock : 0);
                const stockStr = p.product_type === 'non_inventory' ? '-' : (stockVal > 0 ? String(stockVal) : (stockVal === 0 ? '0' : '-')); // K98a
                const stockColor = stockVal > 10 ? 'text-emerald-600' : (stockVal > 0 ? 'text-amber-600' : 'text-rose-600');
                const productType = p.product_type || 'product';
                const hppMethod = p.hpp_method || 'lifo';
                const minStock = p.min_stock_threshold != null ? p.min_stock_threshold : 0;
                const isFlaggedForAlert = p.is_flagged_for_alert ? 1 : 0;
                const isSellable = p.is_sellable ? true : false;
                const statusSellStr = isSellable ? 'Dijual' : 'Tidak Dijual';
                const statusSellColor = isSellable ? 'text-emerald-700' : 'text-rose-600';
                const aliasStr = (p.aliases && p.aliases.length > 0) ? p.aliases.map(a => a.alias).join(', ') : '-';
                const aliasVal = (p.aliases && p.aliases.length > 0) ? p.aliases.map(a => a.alias).join(', ') : '';
                const keywordsStr = p.keywords || '-';
                const kwVal = p.keywords ?? '';
                const skuVal = p.sku || '';
                // K178: Keterangan menampilkan Spesifikasi saja (tidak menyalin Persamaan saat spesifikasi kosong).
                const ketText = p.specification || '';

                // K74: Harga Modal | HET | Harga Jual (tier 1) | tier aktif lain, masing-masing satu sel.
                // Harga Modal: nilai asli hanya untuk super_admin (API membuang hpp untuk peran lain) -> selain itu "-".
                const rpCell = v => v != null && v !== '' ? formatRp(v) : '-';
                const rpVal = v => v != null && v !== '' ? Math.round(parseFloat(v)) : '';
                const hppText = CAN_SEE_HPP && p.hpp ? formatRp(p.hpp) : '-';
                const tierTd = n => `<td class="px-4 py-3 text-right font-mono text-xs font-semibold text-slate-700" data-field="price_tier_${n}" data-value="${rpVal(p['price_tier_' + n])}">${rpCell(p['price_tier_' + n])}</td>`;
                const tierCells = [2, 3, 4].filter(n => PRICE_TIERS[n].active).map(tierTd).join('');

                const imgHtml = p.image_url
                    ? `<div class="w-8 h-8 rounded-lg overflow-hidden border border-slate-200 shrink-0 bg-slate-50 cursor-pointer shadow-sm hover:opacity-90 transition-all img-preview-btn">
                        <img src="${p.image_url}" alt="${p.name}" class="w-full h-full object-cover">
                       </div>`
                    : `<div class="w-8 h-8 rounded-lg overflow-hidden border border-slate-200 shrink-0 bg-slate-100">
                        <img src="${PLACEHOLDER_IMAGE}" alt="" class="w-full h-full object-cover opacity-70">
                       </div>`;

                tr.innerHTML = `
                    <td class="px-3 py-3"><input type="checkbox" class="product-row-check w-3.5 h-3.5 cursor-pointer" onchange="updateCopySelectedState()"></td>
                    <!-- 1. Kode Item (manual, tampilkan saja) -->
                    <td class="px-4 py-3 font-mono text-xs font-bold text-slate-800" data-field="sku" data-value="${skuVal}">${skuVal || '-'}</td>
<!-- 2. Barcode (varian utama) — E3: +N indicator opens barcode manager, inline edit still works -->
                     <td class="px-4 py-3 font-mono barcode-text barcode-dense" data-field="barcode" data-value="${barcodeVal}">
                         <span class="barcode-value">${barcodeStr}</span>
                         <button type="button" onclick="openBarcodeManager(${p.id})" class="ml-1 text-emerald-600 hover:text-emerald-800 text-[10px] font-bold underline cursor-pointer max-lg:min-h-8 max-lg:px-2">kelola</button>
                     </td>
                    <!-- 3. Nama Item -->
                    <td class="px-4 py-3 min-w-[180px]" data-field="name">
                        <div class="flex items-center gap-2.5">
                            ${imgHtml}
                            <span class="text-slate-800 font-bold text-xs hover:text-emerald-700 transition-colors cell-value">${p.name || '-'}</span>
                        </div>
                    </td>
                     <!-- 4. Judul Item (varian utama) — editable via PUT /api/products, title ditulis ke ProductDetail -->
                     <td class="px-4 py-3 text-xs text-slate-600" data-field="title" data-value="${titleVal}">${titleStr}</td>
                     <!-- 5. Stok (total_stock) — computed accessor, READ-ONLY karena tidak cocok
                      dengan /api/warehouse/stock-adjust (bekerja per-gudang, bukan total lintas gudang) -->
                     <td class="px-4 py-3 text-center font-mono text-xs font-semibold ${stockColor}" data-value="${stockVal}">${stockStr}</td>
                    <!-- 6. Jenis (kategori) -->
                    <td class="px-4 py-3 text-xs text-slate-600" data-field="category_id" data-value="${catId}">${jenisItem}</td>
                    <!-- 7. Merk (brand) -->
                    <td class="px-4 py-3 text-xs text-slate-600" data-field="brand_id" data-value="${brandId}">${brandName}</td>
                    <!-- K74/K178. Harga Modal (eye-toggle untuk gudang/kasir), HET, Harga Jual (tier 1), tier lain -->
                    ${CAN_SEE_HPP ? `<td class="px-4 py-3 text-right font-mono text-xs font-semibold text-slate-600">${(window.HppAccess && window.HppAccess.isProtected()) ? window.HppAccess.renderCell(p.hpp, { locked: Boolean(p.hpp_locked) }) : hppText}</td>
                    <td class="px-4 py-3 text-right font-mono text-xs font-semibold text-slate-600">${window.HppAccess ? window.HppAccess.renderFaktur(p.harga_modal_faktur, { locked: Boolean(p.hpp_locked), productId: p.id }) : '-'}</td>` : ''}
                    <td class="px-4 py-3 text-right font-mono text-xs font-semibold text-slate-700" data-field="het_price" data-value="${rpVal(p.het_price)}">${rpCell(p.het_price)}</td>
                    <td class="px-4 py-3 text-right font-mono text-xs font-semibold text-slate-800" data-field="price_tier_1" data-value="${rpVal(p.price_tier_1)}">${rpCell(p.price_tier_1)}</td>
                    ${tierCells}
                    <!-- 10. Tipe Item -->
                    <td class="px-4 py-3 text-xs text-slate-600" data-field="product_type" data-value="${productType}">${p.is_bundle ? '<span class="rounded bg-emerald-50 px-1.5 py-0.5 text-[10px] font-bold text-emerald-700">Paket</span>' : productType === 'service' ? 'Jasa' : (productType === 'non_inventory' ? '<span class="rounded bg-slate-100 px-1.5 py-0.5 text-[10px] font-bold text-slate-600">Non-inventaris</span>' : 'Barang')}</td>
                    <!-- 11. Sistem HPP -->
                    <td class="px-4 py-3 text-xs text-slate-600 text-center font-mono font-semibold text-slate-600" data-field="hpp_method" data-readonly>${String(hppMethod).toUpperCase()}</td>
                    <!-- 12. Stok Minimum -->
                    <td class="px-4 py-3 text-center font-mono text-xs" data-field="min_stock_threshold" data-value="${minStock}">${minStock}</td>
                    <!-- 13. Pantau Stok Minimum (is_flagged_for_alert) -->
                    <td class="px-4 py-3 text-center font-mono text-xs font-semibold text-emerald-700" data-field="is_flagged_for_alert" data-value="${isFlaggedForAlert ? 1 : 0}">${isFlaggedForAlert ? 'Aktif' : 'Non-aktif'}</td>
                    <!-- 14. Status Jual (is_sellable) -->
                    <td class="px-4 py-3 text-center font-mono text-xs font-semibold ${statusSellColor}" data-field="is_sellable" data-value="${isSellable ? 1 : 0}">${statusSellStr}</td>
                    <!-- 15. Persamaan (aliases[].alias) -->
                    <td class="px-4 py-3 text-xs text-slate-500">${aliasStr}</td>
                    <!-- 16. Kata Kunci -->
                    <td class="px-4 py-3 text-xs text-slate-500" data-field="keywords" data-value="${kwVal}">${keywordsStr}</td>
                    <!-- K65. Keterangan (specification), dipotong -->
                    <td class="px-4 py-3 text-xs text-slate-500 max-w-[16rem] break-all" title="${escapeHtmlProduct(ketText)}">${escapeHtmlProduct(ketText || '-')}</td>
                    <!-- 17. Aksi -->
                    <td class="px-4 py-3 text-center text-xs">
                        <div class="flex flex-col gap-1 items-center product-row-actions">
                            <button onclick="editProduct(${p.id})" class="text-emerald-600 hover:text-emerald-800 font-bold hover:underline cursor-pointer max-lg:min-h-8 max-lg:px-3">Ubah</button>
                            <button onclick="duplicateProduct(${p.id})" class="text-sky-600 hover:text-sky-800 font-bold hover:underline cursor-pointer max-lg:min-h-8 max-lg:px-3">Duplikasi</button>
                            <button onclick="openLogModal(${p.id})" class="text-amber-600 hover:text-amber-800 font-medium hover:underline cursor-pointer max-lg:min-h-8 max-lg:px-3">Log</button>
                            <button onclick="deleteProduct(${p.id})" class="text-rose-600 hover:text-rose-800 font-medium hover:underline cursor-pointer max-lg:min-h-8 max-lg:px-3">Hapus</button>
                        </div>
                    </td>
                `;

                if (p.image_url) {
                    const imgBtn = tr.querySelector('.img-preview-btn');
                    if (imgBtn) {
                        imgBtn.onclick = function(e) {
                            e.stopPropagation();
                            openImagePreviewModal(p.image_url, p.name);
                        };
                    }
                }

                // Judul Item is inline-editable (data-field="title") — handled by the
                // global data-field mechanism like every other editable column.
                // No manual wiring, no click-to-copy: a click must not clobber the
                // clipboard (bug fixed for sku/barcode; not repeated for title).

                // Click-to-edit cells (TH with data-field: sku, barcode, name, title,
                // category_id, ...) are handled globally by inline-table-tools.js.
                // Stok column is data-readonly — see the <th> comment: total_stock is a
                // cross-warehouse computed accessor whose value cannot be safely adjusted
                // through the per-warehouse /api/warehouse/stock-adjust endpoint.

                // Expand/collapse extra variants — a compact child <tr> below the
                // product row (NOT a full duplicate of the product row).
                if (extraVariants.length > 0) {
                    const skuTd = tr.querySelector('td[data-field="sku"]');
                    if (skuTd) {
                        const expandBtn = document.createElement('button');
                        expandBtn.type = 'button';
                        expandBtn.className = 'ml-1 text-slate-400 hover:text-slate-600 text-xs font-bold cursor-pointer leading-none';
                        expandBtn.innerHTML = '[\u25B6]'; // ▶
                        expandBtn.title = 'Lihat varian lain';
                        let expanded = false;
                        expandBtn.onclick = function(e) {
                            e.stopPropagation();
                            expanded = !expanded;
                            expandBtn.innerHTML = expanded ? '[\u25BC]' : '[\u25B6]'; // ▼ / ▶
                            const childRow = tr.parentNode.querySelector('tr.variant-child-row[data-parent-id="' + p.id + '"]');
                            if (expanded && !childRow) {
                                const newChild = document.createElement('tr');
                                newChild.className = 'variant-child-row bg-slate-25';
                                newChild.dataset.parentId = p.id;
                                newChild.setAttribute('data-tp-follow', ''); // pages together with its product row
                                newChild.innerHTML = '<td colspan="' + tr.children.length + '" class="px-4 py-2 border-t border-slate-100 text-xs text-slate-500 bg-slate-50/50">' +
                                    extraVariants.map(function (d) {
                                        const dBarcode = resolveVariantBarcode(d);
                                        return '<div class="flex gap-4 py-0.5 font-mono">' +
                                            '<span class="barcode-text barcode-dense">' + escapeHtml(dBarcode || '-') + '</span>' +
                                            '<span>' + escapeHtml(d.title || '-') + '</span>' +
                                            '</div>';
                                    }).join('') +
                                    '</td>';
                                tr.parentNode.insertBefore(newChild, tr.nextSibling);
                            } else if (!expanded && childRow) {
                                childRow.remove();
                            }
                        };
                        skuTd.appendChild(expandBtn);
                    }
                }

                tbody.appendChild(tr);
            });

            updateCopySelectedState();
            // K34: mode kartu ikut tersaring/terpaging (sebelumnya hanya dirender saat ganti mode)
            if (localStorage.getItem('masterData.produkViewMode') === 'grid') renderProductGrid();
        }

        // ---- Item 1: multi-row select + copy as TSV ----
        function toggleSelectAllProductRows(checkbox) {
            document.querySelectorAll('#product-table-body .product-row-check').forEach(function (c) {
                c.checked = checkbox.checked;
            });
            updateCopySelectedState();
        }

        function updateCopySelectedState() {
            const checks = document.querySelectorAll('#product-table-body .product-row-check:checked');
            const btn = document.getElementById('btn-copy-selected');
            const label = document.getElementById('copy-selected-label');
            if (!btn) return;
            btn.disabled = checks.length === 0;
            btn.className = 'px-3 py-2 rounded-xl text-xs font-bold border flex items-center gap-1.5 transition-all ' +
                (checks.length === 0
                    ? 'border-slate-200 text-slate-400 cursor-not-allowed'
                    : 'border-emerald-300 text-emerald-700 hover:bg-emerald-50 cursor-pointer');
            label.textContent = checks.length > 0 ? `Salin ${checks.length} Baris Terpilih (TSV)` : 'Salin Baris Terpilih';
        }

        function copySelectedProductRows() {
            const rows = Array.from(document.querySelectorAll('#product-table-body .product-row-check:checked'))
                .map(function (c) { return c.closest('tr'); });
            if (!rows.length) return;

            const headers = ['Kode Item', 'Barcode', 'Nama Item', 'Judul Item', 'Stok', 'Jenis', 'Merk', 'Harga Modal', 'HET', 'Harga Jual'].concat([2, 3, 4].filter(n => PRICE_TIERS[n].active).map(n => PRICE_TIERS[n].label), ['Tipe Item', 'Sistem HPP', 'Stok Min', 'Pantau Stok', 'Status Jual', 'Persamaan', 'Kata Kunci']);

            const data = rows.map(function (tr) {
                const productId = Number(tr.dataset.productId);
                const p = products.find(function (x) { return x.id === productId; });
                if (!p) return [];
                const pv = getPrimaryVariant(p);
                const stockVal = p.total_stock != null ? p.total_stock : (p.stock != null ? p.stock : 0);
                return [
                    p.sku || '',
                    pv.barcode || '',
                    p.name || '',
                    pv.title || '',
                    stockVal,
                    p.category?.name || '',
                    p.brand?.name || '',
                    CAN_SEE_HPP && p.hpp ? Math.round(parseFloat(p.hpp)) : '',
                    p.het_price != null ? Math.round(parseFloat(p.het_price)) : '',
                    Math.round(parseFloat(p.price_tier_1) || 0),
                    ...[2, 3, 4].filter(n => PRICE_TIERS[n].active).map(n => Math.round(parseFloat(p['price_tier_' + n]) || 0)),
                    p.product_type || '',
                    String(p.hpp_method || 'lifo').toUpperCase(),
                    p.min_stock_threshold || 0,
                    p.is_flagged_for_alert ? 1 : 0,
                    p.is_sellable ? 'Dijual' : 'Tidak Dijual',
                    (p.aliases || []).map(function (a) { return a.alias; }).join(', '),
                    p.keywords || '',
                ];
            });

            TableRowTools.copyRowsTSV(headers, data).then(function () {
                showToast(`${rows.length} baris disalin (format TSV, siap tempel ke Excel/Sheets).`, 'success');
            });
        }

        // ---- Click-to-edit (spreadsheet-style), wired via
// the global data-editable mechanism for: sku, barcode, name, title,
// category_id, brand_id, price_tier_1, price_tier_3, product_type,
// min_stock_threshold, is_sellable, aliases, keywords.
        // sku & barcode are click-to-edit (not click-to-copy) — a click must NOT touch the
        // clipboard or it breaks the Excel-paste flow; users copy editable cells via
        // range-select + Ctrl+C. Judul Item (data-field="title") is editable too — no
        // makeCellCopyable, so click does not clobber the clipboard (fixed for sku/barcode).
        // Stok is data-readonly (see <th> comment) because total_stock is a computed
        // cross-warehouse accessor; per-warehouse /api/warehouse/stock-adjust would
        // produce wrong values. Correct stock adjustment is in warehouse/stock-report.
        // Full re-render on save: the Nama Item cell's image thumbnail would be
        // wiped out by the default text-only redraw, so we re-render the whole table. ----

        document.getElementById('product-table-body').closest('table').addEventListener('trt:saved', (e) => {
            const { record, recordId } = e.detail;
            const idx = products.findIndex(function (x) { return x.id == recordId; });
            if (idx >= 0 && record) products[idx] = Object.assign({}, products[idx], record);
            renderProductTable();
        });

        // ---- Item 5: table / image grid view toggle (preference remembered per user) ----
        function setProductViewMode(mode) {
            mode = mode === 'grid' ? 'grid' : 'table';
            localStorage.setItem('masterData.produkViewMode', mode);

            const tableView = document.getElementById('product-view-table');
            const gridView = document.getElementById('product-view-grid');
            const btnTable = document.getElementById('btn-view-table');
            const btnGrid = document.getElementById('btn-view-grid');
            if (!tableView || !gridView) return;

            tableView.classList.toggle('hidden', mode !== 'table');
            gridView.classList.toggle('hidden', mode !== 'grid');
            btnTable.className = 'px-3.5 py-2 flex items-center gap-1.5 cursor-pointer transition-all ' +
                (mode === 'table' ? 'bg-emerald-600 text-white' : 'bg-white text-slate-500 hover:bg-slate-50');
            btnGrid.className = 'px-3.5 py-2 flex items-center gap-1.5 cursor-pointer transition-all border-l border-slate-200 ' +
                (mode === 'grid' ? 'bg-emerald-600 text-white' : 'bg-white text-slate-500 hover:bg-slate-50');

            if (mode === 'grid') renderProductGrid();
        }

        function goEditProductInTable(id) {
            // Click-to-edit only exists on the table view -- switch to it first if
            // triggered from the image-grid view, then click the name cell to start
            // editing right away.
            if (localStorage.getItem('masterData.produkViewMode') === 'grid') {
                setProductViewMode('table');
            }
            const tr = document.querySelector(`#product-table-body tr[data-product-id="${id}"]`);
            if (!tr) return;
            tr.scrollIntoView({ behavior: 'smooth', block: 'center' });
            const nameEl = tr.querySelector('td[data-field="name"] .cell-value');
            if (nameEl) nameEl.click();
        }

        function renderProductGrid() {
            const grid = document.getElementById('product-view-grid');
            if (!grid) return;
            grid.innerHTML = '';
            if (!products.length) {
                grid.innerHTML = '<div class="col-span-full bg-white border border-slate-100 rounded-2xl p-10 text-center text-xs text-slate-400">Tidak ada produk yang cocok dengan filter ini.</div>';
                return;
            }

            products.forEach(function (p) {
                const imgSrc = p.image_url || PLACEHOLDER_IMAGE;
                const card = document.createElement('div');
                card.className = 'bg-white border border-slate-100 rounded-2xl shadow-sm overflow-hidden hover:shadow-md transition-all';
                card.className = 'min-w-0 bg-white border border-slate-100 rounded-2xl shadow-sm p-4 hover:shadow-md transition-all';
                const bcs = (p.barcodes || []).map(b => b.barcode || b);
                const totalStock = p.total_stock != null ? p.total_stock : 0;
                card.innerHTML = renderProductSummary({
                    imgHtml: `<img src="${imgSrc}" alt="${escapeHtmlProduct(p.name)}" data-img-preview class="w-16 h-16 object-cover rounded-xl border border-slate-100 bg-slate-100 shrink-0 cursor-pointer ${p.image_url ? '' : 'opacity-70'}">`,
                    name: p.name, sku: p.sku, category: p.category && p.category.name, brand: p.brand && p.brand.name, brandImage: p.brand && p.brand.image_url,
                    barcode: bcs[0], barcodeExtra: bcs.length - 1, het: p.het_price, modal: CAN_SEE_HPP && p.hpp ? parseFloat(p.hpp) : null, modalLocked: Boolean(p.hpp_locked), price: p.price_tier_1,
                    showModalFaktur: true, modalFaktur: p.harga_modal_faktur, productId: p.id, // K208
                    isService: p.product_type === 'service',
                    isNonInventory: p.product_type === 'non_inventory', // K98a
                    specification: p.specification,
                    aliases: (p.aliases || []).map(a => a.alias),
                    showSpecMeta: true,
                    stockLine: `<span class="font-bold text-slate-800">Stok: ${totalStock}</span>`,
                    chips: (p.stock_by_warehouse || []).map(w => ({ name: w.name, qty: w.qty, rack: w.rack_code, active: false })),
                }) + `
                    <div class="flex gap-2 mt-3 pt-3 border-t border-slate-50">
                        <button onclick="goEditProductInTable(${p.id})" class="text-[10px] font-bold text-sky-600 hover:underline cursor-pointer" title="Buka tabel dan mulai edit nama di tempat">Edit di Tabel</button>
                        <button onclick="editProduct(${p.id})" class="text-[10px] font-bold text-emerald-600 hover:underline cursor-pointer">Ubah</button>
                        <button onclick="duplicateProduct(${p.id})" class="text-[10px] font-bold text-indigo-600 hover:underline cursor-pointer">Duplikasi</button>
                    </div>`;
                card.querySelector('[data-img-preview]').addEventListener('click', function () {
                    openImagePreviewModal(imgSrc, p.name);
                });
                grid.appendChild(card);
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

        let unitConversionCounter = 0;

        function unitOptionsHtml(selectedId) {
            return '<option value="">Pilih satuan...</option>' + units.map(u =>
                `<option value="${u.id}" ${String(u.id) === String(selectedId) ? 'selected' : ''}>${u.name}</option>`
            ).join('');
        }

        // K100b: faktor dari server berupa decimal(15,6) "3.000000"; Number() membuang nol di belakang (3, atau 2.5 bila memang pecahan).
        function addUnitConversionRow(fromUnitId, toUnitId, factor) {
            const container = document.getElementById('unit-conversion-rows');
            const rowId = 'ucrow-' + (unitConversionCounter++);
            const row = document.createElement('div');
            row.id = rowId;
            row.className = 'flex items-center gap-2 unit-conversion-row';
            row.innerHTML = `
                <select class="uc-from flex-1 px-3 py-2 bg-white border border-slate-200 rounded-lg text-sm focus:outline-none focus:border-emerald-600">${unitOptionsHtml(fromUnitId)}</select>
                <span class="text-slate-400 text-xs font-bold">=</span>
                <input type="number" step="any" min="0.000001" placeholder="Faktor" class="uc-factor w-24 px-3 py-2 bg-white border border-slate-200 rounded-lg text-sm focus:outline-none focus:border-emerald-600" value="${factor === undefined || factor === null || factor === '' ? '' : Number(factor)}">
                <select class="uc-to flex-1 px-3 py-2 bg-white border border-slate-200 rounded-lg text-sm focus:outline-none focus:border-emerald-600">${unitOptionsHtml(toUnitId)}</select>
                <button type="button" onclick="document.getElementById('${rowId}').remove()" class="text-rose-600 hover:text-rose-800 text-xs font-bold px-2 cursor-pointer">Hapus</button>`;
            container.appendChild(row);
        }

        function resetUnitConversionRows() {
            document.getElementById('unit-conversion-rows').innerHTML = '';
        }

        function collectUnitConversionRows() {
            return Array.from(document.querySelectorAll('#unit-conversion-rows .unit-conversion-row')).map(row => ({
                from_unit_id: row.querySelector('.uc-from').value,
                to_unit_id: row.querySelector('.uc-to').value,
                conversion_factor: row.querySelector('.uc-factor').value,
            })).filter(r => r.from_unit_id && r.to_unit_id && r.conversion_factor);
        }

        function validateUnitConversionRows(rows) {
            for (const r of rows) {
                if (r.from_unit_id === r.to_unit_id) {
                    return 'Satuan asal dan tujuan konversi tidak boleh sama.';
                }
                if (parseFloat(r.conversion_factor) <= 0) {
                    return 'Faktor konversi harus lebih dari 0.';
                }
            }
            // K137: aturan yang menyentuh satuan dasar tapi menjadikannya satuan TERBESAR (mis. dasar PAK, 1 PAK = 2 PCS) tidak pernah tampil di kasir/stok.
            const baseId = document.getElementById('prod-unit').value;
            for (const r of rows) {
                const f = parseFloat(r.conversion_factor);
                const small = r.from_unit_id === baseId ? f > 1 : (r.to_unit_id === baseId ? f < 1 : false);
                if (small) {
                    const nm = id => (units.find(u => String(u.id) === String(id)) || {}).name || '?';
                    const other = r.from_unit_id === baseId ? r.to_unit_id : r.from_unit_id;
                    return `Satuan dasar produk adalah ${nm(baseId)}, tetapi ${nm(other)} lebih kecil dari satuan dasar sehingga tidak akan tampil di kasir. Pilih satuan dasar yang TERKECIL (mis. PCS) lalu isi konversi satuan besar (mis. 1 PAK = 2 PCS).`;
                }
            }
            const seen = new Set();
            for (const r of rows) {
                const key = r.from_unit_id + '-' + r.to_unit_id;
                const revKey = r.to_unit_id + '-' + r.from_unit_id;
                if (seen.has(key)) return 'Ada pasangan satuan konversi yang duplikat.';
                if (seen.has(revKey)) return 'Ada dua aturan konversi yang saling bertentangan (siklus A→B dan B→A).';
                seen.add(key);
            }
            return null;
        }

        let editId = null;
        let originalBarcodes = [];
        // mode duplikasi item — { id, name, snapshot } saat form diisi dari item asal.
        let duplicateSource = null;
        const PRODUCT_FORM_TITLE_DEFAULT = 'Form Produk & Matriks Harga';
        function setProductFormTitle(t) {
            const el = document.getElementById('product-form-title');
            if (el) el.textContent = t || PRODUCT_FORM_TITLE_DEFAULT;
        }

        // duplikasi item (ala iPOS "Duplikasi") — prefill form item baru dari item A.
        // sku dikosongkan (auto-generate); K212: gambar/foto rak/link tidak ikut, barcode pertama ikut tapi wajib diganti.
        // simpan tetap POST /api/products; guard "identik" + barcode asal dicek di saveProduct.
        async function duplicateProduct(id) {
            let p = products.find(prod => prod.id == id);
            if (!p) {
                try {
                    const r = await fetch(`/api/products/${id}`, { headers: { 'Accept': 'application/json' } });
                    if (r.ok) p = await r.json();
                } catch (e) { /* jatuh ke null */ }
            }
            if (!p) return;
            await editProduct(id); // prefill semua field dari item A

            editId = null; // tetap mode create: simpan = POST
            originalBarcodes = [];
            document.getElementById('prod-sku').value = '';
            document.querySelectorAll('#barcode-list .barcode-input').forEach(el => { el.value = ''; });
            paintProductImage(null);
            paintProductRackImage(null);
            document.getElementById('prod-link').value = '';

            duplicateSource = {
                id: p.id,
                name: p.name,
                barcodes: (p.barcodes || []).map(b => String(b.barcode || '').trim().toLowerCase()),
                snapshot: JSON.stringify(collectProductPayload().body),
            };
            setProductFormTitle('Duplikasi Item: ' + (p.name || ''));
            const barcodeEl = document.getElementById('prod-barcode-0');
            barcodeEl.focus({ preventScroll: true });
            barcodeEl.select();
            showToast('Data item "' + (p.name || '') + '" disalin tanpa gambar dan link. Ganti barcode sebelum menyimpan.');
        }

        // K51: jasa tidak punya stok -> sembunyikan rak/stok minimum
        function toggleProdType() {
            const type = document.getElementById('prod-type').value;
            document.querySelectorAll('.prod-stock-only').forEach(el => el.classList.toggle('hidden', type !== 'product'));
            document.getElementById('prod-owner-wrap').classList.toggle('hidden', type !== 'non_inventory');
            if (type === 'non_inventory') loadOwnerOptions();
        }

        // K98a: pilihan pemilik = entitas bertipe owner; kosong = biarkan server memilih (bon terakhir, lalu MSY)
        let ownerOptionsLoaded = false;
        async function loadOwnerOptions() {
            const sel = document.getElementById('prod-owner');
            if (!ownerOptionsLoaded) {
                try {
                    const list = await (await fetch('/api/entities/bookable', { headers: { 'Accept': 'application/json' } })).json();
                    const keep = sel.value;
                    sel.innerHTML = '<option value="">Otomatis (bon masuk terakhir / MSY)</option><option value="split">Bagi rata 3 pemilik (seperti jasa)</option>' + list.filter(e => e.kind === 'owner')
                        .map(e => `<option value="${e.id}">${escapeHtml(e.code)} - ${escapeHtml(e.name)}</option>`).join('');
                    sel.value = keep;
                    ownerOptionsLoaded = true;
                } catch (e) { /* biarkan Otomatis */ }
            }
        }

        // K139/K178: kolom "% diskon HET" untuk Modal (1 - harga/HET) dan "% di atas HET" untuk harga jual (harga/HET - 1).
        const HET_PCT_FIELDS = [
            ['prod-buy-price', 'pct-hpp', 'discount'],
            ['prod-t1', 'pct-t1', 'markup'],
            ['prod-t2', 'pct-t2', 'markup'],
            ['prod-t3', 'pct-t3', 'markup'],
            ['prod-t4', 'pct-t4', 'markup'],
        ];
        function hetPctPrice(pid) { return parseFloat(document.getElementById(pid)?.value) || 0; }
        function hetPctFromPrice(het, pr, mode = 'discount') {
            if (!(het > 0) || !(pr > 0)) return '';
            const raw = mode === 'markup' ? (pr / het - 1) : (1 - pr / het);
            const pct = Math.round(raw * 10000) / 100;
            return String(pct === 0 ? 0 : pct);
        }
        function priceFromHetPct(het, v, mode = 'discount') {
            if (!(het > 0) || !isFinite(v)) return null;
            // K207: tanpa batas atas % (harga 10.000 vs HET 600 = 1566,67%); hanya tolak % yang membuat harga negatif.
            if (mode === 'markup') {
                if (v < -100) return null;
                return Math.round(het * (1 + v / 100));
            }
            if (v > 100) return null;
            return Math.round(het * (1 - v / 100));
        }
        // harga -> % dari HET (dua desimal); dipakai saat form dibuka/diisi agar harga tersimpan TIDAK dihitung ulang.
        function hetPctSync() {
            const het = hetPctPrice('prod-het');
            HET_PCT_FIELDS.forEach(([pid, cid, mode]) => {
                const c = document.getElementById(cid);
                if (!c) return;
                const pr = hetPctPrice(pid);
                c.disabled = !(het > 0);
                c.value = hetPctFromPrice(het, pr, mode);
            });
            document.getElementById('het-pct-hint')?.classList.toggle('hidden', het > 0);
        }
        (function initHetPct() {
            const hetEl = document.getElementById('prod-het');
            if (!hetEl) return;
            HET_PCT_FIELDS.forEach(([pid, cid, mode]) => {
                const price = document.getElementById(pid), c = document.getElementById(cid);
                if (!price || !c) return;
                // ketik harga -> % ikut berubah
                price.addEventListener('input', () => {
                    const het = hetPctPrice('prod-het'), pr = hetPctPrice(pid);
                    c.value = hetPctFromPrice(het, pr, mode);
                });
                // ketik % -> harga dihitung ulang dari HET, dibulatkan ke rupiah
                c.addEventListener('input', () => {
                    const het = hetPctPrice('prod-het'), v = parseFloat(c.value);
                    const nextPrice = priceFromHetPct(het, v, mode);
                    if (nextPrice !== null) price.value = nextPrice;
                });
            });
            // ubah HET -> harga yang % nya terisi dihitung ulang; yang % nya kosong cukup dihitung % nya
            hetEl.addEventListener('input', () => {
                const het = hetPctPrice('prod-het');
                if (!(het > 0)) return hetPctSync(); // HET kosong: % dimatikan dan dikosongkan
                HET_PCT_FIELDS.forEach(([pid, cid, mode]) => {
                    const c = document.getElementById(cid), price = document.getElementById(pid);
                    if (!c || !price) return;
                    const v = parseFloat(c.value);
                    c.disabled = false;
                    const nextPrice = priceFromHetPct(het, v, mode);
                    if (nextPrice !== null) price.value = nextPrice; // % dibiarkan apa adanya
                    else { const pr = hetPctPrice(pid); c.value = hetPctFromPrice(het, pr, mode); }
                });
                document.getElementById('het-pct-hint')?.classList.add('hidden');
            });
            hetPctSync();
        })();

        async function editProduct(id, preloaded = null) {
            let p = preloaded || products.find(prod => prod.id == id);
            if (!p) {
                try {
                    const res = await fetch(`/api/products/${id}`, { headers: apiHeaders });
                    if (res.ok) p = await res.json();
                } catch (e) {
                    console.error('Fetch product for edit fail:', e);
                }
            }
            if (!p) return;
            await refreshRackOptions();

            editId = id;
            originalBarcodes = [];
            duplicateSource = null; // keluar dari mode duplikasi bila pernah aktif
            setProductFormTitle();
            paintProductImage(p.image_url);
            paintProductRackImage(p.rack_image_url);

            document.getElementById('prod-name').value = p.name || '';
            document.getElementById('prod-sku').value = p.sku || '';

            // Load ALL barcodes: first in main field, rest in extra fields
            const barcodeList = document.getElementById('barcode-list');
            barcodeList.innerHTML = '';
            barcodeCounter = 1;

            if (p.barcodes && p.barcodes.length > 0) {
                document.getElementById('prod-barcode-0').value = p.barcodes[0].barcode || '';
                originalBarcodes.push(p.barcodes[0].barcode || '');
                // Load remaining barcodes into extra fields
                for (let i = 1; i < p.barcodes.length; i++) {
                    const extraInput = document.createElement('input');
                    extraInput.type = 'text';
                    extraInput.id = 'prod-barcode-' + barcodeCounter;
                    extraInput.className = 'barcode-input w-full px-3 py-2 mt-1 bg-slate-50 border border-slate-200 rounded-lg text-sm focus:outline-none focus:border-emerald-600';
                    extraInput.placeholder = 'Barcode tambahan';
                    extraInput.value = p.barcodes[i].barcode || '';
                    barcodeList.appendChild(extraInput);
                    originalBarcodes.push(p.barcodes[i].barcode || '');
                    barcodeCounter++;
                }
            } else {
                document.getElementById('prod-barcode-0').value = '';
            }

            document.getElementById('prod-category').value = p.category_id || (p.category ? p.category.id : '');
            document.getElementById('prod-brand').value = p.brand_id || (p.brand ? p.brand.id : '');
            document.querySelectorAll('#prod-racks select[data-rack-wh]').forEach(sel => {
                const pr = (p.racks || []).find(x => String(x.warehouse_id) === sel.dataset.rackWh);
                sel.value = pr && pr.rack_location_id ? String(pr.rack_location_id) : '';
            });
            document.getElementById('prod-unit').value = p.base_unit_id || (p.base_unit ? p.base_unit.id : '');
            refreshProductSelects();
            if (p.aliases && p.aliases.length > 0) {
                document.getElementById('prod-alias').value = p.aliases.map(a => a.alias).join(', ');
            } else {
                document.getElementById('prod-alias').value = '';
            }
            const kwEl = document.getElementById('prod-keywords');
            if (kwEl) kwEl.value = p.keywords || '';
            document.getElementById('prod-min-stock').value = p.min_stock_threshold ?? 0;
            document.getElementById('prod-alert-flag').checked = !!p.is_flagged_for_alert;
            document.getElementById('prod-type').value = ['service', 'non_inventory'].includes(p.product_type) ? p.product_type : 'product';
            toggleProdType();
            await loadOwnerOptions();
            document.getElementById('prod-owner').value = p.owner_split && p.product_type === 'non_inventory' ? 'split' : (p.owner_entity_id || '');

            // HPP & Price Code — angka sensitif, admin melihat langsung; gudang/kasir memakai eye-toggle password admin.
            const hppEl = document.getElementById('prod-buy-price');
            if (hppEl) {
                syncProdBuyPriceInput(p.hpp, !!p.hpp_locked);
            }
            const priceCodeEl = document.getElementById('prod-price-code');
            if (priceCodeEl) {
                priceCodeEl.value = p.price_code || '';
            }

            // Spesifikasi Produk
            const specEl = document.getElementById('prod-specification');
            if (specEl) {
                specEl.value = p.specification || '';
            }

            document.getElementById('prod-t1').value = p.price_tier_1 ? Math.round(parseFloat(p.price_tier_1)) : '';
            document.getElementById('prod-t2').value = p.price_tier_2 ? Math.round(parseFloat(p.price_tier_2)) : '';
            document.getElementById('prod-t3').value = p.price_tier_3 ? Math.round(parseFloat(p.price_tier_3)) : '';
            document.getElementById('prod-t4').value = p.price_tier_4 ? Math.round(parseFloat(p.price_tier_4)) : '';
            document.getElementById('prod-het').value = p.het_price ? Math.round(parseFloat(p.het_price)) : '';
            document.getElementById('prod-link').value = p.link_url || '';
            hetPctSync();

            resetUnitConversionRows();
            (p.unit_conversions || []).forEach(uc => {
                addUnitConversionRow(uc.from_unit_id, uc.to_unit_id, uc.conversion_factor);
            });

            const card = document.getElementById('add-product-card');
            card.classList.remove('hidden');
            card.scrollIntoView({ behavior: 'smooth' });
        }

        // kumpulkan seluruh nilai form produk -> payload (dipakai saveProduct & snapshot duplikasi).
        function collectProductPayload() {
            const isEdit = !!editId;
            const name = document.getElementById('prod-name').value;
            const sku = document.getElementById('prod-sku').value || null;
            const barcode = document.getElementById('prod-barcode-0').value;
            const barcodeInputs = document.querySelectorAll('.barcode-input');
            // E3-03: split main barcode field on ';' (owner decision), trim, drop empties, de-duplicate.
            // Merge with "Barcode tambahan" inputs (also de-duplicated, first = main).
            const mainBarcodes = barcode ? barcode.split(';').map(b => b.trim()).filter(Boolean) : [];
            const extraBarcodes = Array.from(barcodeInputs)
                .filter(el => el.id !== 'prod-barcode-0')
                .map(el => el.value.trim())
                .filter(Boolean);
            // Combine: main first, then extras, deduplicated preserving order
            const barcodesSet = new Set();
            const barcodes = [];
            [...mainBarcodes, ...extraBarcodes].forEach(b => {
                if (b && !barcodesSet.has(b)) {
                    barcodesSet.add(b);
                    barcodes.push(b);
                }
            });
            const categoryId = document.getElementById('prod-category').value;
            const racksPayload = Array.from(document.querySelectorAll('#prod-racks select[data-rack-wh]'))
                .map(sel => ({ warehouse_id: parseInt(sel.dataset.rackWh), rack_location_id: sel.value ? parseInt(sel.value) : null }));
            const brandId = document.getElementById('prod-brand').value || null;
            const unitId = document.getElementById('prod-unit').value;
            const alias = document.getElementById('prod-alias').value;
            const keywords = document.getElementById('prod-keywords')?.value.trim() || '';
            // HPP hanya tersedia untuk super_admin; elemennya mungkin tidak ada di DOM,
            // jadi jangan pernah kirim `hpp` untuk peran non-super (hal itu akan
            // menimpa hpp_encrypted dengan null).
            const hppEl = document.getElementById('prod-buy-price');
            const hpp = hppEl ? hppEl.value : null;
            // specification — selalu disimpan (kolom fillable di model Product)
            const specEl = document.getElementById('prod-specification');
            const specification = specEl ? specEl.value.trim() : '';
            const t1 = document.getElementById('prod-t1').value;
            const t2 = document.getElementById('prod-t2').value;
            const t3 = document.getElementById('prod-t3').value;
            const t4 = document.getElementById('prod-t4').value;
            const minStock = document.getElementById('prod-min-stock').value;
            const isAlertFlagged = document.getElementById('prod-alert-flag').checked;

            const productType = document.getElementById('prod-type').value;
            const isJasa = productType !== 'product'; // jasa & Non-Inventaris: tanpa rak/stok minimum

            const body = {
                name,
                sku: sku || undefined,
                category_id: parseInt(categoryId),
                brand_id: brandId ? parseInt(brandId) : null,
                base_unit_id: parseInt(unitId),
                racks: isJasa ? [] : racksPayload,
                // kolom rak lama (satu per produk) tetap diisi dari rak pertama agar layar lain tidak kosong
                rack_location_id: (racksPayload.find(r => r.rack_location_id) || {}).rack_location_id ?? null,
                product_type: productType,
                owner_entity_id: productType === 'non_inventory' ? (parseInt(document.getElementById('prod-owner').value) || null) : null,
                owner_split: productType === 'non_inventory' && document.getElementById('prod-owner').value === 'split', // K147
                price_tier_1: parseFloat(t1),
                price_tier_2: parseFloat(t2) || 0, // K39: tier nonaktif boleh kosong
                price_tier_3: parseFloat(t3) || 0, // K39: tier nonaktif boleh kosong
                price_tier_4: parseFloat(t4) || 0, // K39: tier nonaktif boleh kosong
                het_price: document.getElementById('prod-het').value === '' ? null : parseFloat(document.getElementById('prod-het').value),
                link_url: document.getElementById('prod-link').value.trim() || null, // K137
                min_stock_threshold: parseInt(minStock) || 0,
                is_flagged_for_alert: (isAlertFlagged && !isJasa) ? '1' : '0',
                specification: specification || null,
                keywords: keywords || null,
                aliases: alias ? alias.split(',').map(a => a.trim()).filter(Boolean) : [],
                unit_conversions: collectUnitConversionRows(),
            };

            // K143: HPP hanya dikirim bila inputnya ada dan tidak terkunci (tanpa hak Ubah Harga Modal inputnya disabled).
            if (hppEl && !hppEl.disabled) {
                body.hpp = parseFloat(hpp) || null;
            }

            // E-15: only send barcodes if user changed them; if unchanged don't send the key
            if (isEdit) {
                if (JSON.stringify(barcodes) !== JSON.stringify(originalBarcodes)) {
                    body.barcodes = barcodes;
                }
            } else {
                body.barcodes = barcodes;
            }

            const imageFile = document.getElementById('prod-image')?.files[0];
            const rackImageFile = document.getElementById('prod-rack-image')?.files[0];
            if (document.getElementById('prod-image-remove')?.checked) body.remove_image = 1;
            if (document.getElementById('prod-rack-image-remove')?.checked) body.remove_rack_image = 1;
            return { isEdit, name, barcodes, body, imageFile, rackImageFile };
        }

        async function saveProduct(e) {
            e.preventDefault();
            const { isEdit, name, barcodes, body, imageFile, rackImageFile } = collectProductPayload();

            const unitConversions = body.unit_conversions;
            const ucError = validateUnitConversionRows(unitConversions);
            if (ucError) {
                SwalError('Kesalahan Konversi Satuan', ucError);
                return;
            }

            // mode duplikasi — tolak simpan bila data masih 100% sama dengan item asal.
            if (duplicateSource && JSON.stringify(body) === duplicateSource.snapshot) {
                SwalError('Data Identik', 'Data masih sama persis dengan item asal (' + duplicateSource.name + '). Ubah minimal satu data (mis. nama, barcode, atau harga) sebelum menyimpan.');
                return;
            }

            // K212: barcode item asal hanya terisi sebagai contoh, tidak boleh disimpan.
            if (duplicateSource && barcodes.some(b => duplicateSource.barcodes.includes(b.toLowerCase()))) {
                SwalError('Barcode Belum Diganti', 'Barcode masih sama dengan item asal (' + duplicateSource.name + '). Ganti dengan barcode baru sebelum menyimpan.');
                return;
            }

            const url = editId ? `/api/products/${editId}` : '/api/products';
            const method = editId ? 'PUT' : 'POST';

            let fetchOpts;
            if (imageFile || rackImageFile) {
                const fd = new FormData();
                for (const [k, v] of Object.entries(body)) {
                    if (v !== undefined && v !== null) {
                        if (Array.isArray(v)) {
                            if (k === 'barcodes' && !v.length) fd.append(k, ''); // K213: semua barcode dihapus
                            v.forEach((item, i) => {
                                if (item && typeof item === 'object') {
                                    Object.entries(item).forEach(([ik, iv]) => { if (iv !== null && iv !== undefined) fd.append(`${k}[${i}][${ik}]`, iv); }); // null jadi teks "null" di FormData (D2)
                                } else {
                                    fd.append(`${k}[${i}]`, item);
                                }
                            });
                        } else {
                            fd.append(k, typeof v === 'boolean' ? (v ? 1 : 0) : v); // K154: boolean jadi teks "true" ditolak server
                        }
                    }
                }
                if (imageFile) fd.append('image', imageFile);
                if (rackImageFile) fd.append('rack_image', rackImageFile);
                fd.append('_method', method);
                // tanpa header ini server menolak dengan 419 (FormData tidak membawa token otomatis)
                const uploadHeaders = { 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' };
                for (const [field, file] of [['image', imageFile], ['rack_image', rackImageFile]]) {
                    if (!file || file.size <= 1.5 * 1024 * 1024) continue;
                    // foto HP besar: kecilkan di klien agar lolos batas 2 MB
                    try {
                        const bmp = await createImageBitmap(file);
                        const sc = Math.min(1, 1600 / Math.max(bmp.width, bmp.height));
                        const cv = document.createElement('canvas');
                        cv.width = Math.round(bmp.width * sc); cv.height = Math.round(bmp.height * sc);
                        const cx = cv.getContext('2d');
                        cx.fillStyle = '#fff'; cx.fillRect(0, 0, cv.width, cv.height); // PNG transparan jangan jadi hitam
                        cx.drawImage(bmp, 0, 0, cv.width, cv.height);
                        const blob = await new Promise(r => cv.toBlob(r, 'image/jpeg', 0.85));
                        if (blob) fd.set(field, blob, file.name.replace(/\.\w+$/, '') + '.jpg');
                    } catch (_) { /* biarkan file asli; server yang menilai */ }
                }
                fetchOpts = { method: 'POST', headers: uploadHeaders, body: fd };
            } else {
                fetchOpts = { method: method, headers: apiHeaders, body: JSON.stringify(body) };
            }

            const res = await fetch(url, fetchOpts);

            if (res.ok) {
                await loadProducts();
                toggleProductForm();
                showToast(isEdit ? 'Produk berhasil diperbarui!' : `Produk "${name}" berhasil terdaftar!`);
                e.target.reset();
                resetUnitConversionRows();
                editId = null;
                originalBarcodes = [];
            } else {
                const err = await res.json().catch(() => ({}));
                if (res.status === 419) showToast('Sesi berakhir, muat ulang halaman (F5) lalu simpan lagi.');
                else if (res.status === 413) showToast('Foto terlalu besar. Maksimal 2 MB.');
                else if (err.errors && (err.errors.image || err.errors.rack_image)) showToast('Foto maksimal 2 MB, format JPG/PNG/WEBP.');
                else showToast(err.message || 'Gagal menyimpan produk.');
            }
        }

        async function deleteProduct(id) {
            const confirmed = await SwalConfirm('Hapus Produk?', 'Produk ini akan dihapus.', 'warning', 'Hapus', true);
            if (!confirmed) return;
            const res = await fetch(`/api/products/${id}`, {
                method: 'DELETE',
                headers: apiHeaders,
            });
            if (res.ok) {
                await loadProducts();
                showToast('Produk berhasil dihapus.', 'success');
            }
        }

        // ========== TAB 3: Bundling ==========
                async function loadBundles() {
            // Populate category dropdown from loaded categories
            const bundleCatSelect = document.getElementById('bundle-category');
            if (bundleCatSelect && bundleCatSelect.options.length <= 1) {
                bundleCatSelect.innerHTML = '<option value="">Pilih Kategori...</option>' +
                    categories.map(c => `<option value="${c.id}">${c.name}</option>`).join('');
                refreshBundleCategory();
            }

            renderBundleGrid([]);

            // Load existing bundles list
            const res = await fetch('/api/bundles', { headers: apiHeaders });
            bundles = await res.json();
            renderBundleList(bundles);
            attachSavedListeners();
        }

        // K31b: komponen dicari lewat server (katalog tidak dimuat); pilihan disimpan di bundleSel
        // sehingga tetap ada saat pencarian berganti.
        const bundleSel = new Map();
        let bundleSearchTimer = null, bundleSearchSeq = 0;

        // Barcode utama = yang pertama; '' bila belum punya (ditampilkan '-').
        function bundleBarcode(p) { const b = (p.barcodes || [])[0]; return b ? (b.barcode || b) : ''; }

        function renderBundleGrid(results) {
            const grid = document.getElementById('bundle-component-grid');
            const rows = Array.from(bundleSel.values());
            (results || []).forEach(p => {
                if (bundleSel.has(p.id)) return;
                if ((p.product_type && p.product_type !== 'product') || p.is_bundle) return; // K102a: paket tidak boleh jadi komponen paket
                rows.push({ id: p.id, name: p.name, price: parseFloat(p.price_tier_1) || 0, qty: 1, checked: false, barcode: bundleBarcode(p), brand: p.brand?.name || '' });
            });
            if (!rows.length) {
                grid.innerHTML = '<p class="text-xs text-slate-400 col-span-2">Ketik nama atau kode produk untuk memilih komponen.</p>';
                return;
            }
            grid.innerHTML = rows.map(p => `
                <div class="flex items-center gap-2">
                    <input type="checkbox" id="comp-${p.id}" value="${p.name}"
                        data-product-id="${p.id}" data-price="${p.price}" data-barcode="${escapeHtmlProduct(p.barcode)}" data-brand="${escapeHtmlProduct(p.brand)}" ${bundleSel.has(p.id) ? 'checked' : ''}
                        class="shrink-0 rounded border-slate-300 text-emerald-600 focus:ring-emerald-500 w-4 h-4"
                        onchange="toggleBundleComp(${p.id})">
                    <label for="comp-${p.id}" class="flex-1 min-w-0 break-words text-xs font-semibold text-slate-600">
                        ${p.name} (${formatRp(p.price)})
                        <span class="block text-[10px] font-medium text-slate-500"><span class="barcode-text barcode-dense">Barcode: ${escapeHtmlProduct(p.barcode || '-')}</span> &middot; Merk: ${escapeHtmlProduct(p.brand || '-')}</span>
                    </label>
                    <input type="number" id="comp-qty-${p.id}" data-qty-for="${p.id}" value="${p.qty}" min="0.01" step="any"
                        title="Jumlah komponen per paket" aria-label="Jumlah ${p.name}"
                        class="bundle-comp-qty shrink-0 w-16 px-2 py-1 bg-white border border-slate-200 rounded-lg text-xs font-bold text-right focus:outline-none focus:border-emerald-600"
                        oninput="toggleBundleComp(${p.id}, true)">
                </div>
            `).join('');
        }

        function toggleBundleComp(id, fromQty) {
            const cb = document.getElementById('comp-' + id);
            const qtyEl = document.getElementById('comp-qty-' + id);
            if (!cb) return;
            if (cb.checked) {
                bundleSel.set(id, { id, name: cb.value, price: parseFloat(cb.dataset.price) || 0, qty: qtyEl ? qtyEl.value : 1, barcode: cb.dataset.barcode || '', brand: cb.dataset.brand || '' });
            } else if (!fromQty) {
                bundleSel.delete(id);
            }
            calculateBundleTotal();
        }

        function onBundleCompSearch() {
            clearTimeout(bundleSearchTimer);
            const q = document.getElementById('bundle-comp-search').value.trim();
            if (q.length < 2) { renderBundleGrid([]); return; }
            const my = ++bundleSearchSeq;
            bundleSearchTimer = setTimeout(async () => {
                const list = await fetchProductSuggestions(q);
                if (my !== bundleSearchSeq) return;
                renderBundleGrid(Array.isArray(list) ? list : (list.data || []));
            }, 300);
        }

        // G5b: quantity per component (decimal allowed, must be > 0).
        function bundleComponentQty(productId) {
            const el = document.getElementById('comp-qty-' + productId);
            const raw = el ? String(el.value).replace(',', '.').trim() : String(bundleSel.get(Number(productId))?.qty ?? '1');
            return raw === '' ? NaN : parseFloat(raw);
        }

        // Estimated bundle price shown under the grid: sum of price_tier_1 x quantity of checked components.
        function calculateBundleTotal() {
            let total = 0;
            bundleSel.forEach(c => {
                const qty = bundleComponentQty(c.id);
                total += (c.price || 0) * (qty > 0 ? qty : 0);
            });
            const el = document.getElementById('bundle-total');
            if (el) el.innerText = formatRp(total);
        }

        // K102a: "1.0000" -> "1", "2.5000" -> "2.5"
        function bundleQtyText(q) { const n = parseFloat(q); return isNaN(n) ? '1' : String(n); }

        let editingBundleId = null;
        function resetBundleForm() {
            editingBundleId = null;
            document.getElementById('bundle-name').value = '';
            document.getElementById('bundle-sku').value = '';
            document.getElementById('bundle-category').value = '';
            refreshBundleCategory();
            bundleSel.clear();
            document.getElementById('bundle-comp-search').value = '';
            renderBundleGrid([]);
            document.getElementById('bundle-total').innerText = 'Rp 0';
            document.getElementById('bundle-form-title').textContent = 'Form Bundling Baru';
            document.getElementById('bundle-submit-label').textContent = 'Simpan Paket Bundling';
            document.getElementById('bundle-cancel-edit').classList.add('hidden');
        }
        function editBundle(id) {
            const b = bundles.find(x => x.id == id);
            if (!b) return;
            resetBundleForm();
            editingBundleId = b.id;
            document.getElementById('bundle-name').value = b.name || '';
            document.getElementById('bundle-sku').value = b.product?.sku || '';
            document.getElementById('bundle-category').value = b.product?.category_id || '';
            refreshBundleCategory();
            (b.components || []).forEach(c => {
                const cp = c.component_product;
                if (cp) bundleSel.set(cp.id, { id: cp.id, name: cp.name, price: parseFloat(cp.price_tier_1) || 0, qty: bundleQtyText(c.quantity), barcode: bundleBarcode(cp), brand: cp.brand?.name || '' });
            });
            renderBundleGrid([]);
            calculateBundleTotal();
            document.getElementById('bundle-form-title').textContent = 'Ubah Paket Bundling';
            document.getElementById('bundle-submit-label').textContent = 'Simpan Perubahan';
            document.getElementById('bundle-cancel-edit').classList.remove('hidden');
            document.getElementById('bundle-name').scrollIntoView({ behavior: 'smooth', block: 'center' });
        }

        let bundleSortDir = 'asc';
        function updateBundleSortUI() {
            const btn = document.getElementById('bundle-sort-btn');
            if (btn) btn.textContent = bundleSortDir === 'asc' ? 'Urut Nama: A-Z' : 'Urut Nama: Z-A';
            const ind = document.getElementById('bundle-sort-indicator');
            if (ind) ind.textContent = bundleSortDir === 'asc' ? '▲' : '▼';
        }
        window.toggleBundleSort = function() {
            bundleSortDir = bundleSortDir === 'asc' ? 'desc' : 'asc';
            updateBundleSortUI();
            renderBundleList(bundles);
        };

        function renderBundleList(bundles) {
            const tbody = document.getElementById('table-bundling-body');
            if (!bundles || bundles.length === 0) {
                tbody.innerHTML = '<tr data-tp-ignore><td colspan="5" class="py-px-3 text-center text-slate-400 font-medium">Belum ada paket aktif</td></tr>';
                return;
            }
            const sorted = [...bundles].sort((a, b) => {
                const cmp = String(a.name || '').localeCompare(String(b.name || ''), 'id', { sensitivity: 'base', numeric: true });
                return bundleSortDir === 'asc' ? cmp : -cmp;
            });
            tbody.innerHTML = sorted.map(b => {
                const compItems = (b.components || []).map(c => {
                    const q = bundleQtyText(c.quantity);
                    const name = escapeHtml(c.component_product?.name || '?');
                    return `<li class="leading-snug">- ${escapeHtml(q)}x ${name}</li>`;
                }).join('');
                const compHtml = compItems ? `<ul class="space-y-0.5 list-none m-0 p-0">${compItems}</ul>` : '-';
                const price = b.product?.price_tier_1 || 0;
                const het = b.het_total;
                const sku = b.product?.sku || '';
                return `
                    <tr data-id="${b.id}">
                        <td data-field="name" data-value="${escapeHtmlProduct(b.name || '')}">
                            <div class="flex items-center gap-1.5">
                                <span class="text-slate-800 font-bold">${escapeHtml(b.name || '-')}</span>
                                ${sku ? `<span class="text-[10px] text-slate-400 font-mono">(${escapeHtml(sku)})</span>` : ''}
                            </div>
                        </td>
                        <td class="px-3 py-2 text-right font-mono text-slate-600" data-readonly title="Jumlah HET komponen x qty">${het > 0 ? formatRp(het) : '-'}</td>
                        <td class="px-3 py-2 text-right font-mono font-bold text-emerald-700" data-readonly>${formatRp(price)}</td>
                        <td class="px-3 py-2 break-words whitespace-normal" data-readonly>${compHtml}</td>
                        <td class="px-2 py-2 text-center whitespace-nowrap"><button onclick="editBundle(${b.id})" class="text-emerald-700 hover:text-emerald-900 text-xs font-semibold hover:underline mr-2 cursor-pointer">Ubah</button>${CAN_DEL_REF ? `<button onclick="deleteBundle(${b.id})" class="text-rose-400 hover:text-rose-600 text-xs font-semibold hover:underline cursor-pointer">Hapus</button>` : ''}</td>
                    </tr>`;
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
            const checkboxes = Array.from(bundleSel.values()).map(c => ({ dataset: { productId: String(c.id) } }));
            if (checkboxes.length === 0) {
                showToast('Pilih minimal satu komponen penyusun!');
                return;
            }

            const components = Array.from(checkboxes).map(cb => ({
                product_id: parseInt(cb.dataset.productId),
                quantity: bundleComponentQty(cb.dataset.productId),
            }));
            const badQty = components.find(c => !(c.quantity > 0));
            if (badQty) {
                const badCb = bundleSel.get(badQty.product_id);
                showToast('Jumlah komponen "' + (badCb ? badCb.name : badQty.product_id) + '" harus lebih dari 0.');
                document.getElementById('comp-qty-' + badQty.product_id)?.focus();
                return;
            }

            const body = {
                name,
                sku: sku || undefined,
                category_id: parseInt(categoryId),
                components,
            };

            const wasEdit = editingBundleId;
            const res = await fetch(wasEdit ? `/api/bundles/${wasEdit}` : '/api/bundles', {
                method: wasEdit ? 'PUT' : 'POST',
                headers: apiHeaders,
                body: JSON.stringify(body),
            });

            if (res.ok) {
                await loadBundles();
                await loadProducts();
                renderProductTable();
                resetBundleForm();
                showToast(wasEdit ? `Paket "${name}" berhasil diubah!` : `Paket "${name}" berhasil terdaftar!`);
            } else {
                // K128: tampilkan alasan asli dari server; bila bukan JSON (mis. halaman error), tampilkan kode HTTP-nya
                const err = await res.json().catch(() => null);
                showToast(err?.message || `Gagal menyimpan paket (HTTP ${res.status}). Coba lagi atau hubungi admin.`);
            }
        }

        async function deleteBundle(id) {
            const confirmed = await SwalConfirm('Hapus Paket Bundling?', 'Paket bundling ini akan dihapus.', 'warning', 'Hapus', true);
            if (!confirmed) return;
            const res = await fetch(`/api/bundles/${id}`, {
                method: 'DELETE',
                headers: apiHeaders,
            });
            if (res.ok) {
                if (editingBundleId == id) resetBundleForm();
                await loadBundles();
                await loadProducts();
                renderProductTable();
                showToast('Paket bundling berhasil dihapus.', 'success');
            } else {
                const err = await res.json().catch(() => null);
                showToast(err?.message || `Gagal menghapus paket (HTTP ${res.status}).`);
            }
        }

        // ========== IMAGE LIGHTBOX PREVIEW (Revisi #9) ==========
        function openImagePreviewModal(url, title) {
            document.getElementById('preview-modal-img').src = url;
            document.getElementById('preview-modal-title').innerText = title || 'Foto Produk';
            document.getElementById('image-preview-modal').classList.remove('hidden');
        }

        function closeImagePreviewModal() {
            document.getElementById('image-preview-modal').classList.add('hidden');
            document.getElementById('preview-modal-img').src = '';
        }

        // ========== PRODUCT NOTES MODAL (Revisi #7) ==========
        function openNotesModal(productId) {
            const p = products.find(prod => prod.id == productId);
            document.getElementById('notes-modal-prod-id').value = productId;
            document.getElementById('notes-modal-subtitle').innerText = p ? p.name : 'Produk #' + productId;
            document.getElementById('notes-modal-input').value = '';

            const masterNote = p ? (p.notes || '') : '';
            document.getElementById('master-note-view').innerText = masterNote || 'Belum ada catatan master';
            document.getElementById('master-note-input').value = masterNote;
            document.getElementById('master-note-edit').classList.add('hidden');
            document.getElementById('master-note-view').classList.remove('hidden');

            document.getElementById('product-notes-modal').classList.remove('hidden');
            loadProductNotes(productId);
        }

        function toggleEditMasterNote() {
            const editDiv = document.getElementById('master-note-edit');
            const viewDiv = document.getElementById('master-note-view');
            editDiv.classList.toggle('hidden');
            viewDiv.classList.toggle('hidden');
        }

        async function saveMasterNote() {
            const productId = document.getElementById('notes-modal-prod-id').value;
            const newNote = document.getElementById('master-note-input').value.trim();

            try {
                const res = await fetch(`/api/products/${productId}`, {
                    method: 'PUT',
                    headers: apiHeaders,
                    body: JSON.stringify({ notes: newNote || null }),
                });

                if (res.ok) {
                    const p = products.find(prod => prod.id == productId);
                    if (p) p.notes = newNote;
                    document.getElementById('master-note-view').innerText = newNote || 'Belum ada catatan master';
                    toggleEditMasterNote();
                    renderProductTable();
                    showToast('Catatan master berhasil diperbarui');
                } else {
                    showToast('Gagal memperbarui catatan master');
                }
            } catch(e) {
                showToast('Gagal memperbarui catatan master');
            }
        }

        function closeNotesModal() {
            document.getElementById('product-notes-modal').classList.add('hidden');
        }

        async function loadProductNotes(productId) {
            const container = document.getElementById('notes-list');
            container.innerHTML = '<div class="text-center text-sm text-slate-400 py-8">Memuat catatan...</div>';

            try {
                const res = await fetch(`/api/warehouse/product-notes?product_id=${productId}`, { headers: apiHeaders });
                const notes = await res.json();

                if (!notes.length) {
                    container.innerHTML = '<div class="text-center py-8"><svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-8 h-8 mx-auto text-slate-300 mb-2"><path stroke-linecap="round" stroke-linejoin="round" d="M7.5 8.25h9m-9 3H12m-9.75 1.51c0 1.6 1.123 2.994 2.707 3.227 1.087.16 2.185.283 3.293.369V21l4.076-4.076a1.526 1.526 0 0 1 1.037-.443 48.282 48.282 0 0 0 5.68-.494c1.584-.233 2.707-1.626 2.707-3.228V6.741c0-1.602-1.123-2.995-2.707-3.228A48.394 48.394 0 0 0 12 3c-2.392 0-4.744.175-7.043.513C3.373 3.746 2.25 5.14 2.25 6.741v6.018Z" /></svg><p class="text-sm text-slate-400 font-medium">Belum ada catatan aktivitas</p></div>';
                    return;
                }

                container.innerHTML = notes.map(n => {
                    const initials = (n.user_name || '?').split(' ').map(w => w[0]).join('').slice(0, 2).toUpperCase();
                    const roleBadge = n.role === 'super_admin' ? 'bg-purple-50 text-purple-700 border-purple-100' : (n.role === 'gudang' ? 'bg-blue-50 text-blue-700 border-blue-100' : 'bg-emerald-50 text-emerald-700 border-emerald-100');
                    return `
                        <div class="flex items-start gap-3 p-3 bg-slate-50/70 rounded-2xl border border-slate-100">
                            <div class="w-8 h-8 rounded-full bg-[#006341] text-white flex items-center justify-center text-xs font-bold shrink-0">${initials}</div>
                            <div class="flex-1 min-w-0">
                                <div class="flex items-center justify-between gap-2 mb-1">
                                    <div class="flex items-center gap-1.5">
                                        <span class="text-xs font-bold text-slate-800">${n.user_name || 'System'}</span>
                                        <span class="text-[9px] font-bold px-1.5 py-0.2 rounded border ${roleBadge}">${n.role || 'user'}</span>
                                    </div>
                                    <span class="text-[10px] text-slate-400 font-medium">${n.formatted_timestamp || fmtTanggalJam(n.created_at)}</span>
                                </div>
                                <p class="text-xs text-slate-600 leading-relaxed">${n.note}</p>
                            </div>
                        </div>`;
                }).join('');
            } catch(e) {
                container.innerHTML = '<div class="text-center py-8 text-rose-500 text-xs font-semibold">Gagal memuat catatan</div>';
            }
        }

        async function saveProductNote(e) {
            e.preventDefault();
            const productId = document.getElementById('notes-modal-prod-id').value;
            const note = document.getElementById('notes-modal-input').value.trim();
            if (!note) return;

            try {
                const res = await fetch('/api/warehouse/product-notes', {
                    method: 'POST',
                    headers: apiHeaders,
                    body: JSON.stringify({ product_id: productId, note: note }),
                });

                if (res.ok) {
                    document.getElementById('notes-modal-input').value = '';
                    loadProductNotes(productId);
                    showToast('Catatan berhasil ditambahkan');
                } else {
                    showToast('Gagal menyimpan catatan');
                }
            } catch(e) {
                showToast('Gagal menyimpan catatan');
            }
        }

        // ========== PRODUCT LOG MODAL (Revisi #18) ==========
        function openLogModal(productId) {
            const p = products.find(prod => prod.id == productId);
            document.getElementById('log-modal-subtitle').innerText = p ? `${p.name} (${p.sku})` : 'Produk #' + productId;
            document.getElementById('product-log-modal').classList.remove('hidden');
            loadProductLogs(productId);
        }

        function closeLogModal() {
            document.getElementById('product-log-modal').classList.add('hidden');
        }

        async function loadProductLogs(productId) {
            const container = document.getElementById('log-list');
            container.innerHTML = '<div class="text-center text-sm text-slate-400 py-8">Memuat riwayat...</div>';

            try {
                const url = `/audit-logs?subject_type=${encodeURIComponent('App\\Models\\Product')}&subject_id=${productId}`;
                let res = await fetch(url, { headers: apiHeaders });
                
                if (!res.ok) {
                    res = await fetch(`/audit-logs?subject_id=${productId}`, { headers: apiHeaders });
                }

                if (!res.ok) {
                    throw new Error('HTTP status ' + res.status);
                }

                const json = await res.json();
                const logs = json.data || json;

                if (!logs || !logs.length) {
                    container.innerHTML = '<div class="text-center py-8"><svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-8 h-8 mx-auto text-slate-300 mb-2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" /></svg><p class="text-sm text-slate-400 font-medium">Belum ada riwayat aktivitas</p></div>';
                    return;
                }

                container.innerHTML = logs.map((l, idx) => {
                    const isLast = idx === logs.length - 1;
                    const actionColors = {
                        'create': 'bg-emerald-500 text-white',
                        'update': 'bg-amber-500 text-white',
                        'delete': 'bg-rose-500 text-white',
                        'stock_in': 'bg-blue-500 text-white',
                        'stock_out': 'bg-orange-500 text-white',
                    };
                    const badgeBg = actionColors[l.action] || 'bg-slate-500 text-white';

                    return `
                        <div class="flex gap-4 group">
                            <div class="flex flex-col items-center">
                                <div class="w-7 h-7 rounded-full ${badgeBg} flex items-center justify-center text-[10px] font-bold uppercase shadow-sm shrink-0 mt-0.5">
                                    ${l.action ? l.action.substring(0, 2) : 'LOG'}
                                </div>
                                ${!isLast ? '<div class="w-0.5 flex-1 bg-slate-100 my-1 group-hover:bg-slate-200 transition-colors"></div>' : ''}
                            </div>
                            <div class="flex-1 pb-5 min-w-0">
                                <div class="flex items-center justify-between gap-2 mb-1">
                                    <span class="text-xs font-bold text-slate-800">${l.details || l.action || 'Aktivitas'}</span>
                                    <span class="text-[10px] text-slate-400 font-medium whitespace-nowrap">${l.formatted_timestamp || fmtTanggalJam(l.created_at)}</span>
                                </div>
                                <div class="flex items-center gap-2 text-[11px] text-slate-500">
                                    <span>Aktor: <strong>${l.user_name || (l.user ? l.user.name : 'System')}</strong></span>
                                </div>
                            </div>
                        </div>`;
                }).join('');
} catch(e) {
                container.innerHTML = '<div class="text-center py-8 text-rose-500 text-xs font-semibold">Gagal memuat riwayat audit</div>';
            }
        }

        // ========== E1: Master Import Excel UI ==========
        let masterImportData = null;

        function toggleMasterImport() {
            const card = document.getElementById('master-import-card');
            if (card.classList.contains('hidden')) {
                card.classList.remove('hidden');
            } else {
                closeMasterImport();
            }
        }

        function closeMasterImport() {
            document.getElementById('master-import-card').classList.add('hidden');
            document.getElementById('master-import-file').value = '';
            document.getElementById('btn-apply-master').disabled = true;
            document.getElementById('btn-apply-master').classList.add('disabled:cursor-not-allowed');
            document.getElementById('master-preview-section').classList.add('hidden');
            document.getElementById('master-problems-container').innerHTML = '';
            document.getElementById('master-progress-wrap').classList.add('hidden');
            document.getElementById('master-progress-bar').style.width = '0%';
            document.getElementById('master-progress-pct').textContent = '0%';
            masterImportData = null;
        }

        async function previewMasterImport() {
            const fileInput = document.getElementById('master-import-file');
            const file = fileInput.files[0];
            
            if (!file) {
                showToast('Pilih file terlebih dahulu', 'warning');
                return;
            }

            const formData = new FormData();
            formData.append('file', file);

            try {
                const res = await fetch('/api/warehouse/import-excel-preview', {
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' },
                    body: formData,
                });

                const data = await res.json();
                masterImportData = data;

                const container = document.getElementById('master-problems-container');
                const statsRow = document.getElementById('master-stats-row');
                
                if (!data.success) {
                    container.innerHTML = '<div class="p-4 text-sm text-red-600">Error: ' + (data.message || 'Gagal membaca file') + '</div>';
                    document.getElementById('btn-apply-master').disabled = true;
                    statsRow.classList.add('hidden');
                    document.getElementById('master-preview-section').classList.remove('hidden');
                    return;
                }

                // Build problems list
                let problemsHtml = '';
                if (data.masalah && data.masalah.length > 0) {
                    problemsHtml = '<div class="p-4 border border-red-100 bg-red-50/50 rounded-2xl mb-2">' +
                        '<div class="text-xs font-bold text-red-700 mb-2 uppercase tracking-wider">Masalah yang Ditemukan</div>' +
                        '<table class="w-full text-left text-xs text-red-600 border-collapse">' +
                        '<thead><tr class="bg-red-100"><th class="px-2 py-1 border border-red-200">Baris</th><th class="px-2 py-1 border border-red-200">Kolom</th><th class="px-2 py-1 border border-red-200">Pesan</th></tr></thead><tbody>';
                    const fatalBars = data.masalah.filter(m => m.fatal);
                    const warningBars = data.masalah.filter(m => !(m.fatal));
                    // Fatal problems first
                    fatalBars.forEach(m => {
                        problemsHtml += '<tr><td class="px-2 py-1 border border-red-100">' + m.baris + '</td><td class="px-2 py-1 border border-red-100">' + m.kolom + '</td><td class="px-2 py-1 border border-red-100">' + m.pesan + '</td></tr>';
                    });
                    warningBars.forEach(m => {
                        problemsHtml += '<tr><td class="px-2 py-1 border border-red-100">' + m.baris + '</td><td class="px-2 py-1 border border-red-100">' + m.kolom + '</td><td class="px-2 py-1 border border-red-100">' + m.pesan + '</td></tr>';
                    });
                    problemsHtml += '</tbody></table></div>';
                    
                    // If there are fatal problems, disable apply
                    if (fatalBars.length > 0) {
                        document.getElementById('btn-apply-master').disabled = true;
                        document.getElementById('btn-apply-master').classList.add('disabled:cursor-not-allowed');
                    } else {
                        document.getElementById('btn-apply-master').disabled = false;
                        document.getElementById('btn-apply-master').classList.remove('disabled:cursor-not-allowed');
                    }
                } else {
                    document.getElementById('btn-apply-master').disabled = false;
                    document.getElementById('btn-apply-master').classList.remove('disabled:cursor-not-allowed');
                }

                // K32: kolom "Cocok" per baris (kode / barcode / nama / baru), maks 200 baris ditampilkan
                const cocokLabel = { kode: 'Kode', barcode: 'Barcode', nama: 'Nama', baru: 'Baru', dilewati: 'Dilewati' };
                const cocokRows = (data.rows || []).slice(0, 200).map(r =>
                    '<tr><td class="px-2 py-1 border border-slate-100">' + (r.row_number ?? '') + '</td><td class="px-2 py-1 border border-slate-100">' +
                    String(r.nama_item || r.kode_final || r.kode_item || '').replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c])) +
                    '</td><td class="px-2 py-1 border border-slate-100 font-semibold">' + (cocokLabel[r.cocok] || '-') + '</td></tr>').join('');
                const cocokHtml = cocokRows ? '<div class="p-4"><div class="text-xs font-bold text-slate-700 mb-2 uppercase tracking-wider">Pencocokan Produk' +
                    ((data.rows || []).length > 200 ? ' (200 baris pertama)' : '') + '</div><table class="w-full text-left text-xs text-slate-600 border-collapse"><thead><tr class="bg-slate-100"><th class="px-2 py-1 border border-slate-200">Baris</th><th class="px-2 py-1 border border-slate-200">Nama</th><th class="px-2 py-1 border border-slate-200">Cocok</th></tr></thead><tbody>' + cocokRows + '</tbody></table></div>' : '';
                container.innerHTML = (problemsHtml || '<div class="p-4 text-xs text-slate-400">Tidak ada masalah.</div>') + cocokHtml;
                statsRow.classList.remove('hidden');
                statsRow.querySelector('#master-stats').innerHTML = 
                    'Baris: ' + data.row_count + ' | Akan dibuat: ' + data.akan_dibuat + 
                    ' | Akan diperbarui: ' + data.akan_diperbarui + 
                    (data.dilewati_baris ? ' | Dilewati: ' + data.dilewati_baris : '') + 
                    ' | Varian Baru: ' + data.varian_baru +
                    ' | Barang: ' + (data.jumlah_barang || 0) + ' | Jasa: ' + (data.jumlah_jasa || 0) +
                    (data.kode_otomatis ? ' | Kode Otomatis: ' + data.kode_otomatis : '') +
                    (data.rak_diatur ? ' | Rak Diatur: ' + data.rak_diatur + (data.rak_baru ? ' (' + data.rak_baru + ' rak baru)' : '') : '') +
                    (data.stok_awal_baris ? ' | Stok Awal: ' + data.stok_awal_baris + ' (total ' + (data.stok_awal_qty || 0).toLocaleString('id-ID') + ' unit)' + (data.stok_awal_sudah_ada ? ' (' + data.stok_awal_sudah_ada + ' sudah ada, ' + (data.stok_awal_qty_sudah_ada || 0).toLocaleString('id-ID') + ' unit dilewati)' : '') : '') +
                    (data.new_categories?.length ? ' | Kategori Baru: ' + data.new_categories.length : '') +
                    (data.new_brands?.length ? ' | Brand Baru: ' + data.new_brands.length : '');
                
                document.getElementById('master-preview-section').classList.remove('hidden');
                statsRow.querySelector('#master-stats').style.display = 'inline';
            } catch (e) {
                showToast('Error preview: ' + e.message, 'error');
            }
        }

        function setImportProgress(processed, total, label) {
            const wrap = document.getElementById('master-progress-wrap');
            wrap.classList.remove('hidden');
            const pct = total > 0 ? Math.min(100, Math.round((processed / total) * 100)) : 0;
            document.getElementById('master-progress-bar').style.width = pct + '%';
            document.getElementById('master-progress-pct').textContent = pct + '%';
            document.getElementById('master-progress-label').textContent = label || `Memproses ${processed}/${total} grup...`;
        }

        function showMasterImportResult(finalData) {
            const summary = finalData.summary || {};
            const errors = finalData.errors || (finalData.masalah || []).map(m => ({ baris: m.baris, alasan: m.pesan, kolom: m.kolom }));
            const berhasil = summary.berhasil != null ? summary.berhasil : (summary.total_baris || 0) - (errors.length || 0);
            const gagal = summary.gagal != null ? summary.gagal : errors.length;
            const dilewati = summary.dilewati != null ? summary.dilewati : 0;
            document.getElementById('import-result-summary').textContent = finalData.message || 'Impor selesai.';
            document.getElementById('import-result-counts').innerHTML = `
                <div class="bg-emerald-50 border border-emerald-100 rounded-xl p-3 text-center"><div class="text-lg font-extrabold text-emerald-700">${berhasil}</div><div class="text-[11px] text-emerald-700 font-semibold">Berhasil</div></div>
                <div class="bg-rose-50 border border-rose-100 rounded-xl p-3 text-center"><div class="text-lg font-extrabold text-rose-700">${gagal}</div><div class="text-[11px] text-rose-700 font-semibold">Gagal</div></div>
                <div class="bg-slate-50 border border-slate-100 rounded-xl p-3 text-center"><div class="text-lg font-extrabold text-slate-700">${dilewati}</div><div class="text-[11px] text-slate-600 font-semibold">Dilewati</div></div>`;
            const errBox = document.getElementById('import-result-errors');
            if (!errors.length) {
                errBox.innerHTML = '<div class="p-4 text-slate-400 text-center">Tidak ada baris gagal.</div>';
            } else {
                let html = '<table class="w-full text-left border-collapse"><thead class="bg-slate-50"><tr><th class="px-3 py-2 border-b">Baris</th><th class="px-3 py-2 border-b">Kode/Nama</th><th class="px-3 py-2 border-b">Alasan</th></tr></thead><tbody>';
                errors.forEach(e => {
                    const ident = [e.kode_item, e.nama].filter(Boolean).join(' - ') || '-';
                    html += `<tr><td class="px-3 py-2 border-b border-slate-50">${e.baris ?? '-'}</td><td class="px-3 py-2 border-b border-slate-50">${ident}</td><td class="px-3 py-2 border-b border-slate-50 text-rose-700">${e.alasan || e.pesan || '-'}</td></tr>`;
                });
                html += '</tbody></table>';
                errBox.innerHTML = html;
            }
            document.getElementById('master-import-result-modal').classList.remove('hidden');
        }

        function closeMasterImportResult() {
            document.getElementById('master-import-result-modal').classList.add('hidden');
        }

        async function applyMasterImport() {
            const fileInput = document.getElementById('master-import-file');
            const file = fileInput.files[0];
            if (!file) { showToast('Pilih file terlebih dahulu', 'warning'); return; }
            if (!masterImportData || !masterImportData.import_token) {
                showToast('Silakan pratinjau file terlebih dahulu.', 'warning');
                return;
            }

            const btn = document.getElementById('btn-apply-master');
            btn.disabled = true; btn.classList.add('disabled:cursor-not-allowed');
            const token = masterImportData.import_token;
            const totalGroups = masterImportData.group_count || 0;
            const chunkSize = 50;
            let offset = 0;
            const agg = { summary: { total_baris: masterImportData.row_count || 0, berhasil: 0, gagal: 0, dilewati: 0, produk_baru: 0, produk_diperbarui: 0, varian_baru: 0, varian_diperbarui: 0, rak_diatur: 0, stok_awal_dibuat: 0, stok_awal_dilewati: 0, stok_awal_tanpa_modal: 0, stok_awal_qty: 0, stok_awal_qty_dilewati: 0, total_groups: totalGroups }, errors: [], clashes: [], message: '' };
            agg.summary.dilewati = masterImportData.dilewati_baris || 0; // baris yang dilewati sejak pratinjau (nama ambigu)

            try {
                setImportProgress(0, totalGroups || 1, 'Memulai impor...');
                while (true) {
                    const formData = new FormData();
                    formData.append('import_token', token);
                    formData.append('offset', String(offset));
                    formData.append('limit', String(chunkSize));
                    const res = await fetch('/api/warehouse/import-excel', {
                        method: 'POST',
                        headers: { 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' },
                        body: formData,
                    });
                    const data = await res.json();
                    if (!res.ok && !data.done) {
                        showToast(data.message || 'Gagal impor', 'error');
                        break;
                    }
                    if (data.summary) {
                        agg.summary.berhasil += (data.summary.berhasil || 0);
                        agg.summary.gagal += (data.summary.gagal || 0);
                        agg.summary.dilewati += (data.summary.dilewati || 0);
                        agg.summary.produk_baru += (data.summary.produk_baru || 0);
                        agg.summary.produk_diperbarui += (data.summary.produk_diperbarui || 0);
                        agg.summary.varian_baru += (data.summary.varian_baru || 0);
                        agg.summary.varian_diperbarui += (data.summary.varian_diperbarui || 0);
                        ['rak_diatur', 'stok_awal_dibuat', 'stok_awal_dilewati', 'stok_awal_tanpa_modal', 'stok_awal_qty', 'stok_awal_qty_dilewati'].forEach(k => { agg.summary[k] += (data.summary[k] || 0); });
                        agg.summary.total_baris = data.summary.total_baris || agg.summary.total_baris;
                    }
                    if (Array.isArray(data.errors)) agg.errors.push(...data.errors);
                    if (Array.isArray(data.clashes)) agg.clashes.push(...data.clashes);
                    agg.message = 'Impor selesai: ' + agg.summary.produk_baru + ' produk baru, ' + agg.summary.produk_diperbarui + ' diperbarui, ' +
                        agg.summary.berhasil + ' baris berhasil, ' + agg.summary.gagal + ' baris gagal' +
                        (agg.clashes.length ? ', ' + agg.clashes.length + ' barcode bertindih' : '') +
                        (agg.summary.rak_diatur ? ', ' + agg.summary.rak_diatur + ' rak diatur' : '') +
                        (agg.summary.stok_awal_dibuat ? ', ' + agg.summary.stok_awal_dibuat + ' stok awal dibuat (total ' + agg.summary.stok_awal_qty.toLocaleString('id-ID') + ' unit)' : '') +
                        (agg.summary.stok_awal_dilewati ? ', ' + agg.summary.stok_awal_dilewati + ' stok awal dilewati (sudah ada, ' + agg.summary.stok_awal_qty_dilewati.toLocaleString('id-ID') + ' unit)' : '') +
                        (agg.summary.stok_awal_tanpa_modal ? ' (peringatan: ' + agg.summary.stok_awal_tanpa_modal + ' stok awal tanpa harga modal)' : '');
                    offset = data.summary ? (data.summary.processed_groups || (offset + chunkSize)) : (offset + chunkSize);
                    setImportProgress(Math.min(offset, totalGroups || offset), totalGroups || offset, data.done ? 'Selesai' : `Memproses ${Math.min(offset, totalGroups)}/${totalGroups} grup...`);
                    if (data.done) {
                        showMasterImportResult(agg);
                        if (agg.clashes.length > 0) {
                            await showBarcodeClashModal(agg.clashes, data.import_id);
                        }
                        break;
                    }
                }
            } catch (e) {
                showToast('Error: ' + e.message, 'error');
            } finally {
                btn.disabled = false; btn.classList.remove('disabled:cursor-not-allowed');
                document.getElementById('master-progress-wrap').classList.add('hidden');
            }
        }

        function downloadMasterTemplate() {
            // K36: kolom RAK/STOK AWAL per gudang aktif dibuat server
            window.location.href = "{{ route('warehouse.import-template') }}";
        }

        // ========== D14: Barcode Clash Resolution UI ==========
        async function showBarcodeClashModal(clashes, importId) {
            const container = document.getElementById('clash-modal-body');
            const importIdEl = document.getElementById('clash-import-id');
            if (importIdEl) importIdEl.value = importId || '';
            const rowsHtml = clashes.map(c => {
                const newProd = (c.row_product && c.row_product.name) ? `${c.row_product.name} (${c.row_product.sku || c.row_product.id})` : `#${c.row_product_id}`;
                const oldProd = (c.current_owner && c.current_owner.name) ? `${c.current_owner.name} (${c.current_owner.sku || c.current_owner.id})` : `#${c.current_owner_id}`;
                return `<div class="clash-row mb-3 pb-3 border-b border-slate-100" data-clash-barcode="${c.barcode}" data-row-product-id="${c.row_product_id}" data-row-product-detail-id="${c.row_product_detail_id}">
                    <div class="barcode-text mb-1">Barcode: ${c.barcode}</div>
                    <div class="text-[11px] text-slate-500 mb-2">Saat ini dimiliki oleh: <strong>${oldProd}</strong></div>
                    <div class="text-[11px] text-slate-500 mb-2">Baris impor milik: <strong>${newProd}</strong></div>
                    <div class="flex gap-3">
                        <label class="flex items-center gap-1.5 cursor-pointer">
                            <input type="radio" name="clash_${c.barcode}" value="keep_old" class="w-3.5 h-3.5 text-emerald-600 border-slate-300">
                            <span class="text-xs text-slate-700">Tetap di produk lama</span>
                        </label>
                        <label class="flex items-center gap-1.5 cursor-pointer">
                            <input type="radio" name="clash_${c.barcode}" value="move_new" class="w-3.5 h-3.5 text-emerald-600 border-slate-300">
                            <span class="text-xs text-slate-700">Pindahkan ke produk baru</span>
                        </label>
                    </div>
                </div>`;
            }).join('');
            container.innerHTML = rowsHtml;
            document.querySelectorAll('input[name="clash_all"]').forEach(r => r.checked = false);
            document.getElementById('barcode-clash-modal').classList.remove('hidden');
        }

        function setAllClashChoices(value) {
            document.querySelectorAll(`#clash-modal-body input[type="radio"][value="${value}"]`).forEach(r => r.checked = true);
        }

        function closeBarcodeClashModal() {
            document.getElementById('barcode-clash-modal').classList.add('hidden');
        }

        async function applyBarcodeClashResolution() {
            const choices = [];
            document.querySelectorAll('[data-clash-barcode]').forEach(row => {
                const barcode = row.getAttribute('data-clash-barcode');
                const rowProductId = row.getAttribute('data-row-product-id');
                const rowProductDetailId = row.getAttribute('data-row-product-detail-id');
                const selected = row.querySelector('input[type="radio"]:checked');
                if (selected) {
                    choices.push({
                        barcode: barcode,
                        choice: selected.value,
                        row_product_id: rowProductId,
                        row_product_detail_id: rowProductDetailId,
                    });
                }
            });
            if (choices.length === 0) {
                showToast('Pilih setidaknya satu resolusi.', 'warning');
                return;
            }
            const res = await fetch('/api/warehouse/import-excel-clashes', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' },
                body: JSON.stringify({ choices }),
            });
            const data = await res.json();
            if (data.success) {
                showToast(data.message || 'Barcode yang bertindih telah diselesaikan.', 'success');
                closeBarcodeClashModal();
                closeMasterImport();
            } else {
                showToast(data.message || 'Gagal menyelesaikan konflik barcode.', 'error');
            }
        }

        // ========== E3: Barcode Manager Modal (multi-barcode CRUD) ==========
        let bmProductId = null;

        async function openBarcodeManager(productId) {
            bmProductId = productId;
            const p = products.find(prod => prod.id == productId);
            if (p) {
                document.getElementById('bm-modal-title').innerText = 'Kelola Barcode — ' + (p.name || '');
                document.getElementById('bm-modal-subtitle').innerText = 'Produk: ' + (p.sku || p.name || '');
            } else {
                document.getElementById('bm-modal-title').innerText = 'Kelola Barcode';
                document.getElementById('bm-modal-subtitle').innerText = 'Produk #' + productId;
            }
            document.getElementById('bm-new-barcode').value = '';
            document.getElementById('bm-error-msg').classList.add('hidden');
            document.getElementById('barcode-manager-modal').classList.remove('hidden');
            await loadBarcodeList();
        }

        function closeBarcodeManager() {
            document.getElementById('barcode-manager-modal').classList.add('hidden');
            bmProductId = null;
        }

        async function loadBarcodeList() {
            const list = document.getElementById('bm-barcode-list');
            list.innerHTML = '<div class="text-center text-sm text-slate-400 py-4">Memuat barcode...</div>';
            try {
                const res = await fetch(`/api/products/${bmProductId}/barcodes`, { headers: apiHeaders });
                if (!res.ok) { throw new Error('HTTP ' + res.status); }
                const json = await res.json();
                const barcodes = json.data || [];
                if (barcodes.length === 0) {
                    list.innerHTML = '<div class="text-center text-sm text-slate-400 py-4">Belum ada barcode.</div>';
                    return;
                }
                list.innerHTML = barcodes.map(b => {
                    const isDeletable = barcodes.length > 1;
                    const deleteBtn = isDeletable
                        ? `<button type="button" onclick="deleteBarcodeFromProduct(${b.id})" class="text-rose-500 hover:text-rose-700 text-xs font-semibold hover:underline cursor-pointer max-lg:min-h-8 max-lg:px-2">Hapus</button>`
                        : `<button type="button" disabled class="text-slate-300 text-xs font-semibold cursor-not-allowed max-lg:min-h-8 max-lg:px-2" title="Barcode terakhir tidak bisa dihapus">Hapus</button>`;
                    return `<div class="flex items-center gap-2 bg-white border border-slate-200 rounded-xl px-3 py-2" data-bm-row="${b.id}">
                        <input type="text" value="${escapeHtml(b.barcode || '')}" data-bm-barcode-id="${b.id}" data-bm-barcode-value="${escapeHtml(b.barcode || '')}" class="bm-barcode-input flex-1 px-2 py-1.5 bg-slate-50 border border-slate-200 rounded-lg text-xs font-mono text-slate-700 focus:outline-none focus:border-emerald-600">
                        <button type="button" onclick="saveBarcodeEdit(${b.id})" class="text-emerald-600 hover:text-emerald-800 text-xs font-semibold hover:underline cursor-pointer max-lg:min-h-8 max-lg:px-2">Simpan</button>
                        ${deleteBtn}
                    </div>`;
                }).join('');
            } catch(e) {
                list.innerHTML = '<div class="text-center text-sm text-rose-500 py-4">Gagal memuat barcode</div>';
            }
        }

        async function addBarcodeToProduct() {
            const input = document.getElementById('bm-new-barcode');
            const barcode = (input.value || '').trim();
            if (!barcode) {
                showInlineError('Barcode tidak boleh kosong.');
                return;
            }
            try {
                const res = await fetch(`/api/products/${bmProductId}/barcodes`, {
                    method: 'POST',
                    headers: apiHeaders,
                    body: JSON.stringify({ barcode }),
                });
                if (res.ok) {
                    input.value = '';
                    document.getElementById('bm-error-msg').classList.add('hidden');
                    await loadBarcodeList();
                    await refreshProductTableRow();
                } else {
                    const err = await res.json();
                    showInlineError(err.message || 'Gagal menambahkan barcode.');
                }
            } catch (e) {
                showInlineError('Gagal menambahkan barcode. Silakan coba lagi.');
            }
        }

        async function saveBarcodeEdit(barcodeId) {
            const row = document.querySelector(`[data-bm-barcode-id="${barcodeId}"]`);
            if (!row) return;
            const newBarcode = (row.value || '').trim();
            if (!newBarcode) {
                showInlineError('Barcode tidak boleh kosong.');
                return;
            }
            const res = await fetch(`/api/products/${bmProductId}/barcodes/${barcodeId}`, {
                method: 'PUT',
                headers: apiHeaders,
                body: JSON.stringify({ barcode: newBarcode }),
            });
            if (res.ok) {
                document.getElementById('bm-error-msg').classList.add('hidden');
                await loadBarcodeList();
                await refreshProductTableRow();
            } else {
                const err = await res.json();
                showInlineError(err.message || 'Gagal menyimpan perubahan barcode.');
            }
        }

        async function deleteBarcodeFromProduct(barcodeId) {
            const confirmed = await SwalConfirm('Hapus Barcode?', 'Barcode ini akan dihapus dari produk ini.', 'warning', 'Hapus', true);
            if (!confirmed) return;
            const res = await fetch(`/api/products/${bmProductId}/barcodes/${barcodeId}`, {
                method: 'DELETE',
                headers: apiHeaders,
            });
            if (res.ok) {
                await loadBarcodeList();
                await refreshProductTableRow();
            } else {
                const err = await res.json();
                showInlineError(err.message || 'Gagal menghapus barcode.');
            }
        }

        function showInlineError(msg) {
            const el = document.getElementById('bm-error-msg');
            if (el) {
                el.innerText = msg;
                el.classList.remove('hidden');
            }
        }

        async function refreshProductTableRow() {
            // Called after add/edit/delete in the modal. The CRUD function
            // already called loadBarcodeList(), so here we only fetch the
            // updated product (with fresh barcode count) and re-render the
            // catalog row. The modal stays open and its list is already fresh.
            try {
                const res = await fetch(`/api/products/${bmProductId}`, { headers: apiHeaders });
                if (res.ok) {
                    const updated = await res.json();
                    const idx = products.findIndex(x => x.id == bmProductId);
                    if (idx >= 0) products[idx] = Object.assign({}, updated);
                    renderProductTable();
                }
            } catch(e) { /* keep modal open on error */ }
        }

        document.addEventListener('keydown', function (e) {
            if (e.key !== 'Escape') return;
            [['brand-add-modal', closeBrandAddModal], ['brand-edit-modal', closeBrandEditModal]].forEach(([id, fn]) => {
                const el = document.getElementById(id);
                if (el && !el.classList.contains('hidden')) fn();
            });
        });
    </script>
    @include('partials.modal-faktur') {{-- K208: popup Harga Modal Faktur --}}
    @include('partials.footer-scripts')
</body>
</html>
