{{-- pl-16 di bawah lg: tombol menu (fixed top-3 left-3 w-10, sidebar-*) menimpa judul di layar HP. Desktop tetap px-8. --}}
<header class="bg-white border-b border-slate-100 pl-16 pr-4 sm:pr-8 lg:px-8 py-5 flex items-center justify-between gap-3 shrink-0">
    <!-- Title -->
    <h1 class="min-w-0 break-words leading-tight text-xl sm:text-2xl font-extrabold text-slate-800 tracking-tight">{{ $title ?? 'Dasbor Pegawai' }}</h1>

    <!-- DateTime badge -->
    <div class="hidden sm:inline-flex shrink-0 items-center gap-2 px-4 py-2 rounded-full bg-slate-100 text-slate-600 text-xs font-semibold border border-slate-200/40">
        <span class="header-date-text">{{ \Carbon\Carbon::now()->locale('id')->translatedFormat('d M Y | H:i') }} WIB</span>
    </div>
</header>

<script>
(function () {
    const els = document.querySelectorAll(".header-date-text");
    if (els.length === 0) return;

    function updateHeaderDates() {
        const now = new Date();
        const full = now.toLocaleDateString('id-ID', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' });
        const compact = now.toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' });
        const timeStr = now.toTimeString().substring(0, 5);
        els.forEach(el => {
            if (el.textContent.includes("|")) {
                el.textContent = compact + " | " + timeStr + " WIB";
            } else {
                el.textContent = full;
            }
        });
    }
    updateHeaderDates();
    setInterval(updateHeaderDates, 60000);
})();
</script>
