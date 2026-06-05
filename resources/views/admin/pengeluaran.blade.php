@include('partials.head', ['title' => 'Manajemen OPEX - Bengkel Pro', 'allowedRoles' => ['admin']])
<body class="h-full bg-slate-50 flex overflow-hidden">

    <!-- LEFT SIDEBAR -->
    @include('partials.sidebar-admin', ['active' => 'pengeluaran'])

    <!-- MAIN CONTENT AREA -->
    <main class="flex-1 flex flex-col min-w-0 overflow-y-auto">
        <!-- Top Bar Header -->
        @include('partials.header-admin')

        <!-- Content Body -->
        <div class="p-8 space-y-8">
            <!-- Toast notification -->
            <div id="toast" class="hidden fixed bottom-5 right-5 z-50 flex items-center gap-3 bg-slate-900 text-white px-5 py-3.5 rounded-2xl shadow-xl transition-all duration-300">
                <span class="w-2.5 h-2.5 rounded-full bg-emerald-400"></span>
                <span id="toast-message" class="text-sm font-semibold">Tindakan disetujui!</span>
            </div>

            <!-- Page Title -->
            <div class="flex justify-between items-center">
                <div>
                    <h2 class="text-2xl font-extrabold text-slate-800 tracking-tight">Manajemen OPEX & Alokasi Entitas</h2>
                    <p class="text-slate-500 text-sm mt-1">Setujui pengeluaran harian kasir dan kelola pembagian beban Andi/Budi/Ceci.</p>
                </div>
            </div>

            <!-- Stat Cards -->
            <section class="grid grid-cols-1 sm:grid-cols-3 gap-6">
                <div class="bg-white border border-slate-100 rounded-3xl p-6 shadow-sm">
                    <span class="text-xs font-semibold text-slate-400 block tracking-wide uppercase">Total OPEX Terhitung (Mei)</span>
                    <span id="total-opex" class="text-2xl font-extrabold text-slate-800 mt-2 block">Rp 2.450.000</span>
                </div>
                <div class="bg-white border border-slate-100 rounded-3xl p-6 shadow-sm">
                    <span class="text-xs font-semibold text-slate-400 block tracking-wide uppercase">Menunggu Persetujuan</span>
                    <span id="pending-count" class="text-2xl font-extrabold text-amber-600 mt-2 block">2 Pengajuan</span>
                </div>
                <div class="bg-white border border-slate-100 rounded-3xl p-6 shadow-sm">
                    <span class="text-xs font-semibold text-slate-400 block tracking-wide uppercase">Pembagian Beban</span>
                    <span class="text-2xl font-extrabold text-[#12A26A] mt-2 block">3 Entity Owner</span>
                </div>
            </section>

            <!-- Main Split Grid -->
            <div class="grid grid-cols-1 xl:grid-cols-3 gap-8 items-start">
                
                <!-- Left: OPEX Ledger with approval workflow (Col Span 2) -->
                <div class="xl:col-span-2 space-y-6">
                    <div class="bg-white border border-slate-100 rounded-3xl p-6 shadow-sm">
                        <h3 class="text-lg font-bold text-slate-800 mb-6">Ledger Persetujuan & Riwayat Pengeluaran</h3>

                        <div class="overflow-x-auto">
                            <table class="w-full border-collapse text-left text-sm text-slate-600">
                                <thead>
                                    <tr class="bg-slate-50/50 border-b border-slate-100 text-[10px] font-bold text-slate-400 tracking-wider uppercase select-none">
                                        <th class="px-4 py-3">Waktu</th>
                                        <th class="px-4 py-3">Nama Pengeluaran</th>
                                        <th class="px-4 py-3">Alokasi</th>
                                        <th class="px-4 py-3 text-right">Nominal</th>
                                        <th class="px-4 py-3 text-center">Status</th>
                                        <th class="px-4 py-3 text-center">Tindakan</th>
                                    </tr>
                                </thead>
                                <tbody id="opex-table-body" class="divide-y divide-slate-50 font-medium">
                                    <!-- Pending 1 -->
                                    <tr class="hover:bg-slate-50/30 transition-colors" data-opex-id="1">
                                        <td class="px-4 py-4 text-slate-400 font-normal">Hari ini, 14:20</td>
                                        <td class="px-4 py-4">
                                            <span class="text-slate-800 font-semibold block">Bensin Pertamax (Motor Kurir)</span>
                                            <span class="text-[10px] text-slate-400">Kategori: Utilitas</span>
                                        </td>
                                        <td class="px-4 py-4 text-slate-600 font-semibold">Entitas Budi</td>
                                        <td class="px-4 py-4 text-right text-slate-800 font-bold" data-amount-val="150000">Rp 150.000</td>
                                        <td class="px-4 py-4 text-center">
                                            <span class="status-badge inline-flex items-center px-3 py-1 rounded-full bg-amber-50 text-amber-700 border border-amber-100/50 text-[10px] font-extrabold uppercase tracking-wide">
                                                Pending
                                            </span>
                                        </td>
                                        <td class="px-4 py-4 text-center space-x-1">
                                            <button onclick="approveOpex(1, 'Budi', 150000)" class="btn-approve bg-[#12A26A] hover:bg-[#0e7d51] text-white px-2.5 py-1 rounded-lg text-xs font-bold shadow-sm transition-all cursor-pointer">Setujui</button>
                                            <button onclick="rejectOpex(1)" class="btn-reject bg-slate-100 hover:bg-slate-200 text-slate-600 px-2.5 py-1 rounded-lg text-xs font-bold transition-all cursor-pointer">Tolak</button>
                                        </td>
                                    </tr>

                                    <!-- Pending 2 -->
                                    <tr class="hover:bg-slate-50/30 transition-colors" data-opex-id="2">
                                        <td class="px-4 py-4 text-slate-400 font-normal">Hari ini, 10:15</td>
                                        <td class="px-4 py-4">
                                            <span class="text-slate-800 font-semibold block">Sapu & Alat Pel (Gudang Baru)</span>
                                            <span class="text-[10px] text-slate-400">Kategori: Kebersihan</span>
                                        </td>
                                        <td class="px-4 py-4 text-slate-600 font-semibold">Dibagi Rata</td>
                                        <td class="px-4 py-4 text-right text-slate-800 font-bold" data-amount-val="60000">Rp 60.000</td>
                                        <td class="px-4 py-4 text-center">
                                            <span class="status-badge inline-flex items-center px-3 py-1 rounded-full bg-amber-50 text-amber-700 border border-amber-100/50 text-[10px] font-extrabold uppercase tracking-wide">
                                                Pending
                                            </span>
                                        </td>
                                        <td class="px-4 py-4 text-center space-x-1">
                                            <button onclick="approveOpex(2, 'Dibagi Rata', 60000)" class="btn-approve bg-[#12A26A] hover:bg-[#0e7d51] text-white px-2.5 py-1 rounded-lg text-xs font-bold shadow-sm transition-all cursor-pointer">Setujui</button>
                                            <button onclick="rejectOpex(2)" class="btn-reject bg-slate-100 hover:bg-slate-200 text-slate-600 px-2.5 py-1 rounded-lg text-xs font-bold transition-all cursor-pointer">Tolak</button>
                                        </td>
                                    </tr>

                                    <!-- Pre-Approved 1 -->
                                    <tr class="hover:bg-slate-50/30 transition-colors opacity-70">
                                        <td class="px-4 py-4 text-slate-400 font-normal">Kemarin, 16:30</td>
                                        <td class="px-4 py-4">
                                            <span class="text-slate-800 font-semibold block">Token Listrik Bengkel</span>
                                            <span class="text-[10px] text-slate-400">Kategori: Utilitas</span>
                                        </td>
                                        <td class="px-4 py-4 text-slate-600 font-semibold">Dibagi Rata</td>
                                        <td class="px-4 py-4 text-right text-slate-800 font-bold">Rp 300.000</td>
                                        <td class="px-4 py-4 text-center">
                                            <span class="inline-flex items-center px-3 py-1 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-100/50 text-[10px] font-extrabold uppercase tracking-wide">
                                                Disetujui
                                            </span>
                                        </td>
                                        <td class="px-4 py-4 text-center text-slate-400 text-xs">-</td>
                                    </tr>

                                    <!-- Pre-Approved 2 -->
                                    <tr class="hover:bg-slate-50/30 transition-colors opacity-70">
                                        <td class="px-4 py-4 text-slate-400 font-normal">Kemarin, 11:00</td>
                                        <td class="px-4 py-4">
                                            <span class="text-slate-800 font-semibold block">Air Minum Galon Staf (Aqua)</span>
                                            <span class="text-[10px] text-slate-400">Kategori: Konsumsi</span>
                                        </td>
                                        <td class="px-4 py-4 text-slate-600 font-semibold">Entitas Andi</td>
                                        <td class="px-4 py-4 text-right text-slate-800 font-bold">Rp 40.000</td>
                                        <td class="px-4 py-4 text-center">
                                            <span class="inline-flex items-center px-3 py-1 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-100/50 text-[10px] font-extrabold uppercase tracking-wide">
                                                Disetujui
                                            </span>
                                        </td>
                                        <td class="px-4 py-4 text-center text-slate-400 text-xs">-</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <!-- Right Column: Entity Allocation Visual (M8-3) -->
                <div class="space-y-6">
                    <div class="bg-white border border-slate-100 rounded-3xl p-6 shadow-sm">
                        <h3 class="text-lg font-bold text-slate-800 mb-2">Alokasi Beban Pemilik</h3>
                        <p class="text-slate-400 text-xs mb-6">Porsi total pengeluaran operasional yang dibebankan ke masing-masing kas owner.</p>

                        <!-- Progress stack for Andi/Budi/Ceci -->
                        <div class="space-y-5" id="allocation-stats">
                            <!-- Andi -->
                            <div class="space-y-1.5" data-entity="Andi">
                                <div class="flex justify-between text-xs font-bold">
                                    <span class="text-slate-700">Andi (Entitas A)</span>
                                    <span id="alloc-val-Andi" class="text-slate-800" data-val="825000">Rp 825.000 (33.6%)</span>
                                </div>
                                <div class="w-full bg-slate-100 rounded-full h-2.5 overflow-hidden">
                                    <div id="alloc-bar-Andi" class="bg-emerald-600 h-2.5 rounded-full" style="width: 33.6%"></div>
                                </div>
                            </div>

                            <!-- Budi -->
                            <div class="space-y-1.5" data-entity="Budi">
                                <div class="flex justify-between text-xs font-bold">
                                    <span class="text-slate-700">Budi (Entitas B)</span>
                                    <span id="alloc-val-Budi" class="text-slate-800" data-val="975000">Rp 975.000 (39.8%)</span>
                                </div>
                                <div class="w-full bg-slate-100 rounded-full h-2.5 overflow-hidden">
                                    <div id="alloc-bar-Budi" class="bg-teal-600 h-2.5 rounded-full" style="width: 39.8%"></div>
                                </div>
                            </div>

                            <!-- Ceci -->
                            <div class="space-y-1.5" data-entity="Ceci">
                                <div class="flex justify-between text-xs font-bold">
                                    <span class="text-slate-700">Ceci (Entitas C)</span>
                                    <span id="alloc-val-Ceci" class="text-slate-800" data-val="650000">Rp 650.000 (26.6%)</span>
                                </div>
                                <div class="w-full bg-slate-100 rounded-full h-2.5 overflow-hidden">
                                    <div id="alloc-bar-Ceci" class="bg-sky-600 h-2.5 rounded-full" style="width: 26.6%"></div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

            </div>
        </div>
    </main>

    <!-- JS Approval Logic -->
    <script>
        let opexList = [];
        const allocations = { "Andi": 0, "Budi": 0, "Ceci": 0 };

        document.addEventListener("DOMContentLoaded", () => {
            loadOpexData();
        });

        function loadOpexData() {
            const defaultOpex = [
                { id: 1, date: "2026-05-24", desc: "Token Listrik Bengkel", category: "Utilitas", amount: 300000, allocation: "Dibagi Rata", status: "approved", timestamp: "24/05/2026, 16:30" },
                { id: 2, date: "2026-05-24", desc: "Air Minum Galon Staf (Aqua)", category: "Konsumsi", amount: 40000, allocation: "Andi", status: "approved", timestamp: "24/05/2026, 11:00" },
                { id: 3, date: "2026-05-25", desc: "Bensin Pertamax (Motor Kurir)", category: "Utilitas", amount: 150000, allocation: "Budi", status: "pending", timestamp: "25/05/2026, 14:20" },
                { id: 4, date: "2026-05-25", desc: "Sapu & Alat Pel (Gudang Baru)", category: "Kebersihan", amount: 60000, allocation: "Dibagi Rata", status: "pending", timestamp: "25/05/2026, 10:15" }
            ];

            const stored = localStorage.getItem("bengkel_opex");
            if (stored) {
                opexList = JSON.parse(stored);
            } else {
                opexList = defaultOpex;
                localStorage.setItem("bengkel_opex", JSON.stringify(opexList));
            }

            renderOpex();
        }

        function formatRp(val) {
            return new Intl.NumberFormat('id-ID', {
                style: 'currency', currency: 'IDR', minimumFractionDigits: 0
            }).format(val).replace(/,00$/, '').replace('IDR', 'Rp');
        }

        function renderOpex() {
            const tbody = document.getElementById("opex-table-body");
            tbody.innerHTML = "";

            let totalOpexVal = 0;
            let pendingCountVal = 0;

            // Reset allocations
            allocations["Andi"] = 0;
            allocations["Budi"] = 0;
            allocations["Ceci"] = 0;

            opexList.forEach(op => {
                const tr = document.createElement("tr");
                const isPending = op.status === "pending";
                tr.className = `hover:bg-slate-50/30 transition-colors ${!isPending ? 'opacity-70' : ''}`;
                
                let badgeClass = "bg-amber-50 text-amber-700 border-amber-100/50";
                if (op.status === "approved") {
                    badgeClass = "bg-emerald-50 text-emerald-700 border-emerald-100/50";
                    
                    // Accumulate allocations for approved OPEX
                    const amt = parseFloat(op.amount || 0);
                    totalOpexVal += amt;
                    
                    if (op.allocation === "Dibagi Rata") {
                        allocations["Andi"] += amt / 3;
                        allocations["Budi"] += amt / 3;
                        allocations["Ceci"] += amt / 3;
                    } else if (allocations[op.allocation] !== undefined) {
                        allocations[op.allocation] += amt;
                    }
                } else if (op.status === "rejected") {
                    badgeClass = "bg-rose-50 text-rose-700 border-rose-100/50";
                } else {
                    pendingCountVal++;
                }

                let actionsHtml = "-";
                if (isPending) {
                    actionsHtml = `
                        <button onclick="approveOpex(${op.id}, '${op.allocation}', ${op.amount})" class="btn-approve bg-[#12A26A] hover:bg-[#0e7d51] text-white px-2.5 py-1 rounded-lg text-xs font-bold shadow-sm transition-all cursor-pointer">Setujui</button>
                        <button onclick="rejectOpex(${op.id})" class="btn-reject bg-slate-100 hover:bg-slate-200 text-slate-600 px-2.5 py-1 rounded-lg text-xs font-bold transition-all cursor-pointer">Tolak</button>
                    `;
                }

                tr.innerHTML = `
                    <td class="px-4 py-4 text-slate-400 font-normal">${op.timestamp || op.date || 'Hari ini'}</td>
                    <td class="px-4 py-4">
                        <span class="text-slate-800 font-semibold block">${op.desc}</span>
                        <span class="text-[10px] text-slate-400">Kategori: ${op.category}</span>
                    </td>
                    <td class="px-4 py-4 text-slate-600 font-semibold">${op.allocation === 'Dibagi Rata' ? 'Dibagi Rata' : 'Entitas ' + op.allocation}</td>
                    <td class="px-4 py-4 text-right text-slate-800 font-bold">${formatRp(op.amount)}</td>
                    <td class="px-4 py-4 text-center">
                        <span class="status-badge inline-flex items-center px-3 py-1 rounded-full ${badgeClass} text-[10px] font-extrabold uppercase tracking-wide">
                            ${op.status === 'approved' ? 'Disetujui' : (op.status === 'rejected' ? 'Ditolak' : 'Pending')}
                        </span>
                    </td>
                    <td class="px-4 py-4 text-center space-x-1">${actionsHtml}</td>
                `;
                tbody.appendChild(tr);
            });

            // Update stats
            document.getElementById('total-opex').innerText = formatRp(totalOpexVal);
            document.getElementById('pending-count').innerText = `${pendingCountVal} Pengajuan`;

            // Update allocation progress bars
            const grandTotal = allocations["Andi"] + allocations["Budi"] + allocations["Ceci"] || 1; // avoid divide by zero
            for (let entity in allocations) {
                const val = allocations[entity];
                const pct = ((val / grandTotal) * 100).toFixed(1);
                
                document.getElementById(`alloc-val-${entity}`).innerText = `${formatRp(Math.round(val))} (${pct}%)`;
                document.getElementById(`alloc-bar-${entity}`).style.width = `${pct}%`;
            }
        }

        function approveOpex(opexId, allocEntity, amount) {
            const op = opexList.find(o => o.id === opexId);
            if (!op) return;

            op.status = "approved";
            localStorage.setItem("bengkel_opex", JSON.stringify(opexList));

            // Audit log
            const currentUser = JSON.parse(localStorage.getItem("bengkel_current_user") || '{"username": "admin_bengkel"}');
            const auditLogs = JSON.parse(localStorage.getItem("bengkel_audit_logs") || "[]");
            auditLogs.unshift({
                timestamp: new Date().toLocaleString('id-ID'),
                user: currentUser.username,
                action: "Persetujuan OPEX",
                details: `Menyetujui pengeluaran "${op.desc}" senilai ${formatRp(amount)}`
            });
            localStorage.setItem("bengkel_audit_logs", JSON.stringify(auditLogs));

            renderOpex();
            showToast("Pengeluaran disetujui & alokasi finansial diperbarui!");
        }

        function rejectOpex(opexId) {
            const op = opexList.find(o => o.id === opexId);
            if (!op) return;

            op.status = "rejected";
            localStorage.setItem("bengkel_opex", JSON.stringify(opexList));

            // Audit log
            const currentUser = JSON.parse(localStorage.getItem("bengkel_current_user") || '{"username": "admin_bengkel"}');
            const auditLogs = JSON.parse(localStorage.getItem("bengkel_audit_logs") || "[]");
            auditLogs.unshift({
                timestamp: new Date().toLocaleString('id-ID'),
                user: currentUser.username,
                action: "Penolakan OPEX",
                details: `Menolak pengeluaran "${op.desc}" senilai ${formatRp(op.amount)}`
            });
            localStorage.setItem("bengkel_audit_logs", JSON.stringify(auditLogs));

            renderOpex();
            showToast("Pengeluaran ditolak.");
        }

        }
    </script>
    @include('partials.footer-scripts')
</body>
</html>
