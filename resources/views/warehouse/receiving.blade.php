@include('partials.head', ['title' => 'Penerimaan Barang - Bengkel Pro'])
<body class="h-full bg-slate-50 flex overflow-hidden">

    <!-- LEFT SIDEBAR -->
    @include('partials.sidebar-universal', ['active' => 'penerimaan'])

    <!-- MAIN CONTENT AREA -->
    <main class="flex-1 flex flex-col min-w-0 overflow-y-auto">
        <!-- Top Bar Header -->
        @include('partials.header-warehouse', ['title' => 'Penerimaan Barang (Bon Beli)'])

        <!-- Content Body -->
        <div class="p-8 space-y-6">
            
            <!-- Main Form Card (Bon Info & Entity Owner) -->
            <div class="bg-white border border-slate-100 rounded-3xl p-6 shadow-[0_4px_20px_rgba(15,23,42,0.02)] space-y-6 shrink-0">
                <div class="flex items-center gap-2 border-b border-slate-100 pb-4">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-5 h-5 text-emerald-700">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 0 0-3.375-3.375h-1.5A1.125 1.125 0 0 1 13.5 7.125v-1.5A3.375 3.375 0 0 0 10.125 2.25H8.25m0 12.75h7.5m-7.5 3H12M10.5 2.25H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 0 0-9-9Z" />
                    </svg>
                    <h2 class="text-sm font-extrabold text-slate-800 uppercase tracking-wider">Informasi Dokumen Bon Pembelian</h2>
                </div>

                <!-- Form Fields Grid -->
                <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                    <!-- 1. Nomor Bon -->
                    <div>
                        <label class="block text-[10px] font-extrabold text-slate-400 uppercase tracking-wider mb-2">Nomor Bon Pembelian</label>
                        <input type="text" id="no_bon" readonly
                            class="w-full bg-[#EFF2F6] border-0 rounded-xl px-4 py-3 text-sm font-extrabold text-slate-500 tracking-wider focus:outline-none">
                    </div>

                    <!-- 2. Supplier -->
                    <div>
                        <label class="block text-[10px] font-extrabold text-slate-400 uppercase tracking-wider mb-2">Supplier</label>
                        <div class="relative">
                            <select id="supplier_select" class="w-full bg-white border border-slate-200 rounded-xl px-4 py-3 text-xs font-semibold text-slate-700 focus:outline-none focus:border-emerald-600 appearance-none cursor-pointer">
                            </select>
                            <span class="absolute right-4 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none">
                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" class="w-4 h-4">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="m19.5 8.25-7.5 7.5-7.5-7.5" />
                                </svg>
                            </span>
                        </div>
                    </div>

                    <!-- 3. Gudang Pemilik (Gudang A / Gudang B / Gudang C) -->
                    <div>
                        <label class="block text-[10px] font-extrabold text-slate-400 uppercase tracking-wider mb-2">Gudang Pemilik</label>
                        <div class="grid grid-cols-3 gap-2" id="entitas_tabs">
                        </div>
                        <input type="hidden" id="warehouse_pemilik" value="">
                    </div>
                </div>

                <!-- Footer Fields (No Faktur, Potongan, Biaya Lain, PPN, Total) -->
                <div class="grid grid-cols-1 md:grid-cols-6 gap-4 pt-4 border-t border-slate-100">
                    <!-- No Faktur -->
                    <div>
                        <label class="block text-[10px] font-extrabold text-slate-400 uppercase tracking-wider mb-2">No. Faktur</label>
                        <input type="text" id="no_faktur" placeholder="Opsional"
                            class="w-full bg-white border border-slate-200 rounded-xl px-3 py-2 text-xs font-semibold text-slate-700 focus:outline-none focus:border-emerald-600">
                    </div>
                    <!-- Potongan Faktur -->
                    <div>
                        <label class="block text-[10px] font-extrabold text-slate-400 uppercase tracking-wider mb-2">Potongan Faktur (Rp)</label>
                        <input type="number" id="pot_faktur" value="0" min="0" step="0.01"
                            class="w-full bg-white border border-slate-200 rounded-xl px-3 py-2 text-xs font-bold text-slate-800 focus:outline-none focus:border-emerald-600">
                    </div>
                    <!-- Biaya Lain -->
                    <div>
                        <label class="block text-[10px] font-extrabold text-slate-400 uppercase tracking-wider mb-2">Biaya Lain (Rp)</label>
                        <input type="number" id="biaya_lain" value="0" min="0" step="0.01"
                            class="w-full bg-white border border-slate-200 rounded-xl px-3 py-2 text-xs font-bold text-slate-800 focus:outline-none focus:border-emerald-600">
                    </div>
                    <!-- PPN Persen -->
                    <div>
                        <label class="block text-[10px] font-extrabold text-slate-400 uppercase tracking-wider mb-2">PPN (%)</label>
                        <input type="number" id="pajak_persen" value="0" min="0" max="100" step="0.01"
                            class="w-full bg-white border border-slate-200 rounded-xl px-3 py-2 text-xs font-bold text-slate-800 focus:outline-none focus:border-emerald-600"
                            oninput="syncPajakFromPersen()">
                    </div>
                    <!-- PPN Nominal -->
                    <div>
                        <label class="block text-[10px] font-extrabold text-slate-400 uppercase tracking-wider mb-2">PPN (Rp)</label>
                        <input type="number" id="pajak_nominal" value="0" min="0" step="0.01"
                            class="w-full bg-white border border-slate-200 rounded-xl px-3 py-2 text-xs font-bold text-slate-800 focus:outline-none focus:border-emerald-600" onchange="calculateTotalAkhir()">
                    </div>
                    <!-- Total Akhir (readonly, calculated) -->
                    <div>
                        <label class="block text-[10px] font-extrabold text-slate-400 uppercase tracking-wider mb-2">Total Akhir</label>
                        <input type="text" id="total_akhir" value="0" readonly
                            class="w-full bg-slate-100 border-0 rounded-xl px-3 py-2 text-xs font-bold text-emerald-800">
                    </div>
                </div>
            </div>

            <!-- Item Input Card -->
            <div class="bg-white border border-slate-100 rounded-3xl p-6 shadow-[0_4px_20px_rgba(15,23,42,0.02)] space-y-6 shrink-0">
                <div class="flex items-center gap-2 border-b border-slate-100 pb-4">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-5 h-5 text-emerald-700">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v6m3-3H9m12 0a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" />
                    </svg>
                    <h2 class="text-sm font-extrabold text-slate-800 uppercase tracking-wider">Pilih & Konversi Suku Cadang</h2>
                </div>

                <!-- Input Row -->
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-4 items-end text-left">
                    
                    <!-- 1. Produk -->
                    <div class="lg:col-span-2">
