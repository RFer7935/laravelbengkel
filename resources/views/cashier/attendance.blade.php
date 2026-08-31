@include('partials.head', ['title' => 'Absensi & HR Kasir - Bengkel Pro', 'allowedRoles' => ['admin', 'kasir']])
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
                        <span id="total-present" class="text-lg font-extrabold text-[#12A26A] mt-0.5 block">4 / 6</span>
                    </div>
                    <div class="bg-white border border-slate-100 rounded-2xl px-5 py-3 text-center shadow-sm">
                        <span class="text-[10px] text-slate-400 font-bold block uppercase tracking-wider">Total Kasbon Pending</span>
                        <span id="total-kasbon-pending" class="text-lg font-extrabold text-slate-700 mt-0.5 block">Rp 120.000</span>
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
                            <span class="text-xs font-semibold bg-emerald-50 text-emerald-700 border border-emerald-100 px-3 py-1 rounded-full">
                                Target: 5 Pegawai, 1 Kasir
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
                                <select id="kasbon-pegawai" required class="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-slate-700 text-sm focus:outline-none focus:border-emerald-600 focus:bg-white transition-all">
                                    <option value="" disabled selected>Pilih Pegawai...</option>
                                </select>
                            </div>

                            <!-- Nominal -->
                            <div>
                                <label for="kasbon-nominal" class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Jumlah Pinjaman (Rp)</label>
                                <div class="relative flex items-center">
                                    <span class="absolute left-4 text-slate-400 text-sm font-bold">Rp</span>
                                    <input type="number" id="kasbon-nominal" placeholder="Contoh: 50000" min="1000" required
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
                        <p class="text-slate-400 text-xs mt-0.5">Daftar kasbon yang diajukan hari ini. Membutuhkan persetujuan Super Admin.</p>
                    </div>
                    <button type="button" onclick="TableRowTools.copyTableAsTSV(document.getElementById('kasbon-table-body').closest('table')).then(() => showToast('Tabel disalin (format TSV).'))"
                        class="px-3.5 py-2 rounded-xl text-xs font-bold border border-slate-200 text-slate-600 hover:bg-slate-50 transition-all cursor-pointer">
                        Salin Tabel
                    </button>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full border-collapse text-left text-sm text-slate-600">
                        <thead>
                            <tr class="bg-slate-50/50 border-b border-slate-100 text-[10px] font-bold text-slate-400 tracking-wider uppercase select-none">
                                <th class="px-6 py-3">Nama Pegawai</th>
                                <th class="px-6 py-3">Waktu Pengajuan</th>
                                <th class="px-6 py-3">Jumlah Kasbon</th>
                                <th class="px-6 py-3">Alasan</th>
                                <th class="px-6 py-3 text-center">Status</th>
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
    <script>
        let presentCount = 0, totalStaf = 0, totalKasbonPending = 0;
        let employees = [];
        let kasbonPendingData = {};

        function csrfHeaders() {
            return {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || ''
            };
        }

        function formatRp(val) {
            return new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', minimumFractionDigits: 0 }).format(val).replace(/,00$/, '').replace('IDR', 'Rp');
        }

        function setStatus(employeeId, status) {
            const row = document.querySelector(`[data-id="${employeeId}"]`);
            if (!row) return;
            const buttons = row.querySelectorAll('.status-btn');
            buttons.forEach(btn => {
                const bs = btn.getAttribute('data-status');
                btn.className = 'status-btn px-3 py-1.5 text-xs font-semibold rounded-lg text-slate-500 hover:text-slate-700 transition-all';
                if (bs === status) {
                    const colors = { Hadir: 'bg-[#12A26A] text-white shadow-sm', Sakit: 'bg-amber-500 text-white shadow-sm', Izin: 'bg-sky-500 text-white shadow-sm', Alfa: 'bg-rose-500 text-white shadow-sm' };
                    btn.className = `status-btn px-3 py-1.5 text-xs font-bold rounded-lg transition-all ${colors[status] || ''}`;
                }
            });
            window.recalculatePresentStats();
        }

        window.recalculatePresentStats = function() {
            let p = 0;
            document.querySelectorAll('#attendance-list > div').forEach(row => {
                const active = row.querySelector('.bg-\\[\\#12A26A\\]');
                if (active) p++;
            });
            presentCount = p;
            document.getElementById('total-present').innerText = `${presentCount} / ${totalStaf}`;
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
                <div class="flex items-center gap-1.5 bg-slate-50 p-1 rounded-xl w-fit">
                    ${['Hadir','Izin','Sakit','Alfa'].map(s => `
                        <button onclick="window.setStatus(${emp.id}, '${s}')" class="status-btn px-3 py-1.5 text-xs font-semibold rounded-lg text-slate-500 hover:text-slate-700 transition-all" data-status="${s}">${s}</button>
                    `).join('')}
                </div>
            `;
            return div;
        }

        async function loadEmployees() {
            try {
                const res = await fetch('/api/employees');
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
                });
            } catch (e) {
                console.error('Load employees fail:', e);
            }
        }

        async function loadTodayAttendance() {
            try {
                const today = new Date().toISOString().split('T')[0];
                const res = await fetch(`/api/attendances?date=${today}`);
                const data = await res.json();
                // data is array of attendance records
                if (Array.isArray(data) && data.length > 0) {
                    data.forEach(a => {
                        if (a.employee_id) {
                            window.setStatus(a.employee_id, a.status);
                        }
                    });
                } else {
                    // Set default: all Hadir
                    employees.forEach(e => window.setStatus(e.id, 'Hadir'));
                }
            } catch (e) {
                console.error('Load attendance fail:', e);
                // Default all Hadir on error
                employees.forEach(e => window.setStatus(e.id, 'Hadir'));
            }
        }

        async function loadKasbonPending() {
            try {
                const res = await fetch('/api/kasbons?status=pending');
                const data = await res.json();
                const tbody = document.getElementById('kasbon-table-body');
                tbody.innerHTML = '';

                kasbonPendingData = {};
                let total = 0;
                let count = 0;
                if (Array.isArray(data)) {
                    data.forEach(k => {
                        total += parseFloat(k.amount || 0);
                        count++;
                        kasbonPendingData[k.id] = k;
                        const empName = k.employee?.name || k.employee_name || '-';
                        const timeStr = k.created_at ? new Date(k.created_at).toLocaleString('id-ID', { day:'numeric', month:'short', hour:'2-digit', minute:'2-digit' }) : '-';
                        const tr = document.createElement('tr');
                        tr.className = 'hover:bg-slate-50/30 transition-colors';
                        tr.dataset.kasbonId = k.id;
                        tr.innerHTML = `
                            <td class="px-6 py-4 text-slate-800 font-semibold">${empName}</td>
                            <td class="px-6 py-4 text-slate-400 font-normal">${timeStr}</td>
                            <td class="px-6 py-4 text-slate-800 font-bold" data-field="amount">${formatRp(k.amount)}</td>
                            <td class="px-6 py-4 text-slate-500 font-normal" data-field="reason">${k.reason || '-'}</td>
                            <td class="px-6 py-4 text-center">
                                <span class="inline-flex items-center px-3 py-1 rounded-full bg-amber-50 text-amber-700 border border-amber-100/50 text-[10px] font-extrabold uppercase tracking-wide">Menunggu Persetujuan</span>
                            </td>
                        `;
                        wireKasbonCellEditors(tr, k);
                        tbody.appendChild(tr);
                    });
                }
                totalKasbonPending = total;
                document.getElementById('total-kasbon-pending').innerText = formatRp(total);
            } catch (e) {
                console.error('Load kasbon fail:', e);
            }
        }

        // ===== Click-to-edit: kasbon reason (anytime) / amount (server also re-checks
        // status=pending + super_admin role -- this view only ever lists pending kasbons,
        // but the guard still lives on the server, not just by hiding the UI). =====

        async function saveKasbonField(k, field, value) {
            const res = await fetch(`/api/kasbons/${k.id}`, {
                method: 'PUT',
                headers: csrfHeaders(),
                body: JSON.stringify({ [field]: value }),
            });
            if (!res.ok) {
                const err = await res.json();
                if (res.status === 422 && err.errors) {
                    const firstField = Object.keys(err.errors)[0];
                    throw { message: err.errors[firstField][0] };
                }
                throw { message: err.message || 'Gagal menyimpan perubahan.' };
            }
            return res.json();
        }

        function wireKasbonCellEditors(tr, k) {
            const onSaved = () => (value, saved) => { Object.assign(k, saved); };

            TableRowTools.makeCellEditable(tr.querySelector('[data-field="reason"]'), {
                getValue: () => k.reason || '',
                onSave: (value) => saveKasbonField(k, 'reason', value),
                onSaved: onSaved(),
                formatDisplay: (value) => value ? value.replace(/[<>&]/g, s => ({'<':'&lt;','>':'&gt;','&':'&amp;'}[s])) : '-',
            });

            TableRowTools.makeCellEditable(tr.querySelector('[data-field="amount"]'), {
                type: 'number',
                getValue: () => k.amount,
                onSave: (value) => saveKasbonField(k, 'amount', Number(value)),
                onSaved: (value, saved) => {
                    Object.assign(k, saved);
                    totalKasbonPending = Object.values(kasbonPendingData).reduce((sum, item) => sum + parseFloat(item.amount || 0), 0);
                    document.getElementById('total-kasbon-pending').innerText = formatRp(totalKasbonPending);
                },
                formatDisplay: (value) => formatRp(value),
            });
        }

        document.addEventListener('DOMContentLoaded', async () => {
            await loadEmployees();
            await loadTodayAttendance();
            await loadKasbonPending();
        });

        window.saveAttendance = async function() {
            const rows = document.querySelectorAll('#attendance-list > div');
            const data = [];
            rows.forEach(row => {
                const eid = parseInt(row.dataset.id);
                let status = 'Alfa';
                const active = row.querySelector('.bg-\\[\\#12A26A\\], .bg-amber-500, .bg-sky-500, .bg-rose-500');
                if (active) status = active.getAttribute('data-status');
                data.push({ employee_id: eid, status, date: new Date().toISOString().split('T')[0] });
            });

            try {
                const res = await fetch('/api/attendances/bulk', {
                    method: 'POST',
                    headers: csrfHeaders(),
                    body: JSON.stringify({ attendances: data })
                });
                if (!res.ok) throw new Error('Gagal menyimpan');
                showToast('Absensi berhasil disimpan untuk seluruh staf hari ini!');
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
