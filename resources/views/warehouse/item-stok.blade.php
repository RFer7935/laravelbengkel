@include('partials.head', ['title' => 'Item Masuk / Keluar - Bengkel Pro'])
@php
    // K109: tab mengikuti izin; form dokumen stok sama persis dengan dasbor gudang (js/stock-document.js).
    $names = auth()->user()->moduleNames();
    $tabs = collect(['in' => ['item_masuk', 'Item Masuk'], 'out' => ['item_keluar', 'Item Keluar']])
        ->filter(fn ($t) => in_array($t[0], $names, true));
@endphp
<body class="h-full bg-slate-50 flex overflow-hidden">

    @include('partials.sidebar-universal', ['active' => 'item-stok'])

    <main class="flex-1 flex flex-col min-w-0 overflow-y-auto">
        @include('partials.header-cashier')

        <div class="p-4 sm:p-8 space-y-4 shrink-0">
            <div>
                <h2 class="text-2xl font-extrabold text-slate-800 tracking-tight">Item Masuk / Keluar</h2>
                <p class="text-slate-500 text-sm mt-1">Catat barang masuk (tanpa faktur) atau keluar dari gudang. Stok berubah saat dokumen disimpan.</p>
            </div>

            <div class="flex flex-wrap gap-2">
                @foreach($tabs as $type => $t)
                    <button type="button" data-tab="{{ $type }}" class="px-4 py-2 rounded-lg text-xs font-bold border-2 transition-all cursor-pointer">{{ $t[1] }}</button>
                @endforeach
            </div>
            @foreach($tabs as $type => $t)
                <div id="sd-{{ $type }}" class="hidden"></div>
            @endforeach
        </div>
    </main>

    <script src="{{ asset('js/product-picker.js') }}?v={{ filemtime(public_path('js/product-picker.js')) }}"></script>
    <script src="{{ asset('js/stock-document.js') }}?v={{ filemtime(public_path('js/stock-document.js')) }}"></script>
    <script src="{{ asset('js/inline-table-tools.js') }}?v={{ filemtime(public_path('js/inline-table-tools.js')) }}"></script>
    <script>
        // Gudang bawaan = gudang pengguna (K26); pilihan gudang lain tetap sama dengan formulir gudang.
        const MY_WAREHOUSE = @json(auth()->user()->warehouse_id);
        const sdParams = new URLSearchParams(window.location.search);
        const initSdTab = sdParams.get('tab');
        const initSdEditDoc = parseInt(sdParams.get('edit_doc') || '0', 10) || null;
        function showTab(type) {
            document.querySelectorAll('[data-tab]').forEach(b => {
                const on = b.dataset.tab === type;
                b.className = 'px-4 py-2 rounded-lg text-xs font-bold border-2 transition-all cursor-pointer '
                    + (on ? 'border-emerald-600 bg-emerald-50 text-emerald-800' : 'border-slate-200 text-slate-500 hover:border-slate-300');
                const box = document.getElementById('sd-' + b.dataset.tab);
                box.classList.toggle('hidden', !on);
                if (on && !box.dataset.mounted) {
                    box.dataset.mounted = '1';
                    StockDocument.mount(box, { type: b.dataset.tab, defaultWarehouseId: () => MY_WAREHOUSE, initialEditId: b.dataset.tab === initSdTab ? initSdEditDoc : null });
                }
            });
        }
        document.querySelectorAll('[data-tab]').forEach(b => b.addEventListener('click', () => showTab(b.dataset.tab)));
        document.addEventListener('DOMContentLoaded', () => {
            const target = initSdTab && document.querySelector(`[data-tab="${initSdTab}"]`) ? initSdTab : document.querySelector('[data-tab]')?.dataset.tab;
            if (target) showTab(target);
        });
    </script>
    @include('partials.footer-scripts')
</body>
</html>
