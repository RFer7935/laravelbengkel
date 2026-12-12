<script>
// K126: pop-up pemilik stok / mode Saldo Awal dihapus (bucket ditentukan server menurut jenis dokumen).
// Tersisa daftar entitas untuk pilihan Entitas Faktur (penerimaan barang, pindah gudang).
window.K95 = (function () {
    let cache = null;

    async function entities() {
        if (cache) return cache;
        try {
            const res = await fetch('/api/entities/bookable', { headers: { 'Accept': 'application/json' } });
            cache = res.ok ? await res.json() : [];
        } catch (e) { cache = []; }
        return cache;
    }

    return { entities };
})();
</script>
