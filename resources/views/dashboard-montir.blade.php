@include('partials.head', ['title' => 'Dasbor Montir - Bengkel Pro', 'allowedRoles' => ['admin', 'montir']])
<body class="h-full bg-slate-50 flex overflow-hidden">

    <!-- LEFT SIDEBAR -->
    @include('partials.sidebar-montir', ['active' => 'dasbor'])

    <!-- MAIN CONTENT AREA -->
    <main class="flex-1 flex flex-col min-w-0 overflow-y-auto">
        <!-- Top Bar Header -->
        @include('partials.header-montir')

        <!-- Content Body -->
        <div class="p-8 space-y-8">
            
            <!-- Statistics Cards Section -->
            <section class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6">
                <!-- 1. Antrean Servis Hari Ini -->
                <div class="bg-white border border-slate-100 rounded-3xl p-6 shadow-[0_4px_20px_rgba(15,23,42,0.02)]">
                    <span class="text-xs font-semibold text-slate-400 block tracking-wide uppercase">Antrean Hari Ini</span>
                    <div class="flex items-baseline gap-1 mt-2">
                        <span class="text-3xl font-extrabold text-slate-800 tracking-tight">8</span>
                        <span class="text-xs font-semibold text-slate-400 ml-1">motor</span>
                    </div>
                </div>

                <!-- 2. Dalam Pengerjaan -->
                <div class="bg-white border border-slate-100 rounded-3xl p-6 shadow-[0_4px_20px_rgba(15,23,42,0.02)]">
                    <span class="text-xs font-semibold text-slate-400 block tracking-wide uppercase">Dalam Pengerjaan</span>
                    <div class="flex items-baseline gap-1.5 mt-2">
                        <span class="text-3xl font-extrabold text-slate-800 tracking-tight">3</span>
                        <span class="text-xs font-semibold text-slate-400">motor</span>
                        <span class="text-[9px] font-extrabold text-blue-700 bg-blue-50/50 px-2 py-0.5 rounded border border-blue-200 uppercase tracking-wider ml-1.5">Aktif</span>
                    </div>
                </div>

                <!-- 3. Selesai Hari Ini -->
                <div class="bg-white border border-slate-100 rounded-3xl p-6 shadow-[0_4px_20px_rgba(15,23,42,0.02)]">
                    <span class="text-xs font-semibold text-slate-400 block tracking-wide uppercase">Selesai Hari Ini</span>
                    <div class="flex items-baseline gap-1.5 mt-2">
                        <span class="text-3xl font-extrabold text-slate-800 tracking-tight">5</span>
                        <span class="text-xs font-semibold text-slate-400">motor</span>
                        <span class="text-xs font-extrabold text-[#12A26A] ml-1.5">+2</span>
                    </div>
                </div>

                <!-- 4. Estimasi Waktu Rata-rata -->
                <div class="bg-white border border-slate-100 rounded-3xl p-6 shadow-[0_4px_20px_rgba(15,23,42,0.02)] flex flex-col justify-between">
                    <span class="text-xs font-semibold text-slate-400 block tracking-wide uppercase">Estimasi Waktu</span>
                    <div class="flex items-baseline gap-1 mt-2">
                        <span class="text-3xl font-extrabold text-slate-800 tracking-tight">45</span>
                        <span class="text-xs font-semibold text-slate-400 ml-1">menit</span>
                    </div>
                </div>
            </section>

            <!-- Two Column Layout: Antrean Table + Quick Actions -->
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
                
                <!-- Antrean Servis Table (2/3 width) -->
                <section class="lg:col-span-2 bg-white border border-slate-100 rounded-3xl p-6 shadow-[0_4px_20px_rgba(15,23,42,0.02)]">
                    <div class="flex items-center justify-between mb-6">
                        <div>
                            <h3 class="text-lg font-bold text-slate-800">Antrean Servis Hari Ini</h3>
                            <p class="text-sm text-slate-500 mt-1">Daftar motor yang menunggu pengerjaan</p>
                        </div>
                        <span class="text-[10px] font-extrabold text-slate-500 bg-slate-100 px-3 py-1 rounded-full uppercase tracking-wider">Real-time</span>
                    </div>

                    <!-- Table -->
                    <div class="overflow-x-auto">
                        <table class="w-full text-sm">
                            <thead>
                                <tr class="text-xs font-semibold text-slate-400 uppercase tracking-wider border-b border-slate-100">
                                    <th class="text-left py-3">No. Polisi</th>
                                    <th class="text-left py-3">Tipe Motor</th>
                                    <th class="text-left py-3">Keluhan</th>
                                    <th class="text-left py-3">Status</th>
                                    <th class="text-right py-3">Aksi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-50">
                                <tr class="hover:bg-slate-50/50 transition-colors">
                                    <td class="py-3.5 font-semibold text-slate-800">B 4812 TXL</td>
                                    <td class="py-3.5 text-slate-600">Honda Vario 125</td>
                                    <td class="py-3.5 text-slate-600">Ganti oli + servis rutin</td>
                                    <td class="py-3.5">
                                        <span class="inline-flex items-center gap-1 px-2.5 py-1 bg-blue-50 text-blue-700 border border-blue-100 rounded-full text-[10px] font-extrabold uppercase">
                                            <span class="w-1.5 h-1.5 bg-blue-500 rounded-full"></span> Proses
                                        </span>
                                    </td>
                                    <td class="py-3.5 text-right">
                                        <button class="text-xs font-bold text-[#1E6F5C] hover:text-[#005D3F] hover:underline transition-all cursor-pointer">Ambil</button>
                                    </td>
                                </tr>
                                <tr class="hover:bg-slate-50/50 transition-colors">
                                    <td class="py-3.5 font-semibold text-slate-800">B 3241 YZA</td>
                                    <td class="py-3.5 text-slate-600">Yamaha NMAX</td>
                                    <td class="py-3.5 text-slate-600">Ganti kampas rem depan</td>
                                    <td class="py-3.5">
                                        <span class="inline-flex items-center gap-1 px-2.5 py-1 bg-amber-50 text-amber-700 border border-amber-100 rounded-full text-[10px] font-extrabold uppercase">
                                            <span class="w-1.5 h-1.5 bg-amber-500 rounded-full"></span> Menunggu
                                        </span>
                                    </td>
                                    <td class="py-3.5 text-right">
                                        <button class="text-xs font-bold text-[#1E6F5C] hover:text-[#005D3F] hover:underline transition-all cursor-pointer">Ambil</button>
                                    </td>
                                </tr>
                                <tr class="hover:bg-slate-50/50 transition-colors">
                                    <td class="py-3.5 font-semibold text-slate-800">B 1098 CDE</td>
                                    <td class="py-3.5 text-slate-600">Honda Beat</td>
                                    <td class="py-3.5 text-slate-600">Tune-up + bersih CVT</td>
                                    <td class="py-3.5">
                                        <span class="inline-flex items-center gap-1 px-2.5 py-1 bg-green-50 text-green-700 border border-green-100 rounded-full text-[10px] font-extrabold uppercase">
                                            <span class="w-1.5 h-1.5 bg-green-500 rounded-full"></span> Selesai
                                        </span>
                                    </td>
                                    <td class="py-3.5 text-right">
                                        <span class="text-xs text-slate-400">-</span>
                                    </td>
                                </tr>
                                <tr class="hover:bg-slate-50/50 transition-colors">
                                    <td class="py-3.5 font-semibold text-slate-800">B 7654 FGH</td>
                                    <td class="py-3.5 text-slate-600">Honda PCX 160</td>
                                    <td class="py-3.5 text-slate-600">Ganti ban depan + spooring</td>
                                    <td class="py-3.5">
                                        <span class="inline-flex items-center gap-1 px-2.5 py-1 bg-amber-50 text-amber-700 border border-amber-100 rounded-full text-[10px] font-extrabold uppercase">
                                            <span class="w-1.5 h-1.5 bg-amber-500 rounded-full"></span> Menunggu
                                        </span>
                                    </td>
                                    <td class="py-3.5 text-right">
                                        <button class="text-xs font-bold text-[#1E6F5C] hover:text-[#005D3F] hover:underline transition-all cursor-pointer">Ambil</button>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </section>

                <!-- Quick Actions & Info (1/3 width) -->
                <section class="space-y-6">
                    <!-- Quick Actions Card -->
                    <div class="bg-white border border-slate-100 rounded-3xl p-6 shadow-[0_4px_20px_rgba(15,23,42,0.02)]">
                        <h3 class="text-lg font-bold text-slate-800 mb-4">Aksi Cepat</h3>
                        <div class="space-y-3">
                            <button class="w-full bg-[#1E6F5C] hover:bg-[#005D3F] text-white font-semibold text-sm py-3 px-4 rounded-xl transition-all shadow-md shadow-emerald-950/10 cursor-pointer flex items-center justify-center gap-2">
                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-4 h-4">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" />
                                </svg>
                                Ambil Antrean Berikutnya
                            </button>
                            <button class="w-full bg-slate-100 hover:bg-slate-200 text-slate-700 font-semibold text-sm py-3 px-4 rounded-xl transition-all cursor-pointer flex items-center justify-center gap-2">
                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-4 h-4">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" />
                                </svg>
                                Tandai Selesai
                            </button>
                        </div>
                    </div>

                    <!-- Stok Kritis Card -->
                    <div class="bg-white border border-slate-100 rounded-3xl p-6 shadow-[0_4px_20px_rgba(15,23,42,0.02)]">
                        <h3 class="text-lg font-bold text-slate-800 mb-4">Stok Perlu Diwaspadai</h3>
                        <div class="space-y-3">
                            <div class="flex items-center justify-between p-3 bg-amber-50/50 border border-amber-100/60 rounded-xl">
                                <div>
                                    <p class="text-sm font-semibold text-slate-800">Filter Udara Vario</p>
                                    <p class="text-xs text-slate-500 mt-0.5">Rak B-1</p>
                                </div>
                                <span class="text-xs font-extrabold text-amber-700 bg-amber-100/50 px-2 py-0.5 rounded">1 Pcs</span>
                            </div>
                            <div class="flex items-center justify-between p-3 bg-rose-50/50 border border-rose-100/60 rounded-xl">
                                <div>
                                    <p class="text-sm font-semibold text-slate-800">Kampas Rem NMAX</p>
                                    <p class="text-xs text-slate-500 mt-0.5">Rak A-3</p>
                                </div>
                                <span class="text-xs font-extrabold text-rose-700 bg-rose-100/50 px-2 py-0.5 rounded">0 Pcs</span>
                            </div>
                        </div>
                    </div>
                </section>
            </div>
        </div>
    </main>
</body>
</html>
