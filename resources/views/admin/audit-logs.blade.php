@include('partials.head', ['title' => 'Log Audit - Bengkel Pro'])
<body class="h-full bg-slate-50 flex overflow-hidden">

    <!-- LEFT SIDEBAR -->
    @include('partials.sidebar-universal', ['active' => 'pengaturan'])

    <!-- MAIN CONTENT AREA -->
    <main class="flex-1 flex flex-col min-w-0 overflow-y-auto">
        <!-- Top Bar Header -->
        @include('partials.header-admin')

        <!-- Content Body -->
        <div class="p-8 space-y-8">
            <!-- Toast notification -->
            <div id="toast" class="hidden fixed bottom-5 right-5 z-50 flex items-center gap-3 bg-slate-900 text-white px-5 py-3.5 rounded-2xl shadow-xl transition-all duration-300">
                <span class="w-2.5 h-2.5 rounded-full bg-emerald-400"></span>
                <span id="toast-message" class="text-sm font-semibold">Tindakan berhasil!</span>
            </div>

            <!-- Page Title -->
            <div class="flex justify-between items-center">
                <div>
                    <h2 class="text-2xl font-extrabold text-slate-800 tracking-tight">Log Audit Aktivitas Keamanan</h2>
                    <p class="text-slate-500 text-sm mt-1">Riwayat jejak aktivitas krusial pengguna di sistem. Data bersifat tidak dapat diubah.</p>
                </div>
            </div>

            <!-- Filters -->
            <div class="bg-white border border-slate-100 rounded-3xl p-6 shadow-sm">
                <h3 class="text-sm font-bold text-slate-800 uppercase tracking-wider mb-4">Filter Log</h3>
                <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
                    <div>
                        <label for="filter-user" class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-2">Pengguna</label>
                        <select id="filter-user" data-searchable class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-slate-700 text-xs font-semibold">
                            <option value="">Semua Pengguna</option>
                            @foreach($logs->getCollection()->pluck('user')->filter()->unique('id') as $user)
                                @if($user)
                                    <option value="{{ $user->id }}">{{ $user->username }} ({{ $user->name ?? '—' }})</option>
                                @endif
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="filter-action" class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-2">Aksi</label>
                        <select id="filter-action" class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-slate-700 text-xs font-semibold">
                            <option value="">Semua Aksi</option>
                            <option value="login">Masuk</option>
                            <option value="logout">Keluar</option>
                            <option value="create">Tambah</option>
                            <option value="update">Ubah</option>
                            <option value="delete">Hapus</option>
                        </select>
                    </div>
                    <div>
                        <label for="filter-from" class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-2">Dari Tanggal</label>
                        <input type="date" id="filter-from" class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-slate-700 text-xs font-semibold">
                    </div>
                    <div>
                        <label for="filter-to" class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-2">Sampai Tanggal</label>
                        <input type="date" id="filter-to" class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-slate-700 text-xs font-semibold">
                    </div>
                </div>
            </div>

            <!-- Audit Logs Table -->
            <div class="bg-white border border-slate-100 rounded-3xl shadow-sm overflow-hidden">
                <div class="p-6 border-b border-slate-100">
                    <h3 class="text-sm font-bold text-slate-800 uppercase tracking-wider">Daftar Log Audit</h3>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm text-slate-600" data-readonly-table>
                        <thead>
                            <tr class="bg-slate-50 border-b border-slate-100 text-[10px] font-bold text-slate-400 tracking-wider uppercase">
                                <th class="px-3 py-3 w-8"></th>
                                <th class="px-4 py-3">Waktu</th>
                                <th class="px-4 py-3">Pengguna</th>
                                <th class="px-4 py-3">Aksi</th>
                                <th class="px-4 py-3">Detail</th>
                            </tr>
                        </thead>
                        <tbody id="audit-table-body">
                            @forelse ($logs as $log)
                            <tr class="hover:bg-slate-50/30 transition-colors">
                                <td class="px-3 py-3"></td>
                                <td class="px-4 py-3 font-mono text-xs text-slate-500 whitespace-nowrap">{{ $log->formatted_timestamp }}</td>
                                <td class="px-4 py-3 font-bold text-slate-800">{{ $log->user ? $log->user->username : 'system' }}</td>
                                <td class="px-4 py-3">
                                    @php
                                        $actionBadges = [
                                            'create' => 'bg-emerald-50 text-emerald-700 border-emerald-100',
                                            'update' => 'bg-indigo-50 text-indigo-700 border-indigo-100',
                                            'delete' => 'bg-rose-50 text-rose-700 border-rose-100',
                                            'login' => 'bg-blue-50 text-blue-700 border-blue-100',
                                            'logout' => 'bg-slate-100 text-slate-700 border-slate-200',
                                        ];
                                        $badgeClass = $actionBadges[$log->action] ?? 'bg-slate-100 text-slate-700 border-slate-200';
                                    @endphp
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full {{ $badgeClass }} text-[10px] font-bold uppercase">
                                        @php
                                            $actionLabels = [
                                                'create' => 'Tambah',
                                                'update' => 'Ubah',
                                                'delete' => 'Hapus',
                                                'login' => 'Masuk',
                                                'logout' => 'Keluar',
                                            ];
                                            echo $actionLabels[$log->action] ?? strtoupper($log->action);
                                        @endphp
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-slate-600 font-medium text-xs max-w-sm truncate" title="{{ $log->details }}">{{ $log->details }}</td>
                            </tr>
                            @empty
                            <tr>
                                <td colspan="5" class="px-6 py-10 text-center text-slate-400 font-medium">Belum ada log audit.</td>
                            </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Pagination -->
            @if($logs->total() > $logs->perPage())
            <div class="bg-white border border-slate-100 rounded-3xl p-6 shadow-sm">
                <div class="flex justify-center">
                    {{ $logs->links() }}
                </div>
            </div>
            @endif
        </div>

    @include('partials.footer-scripts')
    <script>
        // Read-only table - no edit functionality
        document.addEventListener('DOMContentLoaded', function() {
            // Filter functionality for audit logs
            const filterUser = document.getElementById('filter-user');
            const filterAction = document.getElementById('filter-action');
            const filterFrom = document.getElementById('filter-from');
            const filterTo = document.getElementById('filter-to');

            // Pre-populate filters from URL query params
            const urlParams = new URLSearchParams(window.location.search);
            if (filterUser) filterUser.value = urlParams.get('user_id') || '';
            if (filterAction) filterAction.value = urlParams.get('action') || '';
            if (filterFrom) filterFrom.value = urlParams.get('from') || '';
            if (filterTo) filterTo.value = urlParams.get('to') || '';

            // Apply filters on change
            [filterUser, filterAction, filterFrom, filterTo].forEach(el => {
                if (el) {
                    el.addEventListener('change', applyFilters);
                }
            });

            function applyFilters() {
                const params = new URLSearchParams(window.location.search);
                
                if (filterUser && filterUser.value) params.set('user_id', filterUser.value);
                else params.delete('user_id');
                
                if (filterAction && filterAction.value) params.set('action', filterAction.value);
                else params.delete('action');
                
                if (filterFrom && filterFrom.value) params.set('from', filterFrom.value);
                else params.delete('from');
                
                if (filterTo && filterTo.value) params.set('to', filterTo.value);
                else params.delete('to');

                window.location.search = params.toString();
            }
        });
    </script>
    </body>
</html>