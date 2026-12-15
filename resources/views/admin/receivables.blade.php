@include('partials.head', ['title' => 'Piutang Pelanggan - Bengkel Pro'])
<body class="h-full bg-slate-50 flex overflow-hidden">

    <!-- LEFT SIDEBAR -->
    @include('partials.sidebar-universal', ['active' => 'penanggulangan'])

    <!-- MAIN CONTENT AREA -->
    <main class="flex-1 flex flex-col min-w-0 overflow-y-auto">
        <!-- Top Bar Header -->
        @include('partials.header-admin')

        <!-- Content Body -->
        <div class="p-8 space-y-8">
            <!-- Toast message -->
            <div id="toast" class="hidden fixed bottom-5 right-5 z-50 flex items-center gap-3 bg-slate-900 text-white px-5 py-3.5 rounded-2xl shadow-xl transition-all duration-300">
                <span id="toast-dot" class="w-2.5 h-2.5 rounded-full bg-emerald-400"></span>
                <span id="toast-message" class="text-sm font-semibold"></span>
            </div>

            <!-- Page Title -->
            <div class="flex justify-between items-center">
                <div>
                    <h2 class="text-2xl font-extrabold text-slate-800 tracking-tight">Piutang Pelanggan</h2>
                    <p class="text-slate-500 text-sm mt-1">Daftar semua piutang terbuka beserta umur (aging)</p>
                </div>
                <div class="bg-white border border-slate-100 rounded-2xl px-5 py-3 text-center shadow-sm">
                    <span class="text-[10px] text-slate-400 font-bold block uppercase tracking-wider">Piutang Terbuka</span>
                    <span id="total-receivables" class="text-lg font-extrabold text-rose-600 mt-0.5 block">Rp 0</span>
                </div>
            </div>

            <!-- Search & Filters -->
            <div class="bg-white border border-slate-100 rounded-3xl p-6 shadow-sm">
                <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
                    <div>
                        <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Cari Invoice</label>
                        <input type="text" id="search-invoice" placeholder="Nomor invoice..."
                            class="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-slate-800 placeholder-slate-400 text-sm focus:outline-none focus:border-emerald-600 focus:bg-white transition-all">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Cari Pelanggan</label>
                        <input type="text" id="search-customer" placeholder="Nama / No. HP..."
                            class="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-slate-800 placeholder-slate-400 text-sm focus:outline-none focus:border-emerald-600 focus:bg-white transition-all">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Metode</label>
                        <select id="filter-method" onchange="loadAdminReceivables()"
                            class="w-full px-4 py-2.5 bg-white border border-slate-200 rounded-xl text-slate-700 text-sm focus:outline-none focus:border-emerald-600 transition-all">
                            <option value="">Semua</option>
                            <option value="kredit">Kartu Kredit</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Status</label>
                        <select id="filter-status" onchange="loadAdminReceivables()"
                            class="w-full px-4 py-2.5 bg-white border border-slate-200 rounded-xl text-slate-700 text-sm focus:outline-none focus:border-emerald-600 transition-all">
                            <option value="">Semua</option>
                            <option value="hutang">Hutang</option>
                            <option value="dp">DP</option>
                            <option value="pending">Pending</option>
                        </select>
                    </div>
                </div>
            </div>

            <!-- Receivables Table -->
            <div class="bg-white border border-slate-100 rounded-3xl shadow-sm overflow-hidden">
                <div class="p-6 border-b border-slate-100">
                    <h3 class="text-lg font-bold text-slate-800">Semua Piutang Terbuka</h3>
                    <p class="text-sm text-slate-500 mt-1">Klik "Bayar" untuk pelunasan piutang, "Settlement" untuk kartu kredit</p>
                </div>
                <div class="overflow-x-auto">
                    <table data-paginate class="w-full text-sm">
                        <thead class="bg-slate-50 border-b border-slate-100">
                            <tr>
                                <th class="text-left px-4 py-3 font-semibold text-slate-700">Invoice</th>
                                <th class="text-left px-4 py-3 font-semibold text-slate-700">Pelanggan</th>
                                <th class="text-right px-4 py-3 font-semibold text-slate-700">Total</th>
                                <th class="text-right px-4 py-3 font-semibold text-slate-700">DP</th>
                                <th class="text-right px-4 py-3 font-semibold text-slate-700">Piutang</th>
                                <th class="text-right px-4 py-3 font-semibold text-slate-700">Outstanding</th>
                                <th class="text-center px-4 py-3 font-semibold text-slate-700">Umur</th>
                                <th class="text-center px-4 py-3 font-semibold text-slate-700">Metode</th>
                                <th class="text-center px-4 py-3 font-semibold text-slate-700">Aksi</th>
                            </tr>
                        </thead>
                        <tbody id="receivables-table-body" class="divide-y divide-slate-100">
                            <!-- Loaded dynamically -->
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Payment Modal -->
        <div id="payment-modal" class="hidden fixed inset-0 bg-black/50 flex items-center justify-center z-50">
            <div class="bg-white rounded-2xl p-6 w-full max-w-md mx-4 max-h-[calc(100dvh-2rem)] overflow-y-auto">
                <h3 class="text-lg font-bold text-slate-800 mb-4" id="modal-title">Bayar Piutang</h3>
                <div id="modal-content" class="space-y-4">
                </div>
                <div class="flex justify-end gap-3 mt-6">
                    <button type="button" onclick="closePaymentModal()" class="px-4 py-2 text-sm font-semibold text-slate-600 bg-slate-50 rounded-xl hover:bg-slate-100 transition-all">Batal</button>
                    <button type="button" onclick="processPayment()" class="px-4 py-2 text-sm font-semibold text-white bg-[#005D3F] rounded-xl hover:bg-[#004A32] transition-all">Bayar</button>
                </div>
            </div>
        </div>

        <!-- Card Settlement Modal -->
        <div id="card-settlement-modal" class="hidden fixed inset-0 bg-black/50 flex items-center justify-center z-50">
            <div class="bg-white rounded-2xl p-6 w-full max-w-md mx-4 max-h-[calc(100dvh-2rem)] overflow-y-auto">
                <h3 class="text-lg font-bold text-slate-800 mb-4" id="card-modal-title">Settlement Kartu Kredit</h3>
                <div id="card-modal-content" class="space-y-4">
                </div>
                <div class="flex justify-end gap-3 mt-6">
                    <button type="button" onclick="closeCardModal()" class="px-4 py-2 text-sm font-semibold text-slate-600 bg-slate-50 rounded-xl hover:bg-slate-100 transition-all">Batal</button>
                    <button type="button" onclick="processCardSettlement()" class="px-4 py-2 text-sm font-semibold text-white bg-[#005D3F] rounded-xl hover:bg-[#004A32] transition-all">Settlement</button>
                </div>
            </div>
        </div>
    </main>

    <script>
        let receivables = [];
        let activeSale = null;
        let selectedAccount = '1-1110';

        const ACCOUNT_OPTIONS = [
            { code: '1-1110', name: 'Kas Kecil' },
            { code: '1-1120', name: 'Bank BCA' },
            { code: '1-1121', name: 'Bank Mandiri' },
            { code: '1-1122', name: 'Bank BRI' },
            { code: '1-1130', name: 'Bank BNI' },
        ];

        function loadAdminReceivables() {
            const params = new URLSearchParams();
            const invoice = document.getElementById('search-invoice').value.trim();
            const customer = document.getElementById('search-customer').value.trim();
            const method = document.getElementById('filter-method').value;
            const status = document.getElementById('filter-status').value;

            if (invoice) params.set('invoice', invoice);
            if (customer) params.set('customer', customer);
            if (method) params.set('method', method);
            if (status) params.set('bon_status', status);
            if (params.toString()) params.set('_', Date.now());

            fetch(`/api/customer-payments?${params.toString()}`)
                .then(r => r.json())
                .then(data => {
                    receivables = data.data || [];
                    renderAdminReceivables();
                })
                .catch(() => {
                    document.getElementById('receivables-table-body').innerHTML = '<tr><td colspan="9" class="text-center py-8 text-rose-500">Gagal memuat data</td></tr>';
                });
        }

        function renderAdminReceivables() {
            const tbody = document.getElementById('receivables-table-body');
            const totalsSpan = document.getElementById('total-receivables');

            if (!receivables || receivables.length === 0) {
                tbody.innerHTML = '<tr><td colspan="9" class="text-center py-8 text-slate-500">Tidak ada piutang terbuka</td></tr>';
                totalsSpan.textContent = 'Rp 0';
                return;
            }

            let totalReceivables = 0;

            tbody.innerHTML = receivables.map(r => {
                totalReceivables += parseFloat(r.outstanding || 0);
                const ageDays = Math.floor(r.age_days || 0);
                const ageText = ageDays === 0 ? 'hari ini' : ageDays + ' hari';
                const ageClass = ageDays > 30 ? 'text-rose-600 font-bold' : (ageDays > 7 ? 'text-amber-600' : 'text-emerald-600');
                const arOutstanding = parseFloat(r.ar_outstanding || 0);
                const cardOutstanding = parseFloat(r.card_outstanding || 0);
                const showPay = arOutstanding > 0;
                const showSettlement = cardOutstanding > 0;
                const cardLabel = showSettlement ? '<span class="text-xs bg-blue-50 text-blue-700 px-1.5 py-0.5 rounded">Kartu: Rp' + formatRp(cardOutstanding) + '</span>' : '';
                return `
                <tr class="hover:bg-slate-50">
                    <td class="px-4 py-3 font-medium text-slate-800">${r.invoice_number}${(r.has_returns ? '<span class="ml-1 px-1.5 py-0.5 rounded bg-amber-100 text-amber-700 text-[10px] font-bold">Ada retur</span>' : '')}${(r.return_notes || []).map(n => '<span class="block text-[11px] font-normal text-amber-700">' + String(n.text).replace(/&/g, '&amp;').replace(/</g, '&lt;') + '</span>').join('')}</td>
                    <td class="px-4 py-3">${r.customer_name}<span class="block text-xs text-slate-500">${r.customer_phone || ''}</span></td>
                    <td class="px-4 py-3 text-right">Rp${formatRp(r.grand_total)}</td>
                    <td class="px-4 py-3 text-right">Rp${formatRp(r.down_payment)}</td>
                    <td class="px-4 py-3 text-right">Rp${formatRp(r.receivable)}</td>
                    <td class="px-4 py-3 text-right font-bold">Rp${formatRp(r.outstanding)}</td>
                    <td class="px-4 py-3 text-center"><span class="px-2 py-1 rounded bg-slate-100 text-xs ${ageClass}">${ageText}</span> ${cardLabel}</td>
                    <td class="px-4 py-3 text-center">${r.payment_method}</td>
                    <td class="px-4 py-3">
                        <div class="flex gap-1 justify-center">
                            ${showPay ? `<button onclick="openPaymentModal(${r.sale_id}, '${r.invoice_number}', ${r.ar_outstanding})"
                                class="px-2.5 py-1 text-xs font-semibold text-emerald-700 bg-emerald-50 rounded-lg hover:bg-emerald-100">
                                Bayar
                            </button>` : ''}
                            ${showSettlement ? `<button onclick="openCardModal(${r.sale_id}, '${r.invoice_number}', ${r.card_outstanding})"
                                class="px-2.5 py-1 text-xs font-semibold text-blue-700 bg-blue-50 rounded-lg hover:bg-blue-100">
                                Settlement
                            </button>` : ''}
                        </div>
                    </td>
                </tr>`;
            }).join('');

            totalsSpan.textContent = 'Rp' + formatRp(totalReceivables);
        }

        function openPaymentModal(saleId, invoice, outstanding) {
            activeSale = saleId;
            document.getElementById('modal-title').textContent = 'Bayar Piutang - ' + invoice;
            document.getElementById('payment-modal').classList.remove('hidden');

            const inputs = `
                <div>
                    <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Jumlah Bayar</label>
                    <input type="number" data-rupiah id="payment-amount" value="${outstanding}" min="1" max="${outstanding}" step="1"
                        class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-slate-800 text-sm focus:outline-none focus:border-emerald-600 focus:bg-white">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Akun Kas/Bank</label>
                    <select id="payment-account" data-searchable onchange="selectedAccount = this.value" class="w-full px-3 py-2 bg-white border border-slate-200 rounded-xl text-slate-700 text-sm focus:outline-none focus:border-emerald-600">
                        ${ACCOUNT_OPTIONS.map(a => `<option value="${a.code}">${a.code} - ${a.name}</option>`).join('')}
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Catatan (Opsional)</label>
                    <input type="text" id="payment-notes" placeholder="Catatan pembayaran..."
                        class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-slate-700 text-sm focus:outline-none focus:border-emerald-600 focus:bg-white">
                </div>
            `;
            document.getElementById('modal-content').innerHTML = inputs;
            selectedAccount = '1-1110';
        }

        function closePaymentModal() {
            document.getElementById('payment-modal').classList.add('hidden');
            document.getElementById('payment-amount').value = '';
            document.getElementById('payment-notes').value = '';
        }

        function processPayment() {
            const amount = parseFloat(document.getElementById('payment-amount').value);
            const notes = document.getElementById('payment-notes').value.trim();
            const accountCode = selectedAccount;

            if (!amount || amount <= 0) {
                showToast('Masukkan jumlah pembayaran');
                return;
            }

            fetch('/api/customer-payments', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    sale_id: activeSale,
                    amount: amount,
                    paid_at: new Date(Date.now() + 7*60*60*1000).toISOString().split('T')[0],
                    account_code: accountCode,
                    notes: notes,
                })
            })
            .then(r => r.json())
            .then(data => {
                if (data.success) {
                    showToast(data.message || 'Pembayaran berhasil', 'success');
                    loadAdminReceivables();
                    closePaymentModal();
                } else {
                    showToast(data.message || 'Gagal: ' + (data.details || 'Error'), 'error');
                }
            })
            .catch(() => showToast('Error jaringan', 'error'));
        }

        function openCardModal(saleId, invoice, outstanding) {
            activeSale = saleId;
            document.getElementById('card-modal-title').textContent = 'Settlement Kartu Kredit - ' + invoice;
            document.getElementById('card-modal-content').innerHTML = `
                <div>
                    <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Jumlah Diterima (Gross)</label>
                    <input type="number" data-rupiah id="card-amount" value="${outstanding}" min="1" step="1"
                        class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-slate-800 text-sm focus:outline-none focus:border-emerald-600 focus:bg-white">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Biaya Admin (Fee)</label>
                    <input type="number" data-rupiah id="card-fee" value="0" min="0" step="1"
                        class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-slate-800 text-sm focus:outline-none focus:border-emerald-600 focus:bg-white">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Rekening Bank Tujuan</label>
                    <select id="card-bank" data-searchable class="w-full px-3 py-2 bg-white border border-slate-200 rounded-xl text-slate-700 text-sm focus:outline-none focus:border-emerald-600">
                        ${ACCOUNT_OPTIONS.map(a => `<option value="${a.code}">${a.code} - ${a.name}</option>`).join('')}
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Catatan (Opsional)</label>
                    <input type="text" id="card-notes" placeholder="Catatan settlement..."
                        class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-slate-700 text-sm focus:outline-none focus:border-emerald-600 focus:bg-white">
                </div>
            `;
            document.getElementById('card-settlement-modal').classList.remove('hidden');
        }

        function closeCardModal() {
            document.getElementById('card-settlement-modal').classList.add('hidden');
        }

        function processCardSettlement() {
            const amount = parseFloat(document.getElementById('card-amount').value);
            const fee = parseFloat(document.getElementById('card-fee').value) || 0;
            const bank = document.getElementById('card-bank').value;
            const notes = document.getElementById('card-notes').value.trim();

            if (!amount || amount <= 0) {
                showToast('Masukkan jumlah settlement');
                return;
            }

            fetch('/api/customer-payments/settle-card', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    sale_id: activeSale,
                    amount_received: amount,
                    bank_account_code: bank,
                    fee_amount: fee,
                    settled_at: new Date(Date.now() + 7*60*60*1000).toISOString().split('T')[0],
                    notes: notes,
                })
            })
            .then(r => r.json())
            .then(data => {
                if (data.success) {
                    showToast(data.message || 'Settlement berhasil', 'success');
                    loadAdminReceivables();
                    closeCardModal();
                } else {
                    showToast(data.message || 'Gagal: ' + (data.details || 'Error'), 'error');
                }
            })
            .catch(() => showToast('Error jaringan', 'error'));
        }

        function showToast(msg, type) {
            const dot = document.getElementById('toast-dot');
            const colors = { error: 'bg-rose-400', success: 'bg-emerald-400', warning: 'bg-amber-400', info: 'bg-sky-400' };
            let cls = colors.info;
            if (type && colors[type]) {
                cls = colors[type];
            } else {
                const lower = String(msg).toLowerCase();
                if (lower.includes('gagal') || lower.includes('error') || lower.includes('salah') || lower.includes('tidak') || lower.includes('melebihi') || lower.includes('habis') || lower.includes('kosong')) {
                    cls = colors.error;
                } else if (lower.includes('berhasil') || lower.includes('sukses') || lower.includes('disimpan') || lower.includes('diperbarui') || lower.includes('ditambahkan') || lower.includes('dihapus') || lower.includes('dibersihkan')) {
                    cls = colors.success;
                } else if (lower.includes('harap') || lower.includes('wajib') || lower.includes('pilih') || lower.includes('minimal') || lower.includes('maksimal') || lower.includes('perhatian') || lower.includes('kurang')) {
                    cls = colors.warning;
                }
            }
            dot.className = 'w-2.5 h-2.5 rounded-full ' + cls;
            document.getElementById('toast-message').textContent = msg;
            document.getElementById('toast').classList.remove('hidden');
            setTimeout(() => document.getElementById('toast').classList.add('hidden'), 3000);
        }

        function formatRp(num) {
            return new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 }).format(num);
        }

        document.addEventListener('DOMContentLoaded', () => {
            loadAdminReceivables();
        });

        document.getElementById('search-invoice').addEventListener('input', debounce(loadAdminReceivables, 500));
        document.getElementById('search-customer').addEventListener('input', debounce(loadAdminReceivables, 500));
        document.getElementById('filter-method').addEventListener('change', loadAdminReceivables);
        document.getElementById('filter-status').addEventListener('change', loadAdminReceivables);

        function debounce(fn, delay) {
            let t;
            return (...args) => { clearTimeout(t); t = setTimeout(() => fn.apply(this, args), delay); };
        }
    </script>
@include('partials.footer-scripts')
</body>
</html>