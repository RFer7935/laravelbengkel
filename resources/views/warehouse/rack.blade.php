@include('partials.head', ['title' => 'Perpindahan Rak - Bengkel Pro', 'allowedRoles' => ['admin', 'gudang']])
<body class="h-full bg-slate-50 flex overflow-hidden">

    <!-- LEFT SIDEBAR -->
    @include('partials.sidebar-warehouse', ['active' => 'rak'])

    <!-- MAIN CONTENT AREA -->
    <main class="flex-1 flex flex-col min-w-0 overflow-y-auto">
        <!-- Top Bar Header -->
        @include('partials.header-warehouse', ['title' => 'Perpindahan Lokasi Rak'])

        <!-- Content Body -->
        <div class="p-8 space-y-6">
            
            <!-- Move Item Form Card -->
            <div class="bg-white border border-slate-100 rounded-3xl p-6 shadow-[0_4px_20px_rgba(15,23,42,0.02)] space-y-6">
                <div class="flex items-center gap-2 border-b border-slate-100 pb-4">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-5 h-5 text-emerald-700">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M7.5 21 3 16.5m0 0L7.5 12M3 16.5h13.5m0-13.5L21 7.5m0 0L16.5 12M21 7.5H7.5" />
                    </svg>
                    <h2 class="text-sm font-extrabold text-slate-800 uppercase tracking-wider">Form Pemindahan Stok Rak</h2>
                </div>

                <!-- Input Fields Grid -->
                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <!-- 1. Cari Sparepart -->
                    <div>
                        <label class="block text-[10px] font-extrabold text-slate-400 uppercase tracking-wider mb-2">Pilih Suku Cadang</label>
                        <div class="relative">
                            <select id="prod_select" onchange="updateStockDetails()" class="w-full bg-white border border-slate-200 rounded-xl px-4 py-3 text-xs font-semibold text-slate-700 focus:outline-none focus:border-emerald-600 appearance-none cursor-pointer">
                                <option value="Oli Shell Advance Ultra" data-rak="Rak A-1" data-batch="BCH-SL-ADV-001-A-20260525" data-stok="20" data-unit="Liter">Oli Shell Advance Ultra</option>
                                <option value="Brake Pad Honda Vario" data-rak="Rak B-3" data-batch="BCH-BP-VAR-150-A-20260525" data-stok="50" data-unit="Pcs">Brake Pad Honda Vario</option>
                                <option value="Rantai Motor DID" data-rak="Rak A-2" data-batch="BCH-RT-DID-110-B-20260525" data-stok="15" data-unit="Pcs">Rantai Motor DID</option>
                            </select>
                            <span class="absolute right-4 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none">
                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" class="w-4 h-4">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="m19.5 8.25-7.5 7.5-7.5-7.5" />
                                </svg>
                            </span>
                        </div>
                    </div>

                    <!-- 2. Informasi Stok Asal (Read-only) -->
                    <div>
                        <label class="block text-[10px] font-extrabold text-slate-400 uppercase tracking-wider mb-2">Lokasi Asal & Stok Aktif</label>
                        <input type="text" id="info_stok_asal" value="Rak A-1 (Batch: BCH-SL-ADV-001-A-20260525) - Stok: 20 Liter" readonly
                            class="w-full bg-[#EFF2F6] border-0 rounded-xl px-4 py-3 text-sm font-extrabold text-slate-500">
                    </div>

                    <!-- 3. Qty yang Dipindahkan -->
                    <div>
                        <label class="block text-[10px] font-extrabold text-slate-400 uppercase tracking-wider mb-2">Jumlah (Qty) Dipindahkan</label>
                        <div class="relative flex items-center">
                            <input type="number" id="qty_pindah" value="1" min="1" max="20" required
                                class="w-full bg-white border border-slate-200 rounded-xl px-4 py-3 text-sm font-extrabold text-slate-800 focus:outline-none focus:border-emerald-600">
                            <span class="absolute right-4 text-xs font-bold text-slate-400" id="unit_label">Liter</span>
                        </div>
                    </div>

                    <!-- 4. Lokasi Tujuan -->
                    <div>
                        <label class="block text-[10px] font-extrabold text-slate-400 uppercase tracking-wider mb-2">Lokasi Rak Tujuan</label>
                        <div class="relative">
                            <select id="rak_tujuan" class="w-full bg-white border border-slate-200 rounded-xl px-4 py-3 text-xs font-semibold text-slate-700 focus:outline-none focus:border-emerald-600 appearance-none cursor-pointer">
                                <option value="Rak B-1">Rak B-1</option>
                                <option value="Rak B-3">Rak B-3</option>
                                <option value="Rak C-1">Rak C-1</option>
                                <option value="Rak C-2">Rak C-2</option>
                                <option value="Rak A-2">Rak A-2</option>
                            </select>
                            <span class="absolute right-4 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none">
                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" class="w-4 h-4">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="m19.5 8.25-7.5 7.5-7.5-7.5" />
                                </svg>
                            </span>
                        </div>
                    </div>

                    <!-- 5. Catatan / Alasan (Full Width) -->
                    <div class="md:col-span-2">
                        <label class="block text-[10px] font-extrabold text-slate-400 uppercase tracking-wider mb-2">Alasan Pemindahan Rak</label>
                        <textarea id="alasan_pindah" placeholder="Tulis alasan pemindahan, misal: Merapikan baris display depan..." rows="3"
                            class="w-full bg-white border border-slate-200 rounded-xl px-4 py-3 text-xs font-semibold text-slate-700 focus:outline-none focus:border-emerald-600 placeholder-slate-400"></textarea>
                    </div>
                </div>

                <!-- Action Button -->
                <div class="flex justify-end gap-3 pt-4 border-t border-slate-100">
                    <a href="{{ route('dashboard.warehouse') }}" class="px-6 py-3 border border-slate-200 hover:bg-slate-50 rounded-xl font-bold text-xs text-slate-650 transition-all">
                        Batal
                    </a>
                    <button type="button" onclick="submitPerpindahan()"
                        class="bg-[#005D3F] hover:bg-[#004A32] text-white font-bold py-3 px-8 rounded-xl text-xs shadow-md shadow-emerald-950/10 hover:shadow-lg transition-all cursor-pointer">
                        Proses Perpindahan
                    </button>
                </div>
            </div>

            <!-- Table: History of Rack Movements -->
            <div class="bg-white border border-slate-100 rounded-3xl shadow-[0_4px_20px_rgba(15,23,42,0.02)] overflow-hidden">
                <div class="p-6 border-b border-slate-100">
                    <h3 class="text-sm font-extrabold text-slate-800 uppercase tracking-wider">Riwayat Perpindahan Rak Terakhir</h3>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full border-collapse text-left text-xs text-slate-600">
                        <thead>
                            <tr class="bg-slate-50/50 border-b border-slate-100 text-[10px] font-bold text-slate-400 tracking-wider uppercase select-none">
                                <th class="px-6 py-4">Waktu</th>
                                <th class="px-6 py-4">Nama Suku Cadang</th>
                                <th class="px-6 py-4">Dari Lokasi</th>
                                <th class="px-6 py-4">Ke Lokasi</th>
                                <th class="px-6 py-4">Jumlah</th>
                                <th class="px-6 py-4">Keterangan/Alasan</th>
                                <th class="px-6 py-4">Petugas</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-50 font-medium" id="history_tbody">
                            <!-- Pre-filled Row 1 -->
                            <tr class="hover:bg-slate-50/40 transition-colors">
                                <td class="px-6 py-4 text-slate-400 font-normal">09:30 WIB</td>
                                <td class="px-6 py-4 text-slate-800 font-semibold">Oli Shell Advance Ultra</td>
                                <td class="px-6 py-4 text-slate-500">Rak A-1</td>
                                <td class="px-6 py-4 text-emerald-800 font-bold">Rak B-1</td>
                                <td class="px-6 py-4">5 Liter</td>
                                <td class="px-6 py-4 text-slate-500 font-normal">Merapikan baris depan display</td>
                                <td class="px-6 py-4 text-slate-700">Slamet Riadi</td>
                            </tr>
                            <!-- Pre-filled Row 2 -->
                            <tr class="hover:bg-slate-50/40 transition-colors">
                                <td class="px-6 py-4 text-slate-400 font-normal">Kemarin, 15:45</td>
                                <td class="px-6 py-4 text-slate-800 font-semibold">Brake Pad Honda Vario</td>
                                <td class="px-6 py-4 text-slate-500">Rak B-3</td>
                                <td class="px-6 py-4 text-emerald-800 font-bold">Rak C-1</td>
                                <td class="px-6 py-4">10 Pcs</td>
                                <td class="px-6 py-4 text-slate-500 font-normal">Penyelarasan jenis item sejenis</td>
                                <td class="px-6 py-4 text-slate-700">Slamet Riadi</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

        </div>
    </main>

    <!-- JS Logic -->
    <script>
        function updateStockDetails() {
            const prodSelect = document.getElementById('prod_select');
            const selectedOpt = prodSelect.options[prodSelect.selectedIndex];

            const rak = selectedOpt.getAttribute('data-rak');
            const batch = selectedOpt.getAttribute('data-batch');
            const stok = selectedOpt.getAttribute('data-stok');
            const unit = selectedOpt.getAttribute('data-unit');

            // Update read-only stock info
            document.getElementById('info_stok_asal').value = `${rak} (Batch: ${batch}) - Stok: ${stok} ${unit}`;
            
            // Update qty inputs limits
            const qtyInput = document.getElementById('qty_pindah');
            qtyInput.value = 1;
            qtyInput.max = stok;

            // Update unit labels
            document.getElementById('unit_label').innerText = unit;
        }

        function submitPerpindahan() {
            const prodSelect = document.getElementById('prod_select');
            const prodName = prodSelect.value;
            const selectedOpt = prodSelect.options[prodSelect.selectedIndex];
            const rakAsal = selectedOpt.getAttribute('data-rak');
            const unit = selectedOpt.getAttribute('data-unit');

            const qty = document.getElementById('qty_pindah').value;
            const rakTujuan = document.getElementById('rak_tujuan').value;
            const alasan = document.getElementById('alasan_pindah').value || "Penataan gudang";

            if (rakAsal === rakTujuan) {
                alert("Kesalahan: Lokasi tujuan tidak boleh sama dengan lokasi asal!");
                return;
            }

            alert(`Stok ${qty} ${unit} ${prodName} berhasil dipindahkan dari ${rakAsal} ke ${rakTujuan}!`);
            window.location.href = "{{ route('dashboard.warehouse') }}";
        }

        // Initialize details on load
        document.addEventListener('DOMContentLoaded', function() {
            updateStockDetails();
        });
    </script>
    @include('partials.footer-scripts')
</body>
</html>
