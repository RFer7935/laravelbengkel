@include('partials.head', ['title' => 'Cek Stok - Bengkel Pro'])

<body class="h-full bg-slate-50 flex overflow-hidden">
    @include('partials.sidebar-universal', ['active' => 'stok'])
    <div class="flex-1 flex flex-col min-w-0 min-h-0">
        @include('partials.header-pegawai', ['title' => 'Cek Stok'])
        <main class="flex-1 overflow-y-auto bg-slate-50 flex items-start min-h-0 relative">
            <!-- Background Blur Decorative Elements -->
            <div class="absolute inset-0 z-0 overflow-hidden pointer-events-none">
                <div class="absolute -top-40 -left-40 w-96 h-96 rounded-full bg-emerald-200/40 blur-3xl"></div>
                <div class="absolute -bottom-40 -right-40 w-[500px] h-[500px] rounded-full bg-indigo-200/30 blur-3xl"></div>
                <div class="absolute top-1/2 left-1/2 -translate-x-1/2 -translate-y-1/2 w-[400px] h-[400px] rounded-full bg-teal-100/20 blur-3xl"></div>
            </div>

            <!-- Main Card -->
            <div class="relative z-10 w-full min-w-0 max-w-6xl mx-3 sm:mx-4 bg-white/95 rounded-[2.5rem] border border-slate-100 shadow-[0_20px_50px_rgba(15,23,42,0.06)] backdrop-blur-md p-4 sm:p-6">
                
                <!-- Title and Actions -->
                <div class="flex flex-wrap items-center justify-between gap-3 mb-6">
                    <div class="min-w-0 flex-1">
                        <h2 class="text-xl sm:text-2xl font-extrabold text-slate-800 tracking-tight mb-1">
                            Cek Stok Produk
                        </h2>
                        <p class="text-sm text-slate-500">Stok tersedia per produk (read-only — tidak ada data HPP yang ditampilkan)</p>
                    </div>

                    <div class="flex items-center gap-3">
                        <input type="text" id="stok-search" placeholder="Cari produk / SKU..."
                               class="hidden w-48 px-3 py-1.5 text-sm border border-slate-200 rounded-lg focus:outline-none focus:ring-1 focus:ring-emerald-500 focus:border-emerald-500 bg-slate-50">
                        <button type="button" id="refresh-stok"
                        class="shrink-0 p-2.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-600 transition-colors"
                        title="Refresh data">
                        <svg xmlns="http://www.w3.org/2000/svg" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2L20 10V6a4 4 0 00-4-4H5a4 4 0 00-4 4v4h4.416a2 2 0 011.977 1.357l1.85 4.624a3 3 0 001.496 1.857l1.388.56a2 2 0 001.94 0l.56-.23a2 2 0 011.94 0l.56.23a3 3 0 001.496-1.857l1.85-4.624A2 2 0 0015.582 9H20a4 4 0 004-4V4a4 4 0 00-4-4H9a4 4 0 00-4 4v5h4.416" />
                     </svg>
                 </button>
                 </div>
                 </div>

                <!-- Loading State -->
                <div id="loading-state" class="text-center py-12">
                    <div class="inline-block w-12 h-12 border-4 border-slate-200 border-t-slate-600 rounded-full animate-spin mb-4"></div>
                    <p class="text-slate-500 text-sm">Memuat data stok produk...</p>
                </div>

                <!-- Empty State -->
                <div id="empty-state" class="text-center py-12 hidden">
                    <div class="w-16 h-16 mx-auto mb-4 rounded-full bg-slate-100 flex items-center justify-center">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-8 h-8 text-slate-400">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M20 7.5A3 3 0 0012 4.5a3 3 0 00-3 3v3m0 0v6a3 3 0 003 3h3a3 3 0 0 0 3-3v-6m-6 0h.01" />
                        </svg>
                    </div>
                    <h3 class="text-lg font-bold text-slate-700 mb-2">Stok Kosong</h3>
                    <p class="text-slate-400 text-sm mb-4">Tidak ada data stok yang tersedia saat ini.</p>
                </div>

                <!-- Error State -->
                <div id="error-state" class="text-center py-12 hidden">
                    <div class="w-16 h-16 mx-auto mb-4 rounded-full bg-rose-100 flex items-center justify-center">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-8 h-8 text-rose-500">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01M5.07 19h13.86c1.54 0 2.5-1.67 1.73-3L13.73 4c-.77-1.33-2.69-1.33-3.46 0L3.34 16c-.77 1.33.19 3 1.73 3z" />
                        </svg>
                    </div>
                    <h3 class="text-lg font-bold text-rose-700 mb-2">Gagal Memuat Data</h3>
                    <p class="text-slate-400 text-sm mb-4" id="error-message">Terjadi kesalahan saat mengambil data stok.</p>
                </div>

                <!-- Data Table -->
                <div id="data-container" class="hidden">
                    <div class="overflow-x-auto">
                        <table class="w-full text-sm" data-readonly-table="Tabel cek stok untuk pegawai - hanya menampilkan kuantitas stok. Read-only; tidak ada data HPP, harga modal, atau harga jual yang pernah ditampilkan.">
                            <thead>
                                <tr class="text-xs font-semibold text-slate-400 uppercase tracking-wider border-b border-slate-100">
                                    <th class="text-left py-3 px-2">Produk</th>
                                    <th class="text-left py-3 px-2">SKU</th>
                                    <th class="text-right py-3 px-2">Stok Total</th>
                                    <th class="text-right py-3 px-2">Min Stok</th>
                                    <th class="text-center py-3 px-2">Status</th>
                                </tr>
                            </thead>
                            <tbody id="stok-table-body" class="divide-y divide-slate-50">
                                <tr>
                                    <td colspan="5" class="py-8 text-center text-sm text-slate-400">Menunggu data...</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <div id="stok-pager" class="hidden flex flex-wrap items-center justify-between gap-2 pt-4 text-xs text-slate-500"></div>

                    <!-- Entity Breakdown (collapsible per product) -->
                    <div id="entity-breakdown" class="mt-4 border-t border-slate-100 pt-4"></div>
                </div>
            </div>

        </main>
    </div>

    <script src="{{ asset('js/server-pager.js') }}?v={{ filemtime(public_path('js/server-pager.js')) }}"></script>
    <script>
        // K99b: stok dimuat per halaman dari server; pencarian juga di server (tertunda 300 ms).
        let stokPage = 1, stokTimer = null;
        const stokPager = ServerPager.mount(document.getElementById('stok-pager'), n => { stokPage = n; loadStok(); });
        document.addEventListener('DOMContentLoaded', function () {
            const searchInput = document.getElementById('stok-search');
            if (searchInput) {
                searchInput.addEventListener('input', function () {
                    clearTimeout(stokTimer);
                    stokTimer = setTimeout(() => { stokPage = 1; loadStok(); }, 300);
                });
            }
            loadStok();
        });

        async function loadStok() {
            const loading = document.getElementById('loading-state');
            const empty = document.getElementById('empty-state');
            const error = document.getElementById('error-state');
            const dataContainer = document.getElementById('data-container');
            const tbody = document.getElementById('stok-table-body');
            const breakdown = document.getElementById('entity-breakdown');

            empty.classList.add('hidden');
            try {
                const sp = new URLSearchParams({ page: stokPage, per_page: 50 });
                const sq = (document.getElementById('stok-search')?.value || '').trim();
                if (sq) sp.set('q', sq);
                const res = await fetch('/api/reports/stock-actual?' + sp);
                const data = await res.json();
                stokPager.update(data.meta, 'produk');
                const products = (data && Array.isArray(data.products)) ? data.products : [];
                const entities = (data && Array.isArray(data.entities)) ? data.entities : [];

                loading.classList.add('hidden');

                if (products.length === 0) {
                     tbody.innerHTML = '';
                     empty.classList.remove('hidden');
                     if (!sq) document.getElementById('stok-search')?.classList.add('hidden'); // ada kata kunci: kotak cari tetap ada
                     return;
                }

                tbody.innerHTML = products.map(p => {
                    const totalQty = p.total_qty || 0;
                    const isCritical = p.is_critical === true;
                    
                    let statusBadge;
                    if (totalQty <= 0) {
                        statusBadge = '<span class="inline-flex items-center px-2.5 py-0.5 bg-slate-100 text-slate-500 text-xs font-semibold rounded-full">Habis</span>';
                    } else if (isCritical) {
                        statusBadge = '<span class="inline-flex items-center px-2.5 py-0.5 bg-rose-100 text-rose-700 text-xs font-semibold rounded-full">Stok Rendah</span>';
                    } else {
                        statusBadge = '<span class="inline-flex items-center px-2.5 py-0.5 bg-emerald-100 text-emerald-700 text-xs font-semibold rounded-full">Cukup</span>';
                    }

                    return '<tr class="hover:bg-slate-50/50 transition-colors">' +
                        '<td class="py-3 px-2 font-semibold text-slate-800">' + (p.name || '-') + '</td>' +
                        '<td class="py-3 px-2 text-slate-500 text-xs font-mono">' + (p.sku || '-') + '</td>' +
                        '<td class="py-3 px-2 text-right text-slate-600 font-medium">' + Number(totalQty).toLocaleString('id-ID') + '</td>' +
                        '<td class="py-3 px-2 text-right text-slate-400">' + (p.min_stock_threshold || 0) + '</td>' +
                        '<td class="py-3 px-2 text-center">' + statusBadge + '</td>' +
                    '</tr>';
                }).join('');

                // Build entity breakdown
                if (entities && entities.length > 0 && products.some(p => p.by_entity && p.by_entity.length > 0)) {
                    let breakdownHtml = '<div class="space-y-3">';
                    breakdownHtml += '<h4 class="text-xs font-semibold text-slate-400 uppercase tracking-wider mb-2">Detail Stok per Lokasi</h4>';
                    products.forEach(p => {
                        if (!p.by_entity || p.by_entity.length === 0) return;
                        const nonZero = p.by_entity.filter(e => (e.qty || 0) > 0);
                        if (nonZero.length === 0) return;
                        
                        breakdownHtml += '<div class="bg-slate-50/50 rounded-xl p-3">';
                        breakdownHtml += '<div class="font-medium text-slate-800 text-sm mb-2">' + (p.name || '-') + '</div>';
                        breakdownHtml += '<table class="w-full text-xs" data-readonly-table="Sub-tabel detail stok per lokasi untuk produk pada halaman stok pegawai - read-only, tidak ada data HPP">';
                        breakdownHtml += '<thead><tr class="text-xs font-semibold text-slate-400 uppercase">';
                        breakdownHtml += '<th class="text-left py-2">Lokasi</th>';
                        breakdownHtml += '<th class="text-right py-2">Qty</th>';
                        breakdownHtml += '</tr></thead><tbody class="divide-y divide-slate-100">';
                        nonZero.forEach(e => {
                            breakdownHtml += '<tr>';
                            breakdownHtml += '<td class="py-1.5 text-slate-600">' + (e.entity_name || '-') + '</td>';
                            breakdownHtml += '<td class="py-1.5 text-right text-slate-600 font-medium">' + Number(e.qty || 0).toLocaleString('id-ID') + '</td>';
                            breakdownHtml += '</tr>';
                        });
                        breakdownHtml += '</tbody></table></div>';
                    });
                    breakdownHtml += '</div>';
                    breakdown.innerHTML = breakdownHtml;
                } else {
                    breakdown.innerHTML = '';
                }

                dataContainer.classList.remove('hidden');
                document.getElementById('stok-search')?.classList.remove('hidden');
            } catch (e) {
                console.error('Load stok fail:', e);
                loading.classList.add('hidden');
                tbody.innerHTML = '';
                document.getElementById('stok-search')?.classList.add('hidden');
                document.getElementById('error-message').textContent = e.message || 'Gagal memuat data stok.';
                error.classList.remove('hidden');
            }
        }

        // Refresh button handler
        document.getElementById('refresh-stok')?.addEventListener('click', function () {
            const tbody = document.getElementById('stok-table-body');
            tbody.innerHTML = '<tr><td colspan="5" class="py-8 text-center text-sm text-slate-400">Memuat ulang...</td></tr>';
            document.getElementById('data-container')?.classList.add('hidden');
            document.getElementById('empty-state')?.classList.add('hidden');
            document.getElementById('error-state')?.classList.add('hidden');
            document.getElementById('entity-breakdown').innerHTML = '';
            loadStok();
        });
    </script>
@include('partials.footer-scripts')
</body>
</html>
