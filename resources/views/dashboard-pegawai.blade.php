@include('partials.head', ['title' => 'Dasbor Pegawai - Bengkel Pro'])
<body class="h-full bg-slate-50 flex overflow-hidden">

    <!-- LEFT SIDEBAR -->
    @include('partials.sidebar-universal', ['active' => 'dasbor'])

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
                    <p class="text-amber-700 text-sm">Akun ini belum dihubungkan ke data pegawai. Minta admin menghubungkannya di Pegawai &amp; Payroll atau Pengaturan → Akun Pengguna.</p>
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
                     <div class="mt-2 text-[11px] text-slate-400" id="pegawai-month-subtitle">Bulan {{ date('F Y') }}</div>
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
                        <button id="pegawai-cal-prev" class="p-1.5 min-w-8 min-h-8 inline-flex items-center justify-center rounded-lg hover:bg-slate-100 transition-colors">
                            <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 text-slate-600" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/></svg>
                        </button>
                        <span id="pegawai-cal-month-year" class="text-sm font-semibold text-slate-700 min-w-[120px] text-center"></span>
                        <button id="pegawai-cal-next" class="p-1.5 min-w-8 min-h-8 inline-flex items-center justify-center rounded-lg hover:bg-slate-100 transition-colors">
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
                <div class="mt-3 flex flex-wrap gap-4 justify-center text-xs text-slate-500">
                    <div class="flex items-center gap-1.5"><span class="w-3 h-3 rounded-full bg-emerald-100 border border-emerald-300"></span><span>Hadir</span></div>
                    <div class="flex items-center gap-1.5"><span class="w-3 h-3 rounded-full bg-amber-100 border border-amber-300"></span><span>Izin</span></div>
                    <div class="flex items-center gap-1.5"><span class="w-3 h-3 rounded-full bg-orange-100 border border-orange-300"></span><span>Sakit</span></div>
                    <div class="flex items-center gap-1.5"><span class="w-3 h-3 rounded-full bg-rose-100 border border-rose-300"></span><span>Alfa</span></div>
                    <div class="flex items-center gap-1.5"><span class="w-2.5 h-2.5 rounded-full bg-rose-500"></span><span>Kasbon</span></div>
                    <div class="flex items-center gap-1.5"><span class="w-3 h-3 rounded bg-white ring-2 ring-sky-500"></span><span>Tanggal gajian</span></div>
                </div>
            </section>

            <!-- Riwayat Absensi Table -->
            <section class="bg-white border border-slate-100 rounded-3xl p-6 shadow-[0_4px_20px_rgba(15,23,42,0.02)]">
                <div class="flex items-center justify-between mb-6">
                    <div>
                        <h3 class="text-lg font-bold text-slate-800">Riwayat Absensi</h3>
                        <p class="text-sm text-slate-500 mt-1" id="pegawai-riwayat-subtitle">Riwayat absensi bulan ini</p>
                    </div>
                    <button type="button" onclick="TableRowTools.copyTableAsTSV(document.getElementById('pegawai-absensi-table').closest('table')).then(() => showToast('Tabel disalin (format TSV).'))"
                        class="px-3 py-1.5 rounded-lg text-[11px] font-bold border border-slate-200 text-slate-600 hover:bg-slate-50 transition-all cursor-pointer">
                        Salin Tabel
                    </button>
                </div>

                <div class="overflow-x-auto">
                    <table data-paginate class="w-full text-sm" data-readonly-table="Halaman pribadi pegawai untuk melihat riwayat absensinya sendiri. Pegawai tidak boleh mengedit absensinya sendiri (ditegakkan di server, lihat AttendanceRouteGuardTest); jalur edit untuk admin ada di cashier/attendance, bukan di sini.">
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
        let pegawaiEmployeeId = null;
        let pegawaiExtras = { kasbons: [], payday: null }; // K96c: kasbon + tanggal gajian untuk kalender

        function currentMonthStr() {
            const y = pegawaiCurrentMonth.getFullYear();
            const m = pegawaiCurrentMonth.getMonth() + 1;
            return y + '-' + String(m).padStart(2, '0');
        }
        function monthYearLabel(d) {
            return d.toLocaleDateString('id-ID', { month: 'long', year: 'numeric' });
        }
        function formatTime(val) {
            if (!val) return '-';
            const t = new Date(val);
            return isNaN(t.getTime()) ? val : t.toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' });
        }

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

                // Belum terhubung: server mengirim null / {} (tanpa id).
                if (!employee || !employee.id) {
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

                const kb = (pegawaiExtras.kasbons || []).filter(k => k.date === dateStr);
                const isPayday = pegawaiExtras.payday === dateStr;
                const fmt = n => 'Rp ' + Math.round(n).toLocaleString('id-ID');
                const tip = [kb.length ? 'Kasbon: ' + kb.map(k => fmt(k.amount)).join('; ') : '', isPayday ? 'Tanggal gajian' : ''].filter(Boolean).join(' | ');
                const ring = isPayday && !bg.includes('ring-') ? ' ring-2 ring-inset ring-sky-500' : '';
                const kbMark = kb.length ? '<span class="absolute bottom-0.5 left-1 w-1.5 h-1.5 rounded-full bg-rose-500"></span>' : '';
                html += `<div class="${bg}${ring} border-b border-slate-50 h-10 flex items-center justify-center cursor-pointer transition-colors relative" ${tip ? `title="${tip}" onclick="showToast(this.title)"` : ''}>${d}${dot}${kbMark}</div>`;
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
                try {
                    const cal = await fetch(`/api/kasbons/calendar?month=${monthStr}&employee_id=${pegawaiEmployeeId}`, { headers: { 'Accept': 'application/json' } });
                    pegawaiExtras = cal.ok ? await cal.json() : { kasbons: [], payday: null };
                } catch (e) { pegawaiExtras = { kasbons: [], payday: null }; }

                const map = {};
                list.forEach(a => {
                    const ds = a.date || a.check_in_time || a.created_at;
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
            loadPegawaiAbsensi();
            loadPegawaiStats();
        });

        document.getElementById('pegawai-cal-next').addEventListener('click', () => {
            pegawaiCurrentMonth.setMonth(pegawaiCurrentMonth.getMonth() + 1);
            loadPegawaiCalendar();
            loadPegawaiAbsensi();
            loadPegawaiStats();
        });

        async function loadPegawaiStats() {
            if (!pegawaiEmployeeId) return;
            const monthStr = currentMonthStr();
            try {
                // --- Kasbon berjalan = approved only (paid excluded from payroll) ---
                const kasbonRes = await fetch(`/api/kasbons?employee_id=${pegawaiEmployeeId}&summary=1`, { headers: { 'Accept': 'application/json' } });
                const kasbonData = await kasbonRes.json();
                let totalKasbon = 0;
                if (kasbonData && typeof kasbonData.total_approved === 'number') {
                    totalKasbon = kasbonData.total_approved;
                }
                document.getElementById('pegawai-total-kasbon').textContent = 'Rp ' + totalKasbon.toLocaleString('id-ID');

                // --- Absensi: present-type (Hadir) days; weekly = current week (server now), monthly = selected month ---
                const res = await fetch(`/api/attendances?employee_id=${pegawaiEmployeeId}&month=${monthStr}&summary=1`, { headers: { 'Accept': 'application/json' } });
                const att = await res.json();
                const s = att && att.summary ? att.summary : { weekly: 0, monthly: 0 };

                document.getElementById('pegawai-absensi-week').textContent = s.weekly;
                document.getElementById('pegawai-absensi-month').textContent = s.monthly;

                // Update subtitles for selected month
                document.getElementById('pegawai-month-subtitle').textContent = 'Bulan ' + monthYearLabel(pegawaiCurrentMonth);
                document.getElementById('pegawai-riwayat-subtitle').textContent = 'Riwayat absensi bulan ' + pegawaiCurrentMonth.toLocaleDateString('id-ID', { month: 'long' });
            } catch (e) {
                console.error('Pegawai stats load fail:', e);
            }
        }

        async function loadPegawaiAbsensi() {
            if (!pegawaiEmployeeId) return;
            try {
                const monthStr = currentMonthStr();
                const res = await fetch(`/api/attendances?employee_id=${pegawaiEmployeeId}&month=${monthStr}`, { headers: { 'Accept': 'application/json' } });
                const data = await res.json();
                const list = Array.isArray(data) ? data : (data.data || []);

                const tbody = document.getElementById('pegawai-absensi-table');

                if (list.length === 0) {
                    tbody.innerHTML = '<tr><td colspan="4" class="py-8 text-center text-sm text-slate-400">Belum ada data absensi.</td></tr>';
                    return;
                }

                const rows = list.slice().sort((a, b) => {
                    const da = new Date(a.date || a.check_in_time || a.created_at);
                    const db = new Date(b.date || b.check_in_time || b.created_at);
                    return db - da;
                });

                tbody.innerHTML = rows.map(a => {
                    const date = a.date || a.check_in_time || a.created_at;
                    const d = new Date(date);
                    const formattedDate = d.toLocaleDateString('id-ID', { day: 'numeric', month: 'long', year: 'numeric' });
                    const checkIn = formatTime(a.check_in_time);
                    const checkOut = formatTime(a.check_out_time);
                    const status = a.status || 'Hadir';
                    const statusBadge = status === 'Hadir'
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
@include('partials.footer-scripts')
</body>
</html>
