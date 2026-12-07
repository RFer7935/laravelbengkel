@include('partials.head', ['title' => 'Absensi & HR Kasir - Bengkel Pro'])
<body class="h-full bg-slate-50 flex overflow-hidden">

    <!-- LEFT SIDEBAR -->
    @include('partials.sidebar-universal', ['active' => 'absensi'])

    <!-- MAIN CONTENT AREA -->
    <main class="flex-1 flex flex-col min-w-0 overflow-y-auto">
        <!-- Top Bar Header -->
        @include('partials.header-cashier')

        <!-- Content Body -->
        <div class="p-8 space-y-8">
            <!-- Toast Alert (Hidden by default) -->
            <div id="toast" class="hidden fixed bottom-5 right-5 z-50 flex items-center gap-3 bg-slate-900 text-white px-5 py-3.5 rounded-2xl shadow-xl transition-all duration-300">
                <span class="w-2.5 h-2.5 rounded-full bg-emerald-400"></span>
                <span id="toast-message" class="text-sm font-semibold">Absensi berhasil disimpan!</span>
            </div>

            <!-- Page Title -->
            <div class="flex justify-between items-center">
                <div>
                    <h2 class="text-2xl font-extrabold text-slate-800 tracking-tight">Manajemen Absensi & HR</h2>
                    <p class="text-slate-500 text-sm mt-1">Kelola kehadiran staf harian dan pengajuan kasbon cepat.</p>
                </div>
                <!-- Stat Badges -->
                <div class="flex gap-4">
                    <div class="bg-white border border-slate-100 rounded-2xl px-5 py-3 text-center shadow-sm">
                        <span class="text-[10px] text-slate-400 font-bold block uppercase tracking-wider">Hadir Hari Ini</span>
                        <span id="total-present" class="text-lg font-extrabold text-[#12A26A] mt-0.5 block">0 / 0</span>
                    </div>
                    <div class="bg-white border border-slate-100 rounded-2xl px-5 py-3 text-center shadow-sm">
                        <span class="text-[10px] text-slate-400 font-bold block uppercase tracking-wider">Total Kasbon Pending</span>
                        <span id="total-kasbon-pending" class="text-lg font-extrabold text-slate-700 mt-0.5 block">Rp 0</span>
                    </div>
                </div>
            </div>

            <!-- Main Layout Grid -->
            <div class="grid grid-cols-1 xl:grid-cols-3 gap-8 items-start">
                
                <!-- Left: Daily Attendance list (Col Span 2) -->
                <div class="xl:col-span-2 space-y-6">
                    <div class="bg-white border border-slate-100 rounded-3xl p-6 shadow-sm">
                        <div class="flex justify-between items-center mb-6">
                            <div>
                                <h3 class="text-lg font-bold text-slate-800">Daftar Kehadiran Staf</h3>
                                <p class="text-slate-400 text-xs mt-0.5">Atur status kehadiran masing-masing pegawai & kasir hari ini.</p>
                            </div>
                             <span class="flex items-center gap-2">
                                 <select id="attendance-sort" onchange="arrangeAttendance(this.value)" class="text-xs border border-slate-200 rounded-lg px-2 py-1 text-slate-600 bg-white">
                                     <option value="position">Urut: Jabatan</option>
                                     <option value="name">Urut: Nama</option>
                                 </select>
                                 <span class="text-xs font-semibold bg-emerald-50 text-emerald-700 border border-emerald-100 px-3 py-1 rounded-full" id="attendance-target-label">
                                     Target: -
                                 </span>
                             </span>
                        </div>

                        <!-- Attendance Table -->
                        <div class="divide-y divide-slate-100" id="attendance-list">
                            <!-- Dynamic from API -->
                        </div>

                        <!-- Submit Button -->
                        <div class="mt-8 pt-6 border-t border-slate-100 flex justify-end">
                            <button onclick="saveAttendance()" class="bg-[#006341] hover:bg-[#005034] text-white font-bold py-3 px-6 rounded-xl flex items-center gap-2 shadow-md hover:shadow-lg transition-all cursor-pointer">
                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" class="w-4 h-4">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5" />
                                </svg>
                                <span>Simpan Absensi Hari Ini</span>
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Right: Quick Kasbon Form -->
                <div class="space-y-6">
                    <div class="bg-white border border-slate-100 rounded-3xl p-6 shadow-sm">
                        <h3 class="text-lg font-bold text-slate-800 mb-2">Pencatatan Kasbon Cepat</h3>
                        <p class="text-slate-400 text-xs mb-5">Ajukan pinjaman one-time untuk pegawai/staf yang bertugas.</p>

                        <form id="kasbon-form" onsubmit="submitKasbon(event)" class="space-y-4">
                            <!-- Select Employee -->
                            <div>
                                <label for="kasbon-pegawai" class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Nama Pegawai</label>
                                <select id="kasbon-pegawai" data-searchable required class="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-slate-700 text-sm focus:outline-none focus:border-emerald-600 focus:bg-white transition-all">
                                    <option value="" disabled selected>Pilih Pegawai...</option>
                                </select>
                            </div>

                            <!-- Nominal -->
                            <div>
                                <label for="kasbon-nominal" class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Jumlah Pinjaman (Rp)</label>
                                <div class="relative flex items-center">
                                    <span class="absolute left-4 text-slate-400 text-sm font-bold">Rp</span>
                                    <input type="text" inputmode="numeric" data-rupiah id="kasbon-nominal" placeholder="Contoh: 50000" required
                                        class="w-full pl-11 pr-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-slate-800 placeholder-slate-400 text-sm focus:outline-none focus:border-emerald-600 focus:bg-white transition-all">
                                </div>
                            </div>

                            <!-- Reason -->
                            <div>
                                <label for="kasbon-alasan" class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Alasan Kasbon</label>
                                <textarea id="kasbon-alasan" rows="2" placeholder="Tulis alasan kasbon singkat..." required
                                    class="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-slate-800 placeholder-slate-400 text-sm focus:outline-none focus:border-emerald-600 focus:bg-white transition-all"></textarea>
                            </div>

                            <!-- Submit button -->
                            <button type="submit" class="w-full bg-[#12A26A] hover:bg-[#0e7d51] text-white font-bold py-2.5 px-4 rounded-xl flex items-center justify-center gap-1.5 transition-all shadow-md shadow-emerald-700/10 cursor-pointer text-sm">
                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" class="w-4 h-4">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
                                </svg>
                                <span>Ajukan Kasbon</span>
                            </button>
                        </form>
                    </div>
                </div>

            </div>

            <!-- Bottom Section: Kasbon & Log History -->
            <section class="bg-white border border-slate-100 rounded-3xl p-6 shadow-sm">
                <div class="flex justify-between items-center mb-6">
                    <div>
                        <h3 class="text-lg font-bold text-slate-800">Riwayat Pengajuan Kasbon</h3>
                        <p class="text-slate-400 text-xs mt-0.5">Semua kasbon pegawai beserta statusnya. Pengajuan baru membutuhkan persetujuan Super Admin.</p>
                    </div>
                    <div class="flex items-center gap-2 flex-wrap justify-end">
                    <select id="kasbon-filter-pegawai" data-searchable class="px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs min-w-[160px]">
                        <option value="">Semua Pegawai</option>
                    </select>
                    <button type="button" onclick="TableRowTools.copyTableAsTSV(document.getElementById('kasbon-table-body').closest('table')).then(() => showToast('Tabel disalin (format TSV).'))"
                        class="px-3.5 py-2 rounded-xl text-xs font-bold border border-slate-200 text-slate-600 hover:bg-slate-50 transition-all cursor-pointer">
                        Salin Tabel
                    </button>
                    </div>
                </div>

                <div class="overflow-x-auto">
                    <table data-paginate class="w-full border-collapse text-left text-sm text-slate-600" data-editable data-resource="/api/kasbons">
                        <thead>
                            <tr class="bg-slate-50/50 border-b border-slate-100 text-[10px] font-bold text-slate-400 tracking-wider uppercase select-none">
                                <th class="px-6 py-3" data-readonly>Nama Pegawai</th>
                                <th class="px-6 py-3" data-readonly>Waktu Pengajuan</th>
                                <th class="px-6 py-3" data-field="amount" data-type="number" data-money>Jumlah Kasbon</th>
                                <th class="px-6 py-3" data-field="reason" data-type="text">Alasan</th>
                                <th class="px-6 py-3 text-center" data-readonly>Status</th>
                                <th class="px-6 py-3 text-right" data-readonly>Aksi</th>
                            </tr>
                        </thead>
                        <tbody id="kasbon-table-body" class="divide-y divide-slate-50 font-medium">
                            <!-- Loaded from API -->
                        </tbody>
                    </table>
                </div>
            </section>

        </div>
    </main>

    <!-- JS Logic: Attendance + Kasbon from DB -->
    <script src="{{ asset('js/inline-table-tools.js') }}?v={{ filemtime(public_path('js/inline-table-tools.js')) }}"></script>
    <script src="{{ asset('js/kasbon-actions.js') }}?v={{ filemtime(public_path('js/kasbon-actions.js')) }}"></script>
    <script src="{{ asset('js/employee-sort.js') }}?v={{ filemtime(public_path('js/employee-sort.js')) }}"></script>
    <script>
        let presentCount = 0, totalStaf = 0, totalKasbonPending = 0;
        let employees = [];
        let kasbonPendingData = {};
        let attendanceSavedToday = false;

        // Compute target label: count active employees.
        function getTargetLabel() {
            const now = new Date();
            const jakarta = new Date(now.getTime() + (7 * 60 * 60 * 1000));
            const today = jakarta.toISOString().split('T')[0];
            return `${totalStaf} Pegawai`;
        }

        window.updateAttendanceStateLabel = function() {
            const label = document.getElementById('attendance-target-label');
            if (label) {
                label.textContent = (attendanceSavedToday
                    ? `Terhitung: ${presentCount} Hadir dari ${totalStaf}`
                    : `Belum disimpan — ${getTargetLabel()}`);
            }
        };

        function csrfHeaders() {
            return {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || ''
            };
        }

        function formatRp(val) {
            return new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', minimumFractionDigits: 0 }).format(val).replace(/,00$/, '').replace('IDR', 'Rp');
        }

        // K105d: tanggal hari ini (WIB) dan apakah Minggu: pegawai harian punya pilihan gaji Minggu.
        function todayJakarta() {
            return new Date(Date.now() + (7 * 60 * 60 * 1000)).toISOString().split('T')[0];
        }
        const todayIsSunday = new Date(todayJakarta() + 'T00:00:00').getDay() === 0;

        function setStatus(employeeId, status) {
            const row = document.querySelector(`[data-id="${employeeId}"]`);
            if (!row) return;
            const extra = document.getElementById(`harian-extra-${employeeId}`);
            if (extra) extra.classList.toggle('hidden', status !== 'Hadir');
            const buttons = row.querySelectorAll('.status-btn');
            buttons.forEach(btn => {
                const bs = btn.getAttribute('data-status');
                btn.className = 'status-btn px-3 py-1.5 max-lg:min-h-8 text-xs font-semibold rounded-lg text-slate-500 hover:text-slate-700 transition-all';
                if (bs === status) {
                    const colors = { Hadir: 'bg-[#12A26A] text-white shadow-sm', Sakit: 'bg-amber-500 text-white shadow-sm', Izin: 'bg-sky-500 text-white shadow-sm', Alfa: 'bg-rose-500 text-white shadow-sm' };
                    btn.className = `status-btn px-3 py-1.5 max-lg:min-h-8 text-xs font-bold rounded-lg transition-all ${colors[status] || ''}`;
                }
            });
            const label = document.getElementById(`status-label-${employeeId}`);
            if (label) label.style.display = 'none';
            window.recalculatePresentStats(status);
            window.updateAttendanceStateLabel();
        }

        // status = optional; if null, assume unsaved change
        window.recalculatePresentStats = function(status = null) {
            let p = 0;
            // Count only buttons with saved-style (green-bg), not default grey buttons
            document.querySelectorAll('#attendance-list > div').forEach(row => {
                const active = row.querySelector('.bg-\\[\\#12A26A\\]');
                if (active) p++;
            });
            presentCount = p;
            const label = document.getElementById('total-present');
            if (label) {
                if (attendanceSavedToday || status) {
                    label.innerText = `${presentCount} / ${totalStaf}`;
                } else {
                    // unsaved: don't count toggle buttons, show 0 / N
                    label.innerText = `0 / ${totalStaf}`;
                }
            }
        };

        function renderEmployeeRow(emp) {
            const initials = (emp.name || '').split(' ').map(w => w[0]).join('').toUpperCase().slice(0, 2);
            const div = document.createElement('div');
            div.className = 'py-4 flex flex-col sm:flex-row sm:items-center justify-between gap-4';
            div.dataset.id = emp.id;
            div.innerHTML = `
                <div class="flex items-center gap-3">
                    <div class="w-10 h-10 rounded-full bg-emerald-50 border border-emerald-100 flex items-center justify-center font-bold text-[#12A26A] text-sm uppercase shrink-0">${initials}</div>
                    <div>
                        <h4 class="text-sm font-bold text-slate-800">${emp.name}</h4>
                        <span class="text-xs text-slate-400 block mt-0.5">${emp.position || ''}</span>
                    </div>
                </div>
                <div class="flex flex-col gap-2 sm:items-end">
                 <div class="flex items-center gap-1.5 bg-slate-50 p-1 rounded-xl w-fit">
                    ${['Hadir','Izin','Sakit','Alfa'].map(s => `
                        <button onclick="window.setStatus(${emp.id}, '${s}')" class="status-btn px-3 py-1.5 max-lg:min-h-8 text-xs font-semibold rounded-lg text-slate-500 hover:text-slate-700 transition-all" data-status="${s}">${s}</button>
                    `).join('')}
                    <span id="status-label-${emp.id}" class="text-[10px] font-semibold text-slate-400">Belum diisi</span>
                </div>
                ${emp.salary_scheme === 'harian' ? `
                <div id="harian-extra-${emp.id}" class="hidden flex flex-wrap items-center gap-3 text-xs text-slate-600">
                    <label class="flex items-center gap-1.5 cursor-pointer">
                        <input type="checkbox" id="meal-${emp.id}" class="w-4 h-4 rounded border-slate-300">
                        <span>Ambil uang makan (${formatRp(emp.meal_allowance)})</span>
                    </label>
                    ${todayIsSunday ? `
                    <select id="sunpay-${emp.id}" aria-label="Gaji Minggu ${emp.name}" class="px-2 py-1 bg-white border border-slate-200 rounded-lg text-xs">
                        <option value="rekap">Gaji Minggu: masuk rekap</option>
                        <option value="tunai">Gaji Minggu: dibayar tunai</option>
                    </select>` : ''}
                </div>` : ''}
                </div>
            `;
            return div;
        }

        // K101b: urut Jabatan (bawaan, dengan judul grup) atau Nama. Baris hanya dipindah, bukan dibuat ulang,
        // jadi status yang sudah dipilih tetap; saveAttendance membaca data-id tiap baris.
        window.arrangeAttendance = function (mode) {
            const list = document.getElementById('attendance-list');
            list.querySelectorAll('.att-group').forEach(h => h.remove());
            const rows = {};
            list.querySelectorAll(':scope > div[data-id]').forEach(r => { rows[r.dataset.id] = r; });
            const sorted = [...employees].sort(mode === 'name' ? (a, b) => EmployeeSort.text(a.name, b.name) : EmployeeSort.byPosition);
            let prev = null;
            sorted.forEach(emp => {
                if (mode !== 'name' && emp.position !== prev) {
                    prev = emp.position;
                    const h = document.createElement('h5');
                    h.className = 'att-group pt-4 pb-1 text-[11px] font-bold uppercase tracking-wider text-slate-400';
                    h.textContent = emp.position || 'Lainnya';
                    list.appendChild(h);
                }
                if (rows[emp.id]) list.appendChild(rows[emp.id]);
            });
        };

        async function loadEmployees() {
            try {
                const res = await fetch('/api/employees?is_active=1');
                employees = await res.json();
                const list = document.getElementById('attendance-list');
                list.innerHTML = '';
                const select = document.getElementById('kasbon-pegawai');
                select.innerHTML = '<option value="" disabled selected>Pilih Pegawai...</option>';

                totalStaf = employees.length;
                employees.forEach(emp => {
                    list.appendChild(renderEmployeeRow(emp));
                    const opt = document.createElement('option');
                    opt.value = emp.id;
                    opt.textContent = `${emp.name} (${emp.position || 'Staf'})`;
                    select.appendChild(opt);
                    const f = document.createElement('option');
                    f.value = emp.id;
                    f.textContent = emp.name;
                    document.getElementById('kasbon-filter-pegawai').appendChild(f);
                });
                window.arrangeAttendance(document.getElementById('attendance-sort').value);
                window.updateAttendanceStateLabel();
            } catch (e) {
                console.error('Load employees fail:', e);
            }
        }

        async function loadTodayAttendance() {
            try {
                // Local Jakarta date (UTC+7) — toISOString uses UTC which is yesterday before 07:00 WIB
                const now = new Date();
                const jakarta = new Date(now.getTime() + (7 * 60 * 60 * 1000));
                const today = jakarta.toISOString().split('T')[0];
                const res = await fetch(`/api/attendances?date=${today}`);
                const data = await res.json();
                attendanceSavedToday = Array.isArray(data) && data.length > 0;

                if (Array.isArray(data) && data.length > 0) {
                    data.forEach(a => {
                        if (a.employee_id) {
                            window.setStatus(a.employee_id, a.status);
                            const meal = document.getElementById(`meal-${a.employee_id}`);
                            if (meal) meal.checked = !!a.meal_taken;
                            const sun = document.getElementById(`sunpay-${a.employee_id}`);
                            if (sun && a.sunday_pay_mode) sun.value = a.sunday_pay_mode;
                        }
                    });
                } else {
                    // No saved attendance for today — leave buttons unstyled (not default Hadir)
                    // to make unsaved state clear. KPI will show "0 / N".
                    document.getElementById('total-present').innerText = `0 / ${totalStaf}`;
                    presentCount = 0;
                }
                window.updateAttendanceStateLabel();
            } catch (e) {
                console.error('Load attendance fail:', e);
                // On error, leave unsaved — do NOT default all to Hadir
                document.getElementById('total-present').innerText = `0 / ${totalStaf}`;
                presentCount = 0;
                attendanceSavedToday = false;
                window.updateAttendanceStateLabel();
            }
        }

        // K96c: riwayat semua status; badge "pending" tetap menghitung hanya yang menunggu persetujuan.
        async function loadKasbonPending() {
            try {
                const empId = document.getElementById('kasbon-filter-pegawai').value;
                const res = await fetch('/api/kasbons', { headers: { 'Accept': 'application/json' } });
                const all = await res.json();
                const data = Array.isArray(all) ? all : [];
                const tbody = document.getElementById('kasbon-table-body');
                tbody.innerHTML = '';

                kasbonPendingData = {};
                KasbonActions.register(data);
                let total = 0;
                // total pending selalu semua pegawai; filter pegawai hanya mempengaruhi baris tabel
                data.forEach(k => { if (k.status === 'pending') total += parseFloat(k.amount || 0); });
                {
                    const rows = empId ? data.filter(k => String(k.employee_id) === String(empId)) : data;
                    if (!rows.length) {
                        tbody.innerHTML = '<tr><td colspan="6" class="px-6 py-8 text-center text-slate-400 text-sm">Belum ada kasbon.</td></tr>';
                    }
                    rows.forEach(k => {
                        const pending = k.status === 'pending';
                        if (pending) kasbonPendingData[k.id] = k;
                        const empName = k.employee?.name || k.employee_name || '-';
                        const timeStr = k.created_at ? new Date(k.created_at).toLocaleString('id-ID', { day:'numeric', month:'short', hour:'2-digit', minute:'2-digit' }) : '-';
                        const tr = document.createElement('tr');
                        tr.className = 'hover:bg-slate-50/30 transition-colors';
                        tr.dataset.id = k.id;
                        // nominal hanya bisa diedit langsung selagi pending; catatan kapan saja (server tetap memeriksa)
                        const amountAttr = pending ? `data-field="amount" data-value="${k.amount}"` : '';
                        tr.innerHTML = `
                            <td class="px-6 py-4 text-slate-800 font-semibold">${empName}</td>
                            <td class="px-6 py-4 text-slate-400 font-normal">${timeStr}</td>
                            <td class="px-6 py-4 text-slate-800 font-bold" ${amountAttr}>${formatRp(k.amount)}</td>
                            <td class="px-6 py-4 text-slate-500 font-normal" data-field="reason" data-value="${(k.reason || '').replace(/"/g, '&quot;')}">${k.reason || '-'}</td>
                            <td class="px-6 py-4 text-center">${KasbonActions.statusBadge(k)}</td>
                            <td class="px-6 py-4">${KasbonActions.buttons(k)}</td>
                        `;
                        tbody.appendChild(tr);
                    });
                }
                totalKasbonPending = total;
                document.getElementById('total-kasbon-pending').innerText = formatRp(total);
            } catch (e) {
                console.error('Load kasbon fail:', e);
            }
        }

        KasbonActions.onChange = loadKasbonPending;
        document.getElementById('kasbon-filter-pegawai').addEventListener('change', loadKasbonPending);

        // ===== Click-to-edit: kasbon reason (anytime) / amount (server also re-checks
        // status=pending + super_admin role -- this view only ever lists pending kasbons,
        // but the guard still lives on the server, not just by hiding the UI). Wired via
        // the global data-editable mechanism (see inline-table-tools.js); this listener
        // just reformats the saved cell and keeps the pending-total badge in sync. =====

        document.getElementById('kasbon-table-body').closest('table').addEventListener('trt:saved', (e) => {
            const { td, field, value, record, recordId } = e.detail;
            if (record) kasbonPendingData[recordId] = record;

            if (field === 'amount') {
                td.dataset.value = String(value);
                td.textContent = formatRp(value);
                totalKasbonPending = Object.values(kasbonPendingData).reduce((sum, item) => sum + parseFloat(item.amount || 0), 0);
                document.getElementById('total-kasbon-pending').innerText = formatRp(totalKasbonPending);
            } else if (field === 'reason') {
                td.dataset.value = value || '';
                td.textContent = value || '-';
            }
        });

        document.addEventListener('DOMContentLoaded', async () => {
            await loadEmployees();
            await loadTodayAttendance();
            await loadKasbonPending();
        });

        window.saveAttendance = async function() {
            const rows = document.querySelectorAll('#attendance-list > div');
            const records = [];
            rows.forEach(row => {
                const eid = parseInt(row.dataset.id);
                // Only save if an employee was explicitly marked
                // Active = green-bg (Hadir), amber (Sakit), sky (Izin), rose (Alfa)
                const active = row.querySelector('.bg-\\[\\#12A26A\\], .bg-amber-500, .bg-sky-500, .bg-rose-500');
                if (!active) {
                    // Not marked — leave blank for "belum diisi"
                    return;
                }
                const status = active.getAttribute('data-status');
                const rec = { employee_id: eid, status };
                // pegawai harian yang hadir: uang makan + (Minggu) cara bayar gaji
                const meal = document.getElementById(`meal-${eid}`);
                if (meal) {
                    rec.meal_taken = status === 'Hadir' && meal.checked;
                    const sun = document.getElementById(`sunpay-${eid}`);
                    if (sun && status === 'Hadir') rec.sunday_pay_mode = sun.value;
                }
                records.push(rec);
            });

            // Use local Jakarta date (Asia/Jakarta, UTC+7) — toISOString uses UTC which
            // rolls back to yesterday before 07:00 WIB.
            const now = new Date();
            const jakarta = new Date(now.getTime() + (7 * 60 * 60 * 1000));
            const today = jakarta.toISOString().split('T')[0];

            try {
                const res = await fetch('/api/attendances/bulk', {
                    method: 'POST',
                    headers: csrfHeaders(),
                    body: JSON.stringify({ date: today, records: records })
                });
                const resp = await res.json();
                if (!res.ok) throw new Error(resp.message || resp.error || 'Gagal menyimpan absensi');
                showToast('Absensi berhasil disimpan untuk seluruh staf hari ini!');
                // Re-load today's attendance to reflect saved state
                await loadTodayAttendance();
            } catch (e) {
                showToast('Gagal menyimpan absensi: ' + e.message);
            }
        };

        window.submitKasbon = async function(e) {
            e.preventDefault();
            const employee_id = parseInt(document.getElementById('kasbon-pegawai').value);
            const amount = parseInt(document.getElementById('kasbon-nominal').value);
            const reason = document.getElementById('kasbon-alasan').value;

            if (!employee_id || isNaN(amount) || !reason) return;

            try {
                const res = await fetch('/api/kasbons', {
                    method: 'POST',
                    headers: csrfHeaders(),
                    body: JSON.stringify({ employee_id, amount, reason, status: 'pending' })
                });
                if (!res.ok) throw new Error('Gagal mengirim');

                document.getElementById('kasbon-form').reset();
                showToast(`Kasbon sebesar ${formatRp(amount)} diajukan!`);
                await loadKasbonPending();
            } catch (e) {
                showToast('Gagal mengajukan kasbon: ' + e.message);
            }
        };
    </script>
    @include('partials.footer-scripts')
</body>
</html>
