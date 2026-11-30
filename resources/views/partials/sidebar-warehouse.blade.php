<button type="button"
    data-sidebar-toggle
    aria-label="Buka menu"
    aria-expanded="false"
    class="lg:hidden fixed top-1 left-3 land:w-9 land:h-9 z-40 w-10 h-10 flex items-center justify-center rounded-full bg-white text-[#13B077] shadow-lg ring-2 ring-white/50">
    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-5 h-5">
        <path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h16" />
    </svg>
</button>

<div data-sidebar-backdrop
    class="lg:hidden fixed inset-0 bg-black/40 z-30 hidden"></div>

<aside data-sidebar
    class="bg-[#13B077] flex flex-col justify-between p-6 text-white shrink-0 h-dvh land:p-3
           fixed inset-y-0 left-0 -translate-x-full z-40 w-64 transition-transform duration-300 ease-in-out
           lg:sticky lg:top-0 lg:translate-x-0 lg:w-72 lg:z-20 lg:h-screen">
    <!-- Sidebar Brand Header -->
    <div class="flex flex-col flex-1 min-h-0">
        <div class="mb-10 land:mb-2 px-2">
            <h1 class="text-2xl font-extrabold tracking-tight">BengkelPro</h1>
            <p class="text-[10px] text-emerald-100/70 font-semibold uppercase tracking-wider mt-0.5">v2.0 Professional</p>
        </div>

        <!-- Sidebar Navigation Menu -->
        @php
            $userModules = auth()->user() && auth()->user()->role
                ? auth()->user()->role->permissions()->pluck('name')->toArray()
                : [];
            $isSuperAdmin = auth()->user() && auth()->user()->isSuperAdmin();
        @endphp
        <nav class="sidebar-nav space-y-1.5 flex-1 min-h-0 overflow-y-auto">
            <!-- 1. Beranda -->
            <a href="{{ route('dashboard.warehouse') }}" class="flex items-center gap-3 px-4 py-3 {{ ($active ?? '') === 'dasbor' ? 'bg-white/15 text-white font-bold' : 'text-emerald-50/80 hover:text-white hover:bg-white/5' }} rounded-xl transition-all">
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-5 h-5">
                    <path stroke-linecap="round" stroke-linejoin="round" d="m2.25 12 8.954-8.955c.44-.439 1.152-.439 1.591 0L21.75 12M4.5 9.75v10.125c0 .621.504 1.125 1.125 1.125H9.75v-4.875c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125V21h4.125c.621 0 1.125-.504 1.125-1.125V9.75M8.25 21h8.25" />
                </svg>
                <span class="text-sm font-medium">Beranda</span>
            </a>

            <!-- 2. Penerimaan Barang -->
            <a href="{{ route('warehouse.receiving') }}" class="flex items-center gap-3 px-4 py-3 {{ ($active ?? '') === 'penerimaan' ? 'bg-white/15 text-white font-bold' : 'text-emerald-50/80 hover:text-white hover:bg-white/5' }} rounded-xl transition-all">
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-5 h-5">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75V16.5M16.5 12 12 16.5m0 0L7.5 12m4.5 4.5V3" />
                </svg>
                <span class="text-sm font-medium">Penerimaan Barang</span>
            </a>

            <!-- 3. Transfer Item Antar Gudang -->
            <a href="{{ route('warehouse.transfer') }}" class="flex items-center gap-3 px-4 py-3 {{ ($active ?? '') === 'rak' ? 'bg-white/15 text-white font-bold' : 'text-emerald-50/80 hover:text-white hover:bg-white/5' }} rounded-xl transition-all">
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-5 h-5">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M7.5 21 3 16.5m0 0L7.5 12M3 16.5h13.5m0-13.5L21 7.5m0 0L16.5 12M21 7.5H7.5" />
                </svg>
                <span class="text-sm font-medium">Transfer Item Antar Gudang</span>
            </a>

            <!-- 4. Stock Opname -->
            <a href="{{ route('warehouse.stock-opname') }}" class="flex items-center gap-3 px-4 py-3 {{ ($active ?? '') === 'stock-opname' ? 'bg-white/15 text-white font-bold' : 'text-emerald-50/80 hover:text-white hover:bg-white/5' }} rounded-xl transition-all">
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-5 h-5">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h3.75M9 15h3.75M9 18h3.75m3 .75H18a2.25 2.25 0 0 0 2.25-2.25V6.108c0-1.135-.845-2.098-1.976-2.192a48.424 48.424 0 0 0-1.123-.08m-5.801 0c-.065.21-.1.433-.1.664 0 .414.336.75.75.75h4.5a.75.75 0 0 0 .75-.75 2.25 2.25 0 0 0-.1-.664m-5.8 0A2.251 2.251 0 0 1 13.5 2.25H15c1.03 0 1.9.693 2.166 1.638m-7.377 12.408-.077.077c-.3.3-.777.285-1.07-.034l-2.25-2.25a.75.75 0 1 1 1.06-1.06l1.72 1.72 8.28-8.28a.75.75 0 1 1 1.06 1.06l-9.13 9.13Z" />
                </svg>
                <span class="text-sm font-medium">Stock Opname</span>
            </a>

            <!-- 5. Laporan Stok -->
            <a href="{{ route('warehouse.stock-report') }}" class="flex items-center gap-3 px-4 py-3 {{ ($active ?? '') === 'stock-report' ? 'bg-white/15 text-white font-bold' : 'text-emerald-50/80 hover:text-white hover:bg-white/5' }} rounded-xl transition-all">
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-5 h-5">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M7.5 14.25v2.25m3-4.5v4.5m3-6.75v6.75m3-9v9M6 20.25h12A2.25 2.25 0 0 0 20.25 18V6A2.25 2.25 0 0 0 18 3.75H6A2.25 2.25 0 0 0 3.75 6v12A2.25 2.25 0 0 0 6 20.25Z" />
                </svg>
                <span class="text-sm font-medium">Laporan Stok</span>
            </a>

            <!-- 6. Data Master -->
            @if($isSuperAdmin || in_array('module_master_data', $userModules))
                <a href="{{ route('admin.master-data') }}" class="flex items-center gap-3 px-4 py-3 {{ ($active ?? '') === 'master-data' ? 'bg-white/15 text-white font-bold' : 'text-emerald-50/80 hover:text-white hover:bg-white/5' }} rounded-xl transition-all">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-5 h-5">
                        <path stroke-linecap="round" stroke-linejoin="round" d="m21 7.5-9-5.25L3 7.5m18 0-9 5.25m9-5.25v9l-9 5.25M3 7.5l9 5.25M3 7.5v9l9 5.25m0-9v9" />
                    </svg>
                    <span class="text-sm font-medium">Data Master</span>
                </a>
            @endif
        </nav>
    </div>

    <!-- Sidebar Footer -->
    <div class="border-t border-emerald-400/30 pt-5 land:pt-2 flex items-center justify-between shrink-0">
        <div class="flex items-center gap-3">
            @php
                $userName = auth()->user()->name ?? 'User';
                $initials = mb_substr(collect(explode(' ', trim($userName)))->filter()->map(fn($n) => mb_strtoupper(mb_substr($n, 0, 1)))->implode(''), 0, 2);
                $bgColors = ['bg-emerald-500', 'bg-blue-500', 'bg-purple-500', 'bg-amber-500', 'bg-rose-500'];
                $bgClass = $bgColors[crc32($userName) % count($bgColors)];
            @endphp
            <div class="{{ $bgClass }} w-9 h-9 rounded-full flex items-center justify-center text-white text-xs font-bold border border-emerald-400/20">
                {{ $initials }}
            </div>
            <div class="text-left">
                <h4 class="text-xs font-bold text-white leading-none">{{ auth()->user()->name }}</h4>
                <span class="text-[10px] text-emerald-100/70 mt-1 block">{{ auth()->user()->role ? auth()->user()->role->label : '' }}</span>
            </div>
        </div>
        <form id="logout-form" action="{{ route('logout') }}" method="POST" class="hidden">
            @csrf
        </form>
        <a href="#" onclick="event.preventDefault(); document.getElementById('logout-form').submit();" class="p-1.5 text-emerald-100 hover:text-white hover:bg-white/10 rounded-lg transition-all" title="Keluar">
            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-5 h-5">
                <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 9V5.25A2.25 2.25 0 0 0 13.5 3h-6a2.25 2.25 0 0 0-2.25 2.25v13.5A2.25 2.25 0 0 0 7.5 21h6a2.25 2.25 0 0 0 2.25-2.25V15M12 9l-3 3m0 0 3 3m-3-3h12.75" />
            </svg>
        </a>
    </div>
    <p class="text-[10px] text-emerald-100/50 mt-3 land:mt-1 shrink-0">Versi {{ config('app.version') }}</p>
