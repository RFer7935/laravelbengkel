@include('partials.head', ['title' => 'Pengaturan Keamanan - Bengkel Pro', 'allowedRoles' => ['admin']])
<body class="h-full bg-slate-50 flex overflow-hidden">

    <!-- LEFT SIDEBAR -->
    @include('partials.sidebar-admin', ['active' => 'pengaturan'])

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
                    <h2 class="text-2xl font-extrabold text-slate-800 tracking-tight">Pengaturan Sistem & Keamanan</h2>
                    <p class="text-slate-500 text-sm mt-1">Kelola data akun pengguna (RBAC) dan pantau log audit aktivitas keamanan sistem.</p>
                </div>
            </div>

            <!-- Split Layout -->
            <div class="grid grid-cols-1 xl:grid-cols-3 gap-8 items-start">
                
                <!-- Left: User Accounts Management (Col Span 2) -->
                <div class="xl:col-span-2 space-y-6">
                    <div class="bg-white border border-slate-100 rounded-3xl p-6 shadow-sm space-y-6">
                        <div class="flex justify-between items-center border-b border-slate-50 pb-4">
                            <h3 class="text-sm font-bold text-slate-800 uppercase tracking-wider">Manajemen Akun Pengguna</h3>
                            <button onclick="openUserModal()" class="bg-[#12A26A] hover:bg-[#0e7d51] text-white font-bold py-2 px-3.5 rounded-xl text-xs flex items-center gap-1 transition-all cursor-pointer">
                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" class="w-3.5 h-3.5">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
                                </svg>
                                <span>Tambah Pengguna</span>
                            </button>
                        </div>

                        <div class="overflow-x-auto">
                            <table class="w-full text-left text-sm text-slate-600">
                                <thead>
                                    <tr class="bg-slate-50 border-b border-slate-100 text-[10px] font-bold text-slate-400 tracking-wider uppercase">
                                        <th class="px-4 py-3">Nama Lengkap</th>
                                        <th class="px-4 py-3">Nama Pengguna</th>
                                        <th class="px-4 py-3">Peran Akses (Role)</th>
                                        <th class="px-4 py-3 text-center">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody id="users-table-body" class="divide-y divide-slate-100 font-medium">
                                    <!-- Dynamic Rows -->
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <!-- Right: Quick Stats & Audit Summary -->
                <div class="space-y-6">
                    <div class="bg-white border border-slate-100 rounded-3xl p-6 shadow-sm space-y-4">
                        <h3 class="text-sm font-bold text-slate-800 uppercase tracking-wide">Ringkasan Sistem</h3>
                        <div class="divide-y divide-slate-50 text-xs font-semibold text-slate-600">
                            <div class="py-3 flex justify-between"><span>Jumlah Akun Aktif:</span> <span id="stat-user-count" class="text-slate-800 font-bold">3</span></div>
                            <div class="py-3 flex justify-between"><span>Status Sinkronisasi:</span> <span class="text-emerald-600 font-bold flex items-center gap-1"><span class="w-2 h-2 rounded-full bg-emerald-500 inline-block animate-ping"></span>Sinkron (Local)</span></div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Full Width Section: Audit Logs -->
            <section class="bg-white border border-slate-100 rounded-3xl shadow-sm overflow-hidden">
                <div class="p-6 border-b border-slate-100 flex justify-between items-center">
                    <div>
                        <h3 class="text-sm font-bold text-slate-800 uppercase tracking-wider">Log Audit Aktivitas Keamanan</h3>
                        <p class="text-slate-400 text-[11px] mt-0.5 font-medium">Riwayat jejak aktivitas krusial pengguna di sistem.</p>
                    </div>
                    <button onclick="clearAuditLogs()" class="text-rose-600 hover:text-rose-800 text-xs font-bold transition-all">Bersihkan Log</button>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm text-slate-600">
                        <thead>
                            <tr class="bg-slate-50 border-b border-slate-100 text-[10px] font-bold text-slate-400 tracking-wider uppercase">
                                <th class="px-6 py-4">Waktu</th>
                                <th class="px-6 py-4">Pengguna</th>
                                <th class="px-6 py-4">Aksi / Tindakan</th>
                                <th class="px-6 py-4">Detail Catatan</th>
                            </tr>
                        </thead>
                        <tbody id="audit-table-body" class="divide-y divide-slate-100 font-medium">
                            <!-- Dynamic Rows -->
                        </tbody>
                    </table>
                </div>
            </section>
        </div>
    </main>

    <!-- User Form Modal -->
    <div id="user-modal" class="hidden fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-sm flex items-center justify-center p-4">
        <div class="w-full max-w-md bg-white rounded-3xl border border-slate-100 shadow-2xl p-6 space-y-6 relative animate-in fade-in zoom-in-95 duration-200">
            <div class="flex justify-between items-center border-b border-slate-50 pb-3">
                <h4 class="text-base font-bold text-slate-800" id="modal-title">Tambah Pengguna Baru</h4>
                <button onclick="closeUserModal()" class="text-slate-400 hover:text-slate-600">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" class="w-5 h-5">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>
            
            <form onsubmit="saveUserAccount(event)" class="space-y-4">
                <input type="hidden" id="edit-user-idx" value="">
                <div>
                    <label for="usr-fullname" class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Nama Lengkap</label>
                    <input type="text" id="usr-fullname" placeholder="Contoh: Rian Hidayat" required
                        class="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-slate-800 text-sm focus:outline-none focus:border-emerald-600 focus:bg-white transition-all">
                </div>
                <div>
                    <label for="usr-username" class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Nama Pengguna (Username)</label>
                    <input type="text" id="usr-username" placeholder="Contoh: rian_bengkel" required
                        class="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-slate-800 text-sm focus:outline-none focus:border-emerald-600 focus:bg-white transition-all">
                </div>
                <div>
                    <label for="usr-password" class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Kata Sandi</label>
                    <input type="password" id="usr-password" placeholder="Min. 6 karakter" required
                        class="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-slate-800 text-sm focus:outline-none focus:border-emerald-600 focus:bg-white transition-all">
                </div>
                <div>
                    <label for="usr-role" class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Peran Akses (Role)</label>
                    <select id="usr-role" required
                        class="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-slate-700 text-sm focus:outline-none focus:border-emerald-600 focus:bg-white transition-all">
                        <option value="admin">Super Admin / Owner</option>
                        <option value="kasir">Kasir / Frontdesk</option>
                        <option value="gudang">Staf Gudang</option>
                    </select>
                </div>

                <div class="pt-4 border-t border-slate-50 flex justify-end gap-3">
                    <button type="button" onclick="closeUserModal()" class="px-4 py-2 border border-slate-200 hover:border-slate-300 text-slate-600 rounded-xl text-sm font-semibold transition-all">Batal</button>
                    <button type="submit" class="bg-[#006341] hover:bg-[#005034] text-white font-bold py-2 px-5 rounded-xl text-sm shadow-md transition-all">Simpan Akun</button>
                </div>
            </form>
        </div>
    </div>

    <!-- JS Pengaturan & User management -->
    <script>
        let users = [];
        let auditLogs = [];

        document.addEventListener("DOMContentLoaded", () => {
            loadUsersData();
            loadAuditData();
        });

        function loadUsersData() {
            const defaultUsers = [
                { username: "admin_bengkel", password: "password123", role: "admin", name: "Budi Santoso" },
                { username: "kasir_bengkel", password: "password123", role: "kasir", name: "Rian Hidayat" },
                { username: "gudang_bengkel", password: "password123", role: "gudang", name: "Slamet Riadi" }
            ];

            const stored = localStorage.getItem("bengkel_users");
            if (stored) {
                users = JSON.parse(stored);
            } else {
                users = defaultUsers;
                localStorage.setItem("bengkel_users", JSON.stringify(users));
            }

            renderUsersTable();
        }

        function loadAuditData() {
            const stored = localStorage.getItem("bengkel_audit_logs");
            if (stored) {
                auditLogs = JSON.parse(stored);
            } else {
                auditLogs = [
                    { timestamp: new Date().toLocaleString('id-ID'), user: "system", action: "Inisialisasi", details: "Sistem Keamanan Seeding Default Selesai." }
                ];
                localStorage.setItem("bengkel_audit_logs", JSON.stringify(auditLogs));
            }

            renderAuditTable();
        }

        function renderUsersTable() {
            const tbody = document.getElementById("users-table-body");
            tbody.innerHTML = "";

            users.forEach((u, idx) => {
                const tr = document.createElement("tr");
                tr.className = "hover:bg-slate-50/50 transition-colors";

                const roleBadge = u.role === 'admin' 
                    ? '<span class="inline-flex items-center px-2.5 py-0.5 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-100 text-xs font-bold">Admin</span>'
                    : (u.role === 'kasir'
                        ? '<span class="inline-flex items-center px-2.5 py-0.5 rounded-full bg-indigo-50 text-indigo-700 border border-indigo-100 text-xs font-bold">Kasir</span>'
                        : '<span class="inline-flex items-center px-2.5 py-0.5 rounded-full bg-amber-50 text-amber-700 border border-amber-100 text-xs font-bold">Gudang</span>');

                // Don't allow deletion of the seed admin_bengkel to prevent lock-out
                const actionsHtml = u.username === 'admin_bengkel'
                    ? '<span class="text-slate-400 italic text-xs">Sistem</span>'
                    : `<div class="flex justify-center gap-3">
                        <button onclick="editUserAccount(${idx})" class="text-emerald-600 hover:text-emerald-800 hover:underline">Ubah</button>
                        <button onclick="deleteUserAccount(${idx})" class="text-rose-600 hover:text-rose-800 hover:underline">Hapus</button>
                       </div>`;

                tr.innerHTML = `
                    <td class="px-4 py-4 text-slate-800 font-bold">${u.name}</td>
                    <td class="px-4 py-4 text-slate-500 font-mono text-xs font-semibold">${u.username}</td>
                    <td class="px-4 py-4">${roleBadge}</td>
                    <td class="px-4 py-4 text-center">${actionsHtml}</td>
                `;
                tbody.appendChild(tr);
            });

            // Update stats
            document.getElementById("stat-user-count").innerText = `${users.length} Akun`;
        }

        function renderAuditTable() {
            const tbody = document.getElementById("audit-table-body");
            tbody.innerHTML = "";

            if (auditLogs.length === 0) {
                tbody.innerHTML = `
                    <tr>
                        <td colspan="4" class="px-6 py-10 text-center text-slate-400 font-medium">Log Audit Kosong</td>
                    </tr>
                `;
                return;
            }

            auditLogs.forEach(log => {
                const tr = document.createElement("tr");
                tr.className = "hover:bg-slate-50/50 transition-colors";
                tr.innerHTML = `
                    <td class="px-6 py-4 text-slate-400 font-normal text-xs whitespace-nowrap">${log.timestamp}</td>
                    <td class="px-6 py-4 font-bold text-slate-700">${log.user}</td>
                    <td class="px-6 py-4"><span class="px-2 py-0.5 rounded bg-slate-100 border border-slate-200 text-slate-700 font-bold text-[10px] uppercase">${log.action}</span></td>
                    <td class="px-6 py-4 text-slate-500 font-medium text-xs max-w-sm truncate" title="${log.details}">${log.details}</td>
                `;
                tbody.appendChild(tr);
            });
        }

        function openUserModal() {
            document.getElementById("modal-title").innerText = "Tambah Pengguna Baru";
            document.getElementById("edit-user-idx").value = "";
            document.getElementById("usr-fullname").value = "";
            document.getElementById("usr-username").value = "";
            document.getElementById("usr-password").value = "";
            document.getElementById("usr-role").value = "kasir";
            
            // Enable username editing for new user
            document.getElementById("usr-username").removeAttribute("disabled");

            document.getElementById("user-modal").classList.remove("hidden");
        }

        function closeUserModal() {
            document.getElementById("user-modal").classList.add("hidden");
        }

        function saveUserAccount(e) {
            e.preventDefault();
            const fullname = document.getElementById("usr-fullname").value.trim();
            const username = document.getElementById("usr-username").value.trim();
            const password = document.getElementById("usr-password").value;
            const role = document.getElementById("usr-role").value;
            const idxVal = document.getElementById("edit-user-idx").value;

            const currentUser = JSON.parse(localStorage.getItem("bengkel_current_user") || '{"username": "admin_bengkel"}');

            if (idxVal === "") {
                // ADD NEW USER
                // Check duplicate username
                const exists = users.some(u => u.username === username);
                if (exists) {
                    showToast("Username sudah digunakan!");
                    return;
                }

                users.push({ name: fullname, username, password, role });
                addAuditLog(currentUser.username, "Tambah Akun", `Berhasil mendaftarkan pengguna baru "${username}" (${role.toUpperCase()})`);
                showToast("Pengguna baru berhasil ditambahkan!");
            } else {
                // EDIT EXISTING USER
                const idx = parseInt(idxVal);
                const originalUser = users[idx];
                
                users[idx] = {
                    name: fullname,
                    username: originalUser.username, // keep original username
                    password: password,
                    role: role
                };
                
                addAuditLog(currentUser.username, "Edit Akun", `Mengubah data profil akun "${originalUser.username}"`);
                showToast("Data pengguna berhasil diperbarui!");
            }

            localStorage.setItem("bengkel_users", JSON.stringify(users));
            renderUsersTable();
            closeUserModal();
        }

        function editUserAccount(idx) {
            const u = users[idx];
            document.getElementById("modal-title").innerText = "Ubah Data Pengguna";
            document.getElementById("edit-user-idx").value = idx;
            document.getElementById("usr-fullname").value = u.name;
            document.getElementById("usr-username").value = u.username;
            document.getElementById("usr-password").value = u.password;
            document.getElementById("usr-role").value = u.role;

            // Lock username modification
            document.getElementById("usr-username").setAttribute("disabled", "true");

            document.getElementById("user-modal").classList.remove("hidden");
        }

        function deleteUserAccount(idx) {
            const u = users[idx];
            if (confirm(`Apakah Anda yakin ingin menghapus akun "${u.username}"?`)) {
                const currentUser = JSON.parse(localStorage.getItem("bengkel_current_user") || '{"username": "admin_bengkel"}');
                addAuditLog(currentUser.username, "Hapus Akun", `Menghapus akun pengguna "${u.username}"`);
                
                users.splice(idx, 1);
                localStorage.setItem("bengkel_users", JSON.stringify(users));
                renderUsersTable();
                showToast("Akun berhasil dihapus.");
            }
        }

        function addAuditLog(user, action, details) {
            auditLogs.unshift({
                timestamp: new Date().toLocaleString('id-ID'),
                user,
                action,
                details
            });
            localStorage.setItem("bengkel_audit_logs", JSON.stringify(auditLogs));
            renderAuditTable();
        }

        function clearAuditLogs() {
            if (confirm("Apakah Anda yakin ingin membersihkan semua log audit keamanan?")) {
                const currentUser = JSON.parse(localStorage.getItem("bengkel_current_user") || '{"username": "admin_bengkel"}');
                auditLogs = [];
                addAuditLog(currentUser.username, "Reset Log", "Pembersihan seluruh catatan log audit dilakukan oleh Admin.");
                showToast("Log audit dibersihkan.");
            }
        }
    </script>
    @include('partials.footer-scripts')
</body>
</html>
