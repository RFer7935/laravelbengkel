@include('partials.head', ['title' => 'Transfer Item Antar Gudang - Bengkel Pro'])
<body class="h-full bg-slate-50 flex overflow-hidden">

    <!-- LEFT SIDEBAR -->
    @include('partials.sidebar-universal', ['active' => 'rak'])

    <main class="flex-1 flex flex-col min-w-0 overflow-y-auto">
        @include('partials.header-warehouse', ['title' => 'Transfer Item Antar Gudang'])

        <div class="p-4 sm:p-8 space-y-6 shrink-0">

            <!-- K103b: Pindah Gudang = dokumen berisi banyak barang (daftar dulu, satu kali Simpan) + riwayat dokumen yang bisa diubah -->
            <p class="text-xs text-slate-500">Stok gudang asal berkurang dan gudang tujuan bertambah saat dokumen disimpan. Total stok perusahaan tidak berubah dan tidak ada jurnal. Satuan: satuan dasar produk. Pemilik dan umur batch ikut pindah.</p>
            <div id="sd-transfer"></div>

            <!-- Card: Daftar & Galeri Foto Lokasi Rak (Revisi #8 & #9) -->
            <div class="bg-white border border-slate-100 rounded-3xl p-6 shadow-[0_4px_20px_rgba(15,23,42,0.02)] space-y-4">
                <div class="flex flex-wrap gap-2 items-center justify-between border-b border-slate-100 pb-4">
                    <div class="flex items-center gap-2">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-5 h-5 text-emerald-700">
                            <path stroke-linecap="round" stroke-linejoin="round" d="m2.25 15.75 5.159-5.159a2.25 2.25 0 0 1 3.182 0l5.159 5.159m-1.5-1.5 1.409-1.409a2.25 2.25 0 0 1 3.182 0l2.909 2.909m-18 3.75h16.5a1.5 1.5 0 0 0 1.5-1.5V6a1.5 1.5 0 0 0-1.5-1.5H3.75A1.5 1.5 0 0 0 2.25 6v12a1.5 1.5 0 0 0 1.5 1.5Zm10.5-11.25h.008v.008h-.008V8.25Zm.375 0a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Z" />
                        </svg>
                        <h3 class="text-sm font-extrabold text-slate-800 uppercase tracking-wider">Daftar Lokasi Rak & Foto Gudang</h3>
                    </div>
                    <a href="{{ route('admin.master-data') }}" class="text-xs font-bold text-emerald-600 hover:underline">+ Edit / Tambah Rak</a>
                </div>
                <div id="rack_gallery_grid" class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-4">
                    <div class="col-span-full text-center text-xs text-slate-400 py-6">Memuat daftar rak...</div>
                </div>
            </div>

        </div>
    </main>

    <script src="{{ asset('js/product-picker.js') }}?v={{ filemtime(public_path('js/product-picker.js')) }}"></script>
    <script src="{{ asset('js/stock-document.js') }}?v={{ filemtime(public_path('js/stock-document.js')) }}"></script>
    <script src="{{ asset('js/inline-table-tools.js') }}?v={{ filemtime(public_path('js/inline-table-tools.js')) }}"></script>
    <script>
        let rackLocations = [];
        const esc = v => String(v ?? '-').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));

        // ── Rack image fallback helper ──
        function rackImgFallback(img) {
            const d = document.createElement('div');
            d.className = 'w-full h-28 bg-slate-100 rounded-xl flex items-center justify-center text-slate-400 font-semibold text-xs';
            d.textContent = 'Foto tidak tersedia';
            img.replaceWith(d);
        }

        // ── Load rack locations ──
        async function loadRackLocations() {
            try {
                const res = await fetch('/api/warehouse/rack-locations');
                rackLocations = await res.json();
                // Render Rack Gallery Grid
                const grid = document.getElementById('rack_gallery_grid');
                if (grid) {
                    if (rackLocations.length === 0) {
                        grid.innerHTML = '<div class="col-span-full text-center text-xs text-slate-400 py-6">Belum ada lokasi rak terdaftar.</div>';
                        return;
                    }
                    grid.innerHTML = rackLocations.map(r => {
                        const imgUrl = r.image_url || (r.image_path && r.image_path.startsWith('http') ? r.image_path : '');
                        const imgHtml = imgUrl
                            ? `<img src="${imgUrl}" alt="${r.code}" class="w-full h-28 object-cover rounded-xl border border-slate-100" onerror="rackImgFallback(this)">`
                            : `<div class="w-full h-28 bg-slate-100 rounded-xl flex items-center justify-center text-slate-400 font-semibold text-xs">[Tanpa Foto]</div>`;
                        const entityLabel = r.entity ? r.entity.name : 'Gudang Umum';
                        return `
                            <div class="bg-slate-50 border border-slate-200/60 rounded-2xl p-3 flex flex-col justify-between space-y-2">
                                ${imgHtml}
                                <div>
                                    <div class="flex items-center justify-between">
                                        <span class="text-xs font-bold text-slate-800">${r.code}</span>
                                        <span class="text-[9px] font-semibold text-emerald-700 bg-emerald-50 px-1.5 py-0.5 rounded-md">${entityLabel}</span>
                                    </div>
                                    ${r.description ? `<p class="text-[10px] text-slate-500 font-medium mt-1 truncate">${r.description}</p>` : ''}
                                </div>
                            </div>
                        `;
                    }).join('');
                }
            } catch (e) {
                console.error('loadRackLocations:', e);
            }
        }


        document.addEventListener('DOMContentLoaded', function() {
            const sdTransfer = StockDocument.mount(document.getElementById('sd-transfer'), { type: 'transfer' });
            const editDocId = parseInt(new URLSearchParams(window.location.search).get('edit_doc') || '0', 10) || null;
            if (editDocId) sdTransfer.editById(editDocId);
            loadRackLocations();
        });
    </script>
    @include('partials.footer-scripts')
</body>
</html>
