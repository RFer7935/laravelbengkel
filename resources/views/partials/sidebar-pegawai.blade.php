<aside class="w-64 lg:w-72 bg-[#13B077] flex flex-col justify-between p-6 text-white shrink-0 h-screen sticky top-0 z-20">
    <!-- Sidebar Brand Header -->
    <div class="flex flex-col flex-1 min-h-0">
        <div class="mb-10 px-2">
            <h1 class="text-2xl font-extrabold tracking-tight">BengkelPro</h1>
            <p class="text-[10px] text-emerald-100/70 font-semibold uppercase tracking-wider mt-0.5">v2.0 Pegawai</p>
        </div>

        <!-- Sidebar Navigation Menu -->
        @php
            $userModules = auth()->user() && auth()->user()->role
                ? auth()->user()->role->permissions()->pluck('name')->toArray()
                : [];
            $isSuperAdmin = auth()->user() && auth()->user()->isSuperAdmin();
        @endphp
        <nav class="space-y-1.5 flex-1 min-h-0 overflow-y-auto">
            <!-- 1. Beranda -->
            <a href="{{ route('dashboard.pegawai') }}" class="flex items-center gap-3 px-4 py-3 {{ ($active ?? '') === 'dasbor' ? 'bg-white/15 text-white font-bold' : 'text-emerald-50/80 hover:text-white hover:bg-white/5' }} rounded-xl transition-all">
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-5 h-5">
                    <path stroke-linecap="round" stroke-linejoin="round" d="m2.25 12 8.954-8.955c.44-.439 1.152-.439 1.591 0L21.75 12M4.5 9.75v10.125c0 .621.504 1.125 1.125 1.125H9.75v-4.875c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125V21h4.125c.621 0 1.125-.504 1.125-1.125V9.75M8.25 21h8.25" />
                </svg>
                <span class="text-sm font-medium">Beranda</span>
            </a>

            <!-- 2. Antrean Servis -->
            @if($isSuperAdmin || in_array('module_antrean', $userModules))
                <a href="{{ route('pegawai.antrean') }}" class="flex items-center gap-3 px-4 py-3 {{ ($active ?? '') === 'antrean' ? 'bg-white/15 text-white font-bold' : 'text-emerald-50/80 hover:text-white hover:bg-white/5' }} rounded-xl transition-all">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-5 h-5">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" />
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 10v4l2 2" />
                    </svg>
                    <span class="text-sm font-medium">Antrean Servis</span>
                </a>
            @endif

            <!-- 3. Riwayat Pengerjaan -->
            <a href="{{ route('pegawai.riwayat') }}" class="flex items-center gap-3 px-4 py-3 {{ ($active ?? '') === 'riwayat' ? 'bg-white/15 text-white font-bold' : 'text-emerald-50/80 hover:text-white hover:bg-white/5' }} rounded-xl transition-all">
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-5 h-5">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M19 21H5a2 2 0 0 1-2-2V7a2 2 0 0 1 2-2h7.59a2 2 0 0 1 1.41.59l4.41 4.41A2 2 0 0 1 19 10.41V19a2 2 0 0 1-2 2Z" />
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 11h6M9 15h6M9 7h6" />
                </svg>
                <span class="text-sm font-medium">Riwayat Pengerjaan</span>
            </a>

            <!-- 4. Cek Stok -->
            <a href="{{ route('pegawai.stok') }}" class="flex items-center gap-3 px-4 py-3 {{ ($active ?? '') === 'stok' ? 'bg-white/15 text-white font-bold' : 'text-emerald-50/80 hover:text-white hover:bg-white/5' }} rounded-xl transition-all">
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-5 h-5">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35m1.14-4.65A7.5 7.5 0 1 1 10.5 3a7.5 7.5 0 0 1 7.5 7.5Z" />
                </svg>
                <span class="text-sm font-medium">Cek Stok</span>
            </a>
        </nav>
    </div>

    <!-- Sidebar Footer -->
    <div class="border-t border-emerald-400/30 pt-5 flex items-center justify-between shrink-0">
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
</aside>
