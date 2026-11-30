{{-- pl-16 di bawah lg: tombol menu (fixed top-3 left-3 w-10, sidebar-*) menimpa judul di layar HP. Desktop tetap px-8. --}}
<header class="bg-white border-b border-slate-100 pl-16 pr-4 sm:pr-8 lg:px-8 py-5 flex items-center justify-between gap-3 shrink-0">
    <div class="min-w-0 text-slate-600 font-semibold text-sm max-sm:text-xs leading-tight header-date-text">
        {{ \Carbon\Carbon::now()->locale('id')->translatedFormat('l, d F Y') }}
    </div>
    <div>
        <span class="hidden sm:inline-flex items-center gap-1.5 px-4 py-1.5 rounded-full bg-[#006341] text-white text-[11px] font-bold tracking-wider uppercase shadow-inner">
            <span class="relative flex h-2 w-2">
                <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-emerald-400 opacity-75"></span>
                <span class="relative inline-flex rounded-full h-2 w-2 bg-emerald-500"></span>
            </span>
             Sistem Pusat Online
        </span>
    </div>
    <div class="flex items-center gap-4">
        @php
            $userName = auth()->user()->name ?? 'User';
            $initials = mb_substr(collect(explode(' ', trim($userName)))->filter()->map(fn($n) => mb_strtoupper(mb_substr($n, 0, 1)))->implode(''), 0, 2);
            $bgColors = ['bg-emerald-500', 'bg-blue-500', 'bg-purple-500', 'bg-amber-500', 'bg-rose-500'];
            $bgClass = $bgColors[crc32($userName) % count($bgColors)];
        @endphp
        <div class="{{ $bgClass }} w-9 h-9 rounded-full flex items-center justify-center text-white text-xs font-bold border border-slate-200">
            {{ $initials }}
        </div>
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
