@include('partials.head', ['title' => 'Riwayat Pengerjaan - Bengkel Pro', 'allowedRoles' => ['admin', 'pegawai']])

<body class="h-full bg-slate-50 flex flex-col">
    @include('partials.header-pegawai', ['title' => 'Riwayat Pengerjaan'])
    <div class="flex flex-1 overflow-hidden">
        @include('partials.sidebar-pegawai', ['active' => 'riwayat'])
        <main class="flex-1 overflow-y-auto bg-slate-50 flex items-center justify-center relative">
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
                    Modul <span class="font-bold text-slate-700">Riwayat Pengerjaan</span> sedang dalam tahap pengembangan dan akan segera tersedia.
                </p>
                <p class="text-xs text-slate-400 mb-6">
                    Estimasi ketersediaan: <span class="font-semibold text-emerald-600">Juli 2026</span>
                </p>

                <!-- Divider -->
                <div class="w-16 h-px bg-slate-200 mx-auto mb-6"></div>

                <!-- Back Button -->
                <a href="{{ route('dashboard.pegawai') }}" 
                   class="inline-flex items-center gap-2 bg-[#12A26A] hover:bg-[#0e7d51] text-white font-bold py-2.5 px-5 rounded-xl text-sm transition-all shadow-md">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" class="w-4 h-4">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M10.5 19.5 3 12m0 0 7.5-7.5M3 12h18" />
                    </svg>
                    Kembali ke Dasbor
                </a>
            </div>
        </main>
    </div>
</body>
</html>
