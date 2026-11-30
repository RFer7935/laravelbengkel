{{-- pl-16 di bawah lg: tombol menu (fixed top-3 left-3 w-10, sidebar-*) menimpa judul di layar HP. Desktop tetap px-8. --}}
<header class="bg-white border-b border-slate-100 pl-16 pr-4 sm:pr-8 lg:px-8 py-5 flex items-center justify-between gap-3 shrink-0">
    <!-- Date Title / POS Title -->
    @if(isset($is_pos) && $is_pos)
    <h1 class="whitespace-nowrap text-lg sm:text-2xl font-extrabold text-slate-800 tracking-tight">Point of Sale</h1>
    @else
    <div class="min-w-0 text-slate-600 font-semibold text-sm max-sm:text-xs leading-tight header-date-text">
        {{ \Carbon\Carbon::now()->locale('id')->translatedFormat('l, d F Y') }}
    </div>
    @endif

    @if(isset($is_pos) && $is_pos)
    <div class="flex items-center gap-2 sm:gap-4 shrink-0">
        <!-- DateTime badge -->
        <div class="hidden sm:inline-flex items-center gap-2 px-4 py-2 rounded-full bg-slate-100 text-slate-600 text-xs font-semibold select-none border border-slate-200/40">
            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-4 h-4">
                <path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 0 1 2.25-2.25h13.5A2.25 2.25 0 0 1 21 7.5v11.25m-18 0A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75" />
            </svg>
            <span class="header-date-text">{{ \Carbon\Carbon::now()->locale('id')->translatedFormat('d M Y | H:i') }} WIB</span>
        </div>

        <!-- Last History Button -->
        <button aria-label="Riwayat Terakhir" class="inline-flex shrink-0 items-center gap-2 px-3 sm:px-5 py-2.5 rounded-xl bg-[#005D3F] hover:bg-[#004A32] text-white text-xs font-bold transition-all shadow-md shadow-emerald-950/15 cursor-pointer">
            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" class="w-4 h-4">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" />
            </svg>
            <span class="max-sm:sr-only whitespace-nowrap">Riwayat Terakhir</span>
        </button>
    </div>
    @else
    <!-- Shop Status Badge -->
    <div>
        <span class="hidden sm:inline-flex items-center gap-1.5 px-4 py-1.5 rounded-full bg-[#006341] text-white text-[11px] font-bold tracking-wider uppercase shadow-inner">
            <span class="relative flex h-2 w-2">
                <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-emerald-400 opacity-75"></span>
                <span class="relative inline-flex rounded-full h-2 w-2 bg-emerald-500"></span>
            </span>
            Bengkel Buka
        </span>
    </div>

    <!-- Profile and Notifications -->
    <div class="flex items-center gap-4">
        <!-- Notification Bell -->
        <button class="relative p-2 text-slate-400 hover:text-slate-600 transition-colors focus:outline-none">
            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-6 h-6">
                <path stroke-linecap="round" stroke-linejoin="round" d="M14.857 17.082a9.013 9.013 0 0 1-5.1-.51C7.53 15.9 7 14.17 7 12.3V9.8a5 5 0 0 1 10 0v2.5c0 1.87-.53 3.6-1.757 4.282M14.857 17.082a23.19 23.19 0 0 1-5.714 0m5.714 0a3 3 0 1 1-5.714 0m5.714 0a3 3 0 1 1-5.714 0M3.124 7.5A10.74 10.74 0 0 1 12 3c3.5 0 6.64 1.67 8.876 4.3" />
            </svg>
            <span class="absolute top-1.5 right-1.5 flex h-2 w-2">
                <span class="relative inline-flex rounded-full h-2 w-2 bg-rose-500"></span>
            </span>
        </button>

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
    </div>
    @endif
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
