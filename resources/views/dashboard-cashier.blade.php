@include('partials.head', ['title' => 'Dasbor Kasir - Bengkel Pro'])
<body class="h-full bg-slate-50 flex overflow-hidden">

    <!-- LEFT SIDEBAR -->
    @include('partials.sidebar-universal', ['active' => 'dasbor'])

    <!-- MAIN CONTENT AREA -->
    <main class="flex-1 flex flex-col min-w-0 overflow-y-auto">
        @include('partials.announcement-banner')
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
                        <span id="stat-tx-count" class="text-3xl font-extrabold text-slate-800 tracking-tight">--</span>
                        <span id="stat-tx-growth" class="text-xs font-extrabold text-[#12A26A] ml-1.5 hidden">+0%</span>
                    </div>
                </div>

                <!-- 2. Omzet Hari Ini -->
                <div class="bg-white border border-slate-100 rounded-3xl p-6 shadow-[0_4px_20px_rgba(15,23,42,0.02)]">
                    <span class="text-xs font-semibold text-slate-400 block tracking-wide uppercase">Omzet Hari Ini</span>
                    <div class="mt-2">
                        <span id="stat-omset" class="text-3xl font-extrabold text-slate-800 tracking-tight">--</span>
                    </div>
                </div>

                <!-- 3. Stok Rendah -->
                <div class="bg-white border border-slate-100 rounded-3xl p-6 shadow-[0_4px_20px_rgba(15,23,42,0.02)]">
                    <span class="text-xs font-semibold text-slate-400 block tracking-wide uppercase">Stok Rendah</span>
                    <div class="flex items-baseline gap-1.5 mt-2">
                        <span id="stat-stok-rendah" class="text-3xl font-extrabold text-slate-800 tracking-tight">--</span>
                        <span class="text-[10px] font-semibold text-slate-400">item</span>
                        <span id="low-stock-warning" class="text-[10px] font-extrabold text-amber-700 bg-amber-50/50 px-2 py-0.5 rounded border border-amber-200 uppercase tracking-wider ml-1.5 hidden">Peringatan</span>
                    </div>
                </div>

                <!-- 4. Pegawai Hadir -->
                <div class="bg-white border border-slate-100 rounded-3xl p-6 shadow-[0_4px_20px_rgba(15,23,42,0.02)] flex flex-col justify-between">
                    <div>
                        <span class="text-xs font-semibold text-slate-400 block tracking-wide uppercase">Pegawai Hadir</span>
                        <span id="stat-pegawai-hadir" class="text-3xl font-extrabold text-slate-800 tracking-tight mt-2 block">--</span>
                    </div>
                    <!-- Avatars stack (dynamic via JS) -->
                    <div id="avatar-stack" class="flex items-center -space-x-1.5 mt-3">
                        <div class="w-7 h-7 rounded-full bg-[#D8E1E8] border-2 border-white shadow-sm shrink-0"></div>
                        <div class="w-7 h-7 rounded-full bg-[#D8E1E8] border-2 border-white shadow-sm shrink-0"></div>
                        <div class="w-7 h-7 rounded-full bg-[#D8E1E8] border-2 border-white shadow-sm shrink-0"></div>
                        <div class="w-7 h-7 rounded-full bg-[#D8E1E8] border-2 border-white shadow-sm shrink-0"></div>
                        <div class="w-7 h-7 rounded-full bg-[#4A5E70] border-2 border-white shadow-sm shrink-0"></div>
                    </div>
                </div>
            </section>

            <!-- Quick Actions ("Aksi Cepat") Section -->
            <section>
                <h2 class="text-lg font-bold text-slate-800 tracking-tight mb-4">Aksi Cepat</h2>
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6">
                    
                    <!-- 1. Transaksi Baru (Active Highlighted) -->
                    <a href="{{ route('pos.transaction') }}#transaksi" class="bg-[#006341] hover:bg-[#005034] text-white p-6 rounded-2xl flex flex-col items-center justify-center text-center shadow-lg shadow-emerald-950/10 hover:shadow-xl hover:-translate-y-0.5 transition-all duration-200 cursor-pointer">
                        <div class="w-11 h-11 bg-white/10 rounded-full flex items-center justify-center mb-3">
                            <!-- Plus Icon -->
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" class="w-6 h-6">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
                            </svg>
                        </div>
                        <span class="text-sm font-bold">Transaksi Baru</span>
                    </a>

                    <!-- 2. Cek Stok -->
                    <a href="/pos-transaction?cek_stok=1#transaksi" class="bg-white hover:bg-slate-50 border border-slate-100 p-6 rounded-2xl flex flex-col items-center justify-center text-center shadow-[0_4px_20px_rgba(15,23,42,0.01)] hover:shadow-md hover:-translate-y-0.5 transition-all duration-200 cursor-pointer text-slate-700">
                        <div class="w-11 h-11 bg-emerald-50 rounded-full flex items-center justify-center mb-3 text-[#12A26A]">
                            <!-- Search Icon -->
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-6 h-6">
                                <path stroke-linecap="round" stroke-linejoin="round" d="m21 21-5.197-5.197m0 0A7.5 7.5 0 1 0 5.196 5.196a7.5 7.5 0 0 0 10.637 10.637Z" />
                            </svg>
                        </div>
                        <span class="text-sm font-bold">Cek Stok</span>
                    </a>

                    <!-- 3. Catat Pengeluaran -->
                    <a href="/cashier/expense" class="bg-white hover:bg-slate-50 border border-slate-100 p-6 rounded-2xl flex flex-col items-center justify-center text-center shadow-[0_4px_20px_rgba(15,23,42,0.01)] hover:shadow-md hover:-translate-y-0.5 transition-all duration-200 cursor-pointer text-slate-700">
                        <div class="w-11 h-11 bg-emerald-50 rounded-full flex items-center justify-center mb-3 text-[#12A26A]">
                            <!-- Document Icon -->
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-6 h-6">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 0 0-3.375-3.375h-1.5A1.125 1.125 0 0 1 13.5 7.125v-1.5A3.375 3.375 0 0 0 10.125 2.25H8.25m0 12.75h7.5m-7.5 3H12M10.5 2.25H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 0 0-9-9Z" />
                            </svg>
                        </div>
                        <span class="text-sm font-bold">Catat Pengeluaran</span>
                    </a>

                </div>
            </section>

            <!-- Table Section ("Transaksi Terakhir") -->
            <section>
                <div class="flex justify-between items-center mb-4">
                    <h2 class="text-lg font-bold text-slate-800 tracking-tight">Transaksi Terakhir</h2>
                    <div class="flex items-center gap-3">
                        <button type="button" onclick="TableRowTools.copyTableAsTSV(document.getElementById('dashboard-cashier-recent-table')).then(() => showToast('Tabel disalin (format TSV).'))"
                            class="px-3 py-1.5 rounded-lg text-[11px] font-bold border border-slate-200 text-slate-600 hover:bg-slate-50 transition-all cursor-pointer">
                            Salin Tabel
                        </button>
                        <a href="/pos-transaction" class="text-xs font-bold text-[#12A26A] hover:text-[#0e7d51] flex items-center gap-1 transition-colors">
                            <span>Lihat Semua</span>
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" class="w-3 h-3">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5 21 12m0 0-7.5 7.5M21 12H3" />
                            </svg>
                        </a>
                    </div>
                </div>

                <!-- Table Card Container -->
                <div class="bg-white border border-slate-100 rounded-3xl shadow-[0_4px_25px_rgba(15,23,42,0.015)] overflow-hidden">
                    <div class="overflow-x-auto">
                        <table data-paginate id="dashboard-cashier-recent-table" class="w-full border-collapse text-left text-sm text-slate-600"
                               data-readonly-table="Tabel transaksi hari ini di-populate via fetch('/api/sales') — data-readonly karena tidak ada endpoint update untuk baris tunggal, dan sinkronisasi real-time memerlukan permintaan baru.">
                            <thead>
                                <tr class="bg-slate-50/50 border-b border-slate-100 text-[10px] font-bold text-slate-400 tracking-wider uppercase select-none">
                                    <th class="px-6 py-4">Waktu</th>
                                    <th class="px-6 py-4">Plat Nomor</th>
                                    <th class="px-6 py-4">Ringkasan Item</th>
                                    <th class="px-6 py-4 text-right">Total</th>
                                    <th class="px-6 py-4 text-center">Status</th>
                                    <th class="px-6 py-4 text-center">Aksi</th>
                                </tr>
                            </thead>
                            <tbody id="recent-transactions-tbody" class="divide-y divide-slate-50 font-medium">
                                <tr><td colspan="5" class="px-6 py-8 text-center text-slate-400 text-sm">Memuat transaksi...</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </section>

        </div>
    </main>

    <!-- Profile & Stats Synchronization -->
    <script src="{{ asset('js/inline-table-tools.js') }}?v={{ filemtime(public_path('js/inline-table-tools.js')) }}"></script>
    <script>
        // Helper functions
        const formatRp = val => {
            if (val == null || isNaN(val)) return '--';
            return new Intl.NumberFormat('id-ID', {
                style: 'currency', currency: 'IDR', minimumFractionDigits: 0
            }).format(val).replace(/,00$/, '').replace('IDR', 'Rp');
        };

        const formatTime = createdAt => {
            if (!createdAt) return '--';
            const date = new Date(createdAt);
            return date.getHours().toString().padStart(2, '0') + ':' + date.getMinutes().toString().padStart(2, '0');
        };

        const getStatusBadge = (status) => {
            const statusLower = (status || '').toLowerCase();
            if (statusLower === 'completed' || statusLower === 'lunas') {
                return '<span class="inline-flex items-center px-3 py-1 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-100/50 text-[10px] font-extrabold uppercase tracking-wide">Lunas</span>';
            } else if (statusLower === 'paid') {
                return '<span class="inline-flex items-center px-3 py-1 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-100/50 text-[10px] font-extrabold uppercase tracking-wide">Lunas</span>';
            } else if (statusLower === 'in_progress' || statusLower === 'dalam proses') {
                return '<span class="inline-flex items-center px-3 py-1 rounded-full bg-amber-50 text-amber-700 border border-amber-200/50 text-[10px] font-extrabold uppercase tracking-wide">Berjalan</span>';
            } else if (statusLower === 'draft') {
                return '<span class="inline-flex items-center px-3 py-1 rounded-full bg-slate-100 text-slate-600 border border-slate-200/50 text-[10px] font-extrabold uppercase tracking-wide">Draft</span>';
            } else if (statusLower === 'void') {
                return '<span class="inline-flex items-center px-3 py-1 rounded-full bg-rose-50 text-rose-700 border border-rose-200/50 text-[10px] font-extrabold uppercase tracking-wide">Batal</span>';
            }
            return '<span class="inline-flex items-center px-3 py-1 rounded-full bg-slate-100 text-slate-600 border border-slate-200/50 text-[10px] font-extrabold uppercase tracking-wide">' + (status || '--') + '</span>';
        };

        // E2-05: bon_status badge — Lunas(green) / DP(amber) / Hutang(rose) / Pending(slate)
        const getBonStatusBadge = (bonStatus) => {
            const bs = (bonStatus || 'lunas').toLowerCase();
            const cfg = {
                lunas:   { cls: 'bg-emerald-50 text-emerald-700 border-emerald-200/50', label: 'Lunas' },
                dp:      { cls: 'bg-amber-50 text-amber-700 border-amber-200/50',       label: 'DP' },
                hutang:  { cls: 'bg-rose-50 text-rose-700 border-rose-200/50',          label: 'Hutang' },
                pending: { cls: 'bg-slate-100 text-slate-600 border-slate-200/50',     label: 'Pending' },
            };
            const c = cfg[bs] || cfg.lunas;
            return '<span class="inline-flex items-center px-3 py-1 rounded-full text-[10px] font-extrabold uppercase tracking-wide border ' + c.cls + '">' + c.label + '</span>';
        };

        const formatRingkasanItem = (items, maxChars = 35) => {
            if (!items || items.length === 0) return '-';
            const names = items.map(i => i.product_name || 'Produk').slice(0, 3);
            let text = names.join(', ');
            if (text.length > maxChars) {
                text = text.slice(0, maxChars - 3) + '...';
            }
            return text;
        };

        async function loadCashierDashboard() {
            const now = new Date();
            const dateParam = now.getFullYear()+'-'+String(now.getMonth()+1).padStart(2,'0')+'-'+String(now.getDate()).padStart(2,'0');

            // Initialize all stats to loading state
            document.getElementById('stat-tx-count').innerText = '--';
            document.getElementById('stat-omset').innerText = '--';
            document.getElementById('stat-stok-rendah').innerText = '--';
            document.getElementById('stat-pegawai-hadir').innerText = '--';
            document.getElementById('avatar-stack').innerHTML = '';
            document.getElementById('recent-transactions-tbody').innerHTML = '<tr><td colspan="5" class="px-6 py-8 text-center text-slate-400 text-sm">Memuat transaksi...</td></tr>';

            // Hide growth indicator (we don't compare with previous period here)
            document.getElementById('stat-tx-growth').classList.add('hidden');

            try {
                // Fetch all required data in parallel
                const [salesRes, salesSummaryRes, lowStockRes, attendancesRes, employeeCountRes] = await Promise.all([
                    fetch('/api/sales?date=' + dateParam),
                    fetch('/api/sales?date=' + dateParam + '&summary=1'),
                    fetch('/api/notifications/low-stock'),
                    fetch('/api/attendances?status=Hadir'),
                    fetch('/api/attendances/employee-count')
                ]);

                let salesData = [];
                if (salesRes.ok) {
                    salesData = await salesRes.json();
                } else {
                    console.error('Gagal memuat data penjualan');
                }

                // 1. Transaction count & revenue (from summary, excluding voided/cancelled)
                if (salesSummaryRes.ok) {
                    const summary = await salesSummaryRes.json();
                    document.getElementById('stat-tx-count').innerText = summary.transactions || 0;
                    document.getElementById('stat-omset').innerText = formatRp(summary.omzet || 0);
                } else {
                    console.error('Gagal memuat ringkasan penjualan');
                }

                // 2. Low stock count
                if (lowStockRes.ok) {
                    const lowStockData = await lowStockRes.json();
                    const lowStockCount = lowStockData.total || (lowStockData.data ? lowStockData.data.length : 0);
                    const lowStockEl = document.getElementById('stat-stok-rendah');
                    if (lowStockCount > 0) {
                        lowStockEl.innerText = lowStockCount;
                        document.getElementById('low-stock-warning').classList.remove('hidden');
                    } else {
                        lowStockEl.innerText = '0';
                    }
                } else {
                    console.error('Gagal memuat data stok rendah');
                }

                // 3. Employees present (today) & total
                let attendancesData = [];
                let totalEmployees = 0;
                let attendanceError = false;

                if (attendancesRes.ok) {
                    attendancesData = await attendancesRes.json();
                } else {
                    console.error('Gagal memuat data kehadiran');
                    attendanceError = true;
                }
                if (employeeCountRes.ok) {
                    const countData = await employeeCountRes.json();
                    totalEmployees = countData.count || 0;
                } else {
                    console.error('Gagal memuat jumlah pegawai');
                    attendanceError = true;
                }

                if (!attendanceError) {
                    const presentCount = Array.isArray(attendancesData) ? attendancesData.length : 0;
                    document.getElementById('stat-pegawai-hadir').innerText = presentCount + '/' + totalEmployees;
                    renderAvatars(attendancesData);
                }

                // 4. Recent transactions table
                renderRecentTransactions(salesData);

            } catch (e) {
                console.error('Error loading dashboard data:', e);
                // Keep -- placeholders
            }
        }

        function renderAvatars(attendances) {
            const container = document.getElementById('avatar-stack');
            if (!container) return;

            // Employee IDs present today (from attendance records that include the employee relation)
            const presentIds = new Set(
                attendances.map(a => a.employee_id || (a.employee && a.employee.id))
            );

            // Use employees embedded in attendance records for avatar data
            const presentEmployees = attendances
                .map(a => a.employee)
                .filter(e => e && e.id);

            // Build avatars: max 5, present first
            let html = '';
            presentEmployees.forEach((emp, i) => {
                if (i >= 5) return;
                html += '<div class="w-7 h-7 rounded-full bg-[#D8E1E8] border-2 border-white shadow-sm shrink-0" title="' + (emp.name || 'Karyawan') + '"></div>';
            });

            // Fill remaining slots with grey dots for absent (total - present count known from count endpoint)
            const remaining = Math.min(5 - presentEmployees.length, 5) - 0;
            for (let i = 0; i < (5 - presentEmployees.length); i++) {
                html += '<div class="w-7 h-7 rounded-full bg-[#4A5E70] border-2 border-white shadow-sm shrink-0" title="Belum hadir"></div>';
            }container.innerHTML = html;
        }

        function renderRecentTransactions(salesData) {
            const tbody = document.getElementById('recent-transactions-tbody');
            if (!tbody) return;

            const salesArray = Array.isArray(salesData) ? salesData : (salesData.data || []);
            const recent = salesArray.slice(0, 5);

            if (recent.length === 0) {
                tbody.innerHTML = '<tr><td colspan="6" class="px-6 py-8 text-center text-slate-400 text-sm">Belum ada transaksi hari ini.</td></tr>';
                return;
            }

            const isInProgress = s => (s.status || '').toLowerCase() === 'in_progress';
            const isVoided = s => (s.status || '').toLowerCase() === 'voided';

            tbody.innerHTML = recent.map(sale => {
                const items = sale.items || [];
                const actionCell = isInProgress(sale)
                    ? '<button onclick="markSaleCompleted(' + sale.id + ')" class="text-[10px] font-bold text-emerald-600 hover:text-emerald-800">Selesai</button>'
                    : '<span class="text-slate-400 text-xs">-</span>';
                const statusCell = isVoided(sale)
                    ? '<span class="inline-flex items-center px-3 py-1 rounded-full bg-rose-50 text-rose-700 border border-rose-200 text-[10px] font-extrabold uppercase tracking-wide">VOID</span>'
                    : (sale.is_fully_returned
                        ? '<span class="inline-flex items-center px-3 py-1 rounded-full bg-slate-100 text-slate-600 border border-slate-200/50 text-[10px] font-extrabold uppercase tracking-wide">RETUR</span>'
                        : getBonStatusBadge(sale.bon_status));
                return '<tr class="hover:bg-slate-50/40 transition-colors">' +
                    '<td class="px-6 py-4 text-slate-400 font-normal">' + formatTime(sale.created_at) + '</td>' +
                    '<td class="px-6 py-4 text-slate-800 font-semibold">' + (sale.plate_number || '-') + '</td>' +
                    '<td class="px-6 py-4 text-slate-500 font-normal">' + formatRingkasanItem(items) + '</td>' +
                    '<td class="px-6 py-4 text-right text-slate-800 font-semibold">' + formatRp(sale.grand_total) + '</td>' +
                    '<td class="px-6 py-4 text-center">' + statusCell + '</td>' +
                    '<td class="px-6 py-4 text-center">' + actionCell + '</td>' +
                    '</tr>';
            }).join('');
        }

        async function markSaleCompleted(saleId) {
            if (!confirm('Yakin tandai transaksi ini selesai?')) return;

            const response = await fetch(`/api/sales/${saleId}/status`, {
                method: 'PUT',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
                },
                body: JSON.stringify({ status: 'completed' })
            });

            const result = await response.json();

            if (response.ok && result.message) {
                alert(result.message);
                loadCashierDashboard();
            } else {
                const errorMsg = result.message || result.errors?.[Object.keys(result.errors || {})[0]]?.[0] || 'Gagal memproses.';
                alert(errorMsg);
            }
        }

        // Initialize on DOM ready
        document.addEventListener("DOMContentLoaded", loadCashierDashboard);
    </script>
    @include('partials.footer-scripts')
</body>
</html>
