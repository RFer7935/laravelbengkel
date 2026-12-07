@include('partials.head', ['title' => 'Dasbor Admin - Bengkel Pro'])

<body class="h-full bg-slate-50 flex overflow-hidden">

    <!-- LEFT SIDEBAR -->
    @include('partials.sidebar-universal', ['active' => 'dasbor'])

    <!-- MAIN CONTENT AREA -->
    <main class="flex-1 flex flex-col min-w-0 overflow-y-auto">
        @include('partials.announcement-banner')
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
                    <h2 class="text-2xl font-extrabold tracking-tight">Selamat Datang Kembali, {{ auth()->user()->name }}!</h2>
                    <p class="text-emerald-100/80 text-sm mt-1 leading-relaxed">
                        Bengkel Pro v2.0 memadukan alur multi-gudang secara real-time. Anda memiliki akses penuh ke seluruh laporan finansial, absensi, dan kontrol persetujuan sistem.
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
                         <span id="stat-omset-growth" class="text-xs font-extrabold text-slate-400 ml-1.5 hidden"></span>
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
                            <p class="text-slate-400 text-xs mt-0.5">Analisis perbandingan Omset vs Pengeluaran Bengkel.</p>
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

                <!-- Column 3: Online Users + Alerts -->
                <div class="space-y-6">
                    <!-- Online Users Panel -->
                    <div class="bg-white border border-slate-100 rounded-3xl p-6 shadow-sm">
                        <div class="flex justify-between items-center mb-3">
                            <h3 class="text-sm font-bold text-slate-800">Pengguna Online</h3>
                            <span id="online-count" class="text-[11px] bg-emerald-50 text-emerald-700 font-bold px-2 py-0.5 rounded-full">-</span>
                        </div>
                        <div id="online-users-list" class="space-y-2.5 max-h-48 overflow-y-auto">
                            <div class="text-xs text-slate-400 text-center py-4">Memuat...</div>
                        </div>
                    </div>

                    <!-- Alerts Feed -->
                    <div class="bg-white border border-slate-100 rounded-3xl p-6 shadow-sm">
                        <h3 class="text-sm font-bold text-slate-800 mb-2">Feed Persetujuan & Log</h3>
                        <p class="text-slate-400 text-[11px] mb-4">Membutuhkan tindakan persetujuan pemilik hari ini.</p>

                         <div class="space-y-3" id="approval-feed">
                             <div class="text-xs text-slate-400 text-center py-4">Memuat...</div>
                         </div>

                        <!-- Quick Switch Role -->
                        <div class="border-t border-slate-100 pt-3 mt-4">
                            <a href="{{ route('choose-role') }}" class="w-full bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold py-2 px-4 rounded-xl flex items-center justify-center gap-1.5 transition-all text-xs">
                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" class="w-4 h-4 text-slate-500">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M7.5 21 3 16.5m0 0L7.5 12M3 16.5h13.5m0-13.5L21 7.5m0 0L16.5 12M21 7.5H7.5" />
                                </svg>
                                <span>Ganti Peran Sesi Kerja</span>
                            </a>
                        </div>
                    </div>
                </div>
            </div>

            <!-- ═══════════ SERVER HEALTH MONITORING ═══════════ -->
            <section>
                <h3 class="text-lg font-bold text-slate-800 tracking-tight mb-4">▣ Monitoring Server</h3>
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6">

                    <!-- PHP Memory -->
                    <div class="bg-white border border-slate-100 rounded-2xl p-5 shadow-sm">
                        <div class="flex justify-between items-start mb-3">
                            <span class="text-xs font-semibold text-slate-400 uppercase tracking-wider">PHP Memory</span>
                            <span class="text-[10px] font-bold text-emerald-600 bg-emerald-50 px-2 py-0.5 rounded-full" id="health-php-label">-</span>
                        </div>
                        <div class="relative w-full h-2.5 bg-slate-100 rounded-full overflow-hidden mb-2">
                            <div id="health-php-bar" class="absolute top-0 left-0 h-full bg-gradient-to-r from-emerald-400 to-emerald-600 rounded-full transition-all duration-700" style="width: 0%"></div>
                        </div>
                        <div class="flex justify-between text-[11px] text-slate-400">
                            <span id="health-php-used">- MB</span>
                            <span id="health-php-peak">Peak: - MB</span>
                        </div>
                    </div>

                    <!-- System Memory -->
                    <div class="bg-white border border-slate-100 rounded-2xl p-5 shadow-sm">
                        <div class="flex justify-between items-start mb-3">
                            <span class="text-xs font-semibold text-slate-400 uppercase tracking-wider">System Memory</span>
                            <span class="text-[10px] font-bold px-2 py-0.5 rounded-full" id="health-sys-label">-</span>
                        </div>
                        <div class="relative w-full h-2.5 bg-slate-100 rounded-full overflow-hidden mb-2">
                            <div id="health-sys-bar" class="absolute top-0 left-0 h-full bg-gradient-to-r from-blue-400 to-blue-600 rounded-full transition-all duration-700" style="width: 0%"></div>
                        </div>
                        <div class="flex justify-between text-[11px] text-slate-400">
                            <span id="health-sys-used">- MB</span>
                            <span id="health-sys-total">/ - MB</span>
                        </div>
                    </div>

                    <!-- Disk Usage -->
                    <div class="bg-white border border-slate-100 rounded-2xl p-5 shadow-sm">
                        <div class="flex justify-between items-start mb-3">
                            <span class="text-xs font-semibold text-slate-400 uppercase tracking-wider">Disk Usage</span>
                            <span class="text-[10px] font-bold px-2 py-0.5 rounded-full" id="health-disk-label">-</span>
                        </div>
                        <div class="relative w-full h-2.5 bg-slate-100 rounded-full overflow-hidden mb-2">
                            <div id="health-disk-bar" class="absolute top-0 left-0 h-full bg-gradient-to-r from-violet-400 to-violet-600 rounded-full transition-all duration-700" style="width: 0%"></div>
                        </div>
                        <div class="flex justify-between text-[11px] text-slate-400">
                            <span id="health-disk-used">- GB</span>
                            <span id="health-disk-total">/ - GB</span>
                        </div>
                    </div>

                    <!-- Database Size -->
                    <div class="bg-white border border-slate-100 rounded-2xl p-5 shadow-sm">
                        <div class="flex justify-between items-start mb-3">
                            <span class="text-xs font-semibold text-slate-400 uppercase tracking-wider">Database</span>
                            <span class="text-[10px] font-bold text-slate-500 bg-slate-100 px-2 py-0.5 rounded-full" id="health-db-tables">- tabel</span>
                        </div>
                        <div class="mt-1">
                            <span id="health-db-size" class="text-2xl font-extrabold text-slate-800">- MB</span>
                        </div>
                        <div class="flex justify-between text-[11px] text-slate-400 mt-2">
                            <span id="health-db-name">-</span>
                            <span id="health-db-conn">- koneksi</span>
                        </div>
                    </div>

                </div>

                <!-- Server info row -->
                <div class="flex flex-wrap gap-4 mt-3 text-[11px] text-slate-400">
                    <span>⏱ Uptime: <strong id="health-uptime" class="text-slate-500">-</strong></span>
                    <span>⊕ PHP: <strong id="health-php-version" class="text-slate-500">-</strong></span>
                    <span>Laravel: <strong id="health-laravel-version" class="text-slate-500">-</strong></span>
                    <span>▣ CPU Load: <strong id="health-cpu" class="text-slate-500">-</strong></span>
                    <span>↻ Auto-refresh: <strong class="text-emerald-600">30 detik</strong></span>
                </div>
            </section>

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

                    <!-- 4. Backup & Export -->
                    <a href="{{ route('admin.backup') }}" class="bg-white hover:bg-slate-50 border border-slate-100 p-6 rounded-2xl flex flex-col items-center justify-center text-center shadow-sm hover:-translate-y-0.5 transition-all cursor-pointer text-slate-700">
                        <div class="w-11 h-11 bg-emerald-50 rounded-full flex items-center justify-center mb-3 text-[#12A26A]">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-6 h-6">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M20.25 6.375c0 2.278-3.694 4.125-8.25 4.125S3.75 8.653 3.75 6.375m16.5 0c0-2.278-3.694-4.125-8.25-4.125S3.75 4.097 3.75 6.375m16.5 0v11.25c0 2.278-3.694 4.125-8.25 4.125s-8.25-1.847-8.25-4.125V6.375m16.5 0v3.75m-16.5-3.75v3.75m16.5 0v3.75C20.25 16.153 16.556 18 12 18s-8.25-1.847-8.25-4.125v-3.75m16.5 0c0 2.278-3.694 4.125-8.25 4.125s-8.25-1.847-8.25-4.125" />
                            </svg>
                        </div>
                        <span class="text-sm font-bold">Backup & Export</span>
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

        function formatUptime(seconds) {
            const d = Math.floor(seconds / 86400);
            const h = Math.floor((seconds % 86400) / 3600);
            const m = Math.floor((seconds % 3600) / 60);
            if (d > 0) return d + 'h ' + h + 'j ' + m + 'm';
            if (h > 0) return h + 'j ' + m + 'm';
            return m + ' menit';
        }

        function escapeHtml(str) {
            if (!str) return '';
            return String(str)
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#039;');
        }

        function getGaugeColor(percent) {
            if (percent < 50) return { bar: 'from-emerald-400 to-emerald-600', label: 'bg-emerald-50 text-emerald-600' };
            if (percent < 75) return { bar: 'from-amber-400 to-amber-600', label: 'bg-amber-50 text-amber-600' };
            return { bar: 'from-rose-400 to-rose-600', label: 'bg-rose-50 text-rose-600' };
        }

        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content;

        document.addEventListener('DOMContentLoaded', async () => {
            // Personalize welcome name
            const metaName = document.querySelector('meta[name="user-name"]');
            if (metaName) {
                const el = document.querySelector('h2.text-2xl.font-extrabold.tracking-tight');
                if (el) el.innerText = `Selamat Datang Kembali, ${metaName.content}!`;
            }

            // Load dashboard stats
            loadDashboardStats();

            // Load approval feed
            loadApprovalFeed();

            // Load server health
            loadServerHealth();

            // Load online users
            loadOnlineUsers();

            // Check if catch-up backup is needed
            checkCatchUpBackup();

            // Auto-refresh server health every 30 seconds
            setInterval(loadServerHealth, 30000);

            // Auto-refresh online users every 30 seconds
            setInterval(loadOnlineUsers, 30000);

            // Heartbeat every 30 seconds
            setInterval(sendHeartbeat, 30000);
        });

        // K99b: kartu angka dan daftar persetujuan memakai satu permintaan yang sama (dulu dua kali, bebannya berganda).
        let dashStatsPromise = null;
        function fetchDashboardStats() {
            if (!dashStatsPromise) {
                dashStatsPromise = fetch('/api/reports/dashboard-stats').then(r => r.json());
                setTimeout(() => { dashStatsPromise = null; }, 3000);
            }
            return dashStatsPromise;
        }

        async function loadDashboardStats() {
            try {
                const data = await fetchDashboardStats();

                 document.getElementById('stat-omset').innerText = formatRp(data.omzet_bulan_ini || 0);
                 document.getElementById('stat-opex').innerText = formatRp(data.opex_bulan_ini || 0);
                 const gajiEl = document.getElementById('stat-gaji');
                 if (gajiEl) gajiEl.innerText = formatRp(data.total_gaji || 0);
                 const kasbonEl = document.getElementById('stat-kasbon');
                 if (kasbonEl) kasbonEl.innerText = formatRp(data.kasbon_berjalan || 0);

// Growth badge - growth can be null (hidden) or a number (positive or negative)
                  const growthEl = document.getElementById('stat-omset-growth');
                  if (data.growth !== null) {
                      const sign = data.growth >= 0 ? '+' : '';
                      growthEl.textContent = sign + data.growth + '%';
                      growthEl.className = 'text-xs font-extrabold ml-1.5 ' + (data.growth >= 0 ? 'text-[#12A26A]' : 'text-rose-500');
                      growthEl.classList.remove('hidden');
                  } else {
                      growthEl.classList.add('hidden');
                  }

                 const chartData = data.chart || [];
                 if (chartData.length > 0) renderChart(chartData);
            } catch (e) {
                console.error('Dashboard stats load fail:', e);
            }
         }

        async function loadApprovalFeed() {
            try {
                const data = await fetchDashboardStats();

                const feedEl = document.getElementById('approval-feed');
                if (!feedEl) return;

                const items = data.pending_approvals || [];

                if (items.length === 0) {
                    feedEl.innerHTML = '<div class="text-xs text-slate-400 text-center py-4">Tidak ada yang menunggu persetujuan.</div>';
                    return;
                }

                feedEl.innerHTML = items.map(item => {
                    const isExpense = item.type === 'expense';
                    const amount = formatRp(item.amount || 0);
                    const what = escapeHtml(isExpense ? item.description : item.description);
                    const who = escapeHtml(isExpense ? (item.creator_name ?? 'Tidak diketahui') : (item.employee_name || item.creator_name || 'Tidak diketahui'));
                    const date = escapeHtml(fmtTanggal(item.created_at) === '-' ? '' : fmtTanggal(item.created_at));
                    const link = escapeHtml(item.link || '#');

                    return `<a href="${link}" class="block p-3 bg-slate-50 border border-slate-100 rounded-2xl hover:border-emerald-200 hover:bg-emerald-50/10 transition-all">
                        <div class="flex gap-3">
                            <span class="w-2.5 h-2.5 rounded-full bg-amber-500 mt-1.5 shrink-0"></span>
                            <div>
                                <h4 class="text-xs font-bold text-slate-800">${what}</h4>
                                <p class="text-[11px] text-slate-500 mt-0.5">${amount} — ${who}, ${date}</p>
                            </div>
                        </div>
                    </a>`;
                }).join('');
            } catch (e) {
                console.error('Approval feed load fail:', e);
            }
        }

        async function loadServerHealth() {
            try {
                const res = await fetch('/api/server/health');
                const data = await res.json();

                // PHP Memory
                const phpPercent = data.memory.system_total_mb > 0
                    ? Math.min(100, (data.memory.php_used_mb / data.memory.system_total_mb) * 100)
                    : 0;
                document.getElementById('health-php-bar').style.width = Math.max(2, phpPercent) + '%';
                document.getElementById('health-php-used').textContent = data.memory.php_used_mb + ' MB';
                document.getElementById('health-php-peak').textContent = 'Peak: ' + data.memory.php_peak_mb + ' MB';
                document.getElementById('health-php-label').textContent = data.memory.php_used_mb + ' MB';

                // System Memory
                const sysPercent = data.memory.system_used_percent || 0;
                const sysColor = getGaugeColor(sysPercent);
                const sysBar = document.getElementById('health-sys-bar');
                sysBar.style.width = Math.max(2, sysPercent) + '%';
                sysBar.className = `absolute top-0 left-0 h-full bg-gradient-to-r ${sysColor.bar} rounded-full transition-all duration-700`;
                document.getElementById('health-sys-used').textContent = data.memory.system_used_mb + ' MB';
                document.getElementById('health-sys-total').textContent = '/ ' + data.memory.system_total_mb + ' MB';
                const sysLabel = document.getElementById('health-sys-label');
                sysLabel.textContent = sysPercent + '%';
                sysLabel.className = `text-[10px] font-bold px-2 py-0.5 rounded-full ${sysColor.label}`;

                // Disk
                const diskPercent = data.disk.used_percent || 0;
                const diskColor = getGaugeColor(diskPercent);
                const diskBar = document.getElementById('health-disk-bar');
                diskBar.style.width = Math.max(2, diskPercent) + '%';
                diskBar.className = `absolute top-0 left-0 h-full bg-gradient-to-r ${diskColor.bar} rounded-full transition-all duration-700`;
                document.getElementById('health-disk-used').textContent = data.disk.used_gb + ' GB';
                document.getElementById('health-disk-total').textContent = '/ ' + data.disk.total_gb + ' GB';
                const diskLabel = document.getElementById('health-disk-label');
                diskLabel.textContent = diskPercent + '%';
                diskLabel.className = `text-[10px] font-bold px-2 py-0.5 rounded-full ${diskColor.label}`;

                // Database
                document.getElementById('health-db-size').textContent = data.database.size_mb + ' MB';
                document.getElementById('health-db-name').textContent = data.database.name;
                document.getElementById('health-db-tables').textContent = data.database.table_count + ' tabel';
                document.getElementById('health-db-conn').textContent = data.database.connection_count + ' koneksi';

                // Info row
                document.getElementById('health-uptime').textContent = formatUptime(data.uptime_seconds);
                document.getElementById('health-php-version').textContent = data.php_version;
                document.getElementById('health-laravel-version').textContent = data.laravel_version;
                document.getElementById('health-cpu').textContent = data.cpu_load.avg_1min + ' / ' + data.cpu_load.avg_5min + ' / ' + data.cpu_load.avg_15min;
            } catch (e) {
                console.error('Server health load fail:', e);
            }
        }

        async function loadOnlineUsers() {
            try {
                const res = await fetch('/api/server/online-users');
                const data = await res.json();

                document.getElementById('online-count').textContent = data.total_online + ' online';

                const list = document.getElementById('online-users-list');
                if (data.users.length === 0) {
                    list.innerHTML = '<div class="text-xs text-slate-400 text-center py-3">Tidak ada pengguna.</div>';
                    return;
                }

                list.innerHTML = data.users.map(u => {
                    const dotClass = u.is_online
                        ? 'bg-emerald-500 shadow-emerald-400/50 shadow-sm'
                        : 'bg-slate-300';
                    const initials = u.name.split(' ').map(n => n[0]).join('').substring(0, 2).toUpperCase();
                    const roleBg = u.role_name === 'super_admin' ? 'bg-purple-50 text-purple-600'
                                 : u.role_name === 'kasir' ? 'bg-blue-50 text-blue-600'
                                 : u.role_name === 'gudang' ? 'bg-amber-50 text-amber-600'
                                 : 'bg-slate-50 text-slate-500';

                    return `
                    <div class="flex items-center gap-3 p-2 rounded-xl ${u.is_online ? 'bg-emerald-50/30' : ''}">
                        <div class="relative">
                            <div class="w-8 h-8 rounded-full bg-slate-200 flex items-center justify-center text-[10px] font-bold text-slate-600">${initials}</div>
                            <span class="absolute -bottom-0.5 -right-0.5 w-3 h-3 rounded-full border-2 border-white ${dotClass}"></span>
                        </div>
                        <div class="flex-1 min-w-0">
                            <div class="flex items-center gap-1.5">
                                <span class="text-xs font-semibold text-slate-800 truncate">${u.name}</span>
                                <span class="text-[9px] font-bold px-1.5 py-0.5 rounded-full ${roleBg}">${u.role}</span>
                            </div>
                            <span class="text-[10px] text-slate-400">${u.last_activity}</span>
                        </div>
                    </div>`;
                }).join('');
            } catch (e) {
                console.error('Online users load fail:', e);
            }
        }

        async function sendHeartbeat() {
            try {
                await fetch('/api/server/heartbeat', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken }
                });
            } catch (e) {
                // Silently fail
            }
        }

        async function checkCatchUpBackup() {
            try {
                const res = await fetch('/api/backups/status');
                const data = await res.json();
                if (data.needs_backup) {
                    console.info('🔄 Catch-up backup needed (last backup: ' + (data.hours_since || 'never') + ' hours ago). Triggering...');
                    await fetch('/api/backups/create', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken }
                    });
                    console.info('✅ Catch-up backup triggered successfully.');
                }
            } catch (e) {
                console.error('Catch-up backup check failed:', e);
            }
        }

        function renderChart(months) {
            const canvas = document.getElementById('dashboard-chart');
            if (!canvas) return;
            const ctx = canvas.getContext('2d');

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

            const maxVal = Math.max(1, ...months.flatMap(m => [m.revenue, m.opex]));
            const yMax = Math.ceil(maxVal / 100000) * 100000;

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

            const stepX = chartW / (months.length - 1 || 1);
            months.forEach((m, i) => {
                const x = pad.left + stepX * i;
                ctx.fillStyle = '#94A3B8';
                ctx.font = '10px sans-serif';
                ctx.textAlign = 'center';
                ctx.fillText(m.month, x, H - pad.bottom + 15);
            });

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

            months.forEach((m, i) => {
                const x = pad.left + stepX * i;
                const y = pad.top + chartH - (m.revenue / yMax) * chartH;
                ctx.beginPath();
                ctx.fillStyle = '#12A26A';
                ctx.arc(x, y, 4, 0, Math.PI * 2);
                ctx.fill();
            });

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

