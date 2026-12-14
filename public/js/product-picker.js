// K96a: pilih produk tanpa dropdown (pola halaman Transfer): ketik -> daftar hasil berhalaman di bawah, klik untuk memilih.
// ProductPicker.mount(el, { onChange(product|null), perPage, warehouseId() }) -> { get(), clear() }
(function () {
    const esc = v => String(v ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

    window.ProductPicker = {
        mount(root, opts) {
            opts = opts || {};
            const perPage = opts.perPage || 8;
            let selected = null, rows = [], page = 1, timer = null, seq = 0;
            root.innerHTML = `
                <div data-pp-chosen class="hidden items-center justify-between gap-2 mb-1.5 px-3 py-2 rounded-xl bg-emerald-50 border border-emerald-200 text-xs">
                    <span data-pp-name class="font-extrabold text-emerald-800 min-w-0 break-words"></span>
                    <button type="button" data-pp-clear aria-label="Hapus pilihan produk" class="shrink-0 w-6 h-6 rounded-full text-emerald-800 hover:bg-emerald-100 font-bold cursor-pointer">&times;</button>
                </div>
                <input type="search" data-pp-q autocomplete="off" placeholder="Ketik 2 huruf: nama / SKU / barcode / merk..." class="w-full bg-white border border-slate-200 rounded-xl px-3 py-2.5 text-xs font-semibold text-slate-700 focus:outline-none focus:border-emerald-600">
                <div data-pp-list class="mt-1.5 border border-slate-100 rounded-xl divide-y divide-slate-50 max-h-56 overflow-y-auto text-xs hidden"></div>
                <div data-pp-pager class="mt-1.5 hidden flex-wrap gap-2 items-center justify-between text-[11px] text-slate-500">
                    <span data-pp-info></span>
                    <span class="flex gap-2">
                        <button type="button" data-pp-prev class="px-2.5 py-1 rounded-lg border border-slate-200 font-bold disabled:opacity-40 max-lg:min-h-8">Sebelumnya</button>
                        <button type="button" data-pp-next class="px-2.5 py-1 rounded-lg border border-slate-200 font-bold disabled:opacity-40 max-lg:min-h-8">Berikutnya</button>
                    </span>
                </div>`;
            const $ = s => root.querySelector(s);
            const q = $('[data-pp-q]'), list = $('[data-pp-list]'), pager = $('[data-pp-pager]'), chosen = $('[data-pp-chosen]');

            function setSelected(p) {
                selected = p;
                chosen.classList.toggle('hidden', !p);
                chosen.classList.toggle('flex', !!p);
                $('[data-pp-name]').textContent = p ? p.name + ' (' + (p.sku || '-') + ')' : '';
                if (opts.onChange) opts.onChange(p);
            }
            function hideList() { list.classList.add('hidden'); pager.classList.add('hidden'); pager.classList.remove('flex'); }

            async function search(n) {
                const term = q.value.trim();
                if (term.length < 2) { hideList(); return; }
                const my = ++seq;
                try {
                    const wh = opts.warehouseId ? opts.warehouseId() : '';
                    const res = await fetch('/api/warehouse/products?per_page=' + perPage + '&page=' + n + (wh ? '&warehouse_id=' + encodeURIComponent(wh) : '') + '&q=' + encodeURIComponent(term), { headers: { 'Accept': 'application/json' } });
                    if (!res.ok || my !== seq) return;
                    rows = await res.json();
                    page = n;
                    const last = parseInt(res.headers.get('X-Last-Page') || '1');
                    list.classList.remove('hidden');
                    list.innerHTML = rows.length ? rows.map((p, i) => `<button type="button" data-pp-i="${i}" class="w-full text-left px-3 py-2 hover:bg-emerald-50 cursor-pointer ${selected && selected.id === p.id ? 'bg-emerald-50' : ''}">
                            <span class="font-bold text-slate-800">${esc(p.name)}</span>
                            <span class="block text-[10px] text-slate-400 font-mono">${esc(p.sku)}${(p.barcodes || [])[0] ? ' &middot; <span class="barcode-text barcode-dense">' + esc(p.barcodes[0]) + '</span>' : ''}${p.brand && p.brand !== '-' ? ' &middot; ' + esc(p.brand) : ''} &middot; ${/^rak\b/i.test(p.rack_location) ? '' : 'Rak '}${esc(p.rack_location)}</span></button>`).join('')
                        : '<div class="px-3 py-2.5 text-slate-400">Tidak ada produk cocok.</div>';
                    pager.classList.remove('hidden'); pager.classList.add('flex');
                    $('[data-pp-info]').textContent = (res.headers.get('X-Total') || 0) + ' produk - halaman ' + page + ' dari ' + last;
                    $('[data-pp-prev]').disabled = page <= 1;
                    $('[data-pp-next]').disabled = page >= last;
                } catch (e) { console.error('ProductPicker:', e); }
            }

            q.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(() => search(1), 250); });
            list.addEventListener('click', e => {
                const b = e.target.closest('[data-pp-i]');
                if (!b) return;
                setSelected(rows[+b.dataset.ppI]);
                q.value = ''; hideList();
            });
            $('[data-pp-prev]').addEventListener('click', () => search(page - 1));
            $('[data-pp-next]').addEventListener('click', () => search(page + 1));
            $('[data-pp-clear]').addEventListener('click', () => setSelected(null));

            return { get: () => selected, set: setSelected, clear: () => { setSelected(null); q.value = ''; hideList(); } };
        },
    };
})();
