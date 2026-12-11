<script>
// K95e: pemilik stok (item masuk / stok lebih) dan mode Saldo Awal (item keluar / stok kurang).
// Kasir tidak memakai ini: potong stok kasir otomatis LIFO.
window.K95 = (function () {
    let cache = null;
    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

    async function entities() {
        if (cache) return cache;
        try {
            const res = await fetch('/api/entities/bookable', { headers: { 'Accept': 'application/json' } });
            cache = res.ok ? await res.json() : [];
        } catch (e) { cache = []; }
        return cache;
    }

    // Id produk (dari daftar) yang masih punya stok Saldo Awal. Gagal cek -> semua dianggap masih ada (tanya saja).
    async function openingProducts(ids) {
        const all = [...new Set(ids.map(Number))];
        const opening = (await entities()).find(e => e.kind === 'opening');
        if (!opening || !all.length) return new Set();
        const found = new Set();
        try {
            for (let i = 0; i < all.length; i += 50) {
                const qs = all.slice(i, i + 50).map(id => 'ids[]=' + id).join('&');
                const res = await fetch('/api/warehouse/search-products?' + qs, { headers: { 'Accept': 'application/json' } });
                if (!res.ok) throw new Error('HTTP ' + res.status);
                (await res.json()).forEach(p => {
                    if ((p.stock_per_entity || []).some(s => s.entity === opening.name && Number(s.stock) > 0)) found.add(Number(p.id));
                });
            }
        } catch (e) { return new Set(all); }
        return found;
    }

    // Item masuk / stok lebih: pilih pemilik stok. Mengembalikan id entitas, atau null bila dibatalkan.
    // hasOpening true -> Saldo Awal terpilih bawaan; false -> wajib pilih pemilik.
    async function askOwner(hasOpening, text, preselect) { // preselect: id pemilik terpilih bawaan (ubah dokumen stok, K103b)
        const list = await entities();
        const opening = list.find(e => e.kind === 'opening');
        const opts = list.filter(e => e.kind === 'owner').concat(opening ? [opening] : []);
        const sel = preselect || ((hasOpening && opening) ? opening.id : '');
        const r = await Swal.fire({
            title: 'Pemilik stok',
            html: '<div style="text-align:left;font-size:13px;margin-bottom:8px">' + esc(text || '') +
                (hasOpening ? '<br><b>Masih ada Saldo Awal (&lt;2027)</b> untuk barang ini.' : '<br><b>Saldo Awal sudah habis</b>, pilih pemilik stok.') + '</div>' +
                '<select id="k95-owner" class="swal2-select" style="width:90%;margin:0">' +
                '<option value="">-- Pilih pemilik --</option>' +
                opts.map(e => '<option value="' + e.id + '"' + (String(e.id) === String(sel) ? ' selected' : '') + '>' + esc(e.name) + '</option>').join('') + '</select>',
            showCancelButton: true,
            confirmButtonColor: '#10b981',
            confirmButtonText: 'Lanjut',
            cancelButtonText: 'Batal',
            preConfirm: () => {
                const v = document.getElementById('k95-owner').value;
                if (!v) { Swal.showValidationMessage('Pilih pemilik stok dulu.'); return false; }
                return v;
            },
        });
        return r.isConfirmed ? parseInt(r.value) : null;
    }

    // Item keluar / stok kurang: 'auto' (LIFO: stok 2027 dulu, Saldo Awal paling akhir) | 'skip_opening' | null (batal).
    async function askOpeningMode(text) {
        const r = await Swal.fire({
            title: 'Masih ada Saldo Awal (<2027)',
            html: '<div style="text-align:left;font-size:13px">' + esc(text || '') + '</div>',
            icon: 'question',
            showCancelButton: true,
            showDenyButton: true,
            confirmButtonColor: '#10b981',
            denyButtonColor: '#d97706',
            confirmButtonText: 'Saldo Awal masih ada \u2014 potong stok 2027 dulu, Saldo Awal paling akhir',
            denyButtonText: 'Saldo Awal sudah habis \u2014 nolkan Saldo Awal, potong stok 2027',
            cancelButtonText: 'Batal',
        });
        if (r.isConfirmed) return 'auto';
        if (!r.isDenied) return null;
        const ok = await Swal.fire({
            icon: 'warning',
            title: 'Saldo Awal akan dinolkan',
            text: 'Sisa Saldo Awal (<2027) untuk barang ini akan dinolkan, lalu stok 2027 yang dipotong.',
            showCancelButton: true,
            confirmButtonColor: '#d97706',
            confirmButtonText: 'Ya, nolkan Saldo Awal',
            cancelButtonText: 'Batal',
        });
        return ok.isConfirmed ? 'skip_opening' : null;
    }

    return { entities, openingProducts, askOwner, askOpeningMode };
})();
</script>