<div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1 mb-2">
                            <label class="block text-[10px] font-extrabold text-slate-400 uppercase tracking-wider whitespace-nowrap">Nama Sparepart</label>
                            <div class="flex items-center gap-3">
                                <button type="button" onclick="openQuickEditModal()" class="inline-flex items-center gap-1 text-[10px] text-emerald-700 hover:text-emerald-900 font-bold hover:underline cursor-pointer whitespace-nowrap">
                                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-3 h-3"><path stroke-linecap="round" stroke-linejoin="round" d="m16.862 4.487 1.687-1.688a1.875 1.875 0 1 1 2.652 2.652L10.582 16.07a4.5 4.5 0 0 1-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 0 1 1.13-1.897l8.932-8.931Zm0 0L19.5 7.125M18 14v4.75A2.25 2.25 0 0 1 15.75 21H5.25A2.25 2.25 0 0 1 3 18.75V8.25A2.25 2.25 0 0 1 5.25 6H10" /></svg>
                                    <span>Edit Master Data Produk</span>
                                </button>
                                <button type="button" onclick="openNewItemModal()" class="inline-flex items-center gap-1 text-[10px] text-emerald-700 hover:text-emerald-900 font-bold hover:underline cursor-pointer whitespace-nowrap">
                                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-3 h-3"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" /></svg>
                                    <span>Item Baru</span>
                                </button>
                            </div>
                         </div>
                        <select id="prod_select" onchange="updateProductDetails()" class="w-full bg-white border border-slate-200 rounded-xl px-3 py-2.5 text-xs font-semibold text-slate-700 focus:outline-none focus:border-emerald-600 appearance-none cursor-pointer">
                        </select>
                    </div>

                    <!-- 2. Qty Masuk -->
                    <div>
                        <label class="block text-[10px] font-extrabold text-slate-400 uppercase tracking-wider mb-2">Jumlah</label>
                        <input type="number" id="qty_masuk" value="1" min="1" oninput="calculateConversion()"
                            class="w-full bg-white border border-slate-200 rounded-xl px-3 py-2 text-xs font-extrabold text-slate-800 focus:outline-none focus:border-emerald-600">
                    </div>

                    <!-- 3. Satuan Masuk -->
                    <div>
                        <label class="block text-[10px] font-extrabold text-slate-400 uppercase tracking-wider mb-2">Satuan</label>
                        <select id="satuan_masuk" onchange="calculateConversion()" class="w-full bg-white border border-slate-200 rounded-xl px-3 py-2.5 text-xs font-semibold text-slate-700 focus:outline-none focus:border-emerald-600 appearance-none cursor-pointer">
                        </select>
                    </div>

                    <!-- 4. Harga Beli -->
                    <div>
                        <label class="block text-[10px] font-extrabold text-slate-400 uppercase tracking-wider mb-2">Harga Beli (Rp)</label>
                        <input type="number" id="harga_beli" value="0" min="0"
                            class="w-full bg-white border border-slate-200 rounded-xl px-3 py-2 text-xs font-extrabold text-slate-800 focus:outline-none focus:border-emerald-600">
                    </div>

                    <!-- 5. Hasil Konversi (Auto calculation) -->
                    <div>
                        <label class="block text-[10px] font-extrabold text-slate-400 uppercase tracking-wider mb-2">Hasil Konversi</label>
                        <input type="text" id="hasil_konversi" value="" readonly
                            class="w-full bg-slate-100 border-0 rounded-xl px-3 py-2 text-xs font-extrabold text-slate-500">
                    </div>

                    <!-- 5. Lokasi Simpan / Rak -->
                    <div>
                        <label class="block text-[10px] font-extrabold text-slate-400 uppercase tracking-wider mb-2">Lokasi Rak</label>
                        <select id="rak_select" class="w-full bg-white border border-slate-200 rounded-xl px-3 py-2.5 text-xs font-semibold text-slate-700 focus:outline-none focus:border-emerald-600 appearance-none cursor-pointer">
                        </select>
                    </div>
                </div>

                <!-- Input Row 2 (Discount fields, Batch Code & Add Button) -->
                <div class="grid grid-cols-1 sm:grid-cols-6 gap-4 pt-2 items-end">
                    <!-- Discount 1 -->
                    <div class="sm:col-span-1">
                        <label class="block text-[10px] font-extrabold text-slate-400 uppercase tracking-wider mb-2">Diskon 1 (%)</label>
                        <input type="number" id="disc1" value="0" min="0" max="100" step="0.01"
                            class="w-full bg-white border border-slate-200 rounded-xl px-3 py-2 text-xs font-extrabold text-slate-800 focus:outline-none focus:border-emerald-600">
                    </div>
                    <!-- Discount 2 -->
                    <div class="sm:col-span-1">
                        <label class="block text-[10px] font-extrabold text-slate-400 uppercase tracking-wider mb-2">Diskon 2 (%)</label>
                        <input type="number" id="disc2" value="0" min="0" max="100" step="0.01"
                            class="w-full bg-white border border-slate-200 rounded-xl px-3 py-2 text-xs font-extrabold text-slate-800 focus:outline-none focus:border-emerald-600">
                    </div>
                    <!-- Batch Code (Auto generated - M1-2) -->
                    <div class="sm:col-span-3">
                        <label class="block text-[10px] font-extrabold text-slate-400 uppercase tracking-wider mb-2">Kode Batch Penerimaan (Auto)</label>
                        <input type="text" id="kode_batch" value="" readonly
                            class="w-full bg-slate-100 border-0 rounded-xl px-4 py-2.5 text-xs font-extrabold text-slate-600 tracking-wider">
                    </div>
                    <!-- Add Button -->
                    <div class="sm:col-span-1">
                        <button type="button" onclick="addItemToTable()"
                            class="w-full bg-[#005D3F] hover:bg-[#004A32] text-white font-bold py-2.5 px-4 rounded-xl text-xs flex items-center justify-center gap-1.5 transition-all cursor-pointer">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" class="w-4 h-4">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
                            </svg>
                            <span>Tambah Item</span>
                        </button>
                    </div>
                </div>

                <!-- Excel Import -->
                <div class="flex items-center gap-4 pt-2 border-t border-slate-100">
                    <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Import Excel</span>
                    <label class="cursor-pointer inline-flex items-center gap-1.5 px-4 py-2 bg-blue-50 border border-blue-200 rounded-xl text-xs font-bold text-blue-700 hover:bg-blue-100 transition-all">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-4 h-4 text-blue-600"><path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 0 0-3.375-3.375h-1.5A1.125 1.125 0 0 1 13.5 7.125v-1.5a3.375 3.375 0 0 0-3.375-3.375H8.25m6.75 12-3-3m0 0-3 3m3-3v6m-1.5-15H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 0 0-9-9Z" /></svg>
                        <span>Pilih File Excel</span>
                        <input type="file" id="receiving-excel" accept=".xlsx,.xls,.csv" class="hidden" onchange="importExcel(event)">
                    </label>
                    <span id="receiving-excel-name" class="text-[11px] text-slate-400"></span>
                    <a href="#" onclick="downloadTemplate()" class="text-[11px] font-bold text-emerald-700 hover:underline">Download Template</a>
                </div>
            </div>
        </div>

            <!-- Table Card: Items List -->
            <div class="bg-white border border-slate-100 rounded-3xl shadow-[0_4px_20px_rgba(15,23,42,0.02)] overflow-hidden shrink-0">
                <div class="p-6 border-b border-slate-100 flex justify-between items-center">
                    <h3 class="text-sm font-extrabold text-slate-800 uppercase tracking-wider">Daftar Item yang Diterima</h3>
                    <div class="flex items-center gap-3">
                        <span class="text-xs text-slate-400 font-semibold" id="item_count">0 Item</span>
                        <button type="button" onclick="TableRowTools.copyTableAsTSV(document.getElementById('items_tbody').closest('table')).then(() => showToast('Tabel disalin (format TSV).'))"
                            class="px-3 py-1.5 rounded-lg text-[11px] font-bold border border-slate-200 text-slate-600 hover:bg-slate-50 transition-all cursor-pointer">
                            Salin Tabel
                        </button>
                    </div>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full border-collapse text-left text-xs text-slate-600"
                           data-readonly-table="Draft batch sebelum submit; item yang sudah tersimpan (StockBatch) tidak punya endpoint update sama sekali. Edit aman butuh endpoint delta-based baru + guard FIFO -- lihat usulan desain di laporan, jangan diimplementasikan sebagai wiring biasa.">
                        <thead>
                            <tr class="bg-slate-50/50 border-b border-slate-100 text-[10px] font-bold text-slate-400 tracking-wider uppercase select-none">
                                <th class="px-6 py-4">No.</th>
                                <th class="px-6 py-4">Nama Produk / SKU</th>
                                <th class="px-6 py-4">Qty Masuk</th>
                                <th class="px-6 py-4">Hasil Konversi</th>
                                <th class="px-6 py-4">Kode Batch</th>
                                <th class="px-6 py-4">Lokasi Rak</th>
                                <th class="px-6 py-4 text-center">Diskon</th>
                                <th class="px-6 py-4 text-center">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-50 font-medium" id="items_tbody">
                            <tr><td colspan="8" class="px-6 py-8 text-center text-slate-400">Belum ada item</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Retur Pembelian Section -->
            <div class="bg-white border border-slate-100 rounded-3xl shadow-[0_4px_20px_rgba(15,23,42,0.02)] overflow-hidden shrink-0">
                <div class="p-6 border-b border-slate-100 flex justify-between items-center bg-slate-50/30">
                    <h3 class="text-sm font-extrabold text-slate-800 uppercase tracking-wider">Riwayat Penerimaan & Retur</h3>
                    <button type="button" onclick="loadReceivingHistory()" class="px-3 py-1.5 rounded-lg text-xs font-bold border border-emerald-600 text-emerald-700 bg-white hover:bg-emerald-50 transition-all cursor-pointer">
                        Refresh Riwayat
                    </button>
                </div>
                <div class="px-6 py-4 border-b border-slate-100 grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-3 items-end">
                    <div>
                        <label for="hf_supplier" class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-1">Supplier</label>
                        <select id="hf_supplier" onchange="loadReceivingHistory()" class="w-full px-3 py-2 bg-white border border-slate-200 rounded-xl text-xs font-semibold text-slate-700 focus:outline-none focus:border-emerald-600">
                            <option value="">Semua Supplier</option>
                        </select>
                    </div>
                    <div>
                        <label for="hf_date_from" class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-1">Dari tanggal</label>
                        <input type="date" id="hf_date_from" onchange="loadReceivingHistory()" class="w-full px-3 py-2 bg-white border border-slate-200 rounded-xl text-xs font-semibold text-slate-700 focus:outline-none focus:border-emerald-600">
                    </div>
                    <div>
                        <label for="hf_date_to" class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-1">Sampai tanggal</label>
                        <input type="date" id="hf_date_to" onchange="loadReceivingHistory()" class="w-full px-3 py-2 bg-white border border-slate-200 rounded-xl text-xs font-semibold text-slate-700 focus:outline-none focus:border-emerald-600">
                    </div>
                    <div>
                        <label for="hf_warehouse" class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-1">Gudang</label>
                        <select id="hf_warehouse" onchange="loadReceivingHistory()" class="w-full px-3 py-2 bg-white border border-slate-200 rounded-xl text-xs font-semibold text-slate-700 focus:outline-none focus:border-emerald-600">
                            <option value="">Semua Gudang</option>
                        </select>
                    </div>
                    <div>
                        <button type="button" onclick="resetHistoryFilters()" class="w-full px-3 py-2 rounded-xl text-xs font-bold border border-slate-200 text-slate-600 bg-white hover:bg-slate-50 transition-all cursor-pointer">Reset</button>
                    </div>
                </div>
                 <div class="overflow-x-auto">
                     <table class="w-full border-collapse text-left text-xs text-slate-600" id="history_tbody" data-paginate>
                         <thead>
                             <tr class="bg-slate-50/50 border-b border-slate-100 text-[10px] font-bold text-slate-400 tracking-wider uppercase select-none">
                                 <th class="px-6 py-4">No. Bon</th>
                                 <th class="px-6 py-4">Supplier</th>
                                 <th class="px-6 py-4">Tgl Terima</th>
                                 <th class="px-6 py-4">Tgl Penerimaan</th>
                                 <th class="px-6 py-4 text-right">Sisa Utang</th>
                                 <th class="px-6 py-4 text-center">Aksi</th>
                             </tr>
                         </thead>
                         <tbody class="divide-y divide-slate-50 font-medium" id="history_table">
                             <tr data-tp-ignore><td colspan="6" class="px-6 py-8 text-center text-slate-400">Memuat riwayat...</td></tr>
                         </tbody>
                     </table>
                 </div>
             </div>

            <!-- Modal: Pilih Item untuk Retur -->
            <div id="return_modal" class="fixed inset-0 bg-black/50 flex items-center justify-center z-50 hidden">
                <div class="bg-white rounded-3xl max-w-3xl w-full mx-4 shadow-[0_10px_40px_rgba(0,0,0,0.3)]">
                    <div class="p-6 border-b border-slate-100 flex justify-between items-center">
                        <h4 class="text-sm font-extrabold text-slate-800 uppercase tracking-wider" id="return_modal_title">Retur Barang</h4>
                        <button type="button" onclick="closeReturnModal()" class="text-slate-400 hover:text-slate-600 cursor-pointer text-2xl font-bold">&times;</button>
                    </div>
                    <div class="p-6">
                        <div id="return_items_container">
                            <!-- Items will be loaded here -->
                        </div>
                        <div class="mt-4">
                            <button type="button" onclick="submitReturn()" class="bg-[#005D3F] hover:bg-[#004A32] text-white font-bold py-2.5 px-6 rounded-xl text-sm shadow-md transition-all cursor-pointer w-full">
                                Simpan Retur
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Modal: Bayar Hutang Supplier -->
            <div id="payment_modal" class="fixed inset-0 bg-black/50 flex items-center justify-center z-50 hidden">
                <div class="bg-white rounded-3xl max-w-xl w-full mx-4 shadow-[0_10px_40px_rgba(0,0,0,0.3)]">
                    <div class="p-6 border-b border-slate-100 flex justify-between items-center">
                        <h4 class="text-sm font-extrabold text-slate-800 uppercase tracking-wider" id="payment_modal_title">Bayar Hutang Supplier</h4>
                        <button type="button" onclick="closePayModal()" class="text-slate-400 hover:text-slate-600 cursor-pointer text-2xl font-bold">&times;</button>
                    </div>
                    <div class="p-6 space-y-4">
                        <div>
                            <label class="block text-[10px] font-extrabold text-slate-400 uppercase tracking-wider mb-2">Nilai Bayar (Rp)</label>
                            <input type="number" id="pay_amount" value="0" min="0" step="0.01"
                                class="w-full bg-white border border-slate-200 rounded-xl px-3 py-2 text-xs font-bold text-slate-800 focus:outline-none focus:border-emerald-600">
                        </div>
                        <div class="grid grid-cols-2 gap-4">
                            <div>
                                <label class="block text-[10px] font-extrabold text-slate-400 uppercase tracking-wider mb-2">Tanggal</label>
                                <input type="date" id="pay_date"
                                    class="w-full bg-white border border-slate-200 rounded-xl px-3 py-2 text-xs font-bold text-slate-800 focus:outline-none focus:border-emerald-600">
                            </div>
                            <div>
                                <label class="block text-[10px] font-extrabold text-slate-400 uppercase tracking-wider mb-2">Akun Kas/Bank</label>
                                <select id="pay_account_code" class="w-full bg-white border border-slate-200 rounded-xl px-3 py-2 text-xs font-semibold text-slate-700 focus:outline-none focus:border-emerald-600 appearance-none cursor-pointer">
                                    <option value="1-1110">Kas Kecil</option>
                                    <option value="1-1120">BANK BCA</option>
                                    <option value="1-1121">BANK Mandiri</option>
                                    <option value="1-1122">BANK BRI</option>
                                    <option value="1-1130">BANK BNI</option>
                                </select>
                            </div>
                        </div>
                        <div>
                            <label class="block text-[10px] font-extrabold text-slate-400 uppercase tracking-wider mb-2">Catatan</label>
                            <input type="text" id="pay_notes" placeholder="Opsional"
                                class="w-full bg-white border border-slate-200 rounded-xl px-3 py-2 text-xs font-semibold text-slate-700 focus:outline-none focus:border-emerald-600">
                        </div>
                        <div class="flex items-center gap-2 text-[11px] text-slate-500">
                            <span>Sisa Utang:</span>
                            <span id="pay_outstanding_display" class="font-bold text-slate-800">Rp 0</span>
                        </div>
                        <div class="pt-2">
                            <button type="button" onclick="submitPayment()" class="bg-[#005D3F] hover:bg-[#004A32] text-white font-bold py-2.5 px-6 rounded-xl text-sm shadow-md transition-all cursor-pointer w-full">
                                Simpan Pembayaran
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Submit Panel -->
            <div class="flex justify-end gap-3">
                <a href="{{ route('dashboard.warehouse') }}" class="px-6 py-3 border border-slate-200 hover:bg-slate-50 rounded-xl font-bold text-xs text-slate-650 transition-all">
                    Batal
                </a>
                <button type="button" onclick="submitPenerimaan()"
                    class="bg-[#005D3F] hover:bg-[#004A32] text-white font-bold py-3 px-8 rounded-xl text-xs shadow-md shadow-emerald-950/10 hover:shadow-lg transition-all cursor-pointer">
                    Simpan & Daftarkan Stok
                </button>
            </div>
        </div>
    </main>

    <!-- JS Logic -->
    <script src="{{ asset('js/inline-table-tools.js') }}?v={{ filemtime(public_path('js/inline-table-tools.js')) }}"></script>
    <script>
        // ── Global state ──
        let products = [];
        let suppliers = [];
        let warehouses = [];
        let units = [];
        let rackLocations = [];
        let addedItems = [];
        let selectedProduct = null;
        let productConversions = {};   // prodId -> [{from_unit_id,to_unit_id,conversion_factor}]

        // ── Resolve the conversion factor: 1 typed unit = factor × base unit.
        // Mirrors UnitConversionService::factorToBase on the server.
        function getConversionFactor(product, unitId) {
            const baseUnitId = product.base_unit_id;
            if (String(unitId) === String(baseUnitId)) return 1.0;
            const rules = productConversions[product.id] || [];
            for (const r of rules) {
                const f = parseFloat(r.factor ?? r.conversion_factor);
                if (!f || f <= 0) continue;
                // direct: 1 unitId = factor × base
                if (String(r.from_unit_id) === String(unitId) && String(r.to_unit_id) === String(baseUnitId)) {
                    return f;
                }
                // reverse: 1 base = factor × unitId  => 1 unitId = (1/factor) × base
                if (String(r.from_unit_id) === String(baseUnitId) && String(r.to_unit_id) === String(unitId)) {
                    return 1.0 / f;
                }
            }
            return null;
        }

        // ── Load all master data ──
        async function loadMasterData() {
            try {
                const [prodRes, suppRes, whRes, unitRes, rackRes] = await Promise.all([
                    fetch('/api/warehouse/products'),
                    fetch('/api/warehouse/suppliers'),
                    fetch('/api/warehouses'),
                    fetch('/api/units'),
                    fetch('/api/rack-locations'),
                ]);
                products = await prodRes.json();
                suppliers = await suppRes.json();
                warehouses = await whRes.json();
                units = await unitRes.json();
                rackLocations = await rackRes.json();

                // ── Populate productConversions from products data (avoids extra API calls) ──
                products.forEach(p => {
                    if (p.unit_conversions) {
                        productConversions[p.id] = p.unit_conversions;
                    }
                });

                // ── Populate selects ──
                populateSelect('supplier_select', suppliers, 'Pilih Supplier');
                populateSelect('prod_select', products, 'Pilih Produk', (p) => p.name + (p.sku ? ' (' + p.sku + ')' : ''));
                attachSelectSearch(document.getElementById('prod_select'), 'w-full mb-1.5 bg-white border border-slate-200 rounded-xl px-3 py-2 text-xs font-medium text-slate-700 placeholder-slate-400 focus:outline-none focus:border-emerald-600');
                // Don't pre-populate satuan_masuk yet - will be populated per-product in updateProductDetails()
                populateSelect('rak_select', rackLocations, 'Pilih Rak', (r) => r.code + (r.description ? ' - ' + r.description : ''));

                // ── Warehouse buttons ──
                const warehousesDiv = document.getElementById('entitas_tabs');
                warehousesDiv.innerHTML = '';
                warehouses.forEach((w, i) => {
                    const label = w.name + ' (' + w.code + ')';
                    const btn = document.createElement('button');
                    btn.type = 'button';
                    btn.id = 'btn_' + w.id;
                    btn.textContent = label;
                    btn.className = i === 0
                        ? 'py-2.5 text-xs font-bold rounded-xl border-2 border-emerald-600 bg-emerald-50 text-emerald-800 transition-all focus:outline-none'
                        : 'py-2.5 text-xs font-bold rounded-xl border border-slate-200 bg-white text-slate-600 hover:border-slate-350 transition-all focus:outline-none';
                    btn.onclick = () => selectWarehouse(w.id);
                    warehousesDiv.appendChild(btn);
                });
                if (warehouses.length > 0) {
                    document.getElementById('warehouse_pemilik').value = warehouses[0].id;
                }

                // ── Generate receipt number ──
                generateReceiptNumber();
                populateHistoryFilters();

                // ── Init product details ──
                await updateProductDetails();

            } catch (e) {
                console.error('loadMasterData:', e);
            }
        }

        // C: reload master data without losing current bon state (supplier, warehouse, receipt no).
        async function reloadMasterKeepingBon(selectProductId) {
            const savedSupplier = document.getElementById('supplier_select')?.value || '';
            const savedWarehouseId = document.getElementById('warehouse_pemilik')?.value || '';
            const savedReceipt = document.getElementById('no_bon')?.value || '';
            await loadMasterData();
            if (savedSupplier) {
                const s = document.getElementById('supplier_select');
                if (s.querySelector('option[value="' + savedSupplier + '"]')) s.value = savedSupplier;
            }
            if (savedWarehouseId) {
                selectWarehouse(savedWarehouseId);
            }
            const noBon = document.getElementById('no_bon');
            if (noBon && savedReceipt) noBon.value = savedReceipt;
            if (selectProductId) {
                const prodSel = document.getElementById('prod_select');
                if (prodSel) prodSel.value = selectProductId;
                await updateProductDetails();
            }
        }

        // G4: search box for a product <select>. Filters the options locally by their label
        // (name + SKU) and, from 3 characters, also by the server search (barcode/alias/keywords).
        // The <select> keeps its id/class/onchange; Enter picks the first visible match.
        function attachSelectSearch(sel, boxClass) {
            if (!sel || sel.dataset.searchAttached === '1') return null;
            sel.dataset.searchAttached = '1';
            const box = document.createElement('input');
            box.type = 'search';
            box.autocomplete = 'off';
            box.placeholder = 'Cari nama / SKU / barcode...';
            box.setAttribute('aria-label', 'Cari produk');
            box.className = boxClass;
            sel.parentNode.insertBefore(box, sel);

            // "Item not found" hint — shown when search yields zero matches
            const hint = document.createElement('div');
            hint.className = 'mt-1 text-[11px] text-slate-500';
            hint.style.display = 'none';
            sel.parentNode.insertBefore(hint, sel);

            let shownCount = 0;
            const refreshHint = () => {
                const q = box.value.trim();
                if (q.length >= 2) {
                    hint.style.display = 'block';
                    hint.innerHTML = '';
                    hint.appendChild(document.createTextNode(shownCount === 0 ? 'Item belum terdaftar. ' : 'Tidak menemukan item yang dicari? '));
                    const link = document.createElement('a');
                    link.href = '#';
                    link.className = 'text-emerald-700 hover:text-emerald-900 font-bold hover:underline cursor-pointer';
                    link.textContent = 'Buat item baru';
                    link.onclick = function(e) {
                        e.preventDefault();
                        openNewItemModal({name: q});
                        return false;
                    };
                    hint.appendChild(link);
                } else {
                    hint.style.display = 'none';
                }
            };

            let timer = null, seq = 0, serverIds = null;
            const apply = () => {
                const q = box.value.trim().toLowerCase();
                shownCount = 0;
                Array.from(sel.options).forEach(o => {
                    if (!o.value) { o.hidden = false; return; }
                    const match = !q || o.textContent.toLowerCase().includes(q) || (serverIds !== null && serverIds.has(String(o.value)));
                    o.hidden = !match && o.value !== sel.value;
                    if (match) shownCount++;
                });
                box.title = q ? shownCount + ' produk cocok' : '';
                box.classList.toggle('border-rose-300', !!q && shownCount === 0);
                refreshHint();
            };
            box.addEventListener('input', () => {
                serverIds = null;
                apply();
                clearTimeout(timer);
                const q = box.value.trim();
                if (q.length < 3) return;
                const my = ++seq;
                timer = setTimeout(async () => {
                    try {
                        const res = await fetch('/api/warehouse/search-products?q=' + encodeURIComponent(q), { headers: { 'Accept': 'application/json' } });
                        if (!res.ok) return;
                        const data = await res.json();
                        if (my !== seq || box.value.trim() !== q) return;
                        const list = Array.isArray(data) ? data : (data.data || []);
                        serverIds = new Set(list.map(p => String(p.id)));
                        apply();
                    } catch (e) { /* local filter still applies */ }
                }, 300);
            });
            box.addEventListener('keydown', e => {
                if (e.key !== 'Enter') return;
                e.preventDefault();
                const first = Array.from(sel.options).find(o => o.value && !o.hidden);
                if (first && sel.value !== first.value) {
                    sel.value = first.value;
                    sel.dispatchEvent(new Event('change', { bubbles: true }));
                }
            });
            // Options may be rebuilt (e.g. after quick edit): re-apply the filter before opening.
            sel.addEventListener('mousedown', apply);
            sel.addEventListener('focus', apply);
            return box;
        }

        function populateSelect(id, data, placeholder, labelFn) {
            const sel = document.getElementById(id);
            sel.innerHTML = '<option value="">-- ' + placeholder + ' --</option>';
            data.forEach(item => {
                const opt = document.createElement('option');
                opt.value = item.id;
                opt.textContent = labelFn ? labelFn(item) : (item.name || item.code || item);
                sel.appendChild(opt);
            });
        }

        // C26: Populate satuan_masuk with only base unit + units with conversion rules
        function populateSatuanMasuk(product) {
            const sel = document.getElementById('satuan_masuk');
            sel.innerHTML = '<option value="">-- Pilih Satuan --</option>';

            const baseUnitId = product?.base_unit_id;
            const convRules = productConversions[product?.id] || [];

            // Add base unit first (always relevant)
            if (baseUnitId) {
                const baseUnit = units.find(u => u.id == baseUnitId);
                if (baseUnit) {
                    const opt = document.createElement('option');
                    opt.value = baseUnit.id;
                    opt.textContent = baseUnit.abbreviation || baseUnit.name;
                    opt.selected = true;
                    sel.appendChild(opt);
                }
            }

            // Add units with conversion rules (factor >= 1 = larger than base)
            convRules.forEach(r => {
                const factor = parseFloat(r.factor ?? r.conversion_factor);
                if (!factor || factor <= 0) return;
                // Direct rule: from_unit → base_unit (factor means from_unit = factor × base_unit)
                if (String(r.to_unit_id) === String(baseUnitId)) {
                    const unit = units.find(u => u.id == r.from_unit_id);
                    if (unit) {
                        const opt = document.createElement('option');
                        opt.value = unit.id;
                        opt.textContent = unit.abbreviation || unit.name;
                        sel.appendChild(opt);
                    }
                }
                // Reverse rule: base_unit → to_unit (factor means base = factor × to_unit)
                if (String(r.from_unit_id) === String(baseUnitId)) {
                    const unit = units.find(u => u.id == r.to_unit_id);
                    if (unit) {
                        const opt = document.createElement('option');
                        opt.value = unit.id;
                        opt.textContent = unit.abbreviation || unit.name;
                        sel.appendChild(opt);
                    }
                }
            });
        }

        function generateReceiptNumber() {
            const now = new Date();
            const dd = String(now.getDate()).padStart(2, '0');
            const mm = String(now.getMonth() + 1).padStart(2, '0');
            const yy = String(now.getFullYear()).slice(2);
            // Simple sequential: use timestamp last 3 digits
            const seq = String(Date.now()).slice(-3);
            document.getElementById('no_bon').value = 'BON-' + dd + mm + yy + '-' + seq;
        }

        async function selectWarehouse(warehouseId) {
            document.getElementById('warehouse_pemilik').value = warehouseId;
            warehouses.forEach(w => {
                const btn = document.getElementById('btn_' + w.id);
                if (btn) {
                    btn.className = w.id == warehouseId
                        ? 'py-2.5 text-xs font-bold rounded-xl border-2 border-emerald-600 bg-emerald-50 text-emerald-800 transition-all focus:outline-none'
                        : 'py-2.5 text-xs font-bold rounded-xl border border-slate-200 bg-white text-slate-600 hover:border-slate-350 transition-all focus:outline-none';
                }
            });
            await updateProductDetails();
        }

        async function updateProductDetails() {
            const prodId = document.getElementById('prod_select').value;
            selectedProduct = products.find(p => p.id == prodId);

            if (!selectedProduct) {
                document.getElementById('kode_batch').value = '';
                document.getElementById('hasil_konversi').value = '';
                document.getElementById('satuan_masuk').innerHTML = '<option value="">-- Pilih Satuan --</option>';
                const hasilInput = document.getElementById('hasil_konversi');
                if (hasilInput) hasilInput.className = hasilInput.className.replace(/text-rose-500/g, 'text-slate-500');
                document.getElementById('harga_beli').value = 0;
                return;
            }

            // Fetch full product detail to obtain unit conversion rules (fallback if not in products list).
            if (!productConversions[prodId]) {
                try {
                    const res = await fetch(`/api/products/${prodId}`);
                    const detail = await res.json();
                    const detailData = detail.data || detail;
                    const conv = detailData.unit_conversions || detailData.unitConversions;
                    if (conv) {
                        productConversions[prodId] = conv;
                    } else {
                        productConversions[prodId] = [];
                    }
                } catch (e) {
                    console.error('load product conversions:', e);
                    productConversions[prodId] = [];
                }
            }

            // Auto-fill buy price
            document.getElementById('harga_beli').value = selectedProduct.last_unit_cost ?? 0;

            // C26: Populate satuan_masuk with only base unit + units with conversion rules
            populateSatuanMasuk(selectedProduct);

            // Generate batch code (use warehouse code for clarity)
            const warehouseId = document.getElementById('warehouse_pemilik').value;
            const warehouse = warehouses.find(w => w.id == warehouseId);
            const whCode = warehouse?.code || '';
            const now = new Date();
            const dateStr = String(now.getFullYear()) +
                String(now.getMonth() + 1).padStart(2, '0') +
                String(now.getDate()).padStart(2, '0');
            document.getElementById('kode_batch').value = 'BCH-' + (selectedProduct.sku || 'XXX') + '-' + whCode + '-' + dateStr;

            calculateConversion();
        }

        function calculateConversion() {
            const hasilInput = document.getElementById('hasil_konversi');
            if (!selectedProduct) return;

            const qty = parseFloat(document.getElementById('qty_masuk').value) || 0;
            const unitId = document.getElementById('satuan_masuk').value;

            if (!qty || !unitId) {
                hasilInput.value = '';
                hasilInput.className = hasilInput.className.replace(/text-rose-500/g, 'text-slate-500');
                return;
            }

            const selectedUnit = units.find(u => u.id == unitId);
            const baseUnit = selectedProduct.base_unit || 'Pcs';
            const unitLabel = selectedUnit ? (selectedUnit.abbreviation || selectedUnit.name) : (unitId || '');

            const baseUnitId = selectedProduct.base_unit_id;
            const isBase = String(unitId) === String(baseUnitId);

            if (isBase) {
                hasilInput.value = qty + ' ' + baseUnit;
                hasilInput.className = hasilInput.className.replace(/text-rose-500/g, 'text-slate-500');
                return;
            }

            const factor = getConversionFactor(selectedProduct, unitId);
            if (factor === null) {
                // No conversion rule — show red error text, block adding the row
                hasilInput.value = 'Belum ada aturan konversi ' + unitLabel + ' → ' + baseUnit;
                hasilInput.className = hasilInput.className.replace(/text-slate-500/g, 'text-rose-500');
                return;
            }

            const baseQty = qty * factor;
            hasilInput.value = qty + ' ' + unitLabel + ' = ' + baseQty + ' ' + baseUnit;
            hasilInput.className = hasilInput.className.replace(/text-rose-500/g, 'text-slate-500');
        }

