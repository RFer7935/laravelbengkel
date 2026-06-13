@include('partials.head', ['title' => 'Dasbor Gudang - Bengkel Pro', 'allowedRoles' => ['admin', 'gudang']])
<body class="h-full bg-slate-50 flex overflow-hidden">

    <!-- LEFT SIDEBAR -->
    @include('partials.sidebar-warehouse', ['active' => 'dasbor'])

    <!-- MAIN CONTENT AREA -->
    <main class="flex-1 flex flex-col min-w-0 overflow-y-auto">
        <!-- Top Bar Header -->
        @include('partials.header-warehouse')

        <!-- Content Body -->
        <div class="p-8 space-y-8">
            
            <!-- Statistics Cards Section -->
            <section class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6">
                <!-- 1. Total Suku Cadang -->
                <div class="bg-white border border-slate-100 rounded-3xl p-6 shadow-[0_4px_20px_rgba(15,23,42,0.02)]">
                    <span class="text-xs font-semibold text-slate-400 block tracking-wide uppercase">Total Suku Cadang</span>
                    <div class="flex items-baseline gap-1 mt-2">
                        <span id="stat-total-sparepart" class="text-3xl font-extrabold text-slate-800 tracking-tight">1.240</span>
                        <span class="text-xs font-semibold text-slate-400 ml-1">item</span>
                        <span class="text-xs font-extrabold text-[#12A26A] ml-2">+5%</span>
                    </div>
                </div>

                <!-- 2. Stok Rendah -->
                <div class="bg-white border border-slate-100 rounded-3xl p-6 shadow-[0_4px_20px_rgba(15,23,42,0.02)]">
                    <span class="text-xs font-semibold text-slate-400 block tracking-wide uppercase">Stok Rendah</span>
                    <div class="flex items-baseline gap-1.5 mt-2">
                        <span id="stat-stok-rendah" class="text-3xl font-extrabold text-slate-800 tracking-tight">3</span>
                        <span class="text-xs font-semibold text-slate-400">item</span>
                        <span class="text-[9px] font-extrabold text-amber-700 bg-amber-50/50 px-2 py-0.5 rounded border border-amber-200 uppercase tracking-wider ml-1.5">Peringatan</span>
                    </div>
                </div>

                <!-- 3. Permintaan Pengeluaran -->
                <div class="bg-white border border-slate-100 rounded-3xl p-6 shadow-[0_4px_20px_rgba(15,23,42,0.02)]">
                    <span class="text-xs font-semibold text-slate-400 block tracking-wide uppercase">Permintaan Pengeluaran</span>
                    <div class="flex items-baseline gap-1.5 mt-2">
                        <span class="text-3xl font-extrabold text-slate-800 tracking-tight">2</span>
                        <span class="text-xs font-semibold text-slate-400">berkas</span>
                        <span class="text-[9px] font-extrabold text-blue-700 bg-blue-50/50 px-2 py-0.5 rounded border border-blue-200 uppercase tracking-wider ml-1.5">Baru</span>
                    </div>
                </div>

                <!-- 4. Kapasitas Rak -->
                <div class="bg-white border border-slate-100 rounded-3xl p-6 shadow-[0_4px_20px_rgba(15,23,42,0.02)] flex flex-col justify-between">
                    <div>
                        <span class="text-xs font-semibold text-slate-400 block tracking-wide uppercase">Lokasi Rak Terisi</span>
                        <span class="text-3xl font-extrabold text-slate-800 tracking-tight mt-2 block">18/24</span>
                    </div>
                    <!-- Capacity bar -->
                    <div class="w-full bg-slate-100 rounded-full h-2 mt-4 overflow-hidden">
                        <div class="bg-[#13B077] h-2 rounded-full" style="width: 75%"></div>
                    </div>
                </div>
            </section>

            <!-- Quick Actions ("Aksi Cepat") Section -->
            <section>
                <h2 class="text-lg font-bold text-slate-800 tracking-tight mb-4">Aksi Cepat Gudang</h2>
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6">
                    
                    <!-- 1. Penerimaan Baru -->
                    <a href="{{ route('warehouse.receiving') }}" class="bg-[#006341] hover:bg-[#005034] text-white p-6 rounded-2xl flex flex-col items-center justify-center text-center shadow-lg shadow-emerald-950/10 hover:shadow-xl hover:-translate-y-0.5 transition-all duration-200 cursor-pointer">
                        <div class="w-11 h-11 bg-white/10 rounded-full flex items-center justify-center mb-3">
                            <!-- Plus Icon -->
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" class="w-6 h-6">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
                            </svg>
                        </div>
                        <span class="text-sm font-bold">Penerimaan Barang</span>
                    </a>

                    <!-- 2. Pindah Rak -->
                    <a href="{{ route('warehouse.rack') }}" class="bg-white hover:bg-slate-50 border border-slate-100 p-6 rounded-2xl flex flex-col items-center justify-center text-center shadow-[0_4px_20px_rgba(15,23,42,0.01)] hover:shadow-md hover:-translate-y-0.5 transition-all duration-200 cursor-pointer text-slate-700">
                        <div class="w-11 h-11 bg-emerald-50 rounded-full flex items-center justify-center mb-3 text-[#12A26A]">
                            <!-- Arrows Icon -->
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-6 h-6">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M7.5 21 3 16.5m0 0L7.5 12M3 16.5h13.5m0-13.5L21 7.5m0 0L16.5 12M21 7.5H7.5" />
                            </svg>
                        </div>
                        <span class="text-sm font-bold">Perpindahan Rak</span>
                    </a>

                    <!-- 3. Mulai Opname -->
                    <a href="{{ route('warehouse.stock-opname') }}" class="bg-white hover:bg-slate-50 border border-slate-100 p-6 rounded-2xl flex flex-col items-center justify-center text-center shadow-[0_4px_20px_rgba(15,23,42,0.01)] hover:shadow-md hover:-translate-y-0.5 transition-all duration-200 cursor-pointer text-slate-700">
                        <div class="w-11 h-11 bg-emerald-50 rounded-full flex items-center justify-center mb-3 text-[#12A26A]">
                            <!-- Clipboard Icon -->
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-6 h-6">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h3.75M9 15h3.75M9 18h3.75m3 .75H18a2.25 2.25 0 0 0 2.25-2.25V6.108c0-1.135-.845-2.098-1.976-2.192a48.424 48.424 0 0 0-1.123-.08m-5.801 0c-.065.21-.1.433-.1.664 0 .414.336.75.75.75h4.5a.75.75 0 0 0 .75-.75 2.25 2.25 0 0 0-.1-.664m-5.8 0A2.251 2.251 0 0 1 13.5 2.25H15c1.03 0 1.9.693 2.166 1.638" />
                            </svg>
                        </div>
                        <span class="text-sm font-bold">Mulai Stock Opname</span>
                    </a>

                    <!-- 4. Laporan Stok -->
                    <button class="bg-white hover:bg-slate-50 border border-slate-100 p-6 rounded-2xl flex flex-col items-center justify-center text-center shadow-[0_4px_20px_rgba(15,23,42,0.01)] hover:shadow-md hover:-translate-y-0.5 transition-all duration-200 cursor-pointer text-slate-700">
                        <div class="w-11 h-11 bg-emerald-50 rounded-full flex items-center justify-center mb-3 text-[#12A26A]">
                            <!-- Chart Icon -->
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-6 h-6">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M7.5 14.25v2.25m3-4.5v4.5m3-6.75v6.75m3-9v9M6 20.25h12A2.25 2.25 0 0 0 20.25 18V6A2.25 2.25 0 0 0 18 3.75H6A2.25 2.25 0 0 0 3.75 6v12A2.25 2.25 0 0 0 6 20.25Z" />
                            </svg>
                        </div>
                        <span class="text-sm font-bold">Laporan Stok</span>
                    </button>

                </div>
            </section>

            <!-- Table Section ("Penerimaan Barang Terakhir") -->
            <section>
                <div class="flex justify-between items-center mb-4">
                    <h2 class="text-lg font-bold text-slate-800 tracking-tight">Penerimaan Barang Terakhir (Bon Beli)</h2>
                    <a href="#" class="text-xs font-bold text-[#12A26A] hover:text-[#0e7d51] flex items-center gap-1 transition-colors">
                        <span>Lihat Semua</span>
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" class="w-3 h-3">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5 21 12m0 0-7.5 7.5M21 12H3" />
                        </svg>
                    </a>
                </div>

                <!-- Table Card Container -->
                <div class="bg-white border border-slate-100 rounded-3xl shadow-[0_4px_25px_rgba(15,23,42,0.015)] overflow-hidden">
                    <div class="overflow-x-auto">
                        <table class="w-full border-collapse text-left text-sm text-slate-600">
                            <thead>
                                <tr class="bg-slate-50/50 border-b border-slate-100 text-[10px] font-bold text-slate-400 tracking-wider uppercase select-none">
                                    <th class="px-6 py-4">Waktu / Tanggal</th>
                                    <th class="px-6 py-4">No. Bon</th>
                                    <th class="px-6 py-4">Supplier</th>
                                    <th class="px-6 py-4">Jumlah Item</th>
                                    <th class="px-6 py-4 text-center">Status</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-50 font-medium">
                                <!-- Row 1 -->
                                <tr class="hover:bg-slate-50/40 transition-colors">
                                    <td class="px-6 py-4 text-slate-400 font-normal">10:30 WIB</td>
                                    <td class="px-6 py-4 text-slate-800 font-semibold">BON-20260605-001</td>
                                    <td class="px-6 py-4 text-slate-500 font-normal">PT Astra Otoparts</td>
                                    <td class="px-6 py-4 text-slate-850">120 Pcs (Oli Shell & Kampas)</td>
                                    <td class="px-6 py-4 text-center">
                                        <span class="inline-flex items-center px-3 py-1 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-100/50 text-[10px] font-extrabold uppercase tracking-wide">
                                            Selesai
                                        </span>
                                    </td>
                                </tr>
                                <!-- Row 2 -->
                                <tr class="hover:bg-slate-50/40 transition-colors">
                                    <td class="px-6 py-4 text-slate-400 font-normal">09:15 WIB</td>
                                    <td class="px-6 py-4 text-slate-800 font-semibold">BON-20260605-002</td>
                                    <td class="px-6 py-4 text-slate-500 font-normal">Sinar Jaya Motor</td>
                                    <td class="px-6 py-4 text-slate-850">50 Pcs (Aki GS & Rantai)</td>
                                    <td class="px-6 py-4 text-center">
                                        <span class="inline-flex items-center px-3 py-1 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-100/50 text-[10px] font-extrabold uppercase tracking-wide">
                                            Selesai
                                        </span>
                                    </td>
                                </tr>
                                <!-- Row 3 -->
                                <tr class="hover:bg-slate-50/40 transition-colors">
                                    <td class="px-6 py-4 text-slate-400 font-normal">Kemarin, 14:00</td>
                                    <td class="px-6 py-4 text-slate-800 font-semibold">BON-20260604-005</td>
                                    <td class="px-6 py-4 text-slate-500 font-normal">Yamaha Genuine Parts</td>
                                    <td class="px-6 py-4 text-slate-850">80 Pcs (Filter Udara & V-Belt)</td>
                                    <td class="px-6 py-4 text-center">
                                        <span class="inline-flex items-center px-3 py-1 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-100/50 text-[10px] font-extrabold uppercase tracking-wide">
                                            Selesai
                                        </span>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </section>

        </div>
    </main>

    <!-- Profile & Stats Synchronization -->
    <script>
        document.addEventListener("DOMContentLoaded", () => {
            // Sync statistics
            const products = JSON.parse(localStorage.getItem("bengkel_products") || "[]");
            const batches = JSON.parse(localStorage.getItem("bengkel_batches") || "[]");

            let lowStockCount = 0;
            let totalSpareparts = 0;
            if (products.length > 0) {
                products.forEach(p => {
                    const matchedBatches = batches.filter(b => b.product === p.name || b.name === p.name);
                    const totalRemaining = matchedBatches.reduce((acc, b) => acc + parseFloat(b.remaining || b.qty || 0), 0);
                    totalSpareparts += totalRemaining;
                    if (totalRemaining <= 5) {
                        lowStockCount++;
                    }
                });
            } else {
                lowStockCount = 3;
                totalSpareparts = 1240;
            }

            const totalSparepartEl = document.getElementById("stat-total-sparepart");
            const lowStockEl = document.getElementById("stat-stok-rendah");
            
            if (totalSparepartEl && products.length > 0) totalSparepartEl.innerText = new Intl.NumberFormat('id-ID').format(totalSpareparts);
            if (lowStockEl) lowStockEl.innerText = lowStockCount;
        });
    </script>
    @include('partials.footer-scripts')
</body>
</html>
