// K46: satu tampilan ringkas produk untuk semua halaman (kasir, gudang, admin).
// o = { imgHtml, name, sku, category, brand, barcode, barcodeExtra, het, modal, price, stockLine, chips:[{name,qty,rack,active}] }
(function () {
    const esc = v => String(v ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    const rp = v => 'Rp ' + new Intl.NumberFormat('id-ID').format(Math.round(v || 0));

    window.renderProductSummary = function (o) {
        // K51: jasa = lencana JASA, tanpa stok/rak per gudang
        if (o.isNonInventory) { o = Object.assign({}, o, { chips: [], stockLine: '<span class="px-1.5 py-0.5 rounded bg-slate-100 text-slate-600 text-[10px] font-bold">NON-INVENTARIS</span>' }); }
        if (o.isService) { o = Object.assign({}, o, { chips: [], stockLine: '<span class="px-1.5 py-0.5 rounded bg-indigo-50 text-indigo-700 text-[10px] font-bold">JASA</span>' }); }
        const seesCost = !(window.BengkelPro && window.BengkelPro.hppVisible === false); // K214
        // K74/K178: untuk kasir/gudang yang dilindungi, Harga Modal memakai eye-toggle HppAccess (tersembunyi sampai password admin dimasukkan).
        const modal = (window.HppAccess && window.HppAccess.isProtected())
            ? window.HppAccess.renderCell(o.modal, { compact: true, locked: Boolean(o.modalLocked) })
            : (o.modal === null || o.modal === undefined || o.modal === '' ? '-' : (typeof o.modal === 'number' ? rp(o.modal) : esc(o.modal)));
        // K204: Harga Modal Faktur (hanya halaman yang meneruskan showModalFaktur); ikut buka-tutup Harga Modal.
        const fakturRow = seesCost && o.showModalFaktur && window.HppAccess
            ? `<div class="mt-1 text-[11px] text-slate-500"><span class="text-[10px] uppercase tracking-wider text-slate-400">Harga Modal Faktur</span> <strong class="text-slate-700 text-[10px]">${window.HppAccess.renderFaktur(o.modalFaktur, { locked: Boolean(o.modalLocked), productId: o.productId })}</strong></div>`
            : '';
        const chips = (o.chips || []).map(c => {
            const rack = c.rack && c.rack !== '-' ? esc(c.rack) : '&ndash;';
            return `<span class="inline-flex items-center gap-1 text-[10px] font-bold px-2 py-0.5 rounded ${c.active ? 'bg-emerald-100 text-emerald-800 border border-emerald-200' : 'bg-slate-50 text-slate-600'}"><span class="${c.active ? 'text-emerald-800' : 'text-emerald-700'}">${esc(c.name)}:</span> ${esc(c.qty)} <span class="font-mono text-slate-500">&middot; ${/^rak\b/i.test(c.rack) ? '' : 'Rak '}${rack}</span></span>`;
        }).join('');
        const specText = (o.specification || '').trim();
        const aliasText = Array.isArray(o.aliases) ? o.aliases.filter(Boolean).join(', ') : '';
        const specBlock = o.showSpecMeta
            ? `<div class="mt-2 pt-2 border-t border-slate-50 space-y-1 text-[11px]">
                <div class="text-slate-500 break-words"><span class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Spesifikasi:</span> <span class="${specText ? 'text-slate-700 font-medium' : 'text-slate-400'}">${specText ? esc(specText) : '-'}</span></div>
                <div class="text-slate-500 break-words"><span class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Persamaan:</span> <span class="${aliasText ? 'text-slate-700 font-medium' : 'text-slate-400'}">${aliasText ? esc(aliasText) : '-'}</span></div>
            </div>`
            : '';
        return `<div class="flex gap-3">
            ${o.imgHtml || ''}
            <div class="flex-1 min-w-0">
                <h4 class="text-sm font-bold text-slate-800 break-words">${esc(o.name)}</h4>
                <div class="flex flex-wrap items-center gap-1.5 mt-1 text-xs text-slate-600">
                    <span class="text-[11px] font-mono font-semibold text-slate-600">${esc(o.sku || '-')}</span>
                    <span class="inline-flex items-center px-2 py-0.5 bg-slate-200/80 border border-slate-300 rounded-md text-xs font-bold text-slate-950">${esc(o.category || 'Umum')}</span>
                    ${o.brand && o.brand !== '-' ? `<span class="inline-flex items-center gap-1.5 px-2 py-0.5 bg-slate-200/80 border border-slate-300 rounded-md text-xs font-extrabold text-black">${o.brandImage ? `<img src="${esc(o.brandImage)}" alt="${esc(o.brand)}" width="16" height="16" class="w-4 h-4 object-contain rounded-sm shrink-0" onerror="this.remove()">` : ''}${esc(o.brand)}</span>` : ''}
                </div>
                <div class="mt-1.5 text-xs text-slate-500 break-all">Barcode: <strong class="font-mono barcode-text">${esc(o.barcode || '-')}</strong>${o.barcodeExtra > 0 ? ` <span class="text-slate-400">+${o.barcodeExtra}</span>` : ''}</div>
                <div class="grid grid-cols-2 sm:grid-cols-3 gap-x-2 gap-y-1 mt-1 text-[11px]">
                    ${seesCost ? `<span class="text-slate-500 min-w-0 col-span-2 sm:col-span-1"><span class="block text-[10px] uppercase tracking-wider text-slate-400">Harga Modal</span><strong class="text-slate-700 whitespace-nowrap text-[10px]">${modal}</strong></span>` : ''}
                    <span class="text-slate-500 min-w-0"><span class="block text-[10px] uppercase tracking-wider text-slate-400">HET</span><strong class="text-slate-700 whitespace-nowrap text-[10px]">${o.het !== null && o.het !== undefined ? rp(o.het) : '-'}</strong></span>
                    <span class="text-slate-500 min-w-0"><span class="block text-[10px] uppercase tracking-wider text-slate-400">Harga Jual</span><strong class="text-emerald-700 whitespace-nowrap text-[10px]">${rp(o.price)}</strong></span>
                </div>
                ${fakturRow}
                <div class="flex items-center gap-2 mt-2 text-[11px]">${o.stockLine || ''}</div>
                ${chips ? `<div class="flex flex-wrap gap-1 mt-1.5">${chips}</div>` : ''}
                ${specBlock}
            </div>
        </div>`;
    };

    // Chip per gudang dari stock_breakdown (semua gudang, urut kode gudang dari server).
    window.productChipsFromBreakdown = function (bd, activeId) {
        return (bd || []).map(b => ({ name: b.entity_name, qty: b.base_qty, rack: b.rack_code, active: activeId != null && String(b.warehouse_id) === String(activeId) }));
    };
})();
