@include('partials.head', ['title' => 'Stock Opname - Bengkel Pro', 'allowedRoles' => ['admin', 'gudang']])
<body class="h-full bg-slate-50 flex overflow-hidden">

    <!-- LEFT SIDEBAR -->
    @include('partials.sidebar-warehouse', ['active' => 'stock-opname'])

    <!-- MAIN CONTENT AREA -->
    <main class="flex-1 flex flex-col min-w-0 overflow-y-auto">
        <!-- Top Bar Header -->
        @include('partials.header-warehouse', ['title' => 'Stock Opname (Penyesuaian Stok)'])

        <!-- Content Body -->
        <div class="p-8 space-y-6">
            
            <!-- Filter Bar Card -->
            <div class="bg-white border border-slate-100 rounded-3xl p-6 shadow-[0_4px_20px_rgba(15,23,42,0.02)] flex flex-col md:flex-row gap-6 items-end justify-between">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-6 flex-1 w-full text-left">
                    <!-- 1. Pilih Lokasi Rak -->
                    <div>
                        <label class="block text-[10px] font-extrabold text-slate-400 uppercase tracking-wider mb-2">Lokasi Rak Target</label>
                        <div class="relative">
                            <select id="rak_filter" class="w-full bg-white border border-slate-200 rounded-xl px-4 py-3 text-xs font-semibold text-slate-700 focus:outline-none focus:border-emerald-600 appearance-none cursor-pointer">
                                <option value="Semua Rak">Semua Lokasi Rak</option>
                                <option value="Rak A-1">Rak A-1</option>
                                <option value="Rak A-2">Rak A-2</option>
                                <option value="Rak B-1">Rak B-1</option>
                                <option value="Rak B-3">Rak B-3</option>
                            </select>
                            <span class="absolute right-4 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none">
                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" class="w-4 h-4">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="m19.5 8.25-7.5 7.5-7.5-7.5" />
                                </svg>
                            </span>
                        </div>
                    </div>

                    <!-- 2. Tanggal Opname -->
                    <div>
                        <label class="block text-[10px] font-extrabold text-slate-400 uppercase tracking-wider mb-2">Tanggal Opname</label>
                        <input type="text" value="25 Mei 2026" readonly
                            class="w-full bg-[#EFF2F6] border-0 rounded-xl px-4 py-3 text-sm font-extrabold text-slate-500">
                    </div>
                </div>

                <!-- Print Sheet Button -->
                <button type="button" class="w-full md:w-auto px-6 py-3 border border-slate-200 hover:bg-slate-50 rounded-xl font-bold text-xs text-slate-650 transition-all flex items-center justify-center gap-1.5">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-4.5 h-4.5">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6.72 13.829c-.24.03-.48.062-.72.096m.72-.096a42.415 42.415 0 0 1 10.56 0m-10.56 0L6.34 18m10.94-4.171c.24.03.48.062.72.096m-.72-.096L17.66 18m0 0 .229 2.523a1.125 1.125 0 0 1-1.12 1.227H7.231c-.617 0-1.11-.497-1.12-1.115L6.34 18m11.32 0-1.07-9.171c-.1-.855-.87-1.48-1.73-1.48H9.122c-.86 0-1.63.625-1.73 1.48L6.34 18m11.32 0H6.34M16.5 12h.008v.008H16.5V12Zm-9 0h.008v.008H7.5V12Z" />
                    </svg>
                    <span>Cetak Lembar Fisik</span>
                </button>
            </div>

            <!-- Table Card: Items Comparison -->
            <div class="bg-white border border-slate-100 rounded-3xl shadow-[0_4px_20px_rgba(15,23,42,0.02)] overflow-hidden">
                <div class="p-6 border-b border-slate-100">
                    <h3 class="text-sm font-extrabold text-slate-800 uppercase tracking-wider">Perbandingan Jumlah Stok Sistem & Fisik</h3>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full border-collapse text-left text-xs text-slate-600">
                        <thead>
                            <tr class="bg-slate-50/50 border-b border-slate-100 text-[10px] font-bold text-slate-400 tracking-wider uppercase select-none">
                                <th class="px-6 py-4">No.</th>
                                <th class="px-6 py-4">Nama Suku Cadang</th>
                                <th class="px-6 py-4">Lokasi Rak</th>
                                <th class="px-6 py-4">Qty Sistem</th>
                                <th class="px-6 py-4" style="width: 130px;">Qty Fisik</th>
                                <th class="px-6 py-4 text-center">Selisih</th>
                                <th class="px-6 py-4 text-center">Status</th>
                                <th class="px-6 py-4" style="width: 250px;">Catatan Penyesuaian</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-50 font-medium">
                            <!-- Item 1 -->
                            <tr class="hover:bg-slate-50/40 transition-colors" id="row_1">
                                <td class="px-6 py-4 text-slate-400 font-normal">1</td>
                                <td class="px-6 py-4">
                                    <div class="font-bold text-slate-800">Oli Shell Advance Ultra</div>
                                    <div class="text-[10px] text-slate-400 mt-0.5">SL-ADV-001 | Batch: BCH-SL-ADV-001</div>
                                </td>
                                <td class="px-6 py-4 text-slate-500">Rak A-1</td>
                                <td class="px-6 py-4 text-slate-700 font-bold" id="sys_1" data-val="20" data-unit="Liter">20 Liter</td>
                                <td class="px-6 py-4">
                                    <input type="number" id="fisik_1" value="20" min="0" oninput="calculateRowDiff(1)"
                                        class="w-20 bg-white border border-slate-200 rounded-lg px-2.5 py-1.5 text-center font-extrabold text-slate-800 focus:outline-none focus:border-emerald-600">
                                </td>
                                <td class="px-6 py-4 text-center font-extrabold text-slate-850" id="diff_1">0</td>
                                <td class="px-6 py-4 text-center" id="badge_1">
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-100 text-[9px] font-extrabold uppercase">
                                        Cocok
                                    </span>
                                </td>
                                <td class="px-6 py-4">
                                    <input type="text" id="note_1" placeholder="Masukkan catatan jika ada..."
                                        class="w-full bg-white border border-slate-200 rounded-lg px-3 py-1.5 text-xs text-slate-700 focus:outline-none focus:border-emerald-600">
                                </td>
                            </tr>
                            <!-- Item 2 -->
                            <tr class="hover:bg-slate-50/40 transition-colors" id="row_2">
                                <td class="px-6 py-4 text-slate-400 font-normal">2</td>
                                <td class="px-6 py-4">
                                    <div class="font-bold text-slate-800">Brake Pad Honda Vario</div>
                                    <div class="text-[10px] text-slate-400 mt-0.5">BP-VAR-150 | Batch: BCH-BP-VAR-150</div>
                                </td>
                                <td class="px-6 py-4 text-slate-500">Rak B-3</td>
                                <td class="px-6 py-4 text-slate-700 font-bold" id="sys_2" data-val="50" data-unit="Pcs">50 Pcs</td>
                                <td class="px-6 py-4">
                                    <input type="number" id="fisik_2" value="48" min="0" oninput="calculateRowDiff(2)"
                                        class="w-20 bg-white border border-slate-200 rounded-lg px-2.5 py-1.5 text-center font-extrabold text-slate-800 focus:outline-none focus:border-emerald-600">
                                </td>
                                <td class="px-6 py-4 text-center font-extrabold text-red-650" id="diff_2">-2</td>
                                <td class="px-6 py-4 text-center" id="badge_2">
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full bg-rose-50 text-rose-700 border border-rose-100 text-[9px] font-extrabold uppercase">
                                        Kurang
                                    </span>
                                </td>
                                <td class="px-6 py-4">
                                    <input type="text" id="note_2" value="2 Pcs patah / cacat fisik saat audit" placeholder="Masukkan catatan..."
                                        class="w-full bg-white border border-slate-200 rounded-lg px-3 py-1.5 text-xs text-slate-700 focus:outline-none focus:border-emerald-600">
                                </td>
                            </tr>
                            <!-- Item 3 -->
                            <tr class="hover:bg-slate-50/40 transition-colors" id="row_3">
                                <td class="px-6 py-4 text-slate-400 font-normal">3</td>
                                <td class="px-6 py-4">
                                    <div class="font-bold text-slate-800">Rantai Motor DID</div>
                                    <div class="text-[10px] text-slate-400 mt-0.5">RT-DID-110 | Batch: BCH-RT-DID-110</div>
                                </td>
                                <td class="px-6 py-4 text-slate-500">Rak A-2</td>
                                <td class="px-6 py-4 text-slate-700 font-bold" id="sys_3" data-val="15" data-unit="Pcs">15 Pcs</td>
                                <td class="px-6 py-4">
                                    <input type="number" id="fisik_3" value="16" min="0" oninput="calculateRowDiff(3)"
                                        class="w-20 bg-white border border-slate-200 rounded-lg px-2.5 py-1.5 text-center font-extrabold text-slate-800 focus:outline-none focus:border-emerald-600">
                                </td>
                                <td class="px-6 py-4 text-center font-extrabold text-emerald-800" id="diff_3">+1</td>
                                <td class="px-6 py-4 text-center" id="badge_3">
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full bg-blue-50 text-blue-700 border border-blue-100 text-[9px] font-extrabold uppercase">
                                        Lebih
                                    </span>
                                </td>
                                <td class="px-6 py-4">
                                    <input type="text" id="note_3" value="Kelebihan kirim supplier saat bongkar muat" placeholder="Masukkan catatan..."
                                        class="w-full bg-white border border-slate-200 rounded-lg px-3 py-1.5 text-xs text-slate-700 focus:outline-none focus:border-emerald-600">
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Submit Panel -->
            <div class="flex justify-end gap-3">
                <a href="{{ route('dashboard.warehouse') }}" class="px-6 py-3 border border-slate-200 hover:bg-slate-50 rounded-xl font-bold text-xs text-slate-650 transition-all">
                    Batal
                </a>
                <button type="button" onclick="submitStockOpname()"
                    class="bg-[#005D3F] hover:bg-[#004A32] text-white font-bold py-3 px-8 rounded-xl text-xs shadow-md shadow-emerald-950/10 hover:shadow-lg transition-all cursor-pointer">
                    Proses Adjustment (Penyesuaian DB)
                </button>
            </div>
        </div>
    </main>

    <!-- JS Logic -->
    <script>
        function calculateRowDiff(rowId) {
            const sysCell = document.getElementById(`sys_${rowId}`);
            const sysQty = parseInt(sysCell.getAttribute('data-val'));
            const unit = sysCell.getAttribute('data-unit');

            const fisikInput = document.getElementById(`fisik_${rowId}`);
            const fisikQty = parseInt(fisikInput.value) || 0;

            const diff = fisikQty - sysQty;
            const diffCell = document.getElementById(`diff_${rowId}`);
            const badgeCell = document.getElementById(`badge_${rowId}`);

            // Update difference cell text and class
            if (diff > 0) {
                diffCell.innerText = `+${diff}`;
                diffCell.className = "px-6 py-4 text-center font-extrabold text-emerald-800";
                badgeCell.innerHTML = `
                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full bg-blue-50 text-blue-700 border border-blue-100 text-[9px] font-extrabold uppercase">
                        Lebih
                    </span>
                `;
            } else if (diff < 0) {
                diffCell.innerText = `${diff}`;
                diffCell.className = "px-6 py-4 text-center font-extrabold text-red-650";
                badgeCell.innerHTML = `
                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full bg-rose-50 text-rose-700 border border-rose-100 text-[9px] font-extrabold uppercase">
                        Kurang
                    </span>
                `;
            } else {
                diffCell.innerText = `0`;
                diffCell.className = "px-6 py-4 text-center font-extrabold text-slate-850";
                badgeCell.innerHTML = `
                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-100 text-[9px] font-extrabold uppercase">
                        Cocok
                    </span>
                `;
            }
        }

        function submitStockOpname() {
            alert("Stock Opname berhasil diproses. Selisih kuantitas telah disesuaikan di database dengan audit log!");
            window.location.href = "{{ route('dashboard.warehouse') }}";
        }

    </script>
    @include('partials.footer-scripts')
</body>
</html>
