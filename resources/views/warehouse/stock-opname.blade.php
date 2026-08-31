@include('partials.head', ['title' => 'Stock Opname - Bengkel Pro', 'allowedRoles' => ['admin', 'gudang']])
<body class="h-full bg-slate-50 flex overflow-hidden">

    <!-- LEFT SIDEBAR -->
    @include('partials.sidebar-universal', ['active' => 'stock-opname'])

    <!-- MAIN CONTENT AREA -->
    <main class="flex-1 flex flex-col min-w-0 overflow-y-auto">
        <!-- Top Bar Header -->
        @include('partials.header-warehouse', ['title' => 'Stock Opname'])

        <!-- Content Body -->
        <div class="p-8 space-y-6">
            
            <!-- Products Table Card -->
            <div class="bg-white border border-slate-200 rounded-3xl p-6 shadow-[0_4px_20px_rgba(15,23,42,0.02)] space-y-6">
                <div class="flex items-center gap-2 border-b border-slate-100 pb-4">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-5 h-5 text-emerald-700">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h3.75M9 15h3.75M9 18h3.75m3 .75H18a2.25 2.25 0 0 0 2.25-2.25V6.108c0-1.135-.845-2.098-1.976-2.192a48.424 48.424 0 0 0-1.123-.08m-5.801 0c-.065.21-.1.433-.1.664 0 .414.336.75.75.75h4.5a.75.75 0 0 0 .75-.75 2.25 2.25 0 0 0-.1-.664m-5.8 0A2.251 2.251 0 0 1 13.5 2.25H15c1.03 0 1.9.693 2.166 1.638m-7.377 12.408-.077.077c-.3.3-.777.285-1.07-.034l-2.25-2.25a.75.75 0 1 1 1.06-1.06l1.72 1.72 8.28-8.28a.75.75 0 1 1 1.06 1.06l-9.13 9.13Z" />
                    </svg>
                    <h2 class="text-sm font-extrabold text-slate-800 uppercase tracking-wider">Perbandingan Stok Sistem vs Fisik</h2>
                    <span class="ml-auto text-xs text-slate-400" id="products_count">Memuat...</span>
                    <button type="button" onclick="TableRowTools.copyTableAsTSV(document.getElementById('products_tbody').closest('table')).then(() => showToast('Tabel disalin (format TSV).'))"
                        class="px-3 py-1.5 rounded-lg text-[11px] font-bold border border-slate-200 text-slate-600 hover:bg-slate-50 transition-all cursor-pointer">
                        Salin Tabel
                    </button>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full border-collapse text-left text-xs text-slate-600"
                           data-readonly-table="Draft sebelum submit -- tidak ada model/tabel StockOpname sama sekali, jadi tidak ada baris tersimpan untuk ditarget endpoint update. Butuh desain fitur baru (lihat usulan di laporan), bukan wiring biasa.">
                        <thead>
                            <tr class="bg-slate-50/50 border-b border-slate-100 text-[10px] font-bold text-slate-400 tracking-wider uppercase select-none">
                                <th class="px-6 py-4">No</th>
                                <th class="px-6 py-4">Produk / SKU</th>
                                <th class="px-6 py-4">Rak</th>
                                <th class="px-6 py-4">Stok Sistem</th>
                                <th class="px-6 py-4">Stok Fisik <span class="text-red-500">*</span></th>
                                <th class="px-6 py-4">Selisih</th>
                                <th class="px-6 py-4">Status</th>
                                <th class="px-6 py-4">Catatan</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-50 font-medium" id="products_tbody">
                            <tr><td colspan="8" class="px-6 py-8 text-center text-slate-400">Memuat data produk...</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Submit Panel -->
            <div class="flex justify-end gap-3">
                <a href="{{ route('dashboard.warehouse') }}" class="px-6 py-3 border border-slate-200 hover:bg-slate-50 rounded-xl font-bold text-xs text-slate-650 transition-all">
                    Batal
                </a>
                <button type="button" onclick="submitStockOpname()" id="btn_submit" class="bg-[#005D3F] hover:bg-[#004A32] text-white font-bold py-3 px-8 rounded-xl text-xs shadow-md shadow-emerald-950/10 hover:shadow-lg transition-colors cursor-pointer">
                    Proses Penyesuaian
                </button>
            </div>
        </div>
    </main>

<script src="{{ asset('js/inline-table-tools.js') }}?v={{ filemtime(public_path('js/inline-table-tools.js')) }}"></script>
<script>
// ── Global state ──
let products = [];

// ── Load products from API ──
async function loadProducts() {
    try {
        const res = await fetch('/api/warehouse/products');
        products = await res.json();
        document.getElementById('products_count').textContent = products.length + ' produk';
        renderTable();
    } catch (e) {
        console.error('loadProducts:', e);
        document.getElementById('products_tbody').innerHTML = '<tr><td colspan="8" class="px-6 py-8 text-center text-red-500">Gagal memuat data: ' + e.message + '</td></tr>';
    }
}

