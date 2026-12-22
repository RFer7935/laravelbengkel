    <!-- K204: Harga Modal Faktur: riwayat lapisan faktur + langkah perhitungan -->
    <div id="mf-modal" class="fixed inset-0 z-[9992] hidden bg-slate-900/70 flex items-center justify-center p-4" style="-webkit-backdrop-filter: blur(12px); backdrop-filter: blur(12px);" onclick="if(event.target===this)closeModalFaktur()">
        <div class="bg-white rounded-3xl max-w-3xl w-full max-h-[calc(100dvh-2rem)] overflow-y-auto shadow-2xl relative" onclick="event.stopPropagation()">
            <div class="sticky top-0 bg-white border-b border-slate-100 px-6 py-4 flex items-center justify-between gap-3 z-10">
                <h3 class="text-sm font-extrabold text-slate-800 uppercase tracking-wider min-w-0 break-words" id="mf-title">Harga Modal Faktur</h3>
                <button type="button" onclick="closeModalFaktur()" aria-label="Tutup" class="p-1.5 hover:bg-slate-100 rounded-lg transition-all text-slate-400 hover:text-slate-600 text-xl font-bold cursor-pointer">&times;</button>
            </div>
            <div class="p-6 space-y-5" id="mf-content"></div>
        </div>
    </div>

<script>
(function () {
    const escText = v => String(v ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#39;');

    // K204: popup Harga Modal Faktur (klik angkanya di kartu/tabel). Data dari server; terkunci seperti Harga Modal.
    window.closeModalFaktur = function() {
        document.getElementById('mf-modal').classList.add('hidden');
        const under = ['product-detail-modal', 'pos-product-modal'].some(id => { const el = document.getElementById(id); return el && !el.classList.contains('hidden'); });
        if (!under) document.body.classList.remove('modal-open');
    };
    document.addEventListener('keydown', e => {
        if (e.key === 'Escape' && !document.getElementById('mf-modal').classList.contains('hidden')) { e.preventDefault(); e.stopImmediatePropagation(); closeModalFaktur(); }
    }, true);

    window.openModalFaktur = async function(productId) {
        const modal = document.getElementById('mf-modal');
        const box = document.getElementById('mf-content');
        const rp2 = v => (v === null || v === undefined) ? '-' : 'Rp ' + Number(v).toLocaleString('id-ID', { maximumFractionDigits: 2 });
        const qty = v => Number(v || 0).toLocaleString('id-ID', { maximumFractionDigits: 4 });
        document.getElementById('mf-title').textContent = 'Harga Modal Faktur';
        box.innerHTML = '<div class="text-center py-8 text-slate-400">Memuat...</div>';
        modal.classList.remove('hidden');
        document.body.classList.add('modal-open');
        try {
            const res = await fetch('/api/warehouse/products/' + encodeURIComponent(productId) + '/harga-modal-faktur', { headers: { 'Accept': 'application/json' } });
            const d = await res.json().catch(() => ({}));
            if (res.status === 403) { box.innerHTML = '<div class="text-center py-8 text-amber-700 font-bold">' + escText(d.message || 'Harga Modal terkunci.') + '</div>'; return; }
            if (!res.ok) throw new Error(d.message || ('HTTP ' + res.status));

            if (d.name) document.getElementById('mf-title').textContent = 'Harga Modal Faktur - ' + d.name;
            const calc = d.calculation;
            const steps = calc && calc.available ? calc.steps.map(st => {
                const last = st.sign === '=';
                return `<div class="flex items-start justify-between gap-3 py-1.5 ${last ? 'border-t-2 border-slate-300 mt-1 pt-2' : 'border-b border-slate-100'}">
                    <div class="min-w-0"><div class="${last ? 'font-extrabold text-slate-900' : 'font-bold text-slate-700'} text-xs">${escText(st.label)}</div>${st.note ? `<div class="text-[10px] text-slate-400 break-words">${escText(st.note)}</div>` : ''}</div>
                    <div class="shrink-0 text-right font-mono text-xs ${last ? 'font-extrabold text-emerald-800' : 'text-slate-800'}">${last ? '= ' : (st.sign ? st.sign + ' ' : '')}${rp2(st.value)}</div>
                </div>`;
            }).join('') : '';
            const layerRows = (d.layers || []).map(l => `<tr class="${l.active ? 'bg-emerald-50 font-bold' : (l.qty_left > 0 ? '' : 'text-slate-400')}">
                    <td class="px-2 py-1.5 whitespace-nowrap">${escText(l.received_date || '-')}</td>
                    <td class="px-2 py-1.5">${escText(l.no_faktur || '-')}${l.active ? ' <span class="ml-1 px-1.5 py-0.5 rounded bg-emerald-600 text-white text-[9px] font-extrabold">AKTIF</span>' : ''}</td>
                    <td class="px-2 py-1.5">${escText(l.supplier)}</td>
                    <td class="px-2 py-1.5">${escText(l.warehouse)}</td>
                    <td class="px-2 py-1.5 text-right">${qty(l.qty_in)}</td>
                    <td class="px-2 py-1.5 text-right">${l.qty_left > 0 ? qty(l.qty_left) : 'habis'}</td>
                    <td class="px-2 py-1.5 text-right font-mono">${rp2(l.modal)}</td></tr>`).join('');
            const th = (t, r) => `<th class="px-2 py-1.5 ${r ? 'text-right' : 'text-left'}">${t}</th>`;
            box.innerHTML = `
                <div class="bg-emerald-50 border border-emerald-200 rounded-2xl p-4">
                    <div class="text-[10px] font-bold uppercase tracking-wider text-emerald-700">Harga Modal Faktur (per pcs)</div>
                    <div class="text-2xl font-extrabold text-emerald-900 mt-1">${rp2(d.cost)}</div>
                    <div class="text-[11px] text-emerald-800 mt-1">${d.cost === null ? 'Belum ada faktur pembelian dengan stok yang masih tersisa untuk produk ini.' : 'Diambil dari harga modal tertinggi di antara faktur yang stoknya masih ada.'}</div>
                </div>
                ${steps ? `<div><div class="text-[10px] font-bold uppercase tracking-wider text-slate-400 mb-1">Cara menghitung${calc.no_faktur ? ' - faktur ' + escText(calc.no_faktur) : ''}</div>${steps}</div>` : ''}
                <div><div class="text-[10px] font-bold uppercase tracking-wider text-slate-400 mb-1">Riwayat faktur pembelian</div>
                ${layerRows ? `<div class="overflow-x-auto"><table class="w-full text-[11px]" data-readonly-table="Riwayat lapisan faktur: baris hanya baca."><thead class="text-[10px] uppercase text-slate-400 border-b border-slate-200"><tr>${th('Tgl Faktur')}${th('No Faktur')}${th('Supplier')}${th('Gudang')}${th('Masuk (pcs)', true)}${th('Sisa (pcs)', true)}${th('Modal / pcs', true)}</tr></thead><tbody class="divide-y divide-slate-100">${layerRows}</tbody></table></div>` : '<div class="text-xs text-slate-400">Tidak ada faktur pembelian untuk produk ini.</div>'}
                </div>
                <p class="text-[10px] text-slate-400">Hanya dihitung dari faktur pembelian (Bon Masuk). Saldo awal dan Item Masuk tanpa faktur tidak ikut. Angka ini tidak mengubah stok maupun Harga Modal biasa.</p>`;
        } catch (e) {
            box.innerHTML = '<div class="text-center py-8 text-rose-500">Gagal: ' + escText(e.message) + '</div>';
        }
    };
})();
</script>