</aside>

<style>
/* margin (bukan padding): area scroll main mulai di bawah tombol menu, isi tak pernah lewat di bawahnya */
@media (max-width: 1023px) {
    main { margin-top: 3rem; }
}
@media (max-width: 1023px) and (orientation: landscape) and (max-height: 500px) {
    main { margin-top: 2.5rem; }
}
</style>

<script>
(function () {
    var root = (document.currentScript && document.currentScript.parentNode) || document;
    var btn = root.querySelector('[data-sidebar-toggle]');
    var sidebar = root.querySelector('[data-sidebar]');
    var backdrop = root.querySelector('[data-sidebar-backdrop]');
    if (!btn || !sidebar) return;
    function isDesktop() { return window.matchMedia('(min-width: 1024px)').matches; }
    function open() {
        sidebar.classList.remove('-translate-x-full');
        btn.style.left = '17rem';
        btn.setAttribute('aria-label', 'Tutup menu');
        btn.setAttribute('aria-expanded', 'true');
        if (backdrop) backdrop.classList.remove('hidden');
        var act = sidebar.querySelector('.sidebar-nav .bg-white\\/15'); // menu aktif harus terlihat di HP landscape
        if (act) act.scrollIntoView({ block: 'nearest' });
    }
    function close() {
        sidebar.classList.add('-translate-x-full');
        btn.style.left = '';
        btn.setAttribute('aria-label', 'Buka menu');
        btn.setAttribute('aria-expanded', 'false');
        if (backdrop) backdrop.classList.add('hidden');
    }
    btn.addEventListener('click', function (e) {
        e.stopPropagation();
        sidebar.classList.contains('-translate-x-full') ? open() : close();
    });
    if (backdrop) backdrop.addEventListener('click', close);
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') close(); });
    window.addEventListener('resize', function () { if (isDesktop()) close(); });
})();
</script>
