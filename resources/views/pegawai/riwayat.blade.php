@include('partials.head', ['title' => 'Riwayat Pengerjaan - Bengkel Pro'])

<body class="h-full bg-slate-50 flex flex-col">
    @include('partials.header-pegawai', ['title' => 'Riwayat Pengerjaan'])
    <div class="flex flex-1 overflow-hidden">
        @include('partials.sidebar-pegawai', ['active' => 'riwayat'])
        <main class="flex-1 overflow-y-auto bg-slate-50 flex items-center justify-center relative">
            <!-- Background Blur Decorative Elements -->
            <div class="absolute inset-0 z-0 overflow-hidden pointer-events-none">
                <div class="absolute -top-40 -left-40 w-96 h-96 rounded-full bg-emerald-200/40 blur-3xl"></div>
                <div class="absolute -bottom-40 -right-40 w-[500px] h-[500px] rounded-full bg-indigo-200/30 blur-3xl"></div>
                <div class="absolute top-1/2 left-1/2 -translate-x-1/2 -translate-y-1/2 w-[400px] h-[400px] rounded-full bg-teal-100/20 blur-3xl"></div>
            </div>

            <!-- Main Card -->
            <div class="relative z-10 w-full max-w-6xl mx-4 bg-white/95 rounded-[2.5rem] border border-slate-100 shadow-[0_20px_50px_rgba(15,23,42,0.06)] backdrop-blur-md p-6">
                
                <!-- Title and Actions -->
                <div class="flex items-center justify-between mb-6">
                    <div>
                        <h2 class="text-2xl font-extrabold text-slate-800 tracking-tight mb-1">
                            Riwayat Pengerjaan
                        </h2>
                        <p class="text-sm text-slate-500">Riwayat servis dan pemasangan yang sudah selesai</p>
                    </div>
                    <button type="button" id="refresh-riwayat"
                        class="p-2.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-600 transition-colors"
                        title="Refresh data">
                        <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2L20 10V6a4 4 0 00-4-4H5a4 4 0 00-4 4v4h4.416a2 2 0 011.977 1.357l1.85 4.624a3 3 0 001.496 1.857l1.388.56a2 2 0 001.94 0l.56-.23a2 2 0 011.94 0l.56.23a3 3 0 001.496-1.857l1.85-4.624A2 2 0 0015.582 9H20a4 4 0 004-4V4a4 4 0 00-4-4H9a4 4 0 00-4 4v5h4.416" />
                        </svg>
                    </button>
                </div>

                <!-- Loading State -->
                <div id="loading-state" class="text-center py-12">
                    <div class="inline-block w-12 h-12 border-4 border-slate-200 border-t-slate-600 rounded-full animate-spin mb-4"></div>
                    <p class="text-slate-500 text-sm">Memuat data riwayat pekerjaan...</p>
                </div>

                <!-- Empty State -->
                <div id="empty-state" class="text-center py-12 hidden">
                    <div class="w-16 h-16 mx-auto mb-4 rounded-full bg-slate-100 flex items-center justify-center">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-8 h-8 text-slate-400">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M19 11H5a2 2 0 010-4h14a2 2 0 010 4zm0 0v6a2 2 0 01-2 2H7a2 2 0 01-2-2v-6m0 0L9 7a2 2 0 012-2h2a2 2 0 012 2l-2 4" />
                        </svg>
                    </div>
                    <h3 class="text-lg font-bold text-slate-700 mb-2">Belum Ada Riwayat</h3>
                    <p class="text-slate-400 text-sm mb-4">Belum ada pekerjaan yang selesai untuk ditampilkan.</p>
                </div>

                <!-- Error State -->
                <div id="error-state" class="text-center py-12 hidden">
                    <div class="w-16 h-16 mx-auto mb-4 rounded-full bg-rose-100 flex items-center justify-center">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-8 h-8 text-rose-500">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01M5.07 19h13.86c1.54 0 2.5-1.67 1.73-3L13.73 4c-.77-1.33-2.69-1.33-3.46 0L3.34 16c-.77 1.33.19 3 1.73 3z" />
                        </svg>
                    </div>
                    <h3 class="text-lg font-bold text-rose-700 mb-2">Gagal Memuat Data</h3>
                    <p class="text-slate-400 text-sm mb-4" id="error-message">Terjadi kesalahan saat mengambil data riwayat.</p>
                </div>

                <!-- Data Table -->
                <div id="data-container" class="hidden">
                    <div class="overflow-x-auto">
                        <table class="w-full text-sm" data-readonly-table="Tabel riwayat pengerjaan untuk pegawai - menampilkan transaksi yang sudah selesai secara read-only. Pegawai tidak dapat mengubah data transaksi ini; data HPP tidak pernah ditampilkan.">
                            <thead>
                                <tr class="text-xs font-semibold text-slate-400 uppercase tracking-wider border-b border-slate-100">
                                    <th class="text-left py-3 px-2">Invoice</th>
                                    <th class="text-left py-3 px-2">Tanggal</th>
                                    <th class="text-left py-3 px-2">Customer</th>
                                    <th class="text-left py-3 px-2">Kendaraan</th>
                                    <th class="text-left py-3 px-2">Mekanik</th>
                                    <th class="text-left py-3 px-2">Barang</th>
                                    <th class="text-right py-3 px-2">Total</th>
                                </tr>
                            </thead>
                            <tbody id="riwayat-table-body" class="divide-y divide-slate-50">
                                <tr>
                                    <td colspan="7" class="py-8 text-center text-sm text-slate-400">Menunggu data...</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

                 <!-- Filter Note -->
                 <p class="mt-4 text-xs text-slate-400 text-center">
                     Riwayat ditampilkan hanya untuk transaksi yang Anda tangani sebagai mekanik (pekerjaan yang sudah selesai).
                 </p>
            </div>

        </main>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            loadRiwayat();
        });

        let employeeNameMap = {};

        async function loadRiwayat() {
            const loading = document.getElementById('loading-state');
            const empty = document.getElementById('empty-state');
            const error = document.getElementById('error-state');
            const dataContainer = document.getElementById('data-container');
            const tbody = document.getElementById('riwayat-table-body');

            function showEmpty(title, message) {
                tbody.innerHTML = '';
                empty.querySelector('h3').textContent = title;
                empty.querySelector('p').textContent = message;
                empty.classList.remove('hidden');
            }

            try {
                // Identify the employee linked to the logged-in user.
                // Laravel renders response()->json(null) as {} when unlinked,
                // so we must check for a real id rather than truthiness.
                const meRes = await fetch('/api/me/employee');
                if (!meRes.ok) {
                    throw new Error('Gagal memverifikasi akun pegawai.');
                }
                const emp = await meRes.json();

                // Not linked to any employee → honest empty state.
                // Do NOT fetch /api/sales here: that would download everyone's
                // jobs and leak pekerjaan orang lain to this pegawai.
                if (!emp || !emp.id) {
                    loading.classList.add('hidden');
                    showEmpty(
                        'Akun Belum Terhubung',
                        'Akun ini belum ditautkan ke data pegawai, sehingga riwayat pekerjaan pribadi belum dapat ditampilkan.'
                    );
                    return;
                }

                // Fetch employees for mechanic name lookup, then seed the
                // current employee's name from the me-endpoint response.
                const empListRes = await fetch('/api/employees');
                const empList = await empListRes.json();
                const employees = Array.isArray(empList) ? empList : [];
                employeeNameMap = {};
                employees.forEach(e => {
                    if (e.id && e.name) {
                        employeeNameMap[e.id] = e.name;
                    }
                });
                if (emp.name) {
                    employeeNameMap[emp.id] = emp.name;
                }

                // Fetch completed sales (riwayat pekerjaan)
                const res = await fetch('/api/sales?status=completed');
                const data = await res.json();
                const allSales = Array.isArray(data) ? data : [];

                // Filter client-side: keep only jobs where this employee
                // was the mechanic (SaleController@index has no mechanic filter).
                const sales = allSales.filter(s => s.mechanic_id === emp.id);

                loading.classList.add('hidden');

                if (sales.length === 0) {
                    showEmpty(
                        'Belum Ada Riwayat',
                        'Belum ada pekerjaan yang selesai untuk ditampilkan.'
                    );
                    return;
                }

                tbody.innerHTML = sales.map(sale => {
                    const date = sale.created_at ? new Date(sale.created_at).toLocaleDateString('id-ID', { 
                        day: 'numeric', 
                        month: 'short', 
                        year: 'numeric' 
                    }) : '-';
                    
                    const mechanicName = sale.mechanic_id && employeeNameMap[sale.mechanic_id] 
                        ? employeeNameMap[sale.mechanic_id] 
                        : (sale.mechanic_id ? `Mekanik #${sale.mechanic_id}` : '-');
                    
                    const itemsList = sale.items && Array.isArray(sale.items)
                        ? sale.items.map(it => it.product_name || 'Produk').join(', ')
                        : '-';
                    
                    const plate = sale.plate_number || '';
                    const motoType = sale.motorcycle_type || '';
                    const vehicle = (plate && motoType) 
                        ? `${plate} • ${motoType}` 
                        : (plate ? plate : (motoType ? motoType : '-'));
                    
                    const total = sale.grand_total || 0;
                    const formattedTotal = 'Rp ' + Number(total).toLocaleString('id-ID');

                    return '<tr class="hover:bg-slate-50/50 transition-colors">' +
                        '<td class="py-3 px-2 font-semibold text-slate-800">' + (sale.invoice_number || '#') + '</td>' +
                        '<td class="py-3 px-2 text-slate-500 text-xs">' + date + '</td>' +
                        '<td class="py-3 px-2 text-slate-600">' + sale.customer_name + '</td>' +
                        '<td class="py-3 px-2 text-slate-500 text-xs">' + vehicle + '</td>' +
                        '<td class="py-3 px-2 text-slate-600 text-sm">' + mechanicName + '</td>' +
                        '<td class="py-3 px-2 text-slate-500 text-xs">' + itemsList + '</td>' +
                        '<td class="py-3 px-2 text-right font-semibold text-slate-800">' + formattedTotal + '</td>' +
                    '</tr>';
                }).join('');

                dataContainer.classList.remove('hidden');
            } catch (e) {
                console.error('Load riwayat fail:', e);
                loading.classList.add('hidden');
                tbody.innerHTML = '';
                document.getElementById('error-message').textContent = e.message || 'Gagal memuat data riwayat.';
                error.classList.remove('hidden');
            }
        }

        // Refresh button handler
        document.getElementById('refresh-riwayat')?.addEventListener('click', function () {
            const tbody = document.getElementById('riwayat-table-body');
            tbody.innerHTML = '<tr><td colspan="7" class="py-8 text-center text-sm text-slate-400">Memuat ulang...</td></tr>';
            document.getElementById('data-container')?.classList.add('hidden');
            document.getElementById('empty-state')?.classList.add('hidden');
            document.getElementById('error-state')?.classList.add('hidden');
            loadRiwayat();
        });
    </script>
</body>
</html>
