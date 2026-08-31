@include('partials.head', ['title' => 'Data Pelanggan - Bengkel Pro'])
<body class="h-full bg-slate-50 flex overflow-hidden">

    <!-- LEFT SIDEBAR -->
    @if(auth()->user()->hasRole('super_admin'))
        @include('partials.sidebar-admin', ['active' => 'pelanggan'])
    @else
        @include('partials.sidebar-cashier', ['active' => 'pelanggan'])
    @endif

    <!-- MAIN CONTENT AREA -->
    <main class="flex-1 flex flex-col min-w-0 overflow-y-auto">
        <!-- Top Bar Header -->
        @if(auth()->user()->hasRole('super_admin'))
            @include('partials.header-admin')
        @else
            @include('partials.header-cashier')
        @endif

        <!-- Content Body -->
        <div class="p-8 space-y-8">
            <!-- Toast notification -->
            <div id="toast" class="hidden fixed bottom-5 right-5 z-50 flex items-center gap-3 bg-slate-900 text-white px-5 py-3.5 rounded-2xl shadow-xl transition-all duration-300">
                <span class="w-2.5 h-2.5 rounded-full bg-emerald-400"></span>
                <span id="toast-message" class="text-sm font-semibold">Pelanggan berhasil disimpan!</span>
            </div>

            <!-- Page Title -->
            <div class="flex justify-between items-center">
                <div>
                    <h2 class="text-2xl font-extrabold text-slate-800 tracking-tight">Manajemen Data Pelanggan</h2>
                    <p class="text-slate-500 text-sm mt-1">Registrasi pelanggan baru dan atur pemetaan tingkatan harga (Tier Price Matrix).</p>
                </div>
            </div>

            <!-- Main Split Grid -->
            <div class="grid grid-cols-1 xl:grid-cols-3 gap-8 items-start">
                
                <!-- Left: Customers Listing & Form (Col Span 2) -->
                <div class="xl:col-span-2 space-y-6">
                    <!-- Form Card -->
                    <div class="bg-white border border-slate-100 rounded-3xl p-6 shadow-sm">
                        <h3 class="text-lg font-bold text-slate-800 mb-6" id="form-title">Pendaftaran Pelanggan Baru</h3>

                        <form onsubmit="saveCustomer(event)" class="grid grid-cols-1 sm:grid-cols-2 gap-6">
                            <input type="hidden" id="cust-id" value="">
                            <div>
                                <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Nama Pelanggan / Toko</label>
                                <input type="text" id="cust-name" placeholder="Misal: CV Mandiri Motor, Budi" required class="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-slate-800 placeholder-slate-400 text-sm focus:outline-none focus:border-emerald-600 focus:bg-white transition-all">
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">No. Handphone / Kontak</label>
                                <input type="text" id="cust-phone" placeholder="Misal: 0812345678" required class="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-slate-800 placeholder-slate-400 text-sm focus:outline-none focus:border-emerald-600 focus:bg-white transition-all">
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Jenis Usaha</label>
                                <select id="cust-business-type" required onchange="autoTierFromType()" class="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm focus:outline-none focus:border-emerald-600 focus:bg-white transition-all">
                                    <option value="retail">Retail (Konsumen Biasa)</option>
                                    <option value="bengkel">Sesama Bengkel</option>
                                    <option value="langganan">Langganan Bengkel</option>
                                    <option value="dealer">Dealer Resmi</option>
                                </select>
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Tingkat Matriks Harga (Price Tier)</label>
                                <select id="cust-tier" required class="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm focus:outline-none focus:border-emerald-600 focus:bg-white transition-all">
                                    <option value="1">Tier 1: Eceran (Umum)</option>
                                    <option value="2">Tier 2: Grosir (Semi-Grosir)</option>
                                    <option value="3">Tier 3: Agen (Bengkel Rekanan)</option>
                                    <option value="4">Tier 4: Dealer Resmi (Korporat)</option>
                                </select>
                            </div>
                            <div class="sm:col-span-2">
                                <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Alamat Lengkap</label>
                                <input type="text" id="cust-address" placeholder="Misal: Jl. Sudirman No. 45" class="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-slate-800 placeholder-slate-400 text-sm focus:outline-none focus:border-emerald-600 focus:bg-white transition-all">
                            </div>
                            <div class="sm:col-span-2 flex justify-end gap-3 pt-4 border-t border-slate-100">
                                <button type="button" onclick="resetForm()" class="px-5 py-2.5 border border-slate-200 hover:border-slate-300 text-slate-600 rounded-xl text-sm font-semibold transition-all" id="btn-reset">Reset</button>
                                <button type="submit" class="bg-[#006341] hover:bg-[#005034] text-white font-bold py-2.5 px-6 rounded-xl flex items-center gap-1.5 shadow-md transition-all text-sm cursor-pointer" id="btn-submit">Simpan Pelanggan</button>
                            </div>
                        </form>
                    </div>

                    <!-- Search Bar -->
                    <div class="bg-white border border-slate-100 rounded-3xl p-4 shadow-sm">
                        <div class="flex items-center gap-3">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-5 h-5 text-slate-400 shrink-0">
                                <path stroke-linecap="round" stroke-linejoin="round" d="m21 21-5.197-5.197m0 0A7.5 7.5 0 1 0 5.196 5.196a7.5 7.5 0 0 0 10.607 10.607Z" />
                            </svg>
                            <input type="text" id="search-input" placeholder="Cari berdasarkan nama, telepon, atau alamat..." oninput="debounceSearch()" class="w-full text-sm text-slate-700 placeholder-slate-400 focus:outline-none">
                        </div>
                    </div>

                    <!-- Customers List Table -->
                    <div class="bg-white border border-slate-100 rounded-3xl shadow-sm overflow-hidden">
                        <div class="p-6 border-b border-slate-100 flex justify-between items-center">
                            <h3 class="text-sm font-bold text-slate-800 uppercase tracking-wide">Daftar Pelanggan Terdaftar</h3>
                            <button type="button" id="btn-copy-selected-customers" onclick="copySelectedCustomerRows()" disabled
                                class="px-3.5 py-2 rounded-xl text-xs font-bold border border-slate-200 text-slate-400 cursor-not-allowed transition-all">
                                Salin Baris Terpilih
                            </button>
                        </div>
                        <div class="overflow-x-auto">
                            <table class="w-full border-collapse text-left text-sm text-slate-600">
                                <thead>
                                    <tr class="bg-slate-50/50 border-b border-slate-100 text-[10px] font-bold text-slate-400 tracking-wider uppercase select-none">
                                        <th class="px-4 py-4 w-10"><input type="checkbox" id="customer-select-all" onchange="toggleSelectAllCustomerRows(this)"></th>
                                        <th class="px-6 py-4">Nama Pelanggan</th>
                                        <th class="px-6 py-4">No. Kontak</th>
                                        <th class="px-6 py-4">Alamat</th>
                                        <th class="px-6 py-4 text-center">Jenis Usaha</th>
                                        <th class="px-6 py-4 text-center">Tingkatan Harga</th>
                                        <th class="px-6 py-4 text-center">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody id="customer-table-body" class="divide-y divide-slate-50 font-medium">
                                    <!-- Populated dynamically -->
                                </tbody>
                            </table>
                            <div id="empty-state" class="hidden p-8 text-center text-slate-400 text-sm">
                                Tidak ada pelanggan ditemukan.
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Right: Active Customer transaction history details -->
                <div class="space-y-6">
                    <div class="bg-white border border-slate-100 rounded-3xl p-6 shadow-sm">
                        <h3 class="text-sm font-bold text-slate-800 uppercase tracking-wide mb-4">Riwayat Belanja</h3>
                        
                        <div id="history-details" class="space-y-4 text-xs font-semibold text-slate-500">
                            <div class="p-4 bg-slate-50 rounded-2xl text-center text-slate-400 font-medium">
                                Pilih salah satu pelanggan di daftar untuk melihat riwayat belanjanya.
                            </div>
                        </div>
                    </div>
                </div>

            </div>
        </div>
    </main>

    <!-- JS Logic -->
    <script src="{{ asset('js/inline-table-tools.js') }}"></script>
    <script>
        const API_BASE = '/api/customers';
        let customers = [];
        let selectedCustomerId = null;
        let searchTimeout = null;

        // ========== Init ==========
        document.addEventListener("DOMContentLoaded", () => {
            loadCustomers();
        });

        // ========== API Calls ==========

        async function loadCustomers(search = '') {
            try {
                let url = API_BASE;
                if (search) url += `?search=${encodeURIComponent(search)}`;
                const res = await fetch(url);
                customers = await res.json();
                renderCustomerTable();
            } catch (err) {
                showToast('Gagal memuat data pelanggan.', 'error');
            }
        }

        async function saveCustomer(e) {
            e.preventDefault();

            const id = document.getElementById('cust-id').value;
            const payload = {
                name: document.getElementById('cust-name').value,
                phone: document.getElementById('cust-phone').value || null,
                address: document.getElementById('cust-address').value || null,
                business_type: document.getElementById('cust-business-type').value,
                price_tier: parseInt(document.getElementById('cust-tier').value),
            };

            try {
                const isEdit = !!id;
                const url = isEdit ? `${API_BASE}/${id}` : API_BASE;
                const res = await fetch(url, {
                    method: isEdit ? 'PUT' : 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                        'Accept': 'application/json',
                    },
                    body: JSON.stringify(payload),
                });

                if (!res.ok) {
                    const err = await res.json();
                    const msg = err.message || Object.values(err.errors || {}).flat().join(', ');
                    showToast(msg, 'error');
                    return;
                }

                resetForm();
                loadCustomers(document.getElementById('search-input').value);
                showToast(isEdit ? 'Pelanggan berhasil diperbarui!' : 'Pelanggan berhasil disimpan!');
            } catch (err) {
                Swal.fire('Error', 'Terjadi kesalahan saat menyimpan.', 'error');
            }
        }

        async function deleteCustomer(id) {
            const confirmed = await SwalConfirm('Hapus Pelanggan?', 'Data pelanggan ini akan dihapus.', 'warning', 'Hapus', true);
            if (!confirmed) return;

            try {
                const res = await fetch(`${API_BASE}/${id}`, {
                    method: 'DELETE',
                    headers: {
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                        'Accept': 'application/json',
                    },
                });

                if (!res.ok) {
                    Swal.fire('Error', 'Gagal menghapus pelanggan.', 'error');
                    return;
                }

                if (selectedCustomerId == id) {
                    selectedCustomerId = null;
                    resetHistoryPanel();
                }
                loadCustomers(document.getElementById('search-input').value);
                Swal.fire('Berhasil', 'Pelanggan berhasil dihapus.', 'success');
            } catch (err) {
                Swal.fire('Error', 'Terjadi kesalahan saat menghapus.', 'error');
            }
        }

        async function editCustomer(id) {
            const customer = customers.find(c => c.id == id);
            if (!customer) return;

            document.getElementById('form-title').textContent = 'Edit Data Pelanggan';
            document.getElementById('btn-submit').textContent = 'Update Pelanggan';
            document.getElementById('btn-submit').classList.remove('bg-[#006341]', 'hover:bg-[#005034]');
            document.getElementById('btn-submit').classList.add('bg-amber-600', 'hover:bg-amber-700');
            document.getElementById('cust-id').value = customer.id;
            document.getElementById('cust-name').value = customer.name;
            document.getElementById('cust-phone').value = customer.phone || '';
            document.getElementById('cust-address').value = customer.address || '';
            document.getElementById('cust-business-type').value = customer.business_type || 'retail';
            document.getElementById('cust-tier').value = customer.price_tier || 1;

            window.scrollTo({ top: 0, behavior: 'smooth' });
        }

        async function showHistory(id) {
            selectedCustomerId = id;
            const container = document.getElementById('history-details');
            const customer = customers.find(c => c.id == id);

            if (!customer) return;

            container.innerHTML = `
                <div class="border-b border-slate-100 pb-3">
                    <span class="text-slate-400 block text-[10px] font-bold uppercase tracking-wider">PELANGGAN</span>
                    <span class="text-slate-800 font-extrabold text-sm block mt-0.5">${customer.name}</span>
                    <span class="text-slate-400 text-[10px] block mt-0.5">${customer.phone || '-'}</span>
                </div>
                <div class="p-4 bg-slate-50 rounded-2xl text-center text-slate-400 font-medium">
                    Memuat riwayat...
                </div>
            `;

            try {
                const res = await fetch(`${API_BASE}/${id}/history`, {
                    headers: { 'Accept': 'application/json' }
                });
                const data = await res.json();

                let html = `
                    <div class="border-b border-slate-100 pb-3">
                        <span class="text-slate-400 block text-[10px] font-bold uppercase tracking-wider">PELANGGAN</span>
                        <span class="text-slate-800 font-extrabold text-sm block mt-0.5">${customer.name}</span>
                        <span class="text-slate-400 text-[10px] block mt-0.5">${customer.phone || '-'}</span>
                    </div>
                `;

                if (!data.history || data.history.length === 0) {
                    html += `
                        <div class="p-4 bg-slate-50 rounded-2xl text-center text-slate-400 font-medium">
                            Belum ada riwayat transaksi belanja.
                        </div>
                    `;
                } else {
                    data.history.forEach(h => {
                        const date = new Date(h.created_at).toLocaleDateString('id-ID', { day: '2-digit', month: '2-digit', year: 'numeric' });
                        const total = formatRp(h.grand_total || h.total || 0);
                        html += `
                            <div class="p-4 bg-slate-50/70 border border-slate-100 rounded-2xl space-y-2">
                                <div class="flex justify-between font-bold">
                                    <span class="text-slate-700">${h.invoice_number || '-'}</span>
                                    <span class="text-slate-400 font-normal">${date}</span>
                                </div>
                                <div class="flex justify-between items-baseline pt-1 border-t border-slate-200/50">
                                    <span class="text-[9px] text-slate-400 font-bold">TOTAL BELANJA</span>
                                    <span class="text-slate-800 font-extrabold">${total}</span>
                                </div>
                            </div>
                        `;
                    });
                }

                container.innerHTML = html;
            } catch (err) {
                container.innerHTML = `
                    <div class="border-b border-slate-100 pb-3">
                        <span class="text-slate-400 block text-[10px] font-bold uppercase tracking-wider">PELANGGAN</span>
                        <span class="text-slate-800 font-extrabold text-sm block mt-0.5">${customer.name}</span>
                    </div>
                    <div class="p-4 bg-slate-50 rounded-2xl text-center text-slate-400 font-medium">
                        Belum ada riwayat transaksi belanja.
                    </div>
                `;
            }
        }

        // ========== Render ==========

        function renderCustomerTable() {
            const tbody = document.getElementById('customer-table-body');
            const emptyState = document.getElementById('empty-state');
            tbody.innerHTML = '';

            if (customers.length === 0) {
                emptyState.classList.remove('hidden');
                return;
            }

            emptyState.classList.add('hidden');

            customers.forEach(c => {
                const tr = document.createElement('tr');
                tr.className = 'hover:bg-slate-50/40 transition-colors cursor-pointer';
                tr.dataset.customerId = c.id;
                tr.onclick = (e) => {
                    if (!e.target.closest('button, input, td[data-field]')) {
                        showHistory(c.id);
                        highlightRow(tr);
                    }
                };

                const tierName = c.price_tier === 4 ? 'Tier 4 - Dealer' : (c.price_tier === 3 ? 'Tier 3 - Agen' : (c.price_tier === 2 ? 'Tier 2 - Grosir' : 'Tier 1 - Eceran'));
                const tierColor = c.price_tier === 4 ? 'bg-indigo-50 text-indigo-700 border-indigo-100' : (c.price_tier === 3 ? 'bg-sky-50 text-sky-700 border-sky-100' : (c.price_tier === 2 ? 'bg-amber-50 text-amber-700 border-amber-100' : 'bg-slate-50 text-slate-600 border-slate-200'));

                const typeLabels = { retail: 'Retail', bengkel: 'Bengkel', langganan: 'Langganan', dealer: 'Dealer' };
                const typeColors = { retail: 'bg-slate-100 text-slate-600', bengkel: 'bg-emerald-50 text-emerald-700', langganan: 'bg-sky-50 text-sky-700', dealer: 'bg-indigo-50 text-indigo-700' };
                const bt = c.business_type || 'retail';

                tr.innerHTML = `
                    <td class="px-4 py-4" onclick="event.stopPropagation()">
                        <input type="checkbox" class="customer-row-check" onchange="updateCopySelectedCustomerState()">
                    </td>
                    <td class="px-6 py-4 text-slate-800 font-bold" data-field="name">${c.name}</td>
                    <td class="px-6 py-4 text-slate-500 font-normal font-mono" data-field="phone">${c.phone || '-'}</td>
                    <td class="px-6 py-4 text-slate-500 font-normal" data-field="address">${c.address || '-'}</td>
                    <td class="px-6 py-4 text-center" data-field="business_type">
                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wide ${typeColors[bt]}">
                            ${typeLabels[bt] || bt}
                        </span>
                    </td>
                    <td class="px-6 py-4 text-center" data-field="price_tier">
                        <span class="inline-flex items-center px-3 py-1 rounded-full border text-[10px] font-extrabold uppercase tracking-wide ${tierColor}">
                            ${tierName}
                        </span>
                    </td>
                    <td class="px-6 py-4 text-center text-xs whitespace-nowrap customer-row-actions">
                        <button onclick="event.stopPropagation(); quickEditCustomerRow('${c.id}')" class="text-emerald-700 hover:text-emerald-900 hover:underline mr-2">Edit Cepat</button>
                        <button onclick="event.stopPropagation(); editCustomer('${c.id}')" class="text-amber-600 hover:text-amber-800 hover:underline mr-2">Edit</button>
                        <button onclick="event.stopPropagation(); deleteCustomer('${c.id}')" class="text-rose-600 hover:text-rose-800 hover:underline">Hapus</button>
                    </td>
                `;
                tr.querySelectorAll('td[data-field]').forEach(td => {
                    TableRowTools.makeCellCopyable(td, {
                        getValue: () => td.textContent.trim(),
                        onCopied: () => showToast('Disalin ke clipboard.'),
                    });
                });
                tbody.appendChild(tr);
            });
        }

        // ========== Copy selected rows (TSV) ==========

        function toggleSelectAllCustomerRows(checkbox) {
            document.querySelectorAll('#customer-table-body .customer-row-check').forEach(cb => { cb.checked = checkbox.checked; });
            updateCopySelectedCustomerState();
        }

        function updateCopySelectedCustomerState() {
            const checked = document.querySelectorAll('#customer-table-body .customer-row-check:checked');
            const btn = document.getElementById('btn-copy-selected-customers');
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

        function copySelectedCustomerRows() {
            const checked = document.querySelectorAll('#customer-table-body .customer-row-check:checked');
            const ids = Array.from(checked).map(cb => cb.closest('tr').dataset.customerId);
            const rows = customers.filter(c => ids.includes(String(c.id))).map(c => [
                c.name, c.phone || '', c.address || '', c.business_type || '', c.price_tier || '',
            ]);
            TableRowTools.copyRowsTSV(
                ['Nama Pelanggan', 'No. Kontak', 'Alamat', 'Jenis Usaha', 'Tingkatan Harga'],
                rows
            ).then(() => showToast(`${rows.length} baris disalin (format TSV).`));
        }

        // ========== Inline row edit ==========

        const customerRowEditor = TableRowTools.createRowEditor({
            fields: [
                { key: 'name', label: 'Nama', type: 'text' },
                { key: 'phone', label: 'No. Kontak', type: 'text' },
                { key: 'address', label: 'Alamat', type: 'text' },
                { key: 'business_type', label: 'Jenis Usaha', type: 'select', options: [
                    { value: 'retail', label: 'Retail' },
                    { value: 'bengkel', label: 'Bengkel' },
                    { value: 'langganan', label: 'Langganan' },
                    { value: 'dealer', label: 'Dealer' },
                ] },
                { key: 'price_tier', label: 'Tingkatan Harga', type: 'select', options: [
                    { value: '1', label: 'Tier 1' },
                    { value: '2', label: 'Tier 2' },
                    { value: '3', label: 'Tier 3' },
                    { value: '4', label: 'Tier 4' },
                ] },
            ],
            getCellEl: (tr, key) => tr.querySelector(`td[data-field="${key}"]`),
            getValue: (record, key) => record[key],
            getActionsEl: (tr) => tr.querySelector('.customer-row-actions'),
            onSave: async (record, changed) => {
                // customers.update requires ALL fields (not "sometimes"); send the full row.
                const payload = {
                    name: changed.name !== undefined ? changed.name : record.name,
                    phone: (changed.phone !== undefined ? changed.phone : record.phone) || null,
                    address: (changed.address !== undefined ? changed.address : record.address) || null,
                    business_type: changed.business_type !== undefined ? changed.business_type : record.business_type,
                    price_tier: parseInt(changed.price_tier !== undefined ? changed.price_tier : record.price_tier),
                };
                const res = await fetch(`${API_BASE}/${record.id}`, {
                    method: 'PUT',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                        'Accept': 'application/json',
                    },
                    body: JSON.stringify(payload),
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
            onSaved: (tr, saved) => {
                const idx = customers.findIndex(c => c.id == saved.id);
                if (idx !== -1) customers[idx] = saved;
                renderCustomerTable();
                showToast('Perubahan tersimpan.');
            },
            onError: (err) => {
                showToast(err.message || 'Gagal menyimpan perubahan.', 'error');
            },
        });

        function quickEditCustomerRow(id) {
            const record = customers.find(c => c.id == id);
            if (!record) return;
            const tr = document.querySelector(`#customer-table-body tr[data-customer-id="${id}"]`);
            if (!tr) return;
            customerRowEditor.enterEditMode(tr, record);
        }

        function highlightRow(activeTr) {
            document.querySelectorAll('#customer-table-body tr').forEach(tr => {
                tr.classList.remove('bg-emerald-50/50');
            });
            activeTr.classList.add('bg-emerald-50/50');
        }

        // ========== Helpers ==========

        function resetForm() {
            document.getElementById('cust-id').value = '';
            document.getElementById('cust-name').value = '';
            document.getElementById('cust-phone').value = '';
            document.getElementById('cust-address').value = '';
            document.getElementById('cust-business-type').value = 'retail';
            document.getElementById('cust-tier').value = '1';
            document.getElementById('form-title').textContent = 'Pendaftaran Pelanggan Baru';
            document.getElementById('btn-submit').textContent = 'Simpan Pelanggan';
            document.getElementById('btn-submit').classList.remove('bg-amber-600', 'hover:bg-amber-700');
            document.getElementById('btn-submit').classList.add('bg-[#006341]', 'hover:bg-[#005034]');
        }

        function resetHistoryPanel() {
            document.getElementById('history-details').innerHTML = `
                <div class="p-4 bg-slate-50 rounded-2xl text-center text-slate-400 font-medium">
                    Pilih salah satu pelanggan di daftar untuk melihat riwayat belanjanya.
                </div>
            `;
        }

        function autoTierFromType() {
            const type = document.getElementById('cust-business-type').value;
            const tierMap = { retail: 1, bengkel: 2, langganan: 3, dealer: 4 };
            document.getElementById('cust-tier').value = tierMap[type] || 1;
        }

        function debounceSearch() {
            clearTimeout(searchTimeout);
            searchTimeout = setTimeout(() => {
                loadCustomers(document.getElementById('search-input').value);
            }, 300);
        }

        function formatRp(val) {
            return new Intl.NumberFormat('id-ID', {
                style: 'currency', currency: 'IDR', minimumFractionDigits: 0
            }).format(val).replace(/,00$/, '').replace('IDR', 'Rp');
        }
    </script>
    @include('partials.footer-scripts')
</body>
</html>
