@include('partials.head', ['title' => 'Backup & Export - Bengkel Pro'])

<body class="h-full bg-slate-50 flex overflow-hidden">

    @include('partials.sidebar-universal', ['active' => 'backup'])

    <main class="flex-1 flex flex-col min-w-0 overflow-y-auto">
        @include('partials.header-admin')

        <div class="p-8 space-y-8">

            <!-- Page Title -->
            <div>
                <h2 class="text-2xl font-extrabold text-slate-800 tracking-tight">Backup & Export Data</h2>
                <p class="text-slate-400 text-sm mt-1">Kelola backup database dan export data ke Excel. File backup bisa dipindahkan ke server lain untuk restore.</p>
            </div>

            <!-- Tab Navigation -->
            <div class="flex gap-1 bg-slate-100 rounded-xl p-1 w-fit">
                <button onclick="switchTab('backup')" id="tab-backup" class="tab-btn px-5 py-2 text-sm font-semibold rounded-lg transition-all bg-white text-slate-800 shadow-sm">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-4 h-4 inline-block mr-1 -mt-0.5"><path stroke-linecap="round" stroke-linejoin="round" d="M20.25 6.375c0 2.278-3.694 4.125-8.25 4.125S3.75 8.653 3.75 6.375m16.5 0c0-2.278-3.694-4.125-8.25-4.125S3.75 4.097 3.75 6.375m16.5 0v11.25c0 2.278-3.694 4.125-8.25 4.125s-8.25-1.847-8.25-4.125V6.375m16.5 0v3.75m-16.5-3.75v3.75m16.5 0v3.75C20.25 16.153 16.556 18 12 18s-8.25-1.847-8.25-4.125v-3.75m16.5 0c0 2.278-3.694 4.125-8.25 4.125s-8.25-1.847-8.25-4.125" /></svg>
                    Backup Database
                </button>
                <button onclick="switchTab('export')" id="tab-export" class="tab-btn px-5 py-2 text-sm font-semibold rounded-lg transition-all text-slate-500 hover:text-slate-700">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-4 h-4 inline-block mr-1 -mt-0.5"><path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75V16.5M16.5 12 12 16.5m0 0L7.5 12m4.5 4.5V3" /></svg>
                    Export Excel
                </button>
                <button onclick="switchTab('schedule')" id="tab-schedule" class="tab-btn px-5 py-2 text-sm font-semibold rounded-lg transition-all text-slate-500 hover:text-slate-700">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-4 h-4 inline-block mr-1 -mt-0.5"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" /></svg>
                    Jadwal
                </button>
            </div>

            <!-- ═══════════ TAB: BACKUP ═══════════ -->
            <div id="panel-backup" class="space-y-6">
                <!-- Backup Actions -->
                <div class="grid grid-cols-1 md:grid-cols-4 gap-6">
                    <!-- Full Backup Card (Revisi #39) -->
                    <div class="bg-white border border-slate-100 rounded-2xl p-6 shadow-sm">
                        <div class="flex items-center gap-3 mb-3">
                            <div class="w-10 h-10 bg-indigo-50 rounded-xl flex items-center justify-center text-indigo-600">
                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-5 h-5">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M20.25 7.5l-.625 10.632a2.25 2.25 0 01-2.247 2.118H6.622a2.25 2.25 0 01-2.247-2.118L3.75 7.5m8.25 3v6.75m0 0l-3-3m3 3l3-3M3.375 7.5h17.25c.621 0 1.125-.504 1.125-1.125v-1.5c0-.621-.504-1.125-1.125-1.125H3.375c-.621 0-1.125.504-1.125 1.125v1.5c0 .621.504 1.125 1.125 1.125z" />
                                </svg>
                            </div>
                            <div>
                                <h3 class="font-bold text-slate-800 text-sm">Full Backup (DB + Gambar)</h3>
                                <p class="text-[11px] text-slate-400">Kompresi SQL dump & media .zip</p>
                            </div>
                        </div>
                        <button onclick="createFullBackup()" id="btn-backup-full" class="w-full bg-indigo-600 hover:bg-indigo-700 text-white font-bold py-2.5 px-4 rounded-xl transition-all text-sm cursor-pointer shadow-sm">
                            Full Backup Zip
                        </button>
                    </div>

                    <!-- Backup DB Only Card -->
                    <div class="bg-white border border-slate-100 rounded-2xl p-6 shadow-sm">
                        <div class="flex items-center gap-3 mb-3">
                            <div class="w-10 h-10 bg-emerald-50 rounded-xl flex items-center justify-center text-[#13B077]">
                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-5 h-5">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M20.25 6.375c0 2.278-3.694 4.125-8.25 4.125S3.75 8.653 3.75 6.375m16.5 0c0-2.278-3.694-4.125-8.25-4.125S3.75 4.097 3.75 6.375m16.5 0v11.25c0 2.278-3.694 4.125-8.25 4.125s-8.25-1.847-8.25-4.125V6.375m16.5 0v3.75m-16.5-3.75v3.75m16.5 0v3.75C20.25 16.153 16.556 18 12 18s-8.25-1.847-8.25-4.125v-3.75m16.5 0c0 2.278-3.694 4.125-8.25 4.125s-8.25-1.847-8.25-4.125" />
                                </svg>
                            </div>
                            <div>
                                <h3 class="font-bold text-slate-800 text-sm">Backup Database</h3>
                                <p class="text-[11px] text-slate-400">Buat backup database .sql.gz</p>
                            </div>
                        </div>
                        <button onclick="createBackup()" id="btn-backup" class="w-full bg-[#13B077] hover:bg-[#0f9966] text-white font-bold py-2.5 px-4 rounded-xl transition-all text-sm cursor-pointer shadow-sm">
                            Mulai Backup DB
                        </button>
                    </div>

                    <!-- Backup Media Card (Revisi #14) -->
                    <div class="bg-white border border-slate-100 rounded-2xl p-6 shadow-sm">
                        <div class="flex items-center gap-3 mb-3">
                            <div class="w-10 h-10 bg-amber-50 rounded-xl flex items-center justify-center text-amber-600">
                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-5 h-5">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 15.75l5.159-5.159a2.25 2.25 0 013.182 0l5.159 5.159m-1.5-1.5l1.409-1.409a2.25 2.25 0 013.182 0l2.909 2.909m-18 3.75h16.5a1.5 1.5 0 001.5-1.5V6a1.5 1.5 0 00-1.5-1.5H3.75A1.5 1.5 0 002.25 6v12a1.5 1.5 0 001.5 1.5zm10.5-11.25h.008v.008h-.008V8.25zm.375 0a.375.375 0 11-.75 0 .375.375 0 01.75 0z" />
                                </svg>
                            </div>
                            <div>
                                <h3 class="font-bold text-slate-800 text-sm">Backup Storage Gambar</h3>
                                <p class="text-[11px] text-slate-400">Arsip zip foto produk & rak</p>
                            </div>
                        </div>
                        <button onclick="createMediaBackup()" id="btn-backup-media" class="w-full bg-amber-600 hover:bg-amber-700 text-white font-bold py-2.5 px-4 rounded-xl transition-all text-sm cursor-pointer shadow-sm">
                            Backup Media (.zip)
                        </button>
                    </div>

                    <!-- Pulihkan dari File (K101a) -->
                    <div class="bg-white border border-slate-100 rounded-2xl p-6 shadow-sm">
                        <div class="flex items-center gap-3 mb-3">
                            <div class="w-10 h-10 bg-rose-50 rounded-xl flex items-center justify-center text-rose-600">
                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-5 h-5">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75V16.5m-13.5-9L12 3m0 0 4.5 4.5M12 3v13.5" />
                                </svg>
                            </div>
                            <div>
                                <h3 class="font-bold text-slate-800 text-sm">Pulihkan dari File</h3>
                                <p class="text-[11px] text-slate-400">File .sql / .sql.gz / Full Backup .zip dari komputer</p>
                            </div>
                        </div>
                        <input type="file" id="restore-file-input" accept=".sql,.gz,.zip" class="hidden" onchange="restoreFromFile(this)">
                        <button onclick="document.getElementById('restore-file-input').click()" id="btn-restore-file" class="w-full bg-rose-600 hover:bg-rose-700 text-white font-bold py-2.5 px-4 rounded-xl transition-all text-sm cursor-pointer shadow-sm">
                            Pilih File &amp; Pulihkan
                        </button>
                    </div>

                    <!-- Last Backup Info -->
                    <div class="bg-white border border-slate-100 rounded-2xl p-6 shadow-sm">
                        <div class="flex items-center gap-3 mb-3">
                            <div class="w-10 h-10 bg-blue-50 rounded-xl flex items-center justify-center text-blue-500">
                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-5 h-5">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" />
                                </svg>
                            </div>
                            <div>
                                <h3 class="font-bold text-slate-800 text-sm">Backup Terakhir</h3>
                                <p class="text-[11px] text-slate-400" id="last-backup-info">Memuat...</p>
                            </div>
                        </div>
                        <div id="backup-status-badge" class="w-full text-center py-2 rounded-xl text-xs font-bold bg-slate-100 text-slate-500">
                            Mengecek...
                        </div>
                    </div>

                    <!-- Schedule Info -->
                    <div class="bg-white border border-slate-100 rounded-2xl p-6 shadow-sm" id="jadwal-card">
                        <div class="flex items-center gap-3 mb-3">
                            <div class="w-10 h-10 bg-amber-50 rounded-xl flex items-center justify-center text-amber-500">
                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-5 h-5">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" />
                                </svg>
                            </div>
                            <div>
                                <h3 class="font-bold text-slate-800 text-sm">Jadwal Otomatis</h3>
                                <p class="text-[11px] text-slate-400" id="jadwal-status-text">Memuat...</p>
                            </div>
                        </div>
                        <div class="space-y-1.5 text-xs text-slate-600" id="jadwal-detail">
                            <div class="text-slate-400">Memuat jadwal...</div>
                        </div>
                    </div>
                </div>

                <!-- Backup Files Table -->
                <div class="bg-white border border-slate-100 rounded-2xl p-6 shadow-sm">
                    <div class="flex justify-between items-center mb-4">
                        <h3 class="text-lg font-bold text-slate-800">Daftar File Backup</h3>
                        <div class="flex items-center gap-3">
                            <button type="button" onclick="TableRowTools.copyTableAsTSV(document.getElementById('backup-table')).then(() => showToast('Tabel disalin (format TSV).'))"
                                class="px-3 py-1.5 rounded-lg text-[11px] font-bold border border-slate-200 text-slate-600 hover:bg-slate-50 transition-all cursor-pointer">
                                Salin Tabel
                            </button>
                            <button onclick="loadBackups()" class="text-xs text-slate-400 hover:text-slate-600 flex items-center gap-1">
                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-3.5 h-3.5">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0 3.181 3.183a8.25 8.25 0 0 0 13.803-3.7M4.031 9.865a8.25 8.25 0 0 1 13.803-3.7l3.181 3.182" />
                                </svg>
                                Refresh
                            </button>
                        </div>
                    </div>

                    <div class="overflow-x-auto">
                        <table data-paginate class="w-full text-sm" id="backup-table"
                               data-readonly-table="File fisik di filesystem, bukan record database -- rename/hapus file adalah operasi file, bukan edit kolom (lihat usulan terpisah di laporan).">
                            <thead>
                                <tr class="text-left text-xs text-slate-400 uppercase tracking-wider border-b border-slate-100">
                                    <th class="pb-3 pr-4">Nama File</th>
                                    <th class="pb-3 pr-4">Ukuran</th>
                                    <th class="pb-3 pr-4">Tanggal</th>
                                    <th class="pb-3 pr-4">Usia</th>
                                    <th class="pb-3 text-right">Aksi</th>
                                </tr>
                            </thead>
                            <tbody id="backup-tbody">
                                <tr><td colspan="5" class="py-8 text-center text-slate-400">Memuat data backup...</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- ═══════════ TAB: EXPORT ═══════════ -->
            <div id="panel-export" class="space-y-6 hidden">
                <!-- Export Options -->
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
                    <!-- Export All -->
                    <div class="bg-white border border-slate-100 rounded-2xl p-6 shadow-sm hover:-translate-y-0.5 transition-all">
                        <div class="flex items-center gap-3 mb-3">
                            <div class="w-10 h-10 bg-emerald-50 rounded-xl flex items-center justify-center">
                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-5 h-5 text-[#13B077]">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75V16.5M16.5 12 12 16.5m0 0L7.5 12m4.5 4.5V3" />
                                </svg>
                            </div>
                            <div>
                                <h3 class="font-bold text-slate-800 text-sm">Export Semua Data</h3>
                                <p class="text-[11px] text-slate-500">1 file Excel, 6 sheet</p>
                            </div>
                        </div>
                        <p class="text-xs text-slate-500 mb-4">Produk, Transaksi, Pelanggan, Stok, Pengeluaran, Payroll — semua dalam 1 file.</p>
                        <a href="/api/export/all" class="block w-full bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold py-2 px-4 rounded-xl text-center text-xs transition-all">
                            Download
                        </a>
                    </div>

                    <!-- Individual Exports -->
                    @php
                    $exports = [
                        ['url' => '/api/export/products',  'variant' => 'box',    'bg' => 'bg-blue-50',  'text' => 'text-blue-600',  'title' => 'Master Produk',   'desc' => 'SKU, nama, harga, stok'],
                        ['url' => '/api/export/sales',     'variant' => 'doc',    'bg' => 'bg-emerald-50','text' => 'text-emerald-600','title' => 'Transaksi',       'desc' => 'Penjualan dengan filter tanggal'],
                        ['url' => '/api/export/customers', 'variant' => 'users',  'bg' => 'bg-violet-50', 'text' => 'text-violet-600', 'title' => 'Pelanggan',       'desc' => 'Data pelanggan & riwayat'],
                        ['url' => '/api/export/inventory', 'variant' => 'chart',  'bg' => 'bg-amber-50',  'text' => 'text-amber-600',  'title' => 'Stok per Gudang','desc' => 'Stok per gudang (semua gudang terdaftar)'],
                        ['url' => '/api/export/expenses',  'variant' => 'money',  'bg' => 'bg-rose-50',   'text' => 'text-rose-600',   'title' => 'Pengeluaran',     'desc' => 'OPEX dengan filter tanggal'],
                        ['url' => '/api/export/payroll',   'variant' => 'brief',  'bg' => 'bg-indigo-50', 'text' => 'text-indigo-600', 'title' => 'Payroll',         'desc' => 'Gaji & potongan pegawai'],
                    ];
                    @endphp

                    @foreach($exports as $exp)
                    <div class="bg-white border border-slate-100 rounded-2xl p-6 shadow-sm hover:-translate-y-0.5 transition-all">
                        <div class="flex items-center gap-3 mb-3">
                            <div class="w-10 h-10 {{ $exp['bg'] }} rounded-xl flex items-center justify-center">
                                @if($exp['variant'] === 'box')
                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-5 h-5 {{ $exp['text'] }}">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="m20.25 7.5-.625 10.632a2.25 2.25 0 0 1-2.247 2.118H6.622a2.25 2.25 0 0 1-2.247-2.118L3.75 7.5m8.25 3v6.75m0 0-3-3m3 3 3-3M3.375 7.5h17.25c.621 0 1.125-.504 1.125-1.125v-1.5c0-.621-.504-1.125-1.125-1.125H3.375c-.621 0-1.125.504-1.125 1.125v1.5c0 .621.504 1.125 1.125 1.125Z" />
                                </svg>
                                @elseif($exp['variant'] === 'doc')
                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-5 h-5 {{ $exp['text'] }}">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h3.75M9 15h3.75M9 18h3.75m3 .75H18a2.25 2.25 0 0 0 2.25-2.25V6.108c0-1.135-.845-2.098-1.976-2.192a48.424 48.424 0 0 0-1.123-.08m-5.801 0c-.065.21-.1.433-.1.664 0 .414.336.75.75.75h4.5a.75.75 0 0 0 .75-.75 2.25 2.25 0 0 0-.1-.664m-5.8 0A2.251 2.251 0 0 1 13.5 2.25H15c1.012 0 1.867.668 2.15 1.586m-5.8 0c-.376.023-.75.05-1.124.08C9.095 4.01 8.25 4.973 8.25 6.108V8.25m0 0H4.875c-.621 0-1.125.504-1.125 1.125v11.25c0 .621.504 1.125 1.125 1.125h9.75c.621 0 1.125-.504 1.125-1.125V9.375c0-.621-.504-1.125-1.125-1.125H8.25ZM6.75 12h.008v.008H6.75V12Zm0 3h.008v.008H6.75V15Zm0 3h.008v.008H6.75V18Z" />
                                </svg>
                                @elseif($exp['variant'] === 'users')
                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-5 h-5 {{ $exp['text'] }}">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 19.128a9.38 9.38 0 0 0 2.625.372 9.337 9.337 0 0 0 4.121-.952 4.125 4.125 0 0 0-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 0 1 8.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0 1 11.964-3.07M12 6.375a3.375 3.375 0 1 1-6.75 0 3.375 3.375 0 0 1 6.75 0Zm8.25 2.25a2.625 2.625 0 1 1-5.25 0 2.625 2.625 0 0 1 5.25 0Z" />
                                </svg>
                                @elseif($exp['variant'] === 'chart')
                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-5 h-5 {{ $exp['text'] }}">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 13.125C3 12.504 3.504 12 4.125 12h2.25c.621 0 1.125.504 1.125 1.125v6.75C7.5 20.496 6.996 21 6.375 21h-2.25A1.125 1.125 0 0 1 3 19.875v-6.75ZM9.75 8.625c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125v11.25c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 0 1-1.125-1.125V8.625ZM16.5 4.125c0-.621.504-1.125 1.125-1.125h2.25C20.496 3 21 3.504 21 4.125v15.75c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 0 1-1.125-1.125V4.125Z" />
                                </svg>
                                @elseif($exp['variant'] === 'money')
                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-5 h-5 {{ $exp['text'] }}">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 6v12m-3-2.818.879.659c1.171.879 3.07.879 4.242 0 1.172-.879 1.172-2.303 0-3.182C13.536 12.219 12.768 12 12 12c-.725 0-1.45-.22-2.003-.659-1.106-.879-1.106-2.303 0-3.182s2.9-.879 4.006 0l.415.33M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" />
                                </svg>
                                @elseif($exp['variant'] === 'brief')
                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-5 h-5 {{ $exp['text'] }}">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M20.25 14.15v4.25c0 1.094-.787 2.036-1.872 2.18-2.087.277-4.216.42-6.378.42s-4.291-.143-6.378-.42c-1.085-.144-1.872-1.086-1.872-2.18v-4.25m16.5 0a2.18 2.18 0 0 0 .75-1.661V8.706c0-1.081-.768-2.015-1.837-2.175a48.114 48.114 0 0 0-3.413-.387m4.5 8.006c-.194.165-.42.295-.673.38A23.978 23.978 0 0 1 12 15.75c-2.648 0-5.195-.429-7.577-1.22a2.016 2.016 0 0 1-.673-.38m0 0A2.18 2.18 0 0 1 3 12.489V8.706c0-1.081.768-2.015 1.837-2.175a48.111 48.111 0 0 1 3.413-.387m7.5 0V5.25A2.25 2.25 0 0 0 13.5 3h-3a2.25 2.25 0 0 0-2.25 2.25v.894m7.5 0a48.667 48.667 0 0 0-7.5 0M12 12.75h.008v.008H12v-.008Z" />
                                </svg>
                                @endif
                            </div>
                            <div>
                                <h3 class="font-bold text-slate-800 text-sm">{{ $exp['title'] }}</h3>
                                <p class="text-[11px] text-slate-500">{{ $exp['desc'] }}</p>
                            </div>
                        </div>
                        <a href="{{ $exp['url'] }}" class="block w-full bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold py-2 px-4 rounded-xl text-center text-xs transition-all">
                            Download
                        </a>
                    </div>
                    @endforeach
                </div>

                <!-- Date Filter for Export -->
                <div class="bg-white border border-slate-100 rounded-2xl p-6 shadow-sm">
                    <h3 class="text-sm font-bold text-slate-800 mb-3">Filter Tanggal untuk Transaksi & Pengeluaran</h3>
                    <div class="flex flex-wrap gap-4 items-end">
                        <div>
                            <label class="text-xs font-semibold text-slate-500 block mb-1">Dari Tanggal</label>
                            <input type="date" id="export-date-from" class="border border-slate-200 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-emerald-300">
                        </div>
                        <div>
                            <label class="text-xs font-semibold text-slate-500 block mb-1">Sampai Tanggal</label>
                            <input type="date" id="export-date-to" class="border border-slate-200 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-emerald-300">
                        </div>
                        <button onclick="exportWithFilter('sales')" class="bg-[#13B077] hover:bg-[#0f9966] text-white font-bold py-2 px-4 rounded-lg text-sm transition-all">
                            Export Transaksi
                        </button>
                        <button onclick="exportWithFilter('expenses')" class="bg-amber-500 hover:bg-amber-600 text-white font-bold py-2 px-4 rounded-lg text-sm transition-all">
                            Export Pengeluaran
                        </button>
                    </div>
                </div>

                <!-- Existing Export Files -->
                <div class="bg-white border border-slate-100 rounded-2xl p-6 shadow-sm">
                    <h3 class="text-sm font-bold text-slate-800 mb-3">File Export Tersimpan</h3>
                    <div id="export-files-list" class="text-sm text-slate-400">Memuat...</div>
                </div>
            </div>

            <!-- ═══════════ TAB: JADWAL ═══════════ -->
            <div id="panel-schedule" class="space-y-6 hidden">
                <div class="bg-white border border-slate-100 rounded-2xl p-6 shadow-sm">
                    <h3 class="text-sm font-bold text-slate-800 mb-4">Pengaturan Jadwal Otomatis</h3>

                    <!-- Backup Section -->
                    <div class="mb-6">
                        <div class="flex items-center justify-between mb-4">
                            <div>
                                <h4 class="text-sm font-semibold text-slate-700">Backup Database</h4>
                                <p class="text-xs text-slate-400">Atur jadwal backup otomatis</p>
                            </div>
                            <button onclick="toggleScheduleBtn(this, 'backup_enabled')" id="btn-backup-toggle" data-state="true" class="px-4 py-1.5 max-lg:min-h-8 max-lg:inline-flex max-lg:items-center rounded-lg text-xs font-semibold transition-all bg-[#13B077] text-white">Aktif</button>
                        </div>
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                            <div>
                                <label class="text-xs font-semibold text-slate-500 block mb-1.5">Backup setiap (jam)</label>
                                <input type="number" id="sched-backup-interval" min="1" max="168" value="6" class="w-full border border-slate-200 rounded-xl px-3 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-emerald-300" onchange="saveSchedule()">
                            </div>
                            <div>
                                <label class="text-xs font-semibold text-slate-500 block mb-1.5">Backup harian jam</label>
                                <input type="time" id="sched-backup-daily-time" value="03:00" class="w-full border border-slate-200 rounded-xl px-3 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-emerald-300" onchange="saveSchedule()">
                            </div>
                            <div id="retention-row">
                                <label class="text-xs font-semibold text-slate-500 block mb-1.5">Simpan backup selama (hari)</label>
                                <input type="number" id="sched-backup-retention" min="1" max="365" value="7" class="w-full border border-slate-200 rounded-xl px-3 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-emerald-300" onchange="saveSchedule()">
                            </div>
                        </div>
                        <div class="mt-4 flex items-center justify-between">
                            <div>
                                <h4 class="text-xs font-semibold text-slate-500">Hapus Backup Kedaluwarsa</h4>
                                <p class="text-[10px] text-slate-400">Otomatis hapus file backup lebih tua dari retensi</p>
                            </div>
                            <button onclick="toggleScheduleBtn(this, 'cleanup_enabled')" id="btn-cleanup-toggle" data-state="true" class="px-4 py-1.5 max-lg:min-h-8 max-lg:inline-flex max-lg:items-center rounded-lg text-xs font-semibold transition-all bg-[#13B077] text-white">Aktif</button>
                        </div>
                    </div>

                    <!-- Export Section -->
                    <div class="pt-6 border-t border-slate-100">
                        <div class="flex items-center justify-between mb-4">
                            <div>
                                <h4 class="text-sm font-semibold text-slate-700">Export Excel</h4>
                                <p class="text-xs text-slate-400">Atur jadwal export otomatis</p>
                            </div>
                            <button onclick="toggleScheduleBtn(this, 'export_enabled')" id="btn-export-toggle" data-state="true" class="px-4 py-1.5 max-lg:min-h-8 max-lg:inline-flex max-lg:items-center rounded-lg text-xs font-semibold transition-all bg-[#13B077] text-white">Aktif</button>
                        </div>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <div>
                                <label class="text-xs font-semibold text-slate-500 block mb-1.5">Export harian jam</label>
                                <input type="time" id="sched-export-time" value="23:59" class="w-full border border-slate-200 rounded-xl px-3 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-emerald-300" onchange="saveSchedule()">
                            </div>
                        </div>
                    </div>

                    <div class="mt-6 pt-4 border-t border-slate-100 flex justify-end">
                        <button onclick="saveSchedule()" id="btn-save-schedule" class="bg-[#13B077] hover:bg-[#0f9966] text-white font-bold py-2.5 px-6 rounded-xl text-sm transition-all flex items-center gap-1.5">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-4 h-4"><path stroke-linecap="round" stroke-linejoin="round" d="M16.5 3.75V16.5L12 14.25 7.5 16.5V3.75m9 0H18A2.25 2.25 0 0 1 20.25 6v12A2.25 2.25 0 0 1 18 20.25H6A2.25 2.25 0 0 1 3.75 18V6A2.25 2.25 0 0 1 6 3.75h1.5m9 0h-9" /></svg>
                            Simpan Jadwal
                        </button>
                    </div>
                </div>
            </div>

        </div>
    </main>

    <script src="{{ asset('js/inline-table-tools.js') }}?v={{ filemtime(public_path('js/inline-table-tools.js')) }}"></script>
    <script>
        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content;

        // ── Tab Switching ──
        window.switchTab = function(tab) {
            document.querySelectorAll('.tab-btn').forEach(b => {
                b.classList.remove('bg-white', 'text-slate-800', 'shadow-sm');
                b.classList.add('text-slate-500');
            });
            document.getElementById('tab-' + tab).classList.add('bg-white', 'text-slate-800', 'shadow-sm');
            document.getElementById('tab-' + tab).classList.remove('text-slate-500');

            document.getElementById('panel-backup').classList.toggle('hidden', tab !== 'backup');
            document.getElementById('panel-export').classList.toggle('hidden', tab !== 'export');
            document.getElementById('panel-schedule').classList.toggle('hidden', tab !== 'schedule');

            if (tab === 'export') loadExportFiles();
            if (tab === 'schedule') loadSchedule();
            if (tab === 'backup') loadBackups();
        };

        // ── Backup Functions ──
        window.createFullBackup = async function() {
            const btn = document.getElementById('btn-backup-full');
            btn.disabled = true;
            btn.textContent = 'Memproses...';

            try {
                const res = await fetch('/api/backups/create-full', {
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' },
                });
                const data = await res.json().catch(() => ({ message: 'Server tidak membalas dengan benar (HTTP ' + res.status + '). Lihat storage/logs/laravel.log.' }));
                if (data.success) {
                    SwalSuccess('Berhasil', data.message);
                    loadBackups();
                } else {
                    SwalError('Gagal', data.message);
                }
            } catch (e) {
                SwalError('Error', 'Gagal memicu full backup: ' + e.message);
            } finally {
                btn.disabled = false;
                btn.textContent = 'Full Backup Zip';
            }
        };

        window.createBackup = async function() {
            const btn = document.getElementById('btn-backup');
            btn.disabled = true;
            btn.textContent = 'Memproses backup...';

            try {
                const res = await fetch('/api/backups/create', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrfToken }
                });
                const data = await res.json().catch(() => ({ message: 'Server tidak membalas dengan benar (HTTP ' + res.status + '). Lihat storage/logs/laravel.log.' }));

                if (data.success) {
                    btn.textContent = '✓ Backup Berhasil!';
                    setTimeout(() => { btn.textContent = 'Mulai Backup DB'; btn.disabled = false; }, 2000);
                    loadBackups();
                } else {
                    btn.textContent = '✗ Gagal: ' + (data.message || 'Kesalahan tidak diketahui');
                    setTimeout(() => { btn.textContent = 'Mulai Backup DB'; btn.disabled = false; }, 3000);
                }
            } catch (e) {
                btn.textContent = '✗ Kesalahan: ' + e.message;
                setTimeout(() => { btn.textContent = 'Mulai Backup DB'; btn.disabled = false; }, 3000);
            }
        };

        window.createMediaBackup = async function() {
            const btn = document.getElementById('btn-backup-media');
            if (btn) { btn.disabled = true; btn.textContent = 'Membuat Zip Media...'; }

            try {
                const res = await fetch('/api/backups/create-media', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrfToken }
                });
                const data = await res.json().catch(() => ({ message: 'Server tidak membalas dengan benar (HTTP ' + res.status + '). Lihat storage/logs/laravel.log.' }));

                if (data.success) {
                    if (btn) { btn.textContent = '✓ Backup Media Berhasil!'; setTimeout(() => { btn.textContent = 'Backup Media (.zip)'; btn.disabled = false; }, 2000); }
                    loadBackups();
                } else {
                    if (btn) { btn.textContent = '✗ Gagal: ' + (data.message || 'Error'); setTimeout(() => { btn.textContent = 'Backup Media (.zip)'; btn.disabled = false; }, 3000); }
                }
            } catch (e) {
                if (btn) { btn.textContent = '✗ Kesalahan: ' + e.message; setTimeout(() => { btn.textContent = 'Backup Media (.zip)'; btn.disabled = false; }, 3000); }
            }
        };

        window.loadBackups = async function() {
            try {
                const res = await fetch('/api/backups');
                const data = await res.json();

                // Update last backup info
                const infoEl = document.getElementById('last-backup-info');
                const badgeEl = document.getElementById('backup-status-badge');

                if (data.last_backup) {
                    const lastDate = new Date(data.last_backup);
                    infoEl.textContent = fmtTanggalJam(lastDate);

                    const hoursSince = (Date.now() - lastDate.getTime()) / 3600000;
                    if (hoursSince < 6) {
                        badgeEl.textContent = '✓ Backup Fresh';
                        badgeEl.className = 'w-full text-center py-2 rounded-xl text-xs font-bold bg-emerald-50 text-emerald-700';
                    } else {
                        badgeEl.textContent = '⚠ Perlu Backup (' + Math.round(hoursSince) + ' jam lalu)';
                        badgeEl.className = 'w-full text-center py-2 rounded-xl text-xs font-bold bg-amber-50 text-amber-700';
                    }
                } else {
                    infoEl.textContent = 'Belum ada backup';
                    badgeEl.textContent = '✗ Belum pernah backup';
                    badgeEl.className = 'w-full text-center py-2 rounded-xl text-xs font-bold bg-rose-50 text-rose-700';
                }

                // Render backup table
                const tbody = document.getElementById('backup-tbody');
                if (data.backups.length === 0) {
                    tbody.innerHTML = '<tr><td colspan="5" class="py-8 text-center text-slate-400">Belum ada file backup.</td></tr>';
                    return;
                }

                tbody.innerHTML = data.backups.map(b => `
                    <tr class="border-b border-slate-50 hover:bg-slate-50 transition-all">
                        <td class="py-3 pr-4 font-mono text-xs text-slate-600">${b.filename}</td>
                        <td class="py-3 pr-4 text-slate-600">${b.size_mb} MB</td>
                        <td class="py-3 pr-4 text-slate-500">${fmtTanggalJam(b.created_at)}</td>
                        <td class="py-3 pr-4 text-slate-400">${b.age_hours}h ago</td>
                        <td class="py-3 text-right space-x-1">
                            <a href="/api/backups/${encodeURIComponent(b.filename)}/download" class="inline-block bg-blue-50 hover:bg-blue-100 text-blue-600 font-semibold px-3 py-1.5 rounded-lg text-xs transition-all">⬇</a>
                            <button onclick="restoreBackup('${b.filename}')" class="bg-amber-50 hover:bg-amber-100 text-amber-600 font-semibold px-3 py-1.5 rounded-lg text-xs transition-all">↻</button>
                            <button onclick="deleteBackup('${b.filename}')" class="bg-rose-50 hover:bg-rose-100 text-rose-600 font-semibold px-3 py-1.5 rounded-lg text-xs transition-all">✗</button>
                        </td>
                    </tr>
                `).join('');
            } catch (e) {
                console.error('Failed to load backups:', e);
            }
        };

        window.deleteBackup = async function(filename) {
            const confirmed = await SwalConfirm('Hapus Backup?', `File "${filename}" akan dihapus permanen.`, 'warning', 'Hapus', true);
            if (!confirmed) return;

            await fetch('/api/backups/' + encodeURIComponent(filename), {
                method: 'DELETE',
                headers: { 'X-CSRF-TOKEN': csrfToken }
            });
            loadBackups();
        };

        window.restoreBackup = async function(filename) {
            const confirmed = await SwalConfirm(
                'Restore Database?',
                `⚠ PERHATIAN: Database saat ini akan DITIMPA dengan backup "${filename}". Data yang belum di-backup akan hilang.`,
                'warning',
                'Ya, Restore',
                true
            );
            if (!confirmed) return;

            try {
                const res = await fetch('/api/backups/' + encodeURIComponent(filename) + '/restore', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrfToken }
                });
                const data = await res.json().catch(() => ({ message: 'Server tidak membalas dengan benar (HTTP ' + res.status + '). Lihat storage/logs/laravel.log.' }));
                if (!res.ok || data.success === false) {
                    SwalError('Restore Gagal', data.message || 'Restore gagal.');
                    return;
                }
                await SwalSuccess('Restore Berhasil', data.message);
            } catch (e) {
                SwalError('Restore Gagal', e.message);
            }
        };

        window.restoreFromFile = async function(input) {
            const file = input.files[0];
            input.value = '';
            if (!file) return;
            const ext = ['.sql.gz', '.sql', '.zip'].find(e => file.name.toLowerCase().endsWith(e));
            if (!ext) { SwalError('Format tidak didukung', 'Gunakan file .sql, .sql.gz, atau Full Backup .zip.'); return; }

            const r = await Swal.fire({
                icon: 'warning',
                title: 'Pulihkan dari file?',
                html: `<div class="text-sm text-left">Semua data sekarang akan <b>DIGANTI</b> dengan isi file <b></b>. Data yang diinput setelah file itu dibuat akan HILANG.<br><br>Sistem membuat backup pengaman dulu (muncul di daftar dengan nama <i>sebelum-pulihkan</i>).<br><br>Ketik <b>PULIHKAN</b> untuk melanjutkan:</div>`,
                input: 'text',
                showCancelButton: true,
                confirmButtonText: 'Pulihkan Sekarang',
                cancelButtonText: 'Batal',
                confirmButtonColor: '#e11d48',
                didOpen: () => { Swal.getHtmlContainer().querySelector('b:nth-of-type(2)').textContent = file.name; },
                inputValidator: v => v === 'PULIHKAN' ? null : 'Ketik PULIHKAN persis (huruf besar).',
            });
            if (!r.isConfirmed) return;

            Swal.fire({ title: 'Memulihkan...', text: 'Jangan tutup atau muat ulang halaman. Proses bisa beberapa menit.', allowOutsideClick: false, allowEscapeKey: false, didOpen: () => Swal.showLoading() });
            const fd = new FormData();
            fd.append('file', file);
            fd.append('confirm', 'PULIHKAN');
            try {
                const res = await fetch('/api/backups/restore-upload', {
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' },
                    body: fd,
                });
                const data = await res.json().catch(() => ({ message: 'Server tidak membalas dengan benar (HTTP ' + res.status + ').' }));
                if (res.ok && data.success) {
                    await SwalSuccess('Pemulihan Berhasil', data.message);
                    window.location.reload();
                } else {
                    SwalError('Pemulihan Gagal', data.message || 'Periksa file.');
                    loadBackups();
                }
            } catch (e) {
                SwalError('Pemulihan Gagal', 'Koneksi terputus: ' + e.message + '. Cek daftar backup lalu coba lagi.');
            }
        };

        // ── Export Functions ──
        window.exportWithFilter = function(type) {
            const dateFrom = document.getElementById('export-date-from').value;
            const dateTo = document.getElementById('export-date-to').value;
            let url = '/api/export/' + type + '?';
            if (dateFrom) url += 'date_from=' + dateFrom + '&';
            if (dateTo) url += 'date_to=' + dateTo;
            window.location.href = url;
        };

        window.loadExportFiles = async function() {
            try {
                const res = await fetch('/api/exports');
                const data = await res.json();
                const el = document.getElementById('export-files-list');

                if (data.exports.length === 0) {
                    el.innerHTML = '<p class="text-slate-400 text-xs">Belum ada file export tersimpan.</p>';
                    return;
                }

                el.innerHTML = '<div class="space-y-2">' + data.exports.map(f => `
                    <div class="flex items-center justify-between bg-slate-50 rounded-xl px-4 py-2.5">
                        <div>
                            <span class="font-mono text-xs text-slate-600">${f.filename}</span>
                            <span class="text-[10px] text-slate-400 ml-2">${f.size_mb} MB · ${fmtTanggalJam(f.created_at)}</span>
                        </div>
                        <div class="flex gap-1">
                            <a href="/api/exports/${encodeURIComponent(f.filename)}/download" class="bg-blue-50 hover:bg-blue-100 text-blue-600 font-semibold px-2.5 py-1 rounded-lg text-xs transition-all">⬇</a>
                            <button onclick="deleteExport('${f.filename}')" class="bg-rose-50 hover:bg-rose-100 text-rose-600 font-semibold px-2.5 py-1 rounded-lg text-xs transition-all">✗</button>
                        </div>
                    </div>
                `).join('') + '</div>';
            } catch (e) {
                console.error('Failed to load exports:', e);
            }
        };

        window.deleteExport = async function(filename) {
            const confirmed = await SwalConfirm('Hapus Export?', `File "${filename}" akan dihapus.`, 'warning', 'Hapus', true);
            if (!confirmed) return;
            await fetch('/api/exports/' + encodeURIComponent(filename), {
                method: 'DELETE',
                headers: { 'X-CSRF-TOKEN': csrfToken }
            });
            loadExportFiles();
        };

        // ── Schedule Functions ──
        window.setToggleBtn = function(btn, active) {
            btn.dataset.state = active ? 'true' : 'false';
            btn.textContent = active ? 'Aktif' : 'Nonaktif';
            btn.className = active
                ? 'px-4 py-1.5 max-lg:min-h-8 max-lg:inline-flex max-lg:items-center rounded-lg text-xs font-semibold transition-all bg-[#13B077] text-white'
                : 'px-4 py-1.5 max-lg:min-h-8 max-lg:inline-flex max-lg:items-center rounded-lg text-xs font-semibold transition-all bg-slate-200 text-slate-500';
        };

        window.toggleScheduleBtn = function(btn, key) {
            const active = btn.dataset.state !== 'true';
            setToggleBtn(btn, active);
            if (key === 'cleanup_enabled') {
                document.getElementById('retention-row').classList.toggle('hidden', !active);
            }
            saveSchedule();
        };

        window.loadSchedule = async function() {
            try {
                const res = await fetch('/api/settings/schedule');
                const data = await res.json();

                setToggleBtn(document.getElementById('btn-backup-toggle'), data.backup_enabled === 'true');
                setToggleBtn(document.getElementById('btn-cleanup-toggle'), data.cleanup_enabled === 'true');
                document.getElementById('retention-row').classList.toggle('hidden', data.cleanup_enabled !== 'true');
                setToggleBtn(document.getElementById('btn-export-toggle'), data.export_enabled === 'true');
                document.getElementById('sched-backup-interval').value = data.backup_interval_hours || '6';
                document.getElementById('sched-backup-daily-time').value = data.backup_daily_time || '03:00';
                document.getElementById('sched-backup-retention').value = data.backup_retention_days || '7';
                document.getElementById('sched-export-time').value = data.export_time || '23:59';
            } catch (e) {
                console.error('Failed to load schedule:', e);
            }
        };

        window.saveSchedule = async function() {
            const btn = document.getElementById('btn-save-schedule');
            btn.disabled = true;
            btn.innerHTML = `
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-4 h-4 animate-spin"><path stroke-linecap="round" stroke-linejoin="round" d="M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0 3.181 3.183a8.25 8.25 0 0 0 13.803-3.7M4.031 9.865a8.25 8.25 0 0 1 13.803-3.7l3.181 3.182" /></svg>
                Menyimpan...
            `;

            try {
                const body = {
                    backup_enabled: document.getElementById('btn-backup-toggle').dataset.state,
                    backup_interval_hours: document.getElementById('sched-backup-interval').value,
                    backup_daily_time: document.getElementById('sched-backup-daily-time').value,
                    backup_retention_days: document.getElementById('sched-backup-retention').value,
                    cleanup_enabled: document.getElementById('btn-cleanup-toggle').dataset.state,
                    export_enabled: document.getElementById('btn-export-toggle').dataset.state,
                    export_time: document.getElementById('sched-export-time').value,
                };

                const res = await fetch('/api/settings/schedule', {
                    method: 'PUT',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken },
                    body: JSON.stringify(body)
                });
                const data = await res.json();

                if (data.success) {
                    btn.innerHTML = `
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-4 h-4"><path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5" /></svg>
                        Tersimpan!
                    `;
                    btn.classList.remove('bg-[#13B077]', 'hover:bg-[#0f9966]');
                    btn.classList.add('bg-emerald-600');
                    loadJadwalCard();
                } else {
                    btn.innerHTML = 'Simpan Jadwal';
                    SwalError('Gagal Menyimpan', data.message || 'Periksa input.');
                }
            } catch (e) {
                SwalError('Gagal Menyimpan', e.message);
            } finally {
                setTimeout(() => {
                    btn.disabled = false;
                    btn.innerHTML = `
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-4 h-4"><path stroke-linecap="round" stroke-linejoin="round" d="M16.5 3.75V16.5L12 14.25 7.5 16.5V3.75m9 0H18A2.25 2.25 0 0 1 20.25 6v12A2.25 2.25 0 0 1 18 20.25H6A2.25 2.25 0 0 1 3.75 18V6A2.25 2.25 0 0 1 6 3.75h1.5m9 0h-9" /></svg>
                        Simpan Jadwal
                    `;
                    btn.classList.add('bg-[#13B077]', 'hover:bg-[#0f9966]');
                    btn.classList.remove('bg-emerald-600');
                }, 2000);
            }
        };

        window.loadJadwalCard = async function() {
            try {
                const res = await fetch('/api/settings/schedule');
                const data = await res.json();

                const statusEl = document.getElementById('jadwal-status-text');
                const detailEl = document.getElementById('jadwal-detail');

                const backupEnabled = data.backup_enabled === 'true';
                const exportEnabled = data.export_enabled === 'true';

                if (!backupEnabled && !exportEnabled) {
                    statusEl.textContent = 'Jadwal otomatis tidak aktif';
                    statusEl.className = 'text-[11px] text-slate-400';
                    detailEl.innerHTML = '<div class="text-slate-400">Semua jadwal dinonaktifkan melalui tab Jadwal.</div>';
                    return;
                }

                statusEl.textContent = 'Backup berjalan otomatis';
                statusEl.className = 'text-[11px] text-slate-400';

                let html = '';

                if (backupEnabled) {
                    html += `<div class="flex justify-between"><span>Setiap ${data.backup_interval_hours} jam</span><span class="font-semibold text-emerald-600">✓ Aktif</span></div>`;
                    html += `<div class="flex justify-between"><span>Daily jam ${data.backup_daily_time}</span><span class="font-semibold text-emerald-600">✓ Aktif</span></div>`;
                    if (data.cleanup_enabled === 'true') {
                        html += `<div class="flex justify-between"><span>Retensi</span><span class="font-semibold">${data.backup_retention_days} hari</span></div>`;
                    }
                    html += `<div class="flex justify-between"><span>Hapus expired</span><span class="font-semibold ${data.cleanup_enabled === 'true' ? 'text-emerald-600' : 'text-slate-400'}">${data.cleanup_enabled === 'true' ? '✓ Aktif' : 'Nonaktif'}</span></div>`;
                }

                if (exportEnabled) {
                    html += `<div class="flex justify-between"><span>Export Excel</span><span class="font-semibold text-emerald-600">✓ Aktif</span></div>`;
                    html += `<div class="flex justify-between"><span>Daily jam ${data.export_time}</span><span class="font-semibold">Otomatis</span></div>`;
                }

                detailEl.innerHTML = html;
            } catch (e) {
                console.error('Failed to load jadwal card:', e);
            }
        };

        // ── Init ──
        document.addEventListener('DOMContentLoaded', () => {
            loadBackups();
            loadJadwalCard();
            loadSchedule();
            loadExportFiles();
        });
    </script>

    @include('partials.footer-scripts')
</body>
</html>
