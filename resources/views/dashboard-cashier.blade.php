@include('partials.head', ['title' => 'Dasbor Kasir - Bengkel Pro', 'allowedRoles' => ['admin', 'kasir']])
<body class="h-full bg-slate-50 flex overflow-hidden">

    <!-- LEFT SIDEBAR -->
    @include('partials.sidebar-cashier', ['active' => 'dasbor'])

    <!-- MAIN CONTENT AREA -->
    <main class="flex-1 flex flex-col min-w-0 overflow-y-auto">
        <!-- Top Bar Header -->
        @include('partials.header-cashier')

        <!-- Content Body -->
        <div class="p-8 space-y-8">
            
            <!-- Statistics Cards Section -->
            <section class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6">
                <!-- 1. Transaksi Hari Ini -->
                <div class="bg-white border border-slate-100 rounded-3xl p-6 shadow-[0_4px_20px_rgba(15,23,42,0.02)]">
                    <span class="text-xs font-semibold text-slate-400 block tracking-wide uppercase">Transaksi Hari Ini</span>
                    <div class="flex items-baseline gap-1 mt-2">
                        <span id="stat-tx-count" class="text-3xl font-extrabold text-slate-800 tracking-tight">24</span>
                        <span class="text-xs font-extrabold text-[#12A26A] ml-1.5">+12%</span>
                    </div>
                </div>

                <!-- 2. Omzet Hari Ini -->
                <div class="bg-white border border-slate-100 rounded-3xl p-6 shadow-[0_4px_20px_rgba(15,23,42,0.02)]">
                    <span class="text-xs font-semibold text-slate-400 block tracking-wide uppercase">Omzet Hari Ini</span>
                    <div class="mt-2">
                        <span id="stat-omset" class="text-3xl font-extrabold text-slate-800 tracking-tight">Rp 4.250.000</span>
                    </div>
                </div>

                <!-- 3. Stok Rendah -->
                <div class="bg-white border border-slate-100 rounded-3xl p-6 shadow-[0_4px_20px_rgba(15,23,42,0.02)]">
                    <span class="text-xs font-semibold text-slate-400 block tracking-wide uppercase">Stok Rendah</span>
                    <div class="flex items-baseline gap-1.5 mt-2">
                        <span id="stat-stok-rendah" class="text-3xl font-extrabold text-slate-800 tracking-tight">3</span>
                        <span class="text-xs font-semibold text-slate-400">iteô</span>
                        <span class="text-[9px] font-extrabold text-amber-700 bg-amber-50/50 px-2 py-0.5 rounded border border-amber-200 uppercase tracking-wider ml-1.5">Peringatan</span>
                    </div>
                </div>

                <!-- 4. Montir Hadir -->
                <div class="bg-white border border-slate-100 rounded-3xl p-6 shadow-[0_4px_20px_rgba(15,23,42,0.02)] flex flex-col justify-between">
                    <div>
                        <span class="text-xs font-semibold text-slate-400 block tracking-wide uppercase">Montir Hadir</span>
                        <span class="text-3xl font-extrabold text-slate-800 tracking-tight mt-2 block">4/5</span>
                    </div>
                    <!-- Avatars stack (identical plain color placeholders matching the screenshot exactly) -->
                    <div class="flex items-center -space-x-1.5 mt-3">
                        <div class="w-7 h-7 rounded-full bg-[#D8E1E8] border-2 border-white shadow-sm shrink-0"></div>
                        <div class="w-7 h-7 rounded-full bg-[#D8E1E8] border-2 border-white shadow-sm shrink-0"></div>
                        <div class="w-7 h-7 rounded-full bg-[#D8E1E8] border-2 border-white shadow-sm shrink-0"></div>
                        <div class="w-7 h-7 rounded-full bg-[#D8E1E8] border-2 border-white shadow-sm shrink-0"></div>
                        <!-- Absent slot -->
                        <div class="w-7 h-7 rounded-full bg-[#4A5E70] border-2 border-white shadow-sm shrink-0"></div>
                    </div>
                </div>
            </section>

            <!-- Quick Actions ("Aksi Cepat") Section -->
            <section>
                <h2 class="text-lg font-bold text-slate-800 tracking-tight mb-4">Aksi Cepat</h2>
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6">
                    
                    <!-- 1. Transaksi Baru (Active Highlighted) -->
                    <a href="{{ route('pos.transaction') }}" class="bg-[#006341] hover:bg-[#005034] text-white p-6 rounded-2xl flex flex-col items-center justify-center text-center shadow-lg shadow-emerald-950/10 hover:shadow-xl hover:-translate-y-0.5 transition-all duration-200 cursor-pointer">
                        <div class="w-11 h-11 bg-white/10 rounded-full flex items-center justify-center mb-3">
                            <!-- Plus Icon -->
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" class="w-6 h-6">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
                            </svg>
                        </div>
                        <span class="text-sm font-bold">Transaksi Baru</span>
                    </a>

                    <!-- 2. Cek Stok -->
                    <button class="bg-white hover:bg-slate-50 border border-slate-100 p-6 rounded-2xl flex flex-col items-center justify-center text-center shadow-[0_4px_20px_rgba(15,23,42,0.01)] hover:shadow-md hover:-translate-y-0.5 transition-all duration-200 cursor-pointer text-slate-700">
                        <div class="w-11 h-11 bg-emerald-50 rounded-full flex items-center justify-center mb-3 text-[#12A26A]">
                            <!-- Search Icon -->
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-6 h-6">
                                <path stroke-linecap="round" stroke-linejoin="round" d="m21 21-5.197-5.197m0 0A7.5 7.5 0 1 0 5.196 5.196a7.5 7.5 0 0 0 10.637 10.637Z" />
                            </svg>
                        </div>
                        <span class="text-sm font-bold">Cek Stok</span>
                    </button>

                    <!-- 3. Absensi -->
                    <button class="bg-white hover:bg-slate-50 border border-slate-100 p-6 rounded-2xl flex flex-col items-center justify-center text-center shadow-[0_4px_20px_rgba(15,23,42,0.01)] hover:shadow-md hover:-translate-y-0.5 transition-all duration-200 cursor-pointer text-slate-700">
                        <div class="w-11 h-11 bg-emerald-50 rounded-full flex items-center justify-center mb-3 text-[#12A26A]">
                            <!-- Calendar Icon -->
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-6 h-6">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 0 1 2.25-2.25h13.5A2.25 2.25 0 0 1 21 7.5v11.25m-18 0A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75m-18 0v-7.5A2.25 2.25 0 0 1 5.25 9h13.5A2.25 2.25 0 0 1 21 11.25v7.5m-9-6h.008v.008H12v-.008ZM12 15h.008v.008H12V15Zm0 2.25h.008v.008H12v-.008ZM9.75 15h.008v.008H9.75V15Zm0 2.25h.008v.008H9.75v-.008ZM7.5 15h.008v.008H7.5V15Zm0 2.25h.008v.008H7.5v-.008Zm6.75-4.5h.008v.008h-.008v-.008Zm0 2.25h.008v.008h-.008V15Zm0 2.25h.008v.008h-.008v-.008Zm2.25-4.5h.008v.008H16.5v-.008Zm0 2.25h.008v.008H16.5V15Z" />
                            </svg>
                        </div>
                        <span class="text-sm font-bold">Absensi</span>
                    </button>

                    <!-- 4. Catat Pengeluaran -->
                    <button class="bg-white hover:bg-slate-50 border border-slate-100 p-6 rounded-2xl flex flex-col items-center justify-center text-center shadow-[0_4px_20px_rgba(15,23,42,0.01)] hover:shadow-md hover:-translate-y-0.5 transition-all duration-200 cursor-pointer text-slate-700">
                        <div class="w-11 h-11 bg-emerald-50 rounded-full flex items-center justify-center mb-3 text-[#12A26A]">
                            <!-- Document Icon -->
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-6 h-6">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 0 0-3.375-3.375h-1.5A1.125 1.125 0 0 1 13.5 7.125v-1.5A3.375 3.375 0 0 0 10.125 2.25H8.25m0 12.75h7.5m-7.5 3H12M10.5 2.25H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 0 0-9-9Z" />
                            </svg>
                        </div>
                        <span class="text-sm font-bold">Catat Pengeluaran</span>
                    </button>

                </div>
            </section>

            <!-- Table Section ("Transaksi Terakhir") -->
            <section>
                <div class="flex justify-between items-center mb-4">
                    <h2 class="text-lg font-bold text-slate-800 tracking-tight">Transaksi Terakhir</h2>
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
                                    <th class="px-6 py-4">Waktu</th>
                                    <th class="px-6 py-4">Plat Nomor</th>
                                    <th class="px-6 py-4">Ringkasan Item</th>
                                    <th class="px-6 py-4 text-right">Total</th>
                                    <th class="px-6 py-4 text-center">Status</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-50 font-medium">
                                <!-- Row 1 -->
                                <tr class="hover:bg-slate-50/40 transition-colors">
                                    <td class="px-6 py-4 text-slate-400 font-normal">14:20</td>
                                    <td class="px-6 py-4 text-slate-800 font-semibold">B 1234 XYZ</td>
                                    <td class="px-6 py-4 text-slate-500 font-normal">Omi AHM, Kanvas Rem</td>
                                    <td class="px-6 py-4 text-right text-slate-800 font-semibold">Rp 125.000</td>
                                    <td class="px-6 py-4 text-center">
                                        <span class="inline-flex items-center px-3 py-1 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-100/50 text-[10px] font-extrabold uppercase tracking-wide">
                                            Lunas
                                        </span>
                                    </td>
                                </tr>
                                <!-- Row 2 -->
                                <tr class="hover:bg-slate-50/40 transition-colors">
                                    <td class="px-6 py-4 text-slate-400 font-normal">13:45</td>
                                    <td class="px-6 py-4 text-slate-800 font-semibold">F 5678 AA</td>
                                    <td class="px-6 py-4 text-slate-500 font-normal">Servis Ringan, Ganti Ban</td>
                                    <td class="px-6 py-4 text-right text-slate-800 font-semibold">Rp 450.000</td>
                                    <td class="px-6 py-4 text-center">
                                        <span class="inline-flex items-center px-3 py-1 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-100/50 text-[10px] font-extrabold uppercase tracking-wide">
                                            Lunas
                                        </span>
                                    </td>
                                </tr>
                                <!-- Row 3 -->
                                <tr class="hover:bg-slate-50/40 transition-colors">
                                    <td class="px-6 py-4 text-slate-400 font-normal">13:10</td>
                                    <td class="px-6 py-4 text-slate-800 font-semibold">D 9012 BC</td>
                                    <td class="px-6 py-4 text-slate-500 font-normal">Aki MF, Busi Denso</td>
                                    <td class="px-6 py-4 text-right text-slate-800 font-semibold">Rp 310.000</td>
                                    <td class="px-6 py-4 text-center">
                                        <span class="inline-flex items-center px-3 py-1 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-100/50 text-[10px] font-extrabold uppercase tracking-wide">
                                            Lunas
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
            // Sync dynamic statistics
            const sales = JSON.parse(localStorage.getItem("bengkel_sales") || "[]");
            
            // Count today's transactions
            const txCount = 24 + sales.length;
            const salesTotal = sales.reduce((acc, s) => acc + parseFloat(s.grandTotal || 0), 0);
            const totalOmset = 4250000 + salesTotal;

            const formatRp = val => new Intl.NumberFormat('id-ID', {
                style: 'currency', currency: 'IDR', minimumFractionDigits: 0
            }).format(val).replace(/,00$/, '').replace('IDR', 'Rp');

            const txCountEl = document.getElementById("stat-tx-count");
            const omsetEl = document.getElementById("stat-omset");
            if (txCountEl) txCountEl.innerText = txCount;
            if (omsetEl) omsetEl.innerText = formatRp(totalOmset);

            // Sync low stock count
            const products = JSON.parse(localStorage.getItem("bengkel_products") || "[]");
            const batches = JSON.parse(localStorage.getItem("bengkel_batches") || "[]");
            
            let lowStockCount = 0;
            if (products.length > 0) {
                products.forEach(p => {
                    const matchedBatches = batches.filter(b => b.product === p.name || b.name === p.name);
                    const totalRemaining = matchedBatches.reduce((acc, b) => acc + parseFloat(b.remaining || b.qty || 0), 0);
                    if (totalRemaining <= 5) {
                        lowStockCount++;
                    }
                });
            } else {
                lowStockCount = 3; // default
            }
            const lowStockEl = document.getElementById("stat-stok-rendah");
            if (lowStockEl) lowStockEl.innerText = lowStockCount;
        });
    </script>
    @include('partials.footer-scripts')
</body>
</html>
