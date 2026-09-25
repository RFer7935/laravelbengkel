<header class="bg-white border-b border-slate-100 px-8 py-5 flex items-center justify-between shrink-0">
    <!-- Title -->
    <h1 class="text-2xl font-extrabold text-slate-800 tracking-tight">{{ $title ?? 'Gudang' }}</h1>

    <div class="flex items-center gap-3">
        <!-- Warehouse switcher -->
        <div class="inline-flex items-center gap-2 px-3 py-1.5 rounded-full bg-slate-100 border border-slate-200/40">
            <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wide">Gudang</span>
            <select id="warehouse-switcher" class="bg-transparent text-xs font-semibold text-slate-700 focus:outline-none cursor-pointer max-w-[160px]">
                <option value="">Semua Gudang</option>
            </select>
        </div>

        <!-- DateTime badge -->
        <div class="inline-flex items-center gap-2 px-4 py-2 rounded-full bg-slate-100 text-slate-600 text-xs font-semibold border border-slate-200/40">
            <span class="header-date-text">{{ \Carbon\Carbon::now()->locale('id')->translatedFormat('d M Y | H:i') }} WIB</span>
        </div>
    </div>
</header>

<script>
(function () {
    const select = document.getElementById('warehouse-switcher');
    if (!select) return;

    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

    async function loadSwitcher() {
        try {
            const res = await fetch('/api/warehouse/active-entity');
            if (!res.ok) return;
            const data = await res.json();

            data.warehouses.forEach(w => {
                const opt = document.createElement('option');
                opt.value = w.id;
                const label = w.name + ' (' + w.code + ')';
                opt.textContent = label;
                select.appendChild(opt);
            });

            select.value = data.warehouse_id ?? '';
        } catch (e) {
            console.error('loadSwitcher:', e);
        }
    }

    select.addEventListener('change', async function () {
        try {
            const res = await fetch('/api/warehouse/active-entity', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                },
                body: JSON.stringify({ warehouse_id: select.value || null }),
            });
            if (!res.ok) throw new Error('Gagal mengganti gudang aktif');
            window.location.reload();
        } catch (e) {
            console.error('warehouse-switcher change:', e);
            alert('Gagal mengganti gudang aktif. Silakan coba lagi.');
        }
    });

    loadSwitcher();
})();

(function () {
    const dateTexts = document.querySelectorAll(".header-date-text");
    if (dateTexts.length === 0) return;

    function updateHeaderDates() {
        const now = new Date();
        const shortDateStr = now.toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' });
        const timeStr = now.toTimeString().substring(0, 5);
        dateTexts.forEach(el => {
            if (el.textContent.includes("|")) {
                el.textContent = shortDateStr + " | " + timeStr + " WIB";
            }
        });
    }
    updateHeaderDates();
    setInterval(updateHeaderDates, 60000);
})();
</script>
