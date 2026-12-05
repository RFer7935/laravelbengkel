@include('partials.head', ['title' => 'Laporan Keuangan - Bengkel Pro'])
<body class="h-full bg-slate-50 flex overflow-hidden">

    <!-- LEFT SIDEBAR -->
    @include('partials.sidebar-universal', ['active' => 'financial-statements'])

    <!-- MAIN CONTENT AREA -->
    <main class="flex-1 flex flex-col min-w-0 overflow-y-auto">
        <!-- Top Bar Header -->
        @include('partials.header-admin')

        <!-- Content Body -->
        <div class="p-8 space-y-8">
            <!-- Page Title -->
            <div class="shrink-0 flex justify-between items-center">
                <div>
                    <h2 class="text-2xl font-extrabold text-slate-800 tracking-tight">Laporan Keuangan — disusun dari jurnal (SAK EP)</h2>
                    <p class="text-slate-500 text-sm mt-1">Laporan berdasarkan PSAK 201: Neraca, Laba Rugi, Perubahan Ekuitas, dan Arus Kas — semuanya tercatat dari jurnal akuntansi.</p>
                </div>
                <!-- Balanced Warning -->
                <div id="balanced-warning" class="hidden shrink-0 bg-rose-50 border border-rose-200 rounded-xl px-4 py-2 text-sm text-rose-800 font-semibold">
                    ⚠️ Neraca tidak seimbang — periksa jurnal.
                </div>
            </div>

            <!-- Date Filter -->
            <div class="shrink-0 bg-white border border-slate-100 rounded-3xl p-5 shadow-sm flex flex-col sm:flex-row gap-4 items-center justify-between">
                <div class="flex flex-wrap items-center gap-3">
                    <label class="flex items-center gap-2 text-xs font-semibold text-slate-600">
                        <span>Dari:</span>
                        <input type="date" id="fs-from" class="max-lg:min-h-8 bg-slate-50 border border-slate-200 rounded-xl px-3 py-1.5 text-xs focus:outline-none focus:border-emerald-600">
                    </label>
                    <label class="flex items-center gap-2 text-xs font-semibold text-slate-600">
                        <span>Sampai:</span>
                        <input type="date" id="fs-to" class="max-lg:min-h-8 bg-slate-50 border border-slate-200 rounded-xl px-3 py-1.5 text-xs focus:outline-none focus:border-emerald-600">
                    </label>
                    <label class="flex items-center gap-2 text-xs font-semibold text-slate-600">
                        <span>Entitas:</span>
                        <select id="fs-entity" data-searchable onchange="loadActiveTab()" class="max-lg:min-h-8 bg-slate-50 border border-slate-200 rounded-xl px-3 py-1.5 text-xs focus:outline-none focus:border-emerald-600">
                            <option value="">Konsolidasi</option>
                        </select>
                    </label>
                    <button type="button" onclick="loadActiveTab()" class="bg-emerald-600 text-white px-4 py-1.5 max-lg:min-h-8 rounded-xl text-xs font-bold hover:bg-emerald-700 transition-all">Terapkan</button>
                    <span id="fs-period-text" class="text-xs text-slate-400 font-medium"></span>
                </div>
            </div>

            <!-- Tab Buttons -->
            <div class="shrink-0 flex border-b border-slate-200 gap-6 text-sm font-bold text-slate-400 flex-wrap gap-y-1 whitespace-nowrap">
                <button onclick="switchTab('balance-sheet')" id="tab-btn-balance-sheet" class="pb-3 border-b-2 border-emerald-600 text-emerald-800 focus:outline-none transition-all">1. Neraca</button>
                <button onclick="switchTab('income-statement')" id="tab-btn-income-statement" class="pb-3 border-b-2 border-transparent hover:text-slate-600 focus:outline-none transition-all">2. Laba Rugi</button>
                <button onclick="switchTab('equity-changes')" id="tab-btn-equity-changes" class="pb-3 border-b-2 border-transparent hover:text-slate-600 focus:outline-none transition-all">3. Perubahan Ekuitas</button>
                <button onclick="switchTab('cash-flow')" id="tab-btn-cash-flow" class="pb-3 border-b-2 border-transparent hover:text-slate-600 focus:outline-none transition-all">4. Arus Kas</button>
            </div>

            <!-- TAB 1: NERACA -->
            <div id="tab-content-balance-sheet" class="space-y-6">
                <!-- Balance Summary Cards -->
                <div class="shrink-0 grid grid-cols-1 lg:grid-cols-2 gap-6">
                    <div class="bg-white border border-slate-100 rounded-3xl p-6 shadow-sm">
                        <h3 class="text-xs font-bold text-slate-400 uppercase tracking-wider mb-4">Aset</h3>
                        <div class="space-y-3">
                            <div class="flex justify-between items-center">
                                <span class="text-slate-600">Lancar</span>
                                <span id="bs-assets-current" class="font-bold text-slate-800">Rp 0</span>
                            </div>
                            <div id="bs-assets-current-detail" class="ml-4 space-y-1"></div>
                            <div class="flex justify-between items-center">
                                <span class="text-slate-600">Tidak Lancar</span>
                                <span id="bs-assets-non-current" class="font-bold text-slate-800">Rp 0</span>
                            </div>
                            <div class="border-t border-slate-100 pt-3 flex justify-between items-center">
                                <span class="font-bold text-slate-850">Total Aset</span>
                                <span id="bs-assets-total" class="font-extrabold text-emerald-800">Rp 0</span>
                            </div>
                        </div>
                    </div>

                    <div class="bg-white border border-slate-100 rounded-3xl p-6 shadow-sm">
                        <h3 class="text-xs font-bold text-slate-400 uppercase tracking-wider mb-4">Ekuitas & Kewajiban</h3>
                        <div class="space-y-3">
                            <div class="flex justify-between items-center">
                                <span class="text-slate-600">Kewajiban Lancar</span>
                                <span id="bs-liabilities-current" class="font-bold text-slate-800">Rp 0</span>
                            </div>
                            <div id="bs-liabilities-current-detail" class="ml-4 space-y-1"></div>
                            <div class="flex justify-between items-center">
                                <span class="text-slate-600">Kewajiban Tidak Lancar</span>
                                <span id="bs-liabilities-non-current" class="font-bold text-slate-800">Rp 0</span>
                            </div>
                            <div class="flex justify-between items-center">
                                <span class="text-slate-600">Ekuitas</span>
                                <span id="bs-equity-total" class="font-bold text-slate-800">Rp 0</span>
                            </div>
                            <div id="bs-equity-detail" class="ml-4 space-y-1"></div>
                            <div class="flex justify-between items-center text-xs text-slate-500">
                                <span>Laba Tahun Berjalan</span>
                                <span id="bs-laba-tahun-berjalan" class="font-bold">Rp 0</span>
                            </div>
                            <div class="border-t border-slate-100 pt-3 flex justify-between items-center">
                                <span class="font-bold text-slate-850">Total Ekuitas + Kewajiban</span>
                                <span id="bs-liabilities-equity-total" class="font-extrabold text-rose-800">Rp 0</span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Balance Check -->
                <div id="bs-balance-check" class="shrink-0 bg-white border border-slate-100 rounded-3xl p-5 shadow-sm">
                    <div class="flex justify-between items-center">
                        <div>
                            <span class="text-xs font-bold text-slate-400 uppercase">Pemeriksaan Keseimbangan</span>
                            <div class="text-sm text-slate-600 mt-1">Total Aset harus = Total Kewajiban + Ekuitas</div>
                        </div>
                        <div id="bs-balanced-status" class="text-sm font-bold text-emerald-600">✓ Seimbang</div>
                    </div>
                </div>
            </div>

            <!-- TAB 2: LABA RUGI -->
            <div id="tab-content-income-statement" class="hidden space-y-6">
                <div class="shrink-0 bg-white border border-slate-100 rounded-3xl shadow-sm overflow-hidden">
                    <div class="p-6 border-b border-slate-100">
                        <h3 class="text-sm font-bold text-slate-800 uppercase tracking-wider">Laporan Laba Rugi PSAK 201</h3>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-sm text-slate-600">
                            <thead>
                                <tr class="bg-slate-50 border-b border-slate-100 text-[10px] font-bold text-slate-400 tracking-wider uppercase">
                                    <th class="px-6 py-4">Komponen</th>
                                    <th class="px-6 py-4 text-right">Nilai</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 font-medium">
                                <tr>
                                    <td class="px-6 py-4">Pendapatan</td>
                                    <td class="px-6 py-4 text-right" id="is-pendapatan">Rp 0</td>
                                </tr>
                                <tr class="text-xs text-slate-400">
                                    <td class="px-6 py-4">Potongan Jual (4-1500)</td>
                                    <td class="px-6 py-4 text-right" id="is-potongan-jual">-Rp 0</td>
                                </tr>
                                <tr class="text-xs text-slate-400">
                                    <td class="px-6 py-4">Retur Jual (4-1600)</td>
                                    <td class="px-6 py-4 text-right" id="is-retur-jual">-Rp 0</td>
                                </tr>
                                <tr class="bg-slate-50/50">
                                    <td class="px-6 py-4 font-bold text-slate-800">Pendapatan Bersih</td>
                                    <td class="px-6 py-4 text-right font-bold" id="is-pendapatan-bersih">Rp 0</td>
                                </tr>
                                <tr>
                                    <td class="px-6 py-4">Beban Pokok Penjualan</td>
                                    <td class="px-6 py-4 text-right text-rose-600" id="is-hpp">-Rp 0</td>
                                </tr>
                                <tr class="bg-emerald-50/20">
                                    <td class="px-6 py-4 font-extrabold text-emerald-800">Laba Kotor</td>
                                    <td class="px-6 py-4 text-right font-extrabold text-emerald-800" id="is-laba-bruto">Rp 0</td>
                                </tr>
                                <tr>
                                    <td class="px-6 py-4">Beban Usaha</td>
                                    <td class="px-6 py-4 text-right text-rose-600" id="is-beban-usaha">-Rp 0</td>
                                </tr>
                                <tr class="bg-slate-50/50">
                                    <td class="px-6 py-4 font-bold text-slate-800">Laba Usaha</td>
                                    <td class="px-6 py-4 text-right font-bold" id="is-laba-usaha">Rp 0</td>
                                </tr>
                                <tr class="text-xs text-slate-400">
                                    <td class="px-6 py-4">Pendapatan Lain</td>
                                    <td class="px-6 py-4 text-right" id="is-pendapatan-lain">Rp 0</td>
                                </tr>
                                <tr class="text-xs text-slate-400">
                                    <td class="px-6 py-4">Beban Lain</td>
                                    <td class="px-6 py-4 text-right text-rose-600" id="is-beban-lain">-Rp 0</td>
                                </tr>
                                <tr>
                                    <td class="px-6 py-4">Laba Sebelum Pajak</td>
                                    <td class="px-6 py-4 text-right font-bold text-slate-800" id="is-laba-sebelum-pajak">Rp 0</td>
                                </tr>
                                <tr class="bg-emerald-50">
                                    <td class="px-6 py-4 font-black text-emerald-900">Laba Periode Berjalan</td>
                                    <td class="px-6 py-4 text-right font-black text-emerald-950 text-base" id="is-laba-periode">Rp 0</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- TAB 3: PERUBAHAN EKUITAS -->
            <div id="tab-content-equity-changes" class="hidden space-y-6">
                <div class="shrink-0 bg-white border border-slate-100 rounded-3xl shadow-sm overflow-hidden">
                    <div class="p-6 border-b border-slate-100">
                        <h3 class="text-sm font-bold text-slate-800 uppercase tracking-wider">Laporan Perubahan Ekuitas</h3>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-sm text-slate-600">
                            <thead>
                                <tr class="bg-slate-50 border-b border-slate-100 text-[10px] font-bold text-slate-400 tracking-wider uppercase">
                                    <th class="px-6 py-4">Komponen</th>
                                    <th class="px-6 py-4 text-right">Nilai</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 font-medium">
                                <tr>
                                    <td class="px-6 py-4">Ekuitas Awal</td>
                                    <td class="px-6 py-4 text-right" id="eq-opening">Rp 0</td>
                                </tr>
                                <tr>
                                    <td class="px-6 py-4">Laba Periode</td>
                                    <td class="px-6 py-4 text-right text-emerald-700" id="eq-laba-periode">Rp 0</td>
                                </tr>
                                <tr>
                                    <td class="px-6 py-4">Pergerakan Lain (3-xxxx)</td>
                                    <td class="px-6 py-4 text-right" id="eq-other-movements">Rp 0</td>
                                </tr>
                                <tr class="bg-emerald-50">
                                    <td class="px-6 py-4 font-black text-emerald-900">Ekuitas Akhir</td>
                                    <td class="px-6 py-4 text-right font-black text-emerald-950 text-base" id="eq-closing">Rp 0</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- TAB 4: ARUS KAS -->
            <div id="tab-content-cash-flow" class="hidden space-y-6">
                <div class="shrink-0 bg-white border border-slate-100 rounded-3xl shadow-sm overflow-hidden">
                    <div class="p-6 border-b border-slate-100">
                        <h3 class="text-sm font-bold text-slate-800 uppercase tracking-wider">Laporan Arus Kas — Metode Langsung</h3>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-sm text-slate-600">
                            <thead>
                                <tr class="bg-slate-50 border-b border-slate-100 text-[10px] font-bold text-slate-400 tracking-wider uppercase">
                                    <th class="px-6 py-4">Aktivitas</th>
                                    <th class="px-6 py-4 text-right">Jumlah</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 font-medium">
                                <tr>
                                    <td class="px-6 py-4 font-bold text-slate-800">Kas Awal</td>
                                    <td class="px-6 py-4 text-right" id="cf-opening">Rp 0</td>
                                </tr>
                                <tr>
                                    <td class="px-6 py-4 font-bold text-slate-800">Arus dari Aktivitas Operasi</td>
                                    <td class="px-6 py-4 text-right" id="cf-operating">Rp 0</td>
                                </tr>
                                <tr>
                                    <td class="px-6 py-4 font-bold text-slate-800">Arus dari Investasi</td>
                                    <td class="px-6 py-4 text-right" id="cf-investing">Rp 0</td>
                                </tr>
                                <tr>
                                    <td class="px-6 py-4 font-bold text-slate-800">Arus dari Pendanaan</td>
                                    <td class="px-6 py-4 text-right" id="cf-financing">Rp 0</td>
                                </tr>
                                <tr class="bg-slate-50/50">
                                    <td class="px-6 py-4 font-bold text-slate-800">Netto Arus Kas</td>
                                    <td class="px-6 py-4 text-right font-bold" id="cf-net">Rp 0</td>
                                </tr>
                                <tr class="bg-emerald-50">
                                    <td class="px-6 py-4 font-black text-emerald-900">Kas Akhir</td>
                                    <td class="px-6 py-4 text-right font-black text-emerald-950 text-base" id="cf-closing">Rp 0</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </main>

    <script src="{{ asset('js/inline-table-tools.js') }}?v={{ filemtime(public_path('js/inline-table-tools.js')) }}"></script>
    <script>
        let currentTab = "balance-sheet";

        function formatRp(val) {
            const n = parseFloat(val) || 0;
            return new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', minimumFractionDigits: 0 }).format(n).replace(/,00$/, '').replace('IDR', 'Rp');
        }

        function formatRpn(val, prefix = '') {
            const n = parseFloat(val) || 0;
            if (n < 0) return '-' + formatRp(Math.abs(n));
            return formatRp(n);
        }

        function switchTab(tabName) {
            currentTab = tabName;
            ['balance-sheet','income-statement','equity-changes','cash-flow'].forEach(t => {
                const content = document.getElementById(`tab-content-${t}`);
                const btn = document.getElementById(`tab-btn-${t}`);
                if (content) content.classList.add('hidden');
                if (btn) btn.className = 'pb-3 border-b-2 border-transparent hover:text-slate-600 focus:outline-none transition-all';
            });
            document.getElementById(`tab-content-${tabName}`).classList.remove('hidden');
            document.getElementById(`tab-btn-${tabName}`).className = 'pb-3 border-b-2 border-emerald-600 text-emerald-800 focus:outline-none transition-all font-bold';
            loadActiveTab();
        }

        async function loadActiveTab() {
            const params = new URLSearchParams();
            const from = document.getElementById('fs-from')?.value;
            const to = document.getElementById('fs-to')?.value;
            if (from) params.append('from', from);
            if (to) params.append('to', to);
            const entity = document.getElementById('fs-entity')?.value;
            if (entity) params.append('entity_id', entity);
            const p = params.toString();

            if (currentTab === 'balance-sheet') await loadBalanceSheet(p);
            if (currentTab === 'income-statement') await loadIncomeStatement(p);
            if (currentTab === 'equity-changes') await loadEquityChanges(p);
            if (currentTab === 'cash-flow') await loadCashFlow(p);
        }

        function renderDetailLines(items, containerId, isCurrent) {
            const container = document.getElementById(containerId);
            if (!container) return;
            container.innerHTML = '';
            const list = isCurrent !== undefined
                ? items.filter(i => i.is_current === isCurrent)
                : items;
            list.forEach(item => {
                const row = document.createElement('div');
                row.className = 'flex justify-between items-center';

                const nameSpan = document.createElement('span');
                nameSpan.className = 'text-xs text-slate-500';
                nameSpan.textContent = item.code + ' ' + item.name;

                const amountSpan = document.createElement('span');
                amountSpan.className = 'text-xs font-medium';
                if (item.balance < 0) {
                    amountSpan.classList.add('text-rose-600');
                    amountSpan.textContent = '-' + formatRp(Math.abs(item.balance));
                } else {
                    amountSpan.classList.add('text-slate-700');
                    amountSpan.textContent = formatRp(item.balance);
                }

                row.appendChild(nameSpan);
                row.appendChild(amountSpan);
                container.appendChild(row);
            });
        }

        async function loadBalanceSheet(params) {
            try {
                const res = await fetch('/api/financial-statements/balance-sheet?' + params);
                if (!res.ok) throw new Error('HTTP ' + res.status);
                const d = await res.json();

                document.getElementById('bs-assets-current').innerText = formatRp(d.assets_current);
                document.getElementById('bs-assets-non-current').innerText = formatRp(d.assets_non_current);
                document.getElementById('bs-assets-total').innerText = formatRp(d.total_assets);
                document.getElementById('bs-liabilities-current').innerText = formatRp(d.liabilities_current);
                document.getElementById('bs-liabilities-non-current').innerText = formatRp(d.liabilities_non_current);
                document.getElementById('bs-equity-total').innerText = formatRp(d.equity_total);
                document.getElementById('bs-laba-tahun-berjalan').innerText = formatRp(d.laba_tahun_berjalan);
                document.getElementById('bs-liabilities-equity-total').innerText = formatRp(d.total_liabilities + d.total_equity);

                renderDetailLines(d.assets_detail || [], 'bs-assets-current-detail', true);
                renderDetailLines(d.liabilities_detail || [], 'bs-liabilities-current-detail', true);
                renderDetailLines(d.equity_detail || [], 'bs-equity-detail');

                const warn = document.getElementById('balanced-warning');
                const status = document.getElementById('bs-balanced-status');
                if (d.balanced) {
                    warn.classList.add('hidden');
                    status.textContent = '✓ Seimbang';
                    status.className = 'text-sm font-bold text-emerald-600';
                } else {
                    warn.classList.remove('hidden');
                    status.textContent = '✗ Tidak seimbang';
                    status.className = 'text-sm font-bold text-rose-600';
                }
            } catch (e) {
                console.error('Balance sheet load fail:', e);
            }
        }

        async function loadIncomeStatement(params) {
            try {
                const res = await fetch('/api/financial-statements/income-statement?' + params);
                if (!res.ok) throw new Error('HTTP ' + res.status);
                const d = await res.json();

                document.getElementById('is-pendapatan').innerText = formatRp(d.pendapatan);
                document.getElementById('is-potongan-jual').innerText = '-' + formatRp(d.potongan_jual);
                document.getElementById('is-retur-jual').innerText = '-' + formatRp(d.retur_jual);
                document.getElementById('is-pendapatan-bersih').innerText = formatRp(d.pendapatan_bersih);
                document.getElementById('is-hpp').innerText = '-' + formatRp(d.hpp);
                document.getElementById('is-laba-bruto').innerText = formatRp(d.laba_bruto);
                document.getElementById('is-beban-usaha').innerText = '-' + formatRp(d.beban_usaha);
                document.getElementById('is-laba-usaha').innerText = formatRp(d.laba_usaha);
                document.getElementById('is-pendapatan-lain').innerText = formatRp(d.pendapatan_lain);
                document.getElementById('is-beban-lain').innerText = '-' + formatRp(d.beban_lain);
                document.getElementById('is-laba-sebelum-pajak').innerText = formatRp(d.laba_sebelum_pajak);
                document.getElementById('is-laba-periode').innerText = formatRp(d.laba_periode_berjalan);
            } catch (e) {
                console.error('Income statement load fail:', e);
            }
        }

        async function loadEquityChanges(params) {
            try {
                const res = await fetch('/api/financial-statements/equity-changes?' + params);
                if (!res.ok) throw new Error('HTTP ' + res.status);
                const d = await res.json();

                document.getElementById('eq-opening').innerText = formatRp(d.equity_opening);
                document.getElementById('eq-laba-periode').innerText = formatRp(d.laba_periode);
                document.getElementById('eq-other-movements').innerText = formatRp(d.other_movements);
                document.getElementById('eq-closing').innerText = formatRp(d.equity_closing);
            } catch (e) {
                console.error('Equity changes load fail:', e);
            }
        }

        async function loadCashFlow(params) {
            try {
                const res = await fetch('/api/financial-statements/cash-flow?' + params);
                if (!res.ok) throw new Error('HTTP ' + res.status);
                const d = await res.json();

                document.getElementById('cf-opening').innerText = formatRp(d.opening_cash);
                document.getElementById('cf-operating').innerText = formatRp(d.operating);
                document.getElementById('cf-investing').innerText = formatRp(d.investing);
                document.getElementById('cf-financing').innerText = formatRp(d.financing);
                document.getElementById('cf-net').innerText = formatRp(d.net_cash);
                document.getElementById('cf-closing').innerText = formatRp(d.closing_cash);
            } catch (e) {
                console.error('Cash flow load fail:', e);
            }
        }

        document.addEventListener('DOMContentLoaded', () => {
            const now = new Date();
            const dateEl = document.querySelector('.header-date-text');
            if (dateEl) dateEl.innerText = now.toLocaleDateString('id-ID', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' });

            // Set default date range (Asia/Jakarta timezone)
            const today = new Date(new Date().toLocaleString("en-US", {timeZone:"Asia/Jakarta"}));
            const firstDay = new Date(today.getFullYear(), 0, 1);
            // C32: Format as YYYY-MM-DD (local date, not UTC)
            const p = (d) => d.getFullYear() + '-' + String(d.getMonth()+1).padStart(2,'0') + '-' + String(d.getDate()).padStart(2,'0');
            document.getElementById('fs-from').value = p(firstDay);
            document.getElementById('fs-to').value = p(today);

            loadEntityOptions();
            loadActiveTab();
        });

        // K95c: pilihan entitas pembukuan (pemilik, ABC, saldo awal); kosong = konsolidasi.
        async function loadEntityOptions() {
            try {
                const res = await fetch('/api/entities/bookable', { headers: { 'Accept': 'application/json' } });
                if (!res.ok) return;
                const sel = document.getElementById('fs-entity');
                (await res.json()).forEach(e => {
                    const o = document.createElement('option');
                    o.value = e.id;
                    o.textContent = e.name;
                    sel.appendChild(o);
                });
            } catch (e) {
                console.error('Entity options load fail:', e);
            }
        }
    </script>
@include('partials.footer-scripts')
</body>
</html>
