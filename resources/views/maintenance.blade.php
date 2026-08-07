@include('partials.head', ['title' => 'Modul Dalam Pengembangan - Bengkel Pro', 'allowedRoles' => ['admin', 'kasir', 'gudang', 'pegawai']])

<body class="h-full bg-slate-50 flex items-center justify-center relative overflow-hidden">

    <!-- Background Blur Decorative Elements -->
    <div class="absolute inset-0 z-0 overflow-hidden pointer-events-none">
        <div class="absolute -top-40 -left-40 w-96 h-96 rounded-full bg-emerald-200/40 blur-3xl"></div>
        <div class="absolute -bottom-40 -right-40 w-[500px] h-[500px] rounded-full bg-indigo-200/30 blur-3xl"></div>
        <div class="absolute top-1/2 left-1/2 -translate-x-1/2 -translate-y-1/2 w-[400px] h-[400px] rounded-full bg-teal-100/20 blur-3xl"></div>
    </div>

    <!-- Main Card -->
    <div class="relative z-10 w-full max-w-lg mx-4 bg-white/95 rounded-[2.5rem] border border-slate-100 shadow-[0_20px_50px_rgba(15,23,42,0.06)] backdrop-blur-md p-8 text-center">
        
        <!-- Icon -->
        <div class="w-20 h-20 mx-auto mb-6 rounded-full bg-amber-50 border border-amber-100 flex items-center justify-center">
            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-10 h-10 text-amber-500">
                <path stroke-linecap="round" stroke-linejoin="round" d="M11.42 15.17 13.03 12l-1.61-3.17M18.25 6.75A6.75 6.75 0 0 0 6.842 18.25M18.25 6.75a6.75 6.75 0 0 1 3.056 11.5M18.25 6.75A6.75 6.75 0 0 0 6.842 18.25M6.842 18.25a6.75 6.75 0 0 1-3.053-11.5M6.842 18.25a6.75 6.75 0 0 0 11.408 0M13 10.75H7m6 4H7" />
            </svg>
        </div>

        <!-- Title -->
        <h2 class="text-2xl font-extrabold text-slate-800 tracking-tight mb-2">
            🚧 Modul Dalam Pengembangan
        </h2>
        <p class="text-slate-500 text-sm leading-relaxed mb-2">
            Modul <span class="font-bold text-slate-700" id="module-name">{{ $moduleName ?? 'ini' }}</span> sedang dalam tahap pengembangan dan akan segera tersedia.
        </p>
        @if(isset($eta))
        <p class="text-xs text-slate-400 mb-6">
            Estimasi ketersediaan: <span class="font-semibold text-emerald-600">{{ $eta }}</span>
        </p>
        @endif

        <!-- Divider -->
        <div class="w-16 h-px bg-slate-200 mx-auto mb-6"></div>

        <!-- Back Button -->
        <a href="{{ auth()->check() ? (auth()->user()->hasRole('super_admin') ? route('dashboard.admin') : (auth()->user()->hasRole('kasir') ? route('dashboard.cashier') : (auth()->user()->hasRole('pegawai') ? route('dashboard.pegawai') : route('dashboard.warehouse')))) : route('choose-role') }}" 
           class="inline-flex items-center gap-2 bg-[#12A26A] hover:bg-[#0e7d51] text-white font-bold py-2.5 px-5 rounded-xl text-sm transition-all shadow-md">
            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" class="w-4 h-4">
                <path stroke-linecap="round" stroke-linejoin="round" d="M10.5 19.5 3 12m0 0 7.5-7.5M3 12h18" />
            </svg>
            Kembali ke Dasbor
        </a>

        <!-- Feature Progress -->
        <div class="mt-8 pt-6 border-t border-slate-100">
            <p class="text-[11px] font-semibold text-slate-400 uppercase tracking-wider mb-4">Progres Pengembangan</p>
            <div class="space-y-3 text-left">
                @php
                    $phases = [
                        ['Phase 1 — Foundation (Auth, RBAC, Entity)', true],
                        ['Phase 2 — Master Data (Produk, Harga)', false],
                        ['Phase 3 — Operations (Customer, Gudang, FIFO)', false],
                        ['Phase 4 — POS (Point of Sales)', false],
                        ['Phase 5 — Financial (Payroll, OPEX)', false],
                        ['Phase 6 — Reporting & Polish', false],
                    ];
                @endphp
                @foreach($phases as $phase)
                <div class="flex items-center gap-3">
                    <span class="w-5 h-5 rounded-full flex items-center justify-center flex-shrink-0 {{ $phase[1] ? 'bg-emerald-100 text-emerald-600' : 'bg-slate-100 text-slate-300' }}">
                        @if($phase[1])
                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="w-3.5 h-3.5">
                                <path fill-rule="evenodd" d="M16.704 4.153a.75.75 0 0 1 .143 1.052l-8 10.5a.75.75 0 0 1-1.127.075l-4.5-4.5a.75.75 0 0 1 1.06-1.06l3.894 3.893 7.48-9.817a.75.75 0 0 1 1.05-.143Z" clip-rule="evenodd" />
                            </svg>
                        @else
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-3 h-3">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" />
                            </svg>
                        @endif
                    </span>
                    <span class="text-xs {{ $phase[1] ? 'text-slate-700 font-semibold' : 'text-slate-400' }}">{{ $phase[0] }}</span>
                    @if($phase[1])
                        <span class="ml-auto text-[10px] font-bold text-emerald-600 bg-emerald-50 px-2 py-0.5 rounded-full">SELESAI</span>
                    @endif
                </div>
                @endforeach
            </div>
        </div>
    </div>

    @include('partials.footer-scripts')
</body>
</html>
