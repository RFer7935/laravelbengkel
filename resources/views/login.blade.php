<!DOCTYPE html>
<html lang="id" class="h-full">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Masuk - Bengkel Pro</title>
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
<body class="h-full bg-slate-50 overflow-hidden flex flex-col md:flex-row relative">

    <!-- Left Pane: Brand Panel (Visible on md and larger) -->
    <div class="hidden md:flex land:hidden! md:w-[42%] lg:w-[40%] xl:w-[35%] bg-[#005F3F] relative items-center justify-center text-center p-8 z-10 overflow-hidden">
        <!-- Blur Glow Effect in background -->
        <div class="absolute -top-20 -left-20 w-96 h-96 rounded-full bg-emerald-400/10 blur-3xl pointer-events-none"></div>
        <div class="absolute -bottom-25 -right-25 w-96 h-96 rounded-full bg-emerald-300/5 blur-3xl pointer-events-none"></div>

        <!-- Center Content -->
        <div class="relative z-20 flex flex-col items-center">
            <!-- Abstract Motor Wrench/Link Logo -->
            <div class="w-24 h-24 mb-6 opacity-90 flex items-center justify-center text-emerald-400">
                <!-- SVG mimicking the exact abstract shape from the screenshot -->
                <svg viewBox="0 0 100 100" fill="none" xmlns="http://www.w3.org/2000/svg" class="w-20 h-20">
                    <circle cx="50" cy="50" r="16" stroke="currentColor" stroke-width="8" class="opacity-30" />
                    <!-- Diagonal wrench/link elements -->
                    <rect x="35" y="45" width="30" height="10" rx="5" transform="rotate(-45 50 50)" fill="currentColor" />
                    <circle cx="36" cy="36" r="10" fill="currentColor" />
                    <circle cx="36" cy="36" r="4" fill="#005F3F" />
                    <circle cx="64" cy="64" r="10" fill="currentColor" />
                    <circle cx="64" cy="64" r="4" fill="#005F3F" />
                    <!-- Minor accent dots -->
                    <circle cx="24" cy="50" r="5" fill="currentColor" class="opacity-40" />
                    <circle cx="76" cy="50" r="5" fill="currentColor" class="opacity-40" />
                </svg>
            </div>

            <h1 class="text-3xl font-extrabold text-white tracking-tight">BengkelPro</h1>
            <p class="mt-2 text-sm text-emerald-200/80 max-w-[240px] leading-relaxed">
                Sistem manajemen bengkel motor
            </p>
        </div>
    </div>

    <!-- Mobile Header (Visible on small screens only) -->
    <div class="flex md:hidden land:hidden! bg-[#005F3F] items-center px-4 py-5 gap-3 justify-between relative overflow-hidden shrink-0">
        <div class="absolute -top-10 -left-10 w-48 h-48 rounded-full bg-emerald-400/10 blur-2xl pointer-events-none"></div>
        <div class="flex items-center gap-3 relative z-10 shrink-0">
            <svg viewBox="0 0 100 100" fill="none" xmlns="http://www.w3.org/2000/svg" class="w-8 h-8 text-emerald-400">
                <rect x="35" y="45" width="30" height="10" rx="5" transform="rotate(-45 50 50)" fill="currentColor" />
                <circle cx="36" cy="36" r="10" fill="currentColor" />
                <circle cx="64" cy="64" r="10" fill="currentColor" />
            </svg>
            <span class="text-lg font-bold text-white tracking-tight">BengkelPro</span>
        </div>
        <span class="text-xs text-emerald-200/90 relative z-10 min-w-0 text-right leading-tight">Sistem Manajemen</span>
    </div>

    <!-- Right Pane: Login Form Panel -->
    <div class="flex-1 bg-[#F8FAFC] flex justify-center p-6 land:p-3 relative overflow-y-auto min-h-0">
        
        <!-- Login Card -->
        <div class="w-full max-w-md land:max-w-xl bg-white rounded-2xl border border-slate-100 shadow-[0_15px_40px_rgba(15,23,42,0.04)] p-8 md:p-10 land:p-4! relative z-10 my-auto">
            
            @php
                $peran = request()->get('peran', 'admin');
                
                $peranTitle = match($peran) {
                    'kasir' => 'Kasir/Frontdesk',
                    'pegawai' => 'Pegawai',
                    'gudang' => 'Staf Gudang',
                    default => 'Admin/Super Admin'
                };

                $peranSubtitle = match($peran) {
                    'kasir' => 'Silakan masukkan akun kasir/frontdesk Anda',
                    'pegawai' => 'Silakan masukkan akun pegawai Anda',
                    'gudang' => 'Silakan masukkan akun staf gudang Anda',
                    default => 'Silakan masukkan akun administratif Anda'
                };
            @endphp

            <!-- Back to Role Selection link -->
            <a href="{{ route('choose-role') }}" class="inline-flex items-center gap-1.5 text-xs font-semibold text-slate-400 hover:text-slate-600 mb-4 land:mb-2 transition-colors">
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" class="w-3.5 h-3.5">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M10.5 19.5 3 12m0 0 7.5-7.5M3 12h18" />
                </svg>
                <span>Kembali ke Pilih Peran</span>
            </a>

            <!-- Card Header -->
            <div class="mb-8 land:mb-3">
                <h2 class="text-2xl land:text-lg font-bold text-slate-800 tracking-tight">Masuk ke Sistem</h2>
                <div class="flex items-center gap-2 mt-1">
                    <span class="text-xs font-bold px-2 py-0.5 bg-emerald-50 text-emerald-700 rounded-md border border-emerald-100/60">{{ $peranTitle }}</span>
                </div>
                <p class="mt-2 text-sm text-slate-500 land:hidden">{{ $peranSubtitle }}</p>
            </div>

            <!-- Login Form -->
            <form method="POST" action="{{ route('login') }}" class="space-y-5 land:grid land:grid-cols-2 land:gap-x-3 land:gap-y-2 land:space-y-0">
                @csrf
                <input type="hidden" name="peran" value="{{ $peran }}">
                
                <!-- Username Field -->
                <div>
                    <label for="username" class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2 land:mb-1">Nama Pengguna</label>
                    <div class="relative flex items-center">
                        <span class="absolute left-4 text-slate-400 z-10 pointer-events-none">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-5 h-5">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 6a3.75 3.75 0 1 1-7.5 0 3.75 3.75 0 0 1 7.5 0ZM4.501 20.118a7.5 7.5 0 0 1 14.998 0A17.933 17.933 0 0 1 12 21.75c-2.676 0-5.216-.584-7.499-1.632Z" />
                            </svg>
                        </span>
                        <select id="username" name="username" required
                            class="w-full pl-11 pr-4 py-3 land:py-2 bg-white border border-slate-200 rounded-xl text-slate-800 focus:outline-none focus:border-emerald-600 focus:ring-1 focus:ring-emerald-600 text-sm transition-all appearance-none">
                            @forelse ($users as $user)
                                <option value="{{ $user->username }}" {{ old('username') == $user->username ? 'selected' : ($loop->first && !old('username') ? 'selected' : '') }}>
                                    {{ $user->name }} ({{ $user->username }})
                                </option>
                            @empty
                                <option value="" disabled selected>Tidak ada pengguna tersedia</option>
                            @endforelse
                        </select>
                        <span class="absolute right-4 text-slate-400 pointer-events-none">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-4 h-4">
                                <path stroke-linecap="round" stroke-linejoin="round" d="m19.5 8.25-7.5 7.5-7.5-7.5" />
                            </svg>
                        </span>
                    </div>
                    @error('username')
                        <p class="text-xs text-rose-600 mt-1 font-semibold">{{ $message }}</p>
                    @enderror
                </div>

                <!-- Password Field -->
                <div>
                    <label for="password" class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2 land:mb-1">Kata Sandi</label>
                    <div class="relative flex items-center">
                        <span class="absolute left-4 text-slate-400">
                            <!-- Lock icon -->
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-5 h-5">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M16.5 10.5V6.75a4.5 4.5 0 1 0-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 0 0 2.25-2.25v-6.75a2.25 2.25 0 0 0-2.25-2.25H6.75a2.25 2.25 0 0 0-2.25 2.25v6.75a2.25 2.25 0 0 0 2.25 2.25Z" />
                            </svg>
                        </span>
                        <input type="password" id="password" name="password" placeholder="Masukkan password" required
                            class="w-full pl-11 pr-12 py-3 land:py-2 bg-white border border-slate-200 rounded-xl text-slate-800 placeholder-slate-400 focus:outline-none focus:border-emerald-600 focus:ring-1 focus:ring-emerald-600 text-sm transition-all">
                        
                        <!-- Toggle Password Button (Eye) -->
                        <button type="button" id="togglePassword" class="absolute right-4 text-slate-400 hover:text-slate-600 transition-colors focus:outline-none">
                            <!-- Eye icon -->
                            <svg id="eyeIcon" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-5 h-5">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 0 1 0-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178Z" />
                                <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z" />
                            </svg>
                        </button>
                    </div>
                    @error('password')
                        <p class="text-xs text-rose-600 mt-1 font-semibold">{{ $message }}</p>
                    @enderror
                </div>

                <!-- Remember Me & Forgot Password -->
                <div class="flex items-center justify-between pt-1 land:col-span-2 land:pt-0">
                    <label class="flex items-center gap-2 cursor-pointer select-none">
                        <input type="checkbox" name="remember" class="rounded border-slate-300 text-emerald-600 focus:ring-emerald-500 w-4 h-4 accent-emerald-600">
                        <span class="text-xs text-slate-500 font-medium">Ingat saya</span>
                    </label>
                    <a href="#" class="text-xs font-semibold text-emerald-700 hover:text-emerald-800 hover:underline transition-colors">Lupa sandi?</a>
                </div>

                <!-- Submit Button -->
                <div class="pt-2 land:col-span-2 land:pt-0">
                    <button type="submit" class="w-full bg-[#006341] hover:bg-[#005034] text-white font-semibold py-3 land:py-2 px-4 rounded-xl flex items-center justify-center gap-2 shadow-lg shadow-emerald-950/15 hover:shadow-xl hover:shadow-emerald-950/20 hover:-translate-y-0.5 active:translate-y-0 transition-all duration-200 cursor-pointer">
                        <span>Masuk</span>
                        <!-- Sign-in Icon -->
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" class="w-4 h-4">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 9V5.25A2.25 2.25 0 0 0 13.5 3h-6a2.25 2.25 0 0 0-2.25 2.25v13.5A2.25 2.25 0 0 0 7.5 21h6a2.25 2.25 0 0 0 2.25-2.25V15M12 9l-3 3m0 0 3 3m-3-3h12.75" />
                        </svg>
                    </button>
                </div>
            </form>

            <!-- Divider -->
            <div class="w-full h-px bg-slate-100 my-6 land:hidden"></div>

            <!-- IT Support Help Section -->
            <div class="text-center land:hidden">
                <span class="text-xs text-slate-400 font-medium block mb-3">Butuh bantuan akses?</span>
                <a href="#" class="inline-flex items-center gap-2 px-5 py-2 border border-emerald-600/30 hover:border-emerald-600 text-emerald-700 hover:bg-emerald-50/40 rounded-full font-semibold text-xs transition-all duration-300">
                    <!-- Help Circle Icon -->
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-4 h-4">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9.879 7.519c1.171-1.025 3.071-1.025 4.242 0 1.172 1.025 1.172 2.687 0 3.712-.203.179-.43.326-.67.442-.745.361-1.45.999-1.45 1.827v.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9 5.25h.008v.008H12v-.008Z" />
                    </svg>
                    <span>Hubungi IT Support</span>
                </a>
            </div>

        </div>

        <!-- Version Label bottom right -->
        <span class="absolute bottom-4 right-6 land:hidden text-slate-400 text-xs font-semibold select-none">v2.0 Professional</span>
    </div>

    <!-- Simple JS logic for Toggle Password visibility -->
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const passwordInput = document.getElementById('password');
            const togglePasswordBtn = document.getElementById('togglePassword');
            const eyeIcon = document.getElementById('eyeIcon');

            togglePasswordBtn.addEventListener('click', function() {
                const type = passwordInput.getAttribute('type') === 'password' ? 'text' : 'password';
                passwordInput.setAttribute('type', type);
                
                // Toggle eye icon shape if needed (or just add diagonal line)
                if (type === 'text') {
                    // Show Slash Eye Icon
                    eyeIcon.innerHTML = `
                        <path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 0 0 1.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.451 10.451 0 0 1 12 4.5c4.756 0 8.773 3.162 10.065 7.498a10.522 10.522 0 0 1-4.293 5.774M6.228 6.228 3 3m3.228 3.228 3.65 3.65m7.894 7.894L21 21m-3.228-3.228-3.65-3.65m0 0a3 3 0 1 0-4.243-4.243m4.242 4.242L9.88 9.88" />
                    `;
                } else {
                    // Normal Eye Icon
                    eyeIcon.innerHTML = `
                        <path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 0 1 0-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178Z" />
                        <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z" />
                    `;
                }
            });
        });
    </script>
    <!-- K229: bersihkan data lama di browser -->
    <script>try { localStorage.removeItem('bengkel_users'); } catch (e) {}</script>
</body>
</html>
