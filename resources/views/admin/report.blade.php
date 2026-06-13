@include('partials.head', ['title' => 'Pelaporan & Analitik - Bengkel Pro', 'allowedRoles' => ['admin']])
<body class="h-full bg-slate-50 flex overflow-hidden">

    <!-- LEFT SIDEBAR -->
    @include('partials.sidebar-admin', ['active' => 'laporan'])

    <!-- MAIN CONTENT AREA -->
    <main class="flex-1 flex flex-col min-w-0 overflow-y-auto">
        <!-- Top Bar Header -->
        @include('partials.header-admin')

        <!-- Content Body -->
        <div class="p-8 space-y-8">
            <!-- Page Title -->
            <div class="flex justify-between items-center">
                <div>
                    <h2 class="text-2xl font-extrabold text-slate-800 tracking-tight">Pelaporan & Analitik</h2>
                    <p class="text-slate-500 text-sm mt-1">Pantau kinerja finansial multi-entitas, kondisi stok FIFO, komisi montir, dan transaksi dibatalkan.</p>
                </div>
            </div>

            <!-- Tab Buttons -->
            <div class="flex border-b border-slate-200 gap-6 text-sm font-bold text-slate-400">
                <button onclick="switchTab('laba-rugi')" id="tab-btn-laba-rugi" class="pb-3 border-b-2 border-emerald-600 text-emerald-800 focus:outline-none transition-all">1. Laba / Rugi per Entitas</button>
                <button onclick="switchTab('stok')" id="tab-btn-stok" class="pb-3 border-b-2 border-transparent hover:text-slate-600 focus:outline-none transition-all">2. Kondisi Stok Aktual</button>
                <button onclick="switchTab('montir')" id="tab-btn-montir" class="pb-3 border-b-2 border-transparent hover:text-slate-600 focus:outline-none transition-all">3. Performa & Komisi Montir</button>
                <button onclick="switchTab('void')" id="tab-btn-void" class="pb-3 border-b-2 border-transparent hover:text-slate-600 focus:outline-none transition-all">4. Transaksi Void</button>
            </div>

            <!-- TAB 1: LABA RUGI PER ENTITAS -->
            <div id="tab-content-laba-rugi" class="space-y-6">
                <!-- Entity Comparison Grid -->
                <div class="grid grid-cols-1 lg:grid-cols-4 gap-6">
                    <!-- Andi Card -->
                    <div class="bg-white border border-slate-100 rounded-3xl p-6 shadow-sm flex flex-col justify-between">
                        <div>
                            <span class="text-xs font-bold text-slate-400 block tracking-wide uppercase mb-1">Net Profit - Andi</span>
                            <span id="lr-net-andi" class="text-xl font-extrabold text-emerald-600">Rp 0</span>
                        </div>
                        <div class="border-t border-slate-50 mt-4 pt-3 text-[10px] text-slate-400 font-semibold space-y-1">
                            <div class="flex justify-between"><span>Omset:</span> <span id="lr-oms-andi" class="text-slate-600">Rp 0</span></div>
                            <div class="flex justify-between"><span>HPP:</span> <span id="lr-hpp-andi" class="text-slate-600">Rp 0</span></div>
                            <div class="flex justify-between"><span>OPEX:</span> <span id="lr-opex-andi" class="text-rose-500">Rp 0</span></div>
                        </div>
                    </div>
                    <!-- Budi Card -->
                    <div class="bg-white border border-slate-100 rounded-3xl p-6 shadow-sm flex flex-col justify-between">
                        <div>
                            <span class="text-xs font-bold text-slate-400 block tracking-wide uppercase mb-1">Net Profit - Budi</span>
                            <span id="lr-net-budi" class="text-xl font-extrabold text-[#12A26A]">Rp 0</span>
                        </div>
                        <div class="border-t border-slate-50 mt-4 pt-3 text-[10px] text-slate-400 font-semibold space-y-1">
                            <div class="flex justify-between"><span>Omset:</span> <span id="lr-oms-budi" class="text-slate-600">Rp 0</span></div>
                            <div class="flex justify-between"><span>HPP:</span> <span id="lr-hpp-budi" class="text-slate-600">Rp 0</span></div>
                            <div class="flex justify-between"><span>OPEX:</span> <span id="lr-opex-budi" class="text-rose-500">Rp 0</span></div>
                        </div>
                    </div>
                    <!-- Ceci Card -->
                    <div class="bg-white border border-slate-100 rounded-3xl p-6 shadow-sm flex flex-col justify-between">
                        <div>
                            <span class="text-xs font-bold text-slate-400 block tracking-wide uppercase mb-1">Net Profit - Ceci</span>
                            <span id="lr-net-ceci" class="text-xl font-extrabold text-teal-600">Rp 0</span>
                        </div>
                        <div class="border-t border-slate-50 mt-4 pt-3 text-[10px] text-slate-400 font-semibold space-y-1">
                            <div class="flex justify-between"><span>Omset:</span> <span id="lr-oms-ceci" class="text-slate-600">Rp 0</span></div>
                            <div class="flex justify-between"><span>HPP:</span> <span id="lr-hpp-ceci" class="text-slate-600">Rp 0</span></div>
                            <div class="flex justify-between"><span>OPEX:</span> <span id="lr-opex-ceci" class="text-rose-500">Rp 0</span></div>
                        </div>
                    </div>
                    <!-- Total Card -->
                    <div class="bg-emerald-950 text-white rounded-3xl p-6 shadow-md flex flex-col justify-between">
                        <div>
                            <span class="text-xs font-bold text-emerald-300 block tracking-wide uppercase mb-1">Total Konsolidasi</span>
                            <span id="lr-net-total" class="text-2xl font-extrabold text-white">Rp 0</span>
                        </div>
                        <div class="border-t border-emerald-800/60 mt-4 pt-3 text-[10px] text-emerald-200/70 font-semibold space-y-1">
                            <div class="flex justify-between"><span>Total Omset:</span> <span id="lr-oms-total" class="text-white font-bold">Rp 0</span></div>
                            <div class="flex justify-between"><span>Total HPP:</span> <span id="lr-hpp-total" class="text-emerald-100/80">Rp 0</span></div>
                            <div class="flex justify-between"><span>Total OPEX:</span> <span id="lr-opex-total" class="text-rose-300">Rp 0</span></div>
                        </div>
                    </div>
                </div>

                <!-- Ledger Table Laba/Rugi -->
                <div class="bg-white border border-slate-100 rounded-3xl shadow-sm overflow-hidden">
                    <div class="p-6 border-b border-slate-100 flex justify-between items-center">
                        <h3 class="text-sm font-bold text-slate-800 uppercase tracking-wider">Tabel Laba Rugi Komparatif</h3>
                        <span class="text-xs text-slate-400 font-semibold">Dihitung otomatis berdasarkan Client-side FIFO</span>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-sm text-slate-600">
                            <thead>
                                <tr class="bg-slate-50 border-b border-slate-100 text-[10px] font-bold text-slate-400 tracking-wider uppercase">
                                    <th class="px-6 py-4">Komponen Keuangan</th>
                                    <th class="px-6 py-4 text-right">Andi (Entitas A)</th>
                                    <th class="px-6 py-4 text-right">Budi (Entitas B)</th>
                                    <th class="px-6 py-4 text-right">Ceci (Entitas C)</th>
                                    <th class="px-6 py-4 text-right font-extrabold text-slate-800">Total Konsolidasi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 font-medium">
                                <tr>
                                    <td class="px-6 py-4 font-bold text-slate-800">Pendapatan Produk (Suku Cadang)</td>
                                    <td class="px-6 py-4 text-right text-slate-700" id="row-omsprod-andi">Rp 0</td>
                                    <td class="px-6 py-4 text-right text-slate-700" id="row-omsprod-budi">Rp 0</td>
                                    <td class="px-6 py-4 text-right text-slate-700" id="row-omsprod-ceci">Rp 0</td>
                                    <td class="px-6 py-4 text-right font-bold text-slate-850" id="row-omsprod-total">Rp 0</td>
                                </tr>
                                <tr>
                                    <td class="px-6 py-4 font-bold text-slate-800">Pendapatan Jasa Servis</td>
                                    <td class="px-6 py-4 text-right text-slate-700" id="row-omsjasa-andi">Rp 0</td>
                                    <td class="px-6 py-4 text-right text-slate-700" id="row-omsjasa-budi">Rp 0</td>
                                    <td class="px-6 py-4 text-right text-slate-700" id="row-omsjasa-ceci">Rp 0</td>
                                    <td class="px-6 py-4 text-right font-bold text-slate-850" id="row-omsjasa-total">Rp 0</td>
                                </tr>
                                <tr class="bg-emerald-50/20">
                                    <td class="px-6 py-4 font-extrabold text-emerald-800">Total Omset Penjualan</td>
                                    <td class="px-6 py-4 text-right text-emerald-700 font-bold" id="row-oms-andi">Rp 0</td>
                                    <td class="px-6 py-4 text-right text-emerald-700 font-bold" id="row-oms-budi">Rp 0</td>
                                    <td class="px-6 py-4 text-right text-emerald-700 font-bold" id="row-oms-ceci">Rp 0</td>
                                    <td class="px-6 py-4 text-right font-extrabold text-emerald-850" id="row-oms-total">Rp 0</td>
                                </tr>
                                <tr>
                                    <td class="px-6 py-4 font-bold text-slate-800">Harga Pokok Penjualan (HPP)</td>
                                    <td class="px-6 py-4 text-right text-slate-700" id="row-hpp-andi">Rp 0</td>
                                    <td class="px-6 py-4 text-right text-slate-700" id="row-hpp-budi">Rp 0</td>
                                    <td class="px-6 py-4 text-right text-slate-700" id="row-hpp-ceci">Rp 0</td>
                                    <td class="px-6 py-4 text-right font-bold text-slate-850" id="row-hpp-total">Rp 0</td>
                                </tr>
                                <tr class="bg-slate-50/50">
                                    <td class="px-6 py-4 font-extrabold text-slate-850">Laba Kotor (Gross Profit)</td>
                                    <td class="px-6 py-4 text-right text-slate-700 font-bold" id="row-gross-andi">Rp 0</td>
                                    <td class="px-6 py-4 text-right text-slate-700 font-bold" id="row-gross-budi">Rp 0</td>
                                    <td class="px-6 py-4 text-right text-slate-700 font-bold" id="row-gross-ceci">Rp 0</td>
                                    <td class="px-6 py-4 text-right font-extrabold text-slate-850" id="row-gross-total">Rp 0</td>
                                </tr>
                                <tr>
                                    <td class="px-6 py-4 font-bold text-slate-800">Pengeluaran Operasional (OPEX)</td>
                                    <td class="px-6 py-4 text-right text-rose-600" id="row-opex-andi">Rp 0</td>
                                    <td class="px-6 py-4 text-right text-rose-600" id="row-opex-budi">Rp 0</td>
                                    <td class="px-6 py-4 text-right text-rose-600" id="row-opex-ceci">Rp 0</td>
                                    <td class="px-6 py-4 text-right font-bold text-rose-700" id="row-opex-total">Rp 0</td>
                                </tr>
                                <tr class="bg-emerald-50">
                                    <td class="px-6 py-4 font-black text-emerald-900">Laba Bersih (Net Profit)</td>
                                    <td class="px-6 py-4 text-right text-emerald-800 font-extrabold text-base" id="row-net-andi">Rp 0</td>
                                    <td class="px-6 py-4 text-right text-emerald-800 font-extrabold text-base" id="row-net-budi">Rp 0</td>
                                    <td class="px-6 py-4 text-right text-emerald-800 font-extrabold text-base" id="row-net-ceci">Rp 0</td>
                                    <td class="px-6 py-4 text-right font-black text-emerald-950 text-base" id="row-net-total">Rp 0</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- TAB 2: KONDISI STOK AKTUAL -->
            <div id="tab-content-stok" class="hidden space-y-6">
                <!-- Search & Filters -->
                <div class="bg-white border border-slate-100 rounded-3xl p-5 shadow-sm flex flex-col sm:flex-row gap-4 items-center justify-between">
                    <div class="relative w-full sm:max-w-xs">
                        <span class="absolute left-3.5 text-slate-400 top-1/2 -translate-y-1/2">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-4 h-4">
                                <path stroke-linecap="round" stroke-linejoin="round" d="m21 21-5.197-5.197m0 0A7.5 7.5 0 1 0 5.196 5.196a7.5 7.5 0 0 0 10.602 10.602Z" />
                            </svg>
                        </span>
                        <input type="text" id="stok-search" oninput="renderStockTable()" placeholder="Cari nama produk / SKU..." 
                            class="w-full pl-10 pr-4 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs focus:outline-none focus:border-emerald-600 focus:bg-white transition-all">
                    </div>
                    <div class="flex items-center gap-3">
                        <label class="flex items-center gap-1.5 cursor-pointer text-xs font-semibold text-slate-600">
                            <input type="checkbox" id="filter-low-stock" onchange="renderStockTable()" class="rounded border-slate-300 text-emerald-600 focus:ring-emerald-500 w-4 h-4">
                            <span>Hanya Stok Kritis</span>
                        </label>
                    </div>
                </div>

                <!-- Stock List Table -->
                <div class="bg-white border border-slate-100 rounded-3xl shadow-sm overflow-hidden">
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-sm text-slate-600">
                            <thead>
                                <tr class="bg-slate-50 border-b border-slate-100 text-[10px] font-bold text-slate-400 tracking-wider uppercase">
                                    <th class="px-6 py-4">Nama Suku Cadang / SKU</th>
                                    <th class="px-6 py-4 text-center">Stok Andi (Entitas A)</th>
                                    <th class="px-6 py-4 text-center">Stok Budi (Entitas B)</th>
                                    <th class="px-6 py-4 text-center">Stok Ceci (Entitas C)</th>
                                    <th class="px-6 py-4 text-center font-bold text-slate-800">Total Stok</th>
                                    <th class="px-6 py-4 text-center">Status</th>
                                </tr>
                            </thead>
                            <tbody id="stok-table-body" class="divide-y divide-slate-100 font-medium">
                                <!-- Loaded dynamically via JS -->
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- TAB 3: PERFORMA & KOMISI MONTIR -->
            <div id="tab-content-montir" class="hidden space-y-6">
                <!-- Leaderboard Table -->
                <div class="bg-white border border-slate-100 rounded-3xl shadow-sm overflow-hidden">
                    <div class="p-6 border-b border-slate-100">
                        <h3 class="text-sm font-bold text-slate-800 uppercase tracking-wider">Tabel Performa Kerja & Komisi</h3>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-sm text-slate-600">
                            <thead>
                                <tr class="bg-slate-50 border-b border-slate-100 text-[10px] font-bold text-slate-400 tracking-wider uppercase">
                                    <th class="px-6 py-4">Nama Montir</th>
                                    <th class="px-6 py-4 text-center">Kendaraan Ditangani</th>
                                    <th class="px-6 py-4 text-right">Pendapatan Jasa Servis</th>
                                    <th class="px-6 py-4 text-right text-emerald-800 font-bold">Komisi Montir (10%)</th>
                                </tr>
                            </thead>
                            <tbody id="montir-table-body" class="divide-y divide-slate-100 font-medium">
                                <!-- Loaded dynamically via JS -->
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- TAB 4: TRANSAKSI VOID & AUDIT TRAIL -->
            <div id="tab-content-void" class="hidden space-y-6">
                <div class="bg-white border border-slate-100 rounded-3xl shadow-sm overflow-hidden">
                    <div class="p-6 border-b border-slate-100">
                        <h3 class="text-sm font-bold text-slate-800 uppercase tracking-wider">Log Transaksi Void (Dibatalkan)</h3>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-sm text-slate-600">
                            <thead>
                                <tr class="bg-slate-50 border-b border-slate-100 text-[10px] font-bold text-slate-400 tracking-wider uppercase">
                                    <th class="px-6 py-4">Waktu</th>
                                    <th class="px-6 py-4">Invoice Void</th>
                                    <th class="px-6 py-4">Kasir</th>
                                    <th class="px-6 py-4">Items / Detail Keranjang</th>
                                    <th class="px-6 py-4 text-right">Nominal Void</th>
                                    <th class="px-6 py-4">Alasan Void</th>
                                </tr>
                            </thead>
                            <tbody id="void-table-body" class="divide-y divide-slate-100 font-medium">
                                <!-- Loaded dynamically via JS -->
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

        </div>
    </main>

    <!-- JS Report Engine -->
    <script>
        let products = [];
        let sales = [];
        let opex = [];
        let voids = [];
        let currentTab = "laba-rugi";

        document.addEventListener("DOMContentLoaded", () => {
            // Sync user details in footer
            const currentUser = JSON.parse(localStorage.getItem("bengkel_current_user") || '{"name":"Budi Santoso","role":"admin"}');
            const footerName = document.querySelector("aside h4");
            const footerRole = document.querySelector("aside span.text-emerald-100\\/70");
            if (footerName) footerName.textContent = currentUser.name || currentUser.username;
            if (footerRole) {
                const roleNames = {
                    admin: "Super Admin / Owner",
                    kasir: "Kasir / Frontdesk",
                    gudang: "Staf Gudang"
                };
                footerRole.textContent = roleNames[currentUser.role] || currentUser.role;
            }

            // Set Date
            const now = new Date();
            const dateStr = now.toLocaleDateString('id-ID', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' });
            document.getElementById("header-date").innerText = dateStr;

            // Load Data
            loadAllData();
            calculateAndRenderLabaRugi();
            renderStockTable();
            renderMontirTable();
            renderVoidTable();
        });

        function loadAllData() {
            products = JSON.parse(localStorage.getItem("bengkel_products") || "[]");
            sales = JSON.parse(localStorage.getItem("bengkel_sales") || "[]");
            voids = JSON.parse(localStorage.getItem("bengkel_voids") || "[]");

            // Seed mock opex if empty
            const storedOpex = localStorage.getItem("bengkel_opex");
            if (storedOpex) {
                opex = JSON.parse(storedOpex);
            } else {
                opex = [
                    { id: 1, date: "2026-05-24", desc: "Token Listrik Bengkel", category: "Utilitas", amount: 300000, allocation: "Dibagi Rata", status: "approved", timestamp: "24/05/2026, 16:30" },
                    { id: 2, date: "2026-05-24", desc: "Air Minum Galon Staf (Aqua)", category: "Konsumsi", amount: 40000, allocation: "Andi", status: "approved", timestamp: "24/05/2026, 11:00" },
                    { id: 3, date: "2026-05-25", desc: "Bensin Pertamax (Motor Kurir)", category: "Utilitas", amount: 150000, allocation: "Budi", status: "pending", timestamp: "25/05/2026, 14:20" },
                    { id: 4, date: "2026-05-25", desc: "Sapu & Alat Pel (Gudang Baru)", category: "Kebersihan", amount: 60000, allocation: "Dibagi Rata", status: "pending", timestamp: "25/05/2026, 10:15" }
                ];
                localStorage.setItem("bengkel_opex", JSON.stringify(opex));
            }
        }

        function formatRp(val) {
            return new Intl.NumberFormat('id-ID', {
                style: 'currency', currency: 'IDR', minimumFractionDigits: 0
            }).format(val).replace(/,00$/, '').replace('IDR', 'Rp');
        }

        function switchTab(tabName) {
            currentTab = tabName;
            
            // Hide all contents
            document.getElementById("tab-content-laba-rugi").classList.add("hidden");
            document.getElementById("tab-content-stok").classList.add("hidden");
            document.getElementById("tab-content-montir").classList.add("hidden");
            document.getElementById("tab-content-void").classList.add("hidden");

            // Reset tab styles
            document.getElementById("tab-btn-laba-rugi").className = "pb-3 border-b-2 border-transparent hover:text-slate-600 focus:outline-none transition-all";
            document.getElementById("tab-btn-stok").className = "pb-3 border-b-2 border-transparent hover:text-slate-600 focus:outline-none transition-all";
            document.getElementById("tab-btn-montir").className = "pb-3 border-b-2 border-transparent hover:text-slate-600 focus:outline-none transition-all";
            document.getElementById("tab-btn-void").className = "pb-3 border-b-2 border-transparent hover:text-slate-600 focus:outline-none transition-all";

            // Show current content & tab active style
            document.getElementById(`tab-content-${tabName}`).classList.remove("hidden");
            document.getElementById(`tab-btn-${tabName}`).className = "pb-3 border-b-2 border-emerald-600 text-emerald-800 focus:outline-none transition-all font-bold";
        }

        // Helper to check if item is service/jasa
        function isServiceItem(item) {
            const name = (item.name || "").toLowerCase();
            const category = (item.category || "").toLowerCase();
            return category === "jasa" || category === "jasa servis" || category === "paket bundling" || name.includes("jasa") || name.includes("servis") || (item.id && item.id.startsWith("bundle_")) || item.id === "jasa";
        }

        function calculateAndRenderLabaRugi() {
            // Financial components per entity
            const fin = {
                Andi: { omsProd: 0, omsJasa: 0, hpp: 0, opex: 0 },
                Budi: { omsProd: 0, omsJasa: 0, hpp: 0, opex: 0 },
                Ceci: { omsProd: 0, omsJasa: 0, hpp: 0, opex: 0 }
            };

            // 1. Process Sales (Omset & HPP using FIFO splits)
            sales.forEach(sale => {
                const splits = sale.splits || [];
                splits.forEach(split => {
                    const isJasa = isServiceItem(split);
                    
                    // Split entity HPP and Revenue
                    const entity = split.entity || "Andi";
                    const revenue = parseFloat(split.revenue || 0);
                    const qty = parseFloat(split.qty || 0);
                    const buyPrice = parseFloat(split.buyPrice || 0);
                    const hppVal = qty * buyPrice;

                    if (isJasa) {
                        // Shared service split equally
                        fin["Andi"].omsJasa += revenue / 3;
                        fin["Budi"].omsJasa += revenue / 3;
                        fin["Ceci"].omsJasa += revenue / 3;
                    } else {
                        if (fin[entity]) {
                            fin[entity].omsProd += revenue;
                            fin[entity].hpp += hppVal;
                        }
                    }
                });

                // Also check if sale has items not properly split (e.g. services that are not in splits)
                // In transaksi-pos.blade.php, all cart items are processed into splits, so splits will have them.
            });

            // 2. Process OPEX (Approved only)
            opex.forEach(op => {
                if (op.status === "approved") {
                    const amount = parseFloat(op.amount || 0);
                    if (op.allocation === "Dibagi Rata") {
                        fin["Andi"].opex += amount / 3;
                        fin["Budi"].opex += amount / 3;
                        fin["Ceci"].opex += amount / 3;
                    } else if (fin[op.allocation]) {
                        fin[op.allocation].opex += amount;
                    }
                }
            });

            // Calculate Totals and Net
            const total = {
                omsProd: fin["Andi"].omsProd + fin["Budi"].omsProd + fin["Ceci"].omsProd,
                omsJasa: fin["Andi"].omsJasa + fin["Budi"].omsJasa + fin["Ceci"].omsJasa,
                hpp: fin["Andi"].hpp + fin["Budi"].hpp + fin["Ceci"].hpp,
                opex: fin["Andi"].opex + fin["Budi"].opex + fin["Ceci"].opex
            };

            // Render into comparative table
            const entities = ["Andi", "Budi", "Ceci"];
            entities.forEach(ent => {
                const entOms = fin[ent].omsProd + fin[ent].omsJasa;
                const entGross = entOms - fin[ent].hpp;
                const entNet = entGross - fin[ent].opex;

                document.getElementById(`row-omsprod-${ent.toLowerCase()}`).innerText = formatRp(fin[ent].omsProd);
                document.getElementById(`row-omsjasa-${ent.toLowerCase()}`).innerText = formatRp(fin[ent].omsJasa);
                document.getElementById(`row-oms-${ent.toLowerCase()}`).innerText = formatRp(entOms);
                document.getElementById(`row-hpp-${ent.toLowerCase()}`).innerText = formatRp(fin[ent].hpp);
                document.getElementById(`row-gross-${ent.toLowerCase()}`).innerText = formatRp(entGross);
                document.getElementById(`row-opex-${ent.toLowerCase()}`).innerText = formatRp(fin[ent].opex);
                document.getElementById(`row-net-${ent.toLowerCase()}`).innerText = formatRp(entNet);

                // Update Cards
                document.getElementById(`lr-net-${ent.toLowerCase()}`).innerText = formatRp(entNet);
                document.getElementById(`lr-oms-${ent.toLowerCase()}`).innerText = formatRp(entOms);
                document.getElementById(`lr-hpp-${ent.toLowerCase()}`).innerText = formatRp(fin[ent].hpp);
                document.getElementById(`lr-opex-${ent.toLowerCase()}`).innerText = formatRp(fin[ent].opex);

                // Set card styling based on positive/negative
                const cardNet = document.getElementById(`lr-net-${ent.toLowerCase()}`);
                if (entNet < 0) {
                    cardNet.className = "text-xl font-extrabold text-rose-600";
                } else {
                    cardNet.className = "text-xl font-extrabold text-emerald-600";
                }
            });

            // Render Totals
            const omsTotal = total.omsProd + total.omsJasa;
            const grossTotal = omsTotal - total.hpp;
            const netTotal = grossTotal - total.opex;

            document.getElementById(`row-omsprod-total`).innerText = formatRp(total.omsProd);
            document.getElementById(`row-omsjasa-total`).innerText = formatRp(total.omsJasa);
            document.getElementById(`row-oms-total`).innerText = formatRp(omsTotal);
            document.getElementById(`row-hpp-total`).innerText = formatRp(total.hpp);
            document.getElementById(`row-gross-total`).innerText = formatRp(grossTotal);
            document.getElementById(`row-opex-total`).innerText = formatRp(total.opex);
            document.getElementById(`row-net-total`).innerText = formatRp(netTotal);

            // Update Total Card
            document.getElementById(`lr-net-total`).innerText = formatRp(netTotal);
            document.getElementById(`lr-oms-total`).innerText = formatRp(omsTotal);
            document.getElementById(`lr-hpp-total`).innerText = formatRp(total.hpp);
            document.getElementById(`lr-opex-total`).innerText = formatRp(total.opex);
        }

        function renderStockTable() {
            const searchQuery = document.getElementById("stok-search").value.toLowerCase();
            const showOnlyLow = document.getElementById("filter-low-stock").checked;
            const tbody = document.getElementById("stok-table-body");
            tbody.innerHTML = "";

            // Get current batches for breakdown
            const batches = JSON.parse(localStorage.getItem("bengkel_batches") || "[]");

            // Filter products
            const filteredProducts = products.filter(p => {
                // Ignore service virtual products
                if (p.category === "Paket Bundling" || p.category === "Jasa" || p.id.startsWith("bundle_")) return false;

                const nameMatch = (p.name || "").toLowerCase().includes(searchQuery) || (p.sku || "").toLowerCase().includes(searchQuery);
                const lowMatch = !showOnlyLow || p.stock <= p.min;
                return nameMatch && lowMatch;
            });

            if (filteredProducts.length === 0) {
                tbody.innerHTML = `
                    <tr>
                        <td colspan="6" class="px-6 py-10 text-center text-slate-400 font-medium">
                            Produk tidak ditemukan atau tidak memenuhi filter
                        </td>
                    </tr>
                `;
                return;
            }

            filteredProducts.forEach(p => {
                // Calculate breakdown from batches
                const productBatches = batches.filter(b => b.productId === p.id && b.remaining > 0);
                const entStock = { Andi: 0, Budi: 0, Ceci: 0 };
                productBatches.forEach(b => {
                    const ent = b.entity || "Andi";
                    if (entStock[ent] !== undefined) {
                        entStock[ent] += parseFloat(b.remaining || 0);
                    }
                });

                const tr = document.createElement("tr");
                tr.className = `hover:bg-slate-50/50 transition-colors ${p.stock <= p.min ? 'bg-rose-50/20' : ''}`;
                
                tr.innerHTML = `
                    <td class="px-6 py-4">
                        <span class="text-slate-800 font-bold block">${p.name}</span>
                        <span class="text-[10px] text-slate-400 font-mono block mt-0.5">${p.sku} | Kategori: ${p.category}</span>
                    </td>
                    <td class="px-6 py-4 text-center font-semibold text-slate-700">${entStock.Andi} Pcs</td>
                    <td class="px-6 py-4 text-center font-semibold text-slate-700">${entStock.Budi} Pcs</td>
                    <td class="px-6 py-4 text-center font-semibold text-slate-700">${entStock.Ceci} Pcs</td>
                    <td class="px-6 py-4 text-center font-extrabold text-slate-850">${p.stock} Pcs</td>
                    <td class="px-6 py-4 text-center">
                        ${p.stock <= p.min 
                            ? `<span class="inline-flex items-center px-2 py-0.5 rounded border border-rose-100 bg-rose-50 text-rose-700 font-extrabold text-[8px] uppercase tracking-wide">Kritis (Min: ${p.min})</span>`
                            : `<span class="inline-flex items-center px-2 py-0.5 rounded border border-emerald-100 bg-emerald-50 text-emerald-700 font-extrabold text-[8px] uppercase tracking-wide">Aman</span>`
                        }
                    </td>
                `;
                tbody.appendChild(tr);
            });
        }

        function renderMontirTable() {
            const tbody = document.getElementById("montir-table-body");
            tbody.innerHTML = "";

            // Init performance metrics for all known montirs
            const perf = {
                "Andi Pratama": { count: 0, revenue: 0 },
                "Budi Setiawan": { count: 0, revenue: 0 },
                "Ceci Lestari": { count: 0, revenue: 0 },
                "Doni Nugroho": { count: 0, revenue: 0 },
                "Eko Prasetyo": { count: 0, revenue: 0 }
            };

            // Loop sales and aggregate
            sales.forEach(sale => {
                const mechName = sale.mechanic || "Agus Supriatno";
                // If not in performance map, add it
                if (!perf[mechName]) {
                    perf[mechName] = { count: 0, revenue: 0 };
                }

                perf[mechName].count++;

                // Sum up service revenue in this sale
                const splits = sale.splits || [];
                splits.forEach(split => {
                    if (isServiceItem(split)) {
                        perf[mechName].revenue += parseFloat(split.revenue || 0);
                    }
                });
            });

            // Sort by commission desc
            const sortedMontirs = Object.keys(perf).sort((a, b) => perf[b].revenue - perf[a].revenue);

            sortedMontirs.forEach(m => {
                const data = perf[m];
                const comm = data.revenue * 0.10; // 10% commission

                const tr = document.createElement("tr");
                tr.className = "hover:bg-slate-50/50 transition-colors";
                tr.innerHTML = `
                    <td class="px-6 py-4 font-bold text-slate-800">${m}</td>
                    <td class="px-6 py-4 text-center font-bold text-slate-700">${data.count} Antrean</td>
                    <td class="px-6 py-4 text-right text-slate-700">${formatRp(data.revenue)}</td>
                    <td class="px-6 py-4 text-right text-emerald-800 font-extrabold">${formatRp(comm)}</td>
                `;
                tbody.appendChild(tr);
            });
        }

        function renderVoidTable() {
            const tbody = document.getElementById("void-table-body");
            tbody.innerHTML = "";

            if (voids.length === 0) {
                tbody.innerHTML = `
                    <tr>
                        <td colspan="6" class="px-6 py-10 text-center text-slate-400 font-medium">
                            Tidak ada transaksi void terdaftar
                        </td>
                    </tr>
                `;
                return;
            }

            voids.forEach(v => {
                const tr = document.createElement("tr");
                tr.className = "hover:bg-slate-50/50 transition-colors";
                tr.innerHTML = `
                    <td class="px-6 py-4 text-slate-400 font-normal text-xs whitespace-nowrap">${v.timestamp}</td>
                    <td class="px-6 py-4 font-bold text-slate-800 font-mono text-xs">${v.invoice}</td>
                    <td class="px-6 py-4 font-semibold text-slate-600">${v.cashier}</td>
                    <td class="px-6 py-4 text-xs text-slate-500 max-w-xs truncate" title="${v.items || ''}">${v.items || '-'}</td>
                    <td class="px-6 py-4 text-right font-extrabold text-rose-600 whitespace-nowrap">${formatRp(v.amount)}</td>
                    <td class="px-6 py-4 text-xs text-slate-500 font-medium italic">${v.reason || '-'}</td>
                `;
                tbody.appendChild(tr);
        }
    </script>
    @include('partials.footer-scripts')
</body>
</html>
