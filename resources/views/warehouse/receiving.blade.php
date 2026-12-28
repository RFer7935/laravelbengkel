@include('partials.head', ['title' => 'Daftar Bon Masuk - Bengkel Pro'])
<body class="h-full bg-slate-50 flex overflow-hidden">

    <!-- LEFT SIDEBAR -->
    @include('partials.sidebar-universal', ['active' => 'penerimaan'])

    <!-- MAIN CONTENT AREA -->
    <main class="flex-1 flex flex-col min-w-0 overflow-y-auto">
        <!-- Top Bar Header -->
        @include('partials.header-warehouse', ['title' => 'Daftar Bon Masuk'])

        <!-- Content Body -->
        <div class="p-4 sm:p-8 space-y-6">

            <div class="bg-white border border-slate-100 rounded-3xl shadow-[0_4px_20px_rgba(15,23,42,0.02)] overflow-hidden shrink-0">
                <div class="p-4 sm:p-6 border-b border-slate-100 flex flex-wrap gap-2 justify-between items-center bg-slate-50/30">
                    <h3 class="text-sm font-extrabold text-slate-800 uppercase tracking-wider">Daftar Bon Masuk</h3>
                    <a href="{{ route('warehouse.receiving.create') }}" id="btn_tambah_bon"
                       class="px-4 py-2 rounded-xl text-xs font-bold bg-[#005D3F] hover:bg-[#004A32] text-white shadow-md transition-all cursor-pointer">
                        + Tambah Bon <span class="opacity-70 font-semibold ml-1">(F9)</span>
                    </a>
                </div>
                {{-- K92d: tab COD (barang sudah datang, stok sudah masuk) / CBD (barang belum datang) --}}
                <div class="px-4 sm:px-6 pt-3 border-b border-slate-100 flex flex-wrap gap-2" role="tablist">
                    <button type="button" role="tab" id="tab_arrived" onclick="setHistoryTab('arrived')"
                        class="history_tab px-4 py-2 rounded-t-xl text-xs font-bold border border-b-0 cursor-pointer">COD (Sudah Datang)</button>
                    <button type="button" role="tab" id="tab_in_transit" onclick="setHistoryTab('in_transit')"
                        class="history_tab px-4 py-2 rounded-t-xl text-xs font-bold border border-b-0 cursor-pointer">CBD (Belum Datang)</button>
                </div>
                <div class="px-6 py-4 border-b border-slate-100 grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 gap-3 items-end">
                    <div class="col-span-2">
                        <label for="hf_q" class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-1">Kata Kunci</label>
                        <div class="flex gap-2">
                            <input type="search" id="hf_q" placeholder="No transaksi, no faktur, keterangan, supplier, nama produk, barcode" class="w-full px-3 py-2 bg-white border border-slate-200 rounded-xl text-xs font-semibold text-slate-700 focus:outline-none focus:border-emerald-600">
                            <button type="button" onclick="loadReceivingHistory()" class="px-4 py-2 rounded-xl text-xs font-bold bg-emerald-600 hover:bg-emerald-700 text-white cursor-pointer">Cari</button>
                        </div>
                    </div>
                    <div>
                        <label for="hf_warehouse" class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-1">Gudang</label>
                        <select id="hf_warehouse" data-searchable onchange="loadReceivingHistory()" class="w-full px-3 py-2 bg-white border border-slate-200 rounded-xl text-xs font-semibold text-slate-700 focus:outline-none focus:border-emerald-600">
                            <option value="">Semua Gudang</option>
                        </select>
                    </div>
                    <div>
                        <label for="hf_supplier" class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-1">Filter 1 Supplier</label>
                        <div class="relative">
                            <select id="hf_supplier" data-searchable data-placeholder="Cari & pilih 1 supplier..." onchange="loadReceivingHistory()" class="w-full pl-3 pr-8 py-2 bg-white border border-slate-200 rounded-xl text-xs font-semibold text-slate-700 focus:outline-none focus:border-emerald-600">
                                <option value="">Semua Supplier</option>
                            </select>
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true" class="pointer-events-none absolute right-2.5 top-1/2 -translate-y-1/2 w-3.5 h-3.5 text-slate-400">
                                <path stroke-linecap="round" stroke-linejoin="round" d="m19.5 8.25-7.5 7.5-7.5-7.5" />
                            </svg>
                        </div>
                    </div>
                    <div>
                        <label for="hf_date_from" class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-1">Periode dari</label>
                        <input type="date" id="hf_date_from" onchange="loadReceivingHistory()" class="w-full px-3 py-2 bg-white border border-slate-200 rounded-xl text-xs font-semibold text-slate-700 focus:outline-none focus:border-emerald-600">
                    </div>
                    <div>
                        <label for="hf_date_to" class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-1">s.d.</label>
                        <input type="date" id="hf_date_to" onchange="loadReceivingHistory()" class="w-full px-3 py-2 bg-white border border-slate-200 rounded-xl text-xs font-semibold text-slate-700 focus:outline-none focus:border-emerald-600">
                    </div>
                    <div>
                        <label for="hf_sort" class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-1">Urut berdasar</label>
                        <div class="flex gap-2">
                            <select id="hf_sort" onchange="loadReceivingHistory()" class="w-full px-3 py-2 bg-white border border-slate-200 rounded-xl text-xs font-semibold text-slate-700 focus:outline-none focus:border-emerald-600">
                                <option value="receipt_number" selected>No Transaksi</option>
                                <option value="received_date">Tanggal Faktur</option>
                                <option value="arrival_date">Tanggal Datang</option>
                                <option value="entity">Entitas Faktur</option>
                                <option value="warehouse">Gudang</option>
                                <option value="supplier">Supplier</option>
                                <option value="no_faktur">No Faktur</option>
                                <option value="notes">Keterangan</option>
                                <option value="total_akhir">Total</option>
                                <option value="created_by">User Buat</option>
                                <option value="updated_by">User Ubah</option>
                                <option value="tax_mode">PPN</option>
                            </select>
                            <button type="button" id="hf_dir" data-dir="desc" onclick="toggleSortDir()" title="Ubah arah urutan"
                                class="px-3 py-2 rounded-xl text-xs font-bold border border-slate-200 text-slate-600 bg-white hover:bg-slate-50 cursor-pointer">Z-A</button>
                        </div>
                    </div>
                    <div>
                        <button type="button" onclick="resetHistoryFilters()" class="w-full px-3 py-2 rounded-xl text-xs font-bold border border-slate-200 text-slate-600 bg-white hover:bg-slate-50 transition-all cursor-pointer">Reset</button>
                    </div>
                </div>
                <div class="px-6 py-2 text-[11px] font-bold text-slate-500 border-b border-slate-100 flex flex-wrap items-center justify-between gap-2">
                    <span>Total data ditemukan: <span id="history_count">0</span></span>
                    <span id="active_supplier_badge" class="hidden inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-800 text-[11px] font-bold">
                        <span>Supplier: <span id="active_supplier_name"></span></span>
                        <button type="button" onclick="clearSupplierFilter()" aria-label="Hapus filter supplier" class="hover:text-emerald-950 cursor-pointer font-extrabold">&times;</button>
                    </span>
                </div>
                <div class="overflow-x-auto">
                    <style>
                        #history_tbody th[data-sort]{cursor:pointer;transition:color .15s}
                        #history_tbody th[data-sort]:hover{color:#047857}
                        #history_tbody th[data-sort]:focus-visible{outline:2px solid #059669;outline-offset:-2px;color:#047857}
                        #history_tbody th[data-sort].sort-asc::after{content:" \25B2";color:#047857}
                        #history_tbody th[data-sort].sort-desc::after{content:" \25BC";color:#047857}
                    </style>
                    <table class="w-full border-collapse text-left text-xs text-slate-600" id="history_tbody" data-paginate>
                        <thead>
                            <tr class="bg-slate-50/50 border-b border-slate-100 text-[10px] font-bold text-slate-400 tracking-wider uppercase select-none">
                                <th class="px-4 py-4" data-sort="receipt_number" tabindex="0" aria-sort="none">No Transaksi</th>
                                <th class="px-4 py-4" data-sort="received_date" tabindex="0" aria-sort="none">Tanggal Faktur</th>
                                <th class="px-4 py-4" data-sort="arrival_date" tabindex="0" aria-sort="none">Tanggal Datang</th>
                                <th class="px-4 py-4" data-sort="entity" tabindex="0" aria-sort="none">Entitas Faktur</th>
                                <th class="px-4 py-4" data-sort="warehouse" tabindex="0" aria-sort="none">Gudang</th>
                                <th class="px-4 py-4" data-sort="supplier" tabindex="0" aria-sort="none">Supplier</th>
                                <th class="px-4 py-4" data-sort="no_faktur" tabindex="0" aria-sort="none">No Faktur</th>
                                <th class="px-4 py-4" data-sort="notes" tabindex="0" aria-sort="none">Keterangan</th>
                                <th class="px-4 py-4 text-right" data-sort="total_akhir" tabindex="0" aria-sort="none">Total</th>
                                <th class="px-4 py-4" data-sort="created_by" tabindex="0" aria-sort="none">User Buat</th>
                                <th class="px-4 py-4" data-sort="updated_by" tabindex="0" aria-sort="none">User Ubah</th>
                                <th class="px-4 py-4" data-sort="tax_mode" tabindex="0" aria-sort="none">PPN</th>
                                <th class="px-4 py-4 text-right">Sisa Utang</th>
                                <th class="px-4 py-4 text-center">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-50 font-medium" id="history_table">
                            <tr data-tp-ignore><td colspan="14" class="px-6 py-8 text-center text-slate-400">Memuat riwayat...</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Modal: Pilih Item untuk Retur -->
            <div id="return_modal" class="fixed inset-0 bg-black/50 flex items-center justify-center z-50 hidden">
                <div class="bg-white rounded-3xl max-w-3xl w-full mx-4 shadow-[0_10px_40px_rgba(0,0,0,0.3)] max-h-[calc(100dvh-2rem)] overflow-y-auto">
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
                <div class="bg-white rounded-3xl max-w-xl w-full mx-4 shadow-[0_10px_40px_rgba(0,0,0,0.3)] max-h-[calc(100dvh-2rem)] overflow-y-auto">
                    <div class="p-6 border-b border-slate-100 flex justify-between items-center">
                        <h4 class="text-sm font-extrabold text-slate-800 uppercase tracking-wider" id="payment_modal_title">Bayar Hutang Supplier</h4>
                        <button type="button" onclick="closePayModal()" class="text-slate-400 hover:text-slate-600 cursor-pointer text-2xl font-bold">&times;</button>
                    </div>
                    <div class="p-6 space-y-4">
                        <div>
                            <label class="block text-[10px] font-extrabold text-slate-400 uppercase tracking-wider mb-2">Nilai Bayar (Rp)</label>
                            <input type="text" inputmode="numeric" data-rupiah id="pay_amount" value="0"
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
                            <label class="block text-[10px] font-extrabold text-slate-400 uppercase tracking-wider mb-2">Dibayar dari entitas</label>
                            <select id="pay_payer_entity" data-searchable class="w-full bg-white border border-slate-200 rounded-xl px-3 py-2 text-xs font-semibold text-slate-700 focus:outline-none focus:border-emerald-600 appearance-none cursor-pointer"></select>
                            <p class="text-[10px] text-slate-400 mt-1">Bila beda dengan pemilik bon, otomatis tercatat sebagai tagihan antar entitas.</p>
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

            <!-- K92c: foto bon diperbesar -->
            <div id="photo_lightbox" class="fixed inset-0 bg-black/80 flex items-center justify-center z-[60] hidden p-4" onclick="closePhoto()">
                <img id="photo_lightbox_img" alt="Foto bon" class="max-w-full max-h-[calc(100dvh-2rem)] rounded-xl shadow-2xl">
                <button type="button" class="absolute top-3 right-4 text-white text-3xl font-bold cursor-pointer" aria-label="Tutup">&times;</button>
            </div>

            <!-- Modal: Detail Bon -->
            <div id="detail_modal" class="fixed inset-0 bg-black/50 flex items-center justify-center z-50 hidden">
                <div class="bg-white rounded-3xl max-w-5xl w-full mx-4 shadow-[0_10px_40px_rgba(0,0,0,0.3)] max-h-[calc(100dvh-2rem)] overflow-y-auto">
                    <div class="p-6 border-b border-slate-100 flex justify-between items-center">
                        <h4 class="text-sm font-extrabold text-slate-800 uppercase tracking-wider" id="detail_modal_title">Detail Bon</h4>
                        <a id="detail_edit_link" href="#" class="hidden ml-auto mr-4 px-3 py-1.5 rounded-lg text-xs font-bold border border-amber-200 text-amber-700 bg-amber-50 hover:bg-amber-100">Ubah Bon</a>
                        <button type="button" onclick="closeDetailModal()" class="text-slate-400 hover:text-slate-600 cursor-pointer text-2xl font-bold">&times;</button>
                    </div>
                    <div class="p-6 space-y-4">
                        <div id="detail_meta" class="grid grid-cols-2 md:grid-cols-4 gap-3 text-xs text-slate-600"></div>
                        <div id="detail_photos_wrap" class="hidden">
                            <div class="text-[10px] font-bold text-slate-400 uppercase mb-2">Foto Bon</div>
                            <div id="detail_photos" class="flex flex-wrap gap-3"></div>
                        </div>
                        <div class="overflow-x-auto">
                            <table class="w-full border-collapse text-left text-xs text-slate-600">
                                <thead>
                                    <tr class="bg-slate-50 border-b border-slate-100 text-[10px] font-bold text-slate-400 uppercase">
                                        <th class="px-3 py-3">Produk</th>
                                        <th class="px-3 py-3">Barcode</th>
                                        <th class="px-3 py-3 text-right">Jumlah</th>
                                        <th class="px-3 py-3 text-right">Harga</th>
                                        <th class="px-3 py-3 text-right">Pot 1 %</th>
                                        <th class="px-3 py-3 text-right">Pot 2 %</th>
                                        <th class="px-3 py-3 text-right">Pot 3 %</th>
                                        <th class="px-3 py-3 text-right">Pot 4 %</th>
                                        <th class="px-3 py-3 text-right">Total</th>
                                        @if(\App\Models\Product::hppVisibleTo(auth()->user()))<th class="px-3 py-3 text-right" title="Harga Modal Faktur per pcs: harga setelah potongan + porsi potongan faktur + biaya lain + PPN">Modal Produk / pcs</th>@endif
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-50" id="detail_items"></tbody>
                            </table>
                        </div>
                        {{-- K225: hanya tampil bila bon ini pernah diretur --}}
                        <div id="detail_returns_wrap" class="hidden">
                            <div class="text-[10px] font-bold text-slate-400 uppercase mb-2">Riwayat Retur</div>
                            <div class="overflow-x-auto">
                                <table class="w-full border-collapse text-left text-xs text-slate-600">
                                    <thead>
                                        <tr class="bg-slate-50 border-b border-slate-100 text-[10px] font-bold text-slate-400 uppercase">
                                            <th class="px-3 py-3">Tanggal</th>
                                            <th class="px-3 py-3">Barang</th>
                                            <th class="px-3 py-3 text-right">Jumlah</th>
                                            @if(\App\Models\Product::hppVisibleTo(auth()->user()))<th class="px-3 py-3 text-right" title="Nilai barang yang diretur (jumlah x modal bon), belum termasuk PPN">Nilai</th>@endif
                                            <th class="px-3 py-3">Alasan</th>
                                            <th class="px-3 py-3">Pengguna</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-slate-50" id="detail_returns"></tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

        </div>
    </main>

    <!-- JS Logic -->
    <script src="{{ asset('js/inline-table-tools.js') }}?v={{ filemtime(public_path('js/inline-table-tools.js')) }}"></script>
    <script>
        // K92c
        const CAN_EDIT_RECEIVING = @json(auth()->user()?->hasPermission('ubah_bon_masuk') ?? false);
        let suppliers = [];
        let warehouses = [];
        let receivingHistory = [];
        let selectedReceiving = null;
        let returnItems = [];
        let selectedPaymentReceiving = null;
        let historyTab = 'arrived'; // K92d: 'arrived' (COD) | 'in_transit' (CBD)

        // Local YYYY-MM-DD (toISOString would give yesterday before 07:00 WIB).
        function localYmd(d) {
            return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
        }

        function esc(v) {
            return String(v ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
        }

        // K123: kolom kode menampilkan barcode pertama; sisanya di tooltip; tanpa barcode "-".
        function barcodeCell(list) {
            const b = (list || []).filter(Boolean);
            if (!b.length) return '-';
            return esc(b[0]) + (b.length > 1 ? ` <span class="text-[10px] text-slate-400" title="${esc(b.join(', '))}">+${b.length - 1}</span>` : '');
        }

        const TAX_LABEL = { non: 'Non', include: 'Include', exclude: 'Exclude' };

        function setDefaultPeriod() {
            // K92d: bon CBD yang masih terbuka tidak boleh tersembunyi oleh periode bulan ini.
            if (historyTab === 'in_transit') {
                document.getElementById('hf_date_from').value = '';
                document.getElementById('hf_date_to').value = '';
                return;
            }
            const now = new Date();
            document.getElementById('hf_date_from').value = localYmd(new Date(now.getFullYear(), now.getMonth(), 1));
            document.getElementById('hf_date_to').value = localYmd(now);
        }

        async function loadFilterData() {
            const [sRes, wRes] = await Promise.allSettled([
                fetch('/api/warehouse/suppliers', { headers: { 'Accept': 'application/json' } }),
                fetch('/api/warehouses', { headers: { 'Accept': 'application/json' } }),
            ]);
            try {
                if (sRes.status === 'fulfilled' && sRes.value.ok) {
                    const sData = await sRes.value.json();
                    suppliers = Array.isArray(sData) ? sData : (sData.data || []);
                }
            } catch (e) { console.error('loadFilterData suppliers:', e); }
            try {
                if (wRes.status === 'fulfilled' && wRes.value.ok) {
                    const wData = await wRes.value.json();
                    warehouses = Array.isArray(wData) ? wData : (wData.data || []);
                }
            } catch (e) { console.error('loadFilterData warehouses:', e); }
            const fill = (id, list, allLabel, labelFn) => {
                const sel = document.getElementById(id);
                sel.innerHTML = '<option value="">' + allLabel + '</option>' +
                    (list || []).map(x => `<option value="${x.id}">${esc(labelFn(x))}</option>`).join('');
            };
            fill('hf_supplier', suppliers, 'Semua Supplier', x => x.name);
            fill('hf_warehouse', warehouses, 'Semua Gudang', x => x.name + (x.code ? ' (' + x.code + ')' : ''));
        }

        window.setHistoryTab = function(tab) {
            historyTab = tab;
            document.querySelectorAll('.history_tab').forEach(b => {
                const on = b.id === 'tab_' + tab;
                b.setAttribute('aria-selected', on ? 'true' : 'false');
                b.classList.toggle('bg-[#005D3F]', on);
                b.classList.toggle('text-white', on);
                b.classList.toggle('border-[#005D3F]', on);
                b.classList.toggle('bg-white', !on);
                b.classList.toggle('text-slate-600', !on);
                b.classList.toggle('border-slate-200', !on);
            });
            setDefaultPeriod();
            loadReceivingHistory();
        };

        window.toggleSortDir = function() {
            const b = document.getElementById('hf_dir');
            const next = b.dataset.dir === 'desc' ? 'asc' : 'desc';
            b.dataset.dir = next;
            b.textContent = next === 'desc' ? 'Z-A' : 'A-Z';
            loadReceivingHistory();
        };

        function paintReceivingSort() {
            const key = document.getElementById('hf_sort')?.value || 'receipt_number';
            const dir = document.getElementById('hf_dir')?.dataset.dir || 'desc';
            document.querySelectorAll('#history_tbody th[data-sort]').forEach(th => {
                const active = th.dataset.sort === key;
                th.classList.toggle('sort-asc', active && dir === 'asc');
                th.classList.toggle('sort-desc', active && dir === 'desc');
                th.setAttribute('aria-sort', active ? (dir === 'asc' ? 'ascending' : 'descending') : 'none');
            });
        }

        function sortByColumn(key) {
            if (!key) return;
            const sortEl = document.getElementById('hf_sort');
            const dirEl = document.getElementById('hf_dir');
            const nextDir = sortEl.value === key
                ? (dirEl.dataset.dir === 'desc' ? 'asc' : 'desc')
                : (key === 'receipt_number' ? 'desc' : 'asc');
            sortEl.value = key;
            dirEl.dataset.dir = nextDir;
            dirEl.textContent = nextDir === 'desc' ? 'Z-A' : 'A-Z';
            loadReceivingHistory();
        }

        function updateActiveSupplierBadge() {
            const sel = document.getElementById('hf_supplier');
            const badge = document.getElementById('active_supplier_badge');
            const nameEl = document.getElementById('active_supplier_name');
            if (!sel || !badge || !nameEl) return;
            const opt = sel.options[sel.selectedIndex];
            const active = Boolean(sel.value && opt);
            badge.classList.toggle('hidden', !active);
            if (active) nameEl.textContent = opt.textContent.trim();
        }

        window.clearSupplierFilter = function() {
            const sel = document.getElementById('hf_supplier');
            if (sel) sel.value = '';
            loadReceivingHistory();
        };

        window.resetHistoryFilters = function() {
            ['hf_q', 'hf_supplier', 'hf_warehouse'].forEach(id => { document.getElementById(id).value = ''; });
            document.getElementById('hf_sort').value = 'receipt_number';
            const b = document.getElementById('hf_dir');
            b.dataset.dir = 'desc';
            b.textContent = 'Z-A';
            setDefaultPeriod();
            loadReceivingHistory();
        };

        function historyQueryString() {
            const params = new URLSearchParams();
            const val = id => (document.getElementById(id)?.value || '').trim();
            let dateFrom = val('hf_date_from');
            let dateTo = val('hf_date_to');
            if (dateFrom && dateTo && dateFrom > dateTo) { const t = dateFrom; dateFrom = dateTo; dateTo = t; }
            if (val('hf_q')) params.set('q', val('hf_q'));
            if (val('hf_supplier')) params.set('supplier_id', val('hf_supplier'));
            if (val('hf_warehouse')) params.set('warehouse_id', val('hf_warehouse'));
            if (dateFrom) params.set('date_from', dateFrom);
            if (dateTo) params.set('date_to', dateTo);
            params.set('sort_by', val('hf_sort') || 'receipt_number');
            params.set('sort_dir', document.getElementById('hf_dir').dataset.dir);
            params.set('arrival_status', historyTab);
            params.set('limit', '500');
            return params.toString();
        }

        async function loadReceivingHistory() {
            paintReceivingSort();
            updateActiveSupplierBadge();
            try {
                const res = await fetch('/api/warehouse/receiving-history?' + historyQueryString(), { headers: { 'Accept': 'application/json' } });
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
            document.getElementById('history_count').textContent = receivingHistory.length;
            if (!receivingHistory.length) {
                tbody.innerHTML = '<tr data-tp-ignore><td colspan="14" class="px-6 py-8 text-center text-slate-400">Tidak ada bon masuk yang cocok dengan filter</td></tr>';
                return;
            }
            tbody.innerHTML = receivingHistory.map(r => `
                <tr class="hover:bg-slate-50/40 transition-colors" data-receiving-id="${r.id}">
                    <td class="px-4 py-3 text-slate-800 font-bold" id="h_receipt_${r.id}">${esc(r.receipt_number ?? '-')}</td>
                    <td class="px-4 py-3">${esc(fmtTanggal(r.received_date))}</td>
                    <td class="px-4 py-3">${esc(r.arrival_date ? fmtTanggal(r.arrival_date) : (r.arrival_status === 'in_transit' ? 'Belum datang' : '-'))}</td>
                    <td class="px-4 py-3">${esc(r.entity || '-')}</td>
                    <td class="px-4 py-3">${esc(r.warehouse || '-')}</td>
                    <td class="px-4 py-3">${esc(r.supplier || '-')}</td>
                    <td class="px-4 py-3">${esc(r.no_faktur || '-')}</td>
                    <td class="px-4 py-3">${esc(r.notes || '-')}</td>
                    <td class="px-4 py-3 text-right font-bold text-slate-800">${formatRupiah(r.total_akhir)}</td>
                    <td class="px-4 py-3">${esc(r.created_by_name || '-')}</td>
                    <td class="px-4 py-3">${esc(r.updated_by_name || '-')}</td>
                    <td class="px-4 py-3">${TAX_LABEL[r.tax_mode] || '-'}</td>
                    <td class="px-4 py-3 text-right text-slate-500 font-bold" id="h_outstanding_${r.id}">-</td>
                    <td class="px-4 py-3 text-center whitespace-nowrap">
                        <button type="button" onclick="openDetailModal(${r.id})"
                            class="px-2.5 py-1.5 rounded-lg text-xs font-bold border border-slate-200 text-slate-700 bg-white hover:bg-slate-50 transition-all cursor-pointer">
                            Detail
                        </button>
                        ${CAN_EDIT_RECEIVING ? `<a href="{{ route('warehouse.receiving.create') }}?edit=${r.id}"
                            class="inline-block px-2.5 py-1.5 rounded-lg text-xs font-bold border border-amber-200 text-amber-700 bg-amber-50 hover:bg-amber-100 transition-all cursor-pointer">
                            Ubah
                        </a>` : ''}
                        ${r.arrival_status === 'in_transit' ? `
                        <button type="button" onclick="arriveReceiving(${r.id})"
                            class="px-2.5 py-1.5 rounded-lg text-xs font-bold border border-emerald-600 text-white bg-[#005D3F] hover:bg-[#004A32] transition-all cursor-pointer">
                            Barang sudah datang
                        </button>` : `                        <button type="button" onclick="openReturnModal(${r.id})"
                            class="px-2.5 py-1.5 rounded-lg text-xs font-bold border border-rose-200 text-rose-700 bg-rose-50 hover:bg-rose-100 transition-all cursor-pointer">
                            Retur
                        </button>`}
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
                    const outstanding = parseFloat(res.value.data.outstanding) || 0;
                    cell.innerHTML = formatRupiah(outstanding);
                    cell.classList.toggle('text-emerald-700', outstanding > 0);
                    cell.classList.toggle('text-slate-500', outstanding <= 0);
                    const payBtn = cell.closest('tr').querySelector('.pay_btn');
                    if (payBtn) payBtn.classList.toggle('hidden', outstanding <= 0);
                    cell.closest('tr').dataset.outstanding = outstanding;
                }
            });
        }

        async function openDetailModal(receivingId) {
            try {
                const res = await fetch(`/api/warehouse/receiving-detail/${receivingId}`);
                if (!res.ok) throw new Error('HTTP ' + res.status);
                const d = await res.json();
                const r = d.receiving || {};
                document.getElementById('detail_modal_title').textContent = 'Detail Bon #' + (r.receipt_number ?? '');
                const dmy = v => v ? v.split('-').reverse().join('/') : '-';
                const meta = [
                    ['Tanggal Faktur', dmy(r.received_date)],
                    ['Tanggal Barang Datang', r.arrival_date ? dmy(r.arrival_date) : (r.arrival_status === 'in_transit' ? 'Belum datang' : '-')],
                    ['Entitas Faktur', r.entity_name || r.entity || '-'],
                    ['User Buat', r.created_by_name || '-'],
                    ['User Ubah', r.updated_by_name || '-'],
                    ['Subtotal Item', formatRupiah(r.subtotal_items)],
                    ['Potongan Nota', formatRupiah(r.pot_faktur)],
                    ['Biaya Lain', formatRupiah(r.biaya_lain)],
                    ['PPN (' + (TAX_LABEL[r.tax_mode] || '-') + ')', (r.pajak_persen || 0) + '% = ' + formatRupiah(r.pajak_nominal)],
                    ['Total Akhir', formatRupiah(r.total_akhir)],
                ];
                document.getElementById('detail_meta').innerHTML = meta.map(([k, v]) =>
                    `<div class="bg-slate-50 rounded-xl px-3 py-2"><div class="text-[10px] font-bold text-slate-400 uppercase">${k}</div><div class="font-bold text-slate-800">${esc(v)}</div></div>`).join('');
                const n = x => (parseFloat(x) || 0).toLocaleString('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
                document.getElementById('detail_items').innerHTML = (d.items || []).map(i => `
                    <tr>
                        <td class="px-3 py-2 font-bold text-slate-800">${esc(i.product_name)}</td>
                        <td class="px-3 py-2 font-mono barcode-text barcode-dense">${barcodeCell(i.barcodes)}</td>
                        <td class="px-3 py-2 text-right">${i.quantity} ${esc(i.unit)}</td>
                        <td class="px-3 py-2 text-right">${n(i.purchase_price)}</td>
                        <td class="px-3 py-2 text-right">${i.discount_percent}</td>
                        <td class="px-3 py-2 text-right">${i.second_discount_percent}</td>
                        <td class="px-3 py-2 text-right">${i.third_discount_percent}</td>
                        <td class="px-3 py-2 text-right">${i.fourth_discount_percent}</td>
                        <td class="px-3 py-2 text-right font-bold text-emerald-800">${n(i.total_price)}</td>
                        ${@json(\App\Models\Product::hppVisibleTo(auth()->user())) ? `<td class="px-3 py-2 text-right font-bold text-slate-700">${i.modal_per_pcs == null ? '-' : n(i.modal_per_pcs)}</td>` : ''}
                    </tr>`).join('');
                renderDetailReturns(d.returns || []);
                renderDetailPhotos(r);
                const editLink = document.getElementById('detail_edit_link');
                editLink.classList.toggle('hidden', !CAN_EDIT_RECEIVING);
                editLink.href = '{{ route('warehouse.receiving.create') }}?edit=' + r.id;
                document.getElementById('detail_modal').classList.remove('hidden');
            } catch (e) {
                console.error('openDetailModal:', e);
                Swal.fire({ icon: 'error', title: 'Gagal', text: 'Gagal membuka detail bon' });
            }
        }

        // K225
        function renderDetailReturns(list) {
            const n = x => (parseFloat(x) || 0).toLocaleString('id-ID', { maximumFractionDigits: 4 });
            document.getElementById('detail_returns_wrap').classList.toggle('hidden', list.length === 0);
            document.getElementById('detail_returns').innerHTML = list.map(x => `
                <tr>
                    <td class="px-3 py-2 whitespace-nowrap">${esc(x.return_date.split('-').reverse().join('/'))}</td>
                    <td class="px-3 py-2 font-bold text-slate-800">${esc(x.product_name)}</td>
                    <td class="px-3 py-2 text-right whitespace-nowrap">${n(x.quantity)} ${esc(x.base_unit)}</td>
                    ${@json(\App\Models\Product::hppVisibleTo(auth()->user())) ? `<td class="px-3 py-2 text-right whitespace-nowrap">${formatRupiah(x.value)}</td>` : ''}
                    <td class="px-3 py-2"><div class="min-w-[12rem] max-w-xs break-words">${esc(x.reason || '-')}</div></td>
                    <td class="px-3 py-2">${esc(x.user_name || '-')}</td>
                </tr>`).join('');
        }

        // K92c: foto bon: gambar kecil, klik untuk memperbesar; hapus butuh ubah_bon_masuk
        function renderDetailPhotos(r) {
            const list = r.attachments || [];
            const box = document.getElementById('detail_photos');
            box.innerHTML = '';
            document.getElementById('detail_photos_wrap').classList.toggle('hidden', list.length === 0);
            list.forEach(a => {
                const w = document.createElement('div');
                w.className = 'relative w-24 h-24 rounded-xl overflow-hidden border border-slate-200 bg-slate-50';
                const img = document.createElement('img');
                img.src = a.url; img.alt = a.name || 'Foto bon'; img.loading = 'lazy';
                img.className = 'w-full h-full object-cover cursor-zoom-in';
                img.onclick = () => openPhoto(a.url);
                w.appendChild(img);
                if (CAN_EDIT_RECEIVING) {
                    const x = document.createElement('button');
                    x.type = 'button'; x.textContent = '×'; x.setAttribute('aria-label', 'Hapus foto');
                    x.className = 'absolute top-1 right-1 w-6 h-6 rounded-full bg-black/60 text-white text-sm leading-none font-bold cursor-pointer';
                    x.onclick = () => deletePhoto(r.id, a.id);
                    w.appendChild(x);
                }
                box.appendChild(w);
            });
        }

        function openPhoto(url) {
            document.getElementById('photo_lightbox_img').src = url;
            document.getElementById('photo_lightbox').classList.remove('hidden');
        }

        function closePhoto() {
            document.getElementById('photo_lightbox').classList.add('hidden');
        }

        async function deletePhoto(receivingId, id) {
            const ok = await Swal.fire({ title: 'Hapus foto?', text: 'Foto ini dihapus dari bon.', icon: 'warning', showCancelButton: true, confirmButtonText: 'Hapus', cancelButtonText: 'Batal' });
            if (!ok.isConfirmed) return;
            const res = await fetch('/api/warehouse/receiving-attachment/' + id, {
                method: 'DELETE',
                headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '' }
            });
            if (!res.ok) { Swal.fire({ icon: 'error', title: 'Gagal', text: 'Foto tidak bisa dihapus.' }); return; }
            openDetailModal(receivingId);
        }

        function closeDetailModal() {
            document.getElementById('detail_modal').classList.add('hidden');
        }

        async function openReturnModal(receivingId) {
            selectedReceiving = null;
            returnItems = [];

            try {
                const res = await fetch(`/api/warehouse/receiving-detail/${receivingId}`);
                const data = await res.json();
                selectedReceiving = data.receiving;
                document.getElementById('return_modal_title').innerText = 'Retur Barang - Bon #' + (selectedReceiving.receipt_number ?? '');

                // Produk sama di dua baris bon: baris dibedakan lewat harga beli masing-masing (K226).
                const lineCount = data.items.reduce((n, i) => (n[i.product_id] = (n[i.product_id] || 0) + 1, n), {});
                const priceHint = item => lineCount[item.product_id] > 1
                    ? `<div class="text-[10px] font-normal text-slate-500">Harga beli ${esc(formatRupiah(item.purchase_price))} / ${esc(item.unit)}</div>`
                    : '';

                // Build item rows with return qty input (max = quantity_remaining)
                const container = document.getElementById('return_items_container');
                container.innerHTML = `
                    <div class="overflow-x-auto"><table class="w-full border-collapse text-left text-xs text-slate-600">
                        <thead>
                            <tr class="bg-slate-50 border-b border-slate-100 text-[10px] font-bold text-slate-400 uppercase">
                                <th class="px-4 py-3">Produk</th>
                                <th class="px-4 py-3">Barcode</th>
                                <th class="px-4 py-3 text-center">Tersedia</th>
                                <th class="px-4 py-3 text-center">Qty Retur</th>
                                <th class="px-4 py-3">Alasan</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-50">
                            ${data.items.map(item => `
                                <tr>
                                    <td class="px-4 py-3 font-bold text-slate-800">${item.product_name ?? '-'}${item.non_inventory ? ' <span class="ml-1 rounded bg-slate-100 px-1.5 py-0.5 text-[9px] font-bold text-slate-500">Non-inventaris</span>' : ''}${priceHint(item)}</td>
                                    <td class="px-4 py-3 font-mono barcode-text barcode-dense">${barcodeCell(item.barcodes)}</td>
                                    <td class="px-4 py-3 text-center text-slate-600 font-bold">${item.quantity_remaining ?? 0}</td>
                                    <td class="px-4 py-3 text-center">
                                        <input type="number" min="0" max="${item.quantity_remaining ?? 0}" value="0"
                                            data-batch-id="${item.batch_id}"
                                            data-stock-batch-id="${item.non_inventory ? '' : item.batch_id}"
                                            data-receiving-item-id="${item.non_inventory ? item.id : ''}"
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
                    </table></div>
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
                const itemId = inp.getAttribute('data-receiving-item-id'); // K98a: Non-Inventaris tanpa batch
                const reason = inp.closest('tr').querySelector('.retur_reason_input').value || '';
                if (qty > 0 && (batchId || itemId)) {
                    items.push(batchId
                        ? { stock_batch_id: parseInt(batchId), quantity: qty, reason: reason }
                        : { receiving_item_id: parseInt(itemId), quantity: qty, reason: reason });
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

        // K92d: barang bon CBD datang -> stok masuk ke master data
        async function arriveReceiving(receivingId) {
            const r = receivingHistory.find(x => x.id == receivingId);
            const today = new Date(Date.now() + 7*60*60*1000).toISOString().split('T')[0];
            const ok = await Swal.fire({
                title: 'Barang sudah datang?',
                html: `<p class="mb-3 text-sm">Stok bon ${esc(r?.receipt_number ?? '')} akan langsung masuk ke master data.</p>
                    <label class="block text-xs font-bold mb-1" for="swal_tgl_datang">Tanggal Barang Datang</label>
                    <input type="date" id="swal_tgl_datang" class="swal2-input" style="margin:0 auto" value="${today}">`,
                preConfirm: () => { const v = document.getElementById('swal_tgl_datang').value; if (!v) { Swal.showValidationMessage('Isi Tanggal Barang Datang'); return false; } return v; },
                icon: 'question',
                showCancelButton: true,
                confirmButtonColor: '#10b981',
                cancelButtonColor: '#6b7280',
                confirmButtonText: 'Ya, sudah datang',
                cancelButtonText: 'Batal'
            });
            if (!ok.isConfirmed) return;
            try {
                const res = await fetch(`/api/warehouse/receiving/${receivingId}/arrive`, {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || ''
                    },
                    body: JSON.stringify({ arrival_date: ok.value })
                });
                const data = await res.json();
                if (res.ok && data.success) {
                    await Swal.fire({ icon: 'success', title: 'Berhasil', text: data.message });
                } else {
                    await Swal.fire({ icon: 'error', title: 'Gagal', text: data.message || 'Gagal memproses barang datang.' });
                }
            } catch (e) {
                console.error('arriveReceiving:', e);
                await Swal.fire({ icon: 'error', title: 'Kesalahan', text: e.message });
            }
            await loadReceivingHistory();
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
                await loadPayerEntities();
                document.getElementById('pay_outstanding_display').textContent = formatRupiah(outstanding);

                document.getElementById('payment_modal').classList.remove('hidden');
            } catch (e) {
                console.error('openPayModal:', e);
                Swal.fire({ icon: 'error', title: 'Gagal', text: 'Gagal membuka modal pembayaran.' });
            }
        }

        async function loadPayerEntities() {
            const sel = document.getElementById('pay_payer_entity');
            if (sel.options.length) return;
            try {
                const list = await (await fetch('/api/entities/bookable?payer=1', { headers: { 'Accept': 'application/json' } })).json();
                list.forEach(e => sel.add(new Option(e.label + ' (kas Rp ' + Math.round(e.cash).toLocaleString('id-ID') + ')', e.id)));
                const abc = list.find(e => e.code === 'ABC');
                if (abc) sel.value = abc.id;
            } catch (e) {
                console.error('loadPayerEntities:', e);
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
            const payerEntityId = document.getElementById('pay_payer_entity').value || null;

            if (amount <= 0) {
                Swal.fire({ icon: 'error', title: 'Kesalahan', text: 'Jumlah pembayaran harus lebih dari 0.' });
                return;
            }

            const row = document.querySelector(`[data-receiving-id="${selectedPaymentReceiving.id}"]`);
            const currentOs = row?.dataset?.outstanding;

            // K144: sisa bisa berpecahan rupiah; layar membulatkan, jadi terima sampai < 1 rupiah di atas sisa (server mencatat sisa persis).
            if (amount - parseFloat(currentOs || 0) >= 1 - 1e-6) {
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
                        payer_entity_id: payerEntityId,
                        notes: notes,
                    })
                });

                const data = await res.json();
                if (data.success) {
                    await Swal.fire({ icon: data.warning ? 'warning' : 'success', title: data.warning ? 'Perhatian' : 'Berhasil', text: (data.message || 'Pembayaran berhasil disimpan.') + (data.warning ? ' ' + data.warning : '') });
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
        document.addEventListener('DOMContentLoaded', async function() {
            setDefaultPeriod();
            document.getElementById('hf_q').addEventListener('keydown', e => { if (e.key === 'Enter') loadReceivingHistory(); });
            const thead = document.querySelector('#history_tbody thead');
            if (thead) {
                thead.addEventListener('click', e => {
                    const th = e.target.closest('th[data-sort]');
                    if (th) sortByColumn(th.dataset.sort);
                });
                thead.addEventListener('keydown', e => {
                    if (e.key !== 'Enter' && e.key !== ' ') return;
                    const th = e.target.closest('th[data-sort]');
                    if (!th) return;
                    e.preventDefault();
                    sortByColumn(th.dataset.sort);
                });
            }
            document.addEventListener('keydown', e => {
                if (e.key === 'Escape') {
                    if (!document.getElementById('photo_lightbox').classList.contains('hidden')) { closePhoto(); return; }
                    closeDetailModal();
                    if (!document.getElementById('return_modal').classList.contains('hidden')) closeReturnModal();
                    if (!document.getElementById('payment_modal').classList.contains('hidden')) closePayModal();
                }
                if (e.key === 'F9') { e.preventDefault(); window.location.href = document.getElementById('btn_tambah_bon').href; }
            });
            await loadFilterData();
            setHistoryTab('arrived'); // K92d: memuat riwayat tab COD
            // K92c: tautan dalam /warehouse/receiving?detail={id}
            const detailId = new URLSearchParams(location.search).get('detail');
            if (detailId && /^\d+$/.test(detailId)) openDetailModal(parseInt(detailId, 10));
        });
    </script>
    @include('partials.footer-scripts')
</body>
</html>