// ── Render table ──
function renderTable() {
    const tbody = document.getElementById('products_tbody');
    tbody.innerHTML = '';

    if (products.length === 0) {
        tbody.innerHTML = '<tr><td colspan="8" class="px-6 py-8 text-center text-slate-400">Tidak ada produk</td></tr>';
        return;
    }

    products.forEach((p, i) => {
        const sysStock = p.stock || 0;
        const unit = p.base_unit || 'Pcs';
        const rowId = 'row_' + p.id;

        const tr = document.createElement('tr');
        tr.className = 'hover:bg-slate-50 transition-colors';
        tr.id = rowId;
        tr.innerHTML =
            '<td class="px-6 py-3 text-slate-400">' + (i + 1) + '</td>' +
            '<td class="px-6 py-3"><div class="font-medium text-slate-800">' + (p.name || '-') + '</div><div class="text-xs text-slate-400">' + (p.sku || '') + '</div></td>' +
            '<td class="px-6 py-3 text-slate-500">' + (p.rack_location || '-') + '</td>' +
            '<td class="px-6 py-3 font-semibold text-slate-800" id="sys_' + p.id + '">' + sysStock + ' ' + unit + '</td>' +
            '<td class="px-6 py-3"><input type="number" id="fisik_' + p.id + '" value="' + sysStock + '" min="0" step="0.01" class="w-20 bg-white border border-slate-300 rounded-lg px-2 py-1 text-sm text-center focus:outline-none focus:ring-2 focus:ring-emerald-500 focus:border-emerald-500" onchange="calcRow(' + p.id + ')"></td>' +
            '<td class="px-6 py-3 text-center font-semibold" id="diff_' + p.id + '">0</td>' +
            '<td class="px-6 py-3 text-center" id="status_' + p.id + '"><span class="inline-flex px-2 py-1 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-100 text-xs font-semibold">Cocok</span></td>' +
            '<td class="px-6 py-3"><input type="text" id="note_' + p.id + '" placeholder="Catatan..." class="w-full bg-white border border-slate-200 rounded-lg px-2 py-1 text-xs focus:outline-none focus:ring-2 focus:ring-emerald-500"></td>';

        tbody.appendChild(tr);
    });
}

// ── Calculate row diff on input change ──
function calcRow(productId) {
    const fisikInput = document.getElementById('fisik_' + productId);
    const fisikVal = parseFloat(fisikInput.value) || 0;
    const sysVal = products.find(p => p.id == productId)?.stock || 0;
    const diff = fisikVal - sysVal;

    const diffCell = document.getElementById('diff_' + productId);
    const statusCell = document.getElementById('status_' + productId);

    diffCell.textContent = diff > 0 ? '+' + diff : diff;

    if (Math.abs(diff) < 0.001) {
        diffCell.className = 'px-6 py-3 text-center font-semibold text-slate-800';
        statusCell.innerHTML = '<span class="inline-flex px-2 py-1 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-100 text-xs font-semibold">Cocok</span>';
    } else if (diff < 0) {
        diffCell.className = 'px-6 py-3 text-center font-semibold text-red-600';
        statusCell.innerHTML = '<span class="inline-flex px-2 py-1 rounded-full bg-red-50 text-red-700 border border-red-100 text-xs font-semibold">Kurang</span>';
    } else {
        diffCell.className = 'px-6 py-3 text-center font-semibold text-blue-600';
        statusCell.innerHTML = '<span class="inline-flex px-2 py-1 rounded-full bg-blue-50 text-blue-700 border border-blue-100 text-xs font-semibold">Lebih</span>';
    }
}

// ── Submit stock opname ──
async function submitStockOpname() {
    const adjustments = [];

    for (const p of products) {
        const fisikInput = document.getElementById('fisik_' + p.id);
        if (!fisikInput) continue;

        const actualStock = parseFloat(fisikInput.value) || 0;
        const sysStock = p.stock || 0;

        if (Math.abs(actualStock - sysStock) < 0.001) continue;

        adjustments.push({
            product_id: p.id,
            actual_stock: actualStock,
        });
    }

    if (adjustments.length === 0) {
        Swal.fire({ icon: 'info', title: 'Info', text: 'Tidak ada perubahan stok yang perlu disesuaikan.', confirmButtonColor: '#13B077' });
        return;
    }

    const confirmed = await SwalConfirm('Sesuaikan Stok?', `Akan menyesuaikan ${adjustments.length} produk. Lanjutkan?`, 'question', 'Sesuaikan');
    if (!confirmed) return;

    const btn = document.getElementById('btn_submit');
    btn.disabled = true;
    btn.textContent = 'Memproses...';

    try {
        const res = await fetch('/api/warehouse/stock-opname', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || ''
            },
            body: JSON.stringify({ adjustments })
        });

        const data = await res.json();
        if (data.success) {
            SwalSuccess('Berhasil', data.message);
            loadProducts(); // reload fresh data
        } else {
            SwalError('Gagal', data.message || 'Kesalahan tidak diketahui');
        }
    } catch (e) {
        console.error('submitStockOpname:', e);
        SwalError('Kesalahan', e.message);
    } finally {
        btn.disabled = false;
        btn.textContent = 'Proses Penyesuaian';
    }
}

// ── Init ──
document.addEventListener('DOMContentLoaded', function() {
    loadProducts();
});
</script>
@include('partials.footer-scripts')
</body>
</html>