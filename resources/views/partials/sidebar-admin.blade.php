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

<aside data-sidebar="admin"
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
            <a href="{{ route('dashboard.admin') }}" class="flex items-center gap-3 px-4 py-3 {{ ($active ?? '') === 'dasbor' ? 'bg-white/15 text-white font-bold' : 'text-emerald-50/80 hover:text-white hover:bg-white/5' }} rounded-xl transition-all">
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-5 h-5">
                    <path stroke-linecap="round" stroke-linejoin="round" d="m2.25 12 8.954-8.955c.44-.439 1.152-.439 1.591 0L21.75 12M4.5 9.75v10.125c0 .621.504 1.125 1.125 1.125H9.75v-4.875c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125V21h4.125c.621 0 1.125-.504 1.125-1.125V9.75M8.25 21h8.25" />
                </svg>
                <span class="text-sm font-medium">Beranda</span>
            </a>

            <!-- 2. Transaksi (POS) -->
            <a href="{{ route('pos.transaction') }}" class="flex items-center gap-3 px-4 py-3 {{ ($active ?? '') === 'pos' ? 'bg-white/15 text-white font-bold' : 'text-emerald-50/80 hover:text-white hover:bg-white/5' }} rounded-xl transition-all">
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-5 h-5">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 0 0-3.375-3.375h-1.5A1.125 1.125 0 0 1 13.5 7.125v-1.5A3.375 3.375 0 0 0 10.125 2.25H8.25m0 12.75h7.5m-7.5 3H12M10.5 2.25H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 0 0-9-9Z" />
                </svg>
                <span class="text-sm font-medium">Transaksi (POS)</span>
            </a>

            <!-- 3. Pegawai & Payroll -->
            <a href="{{ route('admin.employee') }}" class="flex items-center gap-3 px-4 py-3 {{ ($active ?? '') === 'pegawai' ? 'bg-white/15 text-white font-bold' : 'text-emerald-50/80 hover:text-white hover:bg-white/5' }} rounded-xl transition-all">
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-5 h-5">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 19.128a9.38 9.38 0 0 0 2.625.372 9.337 9.337 0 0 0 4.121-.952 4.125 4.125 0 0 0-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 0 1 8.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0 1 11.964-3.07M12 6.375a3.375 3.375 0 1 1-6.75 0 3.375 3.375 0 0 1 6.75 0Zm8.25 2.25a2.625 2.625 0 1 1-5.25 0 2.625 2.625 0 0 1 5.25 0Z" />
                </svg>
                <span class="text-sm font-medium">Pegawai & Payroll</span>
            </a>

            <!-- 3b. Absensi & Kasbon -->
            <a href="{{ route('cashier.attendance') }}" class="flex items-center gap-3 px-4 py-3 {{ ($active ?? '') === 'absensi' ? 'bg-white/15 text-white font-bold' : 'text-emerald-50/80 hover:text-white hover:bg-white/5' }} rounded-xl transition-all">
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-5 h-5">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" />
                </svg>
                <span class="text-sm font-medium">Absensi & Kasbon</span>
            </a>

            <!-- 4. Manajemen OPEX -->
            <a href="{{ route('admin.expense') }}" class="flex items-center gap-3 px-4 py-3 {{ ($active ?? '') === 'pengeluaran' ? 'bg-white/15 text-white font-bold' : 'text-emerald-50/80 hover:text-white hover:bg-white/5' }} rounded-xl transition-all">
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-5 h-5">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 8.25h19.5M2.25 9h19.5m-16.5 5.25h6m-6 2.25h3m-5.625-12h14.25c.621 0 1.125.504 1.125 1.125v17.25c0 .621-.504 1.125-1.125 1.125H4.125c-.621 0-1.125-.504-1.125-1.125V3.375c0-.621.504-1.125 1.125-1.125Z" />
                </svg>
                <span class="text-sm font-medium">Manajemen OPEX</span>
            </a>

            <!-- 5. Gudang / Inventory -->
            <a href="{{ route('warehouse.receiving') }}" class="flex items-center gap-3 px-4 py-3 {{ ($active ?? '') === 'penerimaan' ? 'bg-white/15 text-white font-bold' : 'text-emerald-50/80 hover:text-white hover:bg-white/5' }} rounded-xl transition-all">
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-5 h-5">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75V16.5M16.5 12 12 16.5m0 0L7.5 12m4.5 4.5V3" />
                </svg>
                <span class="text-sm font-medium">Penerimaan Barang</span>
            </a>
            <a href="{{ route('warehouse.transfer') }}" class="flex items-center gap-3 px-4 py-3 {{ ($active ?? '') === 'rak' ? 'bg-white/15 text-white font-bold' : 'text-emerald-50/80 hover:text-white hover:bg-white/5' }} rounded-xl transition-all">
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-5 h-5">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M7.5 21 3 16.5m0 0L7.5 12M3 16.5h13.5m0-13.5L21 7.5m0 0L16.5 12M21 7.5H7.5" />
                </svg>
                <span class="text-sm font-medium">Transfer Item Antar Gudang</span>
            </a>
            <a href="{{ route('warehouse.stock-opname') }}" class="flex items-center gap-3 px-4 py-3 {{ ($active ?? '') === 'stock-opname' ? 'bg-white/15 text-white font-bold' : 'text-emerald-50/80 hover:text-white hover:bg-white/5' }} rounded-xl transition-all">
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-5 h-5">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h3.75M9 15h3.75M9 18h3.75m3 .75H18a2.25 2.25 0 0 0 2.25-2.25V6.108c0-1.135-.845-2.098-1.976-2.192a48.424 48.424 0 0 0-1.123-.08m-5.801 0c-.065.21-.1.433-.1.664 0 .414.336.75.75.75h4.5a.75.75 0 0 0 .75-.75 2.25 2.25 0 0 0-.1-.664m-5.8 0A2.251 2.251 0 0 1 13.5 2.25H15c1.03 0 1.9.693 2.166 1.638m-7.377 12.408-.077.077c-.3.3-.777.285-1.07-.034l-2.25-2.25a.75.75 0 1 1 1.06-1.06l1.72 1.72 8.28-8.28a.75.75 0 1 1 1.06 1.06l-9.13 9.13Z" />
                </svg>
                <span class="text-sm font-medium">Stock Opname</span>
            </a>
            <a href="{{ route('warehouse.stock-report') }}" class="flex items-center gap-3 px-4 py-3 {{ ($active ?? '') === 'stock-report' ? 'bg-white/15 text-white font-bold' : 'text-emerald-50/80 hover:text-white hover:bg-white/5' }} rounded-xl transition-all">
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-5 h-5">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M7.5 14.25v2.25m3-4.5v4.5m3-6.75v6.75m3-9v9M6 20.25h12A2.25 2.25 0 0 0 20.25 18V6A2.25 2.25 0 0 0 18 3.75H6A2.25 2.25 0 0 0 3.75 6v12A2.25 2.25 0 0 0 6 20.25Z" />
                </svg>
                <span class="text-sm font-medium">Laporan Stok</span>
            </a>
            <a href="{{ route('warehouse.mutation-report') }}" class="flex items-center gap-3 px-4 py-3 {{ ($active ?? '') === 'mutation-report' ? 'bg-white/15 text-white font-bold' : 'text-emerald-50/80 hover:text-white hover:bg-white/5' }} rounded-xl transition-all">
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-5 h-5">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 0 0-3.375-3.375h-1.5A1.125 1.125 0 0 1 13.5 7.125v-1.5A3.375 3.375 0 0 0 10.125 2.25H8.25m0 12.75h7.5m-7.5 3H12M10.5 2.25H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 0 0-9-9Z" />
                </svg>
                <span class="text-sm font-medium">Laporan Mutasi Stok</span>
            </a>
            <a href="{{ route('warehouse.barang-rusak') }}" class="flex items-center gap-3 px-4 py-3 {{ ($active ?? '') === 'barang-rusak' ? 'bg-white/15 text-white font-bold' : 'text-emerald-50/80 hover:text-white hover:bg-white/5' }} rounded-xl transition-all">
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-5 h-5">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126ZM12 15.75h.007v.008H12v-.008Z" />
                </svg>
                <span class="text-sm font-medium">Barang Rusak (Retur)</span>
            </a>

            <!-- Divider -->
            <div class="border-t border-emerald-400/20 my-2"></div>

            <!-- 6. Data Master -->
            <a href="{{ route('admin.master-data') }}" class="flex items-center gap-3 px-4 py-3 {{ ($active ?? '') === 'master-data' ? 'bg-white/15 text-white font-bold' : 'text-emerald-50/80 hover:text-white hover:bg-white/5' }} rounded-xl transition-all">
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-5 h-5">
                    <path stroke-linecap="round" stroke-linejoin="round" d="m21 7.5-9-5.25L3 7.5m18 0-9 5.25m9-5.25v9l-9 5.25M3 7.5l9 5.25M3 7.5v9l9 5.25m0-9v9" />
                </svg>
                <span class="text-sm font-medium">Data Master</span>
            </a>

            <!-- 5. Data Pelanggan -->
            <a href="{{ route('admin.customer') }}" class="flex items-center gap-3 px-4 py-3 {{ ($active ?? '') === 'pelanggan' ? 'bg-white/15 text-white font-bold' : 'text-emerald-50/80 hover:text-white hover:bg-white/5' }} rounded-xl transition-all">
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-5 h-5">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 6a3.75 3.75 0 1 1-7.5 0 3.75 3.75 0 0 1 6.75 0Zm8.25 2.25a2.625 2.625 0 1 1-5.25 0 2.625 2.625 0 0 1 5.25 0Z" />
                </svg>
                <span class="text-sm font-medium">Data Pelanggan</span>
            </a>

            <!-- 5b. Piutang Pelanggan -->
            <a href="{{ route('admin.receivables') }}" class="flex items-center gap-3 px-4 py-3 {{ ($active ?? '') === 'piutang' ? 'bg-white/15 text-white font-bold' : 'text-emerald-50/80 hover:text-white hover:bg-white/5' }} rounded-xl transition-all">
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-5 h-5">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 8c-1.1 0-2 .9-2 2s.9 2 2 2 2 .9 2 2-2 2-2 2-2 .9-2 2v4a1 1 0 002 0V14a1 1 0 012 0v4a1 1 0 002 0V8a3 3 0 00-3-3z" />
                </svg>
                <span class="text-sm font-medium">Piutang Pelanggan</span>
            </a>

            <!-- 6. Laporan -->
            <a href="{{ route('admin.report') }}" class="flex items-center gap-3 px-4 py-3 {{ ($active ?? '') === 'laporan' ? 'bg-white/15 text-white font-bold' : 'text-emerald-50/80 hover:text-white hover:bg-white/5' }} rounded-xl transition-all">
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-5 h-5">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M7.5 14.25v2.25m3-4.5v4.5m3-6.75v6.75m3-9v9M6 20.25h12A2.25 2.25 0 0 0 20.25 18V6A2.25 2.25 0 0 0 18 3.75H6A2.25 2.25 0 0 0 3.75 6v12A2.25 2.25 0 0 0 6 20.25Z" />
                </svg>
                <span class="text-sm font-medium">Laporan</span>
            </a>

            <a href="{{ route('admin.purchase-report') }}" class="flex items-center gap-3 px-4 py-3 {{ ($active ?? '') === 'purchase-report' ? 'bg-white/15 text-white font-bold' : 'text-emerald-50/80 hover:text-white hover:bg-white/5' }} rounded-xl transition-all">
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-5 h-5">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 0 0-3.375-3.375h-1.5A1.125 1.125 0 0 1 13.5 7.125v-1.5A3.375 3.375 0 0 0 10.125 2.25H8.25m0 12.75h7.5m-7.5 3H12M10.5 2.25H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 0 0-9-9Z" />
                </svg>
                <span class="text-sm font-medium">Laporan Pembelian</span>
            </a>

            <!-- 6a. Laporan Mutasi per Entitas -->
            <a href="{{ route('admin.entity-report') }}" class="flex items-center gap-3 px-4 py-3 {{ ($active ?? '') === 'entity-report' ? 'bg-white/15 text-white font-bold' : 'text-emerald-50/80 hover:text-white hover:bg-white/5' }} rounded-xl transition-all">
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-5 h-5">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 21h16.5M4.5 3h15M5.25 3v18m13.5-18v18M9 6.75h1.5m-1.5 3h1.5m-1.5 3h1.5m3-6H15m-1.5 3H15m-1.5 3H15M9 21v-3.375c0-.621.504-1.125 1.125-1.125h3.75c.621 0 1.125.504 1.125 1.125V21" />
                </svg>
                <span class="text-sm font-medium">Mutasi per Entitas</span>
            </a>

            <!-- K95h: Setoran Tutup Toko -->
            <a href="{{ route('admin.setoran') }}" class="flex items-center gap-3 px-4 py-3 {{ ($active ?? '') === 'setoran' ? 'bg-white/15 text-white font-bold' : 'text-emerald-50/80 hover:text-white hover:bg-white/5' }} rounded-xl transition-all">
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-5 h-5">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 18.75a60.07 60.07 0 0 1 15.797 2.101c.727.198 1.453-.342 1.453-1.096V18.75M3.75 4.5v.75A.75.75 0 0 1 3 6h-.75m0 0v-.375c0-.621.504-1.125 1.125-1.125H20.25M2.25 6v9m18-10.5v.75c0 .414.336.75.75.75h.75m-1.5-1.5h.375c.621 0 1.125.504 1.125 1.125v9.75c0 .621-.504 1.125-1.125 1.125h-.375m1.5-1.5H21a.75.75 0 0 0-.75.75v.75m0 0H3.75m0 0h-.375a1.125 1.125 0 0 1-1.125-1.125V15m1.5 1.5v-.75A.75.75 0 0 0 3 15h-.75M15 10.5a3 3 0 1 1-6 0 3 3 0 0 1 6 0Zm3 0h.008v.008H18V10.5Zm-12 0h.008v.008H6V10.5Z" />
                </svg>
                <span class="text-sm font-medium">Setoran Tutup Toko</span>
            </a>

            <!-- K161: Saldo Kas -->
            <a href="{{ route('admin.saldo-kas') }}" class="flex items-center gap-3 px-4 py-3 {{ ($active ?? '') === 'saldo-kas' ? 'bg-white/15 text-white font-bold' : 'text-emerald-50/80 hover:text-white hover:bg-white/5' }} rounded-xl transition-all">
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-5 h-5">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M21 12a2.25 2.25 0 0 0-2.25-2.25H15a3 3 0 1 1-6 0H5.25A2.25 2.25 0 0 0 3 12m18 0v6a2.25 2.25 0 0 1-2.25 2.25H5.25A2.25 2.25 0 0 1 3 18v-6m18 0V9M3 12V9m18 0a2.25 2.25 0 0 0-2.25-2.25H5.25A2.25 2.25 0 0 0 3 9m18 0V6a2.25 2.25 0 0 0-2.25-2.25H5.25A2.25 2.25 0 0 0 3 6v3" />
                </svg>
                <span class="text-sm font-medium">Saldo Kas</span>
            </a>

            <!-- K97a: Tutup Buku -->
            <a href="{{ route('admin.tutup-buku') }}" class="flex items-center gap-3 px-4 py-3 {{ ($active ?? '') === 'tutup-buku' ? 'bg-white/15 text-white font-bold' : 'text-emerald-50/80 hover:text-white hover:bg-white/5' }} rounded-xl transition-all">
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-5 h-5">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M16.5 10.5V6.75a4.5 4.5 0 1 0-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 0 0 2.25-2.25v-6.75a2.25 2.25 0 0 0-2.25-2.25H6.75a2.25 2.25 0 0 0-2.25 2.25v6.75a2.25 2.25 0 0 0 2.25 2.25Z" />
                </svg>
                <span class="text-sm font-medium">Tutup Buku</span>
            </a>

            <!-- 6b. Laporan Keuangan -->
            <a href="{{ route('admin.financial-statements') }}" class="flex items-center gap-3 px-4 py-3 {{ ($active ?? '') === 'financial-statements' ? 'bg-white/15 text-white font-bold' : 'text-emerald-50/80 hover:text-white hover:bg-white/5' }} rounded-xl transition-all">
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-5 h-5">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 3v18h18M9 9h.01M9 15h.01M9 12h.01M12 9h.01M12 15h.01" />
                </svg>
                <span class="text-sm font-medium">Laporan Keuangan</span>
            </a>

            <!-- 7. Pengaturan -->
            <a href="{{ route('admin.settings') }}" class="flex items-center gap-3 px-4 py-3 {{ ($active ?? '') === 'pengaturan' ? 'bg-white/15 text-white font-bold' : 'text-emerald-50/80 hover:text-white hover:bg-white/5' }} rounded-xl transition-all">
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-5 h-5">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9.594 3.94c.09-.542.56-.94 1.11-.94h2.593c.55 0 1.02.398 1.11.94l.213 1.281c.063.374.313.686.645.87.074.04.147.083.22.127.325.196.72.257 1.075.124l1.217-.456a1.125 1.125 0 0 1 1.37.49l1.296 2.247a1.125 1.125 0 0 1-.26 1.43l-1.003.828c-.293.241-.438.613-.43.992a7.723 7.723 0 0 1 0 .255c-.008.378.137.75.43.991l1.004.827c.424.35.534.955.26 1.43l-1.298 2.247a1.125 1.125 0 0 1-1.369.491l-1.217-.456c-.355-.133-.75-.072-1.076.124a6.47 6.47 0 0 1-.22.128c-.331.183-.581.495-.644.869l-.213 1.281c-.09.543-.56.94-1.11.94h-2.594c-.55 0-1.019-.398-1.11-.94l-.213-1.281c-.062-.374-.312-.686-.644-.87a6.52 6.52 0 0 1-.22-.127c-.325-.196-.72-.257-1.076-.124l-1.217.456a1.125 1.125 0 0 1-1.369-.49l-1.297-2.247a1.125 1.125 0 0 1 .26-1.43l1.004-.827c.292-.24.437-.613.43-.991a6.932 6.932 0 0 1 0-.255c.007-.38-.138-.751-.43-.992l-1.004-.827a1.125 1.125 0 0 1-.26-1.43l1.297-2.247a1.125 1.125 0 0 1 1.37-.491l1.216.456c.356.133.751.072 1.076-.124.072-.044.146-.086.22-.128.332-.183.582-.495.644-.869l.214-1.28Z" />
                </svg>
                <span class="text-sm font-medium">Pengaturan</span>
            </a>

            <!-- Divider -->
            <div class="border-t border-emerald-400/20 my-2"></div>

            <!-- 8. Backup & Export -->
            <a href="{{ route('admin.backup') }}" class="flex items-center gap-3 px-4 py-3 {{ ($active ?? '') === 'backup' ? 'bg-white/15 text-white font-bold' : 'text-emerald-50/80 hover:text-white hover:bg-white/5' }} rounded-xl transition-all">
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-5 h-5">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M20.25 6.375c0 2.278-3.694 4.125-8.25 4.125S3.75 8.653 3.75 6.375m16.5 0c0-2.278-3.694-4.125-8.25-4.125S3.75 4.097 3.75 6.375m16.5 0v11.25c0 2.278-3.694 4.125-8.25 4.125s-8.25-1.847-8.25-4.125V6.375m16.5 0v3.75m-16.5-3.75v3.75m16.5 0v3.75C20.25 16.153 16.556 18 12 18s-8.25-1.847-8.25-4.125v-3.75m16.5 0c0 2.278-3.694 4.125-8.25 4.125s-8.25-1.847-8.25-4.125" />
                </svg>
                <span class="text-sm font-medium">Backup & Export</span>
            </a>

            <!-- 9. Katalog Produk -->
            <a href="{{ route('admin.catalog') }}" class="flex items-center gap-3 px-4 py-3 {{ ($active ?? '') === 'katalog' ? 'bg-white/15 text-white font-bold' : 'text-emerald-50/80 hover:text-white hover:bg-white/5' }} rounded-xl transition-all">
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-5 h-5">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 6.042A8.967 8.967 0 0 0 6 3.75c-1.052 0-2.062.18-3 .512v14.25A8.987 8.987 0 0 1 6 18c2.305 0 4.408.867 6 2.292m0-14.25a8.966 8.966 0 0 1 6-2.292c1.052 0 2.062.18 3 .512v14.25A8.987 8.987 0 0 0 18 18a8.967 8.967 0 0 0-6 2.292m0-14.25v14.25" />
                </svg>
                <span class="text-sm font-medium">Katalog Produk</span>
            </a>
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