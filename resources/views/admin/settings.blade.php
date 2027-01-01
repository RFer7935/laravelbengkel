@include('partials.head', ['title' => 'Pengaturan Keamanan - Bengkel Pro'])
<style>
    [data-tab-panel] { display: none; }
</style>
<body class="h-full bg-slate-50 flex overflow-hidden">

    <!-- LEFT SIDEBAR -->
    @include('partials.sidebar-universal', ['active' => 'pengaturan'])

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
                    <h2 class="text-2xl font-extrabold text-slate-800 tracking-tight">Pengaturan Sistem & Keamanan</h2>
                    <p class="text-slate-500 text-sm mt-1">Kelola data akun pengguna (RBAC) dan pantau log audit aktivitas keamanan sistem.</p>
                </div>
             </div>

            <!-- Tab Navigation (B2-6c) -->
            <nav id="settings-tabs" class="flex -mx-8 sm:-mx-6 md:mx-0 mb-6 bg-white border border-slate-100 rounded-3xl shadow-sm overflow-hidden shrink-0">
                <div class="px-4 py-3 w-full">
                    <div class="flex flex-wrap gap-2">
                        <button type="button" onclick="switchTab('akun')" data-tab="akun"
                            class="tab-btn px-4 py-2.5 rounded-2xl text-xs font-bold transition-all whitespace-nowrap
                            bg-emerald-50 text-emerald-700 border border-emerald-200">Akun Pengguna</button>
                        <button type="button" onclick="switchTab('ringkasan')" data-tab="ringkasan"
                            class="tab-btn px-4 py-2.5 rounded-2xl text-xs font-bold transition-all whitespace-nowrap
                            text-slate-600 hover:bg-slate-50 border border-slate-200">Ringkasan Sistem</button>
                        <button type="button" onclick="switchTab('entitas')" data-tab="entitas"
                            class="tab-btn px-4 py-2.5 rounded-2xl text-xs font-bold transition-all whitespace-nowrap
                            text-slate-600 hover:bg-slate-50 border border-slate-200">Entitas</button>
                        <button type="button" onclick="switchTab('gudang')" data-tab="gudang"
                            class="tab-btn px-4 py-2.5 rounded-2xl text-xs font-bold transition-all whitespace-nowrap
                            text-slate-600 hover:bg-slate-50 border border-slate-200">Gudang</button>
                        <button type="button" onclick="switchTab('akun-akuntansi')" data-tab="akun-akuntansi"
                            class="tab-btn px-4 py-2.5 rounded-2xl text-xs font-bold transition-all whitespace-nowrap
                            text-slate-600 hover:bg-slate-50 border border-slate-200">Akun Akuntansi</button>
                        <button type="button" onclick="switchTab('pajak')" data-tab="pajak"
                            class="tab-btn px-4 py-2.5 rounded-2xl text-xs font-bold transition-all whitespace-nowrap
                            text-slate-600 hover:bg-slate-50 border border-slate-200">Pajak (PPN)</button>
                        <button type="button" onclick="switchTab('tier-harga')" data-tab="tier-harga"
                            class="tab-btn px-4 py-2.5 rounded-2xl text-xs font-bold transition-all whitespace-nowrap
                            text-slate-600 hover:bg-slate-50 border border-slate-200">Tier Harga</button>
                        <button type="button" onclick="switchTab('struk')" data-tab="struk"
                            class="tab-btn px-4 py-2.5 rounded-2xl text-xs font-bold transition-all whitespace-nowrap
                            text-slate-600 hover:bg-slate-50 border border-slate-200">Struk</button>
                        <button type="button" onclick="switchTab('pengumuman')" data-tab="pengumuman"
                            class="tab-btn px-4 py-2.5 rounded-2xl text-xs font-bold transition-all whitespace-nowrap
                            text-slate-600 hover:bg-slate-50 border border-slate-200">Pengumuman</button>
                        <button type="button" onclick="switchTab('hak-akses')" data-tab="hak-akses"
                            class="tab-btn px-4 py-2.5 rounded-2xl text-xs font-bold transition-all whitespace-nowrap
                            text-slate-600 hover:bg-slate-50 border border-slate-200">Hak Akses</button>
                        <button type="button" onclick="switchTab('log-audit')" data-tab="log-audit"
                            class="tab-btn px-4 py-2.5 rounded-2xl text-xs font-bold transition-all whitespace-nowrap
                            text-slate-600 hover:bg-slate-50 border border-slate-200">Log Audit</button>
                        <button type="button" onclick="switchTab('reset-data')" data-tab="reset-data"
                            class="tab-btn px-4 py-2.5 rounded-2xl text-xs font-bold transition-all whitespace-nowrap
                            text-rose-600 hover:bg-rose-50 border border-rose-200">Reset Data</button>
                        <button type="button" onclick="switchTab('pin-void')" data-tab="pin-void"
                            class="tab-btn px-4 py-2.5 rounded-2xl text-xs font-bold transition-all whitespace-nowrap
                            text-slate-600 hover:bg-slate-50 border border-slate-200">PIN Void</button>
                        <button type="button" onclick="switchTab('riwayat-update')" data-tab="riwayat-update"
                            class="tab-btn px-4 py-2.5 rounded-2xl text-xs font-bold transition-all whitespace-nowrap
                            text-slate-600 hover:bg-slate-50 border border-slate-200">Riwayat Update</button>
                    </div>
                </div>
            </nav>

            <!-- Split Layout -->
            <div class="grid grid-cols-1 xl:grid-cols-3 gap-8 items-start">
                
                <!-- Left: User Accounts Management (Col Span 3, full width) -->
                <div class="xl:col-span-3 space-y-6" data-tab-panel="akun">
                    <div class="bg-white border border-slate-100 rounded-3xl p-6 shadow-sm space-y-6">
                        <div class="flex flex-wrap gap-3 justify-between items-center border-b border-slate-50 pb-4">
                            <h3 class="text-sm font-bold text-slate-800 uppercase tracking-wider">Manajemen Akun Pengguna</h3>
                            <div class="flex flex-wrap items-center gap-2">
                                <button type="button" id="btn-copy-selected-users" onclick="copySelectedUserRows()" disabled
                                    class="px-3.5 py-2 rounded-xl text-xs font-bold border border-slate-200 text-slate-400 cursor-not-allowed transition-all">
                                    Salin Baris Terpilih
                                </button>
                                <button onclick="openUserModal()" class="bg-[#12A26A] hover:bg-[#0e7d51] text-white font-bold py-2 px-3.5 rounded-xl text-xs flex items-center gap-1 transition-all cursor-pointer">
                                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" class="w-3.5 h-3.5">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
                                    </svg>
                                    <span>Tambah Pengguna</span>
                                </button>
                            </div>
                        </div>

                        <div class="overflow-x-auto">
                            <table data-paginate class="w-full min-w-[640px] lg:min-w-0 whitespace-nowrap text-left text-sm text-slate-600" data-editable data-resource="/admin/users" data-full-record>
                                <thead>
                                    <tr class="bg-slate-50 border-b border-slate-100 text-[10px] font-bold text-slate-400 tracking-wider uppercase">
                                        <th class="px-3 py-3 w-8" data-readonly><input type="checkbox" id="user-select-all" onchange="toggleSelectAllUserRows(this)"></th>
                                        <th class="px-4 py-3" data-field="name" data-type="text">Nama Lengkap</th>
                                        <th class="px-4 py-3" data-readonly>Nama Pengguna</th>
                                        <th class="px-4 py-3" data-field="role" data-type="select" data-options="userRoleOptions">Peran Akses (Role)</th>
                                        <th class="px-4 py-3" data-readonly>Lokasi</th>
                                        <th class="px-4 py-3" data-readonly>Data Pegawai</th>
                                        <th class="px-4 py-3 text-center" data-readonly>Aksi</th>
                                    </tr>
                                </thead>
                                <tbody id="users-table-body" class="divide-y divide-slate-100 font-medium">
                                    <!-- Dynamic Rows -->
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <!-- Right: Quick Stats & Audit Summary -->
                <div class="space-y-6" data-tab-panel="ringkasan">
                    <div class="bg-white border border-slate-100 rounded-3xl p-6 shadow-sm space-y-4">
                        <h3 class="text-sm font-bold text-slate-800 uppercase tracking-wide">Ringkasan Sistem</h3>
                        <div class="divide-y divide-slate-50 text-xs font-semibold text-slate-600">
                            <div class="py-3 flex justify-between"><span>Jumlah Akun Aktif:</span> <span id="stat-user-count" class="text-slate-800 font-bold">3</span></div>
                            <div class="py-3 flex justify-between"><span>Status Sinkronisasi:</span> <span class="text-emerald-600 font-bold flex items-center gap-1"><span class="w-2 h-2 rounded-full bg-emerald-500 inline-block animate-ping"></span>Sinkron (Local)</span></div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Full Width Section: Entity / Pemilik Management (M1-1) -->
            <section class="bg-white border border-slate-100 rounded-3xl shadow-sm overflow-hidden" data-tab-panel="entitas">
                <div class="p-6 border-b border-slate-100 flex flex-wrap gap-3 justify-between items-center">
                    <div>
                        <h3 class="text-sm font-bold text-slate-800 uppercase tracking-wider">Entitas Pembukuan (Pemilik / NPWP)</h3>
                        <p class="text-slate-400 text-[11px] mt-0.5 font-medium">Pemilik pembukuan, terpisah dari lokasi gudang. Gudang fisik dikelola di tab Gudang; baris "Lama (gudang)" hanya untuk riwayat.</p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <button type="button" id="btn-copy-selected-entities" onclick="copySelectedEntityRows()" disabled
                            class="px-3.5 py-2 rounded-xl text-xs font-bold border border-slate-200 text-slate-400 cursor-not-allowed transition-all">
                            Salin Baris Terpilih
                        </button>
                        <button onclick="openEntityModal()" class="bg-[#12A26A] hover:bg-[#0e7d51] text-white font-bold py-2 px-3.5 rounded-xl text-xs flex items-center gap-1 transition-all cursor-pointer">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" class="w-3.5 h-3.5">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
                            </svg>
                            <span>Tambah Entitas</span>
                        </button>
                    </div>
                </div>
                <div class="overflow-x-auto">
                    <table data-paginate class="w-full min-w-[900px] lg:min-w-0 text-left text-sm text-slate-600" data-editable data-resource="/admin/entities" data-full-record>
                        <thead>
                            <tr class="bg-slate-50 border-b border-slate-100 text-[10px] font-bold text-slate-400 tracking-wider uppercase">
                                <th class="px-3 py-4 w-8" data-readonly><input type="checkbox" id="entity-select-all" onchange="toggleSelectAllEntityRows(this)"></th>
                                <th class="px-6 py-4" data-readonly>Kode</th>
                                <th class="px-6 py-4" data-field="name" data-type="text">Nama Entitas</th>
                                <th class="px-6 py-4" data-field="owner_name" data-type="text">Pemilik</th>
                                <th class="px-6 py-4" data-field="npwp" data-type="text">NPWP</th>
                                <th class="px-6 py-4" data-field="description" data-type="text">Deskripsi</th>
                                <th class="px-6 py-4 text-center" data-readonly>Jenis</th>
                                <th class="px-6 py-4 text-center" data-readonly>PKP</th>
                                <!-- is_active is intentionally readonly here -- stays behind the
                                existing "Nonaktifkan" button, per the agreed edit boundary. -->
                                <th class="px-6 py-4 text-center" data-readonly>Status</th>
                                <th class="px-6 py-4 text-center" data-readonly>Aksi</th>
                            </tr>
                        </thead>
                        <tbody id="entity-table-body" class="divide-y divide-slate-100 font-medium">
                            <!-- Dynamic Rows -->
                        </tbody>
                    </table>
                </div>
            </section>

            <!-- Full Width Section: Gudang fisik (lokasi stok, tanpa pemilik) -->
            <section class="bg-white border border-slate-100 rounded-3xl shadow-sm overflow-hidden" data-tab-panel="gudang">
                <div class="p-6 border-b border-slate-100 flex flex-wrap gap-3 justify-between items-center">
                    <div>
                        <h3 class="text-sm font-bold text-slate-800 uppercase tracking-wider">Gudang (Lokasi Fisik)</h3>
                        <p class="text-slate-400 text-[11px] mt-0.5 font-medium">Lokasi penyimpanan stok. Gudang tidak punya pemilik; pemilik stok dicatat per batch.</p>
                    </div>
                    <button type="button" onclick="openWarehouseModal()" class="bg-[#12A26A] hover:bg-[#0e7d51] text-white font-bold py-2 px-3.5 rounded-xl text-xs flex items-center gap-1 transition-all cursor-pointer">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" class="w-3.5 h-3.5">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
                        </svg>
                        <span>Tambah Gudang</span>
                    </button>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[700px] lg:min-w-0 text-left text-sm text-slate-600">
                        <thead>
                            <tr class="bg-slate-50 border-b border-slate-100 text-[10px] font-bold text-slate-400 tracking-wider uppercase">
                                <th class="px-6 py-4">Kode</th>
                                <th class="px-6 py-4">Nama Gudang</th>
                                <th class="px-6 py-4">Alamat</th>
                                <th class="px-6 py-4 text-center">Status</th>
                                <th class="px-6 py-4 text-center">Aksi</th>
                            </tr>
                        </thead>
                        <tbody id="warehouse-table-body" class="divide-y divide-slate-100 font-medium"></tbody>
                    </table>
                </div>
            </section>

            <!-- Full Width Section: Chart of Accounts (M10) -->
            <section class="bg-white border border-slate-100 rounded-3xl shadow-sm overflow-hidden" data-tab-panel="akun-akuntansi">
                <div class="p-6 border-b border-slate-100 flex flex-wrap gap-3 justify-between items-center">
                    <div>
                        <h3 class="text-sm font-bold text-slate-800 uppercase tracking-wider">Akun Akuntansi (Chart of Accounts)</h3>
                        <p class="text-slate-400 text-[11px] mt-0.5 font-medium">Kelola daftar akun untuk Buku Besar, Neraca Saldo, dan Laporan SPT. Mengikuti standar Daftar Akun/Perkiraan resmi (8 grup, hierarki Header/Detail).</p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <button type="button" id="btn-copy-selected-coa" onclick="copySelectedCoaRows()" disabled
                            class="px-3.5 py-2 rounded-xl text-xs font-bold border border-slate-200 text-slate-400 cursor-not-allowed transition-all">
                            Salin Baris Terpilih
                        </button>
                        <button onclick="openCoaModal()" class="bg-[#12A26A] hover:bg-[#0e7d51] text-white font-bold py-2 px-3.5 rounded-xl text-xs flex items-center gap-1 transition-all cursor-pointer">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" class="w-3.5 h-3.5">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
                            </svg>
                            <span>Tambah Akun</span>
                        </button>
                    </div>
                </div>
                <div class="px-6 pt-4 flex items-center gap-3">
                    <label for="coa-group-filter" class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Filter Grup</label>
                    <select id="coa-group-filter" onchange="renderCoaTable()"
                        class="px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-slate-700 text-xs font-semibold focus:outline-none focus:border-emerald-600 focus:bg-white transition-all">
                        <option value="">Semua Grup</option>
                        <option value="1">1 — Aktiva</option>
                        <option value="2">2 — Kewajiban</option>
                        <option value="3">3 — Modal</option>
                        <option value="4">4 — Pendapatan</option>
                        <option value="5">5 — HPP</option>
                        <option value="6">6 — Biaya</option>
                        <option value="7">7 — Pendapatan Lain</option>
                        <option value="8">8 — Biaya Lain</option>
                    </select>
                </div>
                <div class="overflow-x-auto">
                    <table data-paginate class="w-full min-w-[760px] lg:min-w-0 text-left text-sm text-slate-600" data-editable data-resource="/api/accounting/accounts">
                        <thead>
                            <tr class="bg-slate-50 border-b border-slate-100 text-[10px] font-bold text-slate-400 tracking-wider uppercase">
                                <th class="px-3 py-4 w-8" data-readonly><input type="checkbox" id="coa-select-all" onchange="toggleSelectAllCoaRows(this)"></th>
                                <th class="px-6 py-4" data-field="code" data-type="text">Kode</th>
                                <th class="px-6 py-4" data-field="name" data-type="text">Nama Akun</th>
                                <th class="px-6 py-4 text-center" data-field="node_type" data-type="select" data-options="coaNodeTypes">H/D</th>
                                <th class="px-6 py-4" data-field="type" data-type="select" data-options="coaAccountTypes">Tipe</th>
                                <th class="px-6 py-4 text-center" data-field="normal_balance" data-type="select" data-options="coaNormalBalances">Saldo Normal</th>
                                <th class="px-6 py-4" data-field="parent_id" data-type="select" data-options="coaParentAccounts">Induk</th>
                                <th class="px-6 py-4 text-center" data-field="entity_id" data-type="select" data-options="coaEntities">Entitas</th>
                                <th class="px-6 py-4 text-center" data-field="is_cash_bank" data-type="select" data-options="coaYesNo">Kas/Bank</th>
                                <th class="px-6 py-4" data-field="currency" data-type="text">Mata Uang</th>
                                <th class="px-6 py-4 text-center" data-field="is_active" data-type="select" data-options="coaActiveStatus">Status</th>
                                <th class="px-6 py-4 text-center" data-readonly>Aksi</th>
                            </tr>
                        </thead>
                        <tbody id="coa-table-body" class="divide-y divide-slate-100 font-medium">
                            <!-- Dynamic Rows -->
                        </tbody>
                    </table>
                </div>
            </section>

            <!-- Full Width Section: Pajak (PPN) -->
            <section class="bg-white border border-slate-100 rounded-3xl shadow-sm overflow-hidden" data-tab-panel="pajak">
                <div class="p-6 border-b border-slate-100 flex flex-wrap gap-3 justify-between items-center">
                    <div>
                        <h3 class="text-sm font-bold text-slate-800 uppercase tracking-wider">Pengaturan Pajak (PPN)</h3>
                        <p class="text-slate-400 text-[11px] mt-0.5 font-medium">Tarif pajak global dipakai kalkulasi POS (mode Exclude/Include) dan laporan pajak akuntansi. Berlaku untuk transaksi baru; transaksi lama tetap pakai tarif saat itu.</p>
                    </div>
                    <button onclick="saveTaxSetting()" class="bg-[#12A26A] hover:bg-[#0e7d51] text-white font-bold py-2 px-3.5 rounded-xl text-xs flex items-center gap-1 transition-all cursor-pointer">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" class="w-3.5 h-3.5">
                            <path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5" />
                        </svg>
                        <span>Simpan Tarif</span>
                    </button>
                </div>
                <div class="p-6">
                    <div class="flex flex-wrap items-end gap-4 max-w-3xl">
                        <div class="flex-1">
                            <label for="tax-rate-input" class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-2">Tarif Pajak (%)</label>
                            <div class="flex items-center gap-2">
                                <input type="number" id="tax-rate-input" value="11" min="0" max="100" step="0.01" placeholder="Contoh: 11"
                                    class="w-32 bg-white border border-slate-200 rounded-xl px-4 py-2.5 text-sm font-extrabold text-slate-800 focus:outline-none focus:border-emerald-600 focus:ring-1 focus:ring-emerald-600">
                                <span class="text-xs font-bold text-slate-500">%</span>
                            </div>
                            <p class="text-[11px] text-slate-400 mt-2 font-medium">Default: 11% (PPN). Rentang valid 0–100.</p>
                        </div>
                        <div class="flex-1">
                            <label for="intercompany-basis-input" class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-2">Dasar Tagihan Antar Entitas</label>
                            <select id="intercompany-basis-input" class="w-full bg-white border border-slate-200 rounded-xl px-3 py-2.5 text-sm font-semibold text-slate-800 focus:outline-none focus:border-emerald-600">
                                <option value="sale_price">Harga jual</option>
                                <option value="hpp">HPP</option>
                            </select>
                            <p class="text-[11px] text-slate-400 mt-2 font-medium"><b>Harga jual</b>: omzet barang milik pemilik batch, ABC menagih/menyetor sebesar harga jual. <b>HPP</b>: omzet barang milik ABC, pemilik batch ditagih sebesar modal (HPP). Hanya berlaku untuk transaksi baru.</p>
                        </div>
                        <div class="flex-1">
                            <label for="service-split-input" class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-2">Pendapatan Jasa</label>
                            <select id="service-split-input" class="w-full bg-white border border-slate-200 rounded-xl px-3 py-2.5 text-sm font-semibold text-slate-800 focus:outline-none focus:border-emerald-600">
                                <option value="equal_owners">Dibagi rata ke 3 pemilik</option>
                                <option value="abc">Tetap di Entitas ABC</option>
                            </select>
                            <p class="text-[11px] text-slate-400 mt-2 font-medium">Jasa bengkel (dan PPN-nya) otomatis dibagi rata ke Misyanto, Biliam, Daniel; uangnya tetap di kas ABC sampai Setoran Tutup Toko. Hanya berlaku untuk transaksi baru.</p>
                        </div>
                        <div class="flex-1">
                            <label for="ni-split-input" class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-2">Omzet Barang Non-Inventaris</label>
                            <select id="ni-split-input" class="w-full bg-white border border-slate-200 rounded-xl px-3 py-2.5 text-sm font-semibold text-slate-800 focus:outline-none focus:border-emerald-600">
                                <option value="per_product">Per barang (ikuti Pemilik di Data Master)</option>
                                <option value="equal_owners">Dibagi rata ke 3 pemilik untuk semua Non-Inventaris (seperti jasa)</option>
                            </select>
                            <p class="text-[11px] text-slate-400 mt-2 font-medium">Pilihan kedua membagi omzet SEMUA barang Non-Inventaris sama besar ke Misyanto, Biliam, Daniel, apa pun Pemilik di Data Master. Berlaku untuk penjualan setelah disimpan; penjualan lama tidak diubah.</p>
                        </div>
                        <div class="flex-1">
                            <label for="pos-default-tax-mode-input" class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-2">Default PPN Bon Kasir (POS)</label>
                            <select id="pos-default-tax-mode-input" class="w-full bg-white border border-slate-200 rounded-xl px-3 py-2.5 text-sm font-semibold text-slate-800 focus:outline-none focus:border-emerald-600">
                                <option value="none">Non PPN</option>
                                <option value="include">Include PPN</option>
                                <option value="exclude">Exclude PPN</option>
                            </select>
                            <p class="text-[11px] text-slate-400 mt-2 font-medium">Pilihan bawaan indikator PPN saat kasir membuka transaksi atau tab order baru. Kasir tetap dapat mengubahnya per bon bila diperlukan.</p>
                        </div>
                        <div class="pb-1">
                            <span class="inline-flex items-center gap-1.5 text-[11px] font-bold text-emerald-700 bg-emerald-50 border border-emerald-200 rounded-full px-3 py-1.5">
                                <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 inline-block"></span>
                                <span id="tax-rate-status">Memuat...</span>
                            </span>
                        </div>
                    </div>
                </div>
            </section>
            <!-- Pengaturan Tier Harga (K39) -->
            <section class="bg-white border border-slate-100 rounded-3xl shadow-sm overflow-hidden" data-tab-panel="tier-harga">
                <div class="p-6 border-b border-slate-100 flex flex-wrap gap-3 justify-between items-center">
                    <div>
                        <h3 class="text-sm font-bold text-slate-800 uppercase tracking-wider">Pengaturan Tier Harga</h3>
                        <p class="text-slate-400 text-[11px] mt-0.5 font-medium">Ubah nama tier dan nonaktifkan tier 2-4 yang tidak dipakai. Tier 1 selalu aktif (harga jual dasar).</p>
                    </div>
                    <button type="button" onclick="savePriceTiers()" class="bg-[#12A26A] hover:bg-[#0e7d51] text-white font-bold py-2 px-3.5 rounded-xl text-xs transition-all cursor-pointer">Simpan Tier</button>
                </div>
                <div class="p-6 space-y-3 max-w-xl">
                    @foreach(\App\Support\PriceTiers::all() as $t)
                    <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                        <span class="w-14 shrink-0 text-[10px] font-bold text-slate-400 uppercase tracking-wider">Tier {{ $t['tier'] }}</span>
                        <input type="text" id="tier-label-{{ $t['tier'] }}" maxlength="30" value="{{ $t['label'] }}"
                            class="flex-1 min-w-[11rem] bg-white border border-slate-200 rounded-xl px-4 py-2.5 text-sm font-semibold text-slate-800 focus:outline-none focus:border-emerald-600">
                        <label class="flex shrink-0 items-center gap-2 text-xs font-bold text-slate-600">
                            <input type="checkbox" id="tier-active-{{ $t['tier'] }}" @checked($t['active']) @disabled($t['tier'] === 1)> Aktif
                        </label>
                    </div>
                    @endforeach
                    <p class="text-[11px] text-slate-400 font-medium">Pelanggan yang tier-nya nonaktif dihargai memakai Tier 1 di kasir. Harga tier nonaktif tetap tersimpan di produk, hanya disembunyikan.</p>
                </div>
            </section>
            <!-- Pengaturan Struk (K57) -->
            @php($rc = \App\Support\ReceiptSettings::all())
            <section class="bg-white border border-slate-100 rounded-3xl shadow-sm overflow-hidden" data-tab-panel="struk">
                <div class="p-6 border-b border-slate-100 flex flex-wrap gap-2 justify-between items-center">
                    <div>
                        <h3 class="text-sm font-bold text-slate-800 uppercase tracking-wider">Pengaturan Struk</h3>
                        <p class="text-slate-400 text-[11px] mt-0.5 font-medium">Ukuran kertas printer thermal dan teks kepala/kaki struk. Printer HPRT TP806 58 mm: lebar isi 48 mm.</p>
                    </div>
                    <div class="flex gap-2">
                        <button type="button" onclick="printReceiptTest()" class="bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold py-2 px-3.5 rounded-xl text-xs transition-all cursor-pointer">Cetak Uji</button>
                        <button type="button" onclick="saveReceiptSettings()" class="bg-[#12A26A] hover:bg-[#0e7d51] text-white font-bold py-2 px-3.5 rounded-xl text-xs transition-all cursor-pointer">Simpan Struk</button>
                    </div>
                </div>
                <div class="p-6 grid grid-cols-2 md:grid-cols-3 gap-4 max-w-3xl">
                    <label class="block"><span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Kertas</span>
                        <select id="rc-preset" onchange="receiptPreset(this.value)" class="mt-1 w-full bg-white border border-slate-200 rounded-xl px-3 py-2 text-sm font-semibold text-slate-800">
                            <option value="58">58 mm</option><option value="80">80 mm</option><option value="custom">Manual</option>
                        </select></label>
                    <label class="block "><span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Lebar kertas (mm)</span>
                        <input type="number" id="rc-paper_width" min="40" max="120" class="mt-1 w-full bg-white border border-slate-200 rounded-xl px-3 py-2 text-sm font-semibold text-slate-800 focus:outline-none focus:border-emerald-600"></label>
                    <label class="block "><span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Lebar isi cetak (mm)</span>
                        <input type="number" id="rc-content_width" min="30" max="120" class="mt-1 w-full bg-white border border-slate-200 rounded-xl px-3 py-2 text-sm font-semibold text-slate-800 focus:outline-none focus:border-emerald-600"></label>
                    <label class="block "><span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Margin kiri (mm)</span>
                        <input type="number" id="rc-margin_left" min="0" max="20" class="mt-1 w-full bg-white border border-slate-200 rounded-xl px-3 py-2 text-sm font-semibold text-slate-800 focus:outline-none focus:border-emerald-600"></label>
                    <label class="block "><span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Margin kanan (mm)</span>
                        <input type="number" id="rc-margin_right" min="0" max="20" class="mt-1 w-full bg-white border border-slate-200 rounded-xl px-3 py-2 text-sm font-semibold text-slate-800 focus:outline-none focus:border-emerald-600"></label>
                    <label class="block "><span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Ukuran huruf (px)</span>
                        <input type="number" id="rc-font_size" min="8" max="18" class="mt-1 w-full bg-white border border-slate-200 rounded-xl px-3 py-2 text-sm font-semibold text-slate-800 focus:outline-none focus:border-emerald-600"></label>
                    <label class="block col-span-2 md:col-span-3"><span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Nama toko</span>
                        <input type="text" id="rc-shop_name" maxlength="60" class="mt-1 w-full bg-white border border-slate-200 rounded-xl px-3 py-2 text-sm font-semibold text-slate-800 focus:outline-none focus:border-emerald-600"></label>
                    <label class="block col-span-2 md:col-span-3"><span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Alamat</span>
                        <textarea id="rc-address" rows="1" maxlength="120" onkeydown="if(event.key==='Enter')event.preventDefault()" class="resize-none [field-sizing:content] break-words mt-1 w-full bg-white border border-slate-200 rounded-xl px-3 py-2 text-sm font-semibold text-slate-800 focus:outline-none focus:border-emerald-600"></textarea></label>
                    <label class="block col-span-2 md:col-span-1"><span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Telepon</span>
                        <input type="text" id="rc-phone" maxlength="40" class="mt-1 w-full min-w-0 bg-white border border-slate-200 rounded-xl px-3 py-2 text-sm font-semibold text-slate-800 focus:outline-none focus:border-emerald-600"></label>
                    <label class="block "><span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Baris bebas 1</span>
                        <input type="text" id="rc-line1" maxlength="60" class="mt-1 w-full bg-white border border-slate-200 rounded-xl px-3 py-2 text-sm font-semibold text-slate-800 focus:outline-none focus:border-emerald-600"></label>
                    <label class="block "><span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Baris bebas 2</span>
                        <input type="text" id="rc-line2" maxlength="60" class="mt-1 w-full bg-white border border-slate-200 rounded-xl px-3 py-2 text-sm font-semibold text-slate-800 focus:outline-none focus:border-emerald-600"></label>
                    <label class="block col-span-2 md:col-span-3"><span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Teks kaki struk</span>
                        <textarea id="rc-footer" rows="1" maxlength="120" onkeydown="if(event.key==='Enter')event.preventDefault()" class="resize-none [field-sizing:content] break-words mt-1 w-full bg-white border border-slate-200 rounded-xl px-3 py-2 text-sm font-semibold text-slate-800 focus:outline-none focus:border-emerald-600"></textarea></label>
                    <p class="col-span-2 md:col-span-3 text-[11px] text-slate-400 font-medium">Lebar isi tidak boleh melebihi lebar kertas. Atur kertas di driver printer Windows ke 58 mm, margin browser "None", skala 100%. Lihat docs/PRINTER-HPRT-TP806.md.</p>
                </div>
            </section>
            <!-- Broadcast Pengumuman System (Revisi #11) -->
            <section class="bg-white border border-slate-100 rounded-3xl shadow-sm overflow-hidden p-6 space-y-6" data-tab-panel="pengumuman">
                <div class="flex flex-wrap gap-3 justify-between items-center border-b border-slate-100 pb-4">
                    <div>
                        <h3 class="text-sm font-bold text-slate-800 uppercase tracking-wider">Broadcast Pengumuman Sistem</h3>
                        <p class="text-slate-400 text-[11px] mt-0.5 font-medium">Kirim pengumuman berjalan ke seluruh layar pengguna (Gudang, Kasir, Staf).</p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <button type="button" id="btn-copy-selected-announcements" onclick="copySelectedAnnouncementRows()" disabled
                            class="px-3.5 py-2 rounded-xl text-xs font-bold border border-slate-200 text-slate-400 cursor-not-allowed transition-all">
                            Salin Baris Terpilih
                        </button>
                        <button onclick="openAnnouncementModal()" class="bg-[#006341] hover:bg-[#005034] text-white font-bold py-2 px-4 rounded-xl text-xs flex items-center gap-1.5 transition-all shadow-md cursor-pointer">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" class="w-4 h-4"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" /></svg>
                            <span>Buat Pengumuman</span>
                        </button>
                    </div>
                </div>
                <div class="overflow-x-auto">
                    <table data-paginate class="w-full min-w-[640px] lg:min-w-0 text-left text-sm text-slate-600" data-editable data-resource="/api/announcements">
                        <thead>
                            <tr class="bg-slate-50 border-b border-slate-100 text-[10px] font-bold text-slate-400 tracking-wider uppercase">
                                <th class="px-3 py-3 w-8" data-readonly><input type="checkbox" id="announcement-select-all" onchange="toggleSelectAllAnnouncementRows(this)"></th>
                                <th class="px-6 py-3" data-field="title" data-type="text">Judul Pengumuman</th>
                                <th class="px-6 py-3" data-field="content" data-type="text">Isi Pesan</th>
                                <!-- target_roles is an ARRAY of role strings, but the inline-select
                                 mechanism (single-value select) cannot emit an array — see BUTUH
                                 FRONTEND in the report. is_active (boolean) is editable below. -->
                                <th class="px-6 py-3" data-readonly>Target Peran</th>
                                <th class="px-6 py-3 text-center" data-field="is_active" data-type="select" data-options="yesNoStatus">Status</th>
                                <th class="px-6 py-3 text-center" data-readonly>Aksi</th>
                            </tr>
                        </thead>
                        <tbody id="announcement-table-body" class="divide-y divide-slate-100">
                            <tr><td colspan="6" class="text-center py-6 text-slate-400 text-xs">Memuat pengumuman...</td></tr>
                        </tbody>
                    </table>
                </div>
            </section>

            <!-- Full Width Section: Permission Matrix (Revisi #5) -->
            <section class="bg-white border border-slate-100 rounded-3xl shadow-sm overflow-hidden" data-tab-panel="hak-akses">
                <div class="p-6 border-b border-slate-100 flex flex-wrap gap-3 justify-between items-center">
                    <div>
                        <h3 class="text-sm font-bold text-slate-800 uppercase tracking-wider">Hak Akses Modul (RBAC Permissions)</h3>
                        <p class="text-slate-400 text-[11px] mt-0.5 font-medium">Atur hak akses halaman dan fungsi modul untuk masing-masing peran (Kasir, Staf Gudang, Pegawai). Peran Super Admin memiliki akses penuh secara otomatis. Pengaturan, Backup, Pengguna, Katalog, Laporan, dan Ubah Harga Modal khusus Super Admin.</p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <button type="button" id="btn-copy-selected-permissions" onclick="copySelectedPermissionRows()" disabled
                            class="px-3.5 py-2 rounded-xl text-xs font-bold border border-slate-200 text-slate-400 cursor-not-allowed transition-all">
                            Salin Baris Terpilih
                        </button>
                        <button onclick="savePermissions()" class="bg-[#12A26A] hover:bg-[#0e7d51] text-white font-bold py-2 px-3.5 rounded-xl text-xs flex items-center gap-1 transition-all cursor-pointer">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" class="w-3.5 h-3.5">
                                <path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5" />
                            </svg>
                            <span>Simpan Hak Akses</span>
                        </button>
                    </div>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[600px] lg:min-w-0 text-left text-sm text-slate-600" data-readonly-table="Matriks izin per-peran memakai checkbox + tombol 'Simpan Hak Akses' batch tersendiri (savePermissions()), bukan click-to-edit -- setiap sel adalah toggle boolean per role x modul, bukan nilai tunggal yang cocok dengan pola click-to-edit satu-sel.">
                        <thead>
                            <tr class="bg-slate-50 border-b border-slate-100 text-[10px] font-bold text-slate-400 tracking-wider uppercase">
                                <th class="px-3 py-4 w-8"><input type="checkbox" id="permission-select-all" onchange="toggleSelectAllPermissionRows(this)"></th>
                                <th class="px-6 py-4">Modul / Fitur</th>
                                <th class="px-6 py-4 text-center">Group</th>
                                <th class="px-6 py-4 text-center">Super Admin</th>
                                <th class="px-6 py-4 text-center">Kasir</th>
                                <th class="px-6 py-4 text-center">Staf Gudang</th>
                                <th class="px-6 py-4 text-center">Pegawai</th>
                            </tr>
                        </thead>
                        <tbody id="permissions-table-body" class="divide-y divide-slate-100 font-medium">
                            <!-- Dynamic Permission Matrix Rows -->
                        </tbody>
                    </table>
                </div>
            </section>

            <!-- Full Width Section: Audit Logs -->
            <section class="bg-white border border-slate-100 rounded-3xl shadow-sm overflow-hidden" data-tab-panel="log-audit">
                <div class="p-6 border-b border-slate-100 flex flex-wrap gap-3 justify-between items-center">
                    <div>
                        <h3 class="text-sm font-bold text-slate-800 uppercase tracking-wider">Log Audit Aktivitas Keamanan</h3>
                        <p class="text-slate-400 text-[11px] mt-0.5 font-medium">Riwayat jejak aktivitas krusial pengguna di sistem. Data bersifat tidak dapat diubah.</p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <button type="button" id="btn-copy-selected-audit" onclick="copySelectedAuditRows()" disabled
                            class="px-3.5 py-2 rounded-xl text-xs font-bold border border-slate-200 text-slate-400 cursor-not-allowed transition-all">
                            Salin Baris Terpilih
                        </button>
                    </div>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[640px] lg:min-w-0 text-left text-sm text-slate-600" data-readonly-table="Log audit bersifat immutable - tidak dapat diedit">
                        <thead>
                            <tr class="bg-slate-50 border-b border-slate-100 text-[10px] font-bold text-slate-400 tracking-wider uppercase">
                                <th class="px-3 py-4 w-8" data-readonly><input type="checkbox" id="audit-select-all" onchange="toggleSelectAllAuditRows(this)" disabled></th>
                                <th class="px-6 py-4" data-readonly>Waktu</th>
                                <th class="px-6 py-4" data-readonly>Pengguna</th>
                                <th class="px-6 py-4" data-readonly>Aksi / Tindakan</th>
                                <th class="px-6 py-4" data-readonly>Detail Catatan</th>
                            </tr>
                        </thead>
                        <tbody id="audit-table-body" class="divide-y divide-slate-100 font-medium">
                            <!-- Dynamic Rows -->
                        </tbody>
                    </table>
                </div>
             </section>

             <!-- Full Width Section: PIN Otorisasi Void (D10) -->
             <section class="bg-white border border-slate-100 rounded-3xl shadow-sm overflow-hidden" data-tab-panel="reset-data">
                 <div class="p-6 border-b border-slate-100">
                     <h3 class="text-sm font-bold text-rose-700 uppercase tracking-wider">Reset Data</h3>
                     <p class="text-slate-400 text-[11px] mt-0.5 font-medium">Menghapus data permanen. Cadangan database dibuat otomatis lebih dulu; jika gagal, tidak ada yang dihapus. Pengguna, hak akses, akun, pengaturan, dan log audit tetap.</p>
                 </div>
                 <div class="p-6 space-y-4 max-w-xl">
                     <label class="flex items-center gap-2 text-xs font-bold text-slate-600"><input type="checkbox" id="reset-people"> Termasuk pelanggan &amp; supplier</label>
                     <label class="flex items-center gap-2 text-xs font-bold text-slate-600"><input type="checkbox" id="reset-products"> Kosongkan produk juga (produk, barcode, bundel, dan data turunannya)</label>
                     <p class="text-[11px] text-slate-400 font-medium">Selalu dikosongkan: penjualan, retur, penerimaan barang, stok, jurnal, biaya, hutang/piutang, pembayaran, gaji, absensi, pengumuman.</p>
                     <input type="text" id="reset-confirm" autocomplete="off" placeholder="Ketik KOSONGKAN"
                         class="w-full bg-white border border-slate-200 rounded-xl px-4 py-2.5 text-sm font-semibold text-slate-800 focus:outline-none focus:border-rose-600">
                     <input type="password" id="reset-password" autocomplete="current-password" placeholder="Password Anda"
                         class="w-full bg-white border border-slate-200 rounded-xl px-4 py-2.5 text-sm font-semibold text-slate-800 focus:outline-none focus:border-rose-600">
                     <button type="button" id="reset-btn" onclick="runDataReset()" class="bg-rose-600 hover:bg-rose-700 text-white font-bold py-2.5 px-4 rounded-xl text-xs transition-all cursor-pointer">Kosongkan Data</button>
                     <div id="reset-result" class="text-xs text-slate-700 space-y-2"></div>
                 </div>
             </section>
             <!-- Riwayat Update: versi terpasang, waktu pemasangan, dan daftar perubahan -->
             @php($riwayatPasang = \Illuminate\Support\Facades\DB::table('app_versions')->orderByDesc('id')->limit(50)->get())
             @php($changelog = require resource_path('data/changelog.php'))
             <section class="bg-white border border-slate-100 rounded-3xl shadow-sm overflow-hidden" data-tab-panel="riwayat-update">
                 <div class="p-6 border-b border-slate-100">
                     <h3 class="text-sm font-bold text-slate-800 uppercase tracking-wider">Riwayat Update</h3>
                     <p class="text-slate-400 text-[11px] mt-0.5 font-medium">Versi terpasang: <span class="font-bold text-slate-700">{{ config('app.version') }}</span></p>
                 </div>
                 <div class="p-6 grid grid-cols-1 lg:grid-cols-2 gap-8">
                     <div>
                         <h4 class="text-xs font-bold text-slate-500 uppercase tracking-wider mb-3">Waktu Dipasang</h4>
                         <table class="w-full text-left text-sm text-slate-600">
                             <thead><tr class="bg-slate-50 text-[10px] font-bold text-slate-400 tracking-wider uppercase"><th class="px-4 py-3">Versi</th><th class="px-4 py-3">Waktu Dipasang</th></tr></thead>
                             <tbody class="divide-y divide-slate-100 font-medium">
                                 @forelse($riwayatPasang as $r)
                                     <tr><td class="px-4 py-3 font-bold text-slate-800">{{ $r->version }}</td><td class="px-4 py-3">{{ \App\Support\Tanggal::fmtJam($r->installed_at) }}</td></tr>
                                 @empty
                                     <tr><td colspan="2" class="px-4 py-6 text-center text-slate-400">Belum ada catatan pemasangan.</td></tr>
                                 @endforelse
                             </tbody>
                         </table>
                     </div>
                     <div class="space-y-5">
                         <h4 class="text-xs font-bold text-slate-500 uppercase tracking-wider">Apa yang Berubah</h4>
                         @foreach($changelog as $rilis)
                             <div>
                                 {{-- K98b: versi build manual berbentuk "v2026.12.04+3"; cocokkan bagian dasarnya dengan changelog --}}
                                 <p class="text-sm font-bold text-slate-800">{{ $rilis['version'] }} <span class="text-[11px] font-medium text-slate-400">{{ \App\Support\Tanggal::fmt($rilis['date']) }}</span>@if($rilis['version'] === \Illuminate\Support\Str::before((string) config('app.version'), '+')) <span class="text-[10px] font-bold text-emerald-700 bg-emerald-50 px-2 py-0.5 rounded-full">Terpasang</span>@endif</p>
                                 <ul class="list-disc pl-5 mt-1 text-xs text-slate-600 space-y-0.5">
                                     @foreach($rilis['items'] as $item)<li>{{ $item }}</li>@endforeach
                                 </ul>
                             </div>
                         @endforeach
                     </div>
                 </div>
             </section>
             <section class="bg-white border border-slate-100 rounded-3xl shadow-sm overflow-hidden" data-tab-panel="pin-void">
                 <div class="p-6 border-b border-slate-100">
                     <div class="flex justify-between items-center">
                         <div>
                             <h3 class="text-sm font-bold text-slate-800 uppercase tracking-wider">PIN Otorisasi Void</h3>
                             <p class="text-slate-400 text-[11px] mt-0.5 font-medium">PIN 4–8 digit untuk otorisasi void transaksi/penjualan. Hanya super admin yang dapat mengaturnya. PIN tidak pernah ditampilkan.</p>
                         </div>
                         <button onclick="saveVoidPin()" class="bg-[#006341] hover:bg-[#005034] text-white font-bold py-2 px-4 rounded-xl text-xs flex items-center gap-1 transition-all shadow-md cursor-pointer">
                             <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" class="w-3.5 h-3.5">
                                 <path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5" />
                             </svg>
                             <span>Simpan PIN</span>
                         </button>
                     </div>
                 </div>
                 <div class="p-6 space-y-6">
                     <div class="bg-slate-50/50 rounded-xl p-4 flex items-center justify-between">
                         <div class="flex items-center gap-3">
                             <span class="w-2 h-2 rounded-full bg-emerald-500 inline-block"></span>
                             <span class="text-xs font-semibold text-slate-600" id="void-pin-status">Status: PIN belum diatur</span>
                         </div>
                     </div>
                     <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                         <div>
                             <label for="pin-current" class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-2">PIN Saat Ini</label>
                             <input type="password" id="pin-current" readonly value="••••••••"
                                 class="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-slate-800 text-sm font-mono focus:outline-none focus:border-emerald-600"
                                 placeholder="PIN tidak pernah ditampilkan">
                         </div>
                         <div class="md:col-span-2 flex items-end gap-4">
                             <div class="flex-1">
                                 <label for="pin-new" class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-2">PIN Baru (4–8 digit)</label>
                                 <input type="password" id="pin-new" inputmode="numeric" pattern="\d{4,8}" maxlength="8"
                                     class="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-slate-800 text-sm font-mono focus:outline-none focus:border-emerald-600"
                                     placeholder="Masukkan PIN baru">
                             </div>
                             <div class="flex-1">
                                 <label for="pin-confirm" class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-2">Konfirmasi PIN Baru</label>
                                 <input type="password" id="pin-confirm" inputmode="numeric" pattern="\d{4,8}" maxlength="8"
                                     class="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-slate-800 text-sm font-mono focus:outline-none focus:border-emerald-600"
                                     placeholder="Ketik ulang PIN baru">
                             </div>
                         </div>
                     </div>
                 </div>
             </section>

         </div>
     <!-- Announcement Modal (Revisi #11) -->
    <div id="announcement-modal" class="hidden fixed inset-0 z-50 bg-slate-900/70 backdrop-blur-sm flex items-center justify-center p-4">
        <div class="w-full max-w-lg bg-white rounded-3xl border border-slate-100 shadow-2xl max-h-[calc(100dvh-2rem)] overflow-y-auto">
            <div class="flex justify-between items-center px-6 py-4 border-b border-slate-100">
                <h4 class="text-sm font-bold text-slate-800" id="announcement-modal-title">Buat Broadcast Pengumuman</h4>
                <button onclick="closeAnnouncementModal()" class="shrink-0 p-1.5 -m-1.5 text-slate-400 hover:text-slate-600 cursor-pointer">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" class="w-5 h-5"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" /></svg>
                </button>
            </div>
            <form onsubmit="saveAnnouncement(event)" class="p-6 space-y-4">
                <input type="hidden" id="edit-announcement-id" value="">
                <div>
                    <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Judul Pengumuman</label>
                    <input type="text" id="anc-title" required placeholder="Misal: Info Operasional Bengkel Libur" class="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm focus:outline-none focus:border-emerald-600">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Isi Pengumuman</label>
                    <textarea id="anc-content" required rows="3" placeholder="Ketik pesan broadcast pengumuman..." class="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm focus:outline-none focus:border-emerald-600"></textarea>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Target Peran (Kosongkan untuk Semua)</label>
                    <div class="grid grid-cols-2 gap-2 text-xs">
                        <label class="flex items-center gap-2 cursor-pointer"><input type="checkbox" name="anc_roles" value="gudang" class="rounded border-slate-300 text-emerald-600"> Gudang</label>
                        <label class="flex items-center gap-2 cursor-pointer"><input type="checkbox" name="anc_roles" value="kasir" class="rounded border-slate-300 text-emerald-600"> Kasir</label>
                        <label class="flex items-center gap-2 cursor-pointer"><input type="checkbox" name="anc_roles" value="pegawai" class="rounded border-slate-300 text-emerald-600"> Pegawai</label>
                        <label class="flex items-center gap-2 cursor-pointer"><input type="checkbox" name="anc_roles" value="super_admin" class="rounded border-slate-300 text-emerald-600"> Super Admin</label>
                    </div>
                </div>
                <div class="flex items-center gap-4 pt-2">
                    <label class="flex items-center gap-2 cursor-pointer text-xs font-semibold text-slate-700">
                        <input type="checkbox" id="anc-active" checked class="rounded border-slate-300 text-emerald-600"> Aktifkan Sekarang
                    </label>
                    <label class="flex items-center gap-2 cursor-pointer text-xs font-semibold text-slate-700">
                        <input type="checkbox" id="anc-pinned" class="rounded border-slate-300 text-emerald-600"> Pin ke Atas
                    </label>
                </div>
                <div class="flex justify-end gap-3 pt-4 border-t border-slate-100">
                    <button type="button" onclick="closeAnnouncementModal()" class="px-4 py-2 border border-slate-200 rounded-xl text-xs font-semibold text-slate-600">Batal</button>
                    <button type="submit" class="px-5 py-2 bg-[#006341] hover:bg-[#005034] text-white font-bold rounded-xl text-xs shadow-md">Kirim Broadcast</button>
                </div>
            </form>
        </div>
    </div>

    </main>

    <!-- User Form Modal -->
    <div id="user-modal" class="hidden fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-sm flex items-center justify-center p-4">
        <div class="w-full max-w-md bg-white rounded-3xl border border-slate-100 shadow-2xl p-6 space-y-6 relative max-h-[calc(100dvh-2rem)] overflow-y-auto animate-in fade-in zoom-in-95 duration-200">
            <div class="flex justify-between items-center border-b border-slate-50 pb-3">
                <h4 class="text-base font-bold text-slate-800" id="modal-title">Tambah Pengguna Baru</h4>
                <button onclick="closeUserModal()" class="shrink-0 p-1.5 -m-1.5 text-slate-400 hover:text-slate-600">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" class="w-5 h-5">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>
            
            <form onsubmit="saveUserAccount(event)" class="space-y-4">
                <input type="hidden" id="edit-user-idx" value="">
                <div>
                    <label for="usr-fullname" class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Nama Lengkap</label>
                    <input type="text" id="usr-fullname" placeholder="Contoh: Rian Hidayat" required
                        class="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-slate-800 text-sm focus:outline-none focus:border-emerald-600 focus:bg-white transition-all">
                </div>
                <div>
                    <label for="usr-username" class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Nama Pengguna (Username)</label>
                    <input type="text" id="usr-username" placeholder="Contoh: rian_bengkel" required
                        class="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-slate-800 text-sm focus:outline-none focus:border-emerald-600 focus:bg-white transition-all">
                </div>
                <div>
                     <label for="usr-password" class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Kata Sandi</label>
                     <input type="password" id="usr-password" placeholder="Min. 6 karakter"
                         class="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-slate-800 text-sm focus:outline-none focus:border-emerald-600 focus:bg-white transition-all">
                </div>
                <div>
                    <label for="usr-role" class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Peran Akses (Role)</label>
                        <select id="usr-role" required onchange="updateEmployeeHint()"
                            class="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-slate-700 text-sm focus:outline-none focus:border-emerald-600 focus:bg-white transition-all">
                            <option value="admin">Super Admin / Owner</option>
                            <option value="kasir">Kasir / Frontdesk</option>
                            <option value="gudang">Staf Gudang</option>
                            <option value="pegawai">Pegawai</option>
                        </select>
                </div>

                <div id="usr-active-wrap" class="hidden">
                    <label class="flex items-center gap-2 text-sm text-slate-700"><input type="checkbox" id="usr-active" checked> Akun aktif (boleh login)</label>
                </div>

                <div>
                    <label for="usr-warehouse" class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Lokasi</label>
                    <select id="usr-warehouse" data-searchable
                        class="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-slate-700 text-sm focus:outline-none focus:border-emerald-600 focus:bg-white transition-all">
                        <option value="">Semua lokasi (tanpa lokasi)</option>
                        @foreach (\App\Models\Warehouse::where('is_active', true)->orderBy('id')->get() as $wh)
                            <option value="{{ $wh->id }}">{{ $wh->name }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="usr-employee" class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Data Pegawai</label>
                    <select id="usr-employee" data-searchable onchange="updateEmployeeHint()"
                        class="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-slate-700 text-sm focus:outline-none focus:border-emerald-600 focus:bg-white transition-all">
                        <option value="">— Tidak ada —</option>
                    </select>
                    <p id="usr-employee-hint" class="hidden mt-2 text-xs text-amber-600">Akun pegawai perlu dihubungkan ke data pegawai agar absensi &amp; kasbon tampil.</p>
                </div>

                <div class="pt-4 border-t border-slate-50 flex justify-end gap-3">
                    <button type="button" onclick="closeUserModal()" class="px-4 py-2 border border-slate-200 hover:border-slate-300 text-slate-600 rounded-xl text-sm font-semibold transition-all">Batal</button>
                    <button type="submit" class="bg-[#006341] hover:bg-[#005034] text-white font-bold py-2 px-5 rounded-xl text-sm shadow-md transition-all">Simpan Akun</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Entity Form Modal (M1-1) -->
    <div id="entity-modal" class="hidden fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-sm flex items-center justify-center p-4">
        <div class="w-full max-w-md bg-white rounded-3xl border border-slate-100 shadow-2xl p-6 space-y-6 relative max-h-[calc(100dvh-2rem)] overflow-y-auto animate-in fade-in zoom-in-95 duration-200">
            <div class="flex justify-between items-center border-b border-slate-50 pb-3">
                <h4 class="text-base font-bold text-slate-800" id="entity-modal-title">Tambah Entitas Baru</h4>
                <button onclick="closeEntityModal()" class="shrink-0 p-1.5 -m-1.5 text-slate-400 hover:text-slate-600">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" class="w-5 h-5">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>

            <form onsubmit="saveEntity(event)" class="space-y-4">
                <input type="hidden" id="edit-entity-idx" value="">
                <div>
                    <label for="entity-name" class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Nama Entitas</label>
                    <input type="text" id="entity-name" placeholder="Contoh: MISYANTO (BILLY MOTOR)" required
                        class="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-slate-800 text-sm focus:outline-none focus:border-emerald-600 focus:bg-white transition-all">
                </div>
                <div id="entity-code-info" class="hidden text-xs text-slate-500">Kode: <span id="entity-code-text" class="font-bold"></span> &middot; Jenis: <span id="entity-kind-text" class="font-bold"></span> (tidak dapat diubah)</div>
                <div>
                    <label for="entity-owner-name" class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Nama Pemilik (Opsional)</label>
                    <input type="text" id="entity-owner-name" placeholder="Contoh: MISYANTO"
                        class="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-slate-800 text-sm focus:outline-none focus:border-emerald-600 focus:bg-white transition-all">
                </div>
                <div>
                    <label for="entity-npwp" class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">NPWP (Opsional)</label>
                    <input type="text" id="entity-npwp" maxlength="32"
                        class="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-slate-800 text-sm focus:outline-none focus:border-emerald-600 focus:bg-white transition-all">
                </div>
                <div>
                    <label for="entity-description" class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Deskripsi (Opsional)</label>
                    <input type="text" id="entity-description" placeholder="Catatan singkat"
                        class="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-slate-800 text-sm focus:outline-none focus:border-emerald-600 focus:bg-white transition-all">
                </div>

                <div>
                    <label class="flex items-center gap-2 text-sm font-semibold text-slate-700 cursor-pointer">
                        <input type="checkbox" id="entity-is-pkp" checked class="w-4 h-4 accent-emerald-600">
                        PKP (memungut PPN)
                    </label>
                    <p class="text-[11px] text-slate-400 mt-1">Hilangkan centang bila entitas ini belum PKP: PPN tidak dipungut atas barang/jasa miliknya.</p>
                </div>

                <div class="pt-4 border-t border-slate-50 flex justify-end gap-3">
                    <button type="button" onclick="closeEntityModal()" class="px-4 py-2 border border-slate-200 hover:border-slate-300 text-slate-600 rounded-xl text-sm font-semibold transition-all">Batal</button>
                    <button type="submit" class="bg-[#006341] hover:bg-[#005034] text-white font-bold py-2 px-5 rounded-xl text-sm shadow-md transition-all">Simpan Entitas</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Warehouse Form Modal -->
    <div id="warehouse-modal" class="hidden fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-sm flex items-center justify-center p-4">
        <div class="w-full max-w-md bg-white rounded-3xl border border-slate-100 shadow-2xl p-6 space-y-6 relative max-h-[calc(100dvh-2rem)] overflow-y-auto">
            <div class="flex justify-between items-center border-b border-slate-50 pb-3">
                <h4 class="text-base font-bold text-slate-800" id="warehouse-modal-title">Tambah Gudang Baru</h4>
                <button type="button" onclick="closeWarehouseModal()" class="shrink-0 p-1.5 -m-1.5 text-slate-400 hover:text-slate-600" aria-label="Tutup">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" class="w-5 h-5">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>
            <form onsubmit="saveWarehouse(event)" class="space-y-4">
                <input type="hidden" id="edit-warehouse-id" value="">
                <div>
                    <label for="warehouse-code" class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Kode</label>
                    <input type="text" id="warehouse-code" placeholder="Contoh: WH-D" maxlength="50" required
                        class="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-slate-800 text-sm focus:outline-none focus:border-emerald-600 focus:bg-white transition-all">
                </div>
                <div>
                    <label for="warehouse-name" class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Nama Gudang</label>
                    <input type="text" id="warehouse-name" maxlength="255" required
                        class="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-slate-800 text-sm focus:outline-none focus:border-emerald-600 focus:bg-white transition-all">
                </div>
                <div>
                    <label for="warehouse-address" class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Alamat (Opsional)</label>
                    <input type="text" id="warehouse-address" maxlength="500"
                        class="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-slate-800 text-sm focus:outline-none focus:border-emerald-600 focus:bg-white transition-all">
                </div>
                <div class="pt-4 border-t border-slate-50 flex justify-end gap-3">
                    <button type="button" onclick="closeWarehouseModal()" class="px-4 py-2 border border-slate-200 hover:border-slate-300 text-slate-600 rounded-xl text-sm font-semibold transition-all">Batal</button>
                    <button type="submit" class="bg-[#006341] hover:bg-[#005034] text-white font-bold py-2 px-5 rounded-xl text-sm shadow-md transition-all">Simpan Gudang</button>
                </div>
            </form>
        </div>
    </div>

    <!-- COA Form Modal (M10) -->
    <div id="coa-modal" class="hidden fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-sm flex items-center justify-center p-4">
        <div class="w-full max-w-md bg-white rounded-3xl border border-slate-100 shadow-2xl p-6 space-y-6 relative max-h-[calc(100dvh-2rem)] overflow-y-auto animate-in fade-in zoom-in-95 duration-200">
            <div class="flex justify-between items-center border-b border-slate-50 pb-3">
                <h4 class="text-base font-bold text-slate-800" id="coa-modal-title">Tambah Akun Baru</h4>
                <button onclick="closeCoaModal()" class="shrink-0 p-1.5 -m-1.5 text-slate-400 hover:text-slate-600">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" class="w-5 h-5">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>

            <form onsubmit="saveCoa(event)" class="space-y-4">
                <input type="hidden" id="edit-coa-idx" value="">
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label for="coa-code" class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Kode Akun</label>
                        <input type="text" id="coa-code" placeholder="Contoh: 1101" required
                            class="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-slate-800 text-sm focus:outline-none focus:border-emerald-600 focus:bg-white transition-all">
                    </div>
                    <div>
                        <label for="coa-type" class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Tipe</label>
                        <select id="coa-type" required
                            class="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-slate-700 text-sm focus:outline-none focus:border-emerald-600 focus:bg-white transition-all">
                            <option value="asset">Asset</option>
                            <option value="liability">Liabilitas</option>
                            <option value="equity">Ekuitas</option>
                            <option value="revenue">Pendapatan (Revenue)</option>
                            <option value="expense">Beban (Expense)</option>
                        </select>
                    </div>
                </div>
                <div>
                    <label for="coa-name" class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Nama Akun</label>
                    <input type="text" id="coa-name" placeholder="Contoh: Kas Tunai" required
                        class="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-slate-800 text-sm focus:outline-none focus:border-emerald-600 focus:bg-white transition-all">
                </div>
                <div>
                    <label for="coa-description" class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Deskripsi (Opsional)</label>
                    <input type="text" id="coa-description" placeholder="Deskripsi akun"
                        class="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-slate-800 text-sm focus:outline-none focus:border-emerald-600 focus:bg-white transition-all">
                </div>
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label for="coa-normal" class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Saldo Normal</label>
                        <select id="coa-normal" required
                            class="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-slate-700 text-sm focus:outline-none focus:border-emerald-600 focus:bg-white transition-all">
                            <option value="debit">Debit</option>
                            <option value="credit">Kredit</option>
                        </select>
                    </div>
                    <div>
                        <label for="coa-entity" class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Entitas</label>
                        <select id="coa-entity" data-searchable
                            class="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-slate-700 text-sm focus:outline-none focus:border-emerald-600 focus:bg-white transition-all">
                            <option value="">Semua Entitas (Shared)</option>
                        </select>
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label for="coa-node-type" class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Hierarki</label>
                        <select id="coa-node-type" onchange="toggleCoaNodeTypeFields()"
                            class="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-slate-700 text-sm focus:outline-none focus:border-emerald-600 focus:bg-white transition-all">
                            <option value="detail">Detail (bisa diposting)</option>
                            <option value="header">Header (induk, tidak diposting)</option>
                        </select>
                    </div>
                    <div>
                        <label for="coa-parent" class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Induk Akun</label>
                        <select id="coa-parent" data-searchable
                            class="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-slate-700 text-sm focus:outline-none focus:border-emerald-600 focus:bg-white transition-all">
                            <option value="">Tanpa Induk (Root)</option>
                        </select>
                    </div>
                </div>
                <div id="coa-cash-bank-wrap" class="flex items-center gap-2">
                    <input type="checkbox" id="coa-cash-bank" class="w-4 h-4 rounded border-slate-300 text-emerald-600 focus:ring-emerald-600">
                    <label for="coa-cash-bank" class="text-xs font-semibold text-slate-600">Tandai sebagai akun Kas/Bank</label>
                </div>

                <div class="pt-4 border-t border-slate-50 flex justify-end gap-3">
                    <button type="button" onclick="closeCoaModal()" class="px-4 py-2 border border-slate-200 hover:border-slate-300 text-slate-600 rounded-xl text-sm font-semibold transition-all">Batal</button>
                    <button type="submit" class="bg-[#006341] hover:bg-[#005034] text-white font-bold py-2 px-5 rounded-xl text-sm shadow-md transition-all">Simpan Akun</button>
                </div>
            </form>
        </div>
    </div>

    <!-- JS Pengaturan & User management -->
    <script src="{{ asset('js/inline-table-tools.js') }}?v={{ filemtime(public_path('js/inline-table-tools.js')) }}"></script>
    <script>
        let users = [];
        let auditLogs = [];
        let allPermissions = [];
        let rolePermissionMap = {
            kasir: [],
            gudang: [],
            pegawai: []
        };

        // Script runs at bottom of body, DOM already ready
        loadUsersData();
        loadEntitiesData();
        loadWarehousesData();
        loadCoaData();
        loadAuditData();
        loadTaxSetting();
        loadVoidPinStatus();
        loadPermissionsData();

        async function loadPermissionsData() {
            try {
                const permsRes = await fetch('/api/permissions');
                if (!permsRes.ok) return;
                allPermissions = await permsRes.json();

                for (let r of ['kasir', 'gudang', 'pegawai']) {
                    const res = await fetch(`/api/roles/${r}/permissions`);
                    if (res.ok) {
                        const data = await res.json();
                        rolePermissionMap[r] = data.permission_ids || [];
                    }
                }
                renderPermissionsTable();
            } catch(e) {
                console.error("Gagal memuat data permissions:", e);
            }
        }

        function renderPermissionsTable() {
            const tbody = document.getElementById("permissions-table-body");
            if (!tbody) return;
            tbody.innerHTML = "";

            if (allPermissions.length === 0) {
                tbody.innerHTML = `<tr><td colspan="7" class="px-6 py-8 text-center text-slate-400 font-medium">Belum ada data permission.</td></tr>`;
                return;
            }

            allPermissions.forEach(perm => {
                const tr = document.createElement("tr");
                tr.className = "hover:bg-slate-50/50 transition-colors";
                tr.dataset.permId = perm.id;

                const isKasir = rolePermissionMap['kasir'].includes(perm.id);
                const isGudang = rolePermissionMap['gudang'].includes(perm.id);
                const isPegawai = rolePermissionMap['pegawai'].includes(perm.id);

                tr.innerHTML = `
                    <td class="px-3 py-4" onclick="event.stopPropagation()"><input type="checkbox" class="permission-row-check" onchange="updateCopySelectedPermissionState()"></td>
                    <td class="px-6 py-4">
                        <span class="text-slate-800 font-bold block text-sm">${perm.label}</span>
                        <span class="text-xs text-slate-500 font-mono font-medium block mt-0.5">${perm.name}</span>
                    </td>
                    <td class="px-6 py-4 text-center">
                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full bg-slate-100 text-slate-700 border border-slate-200 text-xs font-bold">${perm.group || 'Umum'}</span>
                    </td>
                    <td class="px-6 py-4 text-center">
                        <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-100 text-xs font-bold select-none">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" class="w-3.5 h-3.5">
                                <path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5" />
                            </svg>
                            Penuh
                        </span>
                    </td>
                    <td class="px-6 py-4 text-center">
                        <input type="checkbox" onchange="toggleRolePerm('kasir', ${perm.id}, this.checked)" ${isKasir ? 'checked' : ''} class="w-4 h-4 text-emerald-600 rounded border-slate-300 focus:ring-emerald-500 cursor-pointer">
                    </td>
                    <td class="px-6 py-4 text-center">
                        <input type="checkbox" onchange="toggleRolePerm('gudang', ${perm.id}, this.checked)" ${isGudang ? 'checked' : ''} class="w-4 h-4 text-emerald-600 rounded border-slate-300 focus:ring-emerald-500 cursor-pointer">
                    </td>
                    <td class="px-6 py-4 text-center">
                        <input type="checkbox" onchange="toggleRolePerm('pegawai', ${perm.id}, this.checked)" ${isPegawai ? 'checked' : ''} class="w-4 h-4 text-emerald-600 rounded border-slate-300 focus:ring-emerald-500 cursor-pointer">
                    </td>
                `;
                tbody.appendChild(tr);
            });
        }

        // ===== Permission matrix: copy-only. Saving stays via savePermissions()/checkboxes, untouched. =====

        function toggleSelectAllPermissionRows(checkbox) {
            document.querySelectorAll('#permissions-table-body .permission-row-check').forEach(cb => { cb.checked = checkbox.checked; });
            updateCopySelectedPermissionState();
        }

        function updateCopySelectedPermissionState() {
            const checked = document.querySelectorAll('#permissions-table-body .permission-row-check:checked');
            const btn = document.getElementById('btn-copy-selected-permissions');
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

        function copySelectedPermissionRows() {
            const checked = document.querySelectorAll('#permissions-table-body .permission-row-check:checked');
            const ids = Array.from(checked).map(cb => Number(cb.closest('tr').dataset.permId));
            const rows = allPermissions.filter(p => ids.includes(p.id)).map(p => [
                p.label, p.group || 'Umum',
                rolePermissionMap['kasir'].includes(p.id) ? 'Ya' : 'Tidak',
                rolePermissionMap['gudang'].includes(p.id) ? 'Ya' : 'Tidak',
                rolePermissionMap['pegawai'].includes(p.id) ? 'Ya' : 'Tidak',
            ]);
            TableRowTools.copyRowsTSV(
                ['Modul/Fitur', 'Group', 'Kasir', 'Staf Gudang', 'Pegawai'],
                rows
            ).then(() => showToast(`${rows.length} baris disalin (format TSV).`));
        }

        function toggleRolePerm(role, permId, isChecked) {
            if (isChecked) {
                if (!rolePermissionMap[role].includes(permId)) {
                    rolePermissionMap[role].push(permId);
                }
            } else {
                rolePermissionMap[role] = rolePermissionMap[role].filter(id => id !== permId);
            }
        }

        async function savePermissions() {
            const csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
            try {
                for (let r of ['kasir', 'gudang', 'pegawai']) {
                    const res = await fetch(`/api/roles/${r}/permissions`, {
                        method: 'PUT',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': csrfToken,
                            'Accept': 'application/json'
                        },
                        body: JSON.stringify({
                            permission_ids: rolePermissionMap[r]
                        })
                    });
                    if (!res.ok) {
                        const text = await res.text().catch(() => res.statusText);
                        SwalError('Gagal', `Role ${res.status}: ${text}`);
                        return;
                    }
                }
                SwalSuccess('Berhasil', 'Hak akses modul berhasil diperbarui.');
            } catch(e) {
                console.error("Gagal menyimpan hak akses:", e);
                SwalError('Kesalahan', 'Gagal menyimpan hak akses modul.');
            }
        }

        function loadUsersData() {
            fetch('/admin/users')
                .then(res => res.json())
                .then(data => {
                    users = data;
                    renderUsersTable();
                })
                .catch(err => console.error("Gagal memuat data pengguna:", err));
        }

        function loadAuditData() {
            fetch('/audit-logs', { headers: { 'Accept': 'application/json' } })
                .then(res => {
                    if (!res.ok) throw new Error('HTTP ' + res.status);
                    return res.json();
                })
                .then(data => {
                    // API returns paginated: { data: [...], ... }
                    auditLogs = data.data || data;
                    renderAuditTable();
                })
                .catch(err => console.error("Gagal memuat log audit:", err));
        }

        function userRoleBadgeHtml(roleName) {
            if (roleName === 'super_admin') return '<span class="inline-flex items-center px-2.5 py-0.5 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-100 text-xs font-bold">Admin</span>';
            if (roleName === 'kasir') return '<span class="inline-flex items-center px-2.5 py-0.5 rounded-full bg-indigo-50 text-indigo-700 border border-indigo-100 text-xs font-bold">Kasir</span>';
            if (roleName === 'pegawai') return '<span class="inline-flex items-center px-2.5 py-0.5 rounded-full bg-purple-50 text-purple-700 border border-purple-100 text-xs font-bold">Pegawai</span>';
            return '<span class="inline-flex items-center px-2.5 py-0.5 rounded-full bg-amber-50 text-amber-700 border border-amber-100 text-xs font-bold">Gudang</span>';
        }

        function userNameDisplayHtml(u) {
            const escaped = String(u.name).replace(/[<>&]/g, s => ({'<':'&lt;','>':'&gt;','&':'&amp;'}[s]));
            return u.is_active ? escaped : `${escaped} <span class="text-xs font-normal text-rose-500 italic">(Nonaktif)</span>`;
        }

        function renderUsersTable() {
            const tbody = document.getElementById("users-table-body");
            tbody.innerHTML = "";

            users.forEach((u, idx) => {
                const tr = document.createElement("tr");
                tr.className = "hover:bg-slate-50/50 transition-colors";
                tr.dataset.userId = u.id;

                const roleName = u.role && typeof u.role === 'object' ? u.role.name : u.role;
                const roleVal = roleName === 'super_admin' ? 'admin' : roleName;

                const f = 'data-field';
                const actionsHtml = `<div class="flex justify-center gap-3 user-row-actions">
                        <button onclick="editUserAccount(${idx})" class="text-emerald-600 hover:text-emerald-800 hover:underline cursor-pointer max-lg:min-h-8 max-lg:px-2">Ubah</button>
                        <button onclick="deleteUserAccount(${idx})" class="text-rose-600 hover:text-rose-800 hover:underline cursor-pointer max-lg:min-h-8 max-lg:px-2">Hapus</button>
                       </div>`;

                tr.innerHTML = `
                    <td class="px-3 py-4" onclick="event.stopPropagation()"><input type="checkbox" class="user-row-check" onchange="updateCopySelectedUserState()"></td>
                    <td class="px-4 py-4 text-slate-800 font-bold" ${f}="name" data-value="${String(u.name).replace(/"/g, '&quot;')}">${userNameDisplayHtml(u)}</td>
                    <td class="px-4 py-4 text-slate-500 font-mono text-xs font-semibold">${u.username}</td>
                    <td class="px-4 py-4" ${f}="role" data-value="${roleVal}">${userRoleBadgeHtml(roleName)}</td>
                    <td class="px-4 py-4 text-slate-500 text-xs">${u.warehouse_name ? String(u.warehouse_name).replace(/</g, '&lt;') : 'Semua lokasi'}</td>
                    <td class="px-4 py-4 text-slate-500 text-xs">${u.employee_name ? String(u.employee_name).replace(/</g, '&lt;') : '<span class="text-slate-300">-</span>'}</td>
                    <td class="px-4 py-4 text-center">${actionsHtml}</td>
                `;
                tr.dataset.id = u.id;
                tbody.appendChild(tr);
            });

            // Update stats
            const activeUsers = users.filter(u => u.is_active).length;
            document.getElementById("stat-user-count").innerText = `${activeUsers} Akun`;
        }

        // ===== Users: copy selected + inline edit =====

        function toggleSelectAllUserRows(checkbox) {
            document.querySelectorAll('#users-table-body .user-row-check').forEach(cb => { cb.checked = checkbox.checked; });
            updateCopySelectedUserState();
        }

        function updateCopySelectedUserState() {
            const checked = document.querySelectorAll('#users-table-body .user-row-check:checked');
            const btn = document.getElementById('btn-copy-selected-users');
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

        function copySelectedUserRows() {
            const checked = document.querySelectorAll('#users-table-body .user-row-check:checked');
            const ids = Array.from(checked).map(cb => Number(cb.closest('tr').dataset.userId));
            const rows = users.filter(u => ids.includes(u.id)).map(u => {
                const roleName = u.role && typeof u.role === 'object' ? u.role.name : u.role;
                return [u.name, u.username, roleName, u.is_active ? 'Aktif' : 'Nonaktif'];
            });
            TableRowTools.copyRowsTSV(
                ['Nama Lengkap', 'Nama Pengguna', 'Role', 'Status'],
                rows
            ).then(() => showToast(`${rows.length} baris disalin (format TSV).`));
        }

        // UserController::update requires name+role together (both are "required", not
        // "sometimes") -- data-full-record on the table sends every data-field column's
        // current value on every save, not just the one that changed. "admin" in the UI
        // maps to the "super_admin" role name in the DB; the mechanism sends whatever
        // the select option's value is verbatim, so that translation happens server-side
        // (UserController already accepts 'admin' as an alias -- see its role lookup).
        const userRoleOptions = [
            { value: 'admin', label: 'Admin' },
            { value: 'kasir', label: 'Kasir' },
            { value: 'gudang', label: 'Staf Gudang' },
            { value: 'pegawai', label: 'Pegawai' },
        ];
        TableRowTools.setOptions('userRoleOptions', userRoleOptions);

        // Announcement Status (is_active boolean): select maps 1/0 to Aktif/Nonaktif.
        // target_roles is NOT registered as a select option list because it is an array
        // and the single-value inline-select mechanism cannot emit an array (see report).
        const yesNoStatus = [
            { value: '1', label: 'Aktif' },
            { value: '0', label: 'Nonaktif' },
        ];
        TableRowTools.setOptions('yesNoStatus', yesNoStatus);

        document.getElementById('users-table-body').closest('table').addEventListener('trt:saved', (e) => {
            const { recordId, record } = e.detail;
            const idx = users.findIndex(u => u.id == recordId);
            if (idx !== -1 && record) users[idx] = record;
            renderUsersTable();
            loadAuditData();
        });

        function renderAuditTable() {
            const tbody = document.getElementById("audit-table-body");
            tbody.innerHTML = "";

            if (auditLogs.length === 0) {
                tbody.innerHTML = `
                    <tr>
                        <td colspan="5" class="px-6 py-10 text-center text-slate-400 font-medium">Log Audit Kosong</td>
                    </tr>
                `;
                return;
            }

            auditLogs.forEach((log, idx) => {
                const tr = document.createElement("tr");
                tr.className = "hover:bg-slate-50/30 transition-colors";
                tr.dataset.auditIdx = idx;
                tr.dataset.id = log.id;

                const timestamp = log.formatted_timestamp;
                const actor = log.actor_name;
                const details = log.details;

                const actionBadgeMap = {
                    'create': '<span class="inline-flex items-center px-2.5 py-0.5 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-100 text-xs font-bold uppercase">Tambah</span>',
                    'update': '<span class="inline-flex items-center px-2.5 py-0.5 rounded-full bg-indigo-50 text-indigo-700 border border-indigo-100 text-xs font-bold uppercase">Ubah</span>',
                    'delete': '<span class="inline-flex items-center px-2.5 py-0.5 rounded-full bg-rose-50 text-rose-700 border border-rose-100 text-xs font-bold uppercase">Hapus</span>',
                    'login': '<span class="inline-flex items-center px-2.5 py-0.5 rounded-full bg-blue-50 text-blue-700 border border-blue-100 text-xs font-bold uppercase">Masuk</span>',
                    'logout': '<span class="inline-flex items-center px-2.5 py-0.5 rounded-full bg-slate-100 text-slate-700 border border-slate-200 text-xs font-bold uppercase">Keluar</span>',
                };
                const actionBadge = actionBadgeMap[log.action] || `<span class="inline-flex items-center px-2.5 py-0.5 rounded-full bg-slate-100 text-slate-700 border border-slate-200 text-xs font-bold uppercase">${log.action}</span>`;

                // Read-only table: no data-field, no data-editable, no click-to-edit
                tr.innerHTML = `
                    <td class="px-3 py-4"></td>
                    <td class="px-6 py-4 text-slate-500 font-mono text-xs whitespace-nowrap font-medium">${timestamp}</td>
                    <td class="px-6 py-4 font-bold text-slate-800">${actor}</td>
                    <td class="px-6 py-4">${actionBadge}</td>
                    <td class="px-6 py-4 text-slate-600 font-medium text-xs max-w-sm truncate" title="${details}">${details}</td>
                `;
                tbody.appendChild(tr);
            });
        }

        // ===== Audit log: read-only table, no edit capability =====

        function toggleSelectAllAuditRows(checkbox) {
            // Table is read-only, checkboxes disabled
        }

        function updateCopySelectedAuditState() {
            // Table is read-only, copy button stays disabled
        }

        function copySelectedAuditRows() {
            // Table is read-only, copy disabled
        }

        // Isi pilihan "Data Pegawai": pegawai yang belum terhubung + yang sedang terhubung ke akun ini.
        async function fillEmployeeSelect(currentId) {
            const sel = document.getElementById('usr-employee');
            sel.innerHTML = '<option value="">— Tidak ada —</option>';
            try {
                const res = await fetch('/api/employees', { headers: { 'Accept': 'application/json' } });
                if (!res.ok) throw new Error('HTTP ' + res.status);
                (await res.json()).filter(e => !e.user_id || e.id == currentId).forEach(e => {
                    const o = document.createElement('option');
                    o.value = e.id;
                    o.textContent = `${e.name} (${e.position})`;
                    sel.appendChild(o);
                });
            } catch (err) {
                console.error('Gagal memuat data pegawai:', err);
            }
            sel.value = currentId || '';
            updateEmployeeHint();
        }

        function updateEmployeeHint() {
            const show = document.getElementById('usr-role').value === 'pegawai' && !document.getElementById('usr-employee').value;
            document.getElementById('usr-employee-hint').classList.toggle('hidden', !show);
        }

        function openUserModal() {
            document.getElementById("modal-title").innerText = "Tambah Pengguna Baru";
            document.getElementById("edit-user-idx").value = "";
            document.getElementById("usr-fullname").value = "";
            document.getElementById("usr-username").value = "";
            document.getElementById("usr-password").value = "";
            document.getElementById("usr-role").value = "kasir";
            document.getElementById("usr-warehouse").value = "";
            fillEmployeeSelect(null);
            
            document.getElementById("usr-username").removeAttribute("disabled");
            document.getElementById("usr-active-wrap").classList.add("hidden");
            document.getElementById("user-modal").classList.remove("hidden");
        }

        function closeUserModal() {
            document.getElementById("user-modal").classList.add("hidden");
        }

        function saveUserAccount(e) {
            e.preventDefault();
            const fullname = document.getElementById("usr-fullname").value.trim();
            const username = document.getElementById("usr-username").value.trim();
            const password = document.getElementById("usr-password").value;
            const idxVal = document.getElementById("edit-user-idx").value;
            if (idxVal === "" && !password) {
                showToast("Kata sandi harus diisi.");
                return;
            }
            let roleVal = document.getElementById("usr-role").value;
            if (roleVal === 'admin') roleVal = 'super_admin';

            const csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');

            // D10 guard: choosing "Super Admin" requires password confirmation
            const originalRoleVal = roleVal;

            const doSave = (currentPassword) => {
                const payload = {
                    name: fullname,
                };
                if (idxVal === "") {
                    // ADD NEW USER
                    payload.username = username;
                    payload.password = password;
                } else {
                    payload.username = username;
                    // EDIT EXISTING USER
                    const userObj = users[parseInt(idxVal)];
                    if (password) payload.password = password;
                    payload.is_active = document.getElementById('usr-active').checked;
                }
                payload.role = roleVal;
                payload.warehouse_id = document.getElementById('usr-warehouse').value || null;
                payload.employee_id = document.getElementById('usr-employee').value || null;
                if (currentPassword) payload.current_password = currentPassword;

                const url = idxVal === ""
                    ? '/admin/users'
                    : `/admin/users/${users[parseInt(idxVal)].id}`;
                const method = idxVal === "" ? 'POST' : 'PUT';

                fetch(url, {
                    method: method,
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': csrfToken
                    },
                    body: JSON.stringify(payload)
                })
                .then(res => {
                    if (!res.ok) return res.json().then(err => { throw err; });
                    return res.json();
                })
                .then(data => {
                    showToast(idxVal === "" ? "Pengguna baru berhasil ditambahkan!" : "Data pengguna berhasil diperbarui!");
                    closeUserModal();
                    loadUsersData();
                    loadAuditData();
                })
                .catch(err => {
                    let msg = err.message || "Gagal menyimpan pengguna.";
                    if (err.errors) {
                        const firstKey = Object.keys(err.errors)[0];
                        if (firstKey && Array.isArray(err.errors[firstKey]) && err.errors[firstKey].length > 0) {
                            msg = err.errors[firstKey][0];
                        }
                    }
                    showToast(msg, 'error');
                });
            };

            if (roleVal === 'super_admin') {
                // Show confirm modal with password field
                Swal.fire({
                    title: 'Konfirmasi Hak Admin',
                    html: `<p class="text-sm text-slate-600 mb-3">Perubahan ini memberikan hak <strong>Super Admin</strong>. Masukkan kata sandi Anda untuk mengonfirmasi:</p><input type="password" id="swal-current-password" class="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm focus:outline-none focus:border-emerald-600" placeholder="Kata sandi saat ini" autocomplete="current-password">`,
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonText: 'Konfirmasi & Simpan',
                    cancelButtonText: 'Batal',
                    confirmButtonColor: '#006341',
                    customClass: {
                        popup: 'rounded-3xl',
                    },
                    preConfirm: () => {
                        const pwd = document.getElementById('swal-current-password').value;
                        if (!pwd) {
                            Swal.showValidationMessage('Kata sandi harus diisi');
                            return null;
                        }
                        return pwd;
                    }
                }).then((result) => {
                    if (result.isConfirmed) {
                        doSave(result.value);
                    }
                });
            } else {
                doSave();
            }
        }

        function editUserAccount(idx) {
            const u = users[idx];
            document.getElementById("modal-title").innerText = "Ubah Data Pengguna";
            document.getElementById("edit-user-idx").value = idx;
            document.getElementById("usr-fullname").value = u.name;
            document.getElementById("usr-username").value = u.username;
            document.getElementById("usr-password").value = ""; // Don't show password hash
            document.getElementById("usr-role").value = u.role && typeof u.role === 'object' ? (u.role.name === 'super_admin' ? 'admin' : u.role.name) : u.role;

            document.getElementById("usr-warehouse").value = u.warehouse_id || "";
            fillEmployeeSelect(u.employee_id);
            document.getElementById("usr-active").checked = !!u.is_active;
            document.getElementById("usr-active-wrap").classList.remove("hidden");
            document.getElementById("usr-username").removeAttribute("disabled");
            document.getElementById("user-modal").classList.remove("hidden");
        }

        async function deleteUserAccount(idx) {
            const u = users[idx];
            const confirmed = await SwalConfirm('Hapus Akun Permanen?', `Akun "${u.username}" akan dihapus permanen dan tidak bisa dikembalikan.`, 'warning', 'Hapus Permanen', true);
            if (!confirmed) return;

            const csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');

            fetch(`/admin/users/${u.id}`, {
                method: 'DELETE',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken
                }
            })
            .then(res => {
                if (!res.ok) return res.json().then(err => { throw err; });
                return res.json();
            })
            .then(data => {
                showToast("Akun berhasil dihapus permanen.");
                loadUsersData();
                loadAuditData();
            })
            .catch(err => {
                showToast(err.message || "Gagal menghapus pengguna.", 'error');
            });
        }

        // ===== ENTITY MANAGEMENT (M1-1) =====
        let entities = [];

        function loadEntitiesData() {
            fetch('/admin/entities')
                .then(res => res.json())
                .then(data => {
                    entities = data;
                    renderEntityTable();
                    // loadCoaData() and loadEntitiesData() run independently at page
                    // load with no guaranteed order -- re-register here too (cheap,
                    // idempotent) so the COA "Entitas" column's options are complete
                    // regardless of which of the two finishes last.
                    if (typeof registerCoaOptions === 'function' && coaList.length) registerCoaOptions();
                })
                .catch(err => console.error("Gagal memuat data entitas:", err));
        }

        function renderEntityTable() {
            const tbody = document.getElementById("entity-table-body");
            tbody.innerHTML = "";

            entities.forEach((e, idx) => {
                const tr = document.createElement("tr");
                const isLegacy = e.kind === 'legacy';
                const kindLabel = { owner: 'Pemilik', shared: 'Bersama', opening: 'Saldo Awal', legacy: 'Lama (gudang)' }[e.kind] || e.kind;
                tr.className = "hover:bg-slate-50/50 transition-colors" + (isLegacy ? " bg-slate-50 text-slate-400 opacity-60" : "");
                tr.dataset.entityId = e.id;
                tr.dataset.id = e.id;

                const statusBadge = e.is_active
                    ? '<span class="inline-flex items-center px-2.5 py-0.5 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-100 text-xs font-bold">Aktif</span>'
                    : '<span class="inline-flex items-center px-2.5 py-0.5 rounded-full bg-rose-50 text-rose-700 border border-rose-100 text-xs font-bold">Nonaktif</span>';

                tr.innerHTML = `
                    <td class="px-3 py-4" onclick="event.stopPropagation()"><input type="checkbox" class="entity-row-check" onchange="updateCopySelectedEntityState()"></td>
                    <td class="px-6 py-4 text-xs font-bold text-slate-500">${e.code || '-'}</td>
                    <td class="px-6 py-4 text-slate-800 font-bold" data-field="name">${e.name}</td>
                    <td class="px-6 py-4 text-slate-500 text-xs" data-field="owner_name" data-value="${(e.owner_name || '').replace(/"/g, '&quot;')}">${e.owner_name || '-'}</td>
                    <td class="px-6 py-4 text-slate-500 text-xs" data-field="npwp" data-value="${(e.npwp || '').replace(/"/g, '&quot;')}">${e.npwp || '-'}</td>
                    <td class="px-6 py-4 text-slate-500 text-xs min-w-[12rem]" data-field="description" data-value="${(e.description || '').replace(/"/g, '&quot;')}">${e.description || '-'}</td>
                    <td class="px-6 py-4 text-center text-xs font-bold">${kindLabel}</td>
                    <td class="px-6 py-4 text-center text-xs font-bold">${isLegacy ? '-' : (e.is_pkp === false ? '<span class="text-amber-600">Non-PKP</span>' : '<span class="text-emerald-700">PKP</span>')}</td>
                    <td class="px-6 py-4 text-center">${statusBadge}</td>
                    <td class="px-6 py-4 text-center">
                        <div class="flex justify-center gap-3 entity-row-actions">
                            <button onclick="editEntity(${idx})" class="text-emerald-600 hover:text-emerald-800 hover:underline cursor-pointer max-lg:min-h-8 max-lg:px-2">Ubah</button>
                            ${(e.kind === 'shared' || e.kind === 'opening') ? '' : `<button onclick="deactivateEntity(${idx})" class="text-rose-600 hover:text-rose-800 hover:underline cursor-pointer max-lg:min-h-8 max-lg:px-2">Nonaktifkan</button>`}
                        </div>
                    </td>
                `;
                tbody.appendChild(tr);
            });
        }

        // ===== Entitas: copy selected + inline edit =====
        // BATASAN: hanya name/owner_name/npwp/description/is_active -- kind & code tidak boleh diubah.

        function toggleSelectAllEntityRows(checkbox) {
            document.querySelectorAll('#entity-table-body .entity-row-check').forEach(cb => { cb.checked = checkbox.checked; });
            updateCopySelectedEntityState();
        }

        function updateCopySelectedEntityState() {
            const checked = document.querySelectorAll('#entity-table-body .entity-row-check:checked');
            const btn = document.getElementById('btn-copy-selected-entities');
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

        function copySelectedEntityRows() {
            const checked = document.querySelectorAll('#entity-table-body .entity-row-check:checked');
            const ids = Array.from(checked).map(cb => Number(cb.closest('tr').dataset.entityId));
            const rows = entities.filter(e => ids.includes(e.id)).map(e => [e.code || '', e.name, e.owner_name || '', e.npwp || '', e.description || '', e.is_active ? 'Aktif' : 'Nonaktif']);
            TableRowTools.copyRowsTSV(
                ['Kode', 'Nama Entitas', 'Pemilik', 'NPWP', 'Deskripsi', 'Status'],
                rows
            ).then(() => showToast(`${rows.length} baris disalin (format TSV).`));
        }

        // EntityController::update requires 'name' -- data-full-record on the table
        // sends name+owner_name+npwp+description together on every save (is_active is deliberately not
        // a data-field, so it's never part of the payload and stays untouched).
        document.getElementById('entity-table-body').closest('table').addEventListener('trt:saved', (e) => {
            const { recordId, record } = e.detail;
            const idx = entities.findIndex(x => x.id == recordId);
            if (idx !== -1 && record) entities[idx] = record;
            renderEntityTable();
        });

        function openEntityModal() {
            document.getElementById("entity-modal-title").innerText = "Tambah Entitas Baru";
            document.getElementById("edit-entity-idx").value = "";
            document.getElementById("entity-name").value = "";
            document.getElementById("entity-owner-name").value = "";
            document.getElementById("entity-npwp").value = "";
            document.getElementById("entity-description").value = "";
            document.getElementById("entity-is-pkp").checked = true;
            document.getElementById("entity-code-info").classList.add("hidden");
            document.getElementById("entity-modal").classList.remove("hidden");
        }

        function closeEntityModal() {
            document.getElementById("entity-modal").classList.add("hidden");
        }

        function saveEntity(e) {
            e.preventDefault();
            const name = document.getElementById("entity-name").value.trim();
            const description = document.getElementById("entity-description").value.trim();
            const owner_name = document.getElementById("entity-owner-name").value.trim();
            const npwp = document.getElementById("entity-npwp").value.trim();
            const is_pkp = document.getElementById("entity-is-pkp").checked;
            const idxVal = document.getElementById("edit-entity-idx").value;
            const csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');

            if (idxVal === "") {
                // CREATE
                fetch('/admin/entities', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': csrfToken
                    },
                    body: JSON.stringify({ name, owner_name, npwp, description, is_pkp })
                })
                .then(res => {
                    if (!res.ok) return res.json().then(err => { throw err; });
                    return res.json();
                })
                .then(() => {
                    showToast("Entitas baru berhasil ditambahkan!");
                    closeEntityModal();
                    loadEntitiesData();
                    loadAuditData();
                })
                .catch(err => {
                    const msg = err.errors?.name?.[0] || err.message || "Gagal menambahkan entitas.";
                    showToast(msg);
                });
            } else {
                // UPDATE
                const idx = parseInt(idxVal);
                const entity = entities[idx];

                fetch(`/admin/entities/${entity.id}`, {
                    method: 'PUT',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': csrfToken
                    },
                    body: JSON.stringify({ name, owner_name, npwp, description, is_active: entity.is_active, is_pkp })
                })
                .then(res => {
                    if (!res.ok) return res.json().then(err => { throw err; });
                    return res.json();
                })
                .then(() => {
                    showToast("Data entitas berhasil diperbarui!");
                    closeEntityModal();
                    loadEntitiesData();
                    loadAuditData();
                })
                .catch(err => {
                    const msg = err.errors?.name?.[0] || err.message || "Gagal memperbarui entitas.";
                    showToast(msg);
                });
            }
        }

        function editEntity(idx) {
            const e = entities[idx];
            document.getElementById("entity-modal-title").innerText = "Ubah Data Entitas";
            document.getElementById("edit-entity-idx").value = idx;
            document.getElementById("entity-name").value = e.name;
            document.getElementById("entity-owner-name").value = e.owner_name || "";
            document.getElementById("entity-npwp").value = e.npwp || "";
            document.getElementById("entity-code-text").innerText = e.code || "-";
            document.getElementById("entity-kind-text").innerText = e.kind;
            document.getElementById("entity-code-info").classList.remove("hidden");
            document.getElementById("entity-description").value = e.description || "";
            document.getElementById("entity-is-pkp").checked = e.is_pkp !== false;
            document.getElementById("entity-modal").classList.remove("hidden");
        }

        async function deactivateEntity(idx) {
            const e = entities[idx];
            if (!e.is_active) {
                showToast("Entitas sudah nonaktif.");
                return;
            }
            const confirmed = await SwalConfirm('Nonaktifkan Entitas?', `Entitas "${e.name}" akan dinonaktifkan. Entitas nonaktif tidak dapat digunakan untuk transaksi baru.`, 'warning', 'Nonaktifkan', true);
            if (!confirmed) return;

            const csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');

            fetch(`/admin/entities/${e.id}`, {
                method: 'DELETE',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken
                }
            })
            .then(res => {
                if (!res.ok) return res.json().then(err => { throw err; });
                return res.json();
            })
            .then(() => {
                showToast("Entitas berhasil dinonaktifkan.");
                loadEntitiesData();
                loadAuditData();
            })
            .catch(err => {
                showToast(err.message || "Gagal menonaktifkan entitas.");
            });
        }

        // ===== WAREHOUSE MANAGEMENT (lokasi fisik, via /api/warehouses) =====
        let warehouses = [];
        const whHeaders = () => ({ 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content') });
        const whEsc = (v) => String(v ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/"/g, '&quot;');

        function loadWarehousesData() {
            fetch('/api/warehouses', { headers: { 'Accept': 'application/json' } })
                .then(res => res.json())
                .then(data => { warehouses = data; renderWarehouseTable(); })
                .catch(err => console.error("Gagal memuat data gudang:", err));
        }

        function renderWarehouseTable() {
            const tbody = document.getElementById("warehouse-table-body");
            tbody.innerHTML = warehouses.map((w, idx) => `
                <tr class="hover:bg-slate-50/50 transition-colors${w.is_active ? '' : ' text-slate-400'}">
                    <td class="px-6 py-4 text-xs font-bold text-slate-500">${whEsc(w.code)}</td>
                    <td class="px-6 py-4 text-slate-800 font-bold">${whEsc(w.name)}</td>
                    <td class="px-6 py-4 text-slate-500 text-xs">${whEsc(w.address) || '-'}</td>
                    <td class="px-6 py-4 text-center">${w.is_active
                        ? '<span class="inline-flex items-center px-2.5 py-0.5 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-100 text-xs font-bold">Aktif</span>'
                        : '<span class="inline-flex items-center px-2.5 py-0.5 rounded-full bg-rose-50 text-rose-700 border border-rose-100 text-xs font-bold">Nonaktif</span>'}</td>
                    <td class="px-6 py-4 text-center">
                        <div class="flex justify-center gap-3">
                            <button type="button" onclick="editWarehouse(${idx})" class="text-emerald-600 hover:text-emerald-800 hover:underline cursor-pointer max-lg:min-h-8 max-lg:px-2">Ubah</button>
                            <button type="button" onclick="toggleWarehouse(${idx})" class="${w.is_active ? 'text-rose-600 hover:text-rose-800' : 'text-emerald-600 hover:text-emerald-800'} hover:underline cursor-pointer max-lg:min-h-8 max-lg:px-2">${w.is_active ? 'Nonaktifkan' : 'Aktifkan'}</button>
                        </div>
                    </td>
                </tr>`).join('');
        }

        function openWarehouseModal() {
            document.getElementById("warehouse-modal-title").innerText = "Tambah Gudang Baru";
            document.getElementById("edit-warehouse-id").value = "";
            ["code", "name", "address"].forEach(f => { document.getElementById("warehouse-" + f).value = ""; });
            document.getElementById("warehouse-modal").classList.remove("hidden");
        }

        function closeWarehouseModal() {
            document.getElementById("warehouse-modal").classList.add("hidden");
        }

        function editWarehouse(idx) {
            const w = warehouses[idx];
            document.getElementById("warehouse-modal-title").innerText = "Ubah Data Gudang";
            document.getElementById("edit-warehouse-id").value = w.id;
            document.getElementById("warehouse-code").value = w.code || "";
            document.getElementById("warehouse-name").value = w.name || "";
            document.getElementById("warehouse-address").value = w.address || "";
            document.getElementById("warehouse-modal").classList.remove("hidden");
        }

        function sendWarehouse(url, method, body, okMsg) {
            return fetch(url, { method, headers: whHeaders(), body: JSON.stringify(body) })
                .then(res => res.json().then(data => {
                    if (!res.ok) throw new Error(data.errors ? Object.values(data.errors)[0][0] : (data.message || "Gagal menyimpan gudang."));
                    return data;
                }))
                .then(() => { showToast(okMsg); closeWarehouseModal(); loadWarehousesData(); })
                .catch(err => showToast(err.message || "Gagal menyimpan gudang.", 'error'));
        }

        function saveWarehouse(event) {
            event.preventDefault();
            const id = document.getElementById("edit-warehouse-id").value;
            const body = {
                code: document.getElementById("warehouse-code").value.trim(),
                name: document.getElementById("warehouse-name").value.trim(),
                address: document.getElementById("warehouse-address").value.trim() || null,
            };
            if (id) return sendWarehouse(`/api/warehouses/${id}`, 'PUT', body, "Gudang berhasil diperbarui!");
            return sendWarehouse('/api/warehouses', 'POST', { ...body, is_active: true }, "Gudang berhasil ditambahkan!");
        }

        async function toggleWarehouse(idx) {
            const w = warehouses[idx];
            if (w.is_active) {
                const ok = await SwalConfirm('Nonaktifkan Gudang?', `Gudang "${w.name}" tidak akan muncul lagi di pilihan gudang. Stok yang ada tetap tercatat.`, 'warning', 'Nonaktifkan', true);
                if (!ok) return;
            }
            sendWarehouse(`/api/warehouses/${w.id}`, 'PUT', { is_active: !w.is_active }, w.is_active ? "Gudang dinonaktifkan." : "Gudang diaktifkan.");
        }

        // ===== COA MANAGEMENT (M10) =====
        let coaList = [];

        function loadCoaData() {
            fetch('/api/accounting/accounts/all')
                .then(res => res.json())
                .then(data => {
                    coaList = data.accounts || [];
                    registerCoaOptions();
                    renderCoaTable();
                })
                .catch(err => console.error("Gagal memuat COA:", err));
        }

        TableRowTools.setOptions('coaNodeTypes', [
            { value: 'header', label: 'Header (H)' },
            { value: 'detail', label: 'Detail (D)' },
        ]);
        TableRowTools.setOptions('coaAccountTypes', [
            { value: 'asset', label: 'Asset' },
            { value: 'liability', label: 'Liabilitas' },
            { value: 'equity', label: 'Ekuitas' },
            { value: 'revenue', label: 'Revenue' },
            { value: 'expense', label: 'Expense' },
        ]);
        TableRowTools.setOptions('coaNormalBalances', [
            { value: 'debit', label: 'Debit' },
            { value: 'credit', label: 'Kredit' },
        ]);
        TableRowTools.setOptions('coaYesNo', [
            { value: '0', label: 'Tidak' },
            { value: '1', label: 'Ya' },
        ]);
        TableRowTools.setOptions('coaActiveStatus', [
            { value: '1', label: 'Aktif' },
            { value: '0', label: 'Nonaktif' },
        ]);

        function registerCoaOptions() {
            // parent_id options: every header account, PLUS this list intentionally
            // includes an account that would create a cycle/self-parent if picked --
            // the server (AccountingController::updateAccount, see detectParentCycle())
            // is what actually rejects that, not this dropdown. Keeping the option list
            // simple (no per-row filtering) matches this mechanism's design: the UI stays
            // generic, the server enforces correctness and returns a clear error.
            const parentOptions = [{ value: '', label: 'Tanpa Induk (Root)' }].concat(
                coaList.filter(a => a.node_type === 'header').map(a => ({ value: a.id, label: `${a.code} — ${a.name}` }))
            );
            TableRowTools.setOptions('coaParentAccounts', parentOptions);

            const entityOptions = [{ value: '', label: 'Shared (Semua Entitas)' }].concat(
                entities.map(e => ({ value: e.id, label: e.name }))
            );
            TableRowTools.setOptions('coaEntities', entityOptions);
        }

        function coaDepth(account, byId, guard = 0) {
            if (!account.parent_id || guard > 10) return 0;
            const parent = byId.get(account.parent_id);
            if (!parent) return 0;
            return 1 + coaDepth(parent, byId, guard + 1);
        }

        function renderCoaTable() {
            const tbody = document.getElementById("coa-table-body");
            if (!tbody) return;
            tbody.innerHTML = "";

            const groupFilter = document.getElementById("coa-group-filter")?.value || "";
            const byId = new Map(coaList.map(a => [a.id, a]));

            coaList.forEach((a, idx) => {
                if (groupFilter && String(a.group_code ?? '') !== groupFilter) return;

                const tr = document.createElement("tr");
                tr.className = "hover:bg-slate-50/50 transition-colors";
                tr.dataset.id = a.id;
                tr.dataset.coaIdx = idx;

                const typeBadge = {
                    'asset': '<span class="px-2 py-0.5 rounded bg-blue-50 text-blue-700 border border-blue-100 text-[10px] font-bold">Asset</span>',
                    'liability': '<span class="px-2 py-0.5 rounded bg-orange-50 text-orange-700 border border-orange-100 text-[10px] font-bold">Liabilitas</span>',
                    'equity': '<span class="px-2 py-0.5 rounded bg-indigo-50 text-indigo-700 border border-indigo-100 text-[10px] font-bold">Ekuitas</span>',
                    'revenue': '<span class="px-2 py-0.5 rounded bg-emerald-50 text-emerald-700 border border-emerald-100 text-[10px] font-bold">Revenue</span>',
                    'expense': '<span class="px-2 py-0.5 rounded bg-rose-50 text-rose-700 border border-rose-100 text-[10px] font-bold">Expense</span>',
                }[a.type] || a.type;

                const nodeBadge = a.node_type === 'header'
                    ? '<span class="px-1.5 py-0.5 rounded bg-slate-100 text-slate-600 border border-slate-200 text-[10px] font-bold">H</span>'
                    : '<span class="px-1.5 py-0.5 rounded bg-sky-50 text-sky-700 border border-sky-100 text-[10px] font-bold">D</span>';
                const cashBankBadge = a.is_cash_bank
                    ? ' <span class="px-1.5 py-0.5 rounded bg-amber-50 text-amber-700 border border-amber-100 text-[10px] font-bold align-middle">Kas/Bank</span>'
                    : '';

                const normalBadge = a.normal_balance === 'debit'
                    ? '<span class="text-rose-600 font-bold text-xs">Debit</span>'
                    : '<span class="text-emerald-600 font-bold text-xs">Kredit</span>';

                const entityName = a.entity ? a.entity.name : '<span class="text-slate-400 italic text-xs">Shared</span>';
                const isActive = a.is_active !== false;

                const statusBadge = isActive
                    ? '<span class="inline-flex items-center px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-100 text-[10px] font-bold">Aktif</span>'
                    : '<span class="inline-flex items-center px-2 py-0.5 rounded-full bg-rose-50 text-rose-700 border border-rose-100 text-[10px] font-bold">Nonaktif</span>';

                const actionsHtml = isActive
                    ? `<div class="flex justify-center gap-3 coa-row-actions">
                        <button onclick="editCoa(${idx})" class="text-emerald-600 hover:text-emerald-800 hover:underline cursor-pointer max-lg:min-h-8 max-lg:px-2">Ubah</button>
                        <button onclick="deactivateCoa(${idx})" class="text-rose-600 hover:text-rose-800 hover:underline cursor-pointer max-lg:min-h-8 max-lg:px-2">Nonaktifkan</button>
                       </div>`
                    : '<span class="text-slate-400 italic text-xs">Nonaktif</span>';

                const depth = coaDepth(a, byId);
                const indent = depth > 0 ? `<span class="inline-block" style="width:${depth * 16}px"></span>` : '';
                const nameWeight = a.node_type === 'header' ? 'font-extrabold text-slate-900' : 'font-bold text-slate-800';
                const parentAccount = a.parent_id ? byId.get(a.parent_id) : null;
                const parentLabel = parentAccount ? `${parentAccount.code} — ${parentAccount.name}` : '<span class="text-slate-400 italic text-xs">Tanpa Induk</span>';

                tr.innerHTML = `
                    <td class="px-3 py-4" onclick="event.stopPropagation()"><input type="checkbox" class="coa-row-check" onchange="updateCopySelectedCoaState()"></td>
                    <td class="px-6 py-4 text-xs font-mono font-bold text-slate-600" data-field="code">${a.code}</td>
                    <td class="px-6 py-4 ${nameWeight}" data-field="name">${indent}${a.name}</td>
                    <td class="px-6 py-4 text-center" data-field="node_type" data-value="${a.node_type}">${nodeBadge}</td>
                    <td class="px-6 py-4" data-field="type" data-value="${a.type}">${typeBadge}</td>
                    <td class="px-6 py-4 text-center" data-field="normal_balance" data-value="${a.normal_balance}">${normalBadge}</td>
                    <td class="px-6 py-4 text-xs" data-field="parent_id" data-value="${a.parent_id || ''}">${parentLabel}</td>
                    <td class="px-6 py-4 text-center text-xs" data-field="entity_id" data-value="${a.entity_id || ''}">${entityName}</td>
                    <td class="px-6 py-4 text-center text-xs" data-field="is_cash_bank" data-value="${a.is_cash_bank ? '1' : '0'}">${a.is_cash_bank ? 'Ya' : 'Tidak'}${cashBankBadge}</td>
                    <td class="px-6 py-4 text-xs" data-field="currency" data-value="${a.currency || ''}">${a.currency || '-'}</td>
                    <td class="px-6 py-4 text-center" data-field="is_active" data-value="${isActive ? '1' : '0'}">${statusBadge}</td>
                    <td class="px-6 py-4 text-center">${actionsHtml}</td>
                `;
                tbody.appendChild(tr);
            });
        }

        // ===== COA: SEMUA kolom bisa diedit lewat mekanisme global (lihat atribut
        // data-editable pada tabel di atas) -- code/node_type/tipe/saldo normal/induk/entitas/kas-bank/
        // mata uang/status. Guard hierarki (siklus, header-berisi-anak-jadi-detail,
        // kode unik per entitas) ada di server (AccountingController::updateAccount +
        // detectParentCycle()), BUKAN di sini -- lihat commit terpisah untuk guard+test.
        // Satu listener trt:saved menyegarkan seluruh baris dari `coaList` supaya badge
        // warna, indentasi hierarki, dan label induk/entitas ikut benar tanpa perlu
        // formatDisplay per kolom.

        document.getElementById('coa-table-body').closest('table').addEventListener('trt:saved', (e) => {
            const idx = coaList.findIndex(a => a.id == e.detail.recordId);
            if (idx !== -1 && e.detail.record) coaList[idx] = e.detail.record;
            registerCoaOptions();
            renderCoaTable();
        });

        function toggleSelectAllCoaRows(checkbox) {
            document.querySelectorAll('#coa-table-body .coa-row-check').forEach(cb => { cb.checked = checkbox.checked; });
            updateCopySelectedCoaState();
        }

        function updateCopySelectedCoaState() {
            const checked = document.querySelectorAll('#coa-table-body .coa-row-check:checked');
            const btn = document.getElementById('btn-copy-selected-coa');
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

        function copySelectedCoaRows() {
            const checked = document.querySelectorAll('#coa-table-body .coa-row-check:checked');
            const ids = Array.from(checked).map(cb => Number(cb.closest('tr').dataset.id));
            const byId = new Map(coaList.map(a => [a.id, a]));
            const rows = coaList.filter(a => ids.includes(a.id)).map(a => {
                const parent = a.parent_id ? byId.get(a.parent_id) : null;
                return [
                    a.code, a.name, a.node_type === 'header' ? 'H' : 'D', a.type, a.normal_balance,
                    parent ? `${parent.code} — ${parent.name}` : '', a.entity ? a.entity.name : 'Shared',
                    a.is_cash_bank ? 'Ya' : 'Tidak', a.currency || '', (a.is_active !== false) ? 'Aktif' : 'Nonaktif',
                ];
            });
            TableRowTools.copyRowsTSV(
                ['Kode', 'Nama Akun', 'H/D', 'Tipe', 'Saldo Normal', 'Induk', 'Entitas', 'Kas/Bank', 'Mata Uang', 'Status'],
                rows
            ).then(() => showToast(`${rows.length} baris disalin (format TSV).`));
        }


        function toggleCoaNodeTypeFields() {
            const isHeader = document.getElementById("coa-node-type").value === "header";
            const cashBankWrap = document.getElementById("coa-cash-bank-wrap");
            const cashBankInput = document.getElementById("coa-cash-bank");
            cashBankWrap.classList.toggle("hidden", isHeader);
            if (isHeader) cashBankInput.checked = false;
        }

        function populateCoaParentSelect(selectedParentId, excludeId) {
            const parentSel = document.getElementById("coa-parent");
            parentSel.innerHTML = '<option value="">Tanpa Induk (Root)</option>';
            coaList
                .filter(a => a.node_type === 'header' && a.id !== excludeId)
                .forEach(a => {
                    const opt = document.createElement('option');
                    opt.value = a.id;
                    opt.textContent = `${a.code} — ${a.name}`;
                    if (selectedParentId && Number(selectedParentId) === a.id) opt.selected = true;
                    parentSel.appendChild(opt);
                });
        }

        function openCoaModal() {
            document.getElementById("coa-modal-title").innerText = "Tambah Akun Baru";
            document.getElementById("edit-coa-idx").value = "";
            document.getElementById("coa-code").value = "";
            document.getElementById("coa-name").value = "";
            document.getElementById("coa-description").value = "";
            document.getElementById("coa-type").value = "asset";
            document.getElementById("coa-normal").value = "debit";
            document.getElementById("coa-node-type").value = "detail";
            document.getElementById("coa-cash-bank").checked = false;
            populateCoaParentSelect(null, null);
            toggleCoaNodeTypeFields();

            // Populate entity dropdown
            const entitySel = document.getElementById("coa-entity");
            const currentVal = entitySel.value;
            entitySel.innerHTML = '<option value="">Semua Entitas (Shared)</option>';
            if (typeof entities !== 'undefined' && Array.isArray(entities)) {
                entities.forEach(e => {
                    const opt = document.createElement('option');
                    opt.value = e.id;
                    opt.textContent = e.name;
                    entitySel.appendChild(opt);
                });
            }
            if (currentVal) entitySel.value = currentVal;

            document.getElementById("coa-modal").classList.remove("hidden");
        }

        function closeCoaModal() {
            document.getElementById("coa-modal").classList.add("hidden");
        }

        function saveCoa(e) {
            e.preventDefault();
            const code = document.getElementById("coa-code").value.trim();
            const name = document.getElementById("coa-name").value.trim();
            const description = document.getElementById("coa-description").value.trim();
            const type = document.getElementById("coa-type").value;
            const normalBalance = document.getElementById("coa-normal").value;
            const entityId = document.getElementById("coa-entity").value || null;
            const nodeType = document.getElementById("coa-node-type").value;
            const parentId = document.getElementById("coa-parent").value || null;
            const isCashBank = document.getElementById("coa-cash-bank").checked;
            const idxVal = document.getElementById("edit-coa-idx").value;
            const csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');

            const payload = {
                code, name, description, type, normal_balance: normalBalance, entity_id: entityId,
                node_type: nodeType, parent_id: parentId, is_cash_bank: isCashBank,
            };

            if (idxVal === "") {
                // CREATE
                fetch('/api/accounting/accounts', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken },
                    body: JSON.stringify(payload)
                })
                .then(res => {
                    if (!res.ok) return res.json().then(err => { throw err; });
                    return res.json();
                })
                .then(() => {
                    showToast("Akun baru berhasil ditambahkan!");
                    closeCoaModal();
                    loadCoaData();
                })
                .catch(err => {
                    const msg = err.errors?.code?.[0] || err.errors?.name?.[0] || err.message || "Gagal menambahkan akun.";
                    showToast(msg);
                });
            } else {
                // UPDATE
                const idx = parseInt(idxVal);
                const account = coaList[idx];

                fetch(`/api/accounting/accounts/${account.id}`, {
                    method: 'PUT',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken },
                    body: JSON.stringify(payload)
                })
                .then(res => {
                    if (!res.ok) return res.json().then(err => { throw err; });
                    return res.json();
                })
                .then(() => {
                    showToast("Akun berhasil diperbarui!");
                    closeCoaModal();
                    loadCoaData();
                })
                .catch(err => {
                    const msg = err.errors?.code?.[0] || err.errors?.name?.[0] || err.message || "Gagal memperbarui akun.";
                    showToast(msg);
                });
            }
        }

        function editCoa(idx) {
            const a = coaList[idx];
            document.getElementById("coa-modal-title").innerText = "Ubah Akun";
            document.getElementById("edit-coa-idx").value = idx;
            document.getElementById("coa-code").value = a.code;
            document.getElementById("coa-name").value = a.name;
            document.getElementById("coa-description").value = a.description || "";
            document.getElementById("coa-type").value = a.type;
            document.getElementById("coa-normal").value = a.normal_balance;
            document.getElementById("coa-node-type").value = a.node_type || 'detail';
            document.getElementById("coa-cash-bank").checked = !!a.is_cash_bank;
            populateCoaParentSelect(a.parent_id, a.id);
            toggleCoaNodeTypeFields();

            // Populate entity dropdown
            const entitySel = document.getElementById("coa-entity");
            entitySel.innerHTML = '<option value="">Semua Entitas (Shared)</option>';
            if (typeof entities !== 'undefined' && Array.isArray(entities)) {
                entities.forEach(e => {
                    const opt = document.createElement('option');
                    opt.value = e.id;
                    opt.textContent = e.name;
                    if (a.entity_id === e.id) opt.selected = true;
                    entitySel.appendChild(opt);
                });
            }

            document.getElementById("coa-modal").classList.remove("hidden");
        }

        async function deactivateCoa(idx) {
            const a = coaList[idx];
            if (a.is_active === false) {
                showToast("Akun sudah nonaktif.");
                return;
            }
            const confirmed = await SwalConfirm('Nonaktifkan Akun?', `Akun "${a.code} - ${a.name}" akan dinonaktifkan.`, 'warning', 'Nonaktifkan', true);
            if (!confirmed) return;

            const csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');

            fetch(`/api/accounting/accounts/${a.id}`, {
                method: 'DELETE',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken }
            })
            .then(res => {
                if (!res.ok) return res.json().then(err => { throw err; });
                return res.json();
            })
            .then(() => {
                showToast("Akun berhasil dihapus permanen.");
                loadCoaData();
            })
            .catch(err => {
                showToast(err.message || "Gagal menonaktifkan akun.");
            });
        }

        // ===== TAX SETTING (PPN) =====
        // (loadTaxSetting / saveTaxSetting stay as-is)

        // ===== VOID PIN (D10) =====
        function saveVoidPin() {
            const newPin = document.getElementById("pin-new").value.trim();
            const confirmPin = document.getElementById("pin-confirm").value.trim();

            if (!newPin || !confirmPin) {
                showToast("PIN baru dan konfirmasi harus diisi.");
                return;
            }
            if (newPin !== confirmPin) {
                showToast("PIN baru dan konfirmasi tidak cocok.");
                return;
            }
            if (!/^\d{4,8}$/.test(newPin)) {
                showToast("PIN harus terdiri dari 4–8 digit angka.");
                return;
            }

            const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
            fetch('/api/me/void-pin', {
                method: 'PUT',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                    'Accept': 'application/json'
                },
                body: JSON.stringify({ pin: newPin })
            })
            .then(res => {
                if (!res.ok) return res.json().then(err => { throw err; });
                return res.json();
            })
            .then(data => {
                showToast(data.message || 'PIN otorisasi void berhasil disimpan.');
                document.getElementById("pin-new").value = "";
                document.getElementById("pin-confirm").value = "";
                document.getElementById("pin-current").value = "••••••••";
                loadVoidPinStatus();
            })
            .catch(err => {
                showToast(err.message || "Gagal menyimpan PIN otorisasi void.");
            });
        }

        function loadVoidPinStatus() {
            fetch('/api/me/void-pin', {
                method: 'GET',
                headers: { 'Accept': 'application/json' }
            })
            .then(res => {
                if (!res.ok) throw new Error('Gagal memuat status PIN');
                return res.json();
            })
            .then(data => {
                const statusEl = document.getElementById("void-pin-status");
                if (statusEl) {
                    statusEl.textContent = `Status: ${data.status}`;
                    statusEl.className = data.has_pin ? 'text-xs font-semibold text-slate-600' : 'text-xs font-semibold text-slate-600';
                }
            })
            .catch(err => {
                console.error('Gagal memuat status PIN:', err);
            });
        }

        function loadTaxSetting() {
            fetch('/api/tax-settings')
                .then(r => {
                    if (!r.ok) throw new Error('Gagal memuat tarif pajak');
                    return r.json();
                })
                .then(data => {
                    const rate = parseFloat(data.tax_rate) || 11;
                    document.getElementById("tax-rate-input").value = rate;
                    document.getElementById("intercompany-basis-input").value = data.intercompany_basis || 'sale_price';
                    document.getElementById("service-split-input").value = data.service_revenue_split || 'equal_owners';
                    document.getElementById("ni-split-input").value = data.non_inventory_revenue_split || 'per_product';
                    const posTaxEl = document.getElementById("pos-default-tax-mode-input");
                    if (posTaxEl) posTaxEl.value = data.pos_default_tax_mode || 'none';
                    const status = document.getElementById("tax-rate-status");
                    if (status) status.innerText = `Tarif aktif: ${rate}%`;
                })
                .catch(err => {
                    console.error('Gagal memuat tarif pajak:', err);
                    const status = document.getElementById("tax-rate-status");
                    if (status) status.innerText = 'Gagal dimuat';
                });
        }

        function savePriceTiers() {
            const tiers = [1, 2, 3, 4].map(n => ({
                tier: n,
                label: document.getElementById('tier-label-' + n).value.trim(),
                active: n === 1 ? true : document.getElementById('tier-active-' + n).checked,
            }));
            if (tiers.some(t => !t.label)) { showToast('Nama tier tidak boleh kosong.'); return; }
            const csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
            fetch('/api/price-tiers', {
                method: 'PUT',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrfToken },
                body: JSON.stringify({ tiers })
            })
            .then(res => res.ok ? res.json() : res.json().then(err => { throw err; }))
            .then(() => showToast('Tier harga berhasil disimpan.'))
            .catch(err => showToast(err.message || 'Gagal menyimpan tier harga.'));
        }

        function runDataReset() {
            const products = document.getElementById('reset-products').checked;
            const people = document.getElementById('reset-people').checked;
            const confirmation = document.getElementById('reset-confirm').value.trim();
            const password = document.getElementById('reset-password').value;
            const out = document.getElementById('reset-result');
            if (confirmation !== 'KOSONGKAN' || !password) { showToast('Isi KOSONGKAN dan password Anda.'); return; }
            if (!confirm('Data akan dihapus permanen' + (products ? ' TERMASUK PRODUK' : '') + '. Lanjutkan?')) return;
            const btn = document.getElementById('reset-btn');
            btn.disabled = true; out.textContent = 'Membuat cadangan dan mengosongkan data...';
            const csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
            fetch('/admin/data-reset', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrfToken },
                body: JSON.stringify({ products, people, confirmation, password })
            })
            .then(res => res.json().catch(() => { throw { message: 'Server tidak membalas dengan benar (HTTP ' + res.status + '). Lihat storage/logs/laravel.log.' }; })
                .then(d => { if (!res.ok) throw d; return d; }))
            .then(d => {
                const rows = Object.keys(d.before).map(t => `<tr><td class="pr-4">${t}</td><td class="pr-4 text-right">${d.before[t]}</td><td class="text-right">${d.after[t]}</td></tr>`).join('');
                out.innerHTML = `<p class="font-bold text-emerald-700">Selesai. Cadangan: storage/app/backups/${d.backup}</p>`
                    + (d.orphans.length ? `<p class="font-bold text-rose-600">Data yatim: ${d.orphans.join('; ')}</p>` : '')
                    + `<table class="text-[11px]"><tr><th class="pr-4 text-left">Tabel</th><th class="pr-4">Sebelum</th><th>Sesudah</th></tr>${rows}</table>`;
                document.getElementById('reset-password').value = '';
                document.getElementById('reset-confirm').value = '';
            })
            .catch(err => {
                const msg = (err.errors && Object.values(err.errors)[0][0]) || err.message || 'Gagal mengosongkan data.';
                out.innerHTML = '<p class="font-bold text-rose-600"></p>'; out.firstChild.textContent = msg; // pesan tetap di bawah form
                showToast(msg);
            })
            .finally(() => { btn.disabled = false; });
        }

        function saveTaxSetting() {
            const rate = parseFloat(document.getElementById("tax-rate-input").value);
            if (isNaN(rate) || rate < 0 || rate > 100) {
                showToast("Tarif pajak harus antara 0 dan 100.");
                return;
            }

            const csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');

            fetch('/api/tax-settings', {
                method: 'PUT',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken },
                body: JSON.stringify({
                    tax_rate: rate,
                    intercompany_basis: document.getElementById("intercompany-basis-input").value,
                    service_revenue_split: document.getElementById("service-split-input").value,
                    non_inventory_revenue_split: document.getElementById("ni-split-input").value,
                    pos_default_tax_mode: document.getElementById("pos-default-tax-mode-input")?.value || 'none',
                })
            })
            .then(res => {
                if (!res.ok) return res.json().then(err => { throw err; });
                return res.json();
            })
            .then(data => {
                showToast("Tarif pajak berhasil disimpan.");
                const status = document.getElementById("tax-rate-status");
                if (status) status.innerText = `Tarif aktif: ${data.tax_rate}%`;
            })
            .catch(err => {
                showToast(err.message || "Gagal menyimpan tarif pajak.");
            });
        }
        // ===== ANNOUNCEMENT BROADCAST (Revisi #11) =====
        document.addEventListener('DOMContentLoaded', () => {
            loadAnnouncements();
        });

        function openAnnouncementModal() {
            document.getElementById('anc-title').value = '';
            document.getElementById('anc-content').value = '';
            document.querySelectorAll('input[name="anc_roles"]').forEach(cb => cb.checked = false);
            document.getElementById('anc-active').checked = true;
            document.getElementById('anc-pinned').checked = false;
            document.getElementById('edit-announcement-id').value = '';
            document.getElementById('announcement-modal-title').innerText = 'Buat Broadcast Pengumuman';
            document.getElementById('announcement-modal').classList.remove('hidden');
        }

        function closeAnnouncementModal() {
            document.getElementById('announcement-modal').classList.add('hidden');
        }

        let announcements = [];

        async function loadAnnouncements() {
            const tbody = document.getElementById('announcement-table-body');
            if (!tbody) return;
            try {
                const res = await fetch('/api/announcements', { headers: { 'Accept': 'application/json' } });
                const items = await res.json();
                announcements = items || [];
                if (!items || !items.length) {
                    tbody.innerHTML = '<tr><td colspan="6" class="text-center py-6 text-slate-400 text-xs">Belum ada pengumuman disiarkan.</td></tr>';
                    return;
                }
                tbody.innerHTML = items.map(a => {
                    const rolesStr = (a.target_roles && a.target_roles.length) ? a.target_roles.join(', ') : 'Semua User';
                    const statusBadge = a.is_active ? '<span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">Aktif</span>' : '<span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-100 text-slate-500">Nonaktif</span>';
                    return `
                        <tr class="hover:bg-slate-50/50" data-announcement-id="${a.id}" data-id="${a.id}">
                            <td class="px-3 py-3" onclick="event.stopPropagation()"><input type="checkbox" class="announcement-row-check" onchange="updateCopySelectedAnnouncementState()"></td>
                            <td class="px-6 py-3 font-bold text-slate-800" data-field="title" data-value="${String(a.title).replace(/"/g, '&quot;')}">${a.title} ${a.is_pinned ? '📌<span class="inline-flex items-center text-[10px] bg-amber-50 text-amber-700 border border-amber-200 px-1.5 py-0.5 rounded ml-1">PIN</span>' : ''}</td>
                            <td class="px-6 py-3 text-xs text-slate-600 max-w-xs truncate" data-field="content">${a.content}</td>
                            <td class="px-6 py-3 text-xs text-slate-500 font-semibold">${rolesStr}</td>
                            <td class="px-6 py-3 text-center" data-field="is_active" data-value="${a.is_active ? '1' : '0'}">${statusBadge}</td>
                            <td class="px-6 py-3 text-center text-xs whitespace-nowrap announcement-row-actions">
                                <button onclick="editAnnouncement(${a.id})" class="text-emerald-600 hover:underline font-semibold max-lg:min-h-8 max-lg:px-2">Ubah</button>
                                <button onclick="deleteAnnouncement(${a.id})" class="text-rose-600 hover:underline font-semibold max-lg:min-h-8 max-lg:px-2">Hapus</button>
                            </td>
                        </tr>`;
                }).join('');
            } catch(e) {
                tbody.innerHTML = '<tr><td colspan="6" class="text-center py-6 text-rose-500 text-xs">Gagal memuat pengumuman.</td></tr>';
            }
        }

        // ===== Announcement: copy selected + inline edit =====

        function toggleSelectAllAnnouncementRows(checkbox) {
            document.querySelectorAll('#announcement-table-body .announcement-row-check').forEach(cb => { cb.checked = checkbox.checked; });
            updateCopySelectedAnnouncementState();
        }

        function updateCopySelectedAnnouncementState() {
            const checked = document.querySelectorAll('#announcement-table-body .announcement-row-check:checked');
            const btn = document.getElementById('btn-copy-selected-announcements');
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

        function copySelectedAnnouncementRows() {
            const checked = document.querySelectorAll('#announcement-table-body .announcement-row-check:checked');
            const ids = Array.from(checked).map(cb => Number(cb.closest('tr').dataset.announcementId));
            const rows = announcements.filter(a => ids.includes(a.id)).map(a => [
                a.title, a.content, (a.target_roles || []).join(', ') || 'Semua User', a.is_active ? 'Aktif' : 'Nonaktif',
            ]);
            TableRowTools.copyRowsTSV(
                ['Judul Pengumuman', 'Isi Pesan', 'Target Peran', 'Status'],
                rows
            ).then(() => showToast(`${rows.length} baris disalin (format TSV).`));
        }

        document.getElementById('announcement-table-body').closest('table').addEventListener('trt:saved', (e) => {
            const { td, field, value, record, recordId } = e.detail;
            const idx = announcements.findIndex(x => x.id == recordId);
            if (idx !== -1 && record) announcements[idx] = record;
            if (field === 'title') {
                const pinned = idx !== -1 ? announcements[idx].is_pinned : false;
                td.dataset.value = value;
                td.textContent = pinned ? `${value} 📌` : value;
            }
        });

         function editAnnouncement(id) {
            const a = announcements.find(x => x.id == id);
            if (!a) return;
            document.getElementById('anc-title').value = a.title || '';
            document.getElementById('anc-content').value = a.content || '';
            document.querySelectorAll('input[name="anc_roles"]').forEach(cb => {
                cb.checked = (a.target_roles && a.target_roles.includes(cb.value)) || false;
            });
            document.getElementById('anc-active').checked = !!a.is_active;
            document.getElementById('anc-pinned').checked = !!a.is_pinned;
            document.getElementById('edit-announcement-id').value = a.id;
            document.getElementById('announcement-modal-title').innerText = 'Ubah Pengumuman';
            document.getElementById('announcement-modal').classList.remove('hidden');
        }

        async function saveAnnouncement(e) {
            e.preventDefault();
            const title = document.getElementById('anc-title').value;
            const content = document.getElementById('anc-content').value;
            const selectedRoles = Array.from(document.querySelectorAll('input[name="anc_roles"]:checked')).map(cb => cb.value);
            const isActive = document.getElementById('anc-active').checked;
            const isPinned = document.getElementById('anc-pinned').checked;
            const editId = document.getElementById('edit-announcement-id').value;

            const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '';
            const url = editId ? `/api/announcements/${editId}` : '/api/announcements';
            const method = editId ? 'PUT' : 'POST';
            const res = await fetch(url, {
                method: method,
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrfToken },
                body: JSON.stringify({
                    title,
                    content,
                    target_roles: selectedRoles.length ? selectedRoles : null,
                    is_active: isActive,
                    is_pinned: isPinned,
                }),
            });

            if (res.ok) {
                closeAnnouncementModal();
                loadAnnouncements();
                showToast(editId ? 'Pengumuman berhasil diperbarui!' : 'Pengumuman berhasil disiarkan!');
            } else {
                showToast('Gagal menyimpan pengumuman.');
            }
        }

        async function deleteAnnouncement(id) {
            const confirmed = await SwalConfirm('Hapus Pengumuman?', 'Pengumuman ini akan dihapus.', 'warning', 'Hapus', true);
            if (!confirmed) return;
            const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '';
            const res = await fetch(`/api/announcements/${id}`, {
                method: 'DELETE',
                headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrfToken },
            });
            if (res.ok) {
                loadAnnouncements();
                showToast('Pengumuman dihapus.');
}
         }

        // ===== Pengaturan Struk (K57) =====
        const RC_FIELDS = ['paper_width', 'content_width', 'margin_left', 'margin_right', 'font_size', 'shop_name', 'address', 'phone', 'line1', 'line2', 'footer'];
        const RC_NUM = ['paper_width', 'content_width', 'margin_left', 'margin_right', 'font_size'];
        (function () {
            const saved = @json($rc);
            RC_FIELDS.forEach(k => { document.getElementById('rc-' + k).value = saved[k]; });
            document.getElementById('rc-preset').value = [58, 80].includes(+saved.paper_width) ? String(saved.paper_width) : 'custom';
        })();
        function receiptPreset(v) {
            if (v === 'custom') return;
            document.getElementById('rc-paper_width').value = v;
            document.getElementById('rc-content_width').value = v === '58' ? 48 : 72;
        }
        function receiptFormData() {
            const d = {};
            RC_FIELDS.forEach(k => { const v = document.getElementById('rc-' + k).value; d[k] = RC_NUM.includes(k) ? parseInt(v, 10) : v.trim(); });
            return d;
        }
        function saveReceiptSettings() {
            const csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
            fetch('/api/receipt-settings', {
                method: 'PUT',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrfToken },
                body: JSON.stringify(receiptFormData())
            })
            .then(res => res.ok ? res.json() : res.json().then(err => { throw err; }))
            .then(() => showToast('Pengaturan struk berhasil disimpan.'))
            .catch(err => showToast((err.errors && Object.values(err.errors)[0][0]) || err.message || 'Gagal menyimpan pengaturan struk.'));
        }
        function printReceiptTest() {
            const c = receiptFormData();
            const e = t => String(t || '').replace(/[&<>"']/g, ch => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[ch]);
            const head = [c.shop_name, c.address, c.phone ? 'Telp: ' + c.phone : '', c.line1, c.line2].filter(Boolean).map((t, i) => i === 0 ? `<h2 style="margin:0">${e(t)}</h2>` : `<p style="margin:2px 0">${e(t)}</p>`).join('');
            const w = window.open('', '_blank', 'width=400,height=600');
            if (!w) { showToast('Jendela cetak diblokir browser. Izinkan pop-up untuk halaman ini.'); return; }
            w.document.write(`<html><head><title>Cetak Uji Struk</title><style>
                @page { size: ${c.paper_width}mm auto; margin: 0 }
                * { box-sizing: border-box; max-width: 100% }
                body { font-family: 'Courier New', monospace; font-size: ${c.font_size}px; width: ${c.content_width}mm; margin: 0; padding: 0 ${c.margin_right}mm 0 ${c.margin_left}mm; }
                table { width: 100%; border-collapse: collapse } td { padding: 2px 0; vertical-align: top; overflow-wrap: anywhere }
                td + td { text-align: right; white-space: nowrap }
                </style></head><body>
                <div style="text-align:center;margin-bottom:8px">${head}<p style="margin:4px 0;font-weight:bold;border:1px dashed #000">CETAK UJI</p></div>
                <div style="border:1px solid #000;text-align:center">|&lt;-- ${c.content_width} mm --&gt;|</div>
                <hr style="border-top:1px dashed #000;margin:8px 0">
                <table><tr><td colspan="2">Oli Mesin Yamalube Sport 800ml Botol Besar</td></tr>
                <tr><td>2 x Rp45.000</td><td>Rp90.000</td></tr>
                <tr><td colspan="2">Jasa Servis Ringan</td></tr>
                <tr><td>1 x Rp35.000</td><td>Rp35.000</td></tr></table>
                <hr style="border-top:1px dashed #000;margin:8px 0">
                <table><tr><td>TOTAL</td><td><b>Rp125.000</b></td></tr></table>
                <div style="text-align:center;margin-top:10px">${e(c.footer)}</div>
                </body></html>`);
            w.document.close(); w.focus(); w.print();
        }

         // ===== Tab Navigation (B2-6c) =====
         function switchTab(tabName) {
             const panels = document.querySelectorAll('[data-tab-panel]');
             const buttons = document.querySelectorAll('[data-tab]');

             // Hide all panels
             panels.forEach(p => {
                 if (p.style.display !== 'none') {
                     p.style.display = 'none';
                 }
             });

             // Remove active class from all buttons
             buttons.forEach(btn => btn.classList.remove('bg-emerald-50', 'text-emerald-700', 'border-emerald-200'));

             // Show the selected panel
             const panel = document.querySelector(`[data-tab-panel="${tabName}"]`);
             if (panel) {
                 panel.style.display = 'block';
             }

             // Update active button
             const activeBtn = document.querySelector(`[data-tab="${tabName}"]`);
             if (activeBtn) {
                 activeBtn.classList.add('bg-emerald-50', 'text-emerald-700', 'border-emerald-200');
             }

             // Update URL hash
             if (history.pushState) {
                 history.pushState(null, '', `#${tabName}`);
             }
         }

          // Initialize tabs based on URL hash
          document.addEventListener('DOMContentLoaded', function() {
              const hash = window.location.hash.substring(1);
              if (hash && document.querySelector(`[data-tab="${hash}"]`)) {
                  switchTab(hash);
              } else {
                  // No URL hash: show the default first view — Akun (left, col-span-2)
                  // and Ringkasan (right-hand column) side by side.
                  const akunPanel = document.querySelector('[data-tab-panel="akun"]');
                  const ringkasanPanel = document.querySelector('[data-tab-panel="ringkeman"]');
                  if (akunPanel) akunPanel.style.display = 'block';
                  if (ringkasanPanel) ringkasanPanel.style.display = 'block';
                  const akunBtn = document.querySelector('[data-tab="akun"]');
                  const ringkumsBtn = document.querySelector('[data-tab="ringkeman"]');
                  const activeClasses = 'bg-emerald-50 text-emerald-700 border-emerald-200';
                  if (akunBtn) akunBtn.classList.add(...activeClasses.split(' '));
                  if (ringkumsBtn) ringkumsBtn.classList.add(...activeClasses.split(' '));
              }
          });

         // Handle browser back/forward buttons
         window.addEventListener('popstate', function() {
             const hash = window.location.hash.substring(1);
             if (hash) {
                 switchTab(hash);
             }
         });
     </script>
     @include('partials.footer-scripts')
 </body>
 </html>
