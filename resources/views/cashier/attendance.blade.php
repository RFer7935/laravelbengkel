@include('partials.head', ['title' => 'Absensi & HR Kasir - Bengkel Pro', 'allowedRoles' => ['admin', 'kasir']])
<body class="h-full bg-slate-50 flex overflow-hidden">

    <!-- LEFT SIDEBAR -->
    @include('partials.sidebar-cashier', ['active' => 'absensi'])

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
                                <p class="text-slate-400 text-xs mt-0.5">Atur status kehadiran masing-masing montir & kasir hari ini.</p>
                            </div>
                            <span class="text-xs font-semibold bg-emerald-50 text-emerald-700 border border-emerald-100 px-3 py-1 rounded-full">
                                Target: 5 Montir, 1 Kasir
                            </span>
                        </div>

                        <!-- Attendance Table -->
                        <div class="divide-y divide-slate-100" id="attendance-list">
                            <!-- Staf 1: Montir Andi -->
                            <div class="py-4 flex flex-col sm:flex-row sm:items-center justify-between gap-4" data-id="1">
                                <div class="flex items-center gap-3">
                                    <div class="w-10 h-10 rounded-full bg-emerald-50 border border-emerald-100 flex items-center justify-center font-bold text-[#12A26A] text-sm uppercase shrink-0">
                                        AN
                                    </div>
                                    <div>
                                        <h4 class="text-sm font-bold text-slate-800">Andi Pratama</h4>
                                        <span class="text-xs text-slate-400 block mt-0.5">Montir Utama (Tier 1)</span>
                                    </div>
                                </div>
                                
                                <!-- Status Selector Button Groups -->
                                <div class="flex items-center gap-1.5 bg-slate-50 p-1 rounded-xl w-fit">
                                    <button onclick="setStatus(1, 'Hadir')" class="status-btn px-3 py-1.5 text-xs font-bold rounded-lg transition-all bg-[#12A26A] text-white shadow-sm" data-status="Hadir">Hadir</button>
                                    <button onclick="setStatus(1, 'Izin')" class="status-btn px-3 py-1.5 text-xs font-semibold rounded-lg text-slate-500 hover:text-slate-700 transition-all" data-status="Izin">Izin</button>
                                    <button onclick="setStatus(1, 'Sakit')" class="status-btn px-3 py-1.5 text-xs font-semibold rounded-lg text-slate-500 hover:text-slate-700 transition-all" data-status="Sakit">Sakit</button>
                                    <button onclick="setStatus(1, 'Alfa')" class="status-btn px-3 py-1.5 text-xs font-semibold rounded-lg text-slate-500 hover:text-slate-700 transition-all" data-status="Alfa">Alfa</button>
                                </div>
                            </div>

                            <!-- Staf 2: Montir Budi -->
                            <div class="py-4 flex flex-col sm:flex-row sm:items-center justify-between gap-4" data-id="2">
                                <div class="flex items-center gap-3">
                                    <div class="w-10 h-10 rounded-full bg-emerald-50 border border-emerald-100 flex items-center justify-center font-bold text-[#12A26A] text-sm uppercase shrink-0">
                                        BS
                                    </div>
                                    <div>
                                        <h4 class="text-sm font-bold text-slate-800">Budi Setiawan</h4>
                                        <span class="text-xs text-slate-400 block mt-0.5">Montir Roda Dua (Tier 2)</span>
                                    </div>
                                </div>
                                <div class="flex items-center gap-1.5 bg-slate-50 p-1 rounded-xl w-fit">
                                    <button onclick="setStatus(2, 'Hadir')" class="status-btn px-3 py-1.5 text-xs font-bold rounded-lg transition-all bg-[#12A26A] text-white shadow-sm" data-status="Hadir">Hadir</button>
                                    <button onclick="setStatus(2, 'Izin')" class="status-btn px-3 py-1.5 text-xs font-semibold rounded-lg text-slate-500 hover:text-slate-700 transition-all" data-status="Izin">Izin</button>
                                    <button onclick="setStatus(2, 'Sakit')" class="status-btn px-3 py-1.5 text-xs font-semibold rounded-lg text-slate-500 hover:text-slate-700 transition-all" data-status="Sakit">Sakit</button>
                                    <button onclick="setStatus(2, 'Alfa')" class="status-btn px-3 py-1.5 text-xs font-semibold rounded-lg text-slate-500 hover:text-slate-700 transition-all" data-status="Alfa">Alfa</button>
                                </div>
                            </div>

                            <!-- Staf 3: Montir Ceci -->
                            <div class="py-4 flex flex-col sm:flex-row sm:items-center justify-between gap-4" data-id="3">
                                <div class="flex items-center gap-3">
                                    <div class="w-10 h-10 rounded-full bg-emerald-50 border border-emerald-100 flex items-center justify-center font-bold text-[#12A26A] text-sm uppercase shrink-0">
                                        CL
                                    </div>
                                    <div>
                                        <h4 class="text-sm font-bold text-slate-800">Ceci Lestari</h4>
                                        <span class="text-xs text-slate-400 block mt-0.5">Montir Kelistrikan (Tier 2)</span>
                                    </div>
                                </div>
                                <div class="flex items-center gap-1.5 bg-slate-50 p-1 rounded-xl w-fit">
                                    <button onclick="setStatus(3, 'Hadir')" class="status-btn px-3 py-1.5 text-xs font-bold rounded-lg transition-all bg-[#12A26A] text-white shadow-sm" data-status="Hadir">Hadir</button>
                                    <button onclick="setStatus(3, 'Izin')" class="status-btn px-3 py-1.5 text-xs font-semibold rounded-lg text-slate-500 hover:text-slate-700 transition-all" data-status="Izin">Izin</button>
                                    <button onclick="setStatus(3, 'Sakit')" class="status-btn px-3 py-1.5 text-xs font-semibold rounded-lg text-slate-500 hover:text-slate-700 transition-all" data-status="Sakit">Sakit</button>
                                    <button onclick="setStatus(3, 'Alfa')" class="status-btn px-3 py-1.5 text-xs font-semibold rounded-lg text-slate-500 hover:text-slate-700 transition-all" data-status="Alfa">Alfa</button>
                                </div>
                            </div>

                            <!-- Staf 4: Montir Doni -->
                            <div class="py-4 flex flex-col sm:flex-row sm:items-center justify-between gap-4" data-id="4">
                                <div class="flex items-center gap-3">
                                    <div class="w-10 h-10 rounded-full bg-emerald-50 border border-emerald-100 flex items-center justify-center font-bold text-[#12A26A] text-sm uppercase shrink-0">
                                        DN
                                    </div>
                                    <div>
                                        <h4 class="text-sm font-bold text-slate-800">Doni Nugroho</h4>
                                        <span class="text-xs text-slate-400 block mt-0.5">Asisten Montir (Tier 3)</span>
                                    </div>
                                </div>
                                <div class="flex items-center gap-1.5 bg-slate-50 p-1 rounded-xl w-fit">
                                    <button onclick="setStatus(4, 'Hadir')" class="status-btn px-3 py-1.5 text-xs font-semibold rounded-lg text-slate-500 hover:text-slate-700 transition-all" data-status="Hadir">Hadir</button>
                                    <button onclick="setStatus(4, 'Izin')" class="status-btn px-3 py-1.5 text-xs font-semibold rounded-lg text-slate-500 hover:text-slate-700 transition-all" data-status="Izin">Izin</button>
                                    <button onclick="setStatus(4, 'Sakit')" class="status-btn px-3 py-1.5 text-xs font-bold rounded-lg transition-all bg-amber-500 text-white shadow-sm" data-status="Sakit">Sakit</button>
                                    <button onclick="setStatus(4, 'Alfa')" class="status-btn px-3 py-1.5 text-xs font-semibold rounded-lg text-slate-500 hover:text-slate-700 transition-all" data-status="Alfa">Alfa</button>
                                </div>
                            </div>

                            <!-- Staf 5: Montir Eko -->
                            <div class="py-4 flex flex-col sm:flex-row sm:items-center justify-between gap-4" data-id="5">
                                <div class="flex items-center gap-3">
                                    <div class="w-10 h-10 rounded-full bg-emerald-50 border border-emerald-100 flex items-center justify-center font-bold text-[#12A26A] text-sm uppercase shrink-0">
                                        EK
                                    </div>
                                    <div>
                                        <h4 class="text-sm font-bold text-slate-800">Eko Prasetyo</h4>
                                        <span class="text-xs text-slate-400 block mt-0.5">Asisten Montir (Tier 3)</span>
                                    </div>
                                </div>
                                <div class="flex items-center gap-1.5 bg-slate-50 p-1 rounded-xl w-fit">
                                    <button onclick="setStatus(5, 'Hadir')" class="status-btn px-3 py-1.5 text-xs font-semibold rounded-lg text-slate-500 hover:text-slate-700 transition-all" data-status="Hadir">Hadir</button>
                                    <button onclick="setStatus(5, 'Izin')" class="status-btn px-3 py-1.5 text-xs font-bold rounded-lg transition-all bg-sky-500 text-white shadow-sm" data-status="Izin">Izin</button>
                                    <button onclick="setStatus(5, 'Sakit')" class="status-btn px-3 py-1.5 text-xs font-semibold rounded-lg text-slate-500 hover:text-slate-700 transition-all" data-status="Sakit">Sakit</button>
                                    <button onclick="setStatus(5, 'Alfa')" class="status-btn px-3 py-1.5 text-xs font-semibold rounded-lg text-slate-500 hover:text-slate-700 transition-all" data-status="Alfa">Alfa</button>
                                </div>
                            </div>

                            <!-- Staf 6: Staf Gudang Slamet -->
                            <div class="py-4 flex flex-col sm:flex-row sm:items-center justify-between gap-4" data-id="6">
                                <div class="flex items-center gap-3">
                                    <div class="w-10 h-10 rounded-full bg-emerald-50 border border-emerald-100 flex items-center justify-center font-bold text-[#12A26A] text-sm uppercase shrink-0">
                                        SR
                                    </div>
                                    <div>
                                        <h4 class="text-sm font-bold text-slate-800">Slamet Riadi</h4>
                                        <span class="text-xs text-slate-400 block mt-0.5">Staf Gudang Utama</span>
                                    </div>
                                </div>
                                <div class="flex items-center gap-1.5 bg-slate-50 p-1 rounded-xl w-fit">
                                    <button onclick="setStatus(6, 'Hadir')" class="status-btn px-3 py-1.5 text-xs font-bold rounded-lg transition-all bg-[#12A26A] text-white shadow-sm" data-status="Hadir">Hadir</button>
                                    <button onclick="setStatus(6, 'Izin')" class="status-btn px-3 py-1.5 text-xs font-semibold rounded-lg text-slate-500 hover:text-slate-700 transition-all" data-status="Izin">Izin</button>
                                    <button onclick="setStatus(6, 'Sakit')" class="status-btn px-3 py-1.5 text-xs font-semibold rounded-lg text-slate-500 hover:text-slate-700 transition-all" data-status="Sakit">Sakit</button>
                                    <button onclick="setStatus(6, 'Alfa')" class="status-btn px-3 py-1.5 text-xs font-semibold rounded-lg text-slate-500 hover:text-slate-700 transition-all" data-status="Alfa">Alfa</button>
                                </div>
                            </div>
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
                        <p class="text-slate-400 text-xs mb-5">Ajukan pinjaman one-time untuk montir/staf yang bertugas.</p>

                        <form id="kasbon-form" onsubmit="submitKasbon(event)" class="space-y-4">
                            <!-- Select Employee -->
                            <div>
                                <label for="kasbon-pegawai" class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Nama Pegawai</label>
                                <select id="kasbon-pegawai" required class="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-slate-700 text-sm focus:outline-none focus:border-emerald-600 focus:bg-white transition-all">
                                    <option value="" disabled selected>Pilih Pegawai...</option>
                                    <option value="Andi Pratama">Andi Pratama (Montir)</option>
                                    <option value="Budi Setiawan">Budi Setiawan (Montir)</option>
                                    <option value="Ceci Lestari">Ceci Lestari (Montir)</option>
                                    <option value="Doni Nugroho">Doni Nugroho (Montir)</option>
                                    <option value="Eko Prasetyo">Eko Prasetyo (Montir)</option>
                                    <option value="Slamet Riadi">Slamet Riadi (Gudang)</option>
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
                            <!-- Row 1 -->
                            <tr class="hover:bg-slate-50/30 transition-colors">
                                <td class="px-6 py-4 text-slate-800 font-semibold">Andi Pratama</td>
                                <td class="px-6 py-4 text-slate-400 font-normal">Hari ini, 09:30 WIB</td>
                                <td class="px-6 py-4 text-slate-800 font-bold">Rp 70.000</td>
                                <td class="px-6 py-4 text-slate-500 font-normal">Membeli makan siang & bensin urgent</td>
                                <td class="px-6 py-4 text-center">
                                    <span class="inline-flex items-center px-3 py-1 rounded-full bg-amber-50 text-amber-700 border border-amber-100/50 text-[10px] font-extrabold uppercase tracking-wide">
                                        Menunggu Persetujuan
                                    </span>
                                </td>
                            </tr>
                            <!-- Row 2 -->
                            <tr class="hover:bg-slate-50/30 transition-colors">
                                <td class="px-6 py-4 text-slate-800 font-semibold">Doni Nugroho</td>
                                <td class="px-6 py-4 text-slate-400 font-normal">Hari ini, 08:15 WIB</td>
                                <td class="px-6 py-4 text-slate-800 font-bold">Rp 50.000</td>
                                <td class="px-6 py-4 text-slate-500 font-normal">Isi kuota internet hp montir</td>
                                <td class="px-6 py-4 text-center">
                                    <span class="inline-flex items-center px-3 py-1 rounded-full bg-amber-50 text-amber-700 border border-amber-100/50 text-[10px] font-extrabold uppercase tracking-wide">
                                        Menunggu Persetujuan
                                    </span>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>

        </div>
    </main>

    <!-- JS Logic for Attendance status toggling and Kasbon Form Submission -->
    <script>
        // Track stats
        let presentCount = 4;
        let totalStaf = 6;
        let totalKasbonPending = 120000;

        function setStatus(employeeId, status) {
            const row = document.querySelector(`[data-id="${employeeId}"]`);
            const buttons = row.querySelectorAll('.status-btn');
            
            buttons.forEach(btn => {
                const btnStatus = btn.getAttribute('data-status');
                btn.className = "status-btn px-3 py-1.5 text-xs font-semibold rounded-lg text-slate-500 hover:text-slate-700 transition-all";
                
                if (btnStatus === status) {
                    if (status === 'Hadir') {
                        btn.className = "status-btn px-3 py-1.5 text-xs font-bold rounded-lg transition-all bg-[#12A26A] text-white shadow-sm";
                    } else if (status === 'Sakit') {
                        btn.className = "status-btn px-3 py-1.5 text-xs font-bold rounded-lg transition-all bg-amber-500 text-white shadow-sm";
                    } else if (status === 'Izin') {
                        btn.className = "status-btn px-3 py-1.5 text-xs font-bold rounded-lg transition-all bg-sky-500 text-white shadow-sm";
                    } else if (status === 'Alfa') {
                        btn.className = "status-btn px-3 py-1.5 text-xs font-bold rounded-lg transition-all bg-rose-500 text-white shadow-sm";
                    }
                }
            });

            // Recalculate present count
            recalculatePresentStats();
        }

        function recalculatePresentStats() {
            let present = 0;
            const rows = document.querySelectorAll('#attendance-list > div');
            rows.forEach(row => {
                const activeBtn = row.querySelector('.bg-\\[\\#12A26A\\]');
                if (activeBtn) {
                    present++;
                }
            });
            presentCount = present;
            document.getElementById('total-present').innerText = `${presentCount} / ${totalStaf}`;
        }

        function showToast(message) {
            const toast = document.getElementById('toast');
            document.getElementById('toast-message').innerText = message;
            toast.classList.remove('hidden');
            setTimeout(() => {
                toast.classList.add('hidden');
            }, 3000);
        }

        document.addEventListener("DOMContentLoaded", () => {
            const stored = localStorage.getItem("bengkel_attendance");
            if (stored) {
                const attendance = JSON.parse(stored);
                attendance.forEach(item => {
                    let id = null;
                    if (item.name === "Andi Pratama") id = 1;
                    else if (item.name === "Budi Setiawan") id = 2;
                    else if (item.name === "Ceci Lestari") id = 3;
                    else if (item.name === "Doni Nugroho") id = 4;
                    else if (item.name === "Eko Prasetyo") id = 5;
                    else if (item.name === "Slamet Riadi") id = 6;
                    
                    if (id) {
                        setStatus(id, item.status);
                    }
                });
            } else {
                // Initialize default attendance
                const defaultAttendance = [
                    { name: "Andi Pratama", status: "Hadir" },
                    { name: "Budi Setiawan", status: "Hadir" },
                    { name: "Ceci Lestari", status: "Hadir" },
                    { name: "Doni Nugroho", status: "Sakit" },
                    { name: "Eko Prasetyo", status: "Izin" },
                    { name: "Slamet Riadi", status: "Hadir" }
                ];
                localStorage.setItem("bengkel_attendance", JSON.stringify(defaultAttendance));
            }
            recalculatePresentStats();
        });

        function saveAttendance() {
            const attendance = [];
            const rows = document.querySelectorAll('#attendance-list > div');
            rows.forEach(row => {
                const name = row.querySelector('h4').innerText.trim();
                let status = 'Alfa';
                const activeBtn = row.querySelector('.bg-\\[\\#12A26A\\], .bg-amber-500, .bg-sky-500, .bg-rose-500');
                if (activeBtn) {
                    status = activeBtn.getAttribute('data-status');
                }
                attendance.push({ name, status });
            });
            localStorage.setItem('bengkel_attendance', JSON.stringify(attendance));
            showToast("Absensi berhasil disimpan untuk seluruh staf hari ini!");
        }

        function submitKasbon(e) {
            e.preventDefault();
            const pegawai = document.getElementById('kasbon-pegawai').value;
            const nominal = parseInt(document.getElementById('kasbon-nominal').value);
            const alasan = document.getElementById('kasbon-alasan').value;

            if (!pegawai || isNaN(nominal) || !alasan) return;

            // Formatter Rp
            const formattedNominal = new Intl.NumberFormat('id-ID', {
                style: 'currency',
                currency: 'IDR',
                minimumFractionDigits: 0
            }).format(nominal).replace(/,00$/, '').replace('IDR', 'Rp');

            // Add row to table
            const tbody = document.getElementById('kasbon-table-body');
            const newRow = document.createElement('tr');
            newRow.className = "hover:bg-slate-50/30 transition-colors animate-pulse";
            
            const timeStr = "Hari ini, " + new Date().toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' }) + " WIB";

            newRow.innerHTML = `
                <td class="px-6 py-4 text-slate-800 font-semibold">${pegawai}</td>
                <td class="px-6 py-4 text-slate-400 font-normal">${timeStr}</td>
                <td class="px-6 py-4 text-slate-800 font-bold">${formattedNominal}</td>
                <td class="px-6 py-4 text-slate-500 font-normal">${alasan}</td>
                <td class="px-6 py-4 text-center">
                    <span class="inline-flex items-center px-3 py-1 rounded-full bg-amber-50 text-amber-700 border border-amber-100/50 text-[10px] font-extrabold uppercase tracking-wide">
                        Menunggu Persetujuan
                    </span>
                </td>
            `;

            tbody.insertBefore(newRow, tbody.firstChild);

            // Update stats
            totalKasbonPending += nominal;
            const formattedTotal = new Intl.NumberFormat('id-ID', {
                style: 'currency',
                currency: 'IDR',
                minimumFractionDigits: 0
            }).format(totalKasbonPending).replace(/,00$/, '').replace('IDR', 'Rp');
            document.getElementById('total-kasbon-pending').innerText = formattedTotal;

            // Clear form
            document.getElementById('kasbon-form').reset();

            // Toast
            showToast(`Kasbon sebesar ${formattedNominal} untuk ${pegawai} diajukan!`);
        }
    </script>
    @include('partials.footer-scripts')
</body>
</html>
