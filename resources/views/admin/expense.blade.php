@include('partials.head', ['title' => 'Manajemen OPEX - Bengkel Pro'])
<body class="h-full bg-slate-50 flex overflow-hidden">

    <!-- LEFT SIDEBAR -->
    @include('partials.sidebar-universal', ['active' => 'pengeluaran'])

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
                    <p class="text-slate-500 text-sm mt-1">Setujui pengeluaran harian kasir dan kelola pembagian beban per entitas gudang.</p>
                </div>
            </div>

            <!-- Stat Cards -->
            <section class="grid grid-cols-1 sm:grid-cols-3 gap-6">
                <div class="bg-white border border-slate-100 rounded-3xl p-6 shadow-sm">
                    <span class="text-xs font-semibold text-slate-400 block tracking-wide uppercase">Total OPEX Terhitung <span id="stat-month-name">Bulan Ini</span></span>
                    <span id="total-opex" class="text-2xl font-extrabold text-slate-800 mt-2 block">Rp 0</span>
                </div>
                <div class="bg-white border border-slate-100 rounded-3xl p-6 shadow-sm">
                    <span class="text-xs font-semibold text-slate-400 block tracking-wide uppercase">Menunggu Persetujuan</span>
                    <span id="pending-count" class="text-2xl font-extrabold text-amber-600 mt-2 block">0 Pengajuan</span>
                </div>
                <div class="bg-white border border-slate-100 rounded-3xl p-6 shadow-sm">
                    <span class="text-xs font-semibold text-slate-400 block tracking-wide uppercase">Pembagian Beban</span>
                    <span id="stat-entity-count" class="text-2xl font-extrabold text-[#12A26A] mt-2 block">0 Entity Owner</span>
                </div>
             </section>

            <!-- Rekap OPEX per Kategori -->
            <section class="bg-white border border-slate-100 rounded-3xl p-6 shadow-sm shrink-0">
                <h3 class="text-lg font-bold text-slate-800 mb-4">Rekap OPEX per Kategori</h3>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 mb-4">
                    <div>
                        <label for="recap-from" class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-1">Dari</label>
                        <input type="date" id="recap-from" class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg text-sm focus:outline-none focus:border-emerald-600">
                    </div>
                    <div>
                        <label for="recap-to" class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-1">Ke</label>
                        <input type="date" id="recap-to" class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-lg text-sm focus:outline-none focus:border-emerald-600">
                    </div>
                    <div class="flex items-end">
                        <button id="load-recap" type="button" class="w-full px-4 py-2 bg-[#006341] hover:bg-[#005034] text-white rounded-lg text-sm font-semibold transition-all">
                            Muat Rekap
                        </button>
                    </div>
                </div>
                <div class="overflow-x-auto">
                    <table data-paginate class="w-full border-collapse text-left text-sm text-slate-600">
                        <thead>
                            <tr class="bg-slate-50/50 border-b border-slate-100 text-[10px] font-bold text-slate-400 uppercase tracking-wider">
                                <th class="px-4 py-3">Kategori</th>
                                <th class="px-4 py-3 text-right">Total</th>
                            </tr>
                        </thead>
                        <tbody id="recap-table-body">
                            <tr><td colspan="2" class="px-4 py-8 text-center text-slate-400 text-sm">Pilih rentang tanggal dan klik Muat Rekap.</td></tr>
                        </tbody>
                    </table>
                </div>
                <div class="mt-4 text-right text-base font-bold text-slate-800">
                    Grand Total: <span id="recap-total" class="text-[#006341]">Rp 0</span>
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
                            <table data-paginate class="w-full border-collapse text-left text-sm text-slate-600" data-editable data-resource="/api/expenses">
                                <thead>
                                    <tr class="bg-slate-50/50 border-b border-slate-100 text-[10px] font-bold text-slate-400 tracking-wider uppercase select-none">
                                        <th class="px-3 py-3 w-8" data-readonly><input type="checkbox" id="expense-select-all" onchange="toggleSelectAllExpenseRows(this)"></th>
                                        <th class="px-4 py-3" data-field="expense_date" data-type="date">Tanggal</th>
                                        <th class="px-4 py-3" data-field="description" data-type="text">Nama Pengeluaran</th>
                                        <th class="px-4 py-3" data-field="category" data-type="text">Kategori</th>
                                        <th class="px-4 py-3" data-readonly title="Alokasi diedit lewat handler khusus (kirim entity_id)">Alokasi</th>
                                        <th class="px-4 py-3 text-right" data-field="amount" data-type="number" data-money>Nominal</th>
                                        <th class="px-4 py-3 text-center" data-readonly>Status</th>
                                        <th class="px-4 py-3 text-center" data-readonly>Tindakan</th>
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

                        <!-- Progress stack, populated dynamically by renderAllocationBars() from /api/expenses/stats -->
                        <div class="space-y-5" id="allocation-stats">
                            <div class="text-xs text-slate-400">Memuat alokasi...</div>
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
            loadStats();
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

        async function loadExpenses() {
            try {
                const res = await fetch('/api/expenses', { headers: csrfHeaders() });
                expenses = await res.json();
                renderOpex();
            } catch (e) {
                console.error('loadExpenses error:', e);
                document.getElementById('opex-table-body').innerHTML = '<tr><td colspan="8" class="px-4 py-8 text-center text-slate-400 text-sm">Gagal memuat data OPEX.</td></tr>';
            }
        }

        async function loadStats() {
            try {
                const res = await fetch('/api/expenses/stats', { headers: csrfHeaders() });
                const data = await res.json();
                renderAllocationBars(data);
            } catch (e) {
                console.error('loadStats error:', e);
            }
        }

         function renderAllocationBars(data) {
            const container = document.getElementById('allocation-stats');
            const allocs = data.allocations || [];
            const colors = ['bg-emerald-600', 'bg-teal-600', 'bg-sky-600', 'bg-indigo-600', 'bg-purple-600'];
            container.innerHTML = '';
            allocs.forEach((a, i) => {
                const bar = document.createElement('div');
                bar.className = 'space-y-1.5';
                bar.innerHTML = `
                    <div class="flex justify-between text-xs font-bold">
                        <span class="text-slate-700">${escHtml(a.name)}</span>
                        <span class="text-slate-800" data-val="${Math.round(a.total)}">${formatRp(a.total)} (${a.percent}%)</span>
                    </div>
                    <div class="w-full bg-slate-100 rounded-full h-2.5 overflow-hidden">
                        <div class="h-2.5 rounded-full ${colors[i % colors.length]}" style="width: ${a.percent}%"></div>
                    </div>
                `;
                container.appendChild(bar);
            });

            const monthEl = document.getElementById('stat-month-name');
            if (monthEl) monthEl.textContent = data.month_name || 'Bulan Ini';

            const entEl = document.getElementById('stat-entity-count');
            if (entEl) entEl.textContent = `${data.entity_count || 0} Entity Owner`;
        }

        function formatDateDisplay(dateStr) {
            if (!dateStr) return '';
            const raw = String(dateStr).split(/[T ]/)[0];
            const parts = raw.split('-');
            if (parts.length !== 3) return dateStr;
            const months = ['Jan','Feb','Mar','Apr','Mei','Jun','Jul','Agu','Sep','Okt','Nov','Des'];
            const [y, m, d] = parts;
            return `${d} ${months[parseInt(m, 10) - 1] || m} ${y}`;
        }

        async function renderOpex() {
            const tbody = document.getElementById("opex-table-body");
            tbody.innerHTML = "";

            let totalOpexVal = 0;
            let pendingCountVal = 0;

            expenses.forEach(exp => {
                const tr = document.createElement("tr");
                const isPending = exp.status === "pending";
                tr.className = `hover:bg-slate-50/30 transition-colors ${!isPending ? 'opacity-70' : ''}`;
                tr.dataset.expenseId = exp.id;
                tr.dataset.id = exp.id;

                let badgeClass = "bg-amber-50 text-amber-700 border-amber-100/50";
                let badgeText = "Pending";
                if (exp.status === "approved") {
                    badgeClass = "bg-emerald-50 text-emerald-700 border-emerald-100/50";
                    badgeText = "Disetujui";
                    totalOpexVal += parseFloat(exp.amount || 0);
                } else if (exp.status === "rejected") {
                    badgeClass = "bg-rose-50 text-rose-700 border-rose-100/50";
                    badgeText = "Ditolak";
                } else {
                    pendingCountVal++;
                }

                const allocLabel = allocationLabel(exp);
                const rawDate = exp.expense_date ? String(exp.expense_date).split(/[T ]/)[0] : '';
                const dateDisplay = rawDate ? formatDateDisplay(rawDate) : 'Hari ini';

                let actionsHtml = `<span class="text-slate-400 text-xs">Terkunci (sudah diproses)</span>`;
                if (isPending) {
                    actionsHtml = `
                        <button onclick="approveOpex(${exp.id})" class="btn-approve bg-[#12A26A] hover:bg-[#0e7d51] text-white px-2.5 py-1 rounded-lg text-xs font-bold shadow-sm transition-all cursor-pointer">Setujui</button>
                        <button onclick="rejectOpex(${exp.id})" class="btn-reject bg-slate-100 hover:bg-slate-200 text-slate-600 px-2.5 py-1 rounded-lg text-xs font-bold transition-all cursor-pointer">Tolak</button>
                    `;
                }

                // Only pending rows carry data-field -- approved/rejected expenses are
                // locked server-side (see ExpenseController::update), so leaving
                // data-field off those <td>s here keeps the cell non-clickable.
                const f = isPending ? 'data-field' : 'data-locked-field';

                tr.innerHTML = `
                    <td class="px-3 py-4" onclick="event.stopPropagation()">
                        <input type="checkbox" class="expense-row-check" onchange="updateCopySelectedExpenseState()">
                    </td>
                    <td class="px-4 py-4 text-slate-400 font-normal" ${f}="expense_date" data-value="${rawDate}">${escHtml(dateDisplay)}</td>
                    <td class="px-4 py-4 text-slate-800 font-semibold" ${f}="description">${escHtml(exp.description)}${exp.receipt_image ? `<div class="mt-1"><a href="/media/${escHtml(exp.receipt_image.replace(/^\/?storage\//, ''))}" target="_blank" class="text-[10px] text-emerald-600 font-bold underline">Lihat struk</a></div>` : ''}</td>
                    <td class="px-4 py-4 text-slate-500" ${f}="category">${escHtml(exp.category)}</td>
                    <td class="px-4 py-4 text-slate-600 font-semibold" ${isPending ? 'data-alloc-cell' : ''} data-value="${allocationCellValue(exp)}">${escHtml(allocLabel)}</td>
                    <td class="px-4 py-4 text-right text-slate-800 font-bold" ${f}="amount" data-value="${exp.amount}">${formatRp(exp.amount)}</td>
                    <td class="px-4 py-4 text-center">
                        <span class="status-badge inline-flex items-center px-3 py-1 rounded-full ${badgeClass} text-[10px] font-extrabold uppercase tracking-wide">
                            ${badgeText}
                        </span>
                    </td>
                    <td class="px-4 py-4 text-center space-x-1 whitespace-nowrap expense-row-actions">${actionsHtml}</td>
                `;
                if (isPending) wireAllocationCell(tr.querySelector('[data-alloc-cell]'), exp, renderOpex);
                tbody.appendChild(tr);
            });

            // Update stat cards (bars rendered by loadStats/renderAllocationBars)
            document.getElementById('total-opex').innerText = formatRp(totalOpexVal);
            document.getElementById('pending-count').innerText = `${pendingCountVal} Pengajuan`;

            if (expenses.length === 0) {
                tbody.innerHTML = '<tr><td colspan="8" class="px-4 py-8 text-center text-slate-400 text-sm">Belum ada data OPEX.</td></tr>';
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
                const ok = await res.json().catch(() => ({}));
                await loadExpenses();
                showToast("Pengeluaran disetujui & alokasi finansial diperbarui!");
                // K97f: toast kedua menimpa yang pertama; peringatan saldo Modal Awal harus tetap tampil sampai ditutup.
                if (ok.warning) Swal.fire({ icon: 'warning', title: 'Perhatian', text: ok.warning });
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

        // ========== Recap per Category ==========

        function loadRecap() {
            const from = document.getElementById('recap-from').value || new Date(Date.now() + 7*60*60*1000).toISOString().split('T')[0];
            const to   = document.getElementById('recap-to').value   || new Date(Date.now() + 7*60*60*1000).toISOString().split('T')[0];

            fetch(`/api/expenses/recap?from=${from}&to=${to}`, { headers: csrfHeaders() })
                .then(r => r.json())
                .then(data => {
                    const tbody = document.getElementById('recap-table-body');
                    tbody.innerHTML = '';
                    if (Object.keys(data.by_category).length === 0) {
                        tbody.innerHTML = '<tr><td colspan="2" class="px-4 py-8 text-center text-slate-400 text-sm">Belum ada data OPEX.</td></tr>';
                    } else {
                        for (const [cat, total] of Object.entries(data.by_category)) {
                            const tr = document.createElement('tr');
                            tr.innerHTML = `
                                <td class="px-4 py-2 text-slate-700">${escHtml(cat)}</td>
                                <td class="px-4 py-2 text-right text-slate-800 font-bold">${formatRp(total)}</td>
                            `;
                            tbody.appendChild(tr);
                        }
                    }
                    document.getElementById('recap-total').innerText = formatRp(data.total);
                })
                .catch(e => {
                    console.error('loadRecap error:', e);
                    document.getElementById('recap-table-body').innerHTML = '<tr><td colspan="2" class="px-4 py-8 text-center text-slate-400 text-sm">Gagal memuat data.</td></tr>';
                });
        }

        document.getElementById('load-recap').addEventListener('click', loadRecap);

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
                allocationLabel(exp), exp.amount, exp.status,
            ]);
            TableRowTools.copyRowsTSV(
                ['Tanggal', 'Nama Pengeluaran', 'Kategori', 'Alokasi', 'Nominal', 'Status'],
                rows
            ).then(() => showToast(`${rows.length} baris disalin (format TSV).`));
        }

        // ========== Click-to-edit (spreadsheet-style, hanya status pending), wired via
        // the global data-editable mechanism. Server still re-checks status===pending
        // on every save (see ExpenseController::update). ==========

        let expenseAllocationOptions = [];
        async function loadAllocationOptions() {
            try {
                const res = await fetch('/api/expenses/entities', { headers: csrfHeaders() });
                const entities = await res.json();
                expenseAllocationOptions = entities.map(e => ({ value: String(e.id), label: e.name }));
            } catch (e) {
                console.error('loadAllocationOptions error:', e);
            }
            TableRowTools.setOptions('expenseAllocationOptions', expenseAllocationOptions);
        }

        document.getElementById('opex-table-body').closest('table').addEventListener('trt:saved', (e) => {
            const { recordId, record } = e.detail;
            const idx = expenses.findIndex(x => x.id == recordId);
            if (idx !== -1 && record) expenses[idx] = record;
            renderOpex();
        });
    </script>
    @include('partials.footer-scripts')
</body>
</html>
