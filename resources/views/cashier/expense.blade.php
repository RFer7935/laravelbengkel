@include('partials.head', ['title' => 'Catat Pengeluaran - Bengkel Pro', 'allowedRoles' => ['admin', 'kasir']])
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
                    <span id="total-expense" class="text-lg font-extrabold text-rose-600 mt-0.5 block">Rp 375.000</span>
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
                                    <select id="category" required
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
                                        <input type="number" id="amount" placeholder="Contoh: 150000" min="1000" required
                                            class="w-full pl-11 pr-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-slate-800 placeholder-slate-400 text-sm focus:outline-none focus:border-emerald-600 focus:bg-white transition-all">
                                    </div>
                                </div>

                                <!-- Alokasi Beban Entitas -->
                                <div>
                                    <label for="allocation" class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Alokasi Beban Pembayar</label>
                                    <select id="allocation" required
                                        class="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-slate-700 text-sm focus:outline-none focus:border-emerald-600 focus:bg-white transition-all">
                                        <option value="" disabled selected>Pilih Alokasi...</option>
                                        <option value="Gudang A">Gudang A</option>
                                        <option value="Gudang B">Gudang B</option>
                                        <option value="Gudang C">Gudang C</option>
                                        <option value="Dibagi Rata">Dibagi Rata (3 Gudang)</option>
                                    </select>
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
                                <span class="text-[10px] text-slate-400">Pilih file untuk melihat struk mockup digital di sini.</span>
                            </div>

                            <!-- Styled Simulated Mockup Receipt (Hidden by default, shown after file selected) -->
                            <div id="preview-mockup" class="hidden w-full h-full bg-white text-left p-6 font-mono text-xs text-slate-700 flex flex-col justify-between shadow-inner rounded-xl border border-slate-200/50">
                                <div>
                                    <div class="text-center font-bold text-sm tracking-tight text-slate-800">SPBU COCO 31.1234</div>
                                    <div class="text-center text-[10px] text-slate-400 mt-0.5">JL. RAYA SERPONG KM 8, TANGERANG</div>
                                    <div class="border-b border-dashed border-slate-300 my-3"></div>
                                    
                                    <div class="flex justify-between text-[10px] text-slate-500">
                                        <span>TANGGAL: 25/05/2026</span>
                                        <span>WAKTU: 14:10</span>
                                    </div>
                                    <div class="flex justify-between text-[10px] text-slate-500 mt-0.5">
                                        <span>NO. TRANSAKSI: TX-88273</span>
                                        <span>PETUGAS: BUDI</span>
                                    </div>
                                    <div class="border-b border-dashed border-slate-300 my-3"></div>

                                    <div class="space-y-1.5">
                                        <div class="flex justify-between font-bold text-slate-800">
                                            <span id="preview-item-name">BENSIN PERTAMAX</span>
                                            <span id="preview-item-price">Rp 150.000</span>
                                        </div>
                                        <div class="text-[10px] text-slate-400">11.62 LTR x Rp 12.900</div>
                                    </div>
                                </div>

                                <div>
                                    <div class="border-b border-dashed border-slate-300 my-3"></div>
                                    <div class="flex justify-between font-extrabold text-sm text-slate-800">
                                        <span>TOTAL</span>
                                        <span id="preview-total-price">Rp 150.000</span>
                                    </div>
                                    <div class="flex justify-between text-[10px] text-slate-400 mt-1">
                                        <span>BAYAR (CASH)</span>
                                        <span id="preview-total-paid">Rp 150.000</span>
                                    </div>
                                    <div class="border-b border-dashed border-slate-300 my-3"></div>
                                    <div class="text-center text-[9px] text-slate-400">TERIMA KASIH ATAS KUNJUNGAN ANDA</div>
                                </div>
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
                    <table class="w-full border-collapse text-left text-sm text-slate-600">
                        <thead>
                            <tr class="bg-slate-50/50 border-b border-slate-100 text-[10px] font-bold text-slate-400 tracking-wider uppercase select-none">
                                <th class="px-3 py-3 w-8"><input type="checkbox" id="expense-select-all" onchange="toggleSelectAllExpenseRows(this)"></th>
                                <th class="px-6 py-3">Nama Pengeluaran</th>
                                <th class="px-6 py-3">Kategori</th>
                                <th class="px-6 py-3">Pembayar / Alokasi</th>
                                <th class="px-6 py-3 text-right">Nominal</th>
                                <th class="px-6 py-3 text-center">Struk</th>
                                <th class="px-6 py-3 text-center">Status</th>
                                <th class="px-6 py-3 text-center">Aksi</th>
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
                const today = new Date().toISOString().split('T')[0];
                const res = await fetch(`/api/expenses?date=${today}`, { headers: csrfHeaders() });
                expenses = await res.json();
                renderExpenseTable();
            } catch (e) {
                console.error('loadExpenses error:', e);
                document.getElementById('expense-table-body').innerHTML = '<tr><td colspan="8" class="px-6 py-8 text-center text-slate-400 text-sm">Gagal memuat data pengeluaran.</td></tr>';
            }
        }

        async function renderExpenseTable() {
            const tbody = document.getElementById("expense-table-body");
            tbody.innerHTML = "";

            let totalApproved = 0;
            expenses.forEach(exp => {
                const tr = document.createElement("tr");
                tr.className = "hover:bg-slate-50/30 transition-colors";
                tr.dataset.expenseId = exp.id;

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

                const allocLabel = exp.allocation_type === 'Dibagi Rata' ? 'Dibagi Rata' : 'Entitas ' + exp.allocation_type;

                tr.innerHTML = `
                    <td class="px-3 py-4" onclick="event.stopPropagation()">
                        <input type="checkbox" class="expense-row-check" onchange="updateCopySelectedExpenseState()">
                    </td>
                    <td class="px-6 py-4 text-slate-800 font-semibold" data-field="description">${escHtml(exp.description)}</td>
                    <td class="px-6 py-4 text-slate-500 font-normal" data-field="category">${escHtml(exp.category)}</td>
                    <td class="px-6 py-4 text-slate-600 font-medium" data-field="allocation_type">${escHtml(allocLabel)}</td>
                    <td class="px-6 py-4 text-right text-slate-850 font-bold" data-field="amount">${formatRp(exp.amount)}</td>
                    <td class="px-6 py-4 text-center">
                        <span class="inline-flex items-center gap-1 text-[10px] text-emerald-600 font-bold bg-emerald-50 px-2 py-0.5 rounded border border-emerald-100 select-none">
                            ${exp.receipt_image ? 'Ada Struk' : 'Tanpa Struk'}
                        </span>
                    </td>
                    <td class="px-6 py-4 text-center">
                        <span class="inline-flex items-center px-3 py-1 rounded-full ${badgeClass} text-[10px] font-extrabold uppercase tracking-wide">
                            ${badgeText}
                        </span>
                    </td>
                    <td class="px-6 py-4 text-center text-xs whitespace-nowrap expense-row-actions">
                        ${isPending ? `<button onclick="quickEditExpenseRow(${exp.id})" class="text-emerald-700 hover:text-emerald-900 hover:underline">Edit Cepat</button>` : `<span class="text-slate-400">Terkunci</span>`}
                    </td>
                `;
                tr.querySelectorAll('[data-field]').forEach(el => {
                    TableRowTools.makeCellCopyable(el, {
                        getValue: () => el.textContent.trim(),
                        onCopied: () => showToast('Disalin ke clipboard.'),
                    });
                });
                tbody.appendChild(tr);
            });

            document.getElementById('total-expense').innerText = formatRp(totalApproved);

            if (expenses.length === 0) {
                tbody.innerHTML = '<tr><td colspan="8" class="px-6 py-8 text-center text-slate-400 text-sm">Belum ada pengeluaran hari ini.</td></tr>';
            }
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
            document.getElementById('upload-label').innerText = file.name;
            const itemName = document.getElementById('desc').value || "PENGELUARAN KHUSUS";
            const itemPrice = parseInt(document.getElementById('amount').value) || 120000;
            const formattedPrice = formatRp(itemPrice);
            document.getElementById('preview-item-name').innerText = itemName.toUpperCase();
            document.getElementById('preview-item-price').innerText = formattedPrice;
            document.getElementById('preview-total-price').innerText = formattedPrice;
            document.getElementById('preview-total-paid').innerText = formattedPrice;
            document.getElementById('preview-empty').classList.add('hidden');
            document.getElementById('preview-mockup').classList.remove('hidden');
        };

        window.resetForm = function() {
            document.getElementById('upload-label').innerText = "Pilih Foto Struk...";
            document.getElementById('preview-empty').classList.remove('hidden');
            document.getElementById('preview-mockup').classList.add('hidden');
        };

        window.saveExpense = async function(e) {
            e.preventDefault();
            const desc = document.getElementById('desc').value.trim();
            const category = document.getElementById('category').value;
            const amount = parseInt(document.getElementById('amount').value);
            const allocation_type = document.getElementById('allocation').value;

            if (!desc || !category || isNaN(amount) || !allocation_type) {
                showToast('Harap isi semua field!');
                return;
            }

            try {
                const res = await fetch('/api/expenses', {
                    method: 'POST',
                    headers: csrfHeaders(),
                    body: JSON.stringify({
                        description: desc,
                        category: category,
                        amount: amount,
                        allocation_type: allocation_type,
                        expense_date: new Date().toISOString().split('T')[0],
                    }),
                });

                if (!res.ok) {
                    const err = await res.json();
                    throw new Error(err.message || 'Gagal menyimpan');
                }

                await loadExpenses();
                document.getElementById('expense-form').reset();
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
                exp.description, exp.category, exp.allocation_type, exp.amount, exp.status,
            ]);
            TableRowTools.copyRowsTSV(
                ['Nama Pengeluaran', 'Kategori', 'Alokasi', 'Nominal', 'Status'],
                rows
            ).then(() => showToast(`${rows.length} baris disalin (format TSV).`));
        }

        // ========== Inline row edit (hanya status pending) ==========

        const expenseRowEditor = TableRowTools.createRowEditor({
            fields: [
                { key: 'description', label: 'Nama Pengeluaran', type: 'text' },
                { key: 'category', label: 'Kategori', type: 'select', options: [
                    { value: 'Utilitas', label: 'Utilitas (Listrik/Air/Internet)' },
                    { value: 'Kebersihan', label: 'Alat & Bahan Kebersihan' },
                    { value: 'Alat Tulis', label: 'Alat Tulis Kantor (ATK)' },
                    { value: 'Konsumsi', label: 'Konsumsi Staf & Pegawai' },
                    { value: 'Suku Cadang Urgent', label: 'Suku Cadang Urgent (Beli Eceran)' },
                    { value: 'Lainnya', label: 'Lain-lain' },
                ] },
                { key: 'allocation_type', label: 'Alokasi', type: 'select', options: [
                    { value: 'Gudang A', label: 'Gudang A' },
                    { value: 'Gudang B', label: 'Gudang B' },
                    { value: 'Gudang C', label: 'Gudang C' },
                    { value: 'Dibagi Rata', label: 'Dibagi Rata (3 Gudang)' },
                ] },
                { key: 'amount', label: 'Nominal', type: 'number' },
            ],
            getCellEl: (tr, key) => tr.querySelector(`[data-field="${key}"]`),
            getValue: (record, key) => record[key],
            getActionsEl: (tr) => tr.querySelector('.expense-row-actions'),
            onSave: async (record, changed) => {
                if (record.status !== 'pending') {
                    throw { message: 'Pengeluaran yang sudah diproses tidak bisa diedit.' };
                }
                const res = await fetch(`/api/expenses/${record.id}`, {
                    method: 'PUT',
                    headers: csrfHeaders(),
                    body: JSON.stringify(changed),
                });
                if (!res.ok) {
                    const err = await res.json();
                    if (res.status === 422 && err.errors) {
                        const fields = {};
                        Object.keys(err.errors).forEach(k => { fields[k] = err.errors[k][0]; });
                        throw { fields, message: err.message };
                    }
                    throw { message: err.message || 'Gagal menyimpan perubahan.' };
                }
                return res.json();
            },
            onSaved: () => {
                loadExpenses();
                showToast('Perubahan tersimpan.');
            },
            onError: (err) => {
                showToast(err.message || 'Gagal menyimpan perubahan.');
            },
        });

        function quickEditExpenseRow(id) {
            const record = expenses.find(e => e.id == id);
            if (!record) return;
            if (record.status !== 'pending') {
                showToast('Pengeluaran yang sudah diproses tidak bisa diedit.');
                return;
            }
            const tr = document.querySelector(`#expense-table-body tr[data-expense-id="${id}"]`);
            if (!tr) return;
            expenseRowEditor.enterEditMode(tr, record);
        }
    </script>
    @include('partials.footer-scripts')
</body>
</html>
