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

    <!-- JS Report Engine: Real DB data for M7 (Komisi Montir), localStorage fallback for other tabs -->
    <script>
        let currentTab = "laba-rugi";

        function formatRp(val) {
            return new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', minimumFractionDigits: 0 }).format(val).replace(/,00$/, '').replace('IDR', 'Rp');
        }

        function switchTab(tabName) {
            currentTab = tabName;
            ['laba-rugi','stok','montir','void'].forEach(t => {
                document.getElementById(`tab-content-${t}`).classList.add('hidden');
                document.getElementById(`tab-btn-${t}`).className = 'pb-3 border-b-2 border-transparent hover:text-slate-600 focus:outline-none transition-all';
            });
            document.getElementById(`tab-content-${tabName}`).classList.remove('hidden');
            document.getElementById(`tab-btn-${tabName}`).className = 'pb-3 border-b-2 border-emerald-600 text-emerald-800 focus:outline-none transition-all font-bold';
        }

        document.addEventListener('DOMContentLoaded', () => {
            const now = new Date();
            const dateEl = document.querySelector('.header-date-text');
            if (dateEl) dateEl.innerText = now.toLocaleDateString('id-ID', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' });

            // Load Komisi Montir from DB (M7)
            loadMontirTable();
        });

        async function loadMontirTable() {
            const tbody = document.getElementById('montir-table-body');
            tbody.innerHTML = '<tr><td colspan="4" class="px-6 py-10 text-center text-slate-400">Memuat data...</td></tr>';

            try {
                // Get employees (mechanics) + commissions
                const [empRes, commRes] = await Promise.all([
                    fetch('/api/employees'),
                    fetch('/api/commissions')
                ]);
                const employees = await empRes.json();
                const commissions = await commRes.json();

                // Aggregate commission per employee
                const perf = {};
                (employees || []).forEach(e => { perf[e.id] = { name: e.name, count: 0, revenue: 0, commission: 0 }; });
                (commissions || []).forEach(c => {
                    const eid = c.employee_id || c.employee?.id;
                    if (perf[eid]) {
                        perf[eid].count++;
                        const rev = parseFloat(c.service_revenue || c.amount || 0);
                        perf[eid].revenue += rev;
                        perf[eid].commission += parseFloat(c.commission_amount || c.commission || 0);
                    }
                });

                const sorted = Object.values(perf).sort((a, b) => b.commission - a.commission);
                tbody.innerHTML = '';
                if (sorted.length === 0) {
                    tbody.innerHTML = '<tr><td colspan="4" class="px-6 py-10 text-center text-slate-400">Belum ada data komisi</td></tr>';
                    return;
                }
                sorted.forEach(p => {
                    const tr = document.createElement('tr');
                    tr.className = 'hover:bg-slate-50/50 transition-colors';
                    tr.innerHTML = `
                        <td class="px-6 py-4 font-bold text-slate-800">${p.name}</td>
                        <td class="px-6 py-4 text-center font-bold text-slate-700">${p.count} Antrean</td>
                        <td class="px-6 py-4 text-right text-slate-700">${formatRp(p.revenue)}</td>
                        <td class="px-6 py-4 text-right text-emerald-800 font-extrabold">${formatRp(p.commission)}</td>
                    `;
                    tbody.appendChild(tr);
                });
            } catch (e) {
                tbody.innerHTML = '<tr><td colspan="4" class="px-6 py-10 text-center text-rose-500">Gagal memuat data komisi</td></tr>';
                console.error('Load montir fail:', e);
            }
        }
    </script>
    @include('partials.footer-scripts')
</body>
</html>
