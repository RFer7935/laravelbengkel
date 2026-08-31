@include('partials.head', ['title' => 'Stock Opname - Bengkel Pro'])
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
                <div class="flex items-center gap-3">
                    <label class="text-xs font-bold text-slate-500 uppercase tracking-wider">Gudang / Entitas</label>
                    <select id="opname-entity-id" class="bg-white border border-slate-200 rounded-xl px-3 py-2 text-sm font-semibold text-slate-700 focus:outline-none focus:border-emerald-600">
                        <option value="">Memuat...</option>
                    </select>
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

            <!-- Riwayat Stock Opname -->
            <div class="bg-white border border-slate-200 rounded-3xl p-6 shadow-[0_4px_20px_rgba(15,23,42,0.02)] space-y-4">
                <div class="flex items-center gap-2 border-b border-slate-100 pb-4">
                    <h2 class="text-sm font-extrabold text-slate-800 uppercase tracking-wider">Riwayat Stock Opname</h2>
                    <span class="ml-auto text-xs text-slate-400" id="opname_history_count"></span>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full border-collapse text-left text-xs text-slate-600"
                           data-readonly-table="Ringkasan satu baris per sesi opname (tanggal/gudang/petugas/jumlah item), bukan data item individual -- tidak ada field di sini yang punya makna untuk diedit langsung. Koreksi yang sebenarnya (per item, delta-based) ada di modal yang dibuka lewat tombol Lihat/Koreksi, lihat tabel od-items-body di file yang sama.">
                        <thead>
                            <tr class="bg-slate-50/50 border-b border-slate-100 text-[10px] font-bold text-slate-400 tracking-wider uppercase select-none">
                                <th class="px-4 py-3">Tanggal</th>
                                <th class="px-4 py-3">Gudang</th>
                                <th class="px-4 py-3">Petugas</th>
                                <th class="px-4 py-3">Jumlah Item</th>
                                <th class="px-4 py-3">Status</th>
                                <th class="px-4 py-3">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-50 font-medium" id="opname_history_tbody">
                            <tr><td colspan="6" class="px-4 py-6 text-center text-slate-400">Memuat...</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </main>

    <!-- Opname Detail / Koreksi Modal -->
    <div id="opname-detail-modal" class="fixed inset-0 z-[9990] hidden bg-slate-900/60 backdrop-blur-md flex items-center justify-center p-4" onclick="if(event.target===this)closeOpnameDetailModal()">
        <div class="bg-white rounded-2xl max-w-3xl w-full max-h-[85vh] overflow-y-auto shadow-2xl" onclick="event.stopPropagation()">
            <div class="sticky top-0 bg-white border-b border-slate-100 px-6 py-4 flex items-center justify-between z-10">
                <div>
                    <h3 class="text-sm font-extrabold text-slate-800 uppercase tracking-wider">Detail Stock Opname</h3>
                    <p class="text-xs text-slate-500 font-medium mt-0.5" id="od-subtitle">-</p>
                </div>
                <button onclick="closeOpnameDetailModal()" class="p-1.5 hover:bg-slate-100 rounded-lg transition-all text-slate-400 hover:text-slate-600">&times;</button>
            </div>
            <div class="px-6 py-3 text-[11px] text-slate-500 bg-amber-50 border-b border-amber-100">
                Baris riwayat bersifat permanen. Mengubah Stok Fisik tidak menimpa data lama — sistem membuat penyesuaian susulan baru berdasarkan selisih dari stok saat ini.
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-[11px] text-slate-600"
                       data-readonly-table="Baris riwayat bersifat immutable dengan sengaja (lihat banner peringatan di atas tabel ini): setiap baris sudah punya jalur koreksi sendiri yang benar via input Catatan/Koreksi Fisik + tombol Simpan (saveOpnameItemCorrection), yang mengirim PATCH /api/warehouse/stock-opname-item/{id} dan membuat baris koreksi susulan baru (parent_item_id), BUKAN menimpa physical_stock lama. Memakai mekanisme click-to-edit generik di sini (PUT langsung ke field) akan menimpa nilai historis dan menabrak desain immutability ini secara langsung.">
                    <thead class="bg-slate-50"><tr class="border-b border-slate-100 text-[10px] font-bold text-slate-400 uppercase tracking-wider">
                        <th class="px-3 py-3">Produk</th>
                        <th class="px-3 py-3 text-center">Stok Sistem</th>
                        <th class="px-3 py-3 text-center">Stok Fisik</th>
                        <th class="px-3 py-3 text-center">Selisih</th>
                        <th class="px-3 py-3">Catatan</th>
                        <th class="px-3 py-3 text-center">Koreksi Fisik</th>
                        <th class="px-3 py-3 text-center">Aksi</th>
                    </tr></thead>
                    <tbody id="od-items-body"><tr><td colspan="7" class="px-4 py-6 text-center text-slate-400">Memuat...</td></tr></tbody>
                </table>
            </div>
        </div>
    </div>

