@include('partials.head', ['title' => 'Tambah Bon Masuk - Bengkel Pro'])
@php $PT = \App\Support\PriceTiers::all(); $canEditHpp = (bool) auth()->user()?->isSuperAdmin(); @endphp
<body class="h-full bg-slate-50 flex overflow-hidden">

    <!-- LEFT SIDEBAR -->
    @include('partials.sidebar-universal', ['active' => 'penerimaan'])

    <!-- MAIN CONTENT AREA -->
    <main class="flex-1 flex flex-col min-w-0 overflow-y-auto">
        <!-- Top Bar Header -->
        @include('partials.header-warehouse', ['title' => request('edit') ? 'Ubah Bon Masuk' : 'Tambah Bon Masuk'])

        <!-- Content Body -->
        <div class="p-4 sm:p-8 space-y-6">

            <div id="edit_banner" class="hidden bg-amber-50 border border-amber-200 text-amber-800 rounded-2xl px-4 py-3 text-xs font-semibold">
                Mode ubah bon. Stok, hutang supplier, dan jurnal ikut disesuaikan saat disimpan. Jumlah tidak boleh kurang dari yang sudah terjual/keluar, dan item yang stoknya sudah terpakai tidak bisa dihapus.
            </div>

            <!-- Header Bon -->
            <div class="bg-white border border-slate-100 rounded-3xl p-6 shadow-[0_4px_20px_rgba(15,23,42,0.02)] space-y-6 shrink-0">
                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 pb-4">
                    <div class="flex items-center gap-2">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-5 h-5 text-emerald-700">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 0 0-3.375-3.375h-1.5A1.125 1.125 0 0 1 13.5 7.125v-1.5A3.375 3.375 0 0 0 10.125 2.25H8.25m0 12.75h7.5m-7.5 3H12M10.5 2.25H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 0 0-9-9Z" />
                        </svg>
                        <h2 class="text-sm font-extrabold text-slate-800 uppercase tracking-wider">Informasi Dokumen Bon Pembelian</h2>
                    </div>
                    <a href="{{ route('warehouse.receiving') }}" class="px-4 py-2 border border-slate-200 hover:bg-slate-50 rounded-xl font-bold text-xs text-slate-600 transition-all">Kembali ke Daftar</a>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-4 gap-6">
                    <div>
                        <label class="block text-[10px] font-extrabold text-slate-400 uppercase tracking-wider mb-2">Nomor Bon Pembelian</label>
                        <input type="text" id="no_bon" readonly
                            class="w-full bg-[#EFF2F6] border-0 rounded-xl px-4 py-3 text-sm font-extrabold text-slate-500 tracking-wider focus:outline-none">
                    </div>
                    <div>
                        <label class="block text-[10px] font-extrabold text-slate-400 uppercase tracking-wider mb-2">Tanggal Faktur</label>
                        <input type="date" id="tgl_bon"
                            class="w-full bg-white border border-slate-200 rounded-xl px-4 py-3 text-xs font-semibold text-slate-700 focus:outline-none focus:border-emerald-600">
                    </div>
                    <div>
                        <label class="block text-[10px] font-extrabold text-slate-400 uppercase tracking-wider mb-2">Tanggal Barang Datang</label>
                        <input type="date" id="tgl_datang"
                            class="w-full bg-white border border-slate-200 rounded-xl px-4 py-3 text-xs font-semibold text-slate-700 focus:outline-none focus:border-emerald-600 disabled:bg-[#EFF2F6] disabled:text-slate-400">
                        <p class="mt-1 text-[10px] text-slate-400">Stok dan jurnal persediaan memakai tanggal ini. Dikosongkan bila bon dipilih Belum datang (CBD).</p>
                    </div>
                    <div>
                        <div class="flex items-center justify-between mb-2">
                            <label class="block text-[10px] font-extrabold text-slate-400 uppercase tracking-wider">Supplier</label>
                            @if(auth()->user()?->hasPermission('module_master_data'))
                            <button type="button" id="btn_supplier_baru" onclick="openNewSupplierModal()" class="text-[11px] font-bold text-emerald-700 hover:underline cursor-pointer">+ Supplier Baru</button>
                            @endif
                        </div>
                        <div class="relative">
                            <select id="supplier_select" data-searchable onchange="onSupplierChange()" class="w-full bg-white border border-slate-200 rounded-xl px-4 py-3 text-xs font-semibold text-slate-700 focus:outline-none focus:border-emerald-600 appearance-none cursor-pointer">
                            </select>
                            <span class="absolute right-4 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none">
                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" class="w-4 h-4">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="m19.5 8.25-7.5 7.5-7.5-7.5" />
                                </svg>
                            </span>
                        </div>
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <div id="entitas_faktur_box">
                        <label class="block text-[10px] font-extrabold text-slate-400 uppercase tracking-wider mb-2">Entitas Faktur (pemilik NPWP) <span class="text-red-500">*</span></label>
                        <div class="grid grid-cols-3 gap-2" id="entitas_faktur_tabs">
                        </div>
                        <input type="hidden" id="entity_faktur" value="">
                    </div>
                    <div id="gudang_masuk_box">
                        <label class="block text-[10px] font-extrabold text-slate-400 uppercase tracking-wider mb-2">Masuk ke Gudang</label>
                        <div class="grid grid-cols-3 gap-2" id="gudang_tabs">
                        </div>
                        <input type="hidden" id="warehouse_pemilik" value="">
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <div>
                        <label class="block text-[10px] font-extrabold text-slate-400 uppercase tracking-wider mb-2">No. Faktur</label>
                        <input type="text" id="no_faktur" placeholder="Opsional"
                            class="w-full bg-white border border-slate-200 rounded-xl px-4 py-3 text-xs font-semibold text-slate-700 focus:outline-none focus:border-emerald-600">
                    </div>
                    <div>
                        <label class="block text-[10px] font-extrabold text-slate-400 uppercase tracking-wider mb-2">PPN</label>
                        <select id="tax_mode" onchange="onTaxModeChange(true)" class="w-full bg-white border border-slate-200 rounded-xl px-4 py-3 text-xs font-semibold text-slate-700 focus:outline-none focus:border-emerald-600 cursor-pointer">
                            <option value="non" selected>Non PPN</option>
                            <option value="include">Include (harga sudah termasuk PPN)</option>
                            <option value="exclude">Exclude (PPN ditambahkan)</option>
                        </select>
                    </div>
                </div>

                <div>
                    <label class="block text-[10px] font-extrabold text-slate-400 uppercase tracking-wider mb-2">Keterangan</label>
                    <input type="text" id="keterangan" maxlength="500" placeholder="Opsional"
                        class="w-full bg-white border border-slate-200 rounded-xl px-4 py-3 text-xs font-semibold text-slate-700 focus:outline-none focus:border-emerald-600">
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
                            <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                                <button type="button" onclick="openQuickEditModal()" class="inline-flex items-center gap-1 max-lg:min-h-8 text-[10px] text-emerald-700 hover:text-emerald-900 font-bold hover:underline cursor-pointer whitespace-nowrap">
                                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-3 h-3"><path stroke-linecap="round" stroke-linejoin="round" d="m16.862 4.487 1.687-1.688a1.875 1.875 0 1 1 2.652 2.652L10.582 16.07a4.5 4.5 0 0 1-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 0 1 1.13-1.897l8.932-8.931Zm0 0L19.5 7.125M18 14v4.75A2.25 2.25 0 0 1 15.75 21H5.25A2.25 2.25 0 0 1 3 18.75V8.25A2.25 2.25 0 0 1 5.25 6H10" /></svg>
                                    <span>Edit Master Data Produk</span>
                                </button>
                                <button type="button" onclick="openNewItemModal()" class="inline-flex items-center gap-1 max-lg:min-h-8 text-[10px] text-emerald-700 hover:text-emerald-900 font-bold hover:underline cursor-pointer whitespace-nowrap">
                                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-3 h-3"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" /></svg>
                                    <span>Item Baru</span>
                                </button>
                            </div>
                         </div>
                        {{-- K92c: pencarian produk gaya POS (bukan dropdown). #prod_select = id produk terpilih (hidden). --}}
                        <div class="relative" id="prod_picker">
                            <input type="hidden" id="prod_select" value="">
                            <input type="search" id="prod_search" autocomplete="off" role="combobox" aria-expanded="false" aria-controls="prod_results" aria-label="Cari produk"
                                placeholder="Ketik nama / SKU / barcode, lalu Enter..."
                                class="w-full bg-white border border-slate-200 rounded-xl px-3 py-2.5 text-xs font-semibold text-slate-700 placeholder-slate-400 focus:outline-none focus:border-emerald-600">
                            <ul id="prod_results" role="listbox" class="hidden absolute z-30 left-0 right-0 mt-1 max-h-72 overflow-y-auto bg-white border border-slate-200 rounded-xl shadow-lg divide-y divide-slate-50"></ul>
                            <div id="prod_hint" class="mt-1 text-[11px] text-slate-500 hidden"></div>
                            <div id="prod_barcode" class="mt-1 font-mono barcode-text hidden"></div>
                        </div>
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
                        <select id="satuan_masuk" onchange="onUnitChange()" class="w-full bg-white border border-slate-200 rounded-xl px-3 py-2.5 text-xs font-semibold text-slate-700 focus:outline-none focus:border-emerald-600 appearance-none cursor-pointer">
                        </select>
                    </div>

                    <!-- 4. Harga Beli -->
                    <div>
                        <label class="block text-[10px] font-extrabold text-slate-400 uppercase tracking-wider mb-2">Harga Beli (Rp)</label>
                        <input type="text" inputmode="numeric" data-rupiah id="harga_beli" value="0"
                            class="w-full bg-white border border-slate-200 rounded-xl px-3 py-2 text-xs font-extrabold text-slate-800 focus:outline-none focus:border-emerald-600">
                    </div>

                    <!-- 5. Hasil Konversi (Auto calculation) -->
                    <div>
                        <label class="block text-[10px] font-extrabold text-slate-400 uppercase tracking-wider mb-2">Hasil Konversi</label>
                        <input type="text" id="hasil_konversi" value="" readonly
                            class="w-full bg-slate-100 border-0 rounded-xl px-3 py-2 text-xs font-extrabold text-slate-500">
                    </div>
                </div>

                <!-- Input Row 2 (Pot 1-4, Batch Code & Add Button) -->
                <div class="grid grid-cols-2 sm:grid-cols-8 gap-4 pt-2 items-end">
                    <div class="sm:col-span-1">
                        <label class="block text-[10px] font-extrabold text-slate-400 uppercase tracking-wider mb-2">Pot 1 (%)</label>
                        <input type="number" id="disc1" value="0" min="0" max="100" step="0.01"
                            class="w-full bg-white border border-slate-200 rounded-xl px-3 py-2 text-xs font-extrabold text-slate-800 focus:outline-none focus:border-emerald-600">
                    </div>
                    <div class="sm:col-span-1">
                        <label class="block text-[10px] font-extrabold text-slate-400 uppercase tracking-wider mb-2">Pot 2 (%)</label>
                        <input type="number" id="disc2" value="0" min="0" max="100" step="0.01"
                            class="w-full bg-white border border-slate-200 rounded-xl px-3 py-2 text-xs font-extrabold text-slate-800 focus:outline-none focus:border-emerald-600">
                    </div>
                    <div class="sm:col-span-1">
                        <label class="block text-[10px] font-extrabold text-slate-400 uppercase tracking-wider mb-2">Pot 3 (%)</label>
                        <input type="number" id="disc3" value="0" min="0" max="100" step="0.01"
                            class="w-full bg-white border border-slate-200 rounded-xl px-3 py-2 text-xs font-extrabold text-slate-800 focus:outline-none focus:border-emerald-600">
                    </div>
                    <div class="sm:col-span-1">
                        <label class="block text-[10px] font-extrabold text-slate-400 uppercase tracking-wider mb-2">Pot 4 (%)</label>
                        <input type="number" id="disc4" value="0" min="0" max="100" step="0.01"
                            class="w-full bg-white border border-slate-200 rounded-xl px-3 py-2 text-xs font-extrabold text-slate-800 focus:outline-none focus:border-emerald-600">
                    </div>
                    <div class="col-span-2 sm:col-span-2">
                        <label class="block text-[10px] font-extrabold text-slate-400 uppercase tracking-wider mb-2">Kode Batch Penerimaan (Auto)</label>
                        <input type="text" id="kode_batch" value="" readonly
                            class="w-full bg-slate-100 border-0 rounded-xl px-4 py-2.5 text-xs font-extrabold text-slate-600 tracking-wider">
                    </div>
                    <div class="col-span-2 sm:col-span-2">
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

            <!-- Table Card: Items List -->
            <div class="bg-white border border-slate-100 rounded-3xl shadow-[0_4px_20px_rgba(15,23,42,0.02)] overflow-hidden shrink-0">
                <div class="p-4 sm:p-6 border-b border-slate-100 flex flex-wrap gap-2 justify-between items-center">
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
                    @unless(\App\Models\Product::hppVisibleTo(auth()->user())) <style>#th_modal_pcs, [id^="row_modal_"] { display: none; }</style> @endunless {{-- K214 --}}
                    <table class="w-full border-collapse text-left text-xs text-slate-600"
                           data-readonly-table="Jumlah, harga dan potongan diubah lewat kolom input di tabel ini (dihitung ulang seketika); bon yang sudah tersimpan diubah lewat tombol Ubah di Daftar Bon Masuk.">
                        <thead>
                            <tr class="bg-slate-50/50 border-b border-slate-100 text-[10px] font-bold text-slate-400 tracking-wider uppercase select-none">
                                <th class="px-3 py-4">No.</th>
                                <th class="px-3 py-4">Barcode</th>
                                <th class="px-3 py-4 min-w-[220px] w-full">Nama</th>
                                <th class="px-3 py-4">Merek</th>
                                <th class="px-3 py-4">Jenis</th>
                                <th class="px-3 py-4 text-right">Jumlah</th>
                                <th class="px-3 py-4">Satuan</th>
                                <th class="px-3 py-4 text-right">Harga</th>
                                <th class="px-1 py-4 text-right w-14">Pot 1 %</th>
                                <th class="px-1 py-4 text-right w-14">Pot 2 %</th>
                                <th class="px-1 py-4 text-right w-14">Pot 3 %</th>
                                <th class="px-1 py-4 text-right w-14">Pot 4 %</th>
                                <th class="px-3 py-4 text-right">Total</th>
                                <th id="th_modal_pcs" class="px-3 py-4 text-right" title="Harga Modal Faktur per pcs (otomatis): harga setelah potongan + porsi potongan faktur + biaya lain + PPN">Modal / pcs</th>
                                <th class="px-3 py-4 text-center">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-50 font-medium" id="items_tbody">
                            <tr><td colspan="15" class="px-6 py-8 text-center text-slate-400">Belum ada item</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- K92c: Foto bon (boleh lebih dari satu) -->
            <div class="bg-white border border-slate-100 rounded-3xl p-6 shadow-[0_4px_20px_rgba(15,23,42,0.02)] space-y-4 shrink-0" id="foto_card">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h3 class="text-sm font-extrabold text-slate-800 uppercase tracking-wider">Foto Bon</h3>
                    <label class="cursor-pointer inline-flex items-center gap-1.5 px-4 py-2 bg-emerald-50 border border-emerald-200 rounded-xl text-xs font-bold text-emerald-800 hover:bg-emerald-100 transition-all">
                        <span>+ Tambah Foto</span>
                        <input type="file" id="foto_input" accept="image/jpeg,image/png,image/webp" multiple class="hidden" onchange="onFotoPicked(this)">
                    </label>
                </div>
                <p class="text-[11px] text-slate-400">JPG / PNG / WebP, maksimal 5 MB per foto (foto besar dikecilkan otomatis). Foto disimpan setelah bon disimpan.</p>
                <p id="foto_transit_note" class="hidden text-[11px] font-bold text-amber-700">Bon masih dalam perjalanan: hanya foto bon yang bisa disimpan. Data lain bisa diubah setelah barang tiba.</p>
                <div id="foto_list" class="flex flex-wrap gap-3"></div>
            </div>

            <!-- Footer Totals -->
            <div class="bg-white border border-slate-100 rounded-3xl p-6 shadow-[0_4px_20px_rgba(15,23,42,0.02)] shrink-0">
                <div class="grid grid-cols-2 md:grid-cols-6 gap-4">
                    <div>
                        <label class="block text-[10px] font-extrabold text-slate-400 uppercase tracking-wider mb-2">Subtotal (Rp)</label>
                        <input type="text" id="subtotal_items" value="0" readonly
                            class="w-full bg-slate-100 border-0 rounded-xl px-3 py-2 text-xs font-bold text-slate-700">
                    </div>
                    <div>
                        <label class="block text-[10px] font-extrabold text-slate-400 uppercase tracking-wider mb-2">Potongan Nota (Rp)</label>
                        <input type="text" inputmode="numeric" data-rupiah id="pot_faktur" value="0" oninput="calculateTotalAkhir()"
                            class="w-full bg-white border border-slate-200 rounded-xl px-3 py-2 text-xs font-bold text-slate-800 focus:outline-none focus:border-emerald-600">
                    </div>
                    <div>
                        <label class="block text-[10px] font-extrabold text-slate-400 uppercase tracking-wider mb-2">PPN (%)</label>
                        <input type="number" id="pajak_persen" value="0" min="0" max="100" step="0.01"
                            class="w-full bg-white border border-slate-200 rounded-xl px-3 py-2 text-xs font-bold text-slate-800 focus:outline-none focus:border-emerald-600 disabled:bg-slate-100 disabled:text-slate-400"
                            oninput="syncPajakFromPersen()">
                    </div>
                    <div>
                        <label class="block text-[10px] font-extrabold text-slate-400 uppercase tracking-wider mb-2">PPN (Rp)</label>
                        <input type="number" id="pajak_nominal" value="0" min="0" step="0.01"
                            class="w-full bg-white border border-slate-200 rounded-xl px-3 py-2 text-xs font-bold text-slate-800 focus:outline-none focus:border-emerald-600 disabled:bg-slate-100 disabled:text-slate-400 read-only:bg-slate-100"
                            oninput="pajakManual = true; calculateTotalAkhir()">
                    </div>
                    <div>
                        <label class="block text-[10px] font-extrabold text-slate-400 uppercase tracking-wider mb-2">Biaya Lain (Rp)</label>
                        <input type="text" inputmode="numeric" data-rupiah id="biaya_lain" value="0" oninput="calculateTotalAkhir()"
                            class="w-full bg-white border border-slate-200 rounded-xl px-3 py-2 text-xs font-bold text-slate-800 focus:outline-none focus:border-emerald-600">
                    </div>
                    <div>
                        <label class="block text-[10px] font-extrabold text-slate-400 uppercase tracking-wider mb-2">Total Akhir</label>
                        <input type="text" id="total_akhir" value="0" readonly
                            class="w-full bg-slate-100 border-0 rounded-xl px-3 py-2 text-xs font-bold text-emerald-800">
                    </div>
                </div>
            </div>

            <!-- Submit Panel -->
            <div class="flex flex-wrap justify-end gap-3">
                <a href="{{ route('warehouse.receiving') }}" class="px-6 py-3 border border-slate-200 hover:bg-slate-50 rounded-xl font-bold text-xs text-slate-650 transition-all">
                    Kembali ke Daftar
                </a>
                <button type="button" onclick="submitPenerimaan()"
                    class="bg-[#005D3F] hover:bg-[#004A32] text-white font-bold py-3 px-8 rounded-xl text-xs shadow-md shadow-emerald-950/10 hover:shadow-lg transition-all cursor-pointer">
                    Simpan
                </button>
            </div>
        </div>
    </main>

    <!-- JS Logic -->
    <script src="{{ asset('js/inline-table-tools.js') }}?v={{ filemtime(public_path('js/inline-table-tools.js')) }}"></script>
    <script>
        const PRICE_TIERS = @json(\App\Support\PriceTiers::all());
        // K92c
        const CAN_EDIT_RECEIVING = @json(auth()->user()?->hasPermission('ubah_bon_masuk') ?? false);
        const EDIT_ID = new URLSearchParams(location.search).get('edit');
        let editReceiptNumber = null;
        let fotoPending = [];      // File[] (sudah dikecilkan) yang menunggu bon disimpan
        let fotoSaved = [];        // {id, url, name} milik bon yang sedang diubah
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

        const prodLabel = (p) => p.name + (p.sku ? ' (' + p.sku + ')' : '') + (p.product_type === 'non_inventory' ? ' [Non-inventaris]' : '');

        // K31: gabungkan produk hasil server ke `products` (dipakai products.find di seluruh halaman).
        function mergeProducts(list) {
            list.forEach(p => {
                const i = products.findIndex(x => x.id == p.id);
                if (i >= 0) products[i] = p; else products.push(p);
                if (p.unit_conversions) productConversions[p.id] = p.unit_conversions;
            });
        }
        // params: URLSearchParams berisi q | ids[] | skus[] (server selalu membatasi hasil).
        async function fetchProducts(params) {
            params.set('include_non_inventory', '1'); // K98a: Tambah Bon boleh memilih barang Non-Inventaris
            const res = await fetch('/api/warehouse/products?' + params, { headers: { 'Accept': 'application/json' } });
            if (!res.ok) throw new Error('HTTP ' + res.status);
            const list = await res.json();
            mergeProducts(list);
            return list;
        }

        // ── Load all master data ──
        async function loadMasterData() {
            try {
                // K31: katalog TIDAK dimuat penuh (15 rb+ produk); produk dicari lewat server (attachSelectSearch).
                const [suppRes, whRes, unitRes, rackRes] = await Promise.all([
                    fetch('/api/warehouse/suppliers'),
                    fetch('/api/warehouses?active=1'),
                    fetch('/api/units'),
                    fetch('/api/rack-locations'),
                ]);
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
                attachProductSearch();
                // Don't pre-populate satuan_masuk yet - will be populated per-product in updateProductDetails()

                // ── Warehouse buttons ──
                const warehousesDiv = document.getElementById('gudang_tabs');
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

                // ── Entitas Faktur (pemilik NPWP): wajib dipilih, tanpa bawaan ──
                await renderEntitasFaktur();

                // ── Generate receipt number ──
                generateReceiptNumber();
                const tgl = document.getElementById('tgl_bon');
                if (tgl && !tgl.value) tgl.value = new Date(Date.now() + 7*60*60*1000).toISOString().split('T')[0];
                const tglDatang = document.getElementById('tgl_datang');
                if (tglDatang && !tglDatang.value) tglDatang.value = tgl.value; // K105a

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
            if (selectProductId) {
                // produk baru/hasil edit: ambil data segarnya dari server, lalu bangun ulang pilihan
                try { await fetchProducts(new URLSearchParams({ 'ids[]': selectProductId })); } catch (e) { console.error('muat produk:', e); }
            }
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
                const p = products.find(x => x.id == selectProductId);
                if (p) await pickProduct(p);
            }
        }

        // K92c: pencarian produk gaya POS: kotak teks + daftar hasil (server: nama/alias/barcode/SKU, >= 2 huruf).
        // Panah atas/bawah memilih baris, Enter memilih (barcode persis selalu di urutan pertama dari server), klik memilih.
        let prodHits = [], prodActive = -1, prodSeq = 0, prodTimer = null, prodDirty = false;

        function prodBox() { return document.getElementById('prod_search'); }

        function closeProdResults() {
            document.getElementById('prod_results').classList.add('hidden');
            prodBox().setAttribute('aria-expanded', 'false');
            prodActive = -1;
        }

        function renderProdResults() {
            const ul = document.getElementById('prod_results');
            ul.innerHTML = '';
            prodHits.forEach((p, i) => {
                const li = document.createElement('li');
                li.setAttribute('role', 'option');
                li.dataset.idx = i;
                li.className = 'px-3 py-2 cursor-pointer text-xs ' + (i === prodActive ? 'bg-emerald-50' : 'hover:bg-slate-50');
                const name = document.createElement('div');
                name.className = 'font-bold text-slate-800 break-words';
                name.textContent = p.name;
                const sub = document.createElement('div');
                sub.className = 'text-[10px] text-slate-500 font-mono';
                sub.textContent = (p.sku || '-') + ((p.barcodes || [])[0] ? ' · ' + p.barcodes[0] : '') + (p.brand && p.brand !== '-' ? ' · ' + p.brand : '') + (p.product_type === 'non_inventory' ? ' · Non-inventaris (tanpa stok)' : ' · stok ' + (p.stock ?? 0) + ' ' + (p.base_unit || ''));
                li.append(name, sub);
                li.addEventListener('mousedown', e => { e.preventDefault(); pickProduct(p); });
                ul.appendChild(li);
            });
            ul.classList.toggle('hidden', prodHits.length === 0);
            prodBox().setAttribute('aria-expanded', prodHits.length ? 'true' : 'false');
        }

        function showProdHint(q) {
            const hint = document.getElementById('prod_hint');
            // K34: tautan "Buat item baru" hanya saat pencarian tak menemukan apa pun dan belum ada produk terpilih
            if (q.length >= 2 && prodHits.length === 0 && !document.getElementById('prod_select').value) {
                hint.classList.remove('hidden');
                hint.innerHTML = '';
                hint.appendChild(document.createTextNode('Item belum terdaftar. '));
                const link = document.createElement('a');
                link.href = '#';
                link.className = 'text-emerald-700 hover:text-emerald-900 font-bold hover:underline cursor-pointer';
                link.textContent = 'Buat item baru';
                link.onclick = function(e) { e.preventDefault(); openNewItemModal({name: q}); return false; };
                hint.appendChild(link);
            } else {
                hint.classList.add('hidden');
            }
        }

        async function runProdSearch() {
            const q = prodBox().value.trim();
            const my = ++prodSeq;
            if (q.length < 2) { prodDirty = false; prodHits = []; renderProdResults(); showProdHint(q); return; }
            try {
                const list = await fetchProducts(new URLSearchParams({ q }));
                if (my !== prodSeq) return;
                prodDirty = false;
                prodHits = list.slice(0, 20);
                prodActive = prodHits.length ? 0 : -1;
                renderProdResults();
                showProdHint(q);
            } catch (e) { console.error('cari produk:', e); }
        }

        async function pickProduct(p) {
            document.getElementById('prod_select').value = p.id;
            prodBox().value = prodLabel(p);
            prodHits = [];
            closeProdResults();
            showProdHint('');
            await updateProductDetails();
            document.getElementById('qty_masuk').focus();
            document.getElementById('qty_masuk').select();
        }

        function clearProductPick() {
            document.getElementById('prod_select').value = '';
            prodBox().value = '';
            prodHits = [];
            closeProdResults();
            showProdHint('');
        }

        function attachProductSearch() {
            const box = prodBox();
            if (!box || box.dataset.searchAttached === '1') return;
            box.dataset.searchAttached = '1';
            box.addEventListener('input', () => {
                // mengetik ulang = membatalkan pilihan sebelumnya
                if (document.getElementById('prod_select').value) {
                    document.getElementById('prod_select').value = '';
                    updateProductDetails();
                }
                prodDirty = true;
                clearTimeout(prodTimer);
                prodTimer = setTimeout(runProdSearch, 250);
            });
            box.addEventListener('keydown', async e => {
                if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
                    if (!prodHits.length) return;
                    e.preventDefault();
                    prodActive = (prodActive + (e.key === 'ArrowDown' ? 1 : -1) + prodHits.length) % prodHits.length;
                    renderProdResults();
                    document.querySelector('#prod_results li[data-idx="' + prodActive + '"]')?.scrollIntoView({ block: 'nearest' });
                } else if (e.key === 'Enter') {
                    e.preventDefault();
                    if (document.getElementById('prod_select').value) return;
                    clearTimeout(prodTimer);
                    // hasil bisa belum datang (scanner mengetik cepat lalu Enter): cari dulu, lalu ambil baris aktif
                    if (prodDirty) await runProdSearch();
                    const p = prodHits[prodActive >= 0 ? prodActive : 0];
                    if (p) await pickProduct(p);
                } else if (e.key === 'Escape') {
                    closeProdResults();
                }
            });
            box.addEventListener('blur', () => setTimeout(closeProdResults, 120));
            box.addEventListener('focus', () => { if (prodHits.length) renderProdResults(); });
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

        const ENT_ON = 'py-2.5 text-xs font-bold rounded-xl border-2 border-emerald-600 bg-emerald-50 text-emerald-800 transition-all focus:outline-none';
        const ENT_OFF = 'py-2.5 text-xs font-bold rounded-xl border border-slate-200 bg-white text-slate-600 hover:border-slate-350 transition-all focus:outline-none';
        async function renderEntitasFaktur() {
            const box = document.getElementById('entitas_faktur_tabs');
            const keep = document.getElementById('entity_faktur').value;
            box.innerHTML = '';
            (await K95.entities()).filter(e => e.kind === 'owner').forEach(e => {
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.id = 'ent_btn_' + e.id;
                btn.textContent = e.name;
                btn.onclick = () => selectEntitasFaktur(e.id);
                box.appendChild(btn);
            });
            selectEntitasFaktur(keep);
        }

        function selectEntitasFaktur(entityId) {
            document.getElementById('entity_faktur').value = entityId || '';
            document.querySelectorAll('#entitas_faktur_tabs button').forEach(b => {
                b.className = b.id === 'ent_btn_' + entityId ? ENT_ON : ENT_OFF;
            });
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

        // K140: barcode (semua, pertama = utama) tampil di bawah kotak cari begitu item dipilih.
        function showProdBarcode(p) {
            const el = document.getElementById('prod_barcode');
            if (!el) return;
            const b = (p?.barcodes || []).map(x => typeof x === 'object' ? x?.barcode : x).filter(Boolean);
            el.textContent = p ? 'Barcode: ' + (b.length ? b.join(' · ') : '-') : '';
            el.classList.toggle('hidden', !p);
        }

        async function updateProductDetails() {
            const prodId = document.getElementById('prod_select').value;
            selectedProduct = products.find(p => p.id == prodId);
            showProdBarcode(selectedProduct); // K140: barcode produk terpilih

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
            document.getElementById('harga_beli').value = 0; // diisi setelah satuan terisi (lihat prefillHargaBeli)

            // C26: Populate satuan_masuk with only base unit + units with conversion rules
            populateSatuanMasuk(selectedProduct);
            prefillHargaBeli(selectedProduct);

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

        // Harga beli awal per satuan terpilih = HET per satuan dasar x faktor satuan (lalu dipotong POT 1-4).
        function prefillHargaBeli(p) {
            const base = parseFloat(p?.het_price) || 0;
            const unitId = document.getElementById('satuan_masuk').value;
            const f = p && unitId ? getConversionFactor(p, unitId) : 1;
            document.getElementById('harga_beli').value = Math.round(base * (f ?? 1) * 100) / 100;
        }

        function onUnitChange() {
            prefillHargaBeli(selectedProduct);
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
            hasilInput.value = fmtQtyId(qty) + ' ' + unitLabel + ' = ' + fmtQtyId(baseQty) + ' ' + baseUnit;
            hasilInput.className = hasilInput.className.replace(/text-rose-500/g, 'text-slate-500');
        }

        // Merek/jenis tidak ada di /api/warehouse/products: ambil sekali dari detail produk lalu cache.
        const prodMetaCache = {};
        function prodMeta(id) {
            if (prodMetaCache[id]) return prodMetaCache[id];
            prodMetaCache[id] = { brand: '-', category: '-' };
            fetch('/api/products/' + id).then(r => r.json()).then(d => {
                const p = d.data || d;
                prodMetaCache[id] = { brand: p.brand?.name || '-', category: p.category?.name || '-' };
                document.querySelectorAll('[data-meta-brand="' + id + '"]').forEach(c => { c.textContent = prodMetaCache[id].brand; });
                document.querySelectorAll('[data-meta-cat="' + id + '"]').forEach(c => { c.textContent = prodMetaCache[id].category; });
            }).catch(() => {});
            return prodMetaCache[id];
        }

        function itemTotal(item) {
            const sub = item.qty * item.buyPrice;
            const t = sub * (1 - (item.discountPercent || 0) / 100) * (1 - (item.secondDiscountPercent || 0) / 100)
                          * (1 - (item.thirdDiscountPercent || 0) / 100) * (1 - (item.fourthDiscountPercent || 0) / 100);
            return Math.round(t * 100) / 100;
        }

        function fmtNum(n) {
            return (parseFloat(n) || 0).toLocaleString('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        }

        // K100b: jumlah tanpa nol sia-sia (3, bukan 3,00000); koma desimal Indonesia hanya bila pecahan nyata
        function fmtQtyId(n) { return (parseFloat(n) || 0).toLocaleString('id-ID', { maximumFractionDigits: 4 }); }

        function convLabel(item) {
            return String(item.qty) !== String(item.conversionQty) ? '= ' + fmtQtyId(item.conversionQty) + ' ' + escHtml(item.baseUnit) : '';
        }

        // K92c: ubah Jumlah/Harga/Pot langsung di tabel. Hanya sel total baris + total akhir yang diperbarui
        // (tabel tidak dibangun ulang, jadi fokus ketikan tidak hilang).
        function onItemField(index, field, el) {
            const item = addedItems[index];
            if (!item) return;
            let v = parseFloat(el.value);
            if (!(v >= 0)) v = 0;
            if (field.endsWith('iscountPercent')) v = Math.min(v, 100);
            if (field === 'qty') {
                // faktor satuan diturunkan dari nilai sebelum diubah, lalu dipakai untuk konversi qty baru
                if (item.factor === undefined) item.factor = item.qty > 0 ? item.conversionQty / item.qty : 1;
                item.conversionQty = Math.round(v * item.factor * 10000) / 10000;
            }
            item[field] = v;
            document.getElementById('row_total_' + index).textContent = fmtNum(itemTotal(item));
            const conv = document.getElementById('row_conv_' + index);
            if (conv) conv.textContent = convLabel(item);
            calculateTotalAkhir();
        }

        const POT_TITLE = { discountPercent: 'Potongan 1 (%)', secondDiscountPercent: 'Potongan 2 (%)', thirdDiscountPercent: 'Potongan 3 (%)', fourthDiscountPercent: 'Potongan 4 (%)' };

        // K123: kolom kode menampilkan barcode produk (pertama; sisanya di tooltip + teks kecil); tanpa barcode "-".
        function barcodeCell(list) {
            const b = (list || []).map(x => typeof x === 'object' ? x?.barcode : x).filter(Boolean);
            if (!b.length) return '-';
            return escHtml(b[0]) + (b.length > 1 ? ` <span class="text-[10px] text-slate-400" title="${escHtml(b.join(', '))}">+${b.length - 1}</span>` : '');
        }

        function renderTable() {
            const tbody = document.getElementById('items_tbody');
            tbody.innerHTML = '';
            modalPreviewVals = []; // susunan baris berubah: nilai lama tak berlaku, diisi lagi oleh hitungan server
            if (addedItems.length === 0) {
                tbody.innerHTML = '<tr><td colspan="15" class="px-6 py-8 text-center text-slate-400">Belum ada item</td></tr>';
                document.getElementById('item_count').innerText = '0 Item';
            } else {
                addedItems.forEach((item, index) => {
                    const meta = prodMeta(item.productId);
                    const tr = document.createElement('tr');
                    tr.className = 'hover:bg-slate-50/40 transition-colors';
                    const converted = convLabel(item);
                    // K92c: Jumlah, Harga, Pot 1-4 bisa diubah langsung; total baris + total akhir dihitung ulang seketika.
                    const inp = (field, val, w, step, max) => `<input type="${field === 'buyPrice' ? 'text' : 'number'}" inputmode="decimal" ${field === 'buyPrice' ? 'data-rupiah' : 'min="0"'} ${max ? 'max="' + max + '"' : ''} step="${step}" value="${val}"
                        oninput="onItemField(${index}, '${field}', this)" aria-label="${field}" ${POT_TITLE[field] ? 'title="' + POT_TITLE[field] + '"' : ''}
                        class="${w} bg-white border border-slate-200 rounded-lg px-1.5 py-1 text-xs font-bold text-right text-slate-800 focus:outline-none focus:border-emerald-600">`;
                    tr.innerHTML = `
                    <td class="px-3 py-3 text-slate-400 font-normal">${index + 1}</td>
                    <td class="px-3 py-3 font-mono barcode-text barcode-dense whitespace-nowrap">${barcodeCell(item.barcodes)}</td>
                    <td class="px-3 py-3">
                        <div class="font-bold text-slate-800">${escHtml(item.prodName)}</div>
                    </td>
                    <td class="px-3 py-3" data-meta-brand="${item.productId}">${escHtml(meta.brand)}</td>
                    <td class="px-3 py-3" data-meta-cat="${item.productId}">${escHtml(meta.category)}</td>
                    <td class="px-3 py-3 text-right font-bold text-slate-800">${inp('qty', item.qty, 'w-16', 'any')}<div id="row_conv_${index}" class="text-[10px] text-emerald-700 font-bold">${converted}</div>${item.consumed > 0 ? `<div class="text-[10px] text-amber-700 font-bold">terpakai ${item.consumed}</div>` : ''}</td>
                    <td class="px-3 py-3">${escHtml(item.unitName)}</td>
                    <td class="px-3 py-3 text-right">${inp('buyPrice', item.buyPrice, 'w-24', 'any')}</td>
                    <td class="px-1 py-3 text-right">${inp('discountPercent', item.discountPercent ?? 0, 'w-12', '0.01', 100)}</td>
                    <td class="px-1 py-3 text-right">${inp('secondDiscountPercent', item.secondDiscountPercent ?? 0, 'w-12', '0.01', 100)}</td>
                    <td class="px-1 py-3 text-right">${inp('thirdDiscountPercent', item.thirdDiscountPercent ?? 0, 'w-12', '0.01', 100)}</td>
                    <td class="px-1 py-3 text-right">${inp('fourthDiscountPercent', item.fourthDiscountPercent ?? 0, 'w-12', '0.01', 100)}</td>
                    <td class="px-3 py-3 text-right font-bold text-emerald-800" id="row_total_${index}">${fmtNum(itemTotal(item))}</td>
                    <td class="px-3 py-3 text-right font-bold text-slate-700 whitespace-nowrap" id="row_modal_${index}" title="Modal per pcs (otomatis)">${modalCellText(index)}</td>
                    <td class="px-3 py-3 text-center">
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

            const rackId = '';
            const rack = null;
            const batchCode = document.getElementById('kode_batch').value;
            const warehouseId = document.getElementById('warehouse_pemilik').value;
            const hargaBeli = parseFloat(document.getElementById('harga_beli').value) || 0;
            const discountPercent = parseFloat(document.getElementById('disc1').value) || 0;
            const secondDiscountPercent = parseFloat(document.getElementById('disc2').value) || 0;
            const thirdDiscountPercent = parseFloat(document.getElementById('disc3').value) || 0;
            const fourthDiscountPercent = parseFloat(document.getElementById('disc4').value) || 0;

            addedItems.push({
                productId: p.id,
                prodName: p.name,
                sku: p.sku || '',
                barcodes: p.barcodes || [],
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
                thirdDiscountPercent: thirdDiscountPercent,
                fourthDiscountPercent: fourthDiscountPercent,
            });

            renderTable();

            // Reset form
            document.getElementById('qty_masuk').value = 1;
            document.getElementById('satuan_masuk').value = '';
            document.getElementById('harga_beli').value = 0;
            document.getElementById('disc1').value = 0;
            document.getElementById('disc2').value = 0;
            document.getElementById('disc3').value = 0;
            document.getElementById('disc4').value = 0;
            clearProductPick();
            document.getElementById('hasil_konversi').value = '';
            document.getElementById('kode_batch').value = '';
            selectedProduct = null;
        }

        // Rumus sama dengan WarehouseController::storeReceiving (K29).
        //  non     : pajak 0,                         total = taxable
        //  include : pajak = taxable*p/(100+p),       total = taxable (PPN sudah ada di harga)
        //  exclude : pajak = nominal (dari % atau manual), total = taxable + pajak
        let pajakManual = false;

        function round2(n) { return Math.round(n * 100) / 100; }

        function computeTotals() {
            const mode = document.getElementById('tax_mode').value;
            const subtotal = round2(addedItems.reduce((sum, item) => sum + itemTotal(item), 0));
            const potFaktur = parseFloat(document.getElementById('pot_faktur')?.value) || 0;
            const biayaLain = parseFloat(document.getElementById('biaya_lain')?.value) || 0;
            const persen = parseFloat(document.getElementById('pajak_persen')?.value) || 0;
            const taxable = subtotal - potFaktur + biayaLain;
            let pajak = 0, total = taxable;
            if (mode === 'include') {
                pajak = round2(taxable * persen / (100 + persen));
            } else if (mode === 'exclude') {
                pajak = (persen > 0 && !pajakManual) ? round2(taxable * persen / 100) : (parseFloat(document.getElementById('pajak_nominal')?.value) || 0);
                total = taxable + pajak;
            }
            return { mode, subtotal, potFaktur, biayaLain, persen, pajak, total: round2(total) };
        }

        // K158: pilih supplier (bon baru) -> PPN ikut bawaan supplier; programatik (.value=) tidak memicu ini.
        function onSupplierChange() {
            if (editReceiptNumber) return;
            const s = suppliers.find(x => x.id == document.getElementById('supplier_select').value);
            if (!s || !s.default_tax_mode) return;
            document.getElementById('tax_mode').value = s.default_tax_mode;
            onTaxModeChange(true);
        }

        function onTaxModeChange(fromUser) {
            const mode = document.getElementById('tax_mode').value;
            const persen = document.getElementById('pajak_persen');
            const nominal = document.getElementById('pajak_nominal');
            pajakManual = false;
            persen.disabled = mode === 'non';
            nominal.disabled = mode === 'non';
            nominal.readOnly = mode === 'include';
            if (mode === 'non') {
                persen.value = 0;
            } else if (fromUser && (parseFloat(persen.value) || 0) <= 0) {
                persen.value = 11; // tarif PPN efektif
            }
            calculateTotalAkhir();
        }

        function syncPajakFromPersen() {
            pajakManual = false;
            calculateTotalAkhir();
        }

        function calculateTotalAkhir() {
            const t = computeTotals();
            if (t.mode === 'non') document.getElementById('pajak_nominal').value = 0;
            else if (!(t.mode === 'exclude' && pajakManual)) document.getElementById('pajak_nominal').value = t.pajak;
            document.getElementById('subtotal_items').value = fmtNum(t.subtotal);
            document.getElementById('total_akhir').value = fmtNum(t.total);
            scheduleModalPreview(t);
        }

        // K204: kolom "Modal / pcs" = Harga Modal Faktur per pcs, dihitung server (rumus yang sama dengan Detail Bon dan kartu produk).
        // Tertunda 250 ms supaya ketikan tidak membanjiri server; hasil lama dibuang bila ada hitungan yang lebih baru.
        var modalPreviewTimer = null, modalPreviewSeq = 0, modalPreviewVals = []; // var: renderTable bisa jalan sebelum baris ini dieksekusi
        function modalCellText(index) {
            const v = modalPreviewVals[index];
            return (v === null || v === undefined) ? '-' : fmtNum(v);
        }
        function scheduleModalPreview(t) {
            clearTimeout(modalPreviewTimer);
            modalPreviewTimer = setTimeout(() => runModalPreview(t), 250);
        }
        async function runModalPreview(t) {
            const seq = ++modalPreviewSeq;
            if (!addedItems.length) { modalPreviewVals = []; return; }
            try {
                const res = await fetch('/api/warehouse/receiving-modal-preview', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '' },
                    body: JSON.stringify({
                        lines: addedItems.map(i => ({ total: itemTotal(i), pcs: parseFloat(i.conversionQty) || 0 })),
                        pot_faktur: t.potFaktur, biaya_lain: t.biayaLain, tax_mode: t.mode, pajak_nominal: t.pajak,
                    }),
                });
                if (!res.ok || seq !== modalPreviewSeq) return;
                modalPreviewVals = (await res.json()).modal || [];
                modalPreviewVals.forEach((v, i) => { const el = document.getElementById('row_modal_' + i); if (el) el.textContent = modalCellText(i); });
            } catch (e) { /* kolom hanya informasi; simpan bon tidak bergantung padanya */ }
        }

        // ── K92c: foto bon ──
        async function shrinkImage(file) {
            if (file.size < 1.5 * 1024 * 1024) return file;
            try {
                const bmp = await createImageBitmap(file);
                const scale = Math.min(1, 1800 / Math.max(bmp.width, bmp.height));
                const c = document.createElement('canvas');
                c.width = Math.round(bmp.width * scale);
                c.height = Math.round(bmp.height * scale);
                c.getContext('2d').drawImage(bmp, 0, 0, c.width, c.height);
                const blob = await new Promise(r => c.toBlob(r, 'image/jpeg', 0.82));
                if (blob && blob.size < file.size) return new File([blob], file.name.replace(/\.\w+$/, '') + '.jpg', { type: 'image/jpeg' });
            } catch (e) { console.error('kecilkan foto:', e); }
            return file;
        }

        async function onFotoPicked(input) {
            const files = Array.from(input.files || []);
            input.value = '';
            for (const f of files) {
                if (!/^image\/(jpeg|png|webp)$/.test(f.type)) { showToast('Hanya foto JPG, PNG, atau WebP: ' + f.name, 'error'); continue; }
                const out = await shrinkImage(f);
                if (out.size > 5 * 1024 * 1024) { showToast('Foto terlalu besar (maks 5 MB): ' + f.name, 'error'); continue; }
                fotoPending.push(out);
            }
            renderFoto();
        }

        function removeFotoPending(i) { fotoPending.splice(i, 1); renderFoto(); }

        async function deleteFotoSaved(id) {
            if (!CAN_EDIT_RECEIVING) return;
            if (!await SwalConfirm('Hapus foto?', 'Foto ini dihapus dari bon.', 'warning', 'Hapus')) return;
            const res = await fetch('/api/warehouse/receiving-attachment/' + id, {
                method: 'DELETE',
                headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '' }
            });
            if (!res.ok) { SwalError('Gagal', 'Foto tidak bisa dihapus.'); return; }
            fotoSaved = fotoSaved.filter(a => a.id !== id);
            renderFoto();
        }

        function renderFoto() {
            const box = document.getElementById('foto_list');
            box.innerHTML = '';
            const tile = (src, label, onDelete) => {
                const w = document.createElement('div');
                w.className = 'relative w-24 h-24 rounded-xl overflow-hidden border border-slate-200 bg-slate-50';
                const a = document.createElement('a');
                a.href = src; a.target = '_blank'; a.rel = 'noopener'; a.title = label;
                const img = document.createElement('img');
                img.src = src; img.alt = label; img.className = 'w-full h-full object-cover';
                a.appendChild(img);
                const x = document.createElement('button');
                x.type = 'button'; x.textContent = '×'; x.setAttribute('aria-label', 'Hapus foto');
                x.className = 'absolute top-1 right-1 w-6 h-6 rounded-full bg-black/60 text-white text-sm leading-none font-bold cursor-pointer';
                x.onclick = onDelete;
                w.append(a, x);
                box.appendChild(w);
            };
            fotoSaved.forEach(a => tile(a.url, a.name || 'Foto bon', () => deleteFotoSaved(a.id)));
            fotoPending.forEach((f, i) => tile(URL.createObjectURL(f), f.name, () => removeFotoPending(i)));
            if (!fotoSaved.length && !fotoPending.length) box.innerHTML = '<div class="text-[11px] text-slate-400">Belum ada foto.</div>';
        }

        // Unggah foto yang menunggu ke bon `id`; false bila gagal (bon sendiri sudah tersimpan).
        async function uploadFotoPending(id) {
            if (!fotoPending.length) return true;
            const fd = new FormData();
            fotoPending.forEach(f => fd.append('photos[]', f, f.name));
            try {
                const res = await fetch('/api/warehouse/receiving/' + id + '/attachments', {
                    method: 'POST',
                    headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '' },
                    body: fd
                });
                if (res.ok) return true;
                const err = await res.json().catch(() => ({}));
                fotoUploadError = err.errors ? Object.values(err.errors).flat().join(' ') : (err.message || 'HTTP ' + res.status);
            } catch (e) { fotoUploadError = e.message; }
            return false;
        }
        let fotoUploadError = '';
        let editInTransit = false; // K142: bon CBD/COD di jalan, hanya foto yang boleh disimpan

        // ── K92c: mode ubah bon (?edit={id}) ──
        async function loadEditBon() {
            if (!EDIT_ID) return;
            if (!CAN_EDIT_RECEIVING) {
                await Swal.fire({ icon: 'error', title: 'Tidak ada izin', text: 'Anda tidak punya hak mengubah bon masuk.' });
                window.location.href = '{{ route("warehouse.receiving") }}';
                return;
            }
            try {
                const res = await fetch('/api/warehouse/receiving-detail/' + encodeURIComponent(EDIT_ID), { headers: { 'Accept': 'application/json' } });
                if (!res.ok) throw new Error('HTTP ' + res.status);
                const d = await res.json();
                const r = d.receiving;
                editReceiptNumber = r.receipt_number;
                document.title = 'Ubah Bon Masuk - Bengkel Pro';
                document.getElementById('no_bon').value = r.receipt_number;
                document.getElementById('tgl_bon').value = r.received_date || '';
                document.getElementById('tgl_datang').value = r.arrival_date || ''; // K105a
                document.getElementById('tgl_datang').disabled = r.arrival_status === 'in_transit';
                editInTransit = r.arrival_status === 'in_transit';
                document.getElementById('foto_transit_note').classList.toggle('hidden', !editInTransit);
                document.getElementById('supplier_select').value = r.supplier_id;
                document.getElementById('no_faktur').value = r.no_faktur || '';
                document.getElementById('keterangan').value = r.notes || '';
                if (r.warehouse_id) await selectWarehouse(r.warehouse_id);
                if (r.entity_id) selectEntitasFaktur(r.entity_id);
                document.getElementById('tax_mode').value = r.tax_mode || 'exclude';
                onTaxModeChange(false);
                document.getElementById('pajak_persen').value = r.pajak_persen || 0;
                document.getElementById('pot_faktur').value = r.pot_faktur || 0;
                document.getElementById('biaya_lain').value = r.biaya_lain || 0;
                addedItems = d.items.map((i, idx) => ({
                    id: i.id,
                    productId: i.product_id,
                    prodName: i.product_name,
                    sku: i.sku === '-' ? '' : i.sku,
                    barcodes: i.barcodes || [],
                    qty: i.quantity,
                    unitId: i.unit_id,
                    unitName: i.unit,
                    conversionQty: i.base_qty ?? i.quantity,
                    baseUnit: i.base_unit || '',
                    buyPrice: i.purchase_price,
                    discountPercent: i.discount_percent,
                    secondDiscountPercent: i.second_discount_percent,
                    thirdDiscountPercent: i.third_discount_percent,
                    fourthDiscountPercent: i.fourth_discount_percent,
                    consumed: Math.max(0, Math.round((i.quantity_received - i.quantity_remaining) * 10000) / 10000),
                }));
                // PPN exclude yang nominalnya diisi manual (tidak sama dengan persen x dasar) dipertahankan apa adanya
                const t0 = computeTotals();
                const calc = round2((t0.subtotal - t0.potFaktur + t0.biayaLain) * (parseFloat(r.pajak_persen) || 0) / 100);
                pajakManual = r.tax_mode === 'exclude' && Math.abs(calc - (parseFloat(r.pajak_nominal) || 0)) > 0.01;
                document.getElementById('pajak_nominal').value = r.pajak_nominal || 0;
                renderTable();
                fotoSaved = r.attachments || [];
                renderFoto();
                const note = document.getElementById('edit_banner');
                if (note) note.classList.remove('hidden');
            } catch (e) {
                console.error('loadEditBon:', e);
                await Swal.fire({ icon: 'error', title: 'Gagal', text: 'Bon tidak bisa dibuka untuk diubah.' });
                window.location.href = '{{ route("warehouse.receiving") }}';
            }
        }

        async function submitPenerimaan() {
            if (addedItems.length === 0) {
                SwalError('Kesalahan', 'Tidak ada item untuk disimpan!');
                return;
            }

            // K142: bon di jalan tidak bisa diubah datanya (K92d); simpan foto saja lewat endpoint foto.
            if (EDIT_ID && editInTransit) {
                if (!fotoPending.length) { SwalError('Kesalahan', 'Pilih foto dulu lewat tombol + Tambah Foto.'); return; }
                const b = document.querySelector('button[onclick="submitPenerimaan()"]');
                b.disabled = true;
                b.textContent = 'Menyimpan...';
                if (!(await uploadFotoPending(EDIT_ID))) {
                    b.disabled = false;
                    b.textContent = 'Simpan';
                    SwalError('Foto gagal diunggah', fotoUploadError);
                    return;
                }
                await Swal.fire({ icon: 'success', title: 'Foto tersimpan', text: 'Foto bon ' + editReceiptNumber + ' tersimpan.', timer: 1200, showConfirmButton: false, timerProgressBar: true });
                window.location.href = '{{ route("warehouse.receiving") }}';
                return;
            }

            const supplierId = document.getElementById('supplier_select').value;
            if (!supplierId) { SwalError('Kesalahan', 'Pilih supplier!'); return; }

            const entityId = document.getElementById('entity_faktur').value;
            if (!entityId && !EDIT_ID) { SwalError('Kesalahan', 'Pilih Entitas Faktur dulu (MISYANTO / BILIAM / DANIEL).'); return; }

            const warehouseId = document.getElementById('warehouse_pemilik').value;
            if (!warehouseId) { SwalError('Kesalahan', 'Pilih gudang tujuan (Masuk ke Gudang)!'); return; }

            const receiptNumber = document.getElementById('no_bon').value;
            const tgl = document.getElementById('tgl_bon').value;
            if (!tgl) { SwalError('Kesalahan', 'Isi Tanggal Faktur!'); return; }
            const tglDatang = document.getElementById('tgl_datang').value;
            const tot = computeTotals();

            if (addedItems.some(i => !(i.qty > 0))) { SwalError('Kesalahan', 'Jumlah semua item harus lebih dari 0.'); return; }

            // K92d: COD = barang sudah datang (stok langsung masuk), CBD = belum datang (stok menunggu).
            // Mode ubah tidak bertanya lagi: status kedatangan bon dipertahankan.
            let arrivalStatus;
            if (EDIT_ID) {
                const confirmed = await SwalConfirm('Simpan Perubahan?', `Simpan perubahan bon ${editReceiptNumber} (${addedItems.length} item)? Stok dan jurnal ikut disesuaikan.`, 'question', 'Simpan');
                if (!confirmed) return;
            } else {
                const arrival = await Swal.fire({
                    title: 'Barang sudah datang?',
                    text: `Simpan penerimaan dengan ${addedItems.length} item.`,
                    icon: 'question',
                    showCancelButton: true,
                    showDenyButton: true,
                    confirmButtonColor: '#10b981',
                    denyButtonColor: '#d97706',
                    cancelButtonColor: '#6b7280',
                    confirmButtonText: 'Sudah datang (COD)',
                    denyButtonText: 'Belum datang (CBD)',
                    cancelButtonText: 'Batal'
                });
                if (!arrival.isConfirmed && !arrival.isDenied) return;
                arrivalStatus = arrival.isConfirmed ? 'arrived' : 'in_transit';
            }
            if (arrivalStatus !== 'in_transit' && !document.getElementById('tgl_datang').disabled && !tglDatang) { SwalError('Kesalahan', 'Isi Tanggal Barang Datang!'); return; }

            const btn = document.querySelector('button[onclick="submitPenerimaan()"]');
            btn.disabled = true;
            btn.textContent = 'Menyimpan...';

            try {
                const res = await fetch(EDIT_ID ? '/api/warehouse/receiving/' + encodeURIComponent(EDIT_ID) : '/api/warehouse/receiving', {
                    method: EDIT_ID ? 'PUT' : 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || ''
                    },
                    body: JSON.stringify({
                        receipt_number: receiptNumber,
                        supplier_id: parseInt(supplierId),
                        warehouse_id: parseInt(warehouseId),
                        ...(entityId ? { entity_id: parseInt(entityId) } : {}),
                        received_date: tgl,
                        ...(arrivalStatus === 'in_transit' || document.getElementById('tgl_datang').disabled ? {} : { arrival_date: tglDatang }),
                        ...(EDIT_ID ? {} : { arrival_status: arrivalStatus }),
                        notes: document.getElementById('keterangan')?.value || '',
                        tax_mode: tot.mode,
                        no_faktur: document.getElementById('no_faktur')?.value || null,
                        pot_faktur: tot.potFaktur,
                        pajak_persen: tot.mode === 'non' ? 0 : tot.persen,
                        pajak_nominal: tot.pajak,
                        biaya_lain: tot.biayaLain,
                        items: addedItems.map((item, idx) => ({
                            ...(item.id ? { id: item.id } : {}),
                            product_id: parseInt(item.productId),
                            quantity: item.qty,
                            unit_id: parseInt(item.unitId),
                            purchase_price: item.buyPrice,
                            discount_percent: item.discountPercent ?? 0,
                            second_discount_percent: item.secondDiscountPercent ?? 0,
                            third_discount_percent: item.thirdDiscountPercent ?? 0,
                            fourth_discount_percent: item.fourthDiscountPercent ?? 0,
                            sort_order: idx,
                        }))
                    })
                });

                const data = await res.json();
                if (data.success) {
                    const savedId = data.data.receiving_id ?? EDIT_ID;
                    if (!(await uploadFotoPending(savedId))) {
                        await Swal.fire({ icon: 'warning', title: 'Bon tersimpan, foto belum', text: 'Bon sudah disimpan, tetapi foto gagal diunggah: ' + fotoUploadError + ' Tambahkan lagi lewat tombol Ubah.' });
                        window.location.href = '{{ route("warehouse.receiving.create") }}?edit=' + savedId;
                        return;
                    }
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
                        window.location.href = '{{ route("warehouse.receiving") }}';
                    }, 1200);
                } else {
                    SwalError('Gagal', data.message || 'Kesalahan tidak diketahui');
                }
            } catch (e) {
                console.error('submitPenerimaan:', e);
                SwalError('Kesalahan', e.message);
            } finally {
                btn.disabled = false;
                btn.textContent = 'Simpan';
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
                            <input id="swal-prod-hpp" type="number" data-rupiah min="0" step="any" class="swal2-input !m-0 !w-full" value="" placeholder="Kosongkan bila tidak diubah">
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
                        </div>
                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label class="block text-xs font-bold text-slate-600 mb-1">HET (opsional)</label>
                                <input id="swal-new-het" type="number" min="0" step="any" class="swal2-input !m-0 !w-full" placeholder="Harga eceran tertinggi">
                            </div>
                            @if($canEditHpp)
                            <div>
                                <label class="block text-xs font-bold text-slate-600 mb-1">Harga Modal (opsional)</label>
                                <input id="swal-new-hpp" type="number" min="0" step="any" class="swal2-input !m-0 !w-full" placeholder="Modal per satuan dasar">
                            </div>
                            @endif
                        </div>
                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label class="block text-xs font-bold text-slate-600 mb-1">${PRICE_TIERS[1].label} (Harga Jual Umum)</label>
                                <input id="swal-new-t1" type="number" min="0" step="any" class="swal2-input !m-0 !w-full" placeholder="Contoh: 165000">
                            </div>
                            <div class="${PRICE_TIERS[2].active ? '' : 'hidden'}">
                                <label class="block text-xs font-bold text-slate-600 mb-1">${PRICE_TIERS[2].label}</label>
                                <input id="swal-new-t2" type="number" min="0" step="any" class="swal2-input !m-0 !w-full" placeholder="Contoh: 155000">
                            </div>
                        </div>
                        <div class="grid grid-cols-2 gap-3">
                            <div class="${PRICE_TIERS[3].active ? '' : 'hidden'}">
                                <label class="block text-xs font-bold text-slate-600 mb-1">${PRICE_TIERS[3].label}</label>
                                <input id="swal-new-t3" type="number" min="0" step="any" class="swal2-input !m-0 !w-full" placeholder="Contoh: 145000">
                            </div>
                            <div class="${PRICE_TIERS[4].active ? '' : 'hidden'}">
                                <label class="block text-xs font-bold text-slate-600 mb-1">${PRICE_TIERS[4].label}</label>
                                <input id="swal-new-t4" type="number" min="0" step="any" class="swal2-input !m-0 !w-full" placeholder="Contoh: 135000">
                            </div>
                        </div>
                    </div>`,
                focusConfirm: false,
                showCancelButton: true,
                confirmButtonText: 'Simpan',
                cancelButtonText: 'Batal',
                confirmButtonColor: '#10b981',
                customClass: { popup: 'swal-newitem' },
                preConfirm: async () => {
                    // Read ALL fields from the form
                    const name = document.getElementById('swal-new-name').value.trim();
                    const sku = document.getElementById('swal-new-sku').value.trim();
                    const barcodeInput = document.getElementById('swal-new-barcode').value.trim();
                    const categoryId = document.getElementById('swal-new-category').value;
                    const brandId = document.getElementById('swal-new-brand').value;
                    const unitId = document.getElementById('swal-new-unit').value;
                    const t1 = document.getElementById('swal-new-t1').value;
                    const t2 = document.getElementById('swal-new-t2').value;
                    const t3 = document.getElementById('swal-new-t3').value;
                    const t4 = document.getElementById('swal-new-t4').value;
                    const het = document.getElementById('swal-new-het').value;
                    const hpp = document.getElementById('swal-new-hpp')?.value ?? ''; // K159/K178: kolom hanya ada untuk admin

                    // Validation
                    if (!name) { Swal.showValidationMessage('Nama produk wajib diisi'); return false; }
                    if (!categoryId) { Swal.showValidationMessage('Kategori wajib dipilih'); return false; }
                    if (!unitId) { Swal.showValidationMessage('Satuan dasar wajib dipilih'); return false; }
                    for (const [label, val] of [['HET', het], ['Harga Modal', hpp]]) {
                        if (val !== '' && (isNaN(Number(val)) || Number(val) < 0)) {
                            Swal.showValidationMessage(label + ' harus angka non-negatif'); return false;
                        }
                    }
                    for (const [label, val] of [[1, t1], [2, t2], [3, t3], [4, t4]].filter(([n]) => PRICE_TIERS[n].active).map(([n, v]) => [PRICE_TIERS[n].label, v])) {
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
                        price_tier_2: parseFloat(t2) || 0, // K39: tier nonaktif boleh kosong
                        price_tier_3: parseFloat(t3) || 0, // K39: tier nonaktif boleh kosong
                        price_tier_4: parseFloat(t4) || 0, // K39: tier nonaktif boleh kosong
                    };
                    if (het !== '') payload.het_price = parseFloat(het);
                    if (hpp !== '') payload.hpp = parseFloat(hpp);
                    if (brandId) payload.brand_id = parseInt(brandId);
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

        // K123: tambah supplier dari formulir penerimaan (endpoint + izin sama dengan Data Master).
        async function openNewSupplierModal() {
            const { isConfirmed, value: created } = await Swal.fire({
                title: 'Supplier Baru',
                width: 460,
                html: `<div class="space-y-3 text-left">
                    <div><label class="block text-xs font-bold text-slate-600 mb-1">Nama Supplier</label>
                        <input id="swal-sup-name" class="swal2-input !m-0 !w-full" maxlength="255"></div>
                    <div><label class="block text-xs font-bold text-slate-600 mb-1">Kontak (opsional)</label>
                        <input id="swal-sup-contact" class="swal2-input !m-0 !w-full" maxlength="255"></div>
                    <div><label class="block text-xs font-bold text-slate-600 mb-1">Telepon (opsional)</label>
                        <input id="swal-sup-phone" class="swal2-input !m-0 !w-full" maxlength="50"></div>
                    <div><label class="block text-xs font-bold text-slate-600 mb-1">Alamat (opsional)</label>
                        <input id="swal-sup-address" class="swal2-input !m-0 !w-full" maxlength="1000"></div>
                </div>`,
                showCancelButton: true,
                confirmButtonText: 'Simpan',
                cancelButtonText: 'Batal',
                focusConfirm: false,
                preConfirm: async () => {
                    const name = document.getElementById('swal-sup-name').value.trim();
                    if (!name) { Swal.showValidationMessage('Nama supplier wajib diisi'); return false; }
                    const payload = { name };
                    [['contact_person', 'swal-sup-contact'], ['phone', 'swal-sup-phone'], ['address', 'swal-sup-address']].forEach(([k, id]) => {
                        const v = document.getElementById(id).value.trim();
                        if (v) payload[k] = v;
                    });
                    try {
                        const res = await fetch('/api/suppliers', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '' },
                            body: JSON.stringify(payload),
                        });
                        const body = await res.json().catch(() => ({}));
                        if (res.status === 403) { Swal.showValidationMessage('Anda tidak memiliki izin menambah supplier. Hubungi admin.'); return false; }
                        if (!res.ok) { Swal.showValidationMessage(body.errors ? Object.values(body.errors).flat().join(' ') : (body.message || 'Gagal menyimpan supplier')); return false; }
                        return body;
                    } catch (e) { Swal.showValidationMessage('Error: ' + e.message); return false; }
                },
            });
            if (!isConfirmed || !created) return;
            suppliers.push({ id: created.id, name: created.name });
            suppliers.sort((a, b) => a.name.localeCompare(b.name));
            const sel = document.getElementById('supplier_select');
            populateSelect('supplier_select', suppliers, 'Pilih Supplier');
            sel.value = created.id;
            showToast('Supplier "' + created.name + '" ditambahkan.');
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

                    // K31: produk tidak dimuat penuh -> cari semua kode baris ini di server (per 100 kode)
                    const kodes = [...new Set(rows.map(r => String(r['Kode Item'] || r['Kode'] || r['SKU'] || r['sku'] || '').trim()).filter(Boolean))];
                    for (let i = 0; i < kodes.length; i += 100) {
                        const prm = new URLSearchParams();
                        kodes.slice(i, i + 100).forEach(k => prm.append('skus[]', k));
                        await fetchProducts(prm);
                    }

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
                    (p.barcodes && p.barcodes.some(b => String(typeof b === 'string' ? b : (b.barcode || '')).toLowerCase() === lowerKode))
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

            const d3 = parseIndonesianNumber(row['Pot 3 (%)'] || row['Disc 3'] || row['discount3']);
            const d4 = parseIndonesianNumber(row['Pot 4 (%)'] || row['Disc 4'] || row['discount4']);

            // Batch code (same logic as updateProductDetails)
            const batchCode = 'BCH-' + (prod.sku || 'XXX') + '-' + whCode + '-' + dateStr;

            // Rack: use currently selected rack from form
            const rackId = '';
            const rack = null;

            // Compute TRUE converted quantity (qty in base unit) using same factor helper
            const convFactor = getConversionFactor(prod, unitId);
            const convQty = (convFactor !== null) ? qty * convFactor : qty;

            addedItems.push({
                productId: prod.id,
                prodName: prod.name,
                sku: prod.sku || '',
                barcodes: prod.barcodes || [],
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
                thirdDiscountPercent: d3 === null ? 0 : d3,
                fourthDiscountPercent: d4 === null ? 0 : d4,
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
                { 'Kode Item': '', 'Keterangan': '', 'Jumlah': 1, 'Satuan': '', 'Harga': 0, 'Pot (%)': 0, 'Pot 2 (%)': 0, 'Pot 3 (%)': 0, 'Pot 4 (%)': 0 }
            ]);
            XLSX.utils.book_append_sheet(wb, ws, 'Template');
            XLSX.writeFile(wb, 'template_penerimaan.xlsx');
        };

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
            loadMasterData().then(loadEditBon);
            onTaxModeChange(false);
            renderTable();
            renderFoto();
        });
    </script>
    <style>
    /* M3: dialog "Item Baru" di HP landscape: ringkas, isi digulir, tombol Simpan tetap terlihat */
    @media (orientation: landscape) and (max-height: 500px) {
        .swal-newitem { padding: .5rem .75rem; max-height: calc(100dvh - 1rem); margin: .5rem auto; }
        .swal-newitem .swal2-title { font-size: 1rem; line-height: 1.4; padding: 0; margin: .25rem 0 0; }
        .swal-newitem .swal2-html-container { max-height: calc(100dvh - 9rem); overflow-y: auto; margin: .5rem 0 0; padding: 0 .25rem; }
        .swal-newitem .swal2-input, .swal-newitem .swal2-select { height: 2.25rem; font-size: .8rem; padding: 0 .5rem; }
        .swal-newitem .swal2-actions { margin: .5rem 0 0; }
        .swal-newitem .swal2-validation-message { margin: .25rem 0 0; padding: .25rem .5rem; }
    }
    </style>
    @include('partials.k95-stock-owner')
    @include('partials.footer-scripts')
</body>
</html>
