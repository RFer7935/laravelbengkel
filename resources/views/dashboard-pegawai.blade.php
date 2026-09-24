@include('partials.head', ['title' => 'Dasbor Pegawai - Bengkel Pro'])
<body class="h-full bg-slate-50 flex overflow-hidden">

    <!-- LEFT SIDEBAR -->
    @include('partials.sidebar-pegawai', ['active' => 'dasbor'])

    <!-- MAIN CONTENT AREA -->
    <main class="flex-1 flex flex-col min-w-0 overflow-y-auto">
        @include('partials.announcement-banner')
        <!-- Top Bar Header -->
        @include('partials.header-pegawai')

        <!-- Content Body -->
        <div class="p-8 space-y-8" id="pegawai-content">
            <div id="pegawai-not-linked" class="hidden">
                <div class="bg-amber-50 border border-amber-200 rounded-3xl p-6 shadow-sm text-center">
                    <h3 class="text-lg font-bold text-amber-800 mb-2">Akun belum terhubung</h3>
                    <p class="text-amber-700 text-sm">Akun ini belum terhubung ke data pegawai. Hubungi admin untuk mengaitkan pegawai ke akun Anda.</p>
                </div>
            </div>
            <div id="pegawai-data" class="hidden space-y-8">
            
            <!-- Statistics Cards: Absensi & Kasbon -->
            <section class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-6">
                <!-- 1. Absensi Mingguan -->
                <div class="bg-white border border-slate-100 rounded-3xl p-6 shadow-[0_4px_20px_rgba(15,23,42,0.02)]">
                    <span class="text-xs font-semibold text-slate-400 block tracking-wide uppercase">Absensi Mingguan</span>
                    <div class="flex items-baseline gap-1 mt-2">
                        <span class="text-3xl font-extrabold text-slate-800 tracking-tight" id="pegawai-absensi-week">0</span>
                        <span class="text-xs font-semibold text-slate-400 ml-1">hari</span>
                    </div>
                    <div class="mt-2 text-[11px] text-slate-400">Minggu ini</div>
                </div>

                <!-- 2. Absensi Bulanan -->
                <div class="bg-white border border-slate-100 rounded-3xl p-6 shadow-[0_4px_20px_rgba(15,23,42,0.02)]">
                    <span class="text-xs font-semibold text-slate-400 block tracking-wide uppercase">Absensi Bulanan</span>
                    <div class="flex items-baseline gap-1 mt-2">
                        <span class="text-3xl font-extrabold text-slate-800 tracking-tight" id="pegawai-absensi-month">0</span>
                        <span class="text-xs font-semibold text-slate-400 ml-1">hari</span>
                    </div>
                    <div class="mt-2 text-[11px] text-slate-400">Bulan {{ date('F Y') }}</div>
                </div>

                <!-- 3. Total Kasbon -->
                <div class="bg-white border border-slate-100 rounded-3xl p-6 shadow-[0_4px_20px_rgba(15,23,42,0.02)]">
                    <span class="text-xs font-semibold text-slate-400 block tracking-wide uppercase">Total Kasbon</span>
                    <div class="flex items-baseline gap-1 mt-2">
                        <span class="text-3xl font-extrabold text-slate-800 tracking-tight" id="pegawai-total-kasbon">Rp 0</span>
                    </div>
                    <div class="mt-2 text-[11px] text-slate-400">Kasbon berjalan</div>
                </div>
            </section>

            <!-- Kalender Absensi (read-only) -->
            <section class="bg-white border border-slate-100 rounded-3xl p-6 shadow-[0_4px_20px_rgba(15,23,42,0.02)]">
                <div class="flex items-center justify-between mb-6">
                    <div>
                        <h3 class="text-lg font-bold text-slate-800">Kalender Absensi</h3>
                        <p class="text-sm text-slate-500 mt-1">Ringkasan kehadiran bulan ini</p>
                    </div>
                    <div class="flex items-center gap-2">
                        <button id="pegawai-cal-prev" class="p-1.5 rounded-lg hover:bg-slate-100 transition-colors">
                            <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 text-slate-600" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/></svg>
                        </button>
                        <span id="pegawai-cal-month-year" class="text-sm font-semibold text-slate-700 min-w-[120px] text-center"></span>
                        <button id="pegawai-cal-next" class="p-1.5 rounded-lg hover:bg-slate-100 transition-colors">
                            <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 text-slate-600" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
                        </button>
                    </div>
                </div>

                <div id="pegawai-calendar-grid" class="grid grid-cols-7 text-[10px] font-semibold text-slate-400 uppercase tracking-wider">
                    <div class="text-center py-2">Min</div>
                    <div class="text-center py-2">Sen</div>
                    <div class="text-center py-2">Sel</div>
                    <div class="text-center py-2">Rab</div>
                    <div class="text-center py-2">Kam</div>
                    <div class="text-center py-2">Jum</div>
                    <div class="text-center py-2">Sab</div>
                </div>
                <div id="pegawai-calendar-days" class="grid grid-cols-7 text-xs text-slate-600"></div>
            </section>

            <!-- Riwayat Absensi Table -->
            <section class="bg-white border border-slate-100 rounded-3xl p-6 shadow-[0_4px_20px_rgba(15,23,42,0.02)]">
                <div class="flex items-center justify-between mb-6">
                    <div>
                        <h3 class="text-lg font-bold text-slate-800">Riwayat Absensi</h3>
                        <p class="text-sm text-slate-500 mt-1">Riwayat absensi bulan ini</p>
                    </div>
                    <button type="button" onclick="TableRowTools.copyTableAsTSV(document.getElementById('pegawai-absensi-table').closest('table')).then(() => showToast('Tabel disalin (format TSV).'))"
                        class="px-3 py-1.5 rounded-lg text-[11px] font-bold border border-slate-200 text-slate-600 hover:bg-slate-50 transition-all cursor-pointer">
                        Salin Tabel
                    </button>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-sm" data-readonly-table="Halaman pribadi pegawai untuk melihat riwayat absensinya sendiri. Pegawai tidak boleh mengedit absensinya sendiri (ditegakkan di server, lihat AttendanceRouteGuardTest); jalur edit untuk admin ada di cashier/attendance, bukan di sini.">
                        <thead>
                            <tr class="text-xs font-semibold text-slate-400 uppercase tracking-wider border-b border-slate-100">
                                <th class="text-left py-3">Tanggal</th>
                                <th class="text-left py-3">Jam Masuk</th>
                                <th class="text-left py-3">Jam Keluar</th>
                                <th class="text-left py-3">Status</th>
                            </tr>
                        </thead>
                        <tbody id="pegawai-absensi-table" class="divide-y divide-slate-50">
                            <tr>
                                <td colspan="4" class="py-8 text-center text-sm text-slate-400">Memuat data absensi...</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>

        </div>
    </main>

    <script src="{{ asset('js/inline-table-tools.js') }}?v={{ filemtime(public_path('js/inline-table-tools.js')) }}"></script>
    <script>
        let pegawaiCurrentMonth = new Date();
        document.addEventListener('DOMContentLoaded', function () {
            loadMeEmployee();
        });

        // ========== Load logged-in employee ==========
        async function loadMeEmployee() {
            const notLinked = document.getElementById('pegawai-not-linked');
            const dataContainer = document.getElementById('pegawai-data');
            try {
                const res = await fetch('/api/me/employee', { headers: { 'Accept': 'application/json' } });
                const employee = await res.json();

                if (!employee || employee === null) {
                    notLinked.classList.remove('hidden');
                    return;
                }

                pegawaiEmployeeId = employee.id;
                dataContainer.classList.remove('hidden');
                notLinked.classList.add('hidden');

                loadPegawaiStats();
                loadPegawaiCalendar();
                loadPegawaiAbsensi();
            } catch (err) {
                notLinked.classList.remove('hidden');
                console.error('me/employee load fail:', err);
            }
        }

        function renderPegawaiCalendar(attendanceMap) {
            const grid = document.getElementById('pegawai-calendar-days');
            const label = document.getElementById('pegawai-cal-month-year');

            const now = pegawaiCurrentMonth;
            const year = now.getFullYear();
            const month = now.getMonth();

            label.textContent = now.toLocaleDateString('id-ID', { month: 'long', year: 'numeric' });

            const firstDay = new Date(year, month, 1);
            const startDay = (firstDay.getDay() + 6) % 7; // Monday-start adjustment not needed; Sunday(0)=Min
            const daysInMonth = new Date(year, month + 1, 0).getDate();

            // Leading blanks
            let html = '';
            for (let i = 0; i < startDay; i++) {
                html += '<div></div>';
            }

            for (let d = 1; d <= daysInMonth; d++) {
                const dateStr = `${year}-${String(month + 1).padStart(2, '0')}-${String(d).padStart(2, '0')}`;
                const rec = attendanceMap[dateStr];
                let bg = 'bg-white';
                let dot = '';

                if (rec) {
                    if (rec.status === 'Hadir') {
                        bg = 'bg-emerald-50';
                    } else if (rec.status === 'Izin') {
                        bg = 'bg-amber-50';
                    } else if (rec.status === 'Sakit') {
                        bg = 'bg-orange-50';
                    } else if (rec.status === 'Alfa') {
                        bg = 'bg-rose-50';
                    }
                    dot = '<div class="w-1 h-1 rounded-full bg-current opacity-40 mt-0.5"></div>';
                }

                // Highlight today
                const today = new Date();
                if (d === today.getDate() && month === today.getMonth() && year === today.getFullYear()) {
                    bg = 'bg-slate-50 ring-1 ring-emerald-500';
                }

                html += `<div class="${bg} border-b border-slate-50 h-10 flex items-center justify-center cursor-pointer transition-colors relative">${d}${dot}</div>`;
            }

            grid.innerHTML = html;
        }

        async function loadPegawaiCalendar() {
            if (!pegawaiEmployeeId) return;
            try {
                const now = pegawaiCurrentMonth;
                const monthStr = `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}`;
                const res = await fetch(`/api/attendances?month=${monthStr}&employee_id=${pegawaiEmployeeId}`, { headers: { 'Accept': 'application/json' } });
                const data = await res.json();
                const list = Array.isArray(data) ? data : (data.data || []);

                const map = {};
                list.forEach(a => {
                    const ds = a.date || a.check_in || a.created_at;
                    if (ds) map[ds.split('T')[0]] = a;
                });

                renderPegawaiCalendar(map);
            } catch (e) {
                console.error('Calendar load fail:', e);
            }
        }

        document.getElementById('pegawai-cal-prev').addEventListener('click', () => {
            pegawaiCurrentMonth.setMonth(pegawaiCurrentMonth.getMonth() - 1);
            loadPegawaiCalendar();
        });

        document.getElementById('pegawai-cal-next').addEventListener('click', () => {
            pegawaiCurrentMonth.setMonth(pegawaiCurrentMonth.getMonth() + 1);
            loadPegawaiCalendar();
        });

        async function loadPegawaiStats() {
            try {
                const kasbonUrl = pegawaiEmployeeId 
                    ? `/api/kasbons?employee_id=${pegawaiEmployeeId}` 
                    : '/api/kasbons';
                const kasbonRes = await fetch(kasbonUrl, { headers: { 'Accept': 'application/json' } });
                const kasbonData = await kasbonRes.json();

                let totalKasbon = 0;
                if (Array.isArray(kasbonData)) {
                    totalKasbon = kasbonData.reduce((sum, k) => sum + parseFloat(k.amount || 0), 0);
                } else if (kasbonData.data && Array.isArray(kasbonData.data)) {
                    totalKasbon = kasbonData.data.reduce((sum, k) => sum + parseFloat(k.amount || 0), 0);
                }

                document.getElementById('pegawai-total-kasbon').textContent = 
                    'Rp ' + totalKasbon.toLocaleString('id-ID');

                const attUrl = pegawaiEmployeeId
                    ? `/api/attendances?employee_id=${pegawaiEmployeeId}`
                    : '/api/attendances';
                const attRes = await fetch(attUrl, { headers: { 'Accept': 'application/json' } });
                const attData = await attRes.json();
                const attList = Array.isArray(attData) ? attData : (attData.data || []);

                const now = new Date();
                const dayOfWeek = now.getDay();
                const startOfWeek = new Date(now);
                startOfWeek.setDate(now.getDate() - (dayOfWeek === 0 ? 6 : dayOfWeek - 1));
                startOfWeek.setHours(0, 0, 0, 0);

                const startOfMonth = new Date(now.getFullYear(), now.getMonth(), 1);

                const weekCount = attList.filter(a => {
                    const d = new Date(a.date || a.check_in || a.created_at);
                    return d >= startOfWeek;
                }).length;

                const monthCount = attList.filter(a => {
                    const d = new Date(a.date || a.check_in || a.created_at);
                    return d >= startOfMonth;
                }).length;

                document.getElementById('pegawai-absensi-week').textContent = weekCount;
                document.getElementById('pegawai-absensi-month').textContent = monthCount;

            } catch (e) {
                console.error('Pegawai stats load fail:', e);
            }
        }

        async function loadPegawaiAbsensi() {
            if (!pegawaiEmployeeId) return;
            try {
                const res = await fetch(`/api/attendances?employee_id=${pegawaiEmployeeId}`, { headers: { 'Accept': 'application/json' } });
                const data = await res.json();
                const list = Array.isArray(data) ? data : (data.data || []);

                const tbody = document.getElementById('pegawai-absensi-table');

                if (list.length === 0) {
                    tbody.innerHTML = '<tr><td colspan="4" class="py-8 text-center text-sm text-slate-400">Belum ada data absensi.</td></tr>';
                    return;
                }

                const now = new Date();
                const startOfMonth = new Date(now.getFullYear(), now.getMonth(), 1);
                const monthData = list.filter(a => {
                    const d = new Date(a.date || a.check_in || a.created_at);
                    return d >= startOfMonth;
                }).sort((a, b) => {
                    const da = new Date(a.date || a.check_in || a.created_at);
                    const db = new Date(b.date || b.check_in || b.created_at);
                    return db - da;
                });

                if (monthData.length === 0) {
                    tbody.innerHTML = '<tr><td colspan="4" class="py-8 text-center text-sm text-slate-400">Belum ada data absensi bulan ini.</td></tr>';
                    return;
                }

                tbody.innerHTML = monthData.map(a => {
                    const date = a.date || a.check_in || a.created_at;
                    const d = new Date(date);
                    const formattedDate = d.toLocaleDateString('id-ID', { day: 'numeric', month: 'long', year: 'numeric' });
                    const checkIn = a.check_in ? new Date(a.check_in).toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' }) : '-';
                    const checkOut = a.check_out ? new Date(a.check_out).toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' }) : '-';
                    const status = a.status || 'hadir';
                    const statusBadge = status === 'hadir' 
                        ? '<span class="inline-flex items-center gap-1 px-2.5 py-1 bg-emerald-50 text-emerald-700 border border-emerald-100 rounded-full text-[10px] font-extrabold uppercase"><span class="w-1.5 h-1.5 bg-emerald-500 rounded-full"></span> Hadir</span>'
                        : '<span class="inline-flex items-center gap-1 px-2.5 py-1 bg-amber-50 text-amber-700 border border-amber-100 rounded-full text-[10px] font-extrabold uppercase"><span class="w-1.5 h-1.5 bg-amber-500 rounded-full"></span> ' + status.charAt(0).toUpperCase() + status.slice(1) + '</span>';

                    return '<tr class="hover:bg-slate-50/50 transition-colors">' +
                        '<td class="py-3.5 font-semibold text-slate-800">' + formattedDate + '</td>' +
                        '<td class="py-3.5 text-slate-600">' + checkIn + '</td>' +
                        '<td class="py-3.5 text-slate-600">' + checkOut + '</td>' +
                        '<td class="py-3.5">' + statusBadge + '</td>' +
                    '</tr>';
                }).join('');

            } catch (e) {
                console.error('Pegawai absensi load fail:', e);
                const tbody = document.getElementById('pegawai-absensi-table');
                tbody.innerHTML = '<tr><td colspan="4" class="py-8 text-center text-sm text-rose-500">Gagal memuat data absensi.</td></tr>';
            }
        }
    </script>
</body>
</html>