<script src="{{ asset('js/inline-table-tools.js') }}?v={{ filemtime(public_path('js/inline-table-tools.js')) }}"></script>
<script>
// ── Global state ──
let products = [];

// ── Load entities for the header select ──
async function loadEntities() {
    try {
        const res = await fetch('/api/warehouse/entities');
        const entities = await res.json();
        const select = document.getElementById('opname-entity-id');
        select.innerHTML = entities.map(e => `<option value="${e.id}">${e.name}</option>`).join('');
    } catch (e) {
        console.error('loadEntities:', e);
    }
}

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

        const noteInput = document.getElementById('note_' + p.id);

        adjustments.push({
            product_id: p.id,
            actual_stock: actualStock,
            notes: noteInput?.value || null,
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
        const entityId = document.getElementById('opname-entity-id').value;
        const res = await fetch('/api/warehouse/stock-opname', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || ''
            },
            body: JSON.stringify({ entity_id: entityId || null, adjustments })
        });

        const data = await res.json();
        if (data.success) {
            SwalSuccess('Berhasil', data.message);
            loadProducts(); // reload fresh data
            loadOpnameHistory();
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

// ══════════════════════════════════════════════
//  RIWAYAT STOCK OPNAME
// ══════════════════════════════════════════════
async function loadOpnameHistory() {
    const tbody = document.getElementById('opname_history_tbody');
    try {
        const res = await fetch('/api/warehouse/stock-opname-history');
        const data = await res.json();
        document.getElementById('opname_history_count').textContent = data.length + ' opname';

        if (!data.length) {
            tbody.innerHTML = '<tr><td colspan="6" class="px-4 py-6 text-center text-slate-400">Belum ada riwayat opname</td></tr>';
            return;
        }

        tbody.innerHTML = data.map(o => `
            <tr class="hover:bg-slate-50 transition-colors">
                <td class="px-4 py-3">${o.opname_date}</td>
                <td class="px-4 py-3">${o.entity}</td>
                <td class="px-4 py-3">${o.petugas}</td>
                <td class="px-4 py-3">${o.items_count}</td>
                <td class="px-4 py-3"><span class="inline-flex px-2 py-1 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-100 text-[10px] font-bold uppercase">${o.status}</span></td>
                <td class="px-4 py-3"><button onclick="openOpnameDetailModal(${o.id})" class="text-[10px] font-bold text-emerald-700 hover:underline cursor-pointer">Lihat / Koreksi</button></td>
            </tr>
        `).join('');
    } catch (e) {
        console.error('loadOpnameHistory:', e);
        tbody.innerHTML = '<tr><td colspan="6" class="px-4 py-6 text-center text-red-500">Gagal memuat riwayat</td></tr>';
    }
}

function renderOpnameItemRow(item, isCorrection = false) {
    const rowClass = isCorrection ? 'bg-slate-50/70 border-b border-slate-50' : 'border-b border-slate-50';
    const indent = isCorrection ? '↳ ' : '';
    const diffClass = item.difference > 0 ? 'text-blue-600' : (item.difference < 0 ? 'text-red-600' : 'text-slate-500');

    let html = `
        <tr class="${rowClass}" data-item-id="${item.id}">
            <td class="px-3 py-2.5">
                <div class="font-bold text-slate-800">${indent}${item.product_name}</div>
                <div class="text-slate-400">${item.sku}</div>
            </td>
            <td class="px-3 py-2.5 text-center font-semibold text-slate-700">${item.system_stock}</td>
            <td class="px-3 py-2.5 text-center font-semibold text-slate-700">${item.physical_stock}</td>
            <td class="px-3 py-2.5 text-center font-semibold ${diffClass}">${item.difference > 0 ? '+' : ''}${item.difference}</td>
            <td class="px-3 py-2.5">
                <input type="text" class="od-note w-full bg-white border border-slate-200 rounded-lg px-2 py-1 text-xs focus:outline-none focus:ring-2 focus:ring-emerald-500" value="${item.notes ? item.notes.replace(/"/g, '&quot;') : ''}" placeholder="Catatan...">
            </td>
            <td class="px-3 py-2.5 text-center">
                <input type="number" step="0.0001" min="0" class="od-physical w-24 bg-white border border-slate-200 rounded-lg px-2 py-1 text-xs text-center focus:outline-none focus:ring-2 focus:ring-emerald-500" placeholder="Stok baru">
            </td>
            <td class="px-3 py-2.5 text-center">
                <button onclick="saveOpnameItemCorrection(${item.id}, this)" class="px-3 py-1.5 bg-emerald-700 hover:bg-emerald-800 text-white font-bold rounded-lg text-[10px] cursor-pointer">Simpan</button>
            </td>
        </tr>
    `;

    if (item.corrections && item.corrections.length) {
        item.corrections.forEach(c => { html += renderOpnameItemRow(c, true); });
    }

    return html;
}

window.openOpnameDetailModal = async function(opnameId) {
    const modal = document.getElementById('opname-detail-modal');
    const body = document.getElementById('od-items-body');
    document.getElementById('od-subtitle').textContent = 'Memuat...';
    body.innerHTML = '<tr><td colspan="7" class="px-4 py-6 text-center text-slate-400">Memuat...</td></tr>';
    modal.dataset.currentOpnameId = opnameId;
    modal.classList.remove('hidden');
    document.body.classList.add('modal-open');

    try {
        const res = await fetch('/api/warehouse/stock-opname-history/' + opnameId);
        const data = await res.json();
        document.getElementById('od-subtitle').textContent = `${data.opname.opname_date} · ${data.opname.entity} · ${data.opname.petugas}`;

        if (!data.items.length) {
            body.innerHTML = '<tr><td colspan="7" class="px-4 py-6 text-center text-slate-400">Tidak ada item</td></tr>';
            return;
        }

        body.innerHTML = data.items.map(it => renderOpnameItemRow(it)).join('');
    } catch (e) {
        body.innerHTML = '<tr><td colspan="7" class="px-4 py-6 text-center text-red-500">Gagal memuat: ' + e.message + '</td></tr>';
    }
};

window.closeOpnameDetailModal = function() {
    document.getElementById('opname-detail-modal').classList.add('hidden');
    document.body.classList.remove('modal-open');
    // Refresh the history list count in case a correction changed item counts
    loadOpnameHistory();
};

window.saveOpnameItemCorrection = async function(itemId, btn) {
    const row = btn.closest('tr');
    const notes = row.querySelector('.od-note').value;
    const physicalRaw = row.querySelector('.od-physical').value;

    const payload = {};
    if (notes) payload.notes = notes;
    if (physicalRaw !== '') payload.physical_stock = parseFloat(physicalRaw);

    if (Object.keys(payload).length === 0) {
        Swal.fire({ icon: 'info', title: 'Info', text: 'Tidak ada perubahan untuk disimpan', confirmButtonColor: '#13B077' });
        return;
    }

    btn.disabled = true;
    const originalText = btn.textContent;
    btn.textContent = 'Menyimpan...';

    try {
        const res = await fetch('/api/warehouse/stock-opname-item/' + itemId, {
            method: 'PATCH',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || ''
            },
            body: JSON.stringify(payload),
        });
        const data = await res.json();

        if (data.success) {
            SwalSuccess('Berhasil', data.message);
            const modal = document.getElementById('opname-detail-modal');
            if (modal.dataset.currentOpnameId) openOpnameDetailModal(modal.dataset.currentOpnameId);
            loadProducts();
        } else {
            SwalError('Gagal', data.message || 'Kesalahan tidak diketahui');
        }
    } catch (e) {
        SwalError('Kesalahan', e.message);
    } finally {
        btn.disabled = false;
        btn.textContent = originalText;
    }
};

// ── Init ──
document.addEventListener('DOMContentLoaded', function() {
    loadEntities();
    loadProducts();
    loadOpnameHistory();
});
</script>
@include('partials.footer-scripts')
</body>
</html>