<!DOCTYPE html>
<html lang="id" class="h-full">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pilih Peran - Bengkel Pro</title>
    <!-- Google Fonts: Inter & Plus Jakarta Sans -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800&family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    
    @vite(['resources/css/app.css'])

    <style>
        body {
            font-family: 'Plus Jakarta Sans', 'Inter', sans-serif;
        }
    </style>
</head>
<body class="h-full bg-slate-50 overflow-x-hidden overflow-y-auto flex justify-center py-3 relative">
    
    <!-- Background Blur Decorative Elements (Premium Glassmorphism Backdrop) -->
    <div class="fixed inset-0 z-0 overflow-hidden pointer-events-none">
        <!-- Floating Blur Gradient 1 (Mint / Teal) -->
        <div class="absolute -top-40 -left-40 w-96 h-96 rounded-full bg-emerald-200/40 blur-3xl"></div>
        <!-- Floating Blur Gradient 2 (Blue / Indigo) -->
        <div class="absolute -bottom-40 -right-40 w-[500px] h-[500px] rounded-full bg-indigo-200/30 blur-3xl"></div>
        <!-- Floating Blur Gradient 3 (Center Soft Glow) -->
        <div class="absolute top-1/2 left-1/2 -translate-x-1/2 -translate-y-1/2 w-[600px] h-[600px] rounded-full bg-teal-100/20 blur-3xl"></div>

        <!-- Mock Background Dashboard Cards to mimic the screenshot's depth and realistic context -->
        <div class="absolute top-[20%] left-[10%] w-[320px] h-[220px] bg-emerald-600/10 rounded-2xl border border-emerald-500/10 shadow-lg blur-[2px] opacity-70 transform -rotate-6 hidden lg:block">
            <div class="p-6">
                <div class="w-32 h-6 bg-emerald-600/20 rounded-md mb-4"></div>
                <div class="w-48 h-4 bg-emerald-600/10 rounded-md mb-2"></div>
                <div class="w-24 h-4 bg-emerald-600/10 rounded-md"></div>
            </div>
        </div>

        <div class="absolute bottom-[20%] right-[10%] w-[360px] h-[240px] bg-slate-200/40 rounded-2xl border border-slate-300/20 shadow-xl blur-[3px] opacity-60 transform rotate-3 hidden lg:block">
            <div class="p-6">
                <div class="w-12 h-12 bg-slate-300/40 rounded-full mb-4"></div>
                <div class="w-56 h-6 bg-slate-300/30 rounded-md mb-3"></div>
                <div class="w-40 h-4 bg-slate-300/20 rounded-md"></div>
            </div>
        </div>
    </div>

    <!-- Main Card Container -->
    <div class="relative z-10 w-full max-w-md land:max-w-2xl mx-4 my-auto bg-white/95 rounded-[2.5rem] land:rounded-3xl border border-slate-100 shadow-[0_20px_50px_rgba(15,23,42,0.06)] backdrop-blur-md overflow-hidden flex flex-col transition-all duration-300">
        
        <!-- Header Section -->
        <div class="px-8 pt-10 pb-6 land:px-5 land:pt-3 land:pb-2 text-center">
            <!-- Green Avatar Circle -->
            <div class="w-14 h-14 bg-emerald-50 border border-emerald-100/60 rounded-full flex items-center justify-center mx-auto mb-4 text-emerald-600 shadow-inner land:hidden">
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-6 h-6">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 6a3.75 3.75 0 1 1-7.5 0 3.75 3.75 0 0 1 7.5 0ZM4.501 20.118a7.5 7.5 0 0 1 14.998 0A17.933 17.933 0 0 1 12 21.75c-2.676 0-5.216-.584-7.499-1.632Z" />
                </svg>
            </div>
            
            <h1 class="text-2xl land:text-lg font-bold text-slate-800 tracking-tight">
                Selamat datang, {{ Auth::user() ? Auth::user()->name : 'Budi' }}
            </h1>
            <p class="mt-2 land:mt-0.5 text-sm land:text-xs text-slate-500 max-w-[280px] land:max-w-none mx-auto leading-relaxed">
                Silakan pilih peran Anda untuk memulai sesi kerja hari ini.
            </p>
        </div>

        <!-- Role List Section -->
        <div class="px-8 pb-8 space-y-4 land:grid land:grid-cols-2 land:gap-2 land:space-y-0 land:px-5 land:pb-3">
            
            <!-- 1. Kasir / Frontdesk -->
            <a href="{{ route('login', ['peran' => 'kasir']) }}" class="group flex items-center p-4 land:p-2.5 bg-slate-50/60 border border-slate-100 rounded-2xl transition-all duration-300 hover:bg-indigo-50/30 hover:border-indigo-100 hover:shadow-md hover:-translate-y-0.5">
                <!-- Icon wrapper with light blue/indigo bg -->
                <div class="w-12 h-12 land:w-9 land:h-9 bg-indigo-50 rounded-xl flex items-center justify-center text-indigo-600 group-hover:bg-indigo-100/80 transition-colors duration-300 shrink-0">
                    <!-- Cashier / Cash Register Icon -->
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-6 h-6">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 18.75a60.07 60.07 0 0 1 15.797 2.101c.727.198 1.453-.342 1.453-1.096V18.75M3.75 4.5h16.5M5.25 7.5h13.5m-12 9h10.5M5.25 10.5h13.5m-13.5 3h13.5m-6 3h.008v.008H12v-.008Z" />
                    </svg>
                </div>
                <!-- Content text -->
                <div class="ml-4 mr-2 land:ml-3 land:min-w-0 text-left flex-1">
                    <h3 class="text-sm font-semibold text-slate-800">Kasir/Frontdesk</h3>
                    <p class="text-xs text-slate-500 mt-0.5">Kelola transaksi dan pelanggan</p>
                </div>
                <!-- Chevron Right -->
                <div class="text-slate-400 group-hover:text-indigo-500 transition-colors duration-300">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-4 h-4">
                        <path stroke-linecap="round" stroke-linejoin="round" d="m8.25 4.5 7.5 7.5-7.5 7.5" />
                    </svg>
                </div>
            </a>

            <!-- 2. Pegawai -->
            <a href="{{ route('login', ['peran' => 'pegawai']) }}" class="group flex items-center p-4 land:p-2.5 bg-slate-50/60 border border-slate-100 rounded-2xl transition-all duration-300 hover:bg-indigo-50/30 hover:border-indigo-100 hover:shadow-md hover:-translate-y-0.5">
                <!-- Icon wrapper -->
                <div class="w-12 h-12 land:w-9 land:h-9 bg-indigo-50 rounded-xl flex items-center justify-center text-indigo-600 group-hover:bg-indigo-100/80 transition-colors duration-300 shrink-0">
                    <!-- Wrench Icon -->
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-6 h-6">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M11.42 15.17 17.25 21A2.652 2.652 0 0 0 21 17.25l-5.877-5.877M11.42 15.17l2.496-3.03c.317-.384.74-.626 1.208-.766l.002-.001a1.56 1.56 0 0 1 1.883 1.882l-.001.002c-.14.468-.382.89-.766 1.208l-3.03 2.496ZM11.42 15.17 9.17 11.42m0 0L3.75 6a2.652 2.652 0 0 1 3.75-3.75l5.42 5.42m-3.75 3.75 3.03-2.496c.384-.317.626-.74.766-1.208l.001-.002a1.56 1.56 0 0 0-1.882-1.883l-.002.001c-.468.14-.89.382-1.208.766L9.17 11.42" />
                    </svg>
                </div>
                <!-- Content text -->
                <div class="ml-4 mr-2 land:ml-3 land:min-w-0 text-left flex-1">
                    <h3 class="text-sm font-semibold text-slate-800">Pegawai</h3>
                    <p class="text-xs text-slate-500 mt-0.5">Absensi dan informasi kasbon pegawai</p>
                </div>
                <!-- Chevron Right -->
                <div class="text-slate-400 group-hover:text-indigo-500 transition-colors duration-300">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-4 h-4">
                        <path stroke-linecap="round" stroke-linejoin="round" d="m8.25 4.5 7.5 7.5-7.5 7.5" />
                    </svg>
                </div>
            </a>

            <!-- 3. Staf Gudang -->
            <a href="{{ route('login', ['peran' => 'gudang']) }}" class="group flex items-center p-4 land:p-2.5 bg-slate-50/60 border border-slate-100 rounded-2xl transition-all duration-300 hover:bg-indigo-50/30 hover:border-indigo-100 hover:shadow-md hover:-translate-y-0.5">
                <!-- Icon wrapper -->
                <div class="w-12 h-12 land:w-9 land:h-9 bg-indigo-50 rounded-xl flex items-center justify-center text-indigo-600 group-hover:bg-indigo-100/80 transition-colors duration-300 shrink-0">
                    <!-- Package / Warehouse Box Icon -->
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-6 h-6">
                        <path stroke-linecap="round" stroke-linejoin="round" d="m21 7.5-9-5.25L3 7.5m18 0-9 5.25m9-5.25v9l-9 5.25M3 7.5l9 5.25M3 7.5v9l9 5.25m0-9v9" />
                    </svg>
                </div>
                <!-- Content text -->
                <div class="ml-4 mr-2 land:ml-3 land:min-w-0 text-left flex-1">
                    <h3 class="text-sm font-semibold text-slate-800">Staf Gudang</h3>
                    <p class="text-xs text-slate-500 mt-0.5">Cek stok suku cadang dan inventaris</p>
                </div>
                <!-- Chevron Right -->
                <div class="text-slate-400 group-hover:text-indigo-500 transition-colors duration-300">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-4 h-4">
                        <path stroke-linecap="round" stroke-linejoin="round" d="m8.25 4.5 7.5 7.5-7.5 7.5" />
                    </svg>
                </div>
            </a>

            <!-- 4. Admin/Super Admin -->
            <a href="{{ route('login', ['peran' => 'admin']) }}" class="group flex items-center p-4 land:p-2.5 bg-slate-50/60 border border-slate-100 rounded-2xl transition-all duration-300 hover:bg-indigo-50/30 hover:border-indigo-100 hover:shadow-md hover:-translate-y-0.5">
                <!-- Icon wrapper -->
                <div class="w-12 h-12 land:w-9 land:h-9 bg-indigo-50 rounded-xl flex items-center justify-center text-indigo-600 group-hover:bg-indigo-100/80 transition-colors duration-300 shrink-0">
                    <!-- Chart Icon -->
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-6 h-6">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M7.5 14.25v2.25m3-4.5v4.5m3-6.75v6.75m3-9v9M6 20.25h12A2.25 2.25 0 0 0 20.25 18V6A2.25 2.25 0 0 0 18 3.75H6A2.25 2.25 0 0 0 3.75 6v12A2.25 2.25 0 0 0 6 20.25Z" />
                    </svg>
                </div>
                <!-- Content text -->
                <div class="ml-4 mr-2 land:ml-3 land:min-w-0 text-left flex-1">
                    <h3 class="text-sm font-semibold text-slate-800">Admin/Super Admin</h3>
                    <p class="text-xs text-slate-500 mt-0.5">Laporan performa dan pengaturan sistem</p>
                </div>
                <!-- Chevron Right -->
                <div class="text-slate-400 group-hover:text-indigo-500 transition-colors duration-300">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-4 h-4">
                        <path stroke-linecap="round" stroke-linejoin="round" d="m8.25 4.5 7.5 7.5-7.5 7.5" />
                    </svg>
                </div>
            </a>

        </div>

        <!-- Footer Section -->
        <div class="border-t border-slate-100 bg-slate-50/70 py-4 px-8 land:py-2 land:px-5 flex items-center justify-between text-xs text-slate-500">
            <!-- Keluar Sesi Button -->
            <form method="POST" action="{{ route('logout') }}">@csrf<button type="submit" class="flex items-center gap-2 hover:text-slate-700 transition-colors duration-200">
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-4 h-4">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 9V5.25A2.25 2.25 0 0 0 13.5 3h-6a2.25 2.25 0 0 0-2.25 2.25v13.5A2.25 2.25 0 0 0 7.5 21h6a2.25 2.25 0 0 0 2.25-2.25V15M12 9l-3 3m0 0 3 3m-3-3h12.75" />
                </svg>
                <span class="font-medium">Keluar Sesi</span>
            </button></form>
            
            <!-- Server Status -->
            <div class="flex items-center gap-1.5 font-semibold text-slate-400 tracking-wider">
                <span class="relative flex h-2 w-2">
                    <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-emerald-400 opacity-75"></span>
                    <span class="relative inline-flex rounded-full h-2 w-2 bg-emerald-500"></span>
                </span>
                <span>SERVER: ID-JKT-01</span>
            </div>
        </div>

    </div>

    <!-- Script to initialize default users -->
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const defaultUsers = [
                { username: "admin_bengkel", password: "password123", role: "admin", name: "Budi Santoso" },
                { username: "kasir_bengkel", password: "password123", role: "kasir", name: "Rian Hidayat" },
                { username: "gudang_bengkel", password: "password123", role: "gudang", name: "Slamet Riadi" }
            ];
            if (!localStorage.getItem("bengkel_users")) {
                localStorage.setItem("bengkel_users", JSON.stringify(defaultUsers));
            }
        });
    </script>
</body>
</html>

