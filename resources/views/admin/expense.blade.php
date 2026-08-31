@include('partials.head', ['title' => 'Manajemen OPEX - Bengkel Pro', 'allowedRoles' => ['admin']])
<body class="h-full bg-slate-50 flex overflow-hidden">

    <!-- LEFT SIDEBAR -->
    @include('partials.sidebar-admin', ['active' => 'pengeluaran'])

    <!-- MAIN CONTENT AREA -->
    <main class="flex-1 flex flex-col min-w-0 overflow-y-auto">
        <!-- Top Bar Header -->
        @include('partials.header-admin')

        <!-- Content Body -->
        <div class="p-8 space-y-8">
            <!-- Toast notification -->
            <div id="toast" class="hidden fixed bottom-5 right-5 z-50 flex items-center gap-3 bg-slate-900 text-white px-5 py-3.5 rounded-2xl shadow-xl transition-all duration-300">
                <span class="w-2.5 h-2.5 rounded-full bg-emerald-400"></span>
                <span id="toast-message" class="text-sm font-semibold">Tindakan disetujui!</span>
            </div>

            <!-- Page Title -->
            <div class="flex justify-between items-center">
                <div>
                    <h2 class="text-2xl font-extrabold text-slate-800 tracking-tight">Manajemen OPEX & Alokasi Entitas</h2>
                    <p class="text-slate-500 text-sm mt-1">Setujui pengeluaran harian kasir dan kelola pembagian beban Andi/Budi/Ceci.</p>
                </div>
            </div>

            <!-- Stat Cards -->
            <section class="grid grid-cols-1 sm:grid-cols-3 gap-6">
                <div class="bg-white border border-slate-100 rounded-3xl p-6 shadow-sm">
                    <span class="text-xs font-semibold text-slate-400 block tracking-wide uppercase">Total OPEX Terhitung (Mei)</span>
                    <span id="total-opex" class="text-2xl font-extrabold text-slate-800 mt-2 block">Rp 2.450.000</span>
                </div>
                <div class="bg-white border border-slate-100 rounded-3xl p-6 shadow-sm">
                    <span class="text-xs font-semibold text-slate-400 block tracking-wide uppercase">Menunggu Persetujuan</span>
                    <span id="pending-count" class="text-2xl font-extrabold text-amber-600 mt-2 block">2 Pengajuan</span>
                </div>
                <div class="bg-white border border-slate-100 rounded-3xl p-6 shadow-sm">
                    <span class="text-xs font-semibold text-slate-400 block tracking-wide uppercase">Pembagian Beban</span>
                    <span class="text-2xl font-extrabold text-[#12A26A] mt-2 block">3 Entity Owner</span>
                </div>
            </section>

            <!-- Main Split Grid -->
            <div class="grid grid-cols-1 xl:grid-cols-3 gap-8 items-start">
                
                <!-- Left: OPEX Ledger with approval workflow (Col Span 2) -->
                <div class="xl:col-span-2 space-y-6">
                    <div class="bg-white border border-slate-100 rounded-3xl p-6 shadow-sm">
                        <div class="flex justify-between items-center mb-4">
                            <h3 class="text-lg font-bold text-slate-800">Ledger Persetujuan & Riwayat Pengeluaran</h3>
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
                                        <th class="px-4 py-3">Waktu</th>
                                        <th class="px-4 py-3">Nama Pengeluaran</th>
                                        <th class="px-4 py-3">Alokasi</th>
                                        <th class="px-4 py-3 text-right">Nominal</th>
                                        <th class="px-4 py-3 text-center">Status</th>
                                        <th class="px-4 py-3 text-center">Tindakan</th>
                                    </tr>
                                </thead>
                                <tbody id="opex-table-body" class="divide-y divide-slate-50 font-medium">
                                    <!-- Dynamic rows rendered by JS -->
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <!-- Right Column: Entity Allocation Visual (M8-3) -->
                <div class="space-y-6">
                    <div class="bg-white border border-slate-100 rounded-3xl p-6 shadow-sm">
                        <h3 class="text-lg font-bold text-slate-800 mb-2">Alokasi Beban Gudang</h3>
                        <p class="text-slate-400 text-xs mb-6">Porsi total pengeluaran operasional yang dibebankan ke masing-masing entitas gudang.</p>

                        <!-- Progress stack for Gudang A/Gudang B/Gudang C -->
                        <div class="space-y-5" id="allocation-stats">
                            <!-- Gudang A -->
                            <div class="space-y-1.5" data-entity="Gudang A">
                                <div class="flex justify-between text-xs font-bold">
                                    <span class="text-slate-700">Gudang A</span>
                                    <span id="alloc-val-Andi" class="text-slate-800" data-val="825000">Rp 825.000 (33.6%)</span>
                                </div>
                                <div class="w-full bg-slate-100 rounded-full h-2.5 overflow-hidden">
                                    <div id="alloc-bar-Andi" class="bg-emerald-600 h-2.5 rounded-full" style="width: 33.6%"></div>
                                </div>
                            </div>

                            <!-- Gudang B -->
                            <div class="space-y-1.5" data-entity="Gudang B">
                                <div class="flex justify-between text-xs font-bold">
                                    <span class="text-slate-700">Gudang B</span>
                                    <span id="alloc-val-Budi" class="text-slate-800" data-val="975000">Rp 975.000 (39.8%)</span>
                                </div>
                                <div class="w-full bg-slate-100 rounded-full h-2.5 overflow-hidden">
                                    <div id="alloc-bar-Budi" class="bg-teal-600 h-2.5 rounded-full" style="width: 39.8%"></div>
                                </div>
                            </div>

                            <!-- Gudang C -->
                            <div class="space-y-1.5" data-entity="Gudang C">
                                <div class="flex justify-between text-xs font-bold">
                                    <span class="text-slate-700">Gudang C</span>
                                    <span id="alloc-val-Ceci" class="text-slate-800" data-val="650000">Rp 650.000 (26.6%)</span>
                                </div>
                                <div class="w-full bg-slate-100 rounded-full h-2.5 overflow-hidden">
                                    <div id="alloc-bar-Ceci" class="bg-sky-600 h-2.5 rounded-full" style="width: 26.6%"></div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

            </div>
        </div>
    </main>

    <!-- JS Approval Logic -->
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

        function escHtml(str) {
            if (!str) return '';
            const div = document.createElement('div');
            div.textContent = str;
            return div.innerHTML;
        }

        async function loadExpenses() {
            try {
                const res = await fetch('/api/expenses', { headers: csrfHeaders() });
                expenses = await res.json();
                renderOpex();
            } catch (e) {
                console.error('loadExpenses error:', e);
                document.getElementById('opex-table-body').innerHTML = '<tr><td colspan="6" class="px-4 py-8 text-center text-slate-400 text-sm">Gagal memuat data OPEX.</td></tr>';
            }
        }

        async function renderOpex() {
            const tbody = document.getElementById("opex-table-body");
            tbody.innerHTML = "";

            let totalOpexVal = 0;
            let pendingCountVal = 0;
            const allocations = { "Andi": 0, "Budi": 0, "Ceci": 0 };

            expenses.forEach(exp => {
                const tr = document.createElement("tr");
                const isPending = exp.status === "pending";
                tr.className = `hover:bg-slate-50/30 transition-colors ${!isPending ? 'opacity-70' : ''}`;
                tr.dataset.expenseId = exp.id;

                let badgeClass = "bg-amber-50 text-amber-700 border-amber-100/50";
                let badgeText = "Pending";
                if (exp.status === "approved") {
                    badgeClass = "bg-emerald-50 text-emerald-700 border-emerald-100/50";
                    badgeText = "Disetujui";
                    const amt = parseFloat(exp.amount || 0);
                    totalOpexVal += amt;
                    if (exp.allocation_type === "Dibagi Rata") {
                        allocations["Andi"] += amt / 3;
                        allocations["Budi"] += amt / 3;
                        allocations["Ceci"] += amt / 3;
                    } else if (allocations[exp.allocation_type] !== undefined) {
                        allocations[exp.allocation_type] += amt;
                    }
                } else if (exp.status === "rejected") {
                    badgeClass = "bg-rose-50 text-rose-700 border-rose-100/50";
                    badgeText = "Ditolak";
                } else {
                    pendingCountVal++;
                }

                const allocLabel = exp.allocation_type === 'Dibagi Rata' ? 'Dibagi Rata' : 'Entitas ' + exp.allocation_type;
                const createdDate = exp.created_at ? new Date(exp.created_at).toLocaleString('id-ID', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' }) : (exp.expense_date || 'Hari ini');

                let actionsHtml = `<span class="text-slate-400 text-xs">Terkunci (sudah diproses)</span>`;
                if (isPending) {
                    actionsHtml = `
                        <button onclick="approveOpex(${exp.id})" class="btn-approve bg-[#12A26A] hover:bg-[#0e7d51] text-white px-2.5 py-1 rounded-lg text-xs font-bold shadow-sm transition-all cursor-pointer">Setujui</button>
                        <button onclick="rejectOpex(${exp.id})" class="btn-reject bg-slate-100 hover:bg-slate-200 text-slate-600 px-2.5 py-1 rounded-lg text-xs font-bold transition-all cursor-pointer">Tolak</button>
                    `;
                }

                tr.innerHTML = `
                    <td class="px-3 py-4" onclick="event.stopPropagation()">
                        <input type="checkbox" class="expense-row-check" onchange="updateCopySelectedExpenseState()">
                    </td>
                    <td class="px-4 py-4 text-slate-400 font-normal">${escHtml(createdDate)}</td>
                    <td class="px-4 py-4 align-top">
                        <span class="text-slate-800 font-semibold block" data-field="description">${escHtml(exp.description)}</span>
                        <span class="text-[10px] text-slate-400">Kategori: <span data-field="category" class="font-semibold">${escHtml(exp.category)}</span></span>
                    </td>
                    <td class="px-4 py-4 text-slate-600 font-semibold" data-field="allocation_type">${escHtml(allocLabel)}</td>
                    <td class="px-4 py-4 text-right text-slate-800 font-bold" data-field="amount">${formatRp(exp.amount)}</td>
                    <td class="px-4 py-4 text-center">
                        <span class="status-badge inline-flex items-center px-3 py-1 rounded-full ${badgeClass} text-[10px] font-extrabold uppercase tracking-wide">
                            ${badgeText}
                        </span>
                    </td>
                    <td class="px-4 py-4 text-center space-x-1 whitespace-nowrap expense-row-actions">${actionsHtml}</td>
                `;
                if (isPending) {
                    wireExpenseCellEditors(tr, exp);
                }
                tbody.appendChild(tr);
            });

            // Update stats
            document.getElementById('total-opex').innerText = formatRp(totalOpexVal);
            document.getElementById('pending-count').innerText = `${pendingCountVal} Pengajuan`;

            // Update allocation progress bars
            const grandTotal = allocations["Andi"] + allocations["Budi"] + allocations["Ceci"] || 1;
            for (let entity in allocations) {
                const val = allocations[entity];
                const pct = ((val / grandTotal) * 100).toFixed(1);
                document.getElementById(`alloc-val-${entity}`).innerText = `${formatRp(Math.round(val))} (${pct}%)`;
                document.getElementById(`alloc-bar-${entity}`).style.width = `${pct}%`;
            }

            if (expenses.length === 0) {
                tbody.innerHTML = '<tr><td colspan="6" class="px-4 py-8 text-center text-slate-400 text-sm">Belum ada data OPEX.</td></tr>';
            }
        }

        window.approveOpex = async function(expenseId) {
            try {
                const res = await fetch(`/api/expenses/${expenseId}/approve`, {
                    method: 'POST',
                    headers: csrfHeaders(),
                });
                if (!res.ok) {
                    const err = await res.json();
                    throw new Error(err.message || 'Gagal menyetujui');
                }
                await loadExpenses();
                showToast("Pengeluaran disetujui & alokasi finansial diperbarui!");
            } catch (e) {
                console.error('approveOpex error:', e);
                showToast('Gagal: ' + e.message);
            }
        };

        window.rejectOpex = async function(expenseId) {
            try {
                const res = await fetch(`/api/expenses/${expenseId}/reject`, {
                    method: 'POST',
                    headers: csrfHeaders(),
                });
                if (!res.ok) {
                    const err = await res.json();
                    throw new Error(err.message || 'Gagal menolak');
                }
                await loadExpenses();
                showToast("Pengeluaran ditolak.");
            } catch (e) {
                console.error('rejectOpex error:', e);
                showToast('Gagal: ' + e.message);
            }
        };

        // ========== Copy selected rows (TSV) ==========

        function toggleSelectAllExpenseRows(checkbox) {
            document.querySelectorAll('#opex-table-body .expense-row-check').forEach(cb => { cb.checked = checkbox.checked; });
            updateCopySelectedExpenseState();
        }

        function updateCopySelectedExpenseState() {
            const checked = document.querySelectorAll('#opex-table-body .expense-row-check:checked');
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
            const checked = document.querySelectorAll('#opex-table-body .expense-row-check:checked');
            const ids = Array.from(checked).map(cb => cb.closest('tr').dataset.expenseId);
            const rows = expenses.filter(exp => ids.includes(String(exp.id))).map(exp => [
                exp.expense_date || exp.created_at || '', exp.description, exp.category,
                exp.allocation_type, exp.amount, exp.status,
            ]);
            TableRowTools.copyRowsTSV(
                ['Waktu', 'Nama Pengeluaran', 'Kategori', 'Alokasi', 'Nominal', 'Status'],
                rows
            ).then(() => showToast(`${rows.length} baris disalin (format TSV).`));
        }

        // ========== Click-to-edit (spreadsheet-style, hanya status pending) ==========

        const expenseAllocationOptions = [
            { value: 'Andi', label: 'Entitas Andi' },
            { value: 'Budi', label: 'Entitas Budi' },
            { value: 'Ceci', label: 'Entitas Ceci' },
            { value: 'Dibagi Rata', label: 'Dibagi Rata' },
        ];

        async function saveExpenseField(exp, field, value) {
            if (exp.status !== 'pending') {
                throw { message: 'Pengeluaran yang sudah diproses tidak bisa diedit.' };
            }
            const res = await fetch(`/api/expenses/${exp.id}`, {
                method: 'PUT',
                headers: csrfHeaders(),
                body: JSON.stringify({ [field]: value }),
            });
            if (!res.ok) {
                const err = await res.json();
                if (res.status === 422 && err.errors) {
                    const firstField = Object.keys(err.errors)[0];
                    throw { message: err.errors[firstField][0] };
                }
                throw { message: err.message || 'Gagal menyimpan perubahan.' };
            }
            return res.json();
        }

        function wireExpenseCellEditors(tr, exp) {
            const onSaved = () => (value, saved) => { Object.assign(exp, saved); };

            TableRowTools.makeCellEditable(tr.querySelector('[data-field="description"]'), {
                getValue: () => exp.description,
                onSave: (value) => saveExpenseField(exp, 'description', value),
                onSaved: onSaved(),
            });

            TableRowTools.makeCellEditable(tr.querySelector('[data-field="category"]'), {
                getValue: () => exp.category,
                onSave: (value) => saveExpenseField(exp, 'category', value),
                onSaved: onSaved(),
            });

            TableRowTools.makeCellEditable(tr.querySelector('[data-field="allocation_type"]'), {
                type: 'select',
                options: expenseAllocationOptions,
                getValue: () => exp.allocation_type,
                onSave: (value) => saveExpenseField(exp, 'allocation_type', value),
                onSaved: onSaved(),
                formatDisplay: (value) => value === 'Dibagi Rata' ? 'Dibagi Rata' : ('Entitas ' + value),
            });

            TableRowTools.makeCellEditable(tr.querySelector('[data-field="amount"]'), {
                type: 'number',
                getValue: () => exp.amount,
                onSave: (value) => saveExpenseField(exp, 'amount', Number(value)),
                onSaved: onSaved(),
                formatDisplay: (value) => formatRp(value),
            });
        }
    </script>
    @include('partials.footer-scripts')
</body>
</html>
