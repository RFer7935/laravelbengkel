@include('partials.head', ['title' => 'Catat Pengeluaran - Bengkel Pro'])
<body class="h-full bg-slate-50 flex overflow-hidden">

    <!-- LEFT SIDEBAR -->
    @include('partials.sidebar-universal', ['active' => 'pengeluaran'])

    <!-- MAIN CONTENT AREA -->
    <main class="flex-1 flex flex-col min-w-0 overflow-y-auto">
        <!-- Top Bar Header -->
        @include('partials.header-cashier')

        <!-- Content Body -->
        <div class="p-8 space-y-8">
            <!-- Toast message -->
            <div id="toast" class="hidden fixed bottom-5 right-5 z-50 flex items-center gap-3 bg-slate-900 text-white px-5 py-3.5 rounded-2xl shadow-xl transition-all duration-300">
                <span class="w-2.5 h-2.5 rounded-full bg-emerald-400"></span>
                <span id="toast-message" class="text-sm font-semibold">Pengeluaran berhasil disimpan!</span>
            </div>

            <!-- Page Title -->
            <div class="flex justify-between items-center">
                <div>
                    <h2 class="text-2xl font-extrabold text-slate-800 tracking-tight">Catat Pengeluaran Operasional</h2>
                    <p class="text-slate-500 text-sm mt-1">Catat biaya operasional harian (utilitas, konsumsi, kebersihan, dll).</p>
                </div>
                <div class="bg-white border border-slate-100 rounded-2xl px-5 py-3 text-center shadow-sm">
                    <span class="text-[10px] text-slate-400 font-bold block uppercase tracking-wider">Pengeluaran Hari Ini</span>
                    <span id="total-expense" class="text-lg font-extrabold text-rose-600 mt-0.5 block">Rp 0</span>
                </div>
            </div>

            <!-- Layout Grid -->
            <div class="grid grid-cols-1 xl:grid-cols-3 gap-8 items-start">
                
                <!-- Left: Form to record expense (Col Span 2) -->
                <div class="xl:col-span-2">
                    <div class="bg-white border border-slate-100 rounded-3xl p-6 shadow-sm">
                        <h3 class="text-lg font-bold text-slate-800 mb-6">Form Pengeluaran Baru</h3>
                        
                        <form id="expense-form" onsubmit="saveExpense(event)" class="space-y-6">
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-6">
                                <!-- Deskripsi -->
                                <div class="sm:col-span-2">
                                    <label for="desc" class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Deskripsi Pengeluaran</label>
                                    <input type="text" id="desc" placeholder="Misal: Tagihan Wifi Mei, Sapu & Alat Pel" required
                                        class="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-slate-800 placeholder-slate-400 text-sm focus:outline-none focus:border-emerald-600 focus:bg-white transition-all">
                                </div>

                                <!-- Kategori -->
                                <div>
                                    <label for="category" class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Kategori</label>
                                    <select id="category" data-searchable required
                                        class="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-slate-700 text-sm focus:outline-none focus:border-emerald-600 focus:bg-white transition-all">
                                        <option value="" disabled selected>Pilih Kategori...</option>
                                        <option value="Utilitas">Utilitas (Listrik/Air/Internet)</option>
                                        <option value="Kebersihan">Alat & Bahan Kebersihan</option>
                                        <option value="Alat Tulis">Alat Tulis Kantor (ATK)</option>
                                        <option value="Konsumsi">Konsumsi Staf & Pegawai</option>
                                        <option value="Suku Cadang Urgent">Suku Cadang Urgent (Beli Eceran)</option>
                                        <option value="Lainnya">Lain-lain</option>
                                    </select>
                                </div>

                                <!-- Jumlah Rp -->
                                <div>
                                    <label for="amount" class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Jumlah Nominal (Rp)</label>
                                    <div class="relative flex items-center">
                                        <span class="absolute left-4 text-slate-400 text-sm font-bold">Rp</span>
                                        <input type="number" data-rupiah id="amount" placeholder="Contoh: 150.000" min="1000" required
                                            class="w-full pl-11 pr-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-slate-800 placeholder-slate-400 text-sm focus:outline-none focus:border-emerald-600 focus:bg-white transition-all">
                                    </div>
                                </div>

                                <!-- Alokasi Beban Entitas -->
                                <div>
                                    <label for="allocation" class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Alokasi Beban Pembayar</label>
                                    <div class="flex gap-4 mb-2 text-sm text-slate-700">
                                        <label class="flex items-center gap-2 cursor-pointer"><input type="radio" name="alloc-mode" value="single" checked onchange="setAllocMode('single')"> 1 Entitas (100%)</label>
                                        <label class="flex items-center gap-2 cursor-pointer"><input type="radio" name="alloc-mode" value="percent" onchange="setAllocMode('percent')"> Bagi Persen</label>
                                    </div>
                                    <select id="allocation" data-searchable
                                        class="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-slate-700 text-sm focus:outline-none focus:border-emerald-600 focus:bg-white transition-all">
                                        <option value="" disabled selected>Memuat entitas...</option>
                                    </select>
                                    <div id="alloc-percent-box" class="hidden space-y-2">
                                        <div id="alloc-percent-rows" class="space-y-2"></div>
                                        <div class="flex items-center justify-between text-xs">
                                            <button type="button" onclick="addAllocRow()" class="text-emerald-700 font-bold hover:underline cursor-pointer">+ Tambah entitas</button>
                                            <span id="alloc-percent-total" class="font-bold text-slate-500">Total: 0%</span>
                                        </div>
                                    </div>
                                </div>

                                <!-- K95h: Dibayar dari -->
                                <div>
                                    <label for="payer-entity" class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Dibayar dari</label>
                                    <select id="payer-entity" data-searchable
                                        class="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-slate-700 text-sm focus:outline-none focus:border-emerald-600 focus:bg-white transition-all"></select>
                                    <p id="payer-warn" class="text-[11px] text-slate-400 mt-1">Bila beda dengan entitas yang menanggung biaya, otomatis jadi tagihan antar entitas.</p>
                                </div>

                                <!-- Unggah Struk Belanja -->
                                <div>
                                    <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Unggah Struk / Bukti Kwitansi</label>
                                    <div class="relative flex items-center">
                                        <input type="file" id="receipt-file" accept="image/*" onchange="previewReceipt(event)" class="hidden">
                                        <label for="receipt-file" class="w-full px-4 py-2.5 bg-slate-50 border border-dashed border-slate-300 rounded-xl text-slate-500 text-sm flex items-center justify-center gap-2 cursor-pointer hover:border-emerald-500 hover:text-emerald-700 hover:bg-emerald-50/20 transition-all">
                                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-5 h-5 text-slate-400 group-hover:text-emerald-600">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M6.827 6.175A2.31 2.31 0 0 1 5.186 7.23c-.38.054-.757.112-1.134.175C2.999 7.58 2.25 8.507 2.25 9.574V18a2.25 2.25 0 0 0 2.25 2.25h15A2.25 2.25 0 0 0 21.75 18V9.574c0-1.067-.75-1.994-1.802-2.169a47.865 47.865 0 0 0-1.134-.175 2.31 2.31 0 0 1-1.64-1.055l-.822-1.316a2.192 2.192 0 0 0-1.736-1.039 48.774 48.774 0 0 0-5.232 0 2.192 2.192 0 0 0-1.736 1.039l-.821 1.316Z" />
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M16.5 12.75a4.5 4.5 0 1 1-9 0 4.5 4.5 0 0 1 9 0ZM18.75 10.5h.008v.008h-.008V10.5Z" />
                                            </svg>
                                            <span id="upload-label" class="font-medium">Pilih Foto Struk...</span>
                                        </label>
                                    </div>
                                </div>
                            </div>

                            <!-- Form Actions -->
                            <div class="pt-6 border-t border-slate-100 flex justify-end gap-3">
                                <button type="reset" onclick="resetForm()" class="px-5 py-2.5 border border-slate-200 hover:border-slate-300 text-slate-600 rounded-xl text-sm font-semibold transition-all cursor-pointer">
                                    Reset Form
                                </button>
                                <button type="submit" class="bg-[#006341] hover:bg-[#005034] text-white font-bold py-2.5 px-6 rounded-xl flex items-center gap-2 shadow-md hover:shadow-lg transition-all cursor-pointer text-sm">
                                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" class="w-4 h-4">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5" />
                                    </svg>
                                    <span>Simpan Pengeluaran</span>
                                </button>
                            </div>
                        </form>
                    </div>
                </div>

                <!-- Right: Receipt Image Preview Card -->
                <div class="space-y-6">
                    <div class="bg-white border border-slate-100 rounded-3xl p-6 shadow-sm flex flex-col items-center text-center">
                        <h3 class="text-sm font-bold text-slate-800 self-start mb-4">Preview Stuk Terunggah</h3>
                        
                        <!-- Box Preview container -->
                        <div id="receipt-preview-container" class="w-full aspect-[3/4] bg-slate-50 border border-slate-200 rounded-2xl flex flex-col items-center justify-center p-4 text-slate-400 overflow-hidden relative">
                            <!-- Empty State -->
                            <div id="preview-empty" class="space-y-2">
                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-12 h-12 mx-auto text-slate-300">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 0 0-3.375-3.375h-1.5A1.125 1.125 0 0 1 13.5 7.125v-1.5A3.375 3.375 0 0 0 10.125 2.25H8.25m0 12.75h7.5m-7.5 3H12M10.5 2.25H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 0 0-9-9Z" />
                                </svg>
                                <span class="text-xs font-semibold block text-slate-400">Struk belum terpilih</span>
                                <span class="text-[10px] text-slate-400">Pilih file untuk melihat struk digital di sini.</span>
                            </div>

                            <!-- Real selected image preview -->
                            <img id="preview-image" src="" alt="Preview struk" class="hidden w-full h-full object-contain rounded-xl">

                            <!-- Non-image file preview (PDF, etc.) -->
                            <div id="preview-file-info" class="hidden w-full h-full bg-slate-50 border border-slate-200 rounded-2xl flex flex-col items-center justify-center p-4 text-slate-500">
                                <div id="preview-file-icon" class="w-12 h-12 mb-2 text-slate-400">
                                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-12 h-12">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                                    </svg>
                                </div>
                                <div id="preview-file-name" class="text-sm font-medium text-slate-600"></div>
                                <div id="preview-file-size" class="text-xs text-slate-400 mt-1"></div>
                            </div>

                        </div>
                    </div>
                </div>

            </div>

            <!-- Ledger Table Section -->
            <section class="bg-white border border-slate-100 rounded-3xl p-6 shadow-sm">
                <div class="flex justify-between items-center mb-6">
                    <div>
                        <h3 class="text-lg font-bold text-slate-800">Riwayat Pengeluaran Hari Ini</h3>
                        <p class="text-slate-400 text-xs mt-0.5">Daftar pencatatan pengeluaran harian dan status persetujuan.</p>
                    </div>
                    <button type="button" id="btn-copy-selected-expenses" onclick="copySelectedExpenseRows()" disabled
                        class="px-3.5 py-2 rounded-xl text-xs font-bold border border-slate-200 text-slate-400 cursor-not-allowed transition-all">
                        Salin Baris Terpilih
                    </button>
                </div>

                <div class="overflow-x-auto">
                    <table data-paginate class="w-full border-collapse text-left text-sm text-slate-600" data-editable data-resource="/api/expenses">
                        <thead>
                            <tr class="bg-slate-50/50 border-b border-slate-100 text-[10px] font-bold text-slate-400 tracking-wider uppercase select-none">
                                <th class="px-3 py-3 w-8" data-readonly><input type="checkbox" id="expense-select-all" onchange="toggleSelectAllExpenseRows(this)"></th>
                                <th class="px-6 py-3" data-field="description" data-type="text">Nama Pengeluaran</th>
                                <th class="px-6 py-3" data-field="category" data-type="select" data-options="expenseCategoryOptions">Kategori</th>
                                <th class="px-6 py-3" data-readonly title="Alokasi diedit lewat handler khusus (kirim entity_id)">Pembayar / Alokasi</th>
                                <th class="px-6 py-3 text-right" data-field="amount" data-type="number" data-money>Nominal</th>
                                <th class="px-6 py-3 text-center" data-readonly>Struk</th>
                                <th class="px-6 py-3 text-center" data-readonly>Status</th>
                                <th class="px-6 py-3 text-center" data-readonly>Aksi</th>
                            </tr>
                        </thead>
                        <tbody id="expense-table-body" class="divide-y divide-slate-50 font-medium">
                            <!-- Dynamic rows rendered by JS -->
                        </tbody>
                    </table>
                </div>
            </section>

        </div>
    </main>

    <!-- JS Form Logic -->
    <script src="{{ asset('js/inline-table-tools.js') }}?v={{ filemtime(public_path('js/inline-table-tools.js')) }}"></script>
    <script>
        let expenses = [];

        document.addEventListener("DOMContentLoaded", () => {
            loadExpenses();
            loadAllocationOptions();
        });

        function csrfHeaders() {
            return {
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
                'Accept': 'application/json',
                'Content-Type': 'application/json',
            };
        }

        function formatRp(val) {
            return new Intl.NumberFormat('id-ID', {
                style: 'currency', currency: 'IDR', minimumFractionDigits: 0
            }).format(val).replace(/,00$/, '').replace('IDR', 'Rp');
        }

        async function loadExpenses() {
            try {
                const today = new Date(Date.now() + 7*60*60*1000).toISOString().split('T')[0];
                const res = await fetch(`/api/expenses?date=${today}`, { headers: csrfHeaders() });
                expenses = await res.json();
                renderExpenseTable();
            } catch (e) {
                console.error('loadExpenses error:', e);
                document.getElementById('expense-table-body').innerHTML = '<tr><td colspan="8" class="px-6 py-8 text-center text-slate-400 text-sm">Gagal memuat data pengeluaran.</td></tr>';
            }
        }

        async function loadAllocationOptions() {
            const select = document.getElementById('allocation');
            select.innerHTML = '<option value="" disabled selected>Pilih Alokasi...</option>';
            try {
                const res = await fetch('/api/expenses/entities', { headers: csrfHeaders() });
                const entities = await res.json();
                allocEntities = entities;
                entities.forEach(e => {
                    const opt = document.createElement('option');
                    opt.value = e.id;
                    opt.textContent = e.name;
                    select.appendChild(opt);
                });
                // Also update the table inline-edit options dynamically (not hardcoded)
                expenseAllocationOptions = entities.map(e => ({ value: String(e.id), label: e.name }));
                TableRowTools.setOptions('expenseAllocationOptions', expenseAllocationOptions);
            } catch (e) {
                console.error('loadAllocationOptions error:', e);
            }
        }

        // K95h: pilihan "Dibayar dari" (default ABC), peringatan bila kas pembayar kurang dari nominal
        let payerOptions = [];
        async function loadPayerOptions() {
            const sel = document.getElementById('payer-entity');
            try {
                payerOptions = await (await fetch('/api/expenses/entities?payer=1', { headers: csrfHeaders() })).json();
                sel.innerHTML = payerOptions.map(e => `<option value="${e.id}">${e.label}</option>`).join('');
                const abc = payerOptions.find(e => e.code === 'ABC');
                if (abc) sel.value = abc.id;
                checkPayerCash();
            } catch (e) { console.error('loadPayerOptions error:', e); }
        }
        function checkPayerCash() {
            const p = payerOptions.find(e => String(e.id) === document.getElementById('payer-entity').value);
            const amt = parseFloat(document.getElementById('amount').value) || 0;
            const warn = document.getElementById('payer-warn');
            if (!p) return;
            const low = amt > p.cash;
            warn.textContent = 'Kas ' + p.label + ': Rp ' + Math.round(p.cash).toLocaleString('id-ID') + (low ? ' (kurang dari nominal ini)' : '');
            warn.className = 'text-[11px] mt-1 ' + (low ? 'text-rose-600 font-semibold' : 'text-slate-400');
        }
        document.addEventListener('DOMContentLoaded', () => {
            loadPayerOptions();
            document.getElementById('payer-entity').addEventListener('change', checkPayerCash);
            document.getElementById('amount').addEventListener('input', checkPayerCash);
        });

        // ========== K95c: mode alokasi (1 entitas 100% / bagi persen) ==========
        let allocEntities = [];
        let allocMode = 'single';
        function setAllocMode(mode) {
            allocMode = mode;
            document.getElementById('allocation').classList.toggle('hidden', mode === 'percent');
            document.getElementById('alloc-percent-box').classList.toggle('hidden', mode !== 'percent');
            if (mode === 'percent' && document.querySelectorAll('#alloc-percent-rows [data-alloc-row]').length === 0) {
                addAllocRow(); addAllocRow();
            }
            updateAllocTotal();
        }
        function addAllocRow() {
            const row = document.createElement('div');
            row.dataset.allocRow = '1';
            row.className = 'flex items-center gap-2';
            const sel = document.createElement('select');
            sel.setAttribute('data-searchable', '');
            sel.className = 'flex-1 px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-sm';
            allocEntities.forEach(e => {
                const o = document.createElement('option');
                o.value = e.id; o.textContent = e.name;
                sel.appendChild(o);
            });
            const pct = document.createElement('input');
            pct.type = 'number'; pct.min = '0'; pct.max = '100'; pct.step = '0.01'; pct.placeholder = '%';
            pct.className = 'w-24 px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-sm text-right';
            pct.addEventListener('input', updateAllocTotal);
            const del = document.createElement('button');
            del.type = 'button'; del.textContent = '×';
            del.className = 'text-rose-500 font-bold px-2 cursor-pointer';
            del.addEventListener('click', () => { row.remove(); updateAllocTotal(); });
            row.append(sel, pct, del);
            document.getElementById('alloc-percent-rows').appendChild(row);
        }
        function allocPercentRows() {
            return Array.from(document.querySelectorAll('#alloc-percent-rows [data-alloc-row]')).map(r => ({
                entity_id: r.querySelector('select').value,
                percent: parseFloat(r.querySelector('input').value) || 0,
            }));
        }
        function allocPercentValid() {
            const rows = allocPercentRows();
            const total = rows.reduce((t, r) => t + r.percent, 0);
            const distinct = new Set(rows.map(r => r.entity_id)).size === rows.length;
            return rows.length >= 2 && distinct && rows.every(r => r.percent > 0) && Math.abs(total - 100) < 0.0001;
        }
        function updateAllocTotal() {
            const total = allocPercentRows().reduce((t, r) => t + r.percent, 0);
            const el = document.getElementById('alloc-percent-total');
            el.textContent = `Total: ${Math.round(total * 10000) / 10000}%`;
            el.className = 'font-bold ' + (Math.abs(total - 100) < 0.0001 ? 'text-emerald-700' : 'text-rose-600');
        }

        async function renderExpenseTable() {
            const tbody = document.getElementById("expense-table-body");
            tbody.innerHTML = "";

            let totalApproved = 0;
            expenses.forEach(exp => {
                const tr = document.createElement("tr");
                tr.className = "hover:bg-slate-50/30 transition-colors";
                tr.dataset.expenseId = exp.id;
                tr.dataset.id = exp.id;

                let badgeClass = "bg-amber-50 text-amber-700 border-amber-100/50";
                let badgeText = "Pending";
                const isPending = exp.status === "pending";
                if (exp.status === "approved") {
                    badgeClass = "bg-emerald-50 text-emerald-700 border-emerald-100/50";
                    badgeText = "Disetujui";
                    totalApproved += parseFloat(exp.amount || 0);
                } else if (exp.status === "rejected") {
                    badgeClass = "bg-rose-50 text-rose-700 border-rose-100/50";
                    badgeText = "Ditolak";
                }

                const allocLabel = allocationLabel(exp);
                // Only pending rows carry data-field -- approved/rejected expenses are
                // locked server-side (see ExpenseController::update), so leaving
                // data-field off those <td>s here keeps the cell non-clickable instead
                // of offering an edit that will always 422.
                const f = isPending ? 'data-field' : 'data-locked-field';

                tr.innerHTML = `
                    <td class="px-3 py-4" onclick="event.stopPropagation()">
                        <input type="checkbox" class="expense-row-check" onchange="updateCopySelectedExpenseState()">
                    </td>
                    <td class="px-6 py-4 text-slate-800 font-semibold" ${f}="description">${escHtml(exp.description)}</td>
                    <td class="px-6 py-4 text-slate-500 font-normal" ${f}="category">${escHtml(exp.category)}</td>
                    <td class="px-6 py-4 text-slate-600 font-medium" ${isPending ? 'data-alloc-cell' : ''} data-value="${allocationCellValue(exp)}">${escHtml(allocLabel)}</td>
                    <td class="px-6 py-4 text-right text-slate-850 font-bold" ${f}="amount" data-value="${exp.amount}">${formatRp(exp.amount)}</td>
                    <td class="px-6 py-4 text-center">
                        <span class="inline-flex items-center gap-1 text-[10px] text-emerald-600 font-bold bg-emerald-50 px-2 py-0.5 rounded border border-emerald-100 select-none">
                            ${exp.receipt_image ? `<a href="/media/${escHtml(exp.receipt_image.replace(/^\/?storage\//, ''))}" target="_blank" class="text-[10px] text-emerald-600 font-bold underline">Lihat struk</a>` : 'Tanpa Struk'}
                        </span>
                    </td>
                    <td class="px-6 py-4 text-center">
                        <span class="inline-flex items-center px-3 py-1 rounded-full ${badgeClass} text-[10px] font-extrabold uppercase tracking-wide">
                            ${badgeText}
                        </span>
                    </td>
                    <td class="px-6 py-4 text-center text-xs whitespace-nowrap expense-row-actions">
                        ${isPending ? '' : '<span class="text-slate-400">Terkunci</span>'}
                    </td>
                `;
                if (isPending) wireAllocationCell(tr.querySelector('[data-alloc-cell]'), exp, renderExpenseTable);
                tbody.appendChild(tr);
            });

            document.getElementById('total-expense').innerText = formatRp(totalApproved);

            if (expenses.length === 0) {
                tbody.innerHTML = '<tr><td colspan="8" class="px-6 py-8 text-center text-slate-400 text-sm">Belum ada pengeluaran hari ini.</td></tr>';
            }
        }

        // ========== A2: edit alokasi inline ==========
        // Jurnal membaca expense_allocations. Kolom alokasi sengaja TIDAK memakai data-field
        // generik (yang hanya mengirim satu field, dan fill-down/tempel bisa menulis nama
        // entitas ke allocation_type). Handler ini mengirim allocation_mode + entity_id.
        // K95c: label alokasi: "A 50% · B 30%" bila dibagi persen, nama entitas bila 100%.
        function allocationLabel(exp) {
            const al = exp.allocations || [];
            if (al.length > 1) return al.map(a => `${(a.entity && a.entity.name) || 'Entitas'} ${parseFloat(a.percent)}%`).join(' · ');
            if (al.length === 1 && al[0].entity) return al[0].entity.name;
            return exp.allocation_type === 'Dibagi Rata' ? 'Dibagi Rata' : (exp.entity ? exp.entity.name : 'Entitas');
        }
        function allocationCellValue(exp) {
            if ((exp.allocations || []).length > 1 || exp.allocation_type === 'Dibagi Rata') return 'percent';
            return exp.entity_id ? String(exp.entity_id) : '';
        }
        function firstApiError(data, fallback) {
            if (data && data.errors) {
                const first = Object.values(data.errors)[0];
                if (Array.isArray(first) && first[0]) return first[0];
            }
            return (data && data.message) || fallback;
        }
        function wireAllocationCell(td, exp, rerender) {
            if (!td) return;
            TableRowTools.makeCellEditable(td, {
                type: 'select',
                get options() {
                    const opts = expenseAllocationOptions.slice();
                    if (!td.dataset.value) opts.unshift({ value: '', label: '— Pilih alokasi —' });
                    return opts;
                },
                getValue: () => td.dataset.value || '',
                onSave: async (val) => {
                    if (!val) throw { message: 'Pilih alokasi.' };
                    // K95c: edit inline = satu entitas 100%; bagi persen hanya lewat form pengajuan.
                    const body = { allocation_mode: 'single', entity_id: parseInt(val, 10) };
                    const res = await fetch(`/api/expenses/${exp.id}`, {
                        method: 'PUT',
                        headers: csrfHeaders(),
                        body: JSON.stringify(body),
                    });
                    const data = await res.json().catch(() => ({}));
                    if (!res.ok) throw { message: firstApiError(data, 'Gagal menyimpan alokasi.') };
                    return data;
                },
                formatDisplay: (val) => {
                    const o = expenseAllocationOptions.find(x => String(x.value) === String(val));
                    return escHtml(o ? o.label : val);
                },
                onSaved: (val, record) => {
                    const idx = expenses.findIndex(x => x.id == exp.id);
                    if (idx !== -1 && record && record.id) expenses[idx] = record;
                    rerender();
                },
            });
        }

        function escHtml(str) {
            if (!str) return '';
            const div = document.createElement('div');
            div.textContent = str;
            return div.innerHTML;
        }

        window.previewReceipt = function(e) {
            const file = e.target.files[0];
            if (!file) return;
            // Server hanya menerima gambar (maks 5 MB) — tolak lebih awal agar tidak berakhir 422
            if (!file.type.startsWith('image/')) {
                showToast('Struk harus berupa foto/gambar (JPG/PNG). PDF tidak didukung.');
                e.target.value = '';
                window.resetForm();
                return;
            }
            if (file.size > 5 * 1024 * 1024) {
                showToast('Ukuran foto struk maksimal 5 MB.');
                e.target.value = '';
                window.resetForm();
                return;
            }
            document.getElementById('upload-label').innerText = file.name;
            document.getElementById('preview-empty').classList.add('hidden');
            document.getElementById('preview-image').classList.add('hidden');
            document.getElementById('preview-file-info').classList.add('hidden');
            if (file.type.startsWith('image/')) {
                const img = document.getElementById('preview-image');
                img.src = URL.createObjectURL(file);
                img.classList.remove('hidden');
            } else {
                document.getElementById('preview-file-name').textContent = file.name;
                document.getElementById('preview-file-size').textContent = formatFileSize(file.size);
                document.getElementById('preview-file-info').classList.remove('hidden');
            }
        };

        function formatFileSize(bytes) {
            if (bytes < 1024) return bytes + ' B';
            if (bytes < 1024 * 1024) return (bytes / 1024).toFixed(1) + ' KB';
            return (bytes / (1024 * 1024)).toFixed(1) + ' MB';
        }

        window.resetForm = function() {
            document.getElementById('upload-label').innerText = "Pilih Foto Struk...";
            document.getElementById('preview-empty').classList.remove('hidden');
            document.getElementById('preview-image').classList.add('hidden');
            document.getElementById('preview-file-info').classList.add('hidden');
            const img = document.getElementById('preview-image');
            img.src = '';
        };

        window.saveExpense = async function(e) {
            e.preventDefault();
            const desc = document.getElementById('desc').value.trim();
            const category = document.getElementById('category').value;
            const amount = parseInt(document.getElementById('amount').value);
            const allocVal = document.getElementById('allocation').value;
            const fileInput = document.getElementById('receipt-file');
            const percentMode = allocMode === 'percent';

            if (!desc || !category || isNaN(amount) || (!percentMode && !allocVal)) {
                showToast('Harap isi semua field!');
                return;
            }
            if (amount < 1000) { // min=1000 di input tidak berlaku lagi sejak input memakai titik ribuan (data-rupiah)
                showToast('Nominal minimal Rp 1.000.');
                return;
            }
            if (percentMode && !allocPercentValid()) {
                showToast('Total persentase harus 100% dengan minimal 2 entitas berbeda.');
                return;
            }

            try {
                const form = new FormData();
                form.append('description', desc);
                form.append('category', category);
                form.append('amount', amount);
                form.append('allocation_mode', percentMode ? 'percent' : 'single');
                form.append('payer_entity_id', document.getElementById('payer-entity').value);
                if (percentMode) {
                    allocPercentRows().forEach((r, i) => {
                        form.append(`allocations[${i}][entity_id]`, r.entity_id);
                        form.append(`allocations[${i}][percent]`, r.percent);
                    });
                } else {
                    form.append('entity_id', allocVal);
                }
                form.append('expense_date', new Date(Date.now() + 7*60*60*1000).toISOString().split('T')[0]);
                if (fileInput.files && fileInput.files[0]) {
                    form.append('receipt', window.FormUX ? await FormUX.shrinkImage(fileInput.files[0]) : fileInput.files[0]);
                }

                const res = await fetch('/api/expenses', {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
                        'Accept': 'application/json',
                    },
                    body: form,
                });

                if (!res.ok) {
                    const err = await res.json().catch(() => ({}));
                    throw new Error(firstApiError(err, 'Gagal menyimpan'));
                }

                await loadExpenses();
                document.getElementById('expense-form').reset();
                document.getElementById('alloc-percent-rows').innerHTML = '';
                setAllocMode('single');
                window.resetForm();
                showToast(`Pengeluaran sebesar ${formatRp(amount)} berhasil diajukan & berstatus MENUNGGU!`);
            } catch (e) {
                console.error('saveExpense error:', e);
                showToast('Gagal menyimpan pengeluaran: ' + e.message);
            }
        };

        // ========== Copy selected rows (TSV) ==========

        function toggleSelectAllExpenseRows(checkbox) {
            document.querySelectorAll('#expense-table-body .expense-row-check').forEach(cb => { cb.checked = checkbox.checked; });
            updateCopySelectedExpenseState();
        }

        function updateCopySelectedExpenseState() {
            const checked = document.querySelectorAll('#expense-table-body .expense-row-check:checked');
            const btn = document.getElementById('btn-copy-selected-expenses');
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

        function copySelectedExpenseRows() {
            const checked = document.querySelectorAll('#expense-table-body .expense-row-check:checked');
            const ids = Array.from(checked).map(cb => cb.closest('tr').dataset.expenseId);
            const rows = expenses.filter(exp => ids.includes(String(exp.id))).map(exp => [
                exp.description, exp.category, allocationLabel(exp), exp.amount, exp.status,
            ]);
            TableRowTools.copyRowsTSV(
                ['Nama Pengeluaran', 'Kategori', 'Alokasi', 'Nominal', 'Status'],
                rows
            ).then(() => showToast(`${rows.length} baris disalin (format TSV).`));
        }

        // ========== Click-to-edit (spreadsheet-style, hanya status pending), wired via
        // the global data-editable mechanism. Server still re-checks status===pending
        // on every save (see ExpenseController::update) -- the data-field/data-locked-
        // field swap above is a UX nicety, not the actual guard. ==========

        const expenseCategoryOptions = [
            { value: 'Utilitas', label: 'Utilitas (Listrik/Air/Internet)' },
            { value: 'Kebersihan', label: 'Alat & Bahan Kebersihan' },
            { value: 'Alat Tulis', label: 'Alat Tulis Kantor (ATK)' },
            { value: 'Konsumsi', label: 'Konsumsi Staf & Pegawai' },
            { value: 'Suku Cadang Urgent', label: 'Suku Cadang Urgent (Beli Eceran)' },
            { value: 'Lainnya', label: 'Lain-lain' },
        ];

        let expenseAllocationOptions = [];
        TableRowTools.setOptions('expenseCategoryOptions', expenseCategoryOptions);
        TableRowTools.setOptions('expenseAllocationOptions', expenseAllocationOptions);

        document.getElementById('expense-table-body').closest('table').addEventListener('trt:saved', (e) => {
            const { recordId, record } = e.detail;
            const idx = expenses.findIndex(x => x.id == recordId);
            if (idx !== -1 && record) expenses[idx] = record;
            renderExpenseTable();
        });
    </script>
    @include('partials.footer-scripts')
</body>
</html>
