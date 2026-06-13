@include('partials.head', ['title' => 'Pegawai & Payroll - Bengkel Pro', 'allowedRoles' => ['admin']])

<body class="h-full bg-slate-50 flex overflow-hidden">

    <!-- LEFT SIDEBAR -->
    @include('partials.sidebar-admin', ['active' => 'pegawai'])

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
                    <p class="text-slate-500 text-sm mt-1">Daftar staf, rekap absensi, tracking kasbon, dan kalkulasi payroll bulanan.</p>
                </div>
            </div>

            <!-- Main Layout Grid -->
            <div class="grid grid-cols-1 xl:grid-cols-3 gap-8 items-start">
                
                <!-- Left Section: Employee List & CRUD (Col Span 2) -->
                <div class="xl:col-span-2 space-y-6">
                    <div class="bg-white border border-slate-100 rounded-3xl p-6 shadow-sm">
                        <div class="flex justify-between items-center mb-6">
                            <h3 class="text-lg font-bold text-slate-800">Daftar Staf Bengkel</h3>
                            <!-- Form Toggle button -->
                            <button onclick="toggleEmployeeForm()" class="bg-[#12A26A] hover:bg-[#0e7d51] text-white font-bold py-2 px-4 rounded-xl text-xs flex items-center gap-1.5 transition-all cursor-pointer">
                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" class="w-4 h-4">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
                                </svg>
                                <span>Tambah Pegawai</span>
                            </button>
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
                                        <option value="Montir Utama">Montir Utama (Tier 1)</option>
                                        <option value="Montir Biasa">Montir Roda Dua (Tier 2)</option>
                                        <option value="Asisten Montir">Asisten Montir (Tier 3)</option>
                                        <option value="Kasir">Kasir / Frontdesk</option>
                                        <option value="Staf Gudang">Staf Gudang</option>
                                    </select>
                                </div>
                                <div>
                                    <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-1">Gaji Pokok (Rp)</label>
                                    <input type="number" id="emp-salary" placeholder="Contoh: 3000000" min="100000" required class="w-full px-3 py-2 bg-white border border-slate-200 rounded-xl text-sm focus:outline-none focus:border-emerald-600">
                                </div>
                                <div>
                                    <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-1">Komisi Jasa (%)</label>
                                    <input type="number" id="emp-commission" placeholder="Contoh: 10" min="0" max="50" required class="w-full px-3 py-2 bg-white border border-slate-200 rounded-xl text-sm focus:outline-none focus:border-emerald-600">
                                </div>
                                <div class="sm:col-span-2 flex justify-end gap-2 mt-2">
                                    <button type="button" onclick="toggleEmployeeForm()" class="px-4 py-1.5 border border-slate-200 rounded-lg text-xs font-semibold text-slate-500">Batal</button>
                                    <button type="submit" class="bg-[#12A26A] text-white px-4 py-1.5 rounded-lg text-xs font-bold shadow">Simpan</button>
                                </div>
                            </form>
                        </div>

                        <!-- Employees Directory Table -->
                        <div class="overflow-x-auto">
                            <table class="w-full border-collapse text-left text-sm text-slate-600">
                                <thead>
                                    <tr class="bg-slate-50/50 border-b border-slate-100 text-[10px] font-bold text-slate-400 tracking-wider uppercase select-none">
                                        <th class="px-4 py-3">Nama Staf</th>
                                        <th class="px-4 py-3">Jabatan</th>
                                        <th class="px-4 py-3 text-right">Gaji Pokok</th>
                                        <th class="px-4 py-3 text-center">Komisi</th>
                                        <th class="px-4 py-3 text-center">Kasbon Aktif</th>
                                        <th class="px-4 py-3 text-center">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody id="employee-table-body" class="divide-y divide-slate-50 font-medium">
                                    <!-- Andi -->
                                    <tr class="hover:bg-slate-50/30 transition-colors" data-emp-id="andi">
                                        <td class="px-4 py-4 text-slate-800 font-semibold">Andi Pratama</td>
                                        <td class="px-4 py-4 text-slate-500 font-normal">Montir Utama (Tier 1)</td>
                                        <td class="px-4 py-4 text-right text-slate-800">Rp 3.500.000</td>
                                        <td class="px-4 py-4 text-center text-emerald-600 font-bold">15%</td>
                                        <td class="px-4 py-4 text-center text-rose-600 font-bold" data-kasbon-val="70000">Rp 70.000</td>
                                        <td class="px-4 py-4 text-center text-xs">
                                            <button onclick="deleteEmployee('andi')" class="text-rose-600 hover:text-rose-800 hover:underline">Hapus</button>
                                        </td>
                                    </tr>
                                    <!-- Budi -->
                                    <tr class="hover:bg-slate-50/30 transition-colors" data-emp-id="budi">
                                        <td class="px-4 py-4 text-slate-800 font-semibold">Budi Setiawan</td>
                                        <td class="px-4 py-4 text-slate-500 font-normal">Montir Roda Dua (Tier 2)</td>
                                        <td class="px-4 py-4 text-right text-slate-800">Rp 3.000.000</td>
                                        <td class="px-4 py-4 text-center text-emerald-600 font-bold">10%</td>
                                        <td class="px-4 py-4 text-center text-slate-400 font-normal" data-kasbon-val="0">-</td>
                                        <td class="px-4 py-4 text-center text-xs">
                                            <button onclick="deleteEmployee('budi')" class="text-rose-600 hover:text-rose-800 hover:underline">Hapus</button>
                                        </td>
                                    </tr>
                                    <!-- Ceci -->
                                    <tr class="hover:bg-slate-50/30 transition-colors" data-emp-id="ceci">
                                        <td class="px-4 py-4 text-slate-800 font-semibold">Ceci Lestari</td>
                                        <td class="px-4 py-4 text-slate-500 font-normal">Montir Kelistrikan (Tier 2)</td>
                                        <td class="px-4 py-4 text-right text-slate-800">Rp 3.200.000</td>
                                        <td class="px-4 py-4 text-center text-emerald-600 font-bold">10%</td>
                                        <td class="px-4 py-4 text-center text-slate-400 font-normal" data-kasbon-val="0">-</td>
                                        <td class="px-4 py-4 text-center text-xs">
                                            <button onclick="deleteEmployee('ceci')" class="text-rose-600 hover:text-rose-800 hover:underline">Hapus</button>
                                        </td>
                                    </tr>
                                    <!-- Doni -->
                                    <tr class="hover:bg-slate-50/30 transition-colors" data-emp-id="doni">
                                        <td class="px-4 py-4 text-slate-800 font-semibold">Doni Nugroho</td>
                                        <td class="px-4 py-4 text-slate-500 font-normal">Asisten Montir (Tier 3)</td>
                                        <td class="px-4 py-4 text-right text-slate-800">Rp 2.200.000</td>
                                        <td class="px-4 py-4 text-center text-emerald-600 font-bold">5%</td>
                                        <td class="px-4 py-4 text-center text-rose-600 font-bold" data-kasbon-val="50000">Rp 50.000</td>
                                        <td class="px-4 py-4 text-center text-xs">
                                            <button onclick="deleteEmployee('doni')" class="text-rose-600 hover:text-rose-800 hover:underline">Hapus</button>
                                        </td>
                                    </tr>
                                    <!-- Eko -->
                                    <tr class="hover:bg-slate-50/30 transition-colors" data-emp-id="eko">
                                        <td class="px-4 py-4 text-slate-800 font-semibold">Eko Prasetyo</td>
                                        <td class="px-4 py-4 text-slate-500 font-normal">Asisten Montir (Tier 3)</td>
                                        <td class="px-4 py-4 text-right text-slate-800">Rp 2.200.000</td>
                                        <td class="px-4 py-4 text-center text-emerald-600 font-bold">5%</td>
                                        <td class="px-4 py-4 text-center text-slate-400 font-normal" data-kasbon-val="0">-</td>
                                        <td class="px-4 py-4 text-center text-xs">
                                            <button onclick="deleteEmployee('eko')" class="text-rose-600 hover:text-rose-800 hover:underline">Hapus</button>
                                        </td>
                                    </tr>
                                    <!-- Slamet -->
                                    <tr class="hover:bg-slate-50/30 transition-colors" data-emp-id="slamet">
                                        <td class="px-4 py-4 text-slate-800 font-semibold">Slamet Riadi</td>
                                        <td class="px-4 py-4 text-slate-500 font-normal">Staf Gudang</td>
                                        <td class="px-4 py-4 text-right text-slate-800">Rp 2.800.000</td>
                                        <td class="px-4 py-4 text-center text-slate-400">-</td>
                                        <td class="px-4 py-4 text-center text-slate-400 font-normal" data-kasbon-val="0">-</td>
                                        <td class="px-4 py-4 text-center text-xs">
                                            <button onclick="deleteEmployee('slamet')" class="text-rose-600 hover:text-rose-800 hover:underline">Hapus</button>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <!-- Right Section: Interactive Payroll Calculator -->
                <div class="space-y-6">
                    <div class="bg-white border border-slate-100 rounded-3xl p-6 shadow-sm">
                        <h3 class="text-lg font-bold text-slate-800 mb-2">Kalkulator Gaji Bulanan</h3>
                        <p class="text-slate-400 text-xs mb-6">Hitung gaji bersih bulanan dengan komisi servis dan potongan kasbon otomatis.</p>
                        
                        <div class="space-y-4">
                            <!-- Select Staf -->
                            <div>
                                <label for="payroll-emp-select" class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Pilih Pegawai</label>
                                <select id="payroll-emp-select" onchange="loadPayrollStats()" required class="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-slate-700 text-sm focus:outline-none focus:border-emerald-600 focus:bg-white transition-all">
                                    <option value="" disabled selected>Pilih Pegawai...</option>
                                    <option value="Andi Pratama">Andi Pratama (Montir Utama)</option>
                                    <option value="Budi Setiawan">Budi Setiawan (Montir Biasa)</option>
                                    <option value="Ceci Lestari">Ceci Lestari (Montir Biasa)</option>
                                    <option value="Doni Nugroho">Doni Nugroho (Asisten)</option>
                                    <option value="Eko Prasetyo">Eko Prasetyo (Asisten)</option>
                                    <option value="Slamet Riadi">Slamet Riadi (Staf Gudang)</option>
                                </select>
                            </div>

                            <!-- Periode -->
                            <div>
                                <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Periode Bulan</label>
                                <select class="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-slate-700 text-sm focus:outline-none focus:border-emerald-600 focus:bg-white transition-all">
                                    <option value="Mei 2026">Mei 2026</option>
                                    <option value="April 2026">April 2026</option>
                                </select>
                            </div>

                            <!-- Breakdown Card -->
                            <div class="p-4 bg-slate-50/60 border border-slate-100 rounded-2xl space-y-3 text-xs">
                                <div class="flex justify-between">
                                    <span class="text-slate-400 font-semibold">Gaji Pokok:</span>
                                    <span id="calc-base" class="text-slate-800 font-bold">Rp 0</span>
                                </div>
                                <div class="flex justify-between">
                                    <span class="text-slate-400 font-semibold">Komisi Servis (Mock):</span>
                                    <span id="calc-commission" class="text-emerald-600 font-bold">Rp 0</span>
                                </div>
                                <div class="flex justify-between">
                                    <span class="text-slate-400 font-semibold">Potongan Kasbon:</span>
                                    <span id="calc-kasbon" class="text-rose-500 font-bold">-Rp 0</span>
                                </div>
                                <div class="border-t border-slate-200 pt-3 flex justify-between text-sm font-extrabold">
                                    <span class="text-slate-700">Gaji Bersih:</span>
                                    <span id="calc-net" class="text-[#12A26A]">Rp 0</span>
                                </div>
                            </div>

                            <!-- Process payment button -->
                            <button id="pay-btn" onclick="openSlipModal()" disabled class="w-full bg-[#006341] opacity-50 cursor-not-allowed text-white font-bold py-3 px-4 rounded-xl flex items-center justify-center gap-1.5 transition-all shadow-md shadow-emerald-700/10 text-sm">
                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-5 h-5">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M6.72 13.829c-.24.03-.48.062-.72.096m.72-.096a42.415 42.415 0 0 1 10.56 0m-10.56 0L6.34 18m10.94-4.171c.24.03.48.062.72.096m-.72-.096a42.415 42.415 0 0 0-10.56 0m10.56 0L17.66 18m0 0a2.25 2.25 0 0 1-2.25 2.25H8.59A2.25 2.25 0 0 1 6.34 18M12 9.75v3.75m0 0v3.75m0-3.75h3.75m-3.75 0H8.25" />
                                </svg>
                                <span>Bayar Gaji & Cetak Slip</span>
                            </button>
                        </div>
                    </div>
                </div>

            </div>
        </div>
    </main>

    <!-- PREMIUM SALARY SLIP MODAL (HIDDEN BY DEFAULT) -->
    <div id="slip-modal" class="hidden fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-sm flex items-center justify-center p-4">
        <div class="bg-white w-full max-w-lg rounded-[2rem] shadow-2xl overflow-hidden border border-slate-100 flex flex-col scale-95 transition-all duration-300">
            <!-- Modal Header -->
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

            <!-- Slip content (Printable area) -->
            <div class="p-8 space-y-6 font-sans text-slate-700 flex-1 overflow-y-auto">
                <div class="border border-slate-200/80 rounded-2xl p-6 bg-slate-50/50 space-y-6">
                    <!-- Brand & Date -->
                    <div class="flex justify-between items-start border-b border-dashed border-slate-300 pb-4">
                        <div>
                            <h2 class="text-base font-extrabold text-slate-800 tracking-tight">BENGKEL PRO ERP</h2>
                            <span class="text-[9px] font-bold text-[#12A26A] bg-emerald-50 px-2 py-0.5 rounded border border-emerald-100/50 uppercase block w-fit mt-1">Lunas / Terbayar</span>
                        </div>
                        <div class="text-right text-xs text-slate-500">
                            <div class="font-bold">No. Slip: SLP/202605/004</div>
                            <div>Tanggal: 25 Mei 2026</div>
                        </div>
                    </div>

                    <!-- Employee Details -->
                    <div class="grid grid-cols-2 gap-4 text-xs">
                        <div>
                            <span class="text-slate-400 block font-semibold">NAMA PEGAWAI</span>
                            <span id="modal-emp-name" class="text-slate-800 font-bold block mt-0.5">Andi Pratama</span>
                        </div>
                        <div>
                            <span class="text-slate-400 block font-semibold">JABATAN</span>
                            <span id="modal-emp-role" class="text-slate-800 font-bold block mt-0.5">Montir Utama</span>
                        </div>
                        <div>
                            <span class="text-slate-400 block font-semibold">PERIODE BULAN</span>
                            <span class="text-slate-800 font-bold block mt-0.5">Mei 2026</span>
                        </div>
                        <div>
                            <span class="text-slate-400 block font-semibold">METODE PEMBAYARAN</span>
                            <span class="text-slate-800 font-bold block mt-0.5">Transfer Bank (BCA)</span>
                        </div>
                    </div>

                    <!-- Earnings breakdown -->
                    <div class="space-y-2 border-t border-slate-200 pt-4 text-xs">
                        <div class="flex justify-between font-bold text-slate-800 mb-1">
                            <span>Keterangan Pendapatan</span>
                            <span>Jumlah (Rp)</span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-slate-500">Gaji Pokok (Base Salary)</span>
                            <span id="modal-base-salary" class="text-slate-700 font-bold">Rp 3.500.000</span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-slate-500">Komisi Servis & Jasa (18 Pekerjaan)</span>
                            <span id="modal-commission" class="text-emerald-600 font-bold">Rp 500.000</span>
                        </div>
                    </div>

                    <!-- Deductions breakdown -->
                    <div class="space-y-2 border-t border-slate-200 pt-4 text-xs">
                        <div class="flex justify-between font-bold text-slate-800 mb-1">
                            <span>Keterangan Potongan</span>
                            <span>Jumlah (Rp)</span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-slate-500">Potongan Pelunasan Kasbon</span>
                            <span id="modal-kasbon" class="text-rose-500 font-bold">-Rp 70.000</span>
                        </div>
                    </div>

                    <!-- Net total -->
                    <div class="border-t border-slate-300 pt-4 flex justify-between items-baseline">
                        <span class="text-xs font-bold text-slate-700">GAJI BERSIH (NET SALARY)</span>
                        <span id="modal-net-salary" class="text-lg font-extrabold text-[#12A26A] tracking-tight">Rp 3.930.000</span>
                    </div>
                </div>

                <!-- Signatures -->
                <div class="grid grid-cols-2 gap-8 text-center text-[10px] text-slate-500 pt-4">
                    <div class="space-y-12">
                        <span>Penerima,</span>
                        <div class="font-bold text-slate-800 underline uppercase" id="modal-emp-sign">Andi Pratama</div>
                    </div>
                    <div class="space-y-12">
                        <span>Super Admin / Owner,</span>
                        <div class="font-bold text-slate-800 underline uppercase">Budi Santoso</div>
                    </div>
                </div>
            </div>

            <!-- Modal Actions -->
            <div class="px-8 py-6 border-t border-slate-100 bg-slate-50/50 flex justify-end gap-3">
                <button onclick="closeSlipModal()" class="px-5 py-2 hover:bg-slate-100 text-slate-600 rounded-xl text-xs font-bold transition-all cursor-pointer">
                    Tutup
                </button>
                <button onclick="printSlip()" class="bg-[#006341] hover:bg-[#005034] text-white font-bold py-2 px-6 rounded-xl flex items-center gap-1.5 transition-all shadow-md text-xs cursor-pointer">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-4 h-4">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6.72 13.829c-.24.03-.48.062-.72.096m.72-.096a42.415 42.415 0 0 1 10.56 0m-10.56 0L6.34 18m10.94-4.171c.24.03.48.062.72.096m-.72-.096a42.415 42.415 0 0 0-10.56 0m10.56 0L17.66 18m0 0a2.25 2.25 0 0 1-2.25 2.25H8.59A2.25 2.25 0 0 1 6.34 18M12 9.75v3.75m0 0v3.75m0-3.75h3.75m-3.75 0H8.25" />
                    </svg>
                    <span>Cetak Slip Gaji</span>
                </button>
            </div>
        </div>
    </div>

    <!-- JS Logic for CRUD and Calculations -->
    <script>
        // Employee database mock
        const employees = {
            "Andi Pratama": { base: 3500000, commRate: 0.15, commVal: 500000, kasbon: 70000, role: "Montir Utama" },
            "Budi Setiawan": { base: 3000000, commRate: 0.10, commVal: 350000, kasbon: 0, role: "Montir Biasa" },
            "Ceci Lestari": { base: 3200000, commRate: 0.10, commVal: 400000, kasbon: 0, role: "Montir Biasa" },
            "Doni Nugroho": { base: 2200000, commRate: 0.05, commVal: 180000, kasbon: 50000, role: "Asisten Montir" },
            "Eko Prasetyo": { base: 2200000, commRate: 0.05, commVal: 150000, kasbon: 0, role: "Asisten Montir" },
            "Slamet Riadi": { base: 2800000, commRate: 0, commVal: 0, kasbon: 0, role: "Staf Gudang" }
        };

        let selectedEmployee = "";

        function toggleEmployeeForm() {
            const card = document.getElementById('add-employee-card');
            card.classList.toggle('hidden');
        }

        function addEmployee(e) {
            e.preventDefault();
            const name = document.getElementById('emp-name').value;
            const role = document.getElementById('emp-role').value;
            const salary = parseInt(document.getElementById('emp-salary').value);
            const commission = parseInt(document.getElementById('emp-commission').value);

            if (!name || isNaN(salary) || isNaN(commission)) return;

            // Formatter Rp
            const formattedSalary = new Intl.NumberFormat('id-ID', {
                style: 'currency',
                currency: 'IDR',
                minimumFractionDigits: 0
            }).format(salary).replace(/,00$/, '').replace('IDR', 'Rp');

            // Generate clean ID
            const newId = name.toLowerCase().replace(/[^a-z]/g, '');

            // Store in mock db
            employees[name] = { base: salary, commRate: commission / 100, commVal: 0, kasbon: 0, role: role };

            // Append row
            const tbody = document.getElementById('employee-table-body');
            const newRow = document.createElement('tr');
            newRow.className = "hover:bg-slate-50/30 transition-colors animate-pulse";
            newRow.setAttribute('data-emp-id', newId);
            newRow.innerHTML = `
                <td class="px-4 py-4 text-slate-800 font-semibold">${name}</td>
                <td class="px-4 py-4 text-slate-500 font-normal">${role}</td>
                <td class="px-4 py-4 text-right text-slate-800">${formattedSalary}</td>
                <td class="px-4 py-4 text-center text-emerald-600 font-bold">${commission}%</td>
                <td class="px-4 py-4 text-center text-slate-400 font-normal">-</td>
                <td class="px-4 py-4 text-center text-xs">
                    <button onclick="deleteEmployee('${newId}')" class="text-rose-600 hover:text-rose-800 hover:underline">Hapus</button>
                </td>
            `;
            tbody.appendChild(newRow);

            // Add option to calculator select
            const select = document.getElementById('payroll-emp-select');
            const option = document.createElement('option');
            option.value = name;
            option.text = `${name} (${role === 'Kasir' ? 'Kasir' : 'Staf'})`;
            select.appendChild(option);

            // Toast
            showToast(`Pegawai ${name} berhasil ditambahkan!`);

            // Clear & Hide Form
            document.getElementById('emp-name').value = "";
            document.getElementById('emp-salary').value = "";
            document.getElementById('emp-commission').value = "";
            toggleEmployeeForm();
        }

        function deleteEmployee(empId) {
            const row = document.querySelector(`[data-emp-id="${empId}"]`);
            if (row) {
                const name = row.querySelector('td').innerText;
                row.remove();
                
                // Remove from option list
                const select = document.getElementById('payroll-emp-select');
                for (let i=0; i<select.options.length; i++) {
                    if (select.options[i].value === name) {
                        select.remove(i);
                        break;
                    }
                }

                // Delete from db
                delete employees[name];

                showToast(`Staf ${name} berhasil dihapus.`);
            }
        }

        function loadPayrollStats() {
            selectedEmployee = document.getElementById('payroll-emp-select').value;
            const payBtn = document.getElementById('pay-btn');

            if (!selectedEmployee) {
                payBtn.disabled = true;
                payBtn.className = "w-full bg-[#006341] opacity-50 cursor-not-allowed text-white font-bold py-3 px-4 rounded-xl flex items-center justify-center gap-1.5 transition-all text-sm";
                return;
            }

            const data = employees[selectedEmployee];
            const netSalary = data.base + data.commVal - data.kasbon;

            // Formatter helper
            const formatRp = val => new Intl.NumberFormat('id-ID', {
                style: 'currency', currency: 'IDR', minimumFractionDigits: 0
            }).format(val).replace(/,00$/, '').replace('IDR', 'Rp');

            document.getElementById('calc-base').innerText = formatRp(data.base);
            document.getElementById('calc-commission').innerText = formatRp(data.commVal);
            document.getElementById('calc-kasbon').innerText = data.kasbon > 0 ? `-${formatRp(data.kasbon)}` : "Rp 0";
            document.getElementById('calc-net').innerText = formatRp(netSalary);

            // Enable pay button
            payBtn.disabled = false;
            payBtn.className = "w-full bg-[#006341] hover:bg-[#005034] text-white font-bold py-3 px-4 rounded-xl flex items-center justify-center gap-1.5 transition-all shadow-md shadow-emerald-700/10 text-sm cursor-pointer";
        }

        function openSlipModal() {
            const data = employees[selectedEmployee];
            const netSalary = data.base + data.commVal - data.kasbon;

            const formatRp = val => new Intl.NumberFormat('id-ID', {
                style: 'currency', currency: 'IDR', minimumFractionDigits: 0
            }).format(val).replace(/,00$/, '').replace('IDR', 'Rp');

            // Populate slip details
            document.getElementById('modal-emp-name').innerText = selectedEmployee;
            document.getElementById('modal-emp-role').innerText = data.role;
            document.getElementById('modal-base-salary').innerText = formatRp(data.base);
            document.getElementById('modal-commission').innerText = formatRp(data.commVal);
            document.getElementById('modal-kasbon').innerText = data.kasbon > 0 ? `-${formatRp(data.kasbon)}` : "Rp 0";
            document.getElementById('modal-net-salary').innerText = formatRp(netSalary);
            document.getElementById('modal-emp-sign').innerText = selectedEmployee;

            // Show modal
            const modal = document.getElementById('slip-modal');
            modal.classList.remove('hidden');
        }

        function closeSlipModal() {
            const modal = document.getElementById('slip-modal');
            modal.classList.add('hidden');
        }

        function printSlip() {
            // Mock printing action
            showToast(`Slip gaji ${selectedEmployee} berhasil dicetak!`);
            
            // Set kasbon to 0 in UI table
            const row = document.querySelector(`[data-emp-id="${selectedEmployee.toLowerCase().split(' ')[0]}"]`);
            if (row) {
                const kasbonCell = row.querySelector('[data-kasbon-val]');
                if (kasbonCell) {
                    kasbonCell.innerText = "-";
                    kasbonCell.className = "px-4 py-4 text-center text-slate-400 font-normal";
                    kasbonCell.setAttribute('data-kasbon-val', '0');
                }
            }

            // Set kasbon to 0 in local db
            employees[selectedEmployee].kasbon = 0;

            // Reload calculator stats
            loadPayrollStats();
            
            // Close modal
            closeSlipModal();
        }
    </script>
    @include('partials.footer-scripts')
</body>
</html>
