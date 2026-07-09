@include('partials.head', ['title' => 'Dasbor Admin - Bengkel Pro', 'allowedRoles' => ['admin']])

<body class="h-full bg-slate-50 flex overflow-hidden">

    <!-- LEFT SIDEBAR -->
    @include('partials.sidebar-admin', ['active' => 'dasbor'])

    <!-- MAIN CONTENT AREA -->
    <main class="flex-1 flex flex-col min-w-0 overflow-y-auto">
        <!-- Top Bar Header -->
        @include('partials.header-admin')

        <!-- Content Body -->
        <div class="p-8 space-y-8">
            
            <!-- Welcome banner -->
            <div class="bg-gradient-to-r from-emerald-800 to-emerald-950 rounded-3xl p-8 text-white relative overflow-hidden shadow-lg">
                <!-- Blurred decor -->
                <div class="absolute -right-10 -top-10 w-48 h-48 rounded-full bg-emerald-500/20 blur-2xl"></div>
                
                <div class="relative z-10 max-w-lg">
                    <span class="inline-block text-xs font-bold bg-white/10 px-2.5 py-1 rounded-full uppercase tracking-wider mb-3">Portal Administrator</span>
                    <h2 class="text-2xl font-extrabold tracking-tight">Selamat Datang Kembali, Budi!</h2>
                    <p class="text-emerald-100/80 text-sm mt-1 leading-relaxed">
                        Bengkel Pro v2.0 memadukan alur multi-entitas Andi, Budi, Ceci secara real-time. Anda memiliki akses penuh ke seluruh laporan finansial, absensi, dan kontrol persetujuan sistem.
                    </p>
                </div>
            </div>

            <!-- Statistics Cards Section -->
            <section class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6">
                <!-- 1. Omzet Bulan Ini -->
                <div class="bg-white border border-slate-100 rounded-3xl p-6 shadow-[0_4px_20px_rgba(15,23,42,0.02)]">
                    <span class="text-xs font-semibold text-slate-400 block tracking-wide uppercase">Omzet Bulan Ini</span>
                    <div class="flex items-baseline gap-1 mt-2">
                        <span id="stat-omset" class="text-2xl font-extrabold text-slate-800 tracking-tight">Rp 0</span>
                        <span class="text-xs font-extrabold text-[#12A26A] ml-1.5">+0%</span>
                    </div>
                </div>

                <!-- 2. Pengeluaran OPEX -->
                <div class="bg-white border border-slate-100 rounded-3xl p-6 shadow-[0_4px_20px_rgba(15,23,42,0.02)]">
                    <span class="text-xs font-semibold text-slate-400 block tracking-wide uppercase">Pengeluaran OPEX</span>
                    <div class="flex items-baseline gap-1 mt-2">
                        <span id="stat-opex" class="text-2xl font-extrabold text-slate-800 tracking-tight">Rp 0</span>
                        <span class="text-xs font-semibold text-slate-400 ml-1">Bulan Ini</span>
                    </div>
                </div>

                <!-- 3. Gaji Pokok & Komisi -->
                <div class="bg-white border border-slate-100 rounded-3xl p-6 shadow-[0_4px_20px_rgba(15,23,42,0.02)]">
                    <span class="text-xs font-semibold text-slate-400 block tracking-wide uppercase">Total Gaji Dibayar</span>
                    <div class="flex items-baseline gap-1.5 mt-2">
                        <span id="stat-gaji" class="text-2xl font-extrabold text-slate-800 tracking-tight">Rp 0</span>
                    </div>
                </div>

                <!-- 4. Kasbon Berjalan -->
                <div class="bg-white border border-slate-100 rounded-3xl p-6 shadow-[0_4px_20px_rgba(15,23,42,0.02)] flex flex-col justify-between">
                    <div>
                        <span class="text-xs font-semibold text-slate-400 block tracking-wide uppercase">Kasbon Berjalan</span>
                        <span id="stat-kasbon" class="text-2xl font-extrabold text-slate-800 tracking-tight mt-2 block">Rp 0</span>
                    </div>
                </div>
            </section>

            <!-- Two Column Layout: Charts & Feed -->
            <div class="grid grid-cols-1 xl:grid-cols-3 gap-8">
                <!-- Col Span 2: SVG Chart -->
                <div class="xl:col-span-2 bg-white border border-slate-100 rounded-3xl p-6 shadow-sm">
                    <div class="flex justify-between items-center mb-6">
                        <div>
                            <h3 class="text-lg font-bold text-slate-800">Tren Finansial Bulanan</h3>
                            <p class="text-slate-400 text-xs mt-0.5">Analisis perbandingan Omset vs Pengeluaran Bengkel (Mei 2026).</p>
                        </div>
                        <div class="flex gap-4 text-xs font-semibold">
                            <span class="flex items-center gap-1.5 text-emerald-600">
                                <span class="w-3 h-3 rounded bg-emerald-600 block"></span>
                                Omset
                            </span>
                            <span class="flex items-center gap-1.5 text-rose-500">
                                <span class="w-3 h-3 rounded bg-rose-500 block"></span>
                                OPEX
                            </span>
                        </div>
                    </div>

                    <!-- Canvas Chart -->
                    <div class="w-full h-64 bg-slate-50 rounded-2xl flex items-center justify-center p-4">
                        <canvas id="dashboard-chart" class="w-full h-full"></canvas>
                    </div>
                </div>

                <!-- Column 3: Alerts & Notification Feed -->
                <div class="bg-white border border-slate-100 rounded-3xl p-6 shadow-sm flex flex-col justify-between">
                    <div>
                        <h3 class="text-lg font-bold text-slate-800 mb-2">Feed Persetujuan & Log</h3>
                        <p class="text-slate-400 text-xs mb-5">Membutuhkan tindakan persetujuan pemilik hari ini.</p>
                        
                        <div class="space-y-4">
                            <!-- Alert 1: OPEX Approval -->
                            <a href="{{ route('admin.expense') }}" class="block p-3 bg-slate-50 border border-slate-100 rounded-2xl hover:border-emerald-200 hover:bg-emerald-50/10 transition-all">
                                <div class="flex gap-3">
                                    <span class="w-2.5 h-2.5 rounded-full bg-amber-500 mt-1.5 shrink-0 animate-ping"></span>
                                    <div>
                                        <h4 class="text-xs font-bold text-slate-800">Persetujuan OPEX Baru</h4>
                                        <p class="text-[11px] text-slate-500 mt-0.5">Bensin Pertamax Rp 150.000 diajukan oleh Kasir.</p>
                                    </div>
                                </div>
                            </a>

                            <!-- Alert 2: Kasbon Approval -->
                            <a href="{{ route('admin.employee') }}" class="block p-3 bg-slate-50 border border-slate-100 rounded-2xl hover:border-emerald-200 hover:bg-emerald-50/10 transition-all">
                                <div class="flex gap-3">
                                    <span class="w-2.5 h-2.5 rounded-full bg-amber-500 mt-1.5 shrink-0"></span>
                                    <div>
                                        <h4 class="text-xs font-bold text-slate-800">Pengajuan Kasbon Montir</h4>
                                        <p class="text-[11px] text-slate-500 mt-0.5">Andi Pratama mengajukan kasbon Rp 70.000.</p>
                                    </div>
                                </div>
                            </a>

                            <!-- Alert 3: Low Stock Gudang -->
                            <div class="p-3 bg-rose-50/30 border border-rose-100 rounded-2xl">
                                <div class="flex gap-3">
                                    <span class="w-2.5 h-2.5 rounded-full bg-rose-500 mt-1.5 shrink-0"></span>
                                    <div>
                                        <h4 class="text-xs font-bold text-rose-800">Stok Kritis Gudang</h4>
                                        <p class="text-[11px] text-rose-700 mt-0.5">Filter Udara Vario tersisa 1 Pcs di Rak B-1.</p>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Quick Switch Role -->
                    <div class="border-t border-slate-100 pt-4 mt-6">
                        <a href="{{ route('choose-role') }}" class="w-full bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold py-2.5 px-4 rounded-xl flex items-center justify-center gap-1.5 transition-all text-xs">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" class="w-4 h-4 text-slate-500">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M7.5 21 3 16.5m0 0L7.5 12M3 16.5h13.5m0-13.5L21 7.5m0 0L16.5 12M21 7.5H7.5" />
                            </svg>
                            <span>Ganti Peran Sesi Kerja</span>
                        </a>
                    </div>
                </div>
            </div>

            <!-- Quick Action Icons/Cards -->
            <section>
                <h3 class="text-lg font-bold text-slate-800 tracking-tight mb-4">Aksi Pintas Admin</h3>
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6">
                    
                    <!-- 1. Kelola Pegawai -->
                    <a href="{{ route('admin.employee') }}" class="bg-white hover:bg-slate-50 border border-slate-100 p-6 rounded-2xl flex flex-col items-center justify-center text-center shadow-sm hover:-translate-y-0.5 transition-all cursor-pointer text-slate-700">
                        <div class="w-11 h-11 bg-emerald-50 rounded-full flex items-center justify-center mb-3 text-[#12A26A]">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-6 h-6">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M15 19.128a9.38 9.38 0 0 0 2.625.372 9.337 9.337 0 0 0 4.121-.952 4.125 4.125 0 0 0-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 0 1 8.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0 1 11.964-3.07M12 6.375a3.375 3.375 0 1 1-6.75 0 3.375 3.375 0 0 1 6.75 0Zm8.25 2.25a2.625 2.625 0 1 1-5.25 0 2.625 2.625 0 0 1 5.25 0Z" />
                            </svg>
                        </div>
                        <span class="text-sm font-bold">Pegawai & Payroll</span>
                    </a>

                    <!-- 2. Tinjau OPEX -->
                    <a href="{{ route('admin.expense') }}" class="bg-white hover:bg-slate-50 border border-slate-100 p-6 rounded-2xl flex flex-col items-center justify-center text-center shadow-sm hover:-translate-y-0.5 transition-all cursor-pointer text-slate-700">
                        <div class="w-11 h-11 bg-emerald-50 rounded-full flex items-center justify-center mb-3 text-[#12A26A]">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-6 h-6">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 18.75a60.07 60.07 0 0 1 15.797 2.101c.727.198 1.453-.342 1.453-1.096V18.75M3.75 4.5h16.5M5.25 7.5h13.5m-12 9h10.5M5.25 10.5h13.5m-13.5 3h13.5m-6 3h.008v.008H12v-.008Z" />
                            </svg>
                        </div>
                        <span class="text-sm font-bold">Manajemen OPEX</span>
                    </a>

                    <!-- 3. Laporan L/R -->
                    <a href="{{ route('admin.report') }}" class="bg-white hover:bg-slate-50 border border-slate-100 p-6 rounded-2xl flex flex-col items-center justify-center text-center shadow-sm hover:-translate-y-0.5 transition-all cursor-pointer text-slate-700">
                        <div class="w-11 h-11 bg-emerald-50 rounded-full flex items-center justify-center mb-3 text-[#12A26A]">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-6 h-6">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M7.5 14.25v2.25m3-4.5v4.5m3-6.75v6.75m3-9v9M6 20.25h12A2.25 2.25 0 0 0 20.25 18V6A2.25 2.25 0 0 0 18 3.75H6A2.25 2.25 0 0 0 3.75 6v12A2.25 2.25 0 0 0 6 20.25Z" />
                            </svg>
                        </div>
                        <span class="text-sm font-bold">Laporan Finansial</span>
                    </a>

                    <!-- 4. Data Master -->
                    <a href="{{ route('admin.master-data') }}" class="bg-white hover:bg-slate-50 border border-slate-100 p-6 rounded-2xl flex flex-col items-center justify-center text-center shadow-sm hover:-translate-y-0.5 transition-all cursor-pointer text-slate-700">
                        <div class="w-11 h-11 bg-emerald-50 rounded-full flex items-center justify-center mb-3 text-[#12A26A]">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-6 h-6">
                                <path stroke-linecap="round" stroke-linejoin="round" d="m21 7.5-9-5.25L3 7.5m18 0-9 5.25m9-5.25v9l-9 5.25M3 7.5l9 5.25M3 7.5v9l9 5.25m0-9v9" />
                            </svg>
                        </div>
                        <span class="text-sm font-bold">Master Barang & Produk</span>
                    </a>

                </div>
            </section>

        </div>
    </main>

    <!-- Live Stats from DB -->
    <script>
        function formatRp(val) {
            return new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', minimumFractionDigits: 0 }).format(val).replace(/,00$/, '').replace('IDR', 'Rp');
        }

        document.addEventListener('DOMContentLoaded', async () => {
            const metaName = document.querySelector('meta[name="user-name"]');
            if (metaName) {
                const el = document.querySelector('h2.text-2xl.font-extrabold.tracking-tight');
                if (el) el.innerText = `Selamat Datang Kembali, ${metaName.content}!`;
            }

            try {
                const res = await fetch('/api/reports/dashboard-stats');
                const data = await res.json();

                // ── Stats Cards ──
                document.getElementById('stat-omset').innerText = formatRp(data.omzet_bulan_ini || 0);
                document.getElementById('stat-opex').innerText = formatRp(data.opex_bulan_ini || 0);
                const gajiEl = document.getElementById('stat-gaji');
                if (gajiEl) gajiEl.innerText = formatRp(data.total_gaji || 0);
                const kasbonEl = document.getElementById('stat-kasbon');
                if (kasbonEl) kasbonEl.innerText = formatRp(data.kasbon_berjalan || 0);

                // ── Chart ──
                const chartData = data.chart || [];
                if (chartData.length > 0) {
                    renderChart(chartData);
                }
            } catch (e) {
                console.error('Dashboard load fail:', e);
            }
        });

        function renderChart(months) {
            const canvas = document.getElementById('dashboard-chart');
            if (!canvas) return;
            const ctx = canvas.getContext('2d');

            // Set canvas logical size
            const rect = canvas.parentElement.getBoundingClientRect();
            const dpr = window.devicePixelRatio || 1;
            canvas.width = rect.width * dpr;
            canvas.height = rect.height * dpr;
            canvas.style.width = rect.width + 'px';
            canvas.style.height = rect.height + 'px';
            ctx.scale(dpr, dpr);

            const W = rect.width;
            const H = rect.height;
            const pad = { top: 20, right: 20, bottom: 30, left: 50 };
            const chartW = W - pad.left - pad.right;
            const chartH = H - pad.top - pad.bottom;

            // Find max value for scale
            const maxVal = Math.max(1, ...months.flatMap(m => [m.revenue, m.opex]));
            const yMax = Math.ceil(maxVal / 100000) * 100000; // round up to nearest 100k

            // Grid lines (4 horizontal)
            const gridSteps = 4;
            ctx.clearRect(0, 0, W, H);

            for (let i = 0; i <= gridSteps; i++) {
                const y = pad.top + (chartH / gridSteps) * i;
                const val = yMax - (yMax / gridSteps) * i;

                ctx.beginPath();
                ctx.strokeStyle = '#E2E8F0';
                ctx.setLineDash([4, 4]);
                ctx.moveTo(pad.left, y);
                ctx.lineTo(W - pad.right, y);
                ctx.stroke();

                ctx.fillStyle = '#94A3B8';
                ctx.font = '9px sans-serif';
                ctx.textAlign = 'right';
                ctx.fillText(formatRp(val), pad.left - 5, y + 3);
            }
            ctx.setLineDash([]);

            // X labels
            const stepX = chartW / (months.length - 1 || 1);
            months.forEach((m, i) => {
                const x = pad.left + stepX * i;
                ctx.fillStyle = '#94A3B8';
                ctx.font = '10px sans-serif';
                ctx.textAlign = 'center';
                ctx.fillText(m.month, x, H - pad.bottom + 15);
            });

            // Draw revenue line (green)
            ctx.beginPath();
            ctx.strokeStyle = '#12A26A';
            ctx.lineWidth = 3;
            ctx.lineJoin = 'round';
            months.forEach((m, i) => {
                const x = pad.left + stepX * i;
                const y = pad.top + chartH - (m.revenue / yMax) * chartH;
                i === 0 ? ctx.moveTo(x, y) : ctx.lineTo(x, y);
            });
            ctx.stroke();

            // Revenue dots
            months.forEach((m, i) => {
                const x = pad.left + stepX * i;
                const y = pad.top + chartH - (m.revenue / yMax) * chartH;
                ctx.beginPath();
                ctx.fillStyle = '#12A26A';
                ctx.arc(x, y, 4, 0, Math.PI * 2);
                ctx.fill();
            });

            // Draw opex line (red)
            ctx.beginPath();
            ctx.strokeStyle = '#EF4444';
            ctx.lineWidth = 2.5;
            ctx.lineJoin = 'round';
            months.forEach((m, i) => {
                const x = pad.left + stepX * i;
                const y = pad.top + chartH - (m.opex / yMax) * chartH;
                i === 0 ? ctx.moveTo(x, y) : ctx.lineTo(x, y);
            });
            ctx.stroke();

            // Opex dots
            months.forEach((m, i) => {
                const x = pad.left + stepX * i;
                const y = pad.top + chartH - (m.opex / yMax) * chartH;
                ctx.beginPath();
                ctx.fillStyle = '#EF4444';
                ctx.arc(x, y, 3.5, 0, Math.PI * 2);
                ctx.fill();
            });
        }
    </script>
    @include('partials.footer-scripts')
</body>
</html>