function renderTable() {
            const tbody = document.getElementById('items_tbody');
            tbody.innerHTML = '';
            if (addedItems.length === 0) {
                tbody.innerHTML = '<tr><td colspan="9" class="px-6 py-8 text-center text-slate-400">Belum ada item</td></tr>';
                document.getElementById('item_count').innerText = '0 Item';
            } else {
                addedItems.forEach((item, index) => {
                    const tr = document.createElement('tr');
                    tr.className = 'hover:bg-slate-50/40 transition-colors';
                    tr.innerHTML = `
                    <td class="px-6 py-4 text-slate-400 font-normal">${index + 1}</td>
                    <td class="px-6 py-4">
                        <div class="font-bold text-slate-800">${item.prodName}</div>
                        <div class="text-[10px] text-slate-400 mt-0.5">${item.sku}</div>
                    </td>
                    <td class="px-6 py-4">${item.qty} ${item.unitName}</td>
                    <td class="px-6 py-4 font-bold text-emerald-800">${item.conversionQty} ${item.baseUnit}</td>
                    <td class="px-6 py-4 text-slate-500 font-mono">${item.batchCode}</td>
                    <td class="px-6 py-4 text-slate-800">${item.rakCode}</td>
                    <td class="px-6 py-4 text-center text-xs font-semibold text-slate-700">${item.discountPercent ?? 0}% + ${item.secondDiscountPercent ?? 0}%</td>
                    <td class="px-6 py-4 text-center">
                        <div class="flex items-center justify-center gap-1.5">
                            <button type="button" onclick="moveItemUp(${index})" title="Pindah Atas" class="px-1.5 py-0.5 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded text-xs font-bold">▲</button>
                            <button type="button" onclick="moveItemDown(${index})" title="Pindah Bawah" class="px-1.5 py-0.5 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded text-xs font-bold">▼</button>
                            <button type="button" onclick="removeItem(${index})" class="text-rose-600 hover:text-rose-800 font-bold focus:outline-none cursor-pointer ml-1">Hapus</button>
                        </div>
                    </td>`;
                    tbody.appendChild(tr);
                });
                document.getElementById('item_count').innerText = addedItems.length + ' Item';
            }
            calculateTotalAkhir();
        }

        function moveItemUp(index) {
            if (index <= 0) return;
            const temp = addedItems[index];
            addedItems[index] = addedItems[index - 1];
            addedItems[index - 1] = temp;
            renderTable();
        }

        function moveItemDown(index) {
            if (index >= addedItems.length - 1) return;
            const temp = addedItems[index];
            addedItems[index] = addedItems[index + 1];
            addedItems[index + 1] = temp;
            renderTable();
        }

        function removeItem(index) {
            addedItems.splice(index, 1);
            renderTable();
        }

        async function addItemToTable() {
            const prodId = document.getElementById('prod_select').value;
            if (!prodId) { SwalError('Kesalahan', 'Pilih produk terlebih dahulu!'); return; }

            const p = products.find(x => x.id == prodId);
            const qty = parseFloat(document.getElementById('qty_masuk').value) || 0;
            if (qty <= 0) { SwalError('Kesalahan', 'Isi jumlah yang valid!'); return; }

            const unitId = document.getElementById('satuan_masuk').value;
            if (!unitId) { SwalError('Kesalahan', 'Pilih satuan!'); return; }

            const unit = units.find(u => u.id == unitId);

            // Ensure conversions are loaded
            if (!productConversions[prodId]) {
                try {
                    const res = await fetch(`/api/products/${prodId}`);
                    const detail = await res.json();
                    const detailData = detail.data || detail;
                    const conv = detailData.unit_conversions || detailData.unitConversions;
                    if (conv) {
                        productConversions[prodId] = conv;
                    } else {
                        productConversions[prodId] = [];
                    }
                } catch (e) {
                    console.error('load product conversions:', e);
                    productConversions[prodId] = [];
                }
            }

            const baseUnitId = p.base_unit_id;
            const isBase = String(unitId) === String(baseUnitId);
            let convQty = qty;
            if (!isBase) {
                const factor = getConversionFactor(p, unitId);
                if (factor === null) {
                    const selUnit = units.find(u => u.id == unitId);
                    const unitLbl = selUnit ? (selUnit.abbreviation || selUnit.name) : unitId;
                    const baseLbl = p.base_unit || 'Pcs';
                    SwalError('Kesalahan', 'Belum ada aturan konversi ' + unitLbl + ' → ' + baseLbl + '. Hubungi admin.');
                    return;
                }
                convQty = qty * factor;
            }

            const rackId = document.getElementById('rak_select').value;
            const rack = rackLocations.find(r => r.id == rackId);
            const batchCode = document.getElementById('kode_batch').value;
            const warehouseId = document.getElementById('warehouse_pemilik').value;
            const hargaBeli = parseFloat(document.getElementById('harga_beli').value) || 0;
            const discountPercent = parseFloat(document.getElementById('disc1').value) || 0;
            const secondDiscountPercent = parseFloat(document.getElementById('disc2').value) || 0;

            addedItems.push({
                productId: p.id,
                prodName: p.name,
                sku: p.sku || '',
                qty: qty,
                unitId: unitId,
                unitName: unit ? (unit.abbreviation || unit.name) : '-',
                conversionQty: convQty,
                baseUnit: p.base_unit,
                batchCode: batchCode,
                rakId: rackId,
                rakCode: rack ? rack.code : '-',
                buyPrice: hargaBeli,
                warehouseId: warehouseId,
                discountPercent: discountPercent,
                secondDiscountPercent: secondDiscountPercent,
            });

            renderTable();

            // Reset form
            document.getElementById('qty_masuk').value = 1;
            document.getElementById('satuan_masuk').value = '';
            document.getElementById('harga_beli').value = p.last_unit_cost ?? 0;
            document.getElementById('disc1').value = 0;
            document.getElementById('disc2').value = 0;
            document.getElementById('prod_select').value = '';
            document.getElementById('hasil_konversi').value = '';
            document.getElementById('kode_batch').value = '';
            selectedProduct = null;
        }

        // Sync PPN (Rp) from PPN (%) — only fires when the percent field is edited,
        // so editing the nominal directly still works without being overwritten.
        function syncPajakFromPersen() {
            const persen = parseFloat(document.getElementById('pajak_persen')?.value) || 0;
            if (persen <= 0) return;

            // Recompute taxable base: subtotal of items (after per-item discount)
            // minus invoice deduction, plus other costs
            const subtotal = addedItems.reduce((sum, item) => {
                const total = item.qty * item.buyPrice;
                const afterDisc1 = total * (1 - (item.discountPercent || 0) / 100);
                const afterDisc2 = afterDisc1 * (1 - (item.secondDiscountPercent || 0) / 100);
                return sum + afterDisc2;
            }, 0);

            const potFaktur = parseFloat(document.getElementById('pot_faktur')?.value) || 0;
            const biayaLain = parseFloat(document.getElementById('biaya_lain')?.value) || 0;
            const taxable = subtotal - potFaktur + biayaLain;

            const nominal = Math.round(taxable * persen / 100 * 100) / 100;
            document.getElementById('pajak_nominal').value = nominal;

            calculateTotalAkhir();
        }

        // ── Calculate Total Akhir ──
        // total_akhir = Σ total_price item (after per-item discount) - pot_faktur + biaya_lain + pajak_nominal
        function calculateTotalAkhir() {
            const subtotal = addedItems.reduce((sum, item) => {
                const total = item.qty * item.buyPrice;
                const afterDisc1 = total * (1 - (item.discountPercent || 0) / 100);
                const afterDisc2 = afterDisc1 * (1 - (item.secondDiscountPercent || 0) / 100);
                return sum + afterDisc2;
            }, 0);

            const potFaktur = parseFloat(document.getElementById('pot_faktur')?.value) || 0;
            const biayaLain = parseFloat(document.getElementById('biaya_lain')?.value) || 0;
            const pajakNominal = parseFloat(document.getElementById('pajak_nominal')?.value) || 0;

            const totalAkhir = subtotal - potFaktur + biayaLain + pajakNominal;
            document.getElementById('total_akhir').value = totalAkhir.toLocaleString('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        }

        async function submitPenerimaan() {
            if (addedItems.length === 0) {
                SwalError('Kesalahan', 'Tidak ada item untuk disimpan!');
                return;
            }

            const supplierId = document.getElementById('supplier_select').value;
            if (!supplierId) { SwalError('Kesalahan', 'Pilih supplier!'); return; }

            const warehouseId = document.getElementById('warehouse_pemilik').value;
            if (!warehouseId) { SwalError('Kesalahan', 'Pilih gudang!'); return; }

            const receiptNumber = document.getElementById('no_bon').value;

            const confirmed = await SwalConfirm('Simpan Penerimaan?', `Simpan penerimaan barang dengan ${addedItems.length} item?`, 'question', 'Simpan');
            if (!confirmed) return;

            const btn = document.querySelector('button[onclick="submitPenerimaan()"]');
            btn.disabled = true;
            btn.textContent = 'Menyimpan...';

            try {
                const res = await fetch('/api/warehouse/receiving', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || ''
                    },
                    body: JSON.stringify({
                        receipt_number: receiptNumber,
                        supplier_id: parseInt(supplierId),
                        warehouse_id: parseInt(warehouseId),
                        received_date: new Date(Date.now() + 7*60*60*1000).toISOString().split('T')[0],
                        notes: '',
                        no_faktur: document.getElementById('no_faktur')?.value || null,
                        pot_faktur: parseFloat(document.getElementById('pot_faktur')?.value) || 0,
                        pajak_persen: parseFloat(document.getElementById('pajak_persen')?.value) || 0,
                        pajak_nominal: parseFloat(document.getElementById('pajak_nominal')?.value) || 0,
                        biaya_lain: parseFloat(document.getElementById('biaya_lain')?.value) || 0,
                        items: addedItems.map((item, idx) => ({
                            product_id: parseInt(item.productId),
                            quantity: item.qty,
                            unit_id: parseInt(item.unitId),
                            purchase_price: item.buyPrice,
                            discount_percent: item.discountPercent ?? 0,
                            second_discount_percent: item.secondDiscountPercent ?? 0,
                            rack_location_id: item.rakId ? parseInt(item.rakId) : null,
                            sort_order: idx,
                        }))
                    })
                });

                const data = await res.json();
                if (data.success) {
                    // E3-07: show success toast, delay redirect ~1.2s so the message is visible
                    Swal.fire({
                        icon: 'success',
                        title: 'Berhasil',
                        text: 'Penerimaan barang tersimpan (No: ' + (data.data.receipt_number || data.data.no_bon || '-') + ')',
                        timer: 1200,
                        showConfirmButton: false,
                        timerProgressBar: true,
                    });
                    setTimeout(() => {
                        window.location.href = '{{ route("dashboard.warehouse") }}';
                    }, 1200);
                } else {
                    SwalError('Gagal', data.message || 'Kesalahan tidak diketahui');
                }
            } catch (e) {
                console.error('submitPenerimaan:', e);
                SwalError('Kesalahan', e.message);
            } finally {
                btn.disabled = false;
                btn.textContent = 'Simpan & Daftarkan Stok';
            }
        }

        async function openQuickEditModal() {
            const prodId = document.getElementById('prod_select').value;
            if (!prodId) {
                Swal.fire({ icon: 'warning', title: 'Pilih Produk', text: 'Pilih produk terlebih dahulu sebelum mengedit master data.' });
                return;
            }

            const p = products.find(item => item.id == prodId);
            if (!p) return;

            // Fetch current barcodes from product detail API
            let originalBarcodes = [];
            try {
                const detailRes = await fetch(`/api/products/${prodId}`);
                const detail = await detailRes.json();
                const barcodes = detail?.barcodes || detail?.data?.barcodes || [];
                originalBarcodes = barcodes.map(b => typeof barcodes[0] === 'object' ? b.barcode : b).filter(b => b);
            } catch (e) {
                console.error('fetch barcodes:', e);
            }

            const currentBarcode = originalBarcodes.length > 0 ? originalBarcodes[0] : '';

            const { value: formValues } = await Swal.fire({
                title: 'Quick Edit Master Produk',
                html:
                    `<div class="space-y-3 text-left">
                        <div>
                            <label class="block text-xs font-bold text-slate-600 mb-1">Nama Produk</label>
                            <input id="swal-prod-name" class="swal2-input !m-0 !w-full" value="${p.name}">
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-slate-600 mb-1">Barcode Utama</label>
                            <input id="swal-prod-barcode" class="swal2-input !m-0 !w-full" value="${currentBarcode}" placeholder="Barcode">
                            <small class="text-slate-400">${originalBarcodes.length > 1 ? '(Produk memiliki ' + originalBarcodes.length + ' barcode. Semua akan dipertahankan.)' : ''}</small>
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-slate-600 mb-1">Harga Modal / HPP (Rp)</label>
                            <input id="swal-prod-hpp" type="number" min="0" step="any" class="swal2-input !m-0 !w-full" value="" placeholder="Kosongkan bila tidak diubah">
                        </div>
                    </div>`,
                focusConfirm: false,
                showCancelButton: true,
                confirmButtonText: 'Simpan Perubahan',
                cancelButtonText: 'Batal',
                confirmButtonColor: '#10b981',
                preConfirm: () => {
                    return {
                        name: document.getElementById('swal-prod-name').value,
                        barcode: document.getElementById('swal-prod-barcode').value,
                        hpp: document.getElementById('swal-prod-hpp').value,
                    };
                }
            });

            if (formValues) {
                // Decide whether to send barcodes:
                // - If barcode unchanged (same as what was displayed), don't send key → preserves existing
                // - Otherwise, send full list with edited barcode replacing/added
                const newData = {
                    name: formValues.name
                };
                // HPP is not returned by the product list, so the field starts empty:
                // send it only when the user typed a value (absent key = stored HPP untouched).
                const hppTyped = String(formValues.hpp ?? '').trim();
                if (hppTyped !== '') newData.hpp = parseFloat(hppTyped);

                const inputBarcode = formValues.barcode;
                const barcodeChanged = inputBarcode !== currentBarcode;

                if (barcodeChanged) {
                    // Either add new barcode or replace the first one
                    let finalBarcodes = [];
                    if (originalBarcodes.length > 0 && currentBarcode) {
                        // Replace first with new, keep rest
                        finalBarcodes = [inputBarcode, ...originalBarcodes.slice(1)].filter(b => b);
                    } else if (inputBarcode) {
                        // No original barcodes, add new one
                        finalBarcodes = [inputBarcode];
                    }
                    if (finalBarcodes.length > 0) {
                        newData.barcodes = finalBarcodes;
                    }
                    // Never send empty array
                }

                try {
                    const res = await fetch(`/api/products/${prodId}`, {
                        method: 'PUT',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || ''
                        },
                        body: JSON.stringify(newData)
                    });

                    if (res.ok) {
                        Swal.fire({ icon: 'success', title: 'Berhasil', text: 'Master data produk berhasil diperbarui!', timer: 1500, showConfirmButton: false });
                        await reloadMasterKeepingBon(prodId);
                    } else {
                        Swal.fire({ icon: 'error', title: 'Gagal', text: 'Gagal memperbarui master produk.' });
                    }
                } catch (e) {
                    Swal.fire({ icon: 'error', title: 'Error', text: e.message });
                }
            }
        }

        let categoriesCache = null, brandsCache = null;

        // HTML escape helper for interpolating user data into form fields
        const escHtml = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));

        async function openNewItemModal(prefill = {}) {
            // Fetch categories (cached)
            if (categoriesCache === null) {
                try {
                    const res = await fetch('/api/categories');
                    if (!res.ok) {
                        if (res.status === 403) {
                            SwalError('Tidak ada izin', 'Anda tidak memiliki izin membuat item baru. Hubungi admin.');
                            return null;
                        }
                        throw new Error('HTTP ' + res.status);
                    }
                    const data = await res.json();
                    categoriesCache = Array.isArray(data) ? data : (data.data || []);
                } catch (e) {
                    SwalError('Gagal', 'Gagal memuat kategori: ' + e.message);
                    categoriesCache = [];
                }
            }
            // Fetch brands (cached)
            if (brandsCache === null) {
                try {
                    const res = await fetch('/api/brands');
                    if (!res.ok) {
                        if (res.status === 403) {
                            SwalError('Tidak ada izin', 'Anda tidak memiliki izin membuat item baru. Hubungi admin.');
                            return null;
                        }
                        throw new Error('HTTP ' + res.status);
                    }
                    const data = await res.json();
                    brandsCache = Array.isArray(data) ? data : (data.data || []);
                } catch (e) {
                    SwalError('Gagal', 'Gagal memuat merek: ' + e.message);
                    brandsCache = [];
                }
            }

            const categoryOptions = categoriesCache.map(c => '<option value="' + escHtml(c.id) + '">' + escHtml(c.name) + '</option>').join('');
            const brandOptions = brandsCache.map(b => '<option value="' + escHtml(b.id) + '">' + escHtml(b.name) + '</option>').join('');
            const unitOptions = units.map(u => '<option value="' + escHtml(u.id) + '">' + escHtml(u.abbreviation) + '</option>').join('');
            const rackOptions = (rackLocations || []).map(r => '<option value="' + escHtml(r.id) + '">' + escHtml(r.code) + '</option>').join('');

            const { isConfirmed, value: result } = await Swal.fire({
                title: 'Item Baru',
                width: 560,
                html:
                    `<div class="space-y-3 text-left">
                        <div>
                            <label class="block text-xs font-bold text-slate-600 mb-1">Nama Produk</label>
                            <input id="swal-new-name" class="swal2-input !m-0 !w-full" value="${escHtml(prefill.name || '')}" placeholder="Misal: Oli Shell Advance Ultra 10W-40">
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-slate-600 mb-1">SKU / Kode (opsional)</label>
                            <input id="swal-new-sku" class="swal2-input !m-0 !w-full" value="${escHtml(prefill.sku || '')}" placeholder="Opsional (auto-generated)">
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-slate-600 mb-1">Barcode (pisahkan dengan titik koma)</label>
                            <input id="swal-new-barcode" class="swal2-input !m-0 !w-full" placeholder="Misal: 8801234567;8801234568">
                        </div>

                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label class="block text-xs font-bold text-slate-600 mb-1">Kategori</label>
                                <select id="swal-new-category" class="swal2-select !m-0 !w-full">
                                    <option value="">Pilih Kategori</option>
                                    ${categoryOptions}
                                </select>
                            </div>
                            <div>
                                <label class="block text-xs font-bold text-slate-600 mb-1">Satuan Dasar</label>
                                <select id="swal-new-unit" class="swal2-select !m-0 !w-full">
                                    <option value="">Pilih Satuan</option>
                                    ${unitOptions}
                                </select>
                            </div>
                        </div>
                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label class="block text-xs font-bold text-slate-600 mb-1">Merek (opsional)</label>
                                <select id="swal-new-brand" class="swal2-select !m-0 !w-full">
                                    <option value="">Tanpa Merek</option>
                                    ${brandOptions}
                                </select>
                            </div>
                            <div>
                                <label class="block text-xs font-bold text-slate-600 mb-1">Rak (opsional)</label>
                                <select id="swal-new-rak" class="swal2-select !m-0 !w-full">
                                    <option value="">Tanpa Rak</option>
                                    ${rackOptions}
                                </select>
                            </div>
                        </div>
                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label class="block text-xs font-bold text-slate-600 mb-1">Harga Eceran/HET (Tier 1)</label>
                                <input id="swal-new-t1" type="number" min="0" step="any" class="swal2-input !m-0 !w-full" placeholder="Contoh: 165000">
                            </div>
                            <div>
                                <label class="block text-xs font-bold text-slate-600 mb-1">Tier 2 (Bengkel)</label>
                                <input id="swal-new-t2" type="number" min="0" step="any" class="swal2-input !m-0 !w-full" placeholder="Contoh: 155000">
                            </div>
                        </div>
                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label class="block text-xs font-bold text-slate-600 mb-1">Tier 3 (Jual)</label>
                                <input id="swal-new-t3" type="number" min="0" step="any" class="swal2-input !m-0 !w-full" placeholder="Contoh: 145000">
                            </div>
                            <div>
                                <label class="block text-xs font-bold text-slate-600 mb-1">Tier 4 (Langganan)</label>
                                <input id="swal-new-t4" type="number" min="0" step="any" class="swal2-input !m-0 !w-full" placeholder="Contoh: 135000">
                            </div>
                        </div>
                    </div>`,
                focusConfirm: false,
                showCancelButton: true,
                confirmButtonText: 'Simpan',
                cancelButtonText: 'Batal',
                confirmButtonColor: '#10b981',
                preConfirm: async () => {
                    // Read ALL fields from the form
                    const name = document.getElementById('swal-new-name').value.trim();
                    const sku = document.getElementById('swal-new-sku').value.trim();
                    const barcodeInput = document.getElementById('swal-new-barcode').value.trim();
                    const categoryId = document.getElementById('swal-new-category').value;
                    const brandId = document.getElementById('swal-new-brand').value;
                    const unitId = document.getElementById('swal-new-unit').value;
                    const rackId = document.getElementById('swal-new-rak').value;
                    const t1 = document.getElementById('swal-new-t1').value;
                    const t2 = document.getElementById('swal-new-t2').value;
                    const t3 = document.getElementById('swal-new-t3').value;
                    const t4 = document.getElementById('swal-new-t4').value;

                    // Validation
                    if (!name) { Swal.showValidationMessage('Nama produk wajib diisi'); return false; }
                    if (!categoryId) { Swal.showValidationMessage('Kategori wajib dipilih'); return false; }
                    if (!unitId) { Swal.showValidationMessage('Satuan dasar wajib dipilih'); return false; }
                    for (const [label, val] of [['Tier 1', t1], ['Tier 2', t2], ['Tier 3', t3], ['Tier 4', t4]]) {
                        if (val === '' || isNaN(Number(val)) || Number(val) < 0) {
                            Swal.showValidationMessage(label + ' harus angka non-negatif'); return false;
                        }
                    }

                    // Build barcodes array (split by ';', trim, dedupe)
                    const barcodes = barcodeInput ? barcodeInput.split(';').map(b => b.trim()).filter(Boolean) : [];
                    const barcodesSet = new Set();
                    const barcodesFinal = [];
                    barcodes.forEach(b => { if (b && !barcodesSet.has(b)) { barcodesSet.add(b); barcodesFinal.push(b); } });

                    // Build payload
                    const payload = {
                        name,
                        sku: sku || undefined,
                        category_id: parseInt(categoryId),
                        base_unit_id: parseInt(unitId),
                        product_type: 'product',
                        price_tier_1: parseFloat(t1),
                        price_tier_2: parseFloat(t2),
                        price_tier_3: parseFloat(t3),
                        price_tier_4: parseFloat(t4),
                    };
                    if (brandId) payload.brand_id = parseInt(brandId);
                    if (rackId) payload.rack_location_id = parseInt(rackId);
                    if (barcodesFinal.length > 0) payload.barcodes = barcodesFinal;

                    // POST to API
                    try {
                        const res = await fetch('/api/products', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || ''
                            },
                            body: JSON.stringify(payload)
                        });

                        if (res.status === 403) {
                            Swal.showValidationMessage('Tidak ada izin. Anda tidak memiliki izin membuat item baru. Hubungi admin.');
                            return false;
                        }

                        if (res.status === 422) {
                            const err = await res.json().catch(() => ({}));
                            const msg = err.errors ? Object.values(err.errors).flat().join(' ') : (err.message || 'Validasi gagal');
                            Swal.showValidationMessage(msg);
                            return false;
                        }

                        if (!res.ok) {
                            const err = await res.json().catch(() => ({}));
                            Swal.showValidationMessage(err.message || 'Gagal membuat item baru');
                            return false;
                        }

                        const created = await res.json();
                        return created;
                    } catch (e) {
                        Swal.showValidationMessage('Error: ' + e.message);
                        return false;
                    }
                }
            });

            if (!isConfirmed) return null;

            // Success path after dialog closes
            const created = result;
            if (!created) return null;

            Swal.fire({ icon: 'success', title: 'Berhasil', text: 'Item baru berhasil dibuat!', timer: 1500, showConfirmButton: false });
            await reloadMasterKeepingBon(created.id);
            return created;
        }

        // ── Load XLSX Library ──
        (function loadXlsx() {
            if (typeof XLSX !== 'undefined') return;
            const s = document.createElement('script');
            s.src = 'https://cdn.sheetjs.com/xlsx-0.20.2/package/dist/xlsx.full.min.js';
            s.onload = () => console.log('XLSX loaded');
            document.head.appendChild(s);
        })();

        // ── Excel Import (adapted for receiving page model) ──
        // Import pushes into addedItems[] then calls renderTable() — same path
        // as addItemToTable(). Direct DOM injection would bypass submitPenerimaan().

        // Parse Indonesian number format: "211.000" -> 211000, "211.000,50" -> 211000.50
        // ponytail: only dot=thousands/comma=decimal; add space-aware grouping when needed
        function parseIndonesianNumber(val) {
            if (val === null || val === undefined) return null;
            const s = String(val).trim();
            if (s === '') return null;
            const hasDot = s.indexOf('.') !== -1;
            const hasComma = s.indexOf(',') !== -1;
            if (hasDot && hasComma) {
                // "211.000,50" -> strip dots, comma to dot
                const parsed = parseFloat(s.replace(/\./g, '').replace(',', '.'));
                return isNaN(parsed) ? null : parsed;
            } else if (hasDot) {
                // Check if it's a valid thousands format: ^\\d{1,3}(\\.\\d{3})+$
                // Examples: "211.000" -> true, "1.250.000" -> true, "1.234.567.890" -> true, "1.5" -> false
                const thousandsPattern = /^\d{1,3}(\.\d{3})+$/;
                if (thousandsPattern.test(s)) {
                    // All dots are thousand separators
                    const parsed = parseFloat(s.replace(/\./g, ''));
                    return isNaN(parsed) ? null : parsed;
                }
                // Otherwise, parseFloat treats it as decimal (e.g., "1.5" -> 1.5)
                const parsedDot = parseFloat(s);
                return isNaN(parsedDot) ? null : parsedDot;
            } else if (hasComma) {
                // "211,50" -> decimal
                const parsed = parseFloat(s.replace(',', '.'));
                return isNaN(parsed) ? null : parsed;
            }
            const parsedPlain = parseFloat(s);
            return isNaN(parsedPlain) ? null : parsedPlain;
        }

        window.importExcel = async function(ev) {
            const file = ev.target.files[0];
            if (!file) return;
            document.getElementById('receiving-excel-name').textContent = file.name;
            const reader = new FileReader();
            reader.onload = async function(e) {
                try {
                    if (typeof XLSX === 'undefined') {
                        SwalError('Kesalahan', 'Library XLSX belum dimuat. Coba pilih file lagi dalam beberapa detik.');
                        return;
                    }
                    const data = new Uint8Array(e.target.result);
                    const workbook = XLSX.read(data, { type: 'array' });
                    const sheet = workbook.Sheets[workbook.SheetNames[0]];
                    const rows = XLSX.utils.sheet_to_json(sheet);
                    if (!rows.length) return showToast('File kosong atau format tidak dikenali', 'error');

                    // Validate headers: require recognisable column names
                    const allHeaders = Object.keys(rows[0] || {}).join('|').toLowerCase();
                    const hasKodeItem = /kode.*item|sku/.test(allHeaders) || rows[0]['Kode Item'] !== undefined || rows[0]['SKU'] !== undefined;
                    const hasJumlah = /jumlah|qty|quantity/.test(allHeaders) || rows[0]['Jumlah'] !== undefined || rows[0]['Qty'] !== undefined;
                    const hasSatuan = /satuan|unit/.test(allHeaders) || rows[0]['Satuan'] !== undefined || rows[0]['Unit'] !== undefined;
                    const hasHarga = /harga|price/.test(allHeaders) || rows[0]['Harga'] !== undefined;

                    if (!hasKodeItem || !hasJumlah || !hasSatuan || !hasHarga) {
                        return showToast('Header kolom tidak dikenali (butuh: Kode Item, Jumlah, Satuan, Harga)', 'error');
                    }

                    const warehouseId = document.getElementById('warehouse_pemilik').value;
                    const warehouse = warehouses.find(w => w.id == warehouseId);
                    const whCode = warehouse?.code || '';
                    const now = new Date();
                    const dateStr = String(now.getFullYear()) +
                        String(now.getMonth() + 1).padStart(2, '0') +
                        String(now.getDate()).padStart(2, '0');

                    let addedCount = 0;
                    const errors = [];
                    const unknownRows = [];

                    rows.forEach((row, idx) => {
                        const result = fillTrItem(row, idx + 2, warehouseId, whCode, dateStr);
                        if (result === true) {
                            addedCount++;
                        } else if (result.unknown) {
                            unknownRows.push({ rowNum: result.rowNum, kode: result.unknown.kode, nama: result.unknown.nama, row });
                            errors.push({ rowNum: result.rowNum, msg: result.msg });
                        } else {
                            errors.push(result);
                        }
                    });

                    renderTable();

                    if (errors.length) {
                        await SwalError('Import dengan Error', errors.map(e => 'Baris ' + e.rowNum + ': ' + e.msg).join('\n'));
                    }
                    if (addedCount > 0) {
                        showToast('Import berhasil: ' + addedCount + ' baris', 'success');
                    } else if (!errors.length) {
                        showToast('Tidak ada data yang dapat diimpor', 'warning');
                    }

                    // Handle unknown product codes: offer to create them
                    if (unknownRows.length) {
                        // Get unique codes in order of first appearance
                        const seenCodes = new Set();
                        const uniqueUnknown = [];
                        for (const u of unknownRows) {
                            if (!seenCodes.has(u.kode)) {
                                seenCodes.add(u.kode);
                                uniqueUnknown.push(u);
                            }
                        }

                        const shouldCreate = await Swal.fire({
                            icon: 'question',
                            title: 'Item belum terdaftar',
                            text: uniqueUnknown.length + ' kode belum terdaftar. Buat item baru sekarang?',
                            showCancelButton: true,
                            confirmButtonText: 'Buat Item Baru',
                            cancelButtonText: 'Lewati',
                            confirmButtonColor: '#10b981'
                        });

                        if (shouldCreate.isConfirmed) {
                            let anyCreated = false;
                            for (const u of uniqueUnknown) {
                                const created = await openNewItemModal({ sku: u.kode, name: u.nama || u.kode });
                                if (!created) break; // User cancelled or failed
                                anyCreated = true;
                            }
                            // Re-run fillTrItem for ALL unknown rows (only those whose product now exists will succeed)
                            if (anyCreated) {
                                let newAdded = 0, newFailed = 0;
                                for (const u of unknownRows) {
                                    const result = fillTrItem(u.row, u.rowNum, warehouseId, whCode, dateStr);
                                    if (result === true) {
                                        addedCount++;
                                        newAdded++;
                                    } else {
                                        newFailed++;
                                    }
                                }
                                renderTable();
                                showToast('Item baru: ' + newAdded + ' berhasil ditambahkan, ' + newFailed + ' gagal', newAdded > 0 ? 'success' : 'error');
                            }
                        }
                    }
                } catch(ex) { showToast('Gagal import Excel: ' + ex.message, 'error'); }
            };
            reader.readAsArrayBuffer(file);
        };

        function fillTrItem(row, rowNum, warehouseId, whCode, dateStr) {
            // Product / SKU matching — EXACT match only (case-insensitive, trimmed)
            const kode = String(row['Kode Item'] || row['Kode'] || row['SKU'] || row['sku'] || '').trim();
            const nama = row['Nama Item'] || row['Nama'] || row['Nama Produk'] || row['name'] || '';
            let prod = null;
            if (kode) {
                const lowerKode = kode.toLowerCase();
                prod = products.find(p =>
                    (p.sku && p.sku.toLowerCase() === lowerKode) ||
                    (p.barcodes && p.barcodes.some(b => (b.barcode || '').toLowerCase() === lowerKode))
                );
            }
            if (!prod) {
                return { rowNum, msg: 'Kode "' + kode + '" tidak ditemukan', unknown: { kode, nama } };
            }

            // Qty
            const qtyRaw = row['Jumlah'] || row['Qty'] || row['quantity'];
            const qty = parseIndonesianNumber(qtyRaw);
            if (qty === null || qty <= 0) {
                return { rowNum, msg: 'Jumlah tidak valid pada baris ' + rowNum };
            }

            // Unit matching (fallback to product's base unit)
            let unitId = prod.base_unit_id || '';
            let unitName = prod.base_unit || '-';
            const unitRaw = row['Satuan'] || row['Unit'] || row['unit'];
            if (unitRaw) {
                const unitStr = String(unitRaw).trim().toLowerCase();
                const matched = units.find(u => {
                    const abbr = (u.abbreviation || '').toLowerCase();
                    const nm = (u.name || '').toLowerCase();
                    return abbr === unitStr || nm === unitStr;
                });
                if (matched) {
                    unitId = matched.id;
                    unitName = matched.abbreviation || matched.name;
                }
            }

            // Price (harga beli)
            const priceRaw = row['Harga'] || row['Price'] || row['price'];
            const buyPrice = parseIndonesianNumber(priceRaw);
            if (buyPrice === null || buyPrice < 0) {
                return { rowNum, msg: 'Harga tidak valid: "' + priceRaw + '"' };
            }

            // Discount 1
            const disc1Raw = row['Pot (%)'] || row['Disc'] || row['discount'];
            const disc1Num = parseIndonesianNumber(disc1Raw);
            const discountPercent = disc1Num === null ? 0 : disc1Num;

            // Discount 2 (optional)
            const disc2Raw = row['Pot 2 (%)'] || row['Disc 2'] || row['discount2'];
            const disc2Num = parseIndonesianNumber(disc2Raw);
            const secondDiscountPercent = disc2Num === null ? 0 : disc2Num;

            // Batch code (same logic as updateProductDetails)
            const batchCode = 'BCH-' + (prod.sku || 'XXX') + '-' + whCode + '-' + dateStr;

            // Rack: use currently selected rack from form
            const rakSelect = document.getElementById('rak_select');
            const rackId = rakSelect ? rakSelect.value : '';
            const rack = rackId ? rackLocations.find(r => r.id == rackId) : null;

            // Compute TRUE converted quantity (qty in base unit) using same factor helper
            const convFactor = getConversionFactor(prod, unitId);
            const convQty = (convFactor !== null) ? qty * convFactor : qty;

            addedItems.push({
                productId: prod.id,
                prodName: prod.name,
                sku: prod.sku || '',
                qty: qty,
                unitId: unitId,
                unitName: unitName,
                conversionQty: convQty,
                baseUnit: prod.base_unit || 'Pcs',
                batchCode: batchCode,
                rakId: rackId || null,
                rakCode: rack ? rack.code : '-',
                buyPrice: buyPrice,
                warehouseId: warehouseId,
                discountPercent: discountPercent,
                secondDiscountPercent: secondDiscountPercent,
            });

            return true;
        }

        window.downloadTemplate = function() {
            if (typeof XLSX === 'undefined') {
                SwalError('Kesalahan', 'Library XLSX belum dimuat.');
                return;
            }
            const wb = XLSX.utils.book_new();
            const ws = XLSX.utils.json_to_sheet([
                { 'Kode Item': '', 'Keterangan': '', 'Jumlah': 1, 'Satuan': '', 'Harga': 0, 'Pot (%)': 0, 'Pot 2 (%)': 0 }
            ]);
            XLSX.utils.book_append_sheet(wb, ws, 'Template');
            XLSX.writeFile(wb, 'template_penerimaan.xlsx');
        };

        // ── Receiving History + Return (Retur Pembelian) ──
        let receivingHistory = [];
        let selectedReceiving = null;
        let returnItems = [];
        let selectedPaymentReceiving = null;

        // Local YYYY-MM-DD (toISOString would give yesterday before 07:00 WIB).
        function localYmd(d) {
            return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
        }

        function populateHistoryFilters() {
            const fill = (id, list, allLabel, labelFn) => {
                const sel = document.getElementById(id);
                if (!sel) return;
                const keep = sel.value;
                sel.innerHTML = '<option value="">' + allLabel + '</option>' +
                    (list || []).map(x => `<option value="${x.id}">${labelFn(x)}</option>`).join('');
                sel.value = keep;
            };
            fill('hf_supplier', suppliers, 'Semua Supplier', x => x.name);
            fill('hf_warehouse', warehouses, 'Semua Gudang', x => x.name + (x.code ? ' (' + x.code + ')' : ''));
            const to = document.getElementById('hf_date_to');
            if (to && !to.max) to.max = localYmd(new Date());
        }

        window.resetHistoryFilters = function() {
            ['hf_supplier', 'hf_date_from', 'hf_date_to', 'hf_warehouse'].forEach(id => {
                const el = document.getElementById(id);
                if (el) el.value = '';
            });
            loadReceivingHistory();
        };

        function historyQueryString() {
            const params = new URLSearchParams();
            const val = id => (document.getElementById(id)?.value || '').trim();
            const supplierId = val('hf_supplier');
            let dateFrom = val('hf_date_from');
            let dateTo = val('hf_date_to');
            const warehouseId = val('hf_warehouse');
            if (dateFrom && dateTo && dateFrom > dateTo) { const t = dateFrom; dateFrom = dateTo; dateTo = t; }
            if (supplierId) params.set('supplier_id', supplierId);
            if (dateFrom) params.set('date_from', dateFrom);
            if (dateTo) params.set('date_to', dateTo);
            if (warehouseId) params.set('warehouse_id', warehouseId);
            // Filtered queries may return more than the default 50 rows (server caps at 500).
            if (params.toString()) params.set('limit', '200');
            return params.toString();
        }

        async function loadReceivingHistory() {
            try {
                const qs = historyQueryString();
                const res = await fetch('/api/warehouse/receiving-history' + (qs ? '?' + qs : ''), { headers: { 'Accept': 'application/json' } });
                if (!res.ok) throw new Error('HTTP ' + res.status);
                const data = await res.json();
                receivingHistory = Array.isArray(data) ? data : [];
                renderHistoryTable();
            } catch (e) {
                console.error('loadReceivingHistory:', e);
                Swal.fire({ icon: 'error', title: 'Gagal', text: 'Gagal memuat riwayat penerimaan' });
            }
        }

        function formatRupiah(n) {
            n = parseFloat(n) || 0;
            return new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', minimumFractionDigits: 0, maximumFractionDigits: 0 }).format(n);
        }

        async function renderHistoryTable() {
            const tbody = document.getElementById('history_table');
            if (!receivingHistory.length) {
                const filtered = historyQueryString() !== '';
                tbody.innerHTML = '<tr data-tp-ignore><td colspan="6" class="px-6 py-8 text-center text-slate-400">' + (filtered ? 'Tidak ada penerimaan yang cocok dengan filter' : 'Belum ada riwayat penerimaan') + '</td></tr>';
                return;
            }
            tbody.innerHTML = receivingHistory.map(r => `
                <tr class="hover:bg-slate-50/40 transition-colors" data-receiving-id="${r.id}">
                    <td class="px-6 py-4 text-slate-800 font-bold" id="h_receipt_${r.id}">${r.receipt_number ?? '-'}</td>
                    <td class="px-6 py-4">${r.supplier || '-'}</td>
                    <td class="px-6 py-4">${r.received_date ?? '-'}</td>
                    <td class="px-6 py-4">${r.created_at?.split(' ')[0] ?? '-'}</td>
                    <td class="px-6 py-4 text-right text-slate-500 font-bold" id="h_outstanding_${r.id}">-</td>
                    <td class="px-6 py-4 text-center">
                        <button type="button" onclick="openReturnModal(${r.id})"
                            class="px-2.5 py-1.5 rounded-lg text-xs font-bold border border-rose-200 text-rose-700 bg-rose-50 hover:bg-rose-100 transition-all cursor-pointer">
                            Retur
                        </button>
                        <button type="button" onclick="openPayModal(${r.id})"
                            class="pay_btn px-2.5 py-1.5 rounded-lg text-xs font-bold border border-emerald-200 text-emerald-700 bg-emerald-50 hover:bg-emerald-100 transition-all cursor-pointer hidden">
                            Bayar
                        </button>
                    </td>
                </tr>
            `).join('');
            await refreshOutstandingColumn();
        }

        async function refreshOutstandingColumn() {
            const rows = receivingHistory;
            const results = await Promise.allSettled(rows.map(r =>
                fetch(`/api/warehouse/receivings/${r.id}/outstanding`).then(res => res.json())
            ));
            rows.forEach((r, idx) => {
                const cell = document.getElementById(`h_outstanding_${r.id}`);
                if (!cell) return;
                const res = results[idx];
                if (res.status === 'fulfilled' && res.value?.success && res.value?.data) {
                    const os = res.value.data;
                    const outstanding = parseFloat(os.outstanding) || 0;
                    cell.innerHTML = formatRupiah(outstanding);
                    cell.classList.toggle('text-emerald-700', outstanding > 0);
                    cell.classList.toggle('text-slate-500', outstanding <= 0);
                    const payBtn = cell.closest('tr').querySelector('.pay_btn');
                    if (payBtn) {
                        payBtn.classList.toggle('hidden', outstanding <= 0);
                    }
                    // store outstanding on the row element for openPayModal
                    cell.closest('tr').dataset.outstanding = outstanding;
                }
            });
        }

        async function openReturnModal(receivingId) {
            selectedReceiving = null;
            returnItems = [];

            try {
                const res = await fetch(`/api/warehouse/receiving-detail/${receivingId}`);
                const data = await res.json();
                selectedReceiving = data.receiving;
                document.getElementById('return_modal_title').innerText = 'Retur Barang - Bon #' + (selectedReceiving.receipt_number ?? '');

                // Build item rows with return qty input (max = quantity_remaining)
                const container = document.getElementById('return_items_container');
                container.innerHTML = `
                    <table class="w-full border-collapse text-left text-xs text-slate-600">
                        <thead>
                            <tr class="bg-slate-50 border-b border-slate-100 text-[10px] font-bold text-slate-400 uppercase">
                                <th class="px-4 py-3">Produk</th>
                                <th class="px-4 py-3">SKU</th>
                                <th class="px-4 py-3 text-center">Tersedia</th>
                                <th class="px-4 py-3 text-center">Qty Retur</th>
                                <th class="px-4 py-3">Alasan</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-50">
                            ${data.items.map(item => `
                                <tr>
                                    <td class="px-4 py-3 font-bold text-slate-800">${item.product_name ?? '-'}</td>
                                    <td class="px-4 py-3 text-slate-500 font-mono">${item.sku ?? '-'}</td>
                                    <td class="px-4 py-3 text-center text-slate-600 font-bold">${item.quantity_remaining ?? 0}</td>
                                    <td class="px-4 py-3 text-center">
                                        <input type="number" min="0" max="${item.quantity_remaining ?? 0}" value="0"
                                            data-batch-id="${item.batch_id}"
                                            data-stock-batch-id="${item.batch_id}"
                                            class="retur_qty_input w-20 mx-auto bg-white border border-slate-200 rounded-lg px-2 py-1 text-xs font-bold text-center focus:outline-none focus:border-emerald-600">
                                    </td>
                                    <td class="px-4 py-3">
                                        <input type="text" placeholder="Alasan retur"
                                            data-batch-id="${item.batch_id}"
                                            class="retur_reason_input w-full bg-white border border-slate-200 rounded-lg px-2 py-1.5 text-xs text-slate-700 focus:outline-none focus:border-emerald-600">
                                    </td>
                                </tr>
                            `).join('')}
                        </tbody>
                    </table>
                `;

                document.getElementById('return_modal').classList.remove('hidden');
            } catch (e) {
                console.error('openReturnModal:', e);
                Swal.fire({ icon: 'error', title: 'Gagal', text: 'Gagal membuka detail penerimaan' });
            }
        }

        function closeReturnModal() {
            document.getElementById('return_modal').classList.add('hidden');
            selectedReceiving = null;
            returnItems = [];
        }

        async function submitReturn() {
            if (!selectedReceiving) return;

            const qtyInputs = document.querySelectorAll('.retur_qty_input');
            const reasonInputs = document.querySelectorAll('.retur_reason_input');

            // Collect items where qty > 0
            const items = [];
            qtyInputs.forEach(inp => {
                const qty = parseFloat(inp.value) || 0;
                const batchId = inp.getAttribute('data-stock-batch-id');
                const reason = inp.closest('tr').querySelector('.retur_reason_input').value || '';
                if (qty > 0 && batchId) {
                    items.push({
                        stock_batch_id: parseInt(batchId),
                        quantity: qty,
                        reason: reason,
                    });
                }
            });

            if (!items.length) {
                Swal.fire({ icon: 'error', title: 'Kesalahan', text: 'Isi jumlah retur minimal 1 item.' });
                return;
            }

            const result = await Swal.fire({
                title: 'Simpan Retur?',
                text: `Simpan ${items.length} item retur untuk bon ${selectedReceiving.receipt_number}?`,
                icon: 'question',
                showCancelButton: true,
                confirmButtonColor: '#10b981',
                cancelButtonColor: '#6b7280',
                confirmButtonText: 'Simpan',
                cancelButtonText: 'Batal'
            });
            if (!result.isConfirmed) return;

            try {
                const res = await fetch('/api/warehouse/retur', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || ''
                    },
                    body: JSON.stringify({
                        receipt_number: 'RET-' + Date.now(),
                        receiving_id: selectedReceiving.id,
                        items: items,
                    })
                });

                const data = await res.json();
                if (data.success) {
                    await Swal.fire({ icon: 'success', title: 'Berhasil', text: data.message || 'Retur pembelian berhasil disimpan.' });
                    closeReturnModal();
                    await loadReceivingHistory();
                } else {
                    await Swal.fire({ icon: 'error', title: 'Gagal', text: data.message || 'Gagal menyimpan retur.' });
                }
            } catch (e) {
                console.error('submitReturn:', e);
                await Swal.fire({ icon: 'error', title: 'Kesalahan', text: e.message });
            }
        }

        async function openPayModal(receivingId) {
            selectedPaymentReceiving = receivingHistory.find(r => r.id == receivingId);
            if (!selectedPaymentReceiving) return;

            try {
                const res = await fetch(`/api/warehouse/receivings/${receivingId}/outstanding`);
                const data = await res.json();
                if (!data.success) {
                    Swal.fire({ icon: 'error', title: 'Gagal', text: 'Gagal memuat data utang.' });
                    return;
                }
                const os = data.data;
                const outstanding = parseFloat(os.outstanding) || 0;

                // Set defaults
                document.getElementById('pay_amount').value = outstanding;
                document.getElementById('pay_date').value = new Date(Date.now() + 7*60*60*1000).toISOString().split('T')[0];
                document.getElementById('pay_account_code').value = '1-1110';
                document.getElementById('pay_notes').value = '';
                document.getElementById('pay_outstanding_display').textContent = formatRupiah(outstanding);

                document.getElementById('payment_modal').classList.remove('hidden');
            } catch (e) {
                console.error('openPayModal:', e);
                Swal.fire({ icon: 'error', title: 'Gagal', text: 'Gagal membuka modal pembayaran.' });
            }
        }

        function closePayModal() {
            document.getElementById('payment_modal').classList.add('hidden');
            selectedPaymentReceiving = null;
        }

        async function submitPayment() {
            if (!selectedPaymentReceiving) return;

            const amount = parseFloat(document.getElementById('pay_amount').value) || 0;
            const paidAt = document.getElementById('pay_date').value;
            const accountCode = document.getElementById('pay_account_code').value;
            const notes = document.getElementById('pay_notes').value || null;

            if (amount <= 0) {
                Swal.fire({ icon: 'error', title: 'Kesalahan', text: 'Jumlah pembayaran harus lebih dari 0.' });
                return;
            }

            const row = document.querySelector(`[data-receiving-id="${selectedPaymentReceiving.id}"]`);
            const currentOs = row?.dataset?.outstanding;

            if (amount > parseFloat(currentOs || 0) + 0.01) {
                Swal.fire({ icon: 'error', title: 'Kesalahan', text: `Pembayaran melebihi sisa utang (${formatRupiah(currentOs || 0)}).` });
                return;
            }

            const confirmResult = await Swal.fire({
                title: 'Konfirmasi Pembayaran',
                text: `Bayar ${formatRupiah(amount)} kepada supplier untuk bon ${selectedPaymentReceiving.receipt_number}?`,
                icon: 'question',
                showCancelButton: true,
                confirmButtonColor: '#10b981',
                cancelButtonColor: '#6b7280',
                confirmButtonText: 'Bayar',
                cancelButtonText: 'Batal'
            });

            if (!confirmResult.isConfirmed) return;

            try {
                const res = await fetch('/api/warehouse/supplier-payments', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || ''
                    },
                    body: JSON.stringify({
                        goods_receiving_id: selectedPaymentReceiving.id,
                        amount: amount,
                        paid_at: paidAt,
                        account_code: accountCode,
                        notes: notes,
                    })
                });

                const data = await res.json();
                if (data.success) {
                    await Swal.fire({ icon: 'success', title: 'Berhasil', text: data.message || 'Pembayaran berhasil disimpan.' });
                    closePayModal();
                    await loadReceivingHistory();
                } else {
                    const msg = data.message || (data.outstanding ? `Sisa utang: ${formatRupiah(data.outstanding)}` : 'Gagal menyimpan pembayaran.');
                    await Swal.fire({ icon: 'error', title: 'Gagal', text: msg });
                }
            } catch (e) {
                console.error('submitPayment:', e);
                await Swal.fire({ icon: 'error', title: 'Kesalahan', text: e.message });
            }
        }

        async function showToast(msg, type) {
            const Toast = Swal.mixin({
                toast: true,
                position: 'top-end',
                showConfirmButton: false,
                timer: 3000,
                timerProgressBar: true,
                customClass: { popup: 'rounded-2xl shadow-xl font-sans text-xs' }
            });
            if (type && ['error', 'success', 'warning', 'info', 'question'].includes(type)) {
                return Toast.fire({ icon: type, title: msg });
            }
            // Keyword-based icon detection when type not passed
            const lower = String(msg).toLowerCase();
            let icon = 'info';
            if (lower.includes('gagal') || lower.includes('error') || lower.includes('salah') || lower.includes('tidak') || lower.includes('melebihi') || lower.includes('habis') || lower.includes('kosong')) {
                icon = 'error';
            } else if (lower.includes('berhasil') || lower.includes('sukses') || lower.includes('disimpan') || lower.includes('diperbarui') || lower.includes('ditambahkan') || lower.includes('dihapus') || lower.includes('dibersihkan')) {
                icon = 'success';
            } else if (lower.includes('harap') || lower.includes('wajib') || lower.includes('pilih') || lower.includes('minimal') || lower.includes('maksimal') || lower.includes('perhatian') || lower.includes('kurang')) {
                icon = 'warning';
            }
            return Toast.fire({ icon, title: msg });
        }

        // ── Init ──
        document.addEventListener('DOMContentLoaded', function() {
            loadMasterData();
            renderTable();
            loadReceivingHistory();
        });
    </script>
    @include('partials.footer-scripts')
</body>
</html>
