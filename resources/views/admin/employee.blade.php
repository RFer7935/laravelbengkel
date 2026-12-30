@include('partials.head', ['title' => 'Pegawai & Payroll - Bengkel Pro'])

<body class="h-full bg-slate-50 flex overflow-hidden">

    <!-- LEFT SIDEBAR -->
    @include('partials.sidebar-universal', ['active' => 'pegawai'])

    <!-- MAIN CONTENT AREA -->
    <main class="flex-1 flex flex-col min-w-0 overflow-y-auto">
        <!-- Top Bar Header -->
        @include('partials.header-admin')

        <!-- Content Body -->
        <div class="p-8 space-y-8">
            <!-- Toast notification -->
            <div id="toast" class="hidden fixed bottom-5 right-5 z-50 flex items-center gap-3 bg-slate-900 text-white px-5 py-3.5 rounded-2xl shadow-xl transition-all duration-300">
                <span class="w-2.5 h-2.5 rounded-full bg-emerald-400"></span>
                <span id="toast-message" class="text-sm font-semibold">Tindakan berhasil!</span>
            </div>

            <!-- Page Title -->
            <div class="flex justify-between items-center">
                <div>
                    <h2 class="text-2xl font-extrabold text-slate-800 tracking-tight">Manajemen Pegawai & Payroll</h2>
                    <p class="text-slate-500 text-sm mt-1">Rekap absensi, tracking gaji, kasbon, dan cuti.</p>
                </div>
            </div>

            <!-- Period Filter -->
            <div class="flex flex-wrap items-center gap-3">
                <span class="text-xs font-bold text-slate-400 uppercase tracking-wider">Periode:</span>
                <div class="flex gap-1 bg-slate-100 rounded-xl p-1">
                    <button onclick="loadSummary('weekly')" id="per-weekly" class="px-4 py-2 rounded-lg text-xs font-bold transition-all bg-white text-slate-800 shadow-sm">Mingguan</button>
                    <button onclick="loadSummary('monthly')" id="per-monthly" class="px-4 py-2 rounded-lg text-xs font-bold transition-all text-slate-500 hover:text-slate-700 bg-white text-slate-800 shadow-sm" style="background-color: #12A26A; color: white;">Bulanan</button>
                    <button onclick="loadSummary('yearly')" id="per-yearly" class="px-4 py-2 rounded-lg text-xs font-bold transition-all text-slate-500 hover:text-slate-700">Tahunan</button>
                </div>
                <span id="period-label" class="text-xs text-slate-400 font-medium ml-2"></span>
            </div>

            <!-- Main Layout Grid -->
            <div class="grid grid-cols-1 xl:grid-cols-3 gap-8 items-start">
                
                <!-- Left Section: Employee Table (Col Span 2) -->
                <div class="xl:col-span-2 space-y-6 min-w-0">
                    <div class="bg-white border border-slate-100 rounded-3xl p-6 shadow-sm">
                        <div class="flex flex-wrap gap-3 justify-between items-center mb-6">
                            <h3 class="text-lg font-bold text-slate-800">Daftar Staf Bengkel</h3>
                            <div class="flex flex-wrap items-center gap-2">
                            <select id="emp-status-filter" onchange="loadSummary(currentPeriod)" aria-label="Filter status pegawai" class="px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold text-slate-600">
                                <option value="aktif" selected>Aktif</option>
                                <option value="nonaktif">Nonaktif</option>
                                <option value="semua">Semua</option>
                            </select>
                            <button onclick="toggleEmployeeForm()" class="bg-[#12A26A] hover:bg-[#0e7d51] text-white font-bold py-2 px-4 rounded-xl text-xs flex items-center gap-1.5 transition-all cursor-pointer">
                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" class="w-4 h-4">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
                                </svg>
                                <span>Tambah Pegawai</span>
                            </button>
                            </div>
                        </div>

                        <!-- Add Employee Form (Collapsible) -->
                        <div id="add-employee-card" class="hidden mb-6 p-4 bg-slate-50 border border-slate-100 rounded-2xl">
                            <h4 class="text-xs font-bold text-slate-700 uppercase tracking-wide mb-3">Tambah Pegawai Baru</h4>
                            <form onsubmit="addEmployee(event)" class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                <div>
                                    <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-1">Nama Lengkap</label>
                                    <input type="text" id="emp-name" placeholder="Contoh: Eko Prasetyo" required class="w-full px-3 py-2 bg-white border border-slate-200 rounded-xl text-sm focus:outline-none focus:border-emerald-600">
                                </div>
                                <div>
                                    <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-1">Jabatan</label>
                                    <select id="emp-role" required class="w-full px-3 py-2 bg-white border border-slate-200 rounded-xl text-sm focus:outline-none focus:border-emerald-600">
                                        <option value="Mekanik Utama">Mekanik Utama (Tier 1)</option>
                                        <option value="Mekanik Biasa">Mekanik (Tier 2)</option>
                                        <option value="Asisten Mekanik">Asisten Mekanik (Tier 3)</option>
                                        <option value="Kasir">Kasir / Frontdesk</option>
                                        <option value="Staf Gudang">Staf Gudang</option>
                                    </select>
                                </div>
                                <div>
                                    <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-1">Skema Gaji</label>
                                    <select id="emp-scheme" onchange="toggleSchemeFields()" class="w-full px-3 py-2 bg-white border border-slate-200 rounded-xl text-sm focus:outline-none focus:border-emerald-600">
                                        <option value="bulanan">Bulanan (gaji pokok)</option>
                                        <option value="harian">Harian (tarif per hari)</option>
                                    </select>
                                </div>
                                <div id="emp-monthly-field">
                                    <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-1">Gaji Pokok (Rp)</label>
                                    <input type="text" inputmode="numeric" data-rupiah id="emp-salary" placeholder="Contoh: 3000000" required class="w-full px-3 py-2 bg-white border border-slate-200 rounded-xl text-sm focus:outline-none focus:border-emerald-600">
                                </div>
                                <div id="emp-harian-fields" class="hidden sm:col-span-2 grid grid-cols-1 sm:grid-cols-3 gap-4">
                                    <div>
                                        <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-1">Tarif Senin-Sabtu (Rp/hari)</label>
                                        <input type="text" inputmode="numeric" data-rupiah id="emp-daily" placeholder="Contoh: 100000" class="w-full px-3 py-2 bg-white border border-slate-200 rounded-xl text-sm focus:outline-none focus:border-emerald-600">
                                    </div>
                                    <div>
                                        <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-1">Tarif Minggu (Rp/hari)</label>
                                        <input type="text" inputmode="numeric" data-rupiah id="emp-sunday" placeholder="Contoh: 130000" class="w-full px-3 py-2 bg-white border border-slate-200 rounded-xl text-sm focus:outline-none focus:border-emerald-600">
                                    </div>
                                    <div>
                                        <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-1">Uang Makan (Rp/hari)</label>
                                        <input type="text" inputmode="numeric" data-rupiah id="emp-meal" placeholder="Contoh: 15000" class="w-full px-3 py-2 bg-white border border-slate-200 rounded-xl text-sm focus:outline-none focus:border-emerald-600">
                                    </div>
                                </div>
                                <div>
                                    <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-1">Komisi Jasa (%)</label>
                                    <input type="number" id="emp-commission" placeholder="Contoh: 10" min="0" max="50" required class="w-full px-3 py-2 bg-white border border-slate-200 rounded-xl text-sm focus:outline-none focus:border-emerald-600">
                                </div>
                                <div class="sm:col-span-2">
                                    <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-1">Akun Login</label>
                                    <select id="emp-user" class="w-full px-3 py-2 bg-white border border-slate-200 rounded-xl text-sm focus:outline-none focus:border-emerald-600">
                                        <option value="">— Tidak ada —</option>
                                    </select>
                                    <p class="text-[10px] text-slate-400 mt-1">Hubungkan agar pegawai bisa melihat absensi &amp; kasbon dari akunnya sendiri.</p>
                                </div>
                                <div class="sm:col-span-2 flex justify-end gap-2 mt-2">
                                    <button type="button" onclick="toggleEmployeeForm()" class="px-4 py-1.5 max-sm:py-2.5 border border-slate-200 rounded-lg text-xs font-semibold text-slate-500">Batal</button>
                                    <button type="submit" class="bg-[#12A26A] text-white px-4 py-1.5 max-sm:py-2.5 rounded-lg text-xs font-bold shadow">Simpan</button>
                                </div>
                            </form>
                        </div>

                        <!-- Employees Table -->
                        <div class="flex justify-end mb-2">
                            <button type="button" id="btn-copy-selected-employees" onclick="copySelectedEmployeeRows()" disabled
                                class="whitespace-nowrap shrink-0 px-3.5 py-2 rounded-xl text-xs font-bold border border-slate-200 text-slate-400 cursor-not-allowed transition-all">
                                Salin Baris Terpilih
                            </button>
                        </div>
                        <style>th[data-sort]{cursor:pointer}th[data-sort]:hover{color:#047857}th[data-sort].sort-asc::after{content:" \25B2"}th[data-sort].sort-desc::after{content:" \25BC"}</style>
                        <div class="overflow-x-auto">
                            <table data-paginate class="w-full border-collapse text-left text-sm text-slate-600" data-editable data-resource="/api/employees">
                                <thead>
                                    <tr class="bg-slate-50/50 border-b border-slate-100 text-[10px] font-bold text-slate-400 tracking-wider uppercase select-none">
                                        <th class="px-2 py-1.5 w-8" data-readonly><input type="checkbox" id="employee-select-all" onchange="toggleSelectAllEmployeeRows(this)"></th>
                                        <th class="px-2 py-1.5 min-w-0 truncate" data-sort="name" data-field="name" data-type="text">Nama Staf</th>
                                        <th class="px-2 py-1.5 min-w-0 truncate" data-sort="position" data-field="position" data-type="select" data-options="employeePositionOptions">Jabatan</th>
                                        <th class="px-2 py-1.5 min-w-0 truncate" data-sort="username" data-field="user_id" data-type="select" data-options="employeeUserOptions">Akun Login</th>
                                        <th class="px-2 py-1.5 text-right" data-sort="base_salary" data-field="base_salary" data-type="number" data-money>Gaji Pokok</th>
                                        <th class="px-2 py-1.5 text-center" data-sort="commission_percent" data-field="commission_percent" data-type="number">Komisi</th>
                                        <th class="px-2 py-1.5 text-center" data-readonly>Absensi</th>
                                        <th class="px-2 py-1.5 text-center" data-sort="total_kasbon" data-readonly>Kasbon</th>
                                        <th class="px-2 py-1.5 text-right" data-sort="last_pay" data-readonly>Gaji Lalu</th>
                                        <th class="px-2 py-1.5 text-center min-w-[80px]" data-readonly>Aksi</th>
                                    </tr>
                                </thead>
                                <tbody id="employee-table-body" class="divide-y divide-slate-50 font-medium">
                                    <!-- Populated from API -->
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <!-- Right Section: Payroll Calculator -->
                <div class="space-y-6 min-w-0">
                    <div class="bg-white border border-slate-100 rounded-3xl p-6 shadow-sm">
                        <h3 class="text-lg font-bold text-slate-800 mb-2">Kalkulator Gaji Bulanan</h3>
                        <p class="text-slate-400 text-xs mb-6">Hitung gaji bersih bulanan dengan komisi servis dan potongan kasbon otomatis.</p>
                        
                        <div class="space-y-4">
                            <!-- Select Staf -->
                            <div>
                                <label for="payroll-emp-select" class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Pilih Pegawai</label>
                                <select id="payroll-emp-select" data-searchable onchange="loadPayrollStats()" required class="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-slate-700 text-sm focus:outline-none focus:border-emerald-600 focus:bg-white transition-all">
                                    <option value="" disabled selected>Pilih Pegawai...</option>
                                </select>
                            </div>

                            <!-- Periode gaji (A1: boleh bulan lalu, mis. gaji September dibayar awal Oktober) -->
                            <div id="payroll-month-wrap">
                                <label for="payroll-month" class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Periode Gaji</label>
                                <input type="month" id="payroll-month" onchange="loadPayrollStats()" class="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-slate-700 text-sm focus:outline-none focus:border-emerald-600 focus:bg-white transition-all">
                            </div>

                            <!-- Periode gaji harian: hitung hari masuk belum dibayar sejak gajian terakhir -->
                            <div id="payroll-harian-wrap" class="hidden space-y-2.5">
                                <div id="payroll-harian-info" class="p-3 bg-emerald-50/70 border border-emerald-100 rounded-xl text-[11px] text-slate-700 space-y-1">
                                    <div>Gajian terakhir: <span class="font-bold">-</span></div>
                                    <div>Rentang masuk terhitung: <span class="font-bold">-</span></div>
                                </div>
                                <div>
                                    <label for="payroll-cutoff-date" class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-1.5">Hitung Absensi Sampai Tanggal</label>
                                    <input type="date" id="payroll-cutoff-date" onchange="loadPayrollStats()" class="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-slate-700 text-sm focus:outline-none focus:border-emerald-600 focus:bg-white transition-all">
                                </div>
                            </div>

                            <!-- Breakdown Card -->
                            <div class="p-4 bg-slate-50/60 border border-slate-100 rounded-2xl space-y-3 text-xs">
                                <div class="flex justify-between">
                                    <span class="text-slate-400 font-semibold">Gaji Pokok:</span>
                                    <span id="calc-base" class="text-slate-800 font-bold">Rp 0</span>
                                </div>
                                <div id="calc-daily-detail" class="hidden space-y-1 pl-3 text-[11px] text-slate-500"></div>
                                <div class="flex justify-between">
                                    <span class="text-slate-400 font-semibold">Komisi Servis:</span>
                                    <span id="calc-commission" class="text-emerald-600 font-bold">Rp 0</span>
                                </div>
                                <div class="flex justify-between items-center gap-2">
                                    <label for="payroll-bonus" class="text-slate-400 font-semibold">Bonus (Rp):</label>
                                    <input type="text" data-rupiah id="payroll-bonus" value="0" inputmode="numeric" placeholder="0" oninput="onBonusInput()" class="w-36 px-2 py-1 bg-white border border-slate-200 rounded-lg text-xs text-right text-slate-700 focus:outline-none focus:border-emerald-600">
                                </div>
                                 <div class="flex justify-between">
                                     <span class="text-slate-400 font-semibold">Potongan Kasbon:</span>
                                     <span id="calc-kasbon" class="text-rose-500 font-bold">-Rp 0</span>
                                 </div>
                                  <div class="flex justify-between">
                                      <span class="text-slate-400 font-semibold">Potongan Cicilan Utang:</span>
                                      <span id="calc-debt" class="text-rose-500 font-bold">-Rp 0</span>
                                  </div>
                                  <div id="calc-meal-row" class="hidden flex justify-between">
                                      <span class="text-slate-400 font-semibold">Potongan Uang Makan:</span>
                                      <span id="calc-meal" class="text-rose-500 font-bold">-Rp 0</span>
                                  </div>
                                  <div id="pph21-switch-row" class="flex justify-between items-center pt-2">
                                      <label class="flex items-center gap-2 text-slate-400 font-semibold">
                                          <input type="checkbox" id="pph21-switch" onchange="togglePph21Input()" class="w-4 h-4 rounded border-slate-300 text-[#12A26A] focus:ring-[#12A26A]">
                                          <span>Potong PPh 21</span>
                                      </label>
                                      <div id="pph21-amount-field" class="hidden">
                                          <input type="text" inputmode="numeric" data-rupiah id="pph21-amount" placeholder="Nominal PPh 21 (dari hitungan akuntan)" class="w-40 px-2 py-1 bg-white border border-slate-200 rounded-lg text-xs text-slate-700 focus:outline-none focus:border-emerald-600" onchange="updatePph21Preview()">
                                      </div>
                                  </div>
                                  <div id="pph21-deduction-row" class="flex justify-between hidden">
                                      <span class="text-slate-400 font-semibold">Potongan PPh 21:</span>
                                      <span id="calc-pph21" class="text-rose-500 font-bold">-Rp 0</span>
                                  </div>
                                 <div class="border-t border-slate-200 pt-3 flex justify-between text-sm font-extrabold">
                                     <span class="text-slate-700">Gaji Bersih:</span>
                                     <span id="calc-net" class="text-[#12A26A]">Rp 0</span>
                                 </div>
                             </div>

                            <!-- Pay + Print buttons (separate: C22) -->
                            <div class="grid grid-cols-2 gap-3">
                                <button id="pay-btn" onclick="paySalary()" disabled class="col-span-2 bg-[#006341] opacity-50 cursor-not-allowed text-white font-bold py-3 px-4 rounded-xl flex items-center justify-center gap-1.5 transition-all shadow-md shadow-emerald-700/10 text-sm">
                                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" class="w-5 h-5">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M6.72 13.829c-.24.03-.48.062-.72.096m.72-.096a42.415 42.415 0 0 1 10.56 0m-10.56 0L6.34 18m10.94-4.171c.24.03.48.062.72.096m-.72-.096a42.415 42.415 0 0 0-10.56 0m10.56 0L17.66 18m0 0a2.25 2.25 0 0 1-2.25 2.25H8.59A2.25 2.25 0 0 1 6.34 18M12 9.75v3.75m0 0v3.75m0-3.75h3.75m-3.75 0H8.25" />
                                    </svg>
                                    <span id="pay-btn-text">Bayar Gaji</span>
                                </button>
                                <button id="print-btn" onclick="printSlip()" disabled class="col-span-2 bg-emerald-600 hover:bg-emerald-700 text-white font-bold py-2.5 px-4 rounded-xl flex items-center justify-center gap-1.5 transition-all shadow-md text-sm cursor-not-allowed">
                                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-4 h-4">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M6.72 13.829c-.24.03-.48.062-.72.096m.72-.096a42.415 42.415 0 0 1 10.56 0m-10.56 0L6.34 18m10.94-4.171c.24.03.48.062.72.096m-.72-.096a42.415 42.415 0 0 0-10.56 0m10.56 0L17.66 18m0 0a2.25 2.25 0 0 1-2.25 2.25H8.59A2.25 2.25 0 0 1 6.34 18M12 9.75v3.75m0 0v3.75m0-3.75h3.75m-3.75 0H8.25" />
                                    </svg>
                                    <span id="print-btn-text">Cetak Slip</span>
                                </button>
                            </div>
                        </div>
                     </div>

                     <!-- Kasbon Menunggu Persetujuan -->
                     <div class="shrink-0 bg-white border border-slate-100 rounded-3xl p-6 shadow-sm">
                         <div class="flex flex-wrap gap-3 justify-between items-center mb-3">
                             <div>
                                 <h3 class="text-lg font-bold text-slate-800">Kasbon Pegawai</h3>
                                 <p class="text-slate-400 text-xs mt-0.5">Persetujuan dan riwayat kasbon. Kasbon lunas tidak dipotong dari gaji.</p>
                             </div>
                             <select id="kasbon-filter-emp" data-searchable onchange="loadPendingKasbons()" class="px-3 py-1.5 bg-slate-50 border border-slate-200 rounded-xl text-xs min-w-[150px]">
                                 <option value="">Semua Pegawai</option>
                             </select>
                         </div>

                         <div id="kasbon-pending-list" class="space-y-2 text-xs max-h-96 overflow-y-auto">
                             <div class="text-center text-slate-400 text-sm py-6">Memuat...</div>
                         </div>
                     </div>

                     <!-- Utang Pegawai (Cicilan) -->
                     <div class="shrink-0 bg-white border border-slate-100 rounded-3xl p-6 shadow-sm">
                         <div class="flex flex-wrap gap-3 justify-between items-center mb-3">
                             <div>
                                 <h3 class="text-lg font-bold text-slate-800">Utang Pegawai (Cicilan)</h3>
                                 <p class="text-slate-400 text-xs mt-0.5">Utang jangka panjang yang terbayar per cicilan.</p>
                             </div>
                             <button onclick="openCreateDebtModal()" class="bg-[#12A26A] hover:bg-[#0e7d51] text-white font-bold py-1.5 max-lg:min-h-8 px-3 rounded-xl text-xs flex items-center gap-1 transition-all cursor-pointer">
                                 <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" class="w-3.5 h-3.5">
                                     <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
                                 </svg>
                                 <span>Tambah Utang</span>
                             </button>
                         </div>

<div id="debt-list" class="space-y-2 text-xs">
                              <div class="text-center text-slate-400 text-sm py-6">Memuat...</div>
                          </div>
                      </div>

                      <!-- Kalender Absensi Pegawai -->
                      <div class="shrink-0 bg-white border border-slate-100 rounded-3xl p-6 shadow-sm">
<div class="flex items-center justify-between mb-4 flex-wrap">
                                <h3 class="text-lg font-bold text-slate-800">Kalender Absensi</h3>
                                <div class="flex flex-wrap items-center gap-2">
                                    <select id="attendance-emp-select" data-searchable class="px-3 py-1.5 bg-slate-50 border border-slate-200 rounded-xl text-sm focus:outline-none focus:border-emerald-600 min-w-[100px] md:min-w-auto"></select>
                                    <button id="calendar-prev" class="p-2 rounded-lg hover:bg-slate-100 transition-colors">
                                        <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 text-slate-600" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/></svg>
                                    </button>
                                    <span id="calendar-month-year" class="text-sm font-semibold text-slate-700"></span>
                                    <button id="calendar-next" class="p-2 rounded-lg hover:bg-slate-100 transition-colors">
                                        <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4 text-slate-600" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
                                    </button>
                                </div>
                            </div>
                            <div class="grid grid-cols-7 text-[10px] font-semibold text-slate-400 uppercase tracking-wider">
                                <div class="text-center py-2">Min</div>
                                <div class="text-center py-2">Sen</div>
                                <div class="text-center py-2">Sel</div>
                                <div class="text-center py-2">Rab</div>
                                <div class="text-center py-2">Kam</div>
                                <div class="text-center py-2">Jum</div>
                                <div class="text-center py-2">Sab</div>
                            </div>
                            <div id="attendance-calendar-days" class="grid grid-cols-7 text-xs text-slate-600 overflow-hidden"></div>
                            <!-- Legend -->
                            <div class="mt-3 flex flex-wrap gap-4 justify-center text-xs">
                                <div class="flex items-center gap-1.5">
                                    <span class="w-3 h-3 rounded-full bg-emerald-100 border border-emerald-300"></span>
                                    <span>Hadir</span>
                                </div>
                                <div class="flex items-center gap-1.5">
                                    <span class="w-3 h-3 rounded-full bg-amber-100 border border-amber-300"></span>
                                    <span>Izin</span>
                                </div>
                                <div class="flex items-center gap-1.5">
                                    <span class="w-3 h-3 rounded-full bg-orange-100 border border-orange-300"></span>
                                    <span>Sakit</span>
                                </div>
                                <div class="flex items-center gap-1.5">
                                    <span class="w-3 h-3 rounded-full bg-rose-100 border border-rose-300"></span>
                                    <span>Alfa</span>
                                </div>
                                <div class="flex items-center gap-1.5">
                                    <span class="w-2.5 h-2.5 rounded-full bg-rose-500"></span>
                                    <span>Kasbon</span>
                                </div>
                                <div class="flex items-center gap-1.5">
                                    <span class="w-3 h-3 rounded bg-white ring-2 ring-sky-500"></span>
                                    <span>Tanggal gajian</span>
                                </div>
                            </div>
                            <div class="mt-3 flex flex-wrap items-center justify-center gap-2 text-xs text-slate-500">
                                <label for="payday-input">Tanggal gajian tiap bulan:</label>
                                <input type="number" id="payday-input" min="1" max="31" placeholder="Akhir bulan" class="w-24 px-2 py-1 bg-slate-50 border border-slate-200 rounded-lg text-xs text-center">
                                <button type="button" onclick="savePayday()" class="px-3 py-1 max-sm:py-2 bg-slate-100 text-slate-700 rounded-lg font-semibold hover:bg-slate-200 cursor-pointer">Simpan</button>
                            </div>
                      </div>
                  </div>
                     </div>
                 </div>

            </div>
        </div>
    </main>

    <!-- ===== TIMELINE MODAL ===== -->
    <div id="timeline-modal" class="hidden fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-sm flex items-center justify-center p-4">
        <div class="bg-white w-full max-w-2xl max-h-[calc(100dvh-2rem)] rounded-[2rem] shadow-2xl overflow-hidden border border-slate-100 flex flex-col">
            <div class="px-8 pt-8 pb-4 flex justify-between items-center border-b border-slate-100">
                <div>
                    <h3 class="text-lg font-bold text-slate-800" id="timeline-emp-name">Detail Pegawai</h3>
                    <p class="text-slate-400 text-xs mt-0.5" id="timeline-emp-role">Jabatan</p>
                </div>
                <button onclick="closeTimeline()" class="p-1.5 rounded-lg text-slate-400 hover:text-slate-600 hover:bg-slate-50 transition-all cursor-pointer">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" class="w-5 h-5">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>
            <div class="p-8 overflow-y-auto min-h-0 space-y-4" id="timeline-content">
                <div class="text-center text-slate-400 text-sm py-8">Memuat...</div>
            </div>
        </div>
    </div>

    <!-- ===== SLIP GAJI MODAL ===== -->
    <div id="slip-modal" class="hidden fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-sm flex items-center justify-center p-4">
        <div class="bg-white w-full max-w-lg rounded-[2rem] shadow-2xl overflow-hidden max-h-[calc(100dvh-2rem)] border border-slate-100 flex flex-col scale-95 transition-all duration-300">
            <div class="px-8 pt-8 pb-4 flex justify-between items-center border-b border-slate-100">
                <div>
                    <h3 class="text-lg font-bold text-slate-800">Slip Gaji Digital</h3>
                    <p class="text-slate-400 text-xs mt-0.5">Dokumen resmi pembayaran kompensasi bulanan.</p>
                </div>
                <button onclick="closeSlipModal()" class="p-1.5 rounded-lg text-slate-400 hover:text-slate-600 hover:bg-slate-50 transition-all cursor-pointer">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" class="w-5 h-5">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>
            <div class="p-8 space-y-6 font-sans text-slate-700 flex-1 min-h-0 overflow-y-auto">
                <div class="border border-slate-200/80 rounded-2xl p-6 bg-slate-50/50 space-y-6">
                    <div class="flex justify-between items-start border-b border-dashed border-slate-300 pb-4">
                        <div>
                            <h2 class="text-base font-extrabold text-slate-800 tracking-tight">BENGKEL PRO ERP</h2>
                            <span class="text-[9px] font-bold text-[#12A26A] bg-emerald-50 px-2 py-0.5 rounded border border-emerald-100/50 uppercase block w-fit mt-1">Lunas / Terbayar</span>
                        </div>
                        <div class="text-right text-xs text-slate-500">
                            <div class="font-bold" id="modal-slip-number">No. Slip: SLP/--/--/---</div>
                            <div id="modal-slip-period">Periode: -</div>
                            <div id="modal-slip-date">Tanggal: -</div>
                        </div>
                    </div>
                    <div class="grid grid-cols-2 gap-4 text-xs">
                        <div>
                            <span class="text-slate-400 block font-semibold">NAMA PEGAWAI</span>
                            <span id="modal-emp-name" class="text-slate-800 font-bold block mt-0.5">-</span>
                        </div>
                        <div>
                            <span class="text-slate-400 block font-semibold">JABATAN</span>
                            <span id="modal-emp-role" class="text-slate-800 font-bold block mt-0.5">-</span>
                        </div>
                    </div>
                    <div class="space-y-2 border-t border-slate-200 pt-4 text-xs">
                        <div class="flex justify-between font-bold text-slate-800 mb-1">
                            <span>Keterangan Pendapatan</span>
                            <span>Jumlah (Rp)</span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-slate-500">Gaji Pokok (Base Salary)</span>
                            <span id="modal-base-salary" class="text-slate-700 font-bold">Rp 0</span>
                        </div>
                        <div id="modal-daily-detail" class="hidden space-y-1 pl-3 text-[11px] text-slate-500"></div>
                        <div class="flex justify-between">
                            <span class="text-slate-500">Komisi Servis & Jasa</span>
                            <span id="modal-commission" class="text-emerald-600 font-bold">Rp 0</span>
                        </div>
                        <div id="modal-bonus-row" class="hidden flex justify-between">
                            <span class="text-slate-500">Bonus</span>
                            <span id="modal-bonus" class="text-emerald-600 font-bold">Rp 0</span>
                        </div>
                    </div>
                    <div class="space-y-2 border-t border-slate-200 pt-4 text-xs">
                        <div class="flex justify-between font-bold text-slate-800 mb-1">
                            <span>Keterangan Potongan</span>
                            <span>Jumlah (Rp)</span>
                        </div>
                         <div class="flex justify-between">
                             <span class="text-slate-500">Potongan Pelunasan Kasbon</span>
                             <span id="modal-kasbon" class="text-rose-500 font-bold">-Rp 0</span>
                         </div>
                          <div class="flex justify-between">
                              <span class="text-slate-500">Potongan Cicilan Utang</span>
                              <span id="modal-debt" class="text-rose-500 font-bold">-Rp 0</span>
                          </div>
                          <div id="modal-meal-row" class="hidden flex justify-between">
                              <span class="text-slate-500">Potongan Uang Makan Diambil</span>
                              <span id="modal-meal" class="text-rose-500 font-bold">-Rp 0</span>
                          </div>
                          <div id="modal-pph21-row" class="hidden flex justify-between">
                              <span class="text-slate-500">Potongan PPh 21</span>
                              <span id="modal-pph21" class="text-rose-500 font-bold">-Rp 0</span>
                          </div>
                     </div>
                    <div class="border-t border-slate-300 pt-4 flex justify-between items-baseline">
                        <span class="text-xs font-bold text-slate-700">GAJI BERSIH (NET SALARY)</span>
                        <span id="modal-net-salary" class="text-lg font-extrabold text-[#12A26A] tracking-tight">Rp 0</span>
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-8 text-center text-[10px] text-slate-500 pt-4">
                    <div class="space-y-12">
                        <span>Penerima,</span>
                        <div class="font-bold text-slate-800 underline uppercase" id="modal-emp-sign">-</div>
                    </div>
                    <div class="space-y-12">
                        <span>Super Admin / Owner,</span>
                        <div class="font-bold text-slate-800 underline uppercase">{{ auth()->user()->name ?? '-' }}</div>
                    </div>
                </div>
            </div>
            <div class="px-8 py-6 border-t border-slate-100 bg-slate-50/50 flex justify-end gap-3">
                <button onclick="closeSlipModal()" class="px-5 py-2 hover:bg-slate-100 text-slate-600 rounded-xl text-xs font-bold transition-all cursor-pointer">Tutup</button>
                <button onclick="printSlip(slipCtx.empId, slipCtx.month, slipCtx.payrollId)" class="bg-[#006341] hover:bg-[#005034] text-white font-bold py-2 px-6 rounded-xl flex items-center gap-1.5 transition-all shadow-md text-xs cursor-pointer">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-4 h-4">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6.72 13.829c-.24.03-.48.062-.72.096m.72-.096a42.415 42.415 0 0 1 10.56 0m-10.56 0L6.34 18m10.94-4.171c.24.03.48.062.72.096m-.72-.096a42.415 42.415 0 0 0-10.56 0m10.56 0L17.66 18m0 0a2.25 2.25 0 0 1-2.25 2.25H8.59A2.25 2.25 0 0 1 6.34 18M12 9.75v3.75m0 0v3.75m0-3.75h3.75m-3.75 0H8.25" />
                    </svg>
                    <span>Cetak Slip Gaji</span>
                </button>
            </div>
        </div>
    </div>

     <!-- ===== CREATE DEBT MODAL ===== -->
     <div id="create-debt-modal" class="hidden fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-sm flex items-center justify-center p-4">
         <div class="bg-white w-full max-w-lg rounded-[2rem] shadow-2xl overflow-hidden max-h-[calc(100dvh-2rem)] border border-slate-100 flex flex-col">
             <div class="px-8 pt-8 pb-4 flex justify-between items-center border-b border-slate-100">
                 <div>
                     <h3 id="debt-modal-title" class="text-lg font-bold text-slate-800">Buat Utang Pegawai</h3>
                     <p class="text-slate-400 text-xs mt-0.5">Utang jangka panjang dengan cicilan per bulan.</p>
                 </div>
                 <button onclick="closeCreateDebtModal()" class="p-1.5 rounded-lg text-slate-400 hover:text-slate-600 hover:bg-slate-50 transition-all cursor-pointer">
                     <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" class="w-5 h-5">
                         <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
                     </svg>
                 </button>
             </div>
             <div class="p-8 space-y-4 font-sans text-slate-700 flex-1 min-h-0 overflow-y-auto">
                 <div>
                     <label class="block text-[10px] font-bold text-slate-500 uppercase tracking-wider mb-1">Pegawai</label>
                     <select id="debt-employee-select" data-searchable required class="w-full px-3 py-2 bg-white border border-slate-200 rounded-xl text-sm focus:outline-none focus:border-emerald-600">
                         <option value="" disabled selected>Pilih Pegawai...</option>
                     </select>
                 </div>
                 <div>
                     <label class="block text-[10px] font-bold text-slate-500 uppercase tracking-wider mb-1">Jumlah Utang (Rp)</label>
                     <input type="text" inputmode="numeric" data-rupiah id="debt-amount" placeholder="Contoh: 5000000" required class="w-full px-3 py-2 bg-white border border-slate-200 rounded-xl text-sm focus:outline-none focus:border-emerald-600">
                 </div>
                 <div class="grid grid-cols-2 gap-4">
                     <div>
                         <label class="block text-[10px] font-bold text-slate-500 uppercase tracking-wider mb-1">Jumlah Cicilan</label>
                         <input type="number" id="debt-installment-count" placeholder="Contoh: 12" min="1" max="120" required class="w-full px-3 py-2 bg-white border border-slate-200 rounded-xl text-sm focus:outline-none focus:border-emerald-600">
                     </div>
                     <div>
                         <label class="block text-[10px] font-bold text-slate-500 uppercase tracking-wider mb-1">Mulai Bulan</label>
                         <input type="month" id="debt-start-date" required class="w-full px-3 py-2 bg-white border border-slate-200 rounded-xl text-sm focus:outline-none focus:border-emerald-600">
                     </div>
                 </div>
                 <div>
                     <label class="block text-[10px] font-bold text-slate-500 uppercase tracking-wider mb-1">Keterangan</label>
                     <input type="text" id="debt-description" placeholder="Contoh: Pinjaman pulang pergi" class="w-full px-3 py-2 bg-white border border-slate-200 rounded-xl text-sm focus:outline-none focus:border-emerald-600">
                 </div>
             </div>
             <div class="px-8 py-6 border-t border-slate-100 bg-slate-50/50 flex justify-end gap-3">
                 <button onclick="closeCreateDebtModal()" class="px-5 py-2 hover:bg-slate-100 text-slate-600 rounded-xl text-xs font-bold transition-all cursor-pointer">Batal</button>
                 <button onclick="submitCreateDebt()" class="bg-[#12A26A] hover:bg-[#0e7d51] text-white font-bold py-2 px-6 rounded-xl text-xs transition-all cursor-pointer">Simpan</button>
             </div>
         </div>
     </div>

     <!-- ===== INSTALLMENT SCHEDULE MODAL ===== -->
     <div id="installment-modal" class="hidden fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-sm flex items-center justify-center p-4">
         <div class="bg-white w-full max-w-2xl rounded-[2rem] shadow-2xl overflow-hidden max-h-[calc(100dvh-2rem)] border border-slate-100 flex flex-col">
             <div class="px-8 pt-8 pb-4 flex justify-between items-center border-b border-slate-100">
                 <div>
                     <h3 class="text-lg font-bold text-slate-800" id="installment-emp-name">Jadwal Cicilan</h3>
                     <p class="text-slate-400 text-xs mt-0.5" id="installment-debt-info">Utang #0</p>
                 </div>
                 <button onclick="closeInstallmentModal()" class="p-1.5 rounded-lg text-slate-400 hover:text-slate-600 hover:bg-slate-50 transition-all cursor-pointer">
                     <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" class="w-5 h-5">
                         <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
                     </svg>
                 </button>
             </div>
             <div class="p-8 min-h-0 overflow-y-auto">
                 <div class="space-y-2 text-xs" id="installment-list">
                     <div class="text-center text-slate-400 text-sm py-6">Memuat...</div>
                 </div>
             </div>
         </div>
     </div>

     <!-- JS Logic -->
    <script src="{{ asset('js/inline-table-tools.js') }}?v={{ filemtime(public_path('js/inline-table-tools.js')) }}"></script>
    <script src="{{ asset('js/kasbon-actions.js') }}?v={{ filemtime(public_path('js/kasbon-actions.js')) }}"></script>
    <script src="{{ asset('js/employee-sort.js') }}?v={{ filemtime(public_path('js/employee-sort.js')) }}"></script>
    <script>
        let employeesData = {};
        let selectedEmployee = "";
        let currentPeriod = 'monthly';

        // ========== Format Rupiah ==========
        function escapeHtml(v) {
            return String(v).replace(/[<>&"]/g, c => ({'<':'&lt;','>':'&gt;','&':'&amp;','"':'&quot;'}[c]));
        }

        function formatRp(val) {
            if (!val || isNaN(val)) return 'Rp 0';
            return new Intl.NumberFormat('id-ID', {
                style: 'currency', currency: 'IDR', minimumFractionDigits: 0
            }).format(val).replace(/,00$/, '').replace('IDR', 'Rp');
        }

        // ========== CSRF headers ==========
        function csrfHeaders() {
            return {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content,
                'Accept': 'application/json',
            };
        }

        // ========== Load Summary ==========
        window.loadSummary = async function(period) {
            currentPeriod = period || currentPeriod;
            document.querySelectorAll('#per-weekly, #per-monthly, #per-yearly').forEach(b => {
                b.style.background = '';
                b.style.color = '';
                b.classList.remove('bg-white', 'text-slate-800', 'shadow-sm');
            });
            const btn = document.getElementById('per-' + currentPeriod);
            if (btn) {
                btn.style.background = '#12A26A';
                btn.style.color = 'white';
            }

            try {
                const res = await fetch('/api/employees/summary?period=' + currentPeriod + '&status=' + document.getElementById('emp-status-filter').value, { headers: csrfHeaders() });
                if (!res.ok) throw new Error('Gagal');
                const data = await res.json();
                document.getElementById('period-label').textContent = 'sejak ' + fmtTanggal(data.date_from);
                renderTable(data.employees);
            } catch (err) {
                showToast('Gagal muat data: ' + err.message);
            }
        };

        // ========== Urutkan (K101b): klik judul kolom; bawaan = Jabatan lalu Nama; pilihan terakhir diingat ==========
        const SORT_KEY = 'employee_sort';
        let staffSort = (() => { try { return JSON.parse(localStorage.getItem(SORT_KEY)) || null; } catch (e) { return null; } })();
        const sortValue = (e, k) => k === 'last_pay' ? (e.last_payroll ? e.last_payroll.net_salary : -1)
            : k === 'total_kasbon' ? Number(e.total_kasbon || 0)
            : ['base_salary', 'commission_percent'].includes(k) ? Number(e[k] || 0) : String(e[k] || '');
        function sortEmployees(list) {
            if (!staffSort) return [...list].sort(EmployeeSort.byPosition);
            const m = staffSort.dir === 'desc' ? -1 : 1;
            return [...list].sort((a, b) => {
                const x = sortValue(a, staffSort.key), y = sortValue(b, staffSort.key);
                const c = typeof x === 'number' ? x - y : EmployeeSort.text(x, y);
                return c * m || EmployeeSort.byPosition(a, b);
            });
        }
        function paintStaffSort() {
            document.getElementById('employee-table-body').closest('table').querySelectorAll('th[data-sort]').forEach(th => {
                th.classList.toggle('sort-asc', !!staffSort && th.dataset.sort === staffSort.key && staffSort.dir === 'asc');
                th.classList.toggle('sort-desc', !!staffSort && th.dataset.sort === staffSort.key && staffSort.dir === 'desc');
            });
        }
        let lastEmployees = [];
        document.getElementById('employee-table-body').closest('table').querySelector('thead').addEventListener('click', (e) => {
            const th = e.target.closest('th[data-sort]');
            if (!th) return;
            const key = th.dataset.sort;
            staffSort = { key, dir: staffSort && staffSort.key === key && staffSort.dir === 'asc' ? 'desc' : 'asc' };
            localStorage.setItem(SORT_KEY, JSON.stringify(staffSort));
            renderTable(lastEmployees);
        });

        // ========== Render Table ==========
        function renderTable(employees) {
            lastEmployees = employees;
            employees = sortEmployees(employees);
            paintStaffSort();
            const tbody = document.getElementById('employee-table-body');
            const select = document.getElementById('payroll-emp-select');
            select.innerHTML = '<option value="" disabled selected>Pilih Pegawai...</option>';
            tbody.innerHTML = '';
            employeesData = {};

            employees.forEach(emp => {
                employeesData[emp.id] = emp;

                const att = emp.attendance || { Hadir: 0, Izin: 0, Sakit: 0, Alfa: 0 };

                const kasbonBadge = emp.total_kasbon > 0
                    ? `<span class="text-rose-600 font-bold text-xs">${formatRp(emp.total_kasbon)}</span>`
                    : `<span class="text-slate-300">-</span>`;

                const lastPay = emp.last_payroll
                    ? `<span class="text-xs font-semibold text-slate-600">${formatRp(emp.last_payroll.net_salary)}</span>`
                    : `<span class="text-slate-300 text-xs">-</span>`;

                const hadirColor = att.Hadir > 0 ? 'text-emerald-600' : 'text-slate-300';
                const izinColor = att.Izin > 0 ? 'text-amber-500' : 'text-slate-300';
                const sakitColor = att.Sakit > 0 ? 'text-orange-500' : 'text-slate-300';
                const alfoColor = att.Alfa > 0 ? 'text-rose-500' : 'text-slate-300';
                const attendansCompact = `<span class="${hadirColor}">H ${att.Hadir}</span> · <span class="${izinColor}">I ${att.Izin}</span> · <span class="${sakitColor}">S ${att.Sakit}</span> · <span class="${alfoColor}">A ${att.Alfa}</span>`;

                const harian = emp.salary_scheme === 'harian';
                const inactive = emp.is_active === false || emp.is_active === 0;
                // pegawai harian: tarif tampil sebagai teks (diubah lewat "Atur Gaji"), bukan sel gaji bulanan yang bisa diedit
                const salaryCell = harian
                    ? `<td class="px-2 py-3 text-right text-slate-800 text-xs font-semibold">Harian ${formatRp(emp.daily_rate)}<span class="block text-[10px] text-slate-400 font-normal">Minggu ${formatRp(emp.sunday_rate)} · makan ${formatRp(emp.meal_allowance)}</span></td>`
                    : `<td class="px-2 py-3 text-right text-slate-800 text-xs font-semibold" data-field="base_salary" data-value="${emp.base_salary}">${formatRp(emp.base_salary)}</td>`;
                const tr = document.createElement('tr');
                tr.className = "hover:bg-slate-50/30 transition-colors cursor-pointer" + (inactive ? ' opacity-60' : '');
                tr.dataset.empId = emp.id;
                tr.dataset.id = emp.id;
                tr.onclick = (e) => {
                    if (!e.target.closest('button, input, td[data-field]')) openTimeline(emp.id);
                };
                tr.innerHTML = `
                    <td class="px-2 py-3" onclick="event.stopPropagation()">
                        <input type="checkbox" class="employee-row-check" onchange="updateCopySelectedEmployeeState()">
                    </td>
                    <td class="px-2 py-3 text-slate-800 font-semibold text-sm min-w-0 truncate" data-field="name">${emp.name}</td>
                    <td class="px-2 py-3 text-slate-500 text-xs min-w-0 truncate" data-field="position">${emp.position}</td>
                    <td class="px-2 py-3 text-slate-500 text-xs min-w-0 truncate" data-field="user_id" data-value="${emp.user_id ?? ''}">${emp.username ? escapeHtml(emp.username) : '<span class="text-slate-300">-</span>'}</td>
                    ${salaryCell}
                    <td class="px-2 py-3 text-center text-emerald-600 font-bold text-xs" data-field="commission_percent" data-value="${emp.commission_percent}">${emp.commission_percent}%</td>
                    <td class="px-2 py-3 text-center text-xs font-bold whitespace-nowrap min-w-[160px]">${attendansCompact}</td>
                    <td class="px-2 py-3 text-center text-xs">${kasbonBadge}</td>
                    <td class="px-2 py-3 text-right text-xs">${lastPay}</td>
                    <td class="px-2 py-3 text-center text-xs min-w-[80px] employee-row-actions">
                        ${inactive ? '<span class="block mb-1 text-[10px] font-bold text-slate-500 bg-slate-100 border border-slate-200 rounded px-1.5 py-0.5 w-fit mx-auto">Nonaktif</span>' : ''}
                        <div class="flex flex-wrap justify-center gap-x-2 gap-y-1">
                            <button onclick="event.stopPropagation(); openSalaryEditor(${emp.id})" class="text-emerald-700 hover:underline max-lg:min-h-8 max-lg:px-2">Atur Gaji</button>
                            <button onclick="event.stopPropagation(); setEmployeeActive(${emp.id}, ${inactive ? 'true' : 'false'})" class="${inactive ? 'text-emerald-600' : 'text-amber-600'} hover:underline max-lg:min-h-8 max-lg:px-2">${inactive ? 'Aktifkan Kembali' : 'Nonaktifkan'}</button>
                            <button onclick="event.stopPropagation(); deleteEmployee(${emp.id})" class="text-rose-500 hover:text-rose-700 hover:underline max-lg:min-h-8 max-lg:px-2">Hapus</button>
                        </div>
                    </td>
                `;
                tbody.appendChild(tr);

                const opt = document.createElement('option');
                opt.value = emp.id;
                opt.textContent = `${emp.name} (${emp.position})`;
                select.appendChild(opt);
            });
            if (selectedEmployee && employeesData[selectedEmployee]) {
                select.value = String(selectedEmployee);
            }
        }

        // ========== Copy selected rows (TSV) ==========

        function toggleSelectAllEmployeeRows(checkbox) {
            document.querySelectorAll('#employee-table-body .employee-row-check').forEach(cb => { cb.checked = checkbox.checked; });
            updateCopySelectedEmployeeState();
        }

        function updateCopySelectedEmployeeState() {
            const checked = document.querySelectorAll('#employee-table-body .employee-row-check:checked');
            const btn = document.getElementById('btn-copy-selected-employees');
            if (checked.length > 0) {
                btn.disabled = false;
                btn.textContent = `Salin ${checked.length} Baris Terpilih`;
                btn.classList.remove('border-slate-200', 'text-slate-400', 'cursor-not-allowed');
                btn.classList.add('border-emerald-300', 'text-emerald-700', 'hover:bg-emerald-50', 'cursor-pointer');
            } else {
                btn.disabled = true;
                btn.textContent = 'Salin Baris Terpilih';
                btn.classList.add('border-slate-200', 'text-slate-400', 'cursor-not-allowed');
                btn.classList.remove('border-emerald-300', 'text-emerald-700', 'hover:bg-emerald-50', 'cursor-pointer');
            }
        }

        function copySelectedEmployeeRows() {
            const checked = document.querySelectorAll('#employee-table-body .employee-row-check:checked');
            const ids = Array.from(checked).map(cb => cb.closest('tr').dataset.empId);
            const rows = ids.map(id => employeesData[id]).filter(Boolean).map(emp => {
                const a = emp.attendance || {};
                const attendansStr = `H ${(a.Hadir||0)} · I ${(a.Izin||0)} · S ${(a.Sakit||0)} · A ${(a.Alfa||0)}`;
                return [emp.name, emp.position, emp.base_salary, emp.commission_percent, attendansStr, emp.total_kasbon || 0];
            });
            TableRowTools.copyRowsTSV(
                ['Nama Staf', 'Jabatan', 'Gaji Pokok', 'Komisi (%)', 'Absensi', 'Kasbon'],
                rows
            ).then(() => showToast(`${rows.length} baris disalin (format TSV).`));
        }

        // ========== Click-to-edit (spreadsheet-style), wired via the global
        // data-editable mechanism. ==========

        const employeePositionOptions = [
            { value: 'Mekanik Utama', label: 'Mekanik Utama (Tier 1)' },
            { value: 'Mekanik Biasa', label: 'Mekanik (Tier 2)' },
            { value: 'Asisten Mekanik', label: 'Asisten Mekanik (Tier 3)' },
            { value: 'Kasir', label: 'Kasir / Frontdesk' },
            { value: 'Staf Gudang', label: 'Staf Gudang' },
        ];
        TableRowTools.setOptions('employeePositionOptions', employeePositionOptions);

        // Akun login: hanya akun yang belum terhubung + akun milik baris yang sedang diubah.
        let usersList = [];
        async function loadUsersForLink() {
            try {
                const res = await fetch('/admin/users', { headers: { 'Accept': 'application/json' } });
                if (!res.ok) throw new Error('HTTP ' + res.status);
                usersList = await res.json();
            } catch (err) {
                console.error('Gagal memuat akun pengguna:', err);
            }
            const sel = document.getElementById('emp-user');
            sel.innerHTML = '<option value="">— Tidak ada —</option>' + usersList.filter(u => !u.employee_id)
                .map(u => `<option value="${u.id}">${escapeHtml(u.name)} (${escapeHtml(u.username)})</option>`).join('');
        }
        function userOptionsFor(empId) {
            return [{ value: '', label: '— Tidak ada —' }].concat(usersList
                .filter(u => !u.employee_id || u.employee_id == empId)
                .map(u => ({ value: u.id, label: u.username })));
        }
        TableRowTools.setOptions('employeeUserOptions', userOptionsFor(null));
        // Capture phase: jalan sebelum penyunting sel membuka dropdown, jadi pilihan sesuai baris.
        document.getElementById('employee-table-body').closest('table').addEventListener('click', (e) => {
            const td = e.target.closest('td[data-field="user_id"]');
            if (td) TableRowTools.setOptions('employeeUserOptions', userOptionsFor(td.closest('tr').dataset.id));
        }, true);

        document.getElementById('employee-table-body').closest('table').addEventListener('trt:saved', (e) => {
            const { td, field, value, record, recordId } = e.detail;
            if (record && employeesData[recordId]) Object.assign(employeesData[recordId], record);
            if (field === 'user_id') { loadUsersForLink(); loadSummary(currentPeriod); }
            if (field === 'base_salary') {
                td.dataset.value = String(value);
                td.textContent = formatRp(value);
            } else if (field === 'commission_percent') {
                td.dataset.value = String(value);
                td.textContent = `${value}%`;
            }
        });

        // ========== Toggle Add Form ==========
        window.toggleEmployeeForm = function() {
            document.getElementById('add-employee-card').classList.toggle('hidden');
        };

        // ========== Add Employee ==========
        window.addEmployee = async function(e) {
            e.preventDefault();
            const name = document.getElementById('emp-name').value.trim();
            const position = document.getElementById('emp-role').value;
            const salary_scheme = document.getElementById('emp-scheme').value;
            const harian = salary_scheme === 'harian';
            const base_salary = harian ? 0 : parseInt(document.getElementById('emp-salary').value);
            const commission_percent = parseInt(document.getElementById('emp-commission').value);
            const user_id = document.getElementById('emp-user').value || null;
            const rates = harian ? {
                daily_rate: parseInt(document.getElementById('emp-daily').value) || 0,
                sunday_rate: parseInt(document.getElementById('emp-sunday').value) || 0,
                meal_allowance: parseInt(document.getElementById('emp-meal').value) || 0,
            } : {};
            if (!name || isNaN(base_salary) || isNaN(commission_percent)) return;
            if (harian && (!rates.daily_rate || !rates.sunday_rate)) { showToast('Isi tarif Senin-Sabtu dan tarif Minggu.'); return; }
            try {
                const res = await fetch('/api/employees', {
                    method: 'POST',
                    headers: csrfHeaders(),
                    body: JSON.stringify({ name, position, base_salary, commission_percent, user_id, is_active: true, salary_scheme, ...rates })
                });
                if (!res.ok) {
                    const errData = await res.json();
                    throw new Error(errData.message || Object.values(errData.errors || {}).flat().join(', '));
                }
                showToast(`Pegawai ${name} berhasil ditambahkan!`);
                document.getElementById('emp-name').value = '';
                document.getElementById('emp-salary').value = '';
                document.getElementById('emp-commission').value = '';
                ['emp-daily', 'emp-sunday', 'emp-meal'].forEach(id => { document.getElementById(id).value = ''; });
                document.getElementById('emp-scheme').value = 'bulanan';
                toggleSchemeFields();
                toggleEmployeeForm();
                loadUsersForLink();
                loadSummary(currentPeriod);
            } catch (err) {
                showToast('Gagal: ' + err.message);
            }
        };

        // ========== Skema gaji (K105d) ==========
        window.toggleSchemeFields = function() {
            const harian = document.getElementById('emp-scheme').value === 'harian';
            document.getElementById('emp-harian-fields').classList.toggle('hidden', !harian);
            document.getElementById('emp-monthly-field').classList.toggle('hidden', harian);
            document.getElementById('emp-salary').required = !harian;
        };

        // Atur skema + tarif pegawai yang sudah ada (Bulanan / Harian).
        window.openSalaryEditor = async function(id) {
            const emp = employeesData[id];
            if (!emp) return;
            const inp = 'w-full px-3 py-2 border border-slate-200 rounded-xl text-sm text-slate-700';
            const r = await Swal.fire({
                title: 'Atur Gaji ' + escapeHtml(emp.name),
                html: `<div class="text-left space-y-3 text-xs">
                    <label class="block font-semibold text-slate-500">Skema Gaji
                        <select id="sw-scheme" class="${inp} mt-1"><option value="bulanan">Bulanan (gaji pokok)</option><option value="harian">Harian (tarif per hari)</option></select></label>
                    <div id="sw-monthly"><label class="block font-semibold text-slate-500">Gaji Pokok (Rp)
                        <input type="text" inputmode="numeric" data-rupiah id="sw-base" class="${inp} mt-1"></label></div>
                    <div id="sw-harian" class="space-y-3 hidden">
                        <label class="block font-semibold text-slate-500">Tarif Senin-Sabtu (Rp/hari)
                            <input type="text" inputmode="numeric" data-rupiah id="sw-daily" class="${inp} mt-1"></label>
                        <label class="block font-semibold text-slate-500">Tarif Minggu (Rp/hari)
                            <input type="text" inputmode="numeric" data-rupiah id="sw-sunday" class="${inp} mt-1"></label>
                        <label class="block font-semibold text-slate-500">Uang Makan (Rp/hari)
                            <input type="text" inputmode="numeric" data-rupiah id="sw-meal" class="${inp} mt-1"></label>
                    </div></div>`,
                showCancelButton: true,
                confirmButtonText: 'Simpan',
                cancelButtonText: 'Batal',
                confirmButtonColor: '#12A26A',
                didOpen: () => {
                    const sel = document.getElementById('sw-scheme');
                    const sync = () => {
                        const h = sel.value === 'harian';
                        document.getElementById('sw-harian').classList.toggle('hidden', !h);
                        document.getElementById('sw-monthly').classList.toggle('hidden', h);
                    };
                    sel.value = emp.salary_scheme === 'harian' ? 'harian' : 'bulanan';
                    document.getElementById('sw-base').value = Math.round(emp.base_salary || 0);
                    document.getElementById('sw-daily').value = Math.round(emp.daily_rate || 0);
                    document.getElementById('sw-sunday').value = Math.round(emp.sunday_rate || 0);
                    document.getElementById('sw-meal').value = Math.round(emp.meal_allowance || 0);
                    sel.onchange = sync;
                    sync();
                },
                preConfirm: () => {
                    const harian = document.getElementById('sw-scheme').value === 'harian';
                    const num = (i) => parseInt(document.getElementById(i).value) || 0;
                    if (harian && (!num('sw-daily') || !num('sw-sunday'))) {
                        Swal.showValidationMessage('Isi tarif Senin-Sabtu dan tarif Minggu.');
                        return false;
                    }
                    return harian
                        ? { salary_scheme: 'harian', daily_rate: num('sw-daily'), sunday_rate: num('sw-sunday'), meal_allowance: num('sw-meal') }
                        : { salary_scheme: 'bulanan', base_salary: num('sw-base') };
                },
            });
            if (!r.isConfirmed) return;
            try {
                const res = await fetch(`/api/employees/${id}`, { method: 'PUT', headers: csrfHeaders(), body: JSON.stringify(r.value) });
                const data = await res.json();
                if (!res.ok) throw new Error(data.message || Object.values(data.errors || {}).flat().join(', '));
                showToast('Skema gaji disimpan.');
                loadSummary(currentPeriod);
            } catch (err) {
                showToast('Gagal: ' + err.message);
            }
        };

        // Nonaktifkan / aktifkan kembali pegawai (data & riwayat tetap; akun login ikut).
        window.setEmployeeActive = async function(id, active) {
            const emp = employeesData[id];
            const name = emp ? emp.name : 'pegawai ini';
            const ok = active
                ? await SwalConfirm('Aktifkan Kembali?', `${name} akan muncul lagi di absensi dan pilihan montir, dan akun loginnya diaktifkan kembali.`, 'question', 'Aktifkan')
                : await SwalConfirm('Nonaktifkan Pegawai?', `${name} tidak akan muncul lagi di absensi dan pilihan montir, dan akun loginnya ikut dinonaktifkan. Data dan riwayat (bon, komisi, gaji) tetap tersimpan.`, 'warning', 'Nonaktifkan', true);
            if (!ok) return;
            try {
                const res = await fetch(`/api/employees/${id}`, { method: 'PUT', headers: csrfHeaders(), body: JSON.stringify({ is_active: active }) });
                const data = await res.json();
                if (!res.ok) throw new Error(data.message || Object.values(data.errors || {}).flat().join(', '));
                showToast(active ? `${name} diaktifkan kembali.` : `${name} dinonaktifkan.`);
                loadUsersForLink();
                loadSummary(currentPeriod);
                loadAttendanceEmployees();
                loadAttendanceCalendar();
            } catch (err) {
                showToast('Gagal: ' + err.message);
            }
        };

        // Rincian gaji harian + potongan uang makan; prefix 'calc' = kalkulator, 'modal' = slip.
        function dailyDetailHtml(b) {
            if (!b) return '';
            const row = (label, days, amount, cls) => {
                const d = Number(days) || 0, a = Number(amount) || 0;
                const rate = d > 0 ? ` x ${formatRp(a / d)}` : '';
                return `<div class="flex justify-between ${cls || ''}"><span>${label}: ${d} hari${rate}</span><span>${formatRp(a)}</span></div>`;
            };
            return row('Hari biasa (Sen-Sab)', b.weekday_days, b.weekday_amount)
                + row('Minggu masuk rekap', b.sunday_rekap_days, b.sunday_rekap_amount)
                + row('Minggu dibayar tunai (sudah dibayar, info)', b.sunday_tunai_days, b.sunday_tunai_amount, 'italic text-slate-400')
                + `<div class="flex justify-between"><span>Uang makan diambil: ${Number(b.meal_days) || 0} hari</span><span>${formatRp(b.meal_deduction)}</span></div>`;
        }
        function paintDaily(prefix, d) {
            const box = document.getElementById(prefix + '-daily-detail');
            box.innerHTML = dailyDetailHtml(d.daily_breakdown);
            box.classList.toggle('hidden', !d.daily_breakdown);
            const meal = parseFloat(d.meal_deduction) || 0;
            document.getElementById(prefix + '-meal').innerText = meal > 0 ? `-${formatRp(meal)}` : 'Rp 0';
            document.getElementById(prefix + '-meal-row').classList.toggle('hidden', !(meal > 0));
        }

        // ========== Delete Employee ==========
        window.deleteEmployee = async function(id) {
            const confirmed = await SwalConfirm('Hapus Pegawai?', 'Pegawai ini akan dihapus dari daftar (data riwayat tetap tersimpan).', 'warning', 'Hapus', true);
            if (!confirmed) return;
            try {
                const res = await fetch(`/api/employees/${id}`, { method: 'DELETE', headers: csrfHeaders() });
                const data = await res.json();
                if (!res.ok) {
                    throw new Error(data.message || 'Gagal menghapus pegawai');
                }
                showToast('Pegawai berhasil dihapus.');
                loadUsersForLink();
                loadSummary(currentPeriod);
            } catch (err) {
                showToast('Gagal: ' + err.message);
            }
        };

        // ========== Periode Gaji (A1 & Rolling Harian) ==========
        function todayWibDate() {
            return new Date(Date.now() + (7 * 60 * 60 * 1000)).toISOString().split('T')[0];
        }
        function currentYearMonth() {
            const d = new Date();
            return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0');
        }
        function getPayrollMonth() {
            const input = document.getElementById('payroll-month');
            const v = input ? input.value : '';
            return /^\d{4}-\d{2}$/.test(v) ? v : currentYearMonth();
        }
        function getPayrollCutoffDate() {
            const input = document.getElementById('payroll-cutoff-date');
            const v = input ? input.value : '';
            return /^\d{4}-\d{2}-\d{2}$/.test(v) ? v : todayWibDate();
        }
        function selectedEmpIsHarian(empId = selectedEmployee) {
            return employeesData[empId]?.salary_scheme === 'harian';
        }
        var lastPaidPayrollId = null;
        // Slip yang sedang tampil di modal (bisa slip lama dari timeline) - tombol Cetak di modal memakai ini
        var slipCtx = { empId: null, month: null, payrollId: null };
        function setSlipPeriod(month, periodStart = null, periodEnd = null) {
            const el = document.getElementById('modal-slip-period');
            if (!el) return;
            if (periodStart && periodEnd) {
                el.innerText = periodStart === periodEnd
                    ? 'Periode: ' + fmtTanggal(periodStart)
                    : 'Periode: ' + fmtTanggal(periodStart) + ' s.d. ' + fmtTanggal(periodEnd);
                return;
            }
            const [y, m] = String(month || '').split('-').map(Number);
            el.innerText = 'Periode: ' + (y && m ? new Date(y, m - 1, 1).toLocaleDateString('id-ID', { month: 'long', year: 'numeric' }) : '-');
        }
        (function initPayrollMonth() {
            const input = document.getElementById('payroll-month');
            if (input) {
                input.value = currentYearMonth();
                input.max = currentYearMonth();
            }
            const cutoff = document.getElementById('payroll-cutoff-date');
            if (cutoff) {
                cutoff.value = todayWibDate();
                cutoff.max = todayWibDate();
            }
        })();

        // ========== Bonus manual ==========
        function getBonusValue() {
            const v = parseFloat(document.getElementById('payroll-bonus').value);
            return v > 0 ? v : 0;
        }
        function bonusParam() { return getBonusValue() > 0 ? `&bonus=${getBonusValue()}` : ''; }
        let bonusTimer = null;
        window.onBonusInput = function() {
            clearTimeout(bonusTimer);
            bonusTimer = setTimeout(() => window.loadPayrollStats(), 300);
        };
        // Baris Bonus di slip: tampil hanya bila > 0
        function setSlipBonus(amount) {
            document.getElementById('modal-bonus').innerText = formatRp(amount || 0);
            document.getElementById('modal-bonus-row').classList.toggle('hidden', !(amount > 0));
        }

        // ========== Payroll Preview ==========
window.loadPayrollStats = async function() {
            const empId = parseInt(document.getElementById('payroll-emp-select').value);
            const payBtn = document.getElementById('pay-btn');
            const printBtn = document.getElementById('print-btn');
            selectedEmployee = empId;
            if (!empId) {
                payBtn.disabled = true;
                payBtn.classList.add('opacity-50', 'cursor-not-allowed');
                document.getElementById('payroll-month-wrap').classList.remove('hidden');
                document.getElementById('payroll-harian-wrap').classList.add('hidden');
                lastPaidPayrollId = null;
                return;
            }
            const isHarian = selectedEmpIsHarian(empId);
            document.getElementById('payroll-month-wrap').classList.toggle('hidden', isHarian);
            document.getElementById('payroll-harian-wrap').classList.toggle('hidden', !isHarian);

            const month = getPayrollMonth();
            const cutoff = getPayrollCutoffDate();
            // bonus terkunci dari pegawai/periode yang sudah dibayar: kosongkan sebelum hitung ulang
            const bi = document.getElementById('payroll-bonus');
            if (bi.disabled) { bi.disabled = false; bi.value = 0; }
            try {
                const pph21Switch = document.getElementById('pph21-switch');
                const pph21Input = document.getElementById('pph21-amount');
                const pph21Val = pph21Switch.checked && pph21Input.value ? parseFloat(pph21Input.value) : 0;
                const pph21Param = pph21Val > 0 ? `&pph21_amount=${pph21Val}` : '';
                const periodQuery = isHarian ? `cutoff_date=${encodeURIComponent(cutoff)}` : `month=${encodeURIComponent(month)}`;

                const res = await fetch(`/api/payrolls/preview?employee_id=${empId}&${periodQuery}${pph21Param}${bonusParam()}`, { headers: csrfHeaders() });
                if (!res.ok) throw new Error('Gagal pratinjau');
                const data = await res.json();
                document.getElementById('calc-base').innerText = formatRp(data.base_salary);
                document.getElementById('calc-commission').innerText = formatRp(data.commission_amount);
                document.getElementById('calc-kasbon').innerText = data.kasbon_deduction > 0 ? `-${formatRp(data.kasbon_deduction)}` : "Rp 0";
                document.getElementById('calc-debt').innerText = data.debt_deduction > 0 ? `-${formatRp(data.debt_deduction)}` : "Rp 0";
                paintDaily('calc', data);
                // Show PPh 21 deduction row if amount present
                const pph21Row = document.getElementById('pph21-deduction-row');
                const pph21Cell = document.getElementById('calc-pph21');
                if (data.pph21_amount > 0) {
                    pph21Cell.innerText = `-${formatRp(data.pph21_amount)}`;
                    pph21Row.classList.remove('hidden');
                } else {
                    pph21Row.classList.add('hidden');
                }
                document.getElementById('calc-net').innerText = formatRp(data.net_salary);

                const bonusInput = document.getElementById('payroll-bonus');
                if (isHarian) {
                    const last = data.last_payroll;
                    lastPaidPayrollId = last?.id || null;
                    const lastText = last ? `${fmtTanggal(last.paid_at || last.period_end)} (${formatRp(last.net_salary)})` : 'Belum pernah gajian';
                    const unpaidDays = data.daily_breakdown?.unpaid_hadir_days || 0;
                    const rangeText = (data.period_start && data.period_end && unpaidDays > 0)
                        ? `${fmtTanggal(data.period_start)} s.d. ${fmtTanggal(data.period_end)} (${unpaidDays} hari hadir)`
                        : 'Belum ada absensi masuk sejak gajian terakhir';
                    document.getElementById('payroll-harian-info').innerHTML =
                        `<div>Gajian terakhir: <span class="font-bold text-slate-800">${escapeHtml(lastText)}</span></div>` +
                        `<div>Rentang masuk: <span class="font-bold text-emerald-700">${escapeHtml(rangeText)}</span></div>`;

                    bonusInput.disabled = false;
                    const canPay = !!data.has_unpaid_work;
                    payBtn.disabled = !canPay;
                    payBtn.classList.toggle('opacity-50', !canPay);
                    payBtn.classList.toggle('cursor-not-allowed', !canPay);
                    payBtn.classList.toggle('cursor-pointer', canPay);
                    document.getElementById('pay-btn-text').innerText = canPay
                        ? `Bayar Gaji s.d. ${fmtTanggal(cutoff)}`
                        : 'Belum ada hari masuk untuk dibayar';

                    const canPrintLast = !!lastPaidPayrollId;
                    printBtn.disabled = !canPrintLast;
                    printBtn.classList.toggle('opacity-50', !canPrintLast);
                    printBtn.classList.toggle('cursor-not-allowed', !canPrintLast);
                    printBtn.classList.toggle('cursor-pointer', canPrintLast);
                    document.getElementById('print-btn-text').innerText = canPrintLast ? 'Cetak Slip Terakhir' : 'Cetak Slip';
                } else {
                    lastPaidPayrollId = data.payroll_id || null;
                    bonusInput.disabled = !!data.already_paid;
                    if (data.already_paid) bonusInput.value = data.bonus || 0;
                    // already_paid di-set oleh API preview; Bayar Gaji dimatikan, Cetak Slip tetap aktif
                    const alreadyPaid = !!data.already_paid;
                    payBtn.disabled = alreadyPaid;
                    payBtn.classList.toggle('opacity-50', alreadyPaid);
                    payBtn.classList.toggle('cursor-not-allowed', alreadyPaid);
                    payBtn.classList.toggle('cursor-pointer', !alreadyPaid);
                    document.getElementById('pay-btn-text').innerText = alreadyPaid ? 'Gaji periode ini sudah dibayar' : 'Bayar Gaji (' + month + ')';
                    printBtn.disabled = false;
                    printBtn.classList.remove('opacity-50', 'cursor-not-allowed');
                    printBtn.classList.add('cursor-pointer');
                    document.getElementById('print-btn-text').innerText = 'Cetak Slip';
                }
            } catch (err) {
                showToast('Gagal hitung: ' + err.message);
            }
        };

        window.togglePph21Input = function() {
            const sw = document.getElementById('pph21-switch');
            const field = document.getElementById('pph21-amount-field');
            field.classList.toggle('hidden', !sw.checked);
            if (sw.checked) {
                field.querySelector('input').focus();
            }
            window.loadPayrollStats();
        };

        window.updatePph21Preview = function() {
            window.loadPayrollStats();
        };

        // ========== Timeline Modal ==========
        window.openTimeline = async function(empId) {
            const emp = employeesData[empId];
            if (!emp) return;
            document.getElementById('timeline-emp-name').textContent = emp.name;
            document.getElementById('timeline-emp-role').textContent = emp.position + (emp.salary_scheme === 'harian' ? ' • Harian ' + formatRp(emp.daily_rate) + ' (Minggu ' + formatRp(emp.sunday_rate) + ')' : ' • Gaji Pokok ' + formatRp(emp.base_salary));
            document.getElementById('timeline-modal').classList.remove('hidden');

            const container = document.getElementById('timeline-content');
            container.innerHTML = '<div class="text-center text-slate-400 text-sm py-8">Memuat...</div>';

            try {
                const res = await fetch(`/api/employees/${empId}/timeline`, { headers: csrfHeaders() });
                if (!res.ok) throw new Error('Gagal');
                const data = await res.json();
                renderTimeline(container, data.timeline, empId);
            } catch (err) {
                container.innerHTML = '<div class="text-center text-rose-500 text-sm py-8">Gagal memuat timeline.</div>';
            }
        };

        window.closeTimeline = function() {
            document.getElementById('timeline-modal').classList.add('hidden');
        };

        function renderTimeline(container, timeline, empId) {
            if (!timeline || timeline.length === 0) {
                container.innerHTML = '<div class="text-center text-slate-400 text-sm py-8">Belum ada riwayat.</div>';
                return;
            }
            let html = '<div class="space-y-3">';
            timeline.forEach(item => {
                if (item.type === 'payroll') {
                    const hasId = !!item.id;
                    const canReprint = item.status === 'paid' && (hasId || /^\d{4}-\d{2}$/.test(String(item.period || '')));
                    const periodLabel = (item.period_start && item.period_end)
                        ? `${fmtTanggal(item.period_start)} s.d. ${fmtTanggal(item.period_end)}`
                        : item.period;
                    const clickAttr = canReprint
                        ? `role="button" tabindex="0" title="Klik untuk cetak ulang slip ${escapeHtml(periodLabel)}" onclick="reprintPayrollSlip(${parseInt(empId)}, '${item.period}', ${hasId ? parseInt(item.id) : 'null'})" onkeydown="if(event.key==='Enter'){reprintPayrollSlip(${parseInt(empId)}, '${item.period}', ${hasId ? parseInt(item.id) : 'null'})}"`
                        : '';
                    html += `
                        <div ${clickAttr} class="flex items-center gap-4 p-4 bg-indigo-50/50 border border-indigo-100 rounded-xl ${canReprint ? 'cursor-pointer hover:bg-indigo-100/60 transition-colors' : ''}">
                            <div class="w-10 h-10 rounded-full bg-indigo-100 flex items-center justify-center text-indigo-600 font-bold">
                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-5 h-5"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6v12m-3-2.818.879.659c1.171.879 3.07.879 4.242 0 1.172-.879 1.172-2.303 0-3.182C13.536 12.219 12.768 12 12 12c-.725 0-1.45-.22-2.003-.659-1.106-.879-1.106-2.303 0-3.182s2.9-.879 4.006 0l.415.33M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" /></svg>
                            </div>
                            <div class="flex-1">
                                <div class="text-xs font-bold text-slate-700">Penggajian - ${escapeHtml(periodLabel)}</div>
                                <div class="text-[10px] text-slate-400">${item.status === 'paid' ? 'Lunas' : 'Draft'} • ${fmtTanggal(item.paid_at)}${canReprint ? ' • <span class="text-indigo-600 font-semibold">Cetak ulang slip</span>' : ''}</div>
                            </div>
                            <div class="text-right">
                                <div class="text-sm font-extrabold text-indigo-600">${formatRp(item.amount)}</div>
                                <div class="text-[10px] text-slate-400">${item.status}</div>
                            </div>
                        </div>`;
                } else if (item.type === 'kasbon') {
                    const statusColor = item.status === 'paid' ? 'text-emerald-600' : item.status === 'approved' ? 'text-amber-500' : 'text-slate-400';
                    html += `
                        <div class="flex items-center gap-4 p-4 bg-amber-50/50 border border-amber-100 rounded-xl">
                            <div class="w-10 h-10 rounded-full bg-amber-100 flex items-center justify-center text-amber-600 font-bold">
                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-5 h-5"><path stroke-linecap="round" stroke-linejoin="round" d="M12 21v-8.25M15.75 21v-8.25M8.25 21v-8.25M3 9l9-6 9 6m-1.5 12V10.5M4.5 21V10.5" /></svg>
                            </div>
                            <div class="flex-1">
                                <div class="text-xs font-bold text-slate-700">Kasbon</div>
                                <div class="text-[10px] text-slate-400">${item.reason || '-'} • ${fmtTanggal(item.created_at)}</div>
                            </div>
                            <div class="text-right">
                                <div class="text-sm font-extrabold text-amber-600">${formatRp(item.amount)}</div>
                                <div class="text-[10px] ${statusColor}">${item.status}</div>
                            </div>
                        </div>`;
                } else if (item.type === 'cuti') {
                    const icon = item.status === 'Sakit' ? '<span class="px-2 py-0.5 rounded bg-amber-50 text-amber-700 text-[10px] font-bold border border-amber-200">Sakit</span>' : '<span class="px-2 py-0.5 rounded bg-blue-50 text-blue-700 text-[10px] font-bold border border-blue-200">Izin</span>';
                    const label = item.status === 'Sakit' ? 'Sakit' : 'Izin';
                    html += `
                        <div class="flex items-center gap-4 p-4 bg-sky-50/50 border border-sky-100 rounded-xl">
                            <div class="w-10 h-10 rounded-full bg-sky-100 flex items-center justify-center text-sky-600 text-lg">${icon}</div>
                            <div class="flex-1">
                                <div class="text-xs font-bold text-slate-700">${label}</div>
                                <div class="text-[10px] text-slate-400">${fmtTanggal(item.date)} • ${item.notes || '-'}</div>
                            </div>
                            <div class="text-right">
                                <div class="text-xs font-semibold ${item.status === 'Sakit' ? 'text-orange-500' : 'text-sky-500'}">${fmtTanggal(item.date)}</div>
                            </div>
                        </div>`;
                }
            });
            html += '</div>';
            container.innerHTML = html;
        }

        // ========== Open Slip Modal (preview only, no payment) ==========
window.openSlipModal = async function() {
             if (!selectedEmployee) return;
             const month = getPayrollMonth();
             const yearMonth = month.replace('-', '');
             setSlipPeriod(month);
             slipCtx = { empId: selectedEmployee, month };
             try {
                 const pph21Switch = document.getElementById('pph21-switch');
                 const pph21Input = document.getElementById('pph21-amount');
                 const pph21Val = pph21Switch.checked && pph21Input.value ? pph21Input.value : 0;
                 const pph21Param = pph21Val > 0 ? `&pph21_amount=${pph21Val}` : '';
                 const res = await fetch(`/api/payrolls/preview?employee_id=${selectedEmployee}&month=${month}${pph21Param}${bonusParam()}`, { headers: csrfHeaders() });
                 if (!res.ok) throw new Error('Gagal');
                 const data = await res.json();
                 const emp = data.employee;
                 document.getElementById('modal-emp-name').innerText = emp.name;
                 document.getElementById('modal-emp-role').innerText = emp.position;
                 document.getElementById('modal-base-salary').innerText = formatRp(data.base_salary);
                 document.getElementById('modal-commission').innerText = formatRp(data.commission_amount);
                 document.getElementById('modal-kasbon').innerText = data.kasbon_deduction > 0 ? `-${formatRp(data.kasbon_deduction)}` : "Rp 0";
                 document.getElementById('modal-debt').innerText = data.debt_deduction > 0 ? `-${formatRp(data.debt_deduction)}` : "Rp 0";
                 paintDaily('modal', data);
                 setSlipBonus(data.bonus);
                 document.getElementById('modal-net-salary').innerText = formatRp(data.net_salary);
                 document.getElementById('modal-emp-sign').innerText = emp.name;

                 // Show PPh 21 row if amount present
                 const modalPph21Row = document.getElementById('modal-pph21-row');
                 const modalPph21 = document.getElementById('modal-pph21');
                 if (data.pph21_amount > 0) {
                     modalPph21.innerText = `-${formatRp(data.pph21_amount)}`;
                     modalPph21Row.classList.remove('hidden');
                 } else {
                     modalPph21Row.classList.add('hidden');
                 }

                  // already_paid di-set oleh API preview; Bayar Gaji dimatikan, Cetak Slip tetap aktif
                  const alreadyPaid = !!data.already_paid;
                  const payBtn = document.getElementById('pay-btn');
                  const printBtn = document.getElementById('print-btn');
                  if (alreadyPaid && data.payroll_id && data.paid_at) {
                      const id = String(data.payroll_id).padStart(3, '0');
                      document.getElementById('modal-slip-number').innerText = `No. Slip: SLP/${yearMonth}/${id}`;
                      document.getElementById('modal-slip-date').innerText = `Tanggal: ${fmtTanggal(data.paid_at)}`;
                      // Already paid → can print, cannot pay again
                      payBtn.disabled = true;
                      payBtn.classList.add('opacity-50', 'cursor-not-allowed');
                      printBtn.disabled = false;
                      printBtn.classList.remove('opacity-50', 'cursor-not-allowed');
                      printBtn.classList.add('cursor-pointer');
                  } else {
                      document.getElementById('modal-slip-number').innerText = `No. Slip: SLP/${yearMonth}/---`;
                      document.getElementById('modal-slip-date').innerText = `Tanggal: -`;
                      payBtn.disabled = false;
                      payBtn.classList.remove('opacity-50', 'cursor-not-allowed');
                      printBtn.disabled = true;
                      printBtn.classList.add('opacity-50', 'cursor-not-allowed');
                  }

                  document.getElementById('slip-modal').classList.remove('hidden');
             } catch (err) {
                 showToast('Gagal buka slip: ' + err.message);
             }
         };

        window.closeSlipModal = function() {
            document.getElementById('slip-modal').classList.add('hidden');
        };

        // ========== Bayar Gaji (confirm -> POST) ==========
        window.paySalary = async function() {
            if (!selectedEmployee) return;
            const isHarian = selectedEmpIsHarian(selectedEmployee);
            const month = getPayrollMonth();
            const cutoff = getPayrollCutoffDate();

            // K95h: pilih entitas pembayar (default ABC); saldo kas ditampilkan sebagai peringatan, tidak memblokir
            let payerList = [];
            try { payerList = await (await fetch('/api/entities/bookable?payer=1', { headers: csrfHeaders() })).json(); } catch (e) { payerList = []; }
            const abcPayer = payerList.find(e => e.code === 'ABC');
            const confirmMsg = isHarian
                ? `Gaji pegawai harian s.d. ${fmtTanggal(cutoff)} akan dibayarkan dan tidak dapat dibatalkan.`
                : `Gaji pegawai periode ${month} akan dibayarkan dan tidak dapat dibatalkan.`;
            const pick = await Swal.fire({
                title: 'Bayar Gaji?',
                text: confirmMsg,
                icon: 'warning',
                input: 'select',
                inputOptions: Object.fromEntries(payerList.map(e => [e.id, e.label + ' (kas Rp ' + Math.round(e.cash).toLocaleString('id-ID') + ')'])),
                inputValue: abcPayer ? String(abcPayer.id) : '',
                inputLabel: 'Dibayar dari',
                showCancelButton: true,
                confirmButtonText: 'Bayar',
                cancelButtonText: 'Batal',
                confirmButtonColor: '#ef4444',
            });
            if (!pick.isConfirmed) return;
            const payerEntityId = pick.value === 'auto' ? 'auto' : (pick.value ? parseInt(pick.value, 10) : null); // K97a: auto = Modal Awal otomatis

            try {
                const pph21Switch = document.getElementById('pph21-switch');
                const pph21Input = document.getElementById('pph21-amount');
                const pph21Val = pph21Switch.checked && pph21Input.value ? parseFloat(pph21Input.value) : 0;
                const body = isHarian
                    ? { employee_id: selectedEmployee, cutoff_date: cutoff }
                    : { employee_id: selectedEmployee, month };
                if (pph21Val > 0) body.pph21_amount = pph21Val;
                if (getBonusValue() > 0) body.bonus = getBonusValue();
                if (payerEntityId) body.payer_entity_id = payerEntityId;

                const res = await fetch('/api/payrolls', {
                    method: 'POST',
                    headers: csrfHeaders(),
                    body: JSON.stringify(body)
                });
                const resp = await res.json();
                if (!res.ok) {
                    throw new Error(resp.message || 'Gagal bayar gaji');
                }
                const payroll = resp.data;
                const yearMonth = String(payroll.period_month || month).replace('-', '');
                const id = String(payroll.id).padStart(3, '0');
                lastPaidPayrollId = payroll.id;
                slipCtx = { empId: selectedEmployee, month: payroll.period_month || month, payrollId: payroll.id };
                setSlipPeriod(payroll.period_month || month, isHarian ? payroll.period_start : null, isHarian ? payroll.period_end : null);

                document.getElementById('modal-slip-number').innerText = `No. Slip: SLP/${yearMonth}/${id}`;
                document.getElementById('modal-slip-date').innerText = `Tanggal: ${fmtTanggal(payroll.paid_at)}`;
                // Populate modal breakdown from payroll
                document.getElementById('modal-base-salary').innerText = formatRp(payroll.base_salary);
                document.getElementById('modal-commission').innerText = formatRp(payroll.commission_amount);
                document.getElementById('modal-kasbon').innerText = payroll.kasbon_deduction > 0 ? `-${formatRp(payroll.kasbon_deduction)}` : "Rp 0";
                document.getElementById('modal-debt').innerText = payroll.debt_deduction > 0 ? `-${formatRp(payroll.debt_deduction)}` : "Rp 0";
                paintDaily('modal', payroll);
                setSlipBonus(parseFloat(payroll.bonus));
                document.getElementById('modal-net-salary').innerText = formatRp(payroll.net_salary);
                if (payroll.employee) {
                    document.getElementById('modal-emp-name').innerText = payroll.employee.name;
                    document.getElementById('modal-emp-role').innerText = payroll.employee.position;
                    document.getElementById('modal-emp-sign').innerText = payroll.employee.name;
                }
                // Show PPh 21 row if amount present
                const pph21Row = document.getElementById('modal-pph21-row');
                const pph21Cell = document.getElementById('modal-pph21');
                if (payroll.pph21_amount > 0) {
                    pph21Cell.innerText = `-${formatRp(payroll.pph21_amount)}`;
                    pph21Row.classList.remove('hidden');
                } else {
                    pph21Row.classList.add('hidden');
                }
                document.getElementById('slip-modal').classList.remove('hidden');

                showToast('Gaji berhasil dibayarkan! Silakan cetak slip.');
                if (resp.warning) Swal.fire({ icon: 'warning', title: 'Perhatian', text: resp.warning });
                loadSummary(currentPeriod);
                loadAttendanceCalendar();
                loadPayrollStats();
            } catch (err) {
                showToast('Gagal bayar: ' + err.message);
            }
        };

        // ========== Print Slip (works for already-paid months & rolling harian slips) ==========
        // empIdArg/monthArg/payrollIdArg dipakai untuk cetak ulang dari timeline atau modal; tombol "Cetak Slip" memakai pilihan form.
        window.printSlip = async function(empIdArg, monthArg, payrollIdArg = null) {
            const empId = empIdArg || selectedEmployee;
            if (!empId) return;
            const month = monthArg || getPayrollMonth();
            const targetPayrollId = payrollIdArg ?? (selectedEmpIsHarian(empId) ? lastPaidPayrollId : null);

            try {
                let existing = null;
                if (targetPayrollId) {
                    const oneRes = await fetch(`/api/payrolls/${targetPayrollId}`, { headers: csrfHeaders() });
                    if (!oneRes.ok) {
                        showToast('Gagal memuat data payroll.');
                        return;
                    }
                    existing = await oneRes.json();
                } else {
                    const existingRes = await fetch(`/api/payrolls?employee_id=${empId}&month=${month}`, { headers: csrfHeaders() });
                    if (!existingRes.ok) {
                        showToast('Gagal memuat data payroll.');
                        return;
                    }
                    const existingData = await existingRes.json();
                    existing = existingData.find(p => p.period_month === month);
                }

                if (!existing) {
                    showToast('Payroll tidak ditemukan.');
                    return;
                }
                if (existing.status !== 'paid') {
                    showToast('Slip belum dibayar. Bayar gaji terlebih dahulu.');
                    return;
                }

                // Populate modal from saved payroll
                const payroll = existing;
                const slipMonth = payroll.period_month || month;
                const yearMonth = String(slipMonth).replace('-', '');
                const id = String(payroll.id).padStart(3, '0');
                const isDailySlip = payroll.employee?.salary_scheme === 'harian' || !!payroll.daily_breakdown;

                document.getElementById('modal-slip-number').innerText = `No. Slip: SLP/${yearMonth}/${id}`;
                document.getElementById('modal-slip-date').innerText = `Tanggal: ${fmtTanggal(payroll.paid_at || payroll.created_at)}`;
                setSlipPeriod(slipMonth, isDailySlip ? payroll.period_start : null, isDailySlip ? payroll.period_end : null);
                slipCtx = { empId, month: slipMonth, payrollId: payroll.id };

                document.getElementById('modal-base-salary').innerText = formatRp(payroll.base_salary);
                document.getElementById('modal-commission').innerText = formatRp(payroll.commission_amount);
                document.getElementById('modal-kasbon').innerText = payroll.kasbon_deduction > 0 ? `-${formatRp(payroll.kasbon_deduction)}` : "Rp 0";
                document.getElementById('modal-debt').innerText = payroll.debt_deduction > 0 ? `-${formatRp(payroll.debt_deduction)}` : "Rp 0";
                paintDaily('modal', payroll);
                setSlipBonus(parseFloat(payroll.bonus));
                document.getElementById('modal-net-salary').innerText = formatRp(payroll.net_salary);
                if (payroll.employee) {
                    document.getElementById('modal-emp-name').innerText = payroll.employee.name;
                    document.getElementById('modal-emp-role').innerText = payroll.employee.position;
                    document.getElementById('modal-emp-sign').innerText = payroll.employee.name;
                }

                // Show PPh 21 row if amount present
                const pph21Row = document.getElementById('modal-pph21-row');
                const pph21Cell = document.getElementById('modal-pph21');
                if (payroll.pph21_amount > 0) {
                    pph21Cell.innerText = `-${formatRp(payroll.pph21_amount)}`;
                    pph21Row.classList.remove('hidden');
                } else {
                    pph21Row.classList.add('hidden');
                }

                // Show modal and print
                document.getElementById('slip-modal').classList.remove('hidden');
                showToast('Slip gaji berhasil dicetak!');
                window.print();
            } catch (err) {
                showToast('Gagal cetak slip: ' + err.message);
            }
        };

        // Cetak ulang slip lama dari baris penggajian di timeline (angka tersimpan di payroll, bukan hitung ulang)
        window.reprintPayrollSlip = async function(empId, month, payrollId = null) {
            if (typeof window.closeTimeline === 'function') window.closeTimeline();
            await window.printSlip(empId, month, payrollId);
        };

        async function doPaySalary(empId, month) {
            const res = await fetch('/api/payrolls', {
                method: 'POST',
                headers: csrfHeaders(),
                body: JSON.stringify({ employee_id: empId, month })
            });
            const resp = await res.json();
            if (!res.ok) {
                throw new Error(resp.message || 'Gagal bayar');
            }
            return resp.data;
        }

        // ========== Kasbon (menunggu persetujuan + riwayat) ==========
        async function loadPendingKasbons() {
            const container = document.getElementById('kasbon-pending-list');
            try {
                const empId = document.getElementById('kasbon-filter-emp').value;
                const res = await fetch('/api/kasbons' + (empId ? `?employee_id=${empId}` : ''), { headers: csrfHeaders() });
                if (!res.ok) throw new Error('Gagal memuat kasbon');
                const kasbons = await res.json();
                renderPendingKasbons(kasbons);
            } catch (err) {
                container.innerHTML = '<div class="text-center text-rose-500 text-sm py-6">Gagal memuat kasbon.</div>';
            }
        }
        KasbonActions.onChange = loadPendingKasbons;

        function renderPendingKasbons(kasbons) {
            const container = document.getElementById('kasbon-pending-list');
            if (!kasbons.length) {
                container.innerHTML = '<div class="text-center text-slate-400 text-sm py-6">Belum ada kasbon.</div>';
                return;
            }
            KasbonActions.register(kasbons);
            // yang menunggu persetujuan tampil paling atas
            const sorted = [...kasbons].sort((a, b) => (b.status === 'pending') - (a.status === 'pending'));
            container.innerHTML = sorted.map(k => `
                <div class="p-3 bg-slate-50 rounded-xl border border-slate-100 space-y-2">
                    <div class="flex items-start justify-between gap-2">
                        <div>
                            <div class="font-semibold text-slate-800">${escapeHtml(k.employee?.name || 'Kasbon')} - ${formatRp(k.amount)}</div>
                            <div class="text-[10px] text-slate-500">${fmtTanggal(k.approved_at || k.created_at)} &middot; ${escapeHtml(k.reason || 'Tanpa alasan')}</div>
                        </div>
                        ${KasbonActions.statusBadge(k)}
                    </div>
                    <div class="flex flex-wrap gap-2 justify-end">
                        ${k.status === 'pending' ? `
                        <button onclick="approveKasbon(${k.id})" class="px-3 py-1 max-sm:py-2 bg-emerald-100 text-emerald-700 rounded-lg text-xs font-semibold hover:bg-emerald-200 cursor-pointer">Setujui</button>
                        <button onclick="rejectKasbon(${k.id})" class="px-3 py-1 max-sm:py-2 bg-rose-100 text-rose-700 rounded-lg text-xs font-semibold hover:bg-rose-200 cursor-pointer">Tolak</button>` : ''}
                        ${KasbonActions.buttons(k)}
                    </div>
                </div>
            `).join('');
        }

        async function approveKasbon(id) {
            try {
                const res = await fetch(`/api/kasbons/${id}/approve`, {
                    method: 'POST',
                    headers: csrfHeaders(),
                });
                if (!res.ok) throw new Error('Gagal');
                showToast('Kasbon disetujui!');
                loadPendingKasbons();
            } catch (err) {
                showToast('Gagal setujui kasbon: ' + err.message);
            }
        }

        async function rejectKasbon(id) {
            try {
                const res = await fetch(`/api/kasbons/${id}/reject`, {
                    method: 'POST',
                    headers: csrfHeaders(),
                });
                if (!res.ok) throw new Error('Gagal');
                showToast('Kasbon ditolak!');
                loadPendingKasbons();
            } catch (err) {
                showToast('Gagal tolak kasbon: ' + err.message);
            }
        }

        // ========== Debt List ==========
        async function loadDebts() {
            const container = document.getElementById('debt-list');
            try {
                const res = await fetch('/api/debts?status=active', { headers: csrfHeaders() });
                if (!res.ok) throw new Error('Gagal');
                const debts = await res.json();
                renderDebtList(debts, container);
            } catch (err) {
                container.innerHTML = '<div class="text-center text-rose-500 text-sm py-6">Gagal memuat utang.</div>';
            }
        }

        function renderDebtList(debts, container) {
            if (!debts.length) {
                container.innerHTML = '<div class="text-center text-slate-400 text-sm py-6">Belum ada utang pegawai.</div>';
                return;
            }
            container.innerHTML = debts.map(d => {
                const empName = d.employee?.name || 'Tanpa nama';
                const paid = d.installments?.filter(i => i.status === 'paid').length || 0;
                const total = d.installments?.length || d.installment_count;
                const locked = (d.installments || []).find(i => i.status === 'paid' || i.payroll_id);
                const statusColor = d.status === 'active' ? 'text-amber-600' : d.status === 'paid' ? 'text-emerald-600' : 'text-slate-400';
                return `
                    <div class="border border-slate-100 rounded-xl p-3 hover:bg-slate-50/50 transition-colors cursor-pointer" onclick="openInstallmentModal(${d.id})">
                        <div class="flex justify-between items-start">
                            <div class="flex-1">
                                <div class="font-semibold text-slate-800 text-sm">${empName}</div>
                                <div class="text-[10px] text-slate-400 mt-0.5">${d.description || '-'}</div>
                            </div>
                            <div class="text-right text-xs">
                                <div class="text-slate-500">Pokok</div>
                                <div class="font-bold text-slate-800">${formatRp(d.total_amount)}</div>
                            </div>
                        </div>
                        <div class="flex justify-between items-center mt-2 pt-2 border-t border-slate-50 text-[10px]">
                            <span class="text-slate-400">Cicilan: ${paid}/${total} lunas</span>
                            <span class="font-semibold uppercase ${statusColor}">${d.status}</span>
                        </div>
                        ${locked
                            ? `<div class="mt-2 text-[10px] text-slate-400">Tidak bisa diubah/dihapus: cicilan ke-${locked.installment_number} sudah dibayar/dipotong dari gaji.</div>`
                            : `<div class="mt-2 flex justify-end gap-2">
                                <button type="button" onclick="event.stopPropagation(); openEditDebt(${d.id})" class="px-2.5 py-1 max-sm:py-2 bg-slate-100 text-slate-700 rounded-lg text-xs font-semibold hover:bg-slate-200 cursor-pointer">Ubah</button>
                                <button type="button" onclick="event.stopPropagation(); deleteDebt(${d.id})" class="px-2.5 py-1 max-sm:py-2 bg-rose-100 text-rose-700 rounded-lg text-xs font-semibold hover:bg-rose-200 cursor-pointer">Hapus</button>
                            </div>`}
                    </div>
                `;
            }).join('');
        }

        let editingDebtId = null; // K96c: modal utang dipakai juga untuk Ubah

        async function openCreateDebtModal() {
            editingDebtId = null;
            document.getElementById('debt-modal-title').textContent = 'Buat Utang Pegawai';
            document.getElementById('debt-employee-select').disabled = false;
            ['debt-amount', 'debt-installment-count', 'debt-start-date', 'debt-description'].forEach(id => { document.getElementById(id).value = ''; });
            // Load employees for the select
            const select = document.getElementById('debt-employee-select');
            try {
                const res = await fetch('/api/employees?is_active=1', { headers: csrfHeaders() });
                const employees = await res.json();
                select.innerHTML = '<option value="" disabled selected>Pilih Pegawai...</option>';
                employees.forEach(e => {
                    const opt = document.createElement('option');
                    opt.value = e.id;
                    opt.textContent = `${e.name} (${e.position})`;
                    select.appendChild(opt);
                });
            } catch (err) {
                select.innerHTML = '<option value="" disabled>PGagal memuat</option>';
            }
            document.getElementById('create-debt-modal').classList.remove('hidden');
        }

        function closeCreateDebtModal() {
            document.getElementById('create-debt-modal').classList.add('hidden');
        }

        async function openEditDebt(id) {
            try {
                const res = await fetch(`/api/debts/${id}`, { headers: csrfHeaders() });
                if (!res.ok) throw new Error('Gagal memuat utang');
                const d = await res.json();
                await openCreateDebtModal();
                editingDebtId = id;
                document.getElementById('debt-modal-title').textContent = 'Ubah Utang Pegawai';
                const sel = document.getElementById('debt-employee-select');
                sel.value = d.employee_id;
                sel.disabled = true; // pindah pegawai = hapus lalu buat ulang
                document.getElementById('debt-amount').value = Math.round(d.total_amount);
                document.getElementById('debt-installment-count').value = d.installment_count;
                document.getElementById('debt-start-date').value = String(d.start_date).slice(0, 7);
                document.getElementById('debt-description').value = d.description || '';
            } catch (err) {
                showToast('Gagal membuka utang: ' + err.message);
            }
        }

        async function deleteDebt(id) {
            if (!await SwalConfirm('Hapus Utang Pegawai?', 'Utang dan jadwal cicilannya dihapus, jurnalnya dibalik otomatis.', 'warning', 'Ya, Hapus', true)) return;
            try {
                const res = await fetch(`/api/debts/${id}`, { method: 'DELETE', headers: csrfHeaders() });
                const data = await res.json().catch(() => ({}));
                if (!res.ok) throw new Error(data.message || 'Gagal');
                showToast('Utang pegawai dihapus.');
                loadDebts();
            } catch (err) {
                showToast('Gagal menghapus utang: ' + err.message);
            }
        }

        async function submitCreateDebt() {
            const empId = document.getElementById('debt-employee-select').value;
            const amount = document.getElementById('debt-amount').value;
            const installments = document.getElementById('debt-installment-count').value;
            const startDate = document.getElementById('debt-start-date').value;
            const description = document.getElementById('debt-description').value.trim();

            if (!empId || !amount || !installments || !startDate) return;

            const startDateStr = startDate + '-01';

            try {
                const payload = {
                    total_amount: parseFloat(amount),
                    installment_count: parseInt(installments),
                    description: description || null,
                    start_date: startDateStr,
                };
                if (!editingDebtId) payload.employee_id = parseInt(empId);
                const res = await fetch(editingDebtId ? `/api/debts/${editingDebtId}` : '/api/debts', {
                    method: editingDebtId ? 'PUT' : 'POST',
                    headers: csrfHeaders(),
                    body: JSON.stringify(payload)
                });
                if (!res.ok) {
                    const errData = await res.json();
                    throw new Error(errData.message || Object.values(errData.errors || {}).flat().join(', '));
                }
                showToast(editingDebtId ? 'Utang pegawai diperbarui!' : 'Utang pegawai berhasil dibuat!');
                closeCreateDebtModal();
                loadDebts();
            } catch (err) {
                showToast('Gagal: ' + err.message);
            }
        }

        async function openInstallmentModal(debtId) {
            const modal = document.getElementById('installment-modal');
            const list = document.getElementById('installment-list');
            modal.classList.remove('hidden');
            list.innerHTML = '<div class="text-center text-slate-400 text-sm py-6">Memuat...</div>';

            try {
                const res = await fetch(`/api/debts/${debtId}`, { headers: csrfHeaders() });
                if (!res.ok) throw new Error('Gagal');
                const debt = await res.json();

                document.getElementById('installment-emp-name').textContent = (debt.employee?.name || 'Tanpa nama') + ' — Cicilan Utang';
                document.getElementById('installment-debt-info').textContent = `Utang #${debt.id} • ${formatRp(debt.total_amount)}`;

                const installments = debt.installments || [];
                const paid = installments.filter(i => i.status === 'paid').length;
                const total = installments.length;

                list.innerHTML = `
                    <div class="flex justify-between items-center mb-3 text-xs">
                        <span class="text-slate-400">Lunas: ${paid}/${total} cicilan</span>
                        <span class="font-semibold ${debt.status === 'paid' ? 'text-emerald-600' : debt.status === 'active' ? 'text-amber-600' : 'text-slate-400'}">Status: ${debt.status}</span>
                    </div>
                    <table class="w-full text-xs border-collapse">
                        <thead><tr class="border-b border-slate-100 text-[9px] font-bold text-slate-400 uppercase">
                            <th class="text-left py-2">#</th><th class="text-left py-2">Jatuh Tempo</th><th class="text-right py-2">Jumlah</th><th class="text-center py-2">Status</th><th class="text-left py-2">Lunas</th>
                        </tr></thead>
                        <tbody class="divide-y divide-slate-50 font-medium">
                            ${installments.map(i => `
                                <tr>
                                    <td class="py-2">${i.installment_number}</td>
                                    <td class="py-2">${fmtTanggal(i.due_date)}</td>
                                    <td class="py-2 text-right">${formatRp(i.amount)}</td>
                                    <td class="py-2 text-center">
                                        <span class="px-1.5 py-0.5 rounded text-[9px] font-bold ${i.status === 'paid' ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-700'}">
                                            ${i.status === 'paid' ? 'Lunas' : 'Pending'}
                                        </span>
                                    </td>
                                    <td class="py-2 text-[10px] text-slate-400">${fmtTanggal(i.paid_date)}</td>
                                </tr>
                            `).join('')}
                        </tbody>
                    </table>
                `;
            } catch (err) {
                list.innerHTML = '<div class="text-center text-rose-500 text-sm py-6">Gagal memuat cicilan.</div>';
            }
        }

        function closeInstallmentModal() {
            document.getElementById('installment-modal').classList.add('hidden');
        }

        // ========== Attendance Calendar ==========
        // Tanggal 1, bukan hari ini: setMonth() dari tanggal 29-31 melompati bulan yang lebih pendek.
        let attendanceCurrentMonth = new Date(new Date().setDate(1));
        let attendanceExtras = { kasbons: [], payday: null };
        let attendanceEmployees = {};
        let attendanceMapCache = {};

        async function savePayday() {
            const v = document.getElementById('payday-input').value;
            try {
                const res = await fetch('/api/payroll-payday', { method: 'PUT', headers: csrfHeaders(), body: JSON.stringify({ payroll_day: v ? parseInt(v, 10) : null }) });
                if (!res.ok) throw new Error('Tanggal harus 1 sampai 31');
                showToast(v ? `Tanggal gajian: setiap tanggal ${v}` : 'Tanggal gajian: akhir bulan');
                loadAttendanceCalendar();
            } catch (err) {
                showToast('Gagal menyimpan: ' + err.message);
            }
        }

        async function loadAttendanceEmployees() {
            const select = document.getElementById('attendance-emp-select');
            try {
                const res = await fetch('/api/employees?is_active=1', { headers: csrfHeaders() });
                const employees = await res.json();
                attendanceEmployees = {};
                select.innerHTML = '<option value="">Semua Pegawai</option>';
                employees.forEach(e => {
                    attendanceEmployees[e.id] = e;
                    const opt = document.createElement('option');
                    opt.value = e.id;
                    opt.textContent = `${e.name} (${e.position})`;
                    select.appendChild(opt);
                });
            } catch (err) {
                select.innerHTML = '<option value="">Semua Pegawai</option>';
            }
            select.onchange = () => loadAttendanceCalendar();
        }

        async function loadAttendanceCalendar() {
            const empId = document.getElementById('attendance-emp-select').value;
            const now = attendanceCurrentMonth;
            const monthStr = `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}`;
            const url = empId 
                ? `/api/attendances?month=${monthStr}&employee_id=${empId}`
                : `/api/attendances?month=${monthStr}`;
            try {
                const calUrl = `/api/kasbons/calendar?month=${monthStr}` + (empId ? `&employee_id=${empId}` : '');
                const [res, calRes] = await Promise.all([fetch(url, { headers: csrfHeaders() }), fetch(calUrl, { headers: csrfHeaders() }).catch(() => ({ ok: false }))]);
                if (!res.ok) throw new Error('Gagal');
                const data = await res.json();
                const list = Array.isArray(data) ? data : (data.data || []);
                // K96c: penanda kasbon + tanggal gajian; gagal memuatnya tidak boleh merusak kalender absensi
                attendanceExtras = calRes.ok ? await calRes.json() : { kasbons: [], payday: null };
                const pd = document.getElementById('payday-input');
                if (pd && document.activeElement !== pd) pd.value = attendanceExtras.payday_day || '';

                const map = {};
                list.forEach(a => {
                    const ds = a.date || a.check_in || a.created_at;
                    if (ds) map[ds.split('T')[0]] = a;
                });
                renderAttendanceCalendar(map);
            } catch (e) {
                const grid = document.getElementById('attendance-calendar-days');
                grid.innerHTML = '<div class="text-center text-rose-500 py-6">Gagal memuat absensi.</div>';
            }
        }

        function renderAttendanceCalendar(attendanceMap) {
            const grid = document.getElementById('attendance-calendar-days');
            const label = document.getElementById('calendar-month-year');

            attendanceMapCache = attendanceMap;
            const now = attendanceCurrentMonth;
            const year = now.getFullYear();
            const month = now.getMonth();
            label.textContent = now.toLocaleDateString('id-ID', { month: 'long', year: 'numeric' });

            const firstDay = new Date(year, month, 1);
            const startDay = firstDay.getDay(); // Header dimulai dari MIN (Minggu = 0)
            const daysInMonth = new Date(year, month + 1, 0).getDate();

            let html = '';
            for (let i = 0; i < startDay; i++) {
                html += '<div class="border-b border-slate-50 aspect-square flex items-center justify-center"></div>';
            }

            for (let d = 1; d <= daysInMonth; d++) {
                const dateStr = `${year}-${String(month + 1).padStart(2, '0')}-${String(d).padStart(2, '0')}`;
                const rec = attendanceMap[dateStr];
                let bg = 'bg-white';
                let statusText = '';

                if (rec) {
                    if (rec.status === 'Hadir') {
                        bg = 'bg-emerald-50 text-emerald-700';
                        statusText = 'Ha';
                    } else if (rec.status === 'Izin') {
                        bg = 'bg-amber-50 text-amber-700';
                        statusText = 'Iz';
                    } else if (rec.status === 'Sakit') {
                        bg = 'bg-orange-50 text-orange-700';
                        statusText = 'St';
                    } else if (rec.status === 'Alfa') {
                        bg = 'bg-rose-50 text-rose-700';
                        statusText = 'Al';
                    }
                }

                const today = new Date();
                if (d === today.getDate() && month === today.getMonth() && year === today.getFullYear() && !rec) {
                    bg = 'bg-slate-50 ring-1 ring-emerald-500';
                }

                const kb = (attendanceExtras.kasbons || []).filter(k => k.date === dateStr);
                const isPayday = attendanceExtras.payday === dateStr;
                const kbTotal = kb.reduce((t, k) => t + k.amount, 0);
                const kbTip = kb.map(k => `${k.employee || ''} ${formatRp(k.amount)}`).join('; ');
                const tip = [kb.length ? 'Kasbon: ' + kbTip : '', isPayday ? 'Tanggal gajian' : ''].filter(Boolean).join(' | ');
                const ring = isPayday ? ' ring-2 ring-inset ring-sky-500' : '';
                const dot = kb.length ? `<span class="absolute bottom-0 inset-x-0 flex items-center justify-center gap-0.5 text-[7px] leading-none pb-0.5 font-bold text-rose-600"><span class="w-1.5 h-1.5 rounded-full bg-rose-500"></span>${kbTotal >= 1000 ? Math.round(kbTotal / 1000) + 'rb' : kbTotal}</span>` : '';
                html += `<div class="${bg}${ring} border-b border-slate-50 aspect-square flex items-center justify-center cursor-pointer transition-colors relative" ${tip ? `title="${escapeHtml(tip)}"` : ''} ${document.getElementById('attendance-emp-select').value ? `onclick="editAttendanceDay('${dateStr}')"` : (tip ? 'onclick="showToast(this.title)"' : '')}><span class="absolute top-0.5 text-[7px]">${statusText}</span>${isPayday ? '<span class="absolute top-0.5 right-1 text-[7px] font-bold text-sky-600">Gaji</span>' : ''}<span class="${kb.length ? '-mt-1.5' : 'self-end pb-0.5'}">${d}</span>${dot}</div>`;
            }

            grid.innerHTML = html;
        }

        // K105d: ubah/hapus absensi satu pegawai dari kalender (pilih pegawai dulu); pegawai harian: uang makan + gaji Minggu.
        window.editAttendanceDay = async function(dateStr) {
            const empId = document.getElementById('attendance-emp-select').value;
            const emp = attendanceEmployees[empId];
            if (!emp) return;
            const rec = attendanceMapCache[dateStr];
            const harian = emp.salary_scheme === 'harian';
            const locked = harian && !!(rec && rec.payroll_id);
            const sunday = new Date(dateStr + 'T00:00:00').getDay() === 0;
            const f = 'w-full px-3 py-2 border border-slate-200 rounded-xl text-sm text-slate-700 mt-1';
            const lockNote = locked
                ? `<div class="p-2.5 bg-amber-50 border border-amber-200 rounded-xl text-amber-800 font-semibold">Absensi tanggal ini sudah masuk Slip Gaji #${rec.payroll_id} dan terkunci (tidak dapat diubah atau dihapus).</div>`
                : '';
            const r = await Swal.fire({
                title: escapeHtml(emp.name) + ' - ' + fmtTanggal(dateStr),
                html: `<div class="text-left space-y-3 text-xs">${lockNote}
                    <label class="block font-semibold text-slate-500">Status
                        <select id="sw-att-status" class="${f}" ${locked ? 'disabled' : ''}>${['Hadir', 'Izin', 'Sakit', 'Alfa'].map(x => `<option>${x}</option>`).join('')}</select></label>
                    ${harian ? `<label id="sw-att-meal-wrap" class="flex items-center gap-2 font-semibold text-slate-600"><input type="checkbox" id="sw-att-meal" ${locked ? 'disabled' : ''}> Ambil uang makan (${formatRp(emp.meal_allowance)}, dipotong saat gajian)</label>` : ''}
                    ${harian && sunday ? `<label id="sw-att-sun-wrap" class="block font-semibold text-slate-500">Gaji Minggu
                        <select id="sw-att-sun" class="${f}" ${locked ? 'disabled' : ''}><option value="rekap">Masuk rekap (dibayar saat gajian)</option><option value="tunai">Dibayar tunai hari ini</option></select></label>` : ''}
                </div>`,
                showConfirmButton: !locked,
                showCancelButton: true,
                showDenyButton: !!rec && !locked,
                denyButtonText: 'Hapus Absensi',
                confirmButtonText: 'Simpan',
                cancelButtonText: locked ? 'Tutup' : 'Batal',
                confirmButtonColor: '#12A26A',
                didOpen: () => {
                    const st = document.getElementById('sw-att-status');
                    st.value = rec ? rec.status : 'Hadir';
                    const sync = () => ['sw-att-meal-wrap', 'sw-att-sun-wrap'].forEach(id => {
                        const el = document.getElementById(id);
                        if (el) el.style.display = st.value === 'Hadir' ? '' : 'none';
                    });
                    st.onchange = sync;
                    sync();
                    if (rec && document.getElementById('sw-att-meal')) document.getElementById('sw-att-meal').checked = !!rec.meal_taken;
                    if (rec && rec.sunday_pay_mode && document.getElementById('sw-att-sun')) document.getElementById('sw-att-sun').value = rec.sunday_pay_mode;
                },
                preConfirm: () => {
                    const body = { employee_id: parseInt(empId), date: dateStr, status: document.getElementById('sw-att-status').value };
                    if (harian && body.status === 'Hadir') {
                        body.meal_taken = document.getElementById('sw-att-meal').checked;
                        if (sunday) body.sunday_pay_mode = document.getElementById('sw-att-sun').value;
                    }
                    return body;
                },
            });
            if (!r.isConfirmed && !r.isDenied) return;
            try {
                const res = r.isDenied
                    ? await fetch(`/api/attendances/${rec.id}`, { method: 'DELETE', headers: csrfHeaders() })
                    : await fetch('/api/attendances', { method: 'POST', headers: csrfHeaders(), body: JSON.stringify(r.value) });
                const data = await res.json();
                if (!res.ok) throw new Error(data.message || Object.values(data.errors || {}).flat().join(', '));
                showToast(r.isDenied ? 'Absensi dihapus.' : 'Absensi disimpan.');
                loadAttendanceCalendar();
                loadSummary(currentPeriod);
            } catch (err) {
                showToast('Gagal: ' + err.message);
            }
        };

        document.getElementById('calendar-prev').addEventListener('click', () => {
            attendanceCurrentMonth.setMonth(attendanceCurrentMonth.getMonth() - 1);
            loadAttendanceCalendar();
        });

        document.getElementById('calendar-next').addEventListener('click', () => {
            attendanceCurrentMonth.setMonth(attendanceCurrentMonth.getMonth() + 1);
            loadAttendanceCalendar();
        });

        // ========== Init ==========
        document.addEventListener('DOMContentLoaded', () => {
            loadSummary('monthly');
            loadUsersForLink();
            loadPendingKasbons();
            loadDebts();
            loadAttendanceEmployees();
            loadAttendanceCalendar();
        });
    </script>
    @include('partials.footer-scripts')
</body>
</html>
