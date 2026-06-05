@include('partials.head', ['title' => 'Data Pelanggan - Bengkel Pro', 'allowedRoles' => ['admin']])
<body class="h-full bg-slate-50 flex overflow-hidden">

    <!-- LEFT SIDEBAR -->
    @include('partials.sidebar-admin', ['active' => 'pelanggan'])

    <!-- MAIN CONTENT AREA -->
    <main class="flex-1 flex flex-col min-w-0 overflow-y-auto">
        <!-- Top Bar Header -->
        @include('partials.header-admin')

        <!-- Content Body -->
        <div class="p-8 space-y-8">
            <!-- Toast notification -->
            <div id="toast" class="hidden fixed bottom-5 right-5 z-50 flex items-center gap-3 bg-slate-900 text-white px-5 py-3.5 rounded-2xl shadow-xl transition-all duration-300">
                <span class="w-2.5 h-2.5 rounded-full bg-emerald-400"></span>
                <span id="toast-message" class="text-sm font-semibold">Pelanggan berhasil disimpan!</span>
            </div>

            <!-- Page Title -->
            <div class="flex justify-between items-center">
                <div>
                    <h2 class="text-2xl font-extrabold text-slate-800 tracking-tight">Manajemen Data Pelanggan</h2>
                    <p class="text-slate-500 text-sm mt-1">Registrasi pelanggan baru dan atur pemetaan tingkatan harga (Tier Price Matrix).</p>
                </div>
            </div>

            <!-- Main Split Grid -->
            <div class="grid grid-cols-1 xl:grid-cols-3 gap-8 items-start">
                
                <!-- Left: Customers Listing & Form (Col Span 2) -->
                <div class="xl:col-span-2 space-y-6">
                    <!-- Form Card (Collapsible) -->
                    <div class="bg-white border border-slate-100 rounded-3xl p-6 shadow-sm">
                        <h3 class="text-lg font-bold text-slate-800 mb-6">Pendaftaran Pelanggan Baru</h3>

                        <form onsubmit="saveCustomer(event)" class="grid grid-cols-1 sm:grid-cols-2 gap-6">
                            <div>
                                <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Nama Pelanggan / Toko</label>
                                <input type="text" id="cust-name" placeholder="Misal: CV Mandiri Motor, Budi" required class="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-slate-800 placeholder-slate-400 text-sm focus:outline-none focus:border-emerald-600 focus:bg-white transition-all">
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">No. Handphone / Kontak</label>
                                <input type="text" id="cust-phone" placeholder="Misal: 0812345678" required class="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-slate-800 placeholder-slate-400 text-sm focus:outline-none focus:border-emerald-600 focus:bg-white transition-all">
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Tingkat Matriks Harga (Price Tier)</label>
                                <select id="cust-tier" required class="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm focus:outline-none focus:border-emerald-600 focus:bg-white transition-all">
                                    <option value="1">Tier 1: Eceran (Umum)</option>
                                    <option value="2">Tier 2: Grosir (Semi-Grosir)</option>
                                    <option value="3">Tier 3: Agen (Bengkel Rekanan)</option>
                                    <option value="4">Tier 4: Dealer Resmi (Korporat)</option>
                                </select>
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Alamat Lengkap</label>
                                <input type="text" id="cust-address" placeholder="Misal: Jl. Sudirman No. 45" required class="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-slate-800 placeholder-slate-400 text-sm focus:outline-none focus:border-emerald-600 focus:bg-white transition-all">
                            </div>
                            <div class="sm:col-span-2 flex justify-end gap-3 pt-4 border-t border-slate-100">
                                <button type="reset" class="px-5 py-2.5 border border-slate-200 hover:border-slate-300 text-slate-600 rounded-xl text-sm font-semibold transition-all">Reset</button>
                                <button type="submit" class="bg-[#006341] hover:bg-[#005034] text-white font-bold py-2.5 px-6 rounded-xl flex items-center gap-1.5 shadow-md transition-all text-sm cursor-pointer">Simpan Pelanggan</button>
                            </div>
                        </form>
                    </div>

                    <!-- Customers List Table -->
                    <div class="bg-white border border-slate-100 rounded-3xl shadow-sm overflow-hidden">
                        <div class="p-6 border-b border-slate-100">
                            <h3 class="text-sm font-bold text-slate-800 uppercase tracking-wide">Daftar Pelanggan Terdaftar</h3>
                        </div>
                        <div class="overflow-x-auto">
                            <table class="w-full border-collapse text-left text-sm text-slate-600">
                                <thead>
                                    <tr class="bg-slate-50/50 border-b border-slate-100 text-[10px] font-bold text-slate-400 tracking-wider uppercase select-none">
                                        <th class="px-6 py-4">Nama Pelanggan</th>
                                        <th class="px-6 py-4">No. Kontak</th>
                                        <th class="px-6 py-4">Alamat</th>
                                        <th class="px-6 py-4 text-center">Tingkatan Harga (Price Tier)</th>
                                        <th class="px-6 py-4 text-center">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody id="customer-table-body" class="divide-y divide-slate-50 font-medium">
                                    <!-- Populated dynamically -->
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <!-- Right: Active Customer transaction history details -->
                <div class="space-y-6">
                    <div class="bg-white border border-slate-100 rounded-3xl p-6 shadow-sm">
                        <h3 class="text-sm font-bold text-slate-800 uppercase tracking-wide mb-4">Riwayat Belanja</h3>
                        
                        <div id="history-details" class="space-y-4 text-xs font-semibold text-slate-500">
                            <div class="p-4 bg-slate-50 rounded-2xl text-center text-slate-400 font-medium">
                                Pilih salah satu pelanggan di daftar untuk melihat riwayat belanjanya.
                            </div>
                        </div>
                    </div>
                </div>

            </div>
        </div>
    </main>

    <!-- JS Logic -->
    <script>
        const defaultCustomers = [
            { id: "1", name: "Budi Santoso", phone: "0812998877", address: "Jl. Merdeka No. 10", tier: 1, history: [
                { date: "24/05/2026", invoice: "INV-99271", total: 165000, items: "Oli Shell Advance" }
            ]},
            { id: "2", name: "Doni Nugroho", phone: "0857112233", address: "Jl. Pemuda No. 4", tier: 1, history: [] },
            { id: "3", name: "CV Motor Mandiri", phone: "021776655", address: "Kawasan Industri BSD Blok D", tier: 4, history: [
                { date: "22/05/2026", invoice: "INV-99150", total: 1140000, items: "12 Pcs Oli Shell, 6 Pcs Kampas Rem" }
            ]},
            { id: "4", name: "Sinar Abadi Motor", phone: "0811224455", address: "Jl. Raya Serpong Ruko 3B", tier: 2, history: [
                { date: "20/05/2026", invoice: "INV-98920", total: 320000, items: "Ban Pirelli Rosso" }
            ]},
            { id: "5", name: "PT Sentosa Jaya", phone: "0818223344", address: "Gd. Sentosa Lt. 4, Karawaci", tier: 3, history: [] }
        ];

        let customers = [];

        document.addEventListener("DOMContentLoaded", () => {
            const stored = localStorage.getItem("bengkel_customers");
            if (stored) {
                customers = JSON.parse(stored);
            } else {
                customers = defaultCustomers;
                localStorage.setItem("bengkel_customers", JSON.stringify(customers));
            }
            renderCustomerTable();
        });

        function renderCustomerTable() {
            const tbody = document.getElementById("customer-table-body");
            tbody.innerHTML = "";

            customers.forEach(c => {
                const tr = document.createElement("tr");
                tr.className = "hover:bg-slate-50/40 transition-colors cursor-pointer";
                tr.onclick = (e) => {
                    if (e.target.tagName !== 'BUTTON') {
                        showHistory(c.id);
                    }
                };

                const tierName = c.tier === 4 ? "Tier 4 - Dealer" : (c.tier === 3 ? "Tier 3 - Agen" : (c.tier === 2 ? "Tier 2 - Grosir" : "Tier 1 - Eceran"));
                const tierColor = c.tier === 4 ? "bg-indigo-50 text-indigo-700 border-indigo-100" : (c.tier === 3 ? "bg-sky-50 text-sky-700 border-sky-100" : (c.tier === 2 ? "bg-amber-50 text-amber-700 border-amber-100" : "bg-slate-50 text-slate-600 border-slate-200"));

                tr.innerHTML = `
                    <td class="px-6 py-4 text-slate-800 font-bold">${c.name}</td>
                    <td class="px-6 py-4 text-slate-500 font-normal font-mono">${c.phone}</td>
                    <td class="px-6 py-4 text-slate-500 font-normal">${c.address}</td>
                    <td class="px-6 py-4 text-center">
                        <span class="inline-flex items-center px-3 py-1 rounded-full border text-[10px] font-extrabold uppercase tracking-wide ${tierColor}">
                            ${tierName}
                        </span>
                    </td>
                    <td class="px-6 py-4 text-center text-xs">
                        <button onclick="deleteCustomer('${c.id}')" class="text-rose-600 hover:text-rose-800 hover:underline">Hapus</button>
                    </td>
                `;
                tbody.appendChild(tr);
            });
        }

        function saveCustomer(e) {
            e.preventDefault();
            const name = document.getElementById("cust-name").value;
            const phone = document.getElementById("cust-phone").value;
            const tier = parseInt(document.getElementById("cust-tier").value);
            const address = document.getElementById("cust-address").value;

            if (!name || !phone || !address) return;

            const newCust = {
                id: `cust_${Date.now()}`,
                name: name,
                phone: phone,
                tier: tier,
                address: address,
                history: []
            };

            customers.push(newCust);
            localStorage.setItem("bengkel_customers", JSON.stringify(customers));
            renderCustomerTable();

            document.getElementById("cust-name").value = "";
            document.getElementById("cust-phone").value = "";
            document.getElementById("cust-address").value = "";

            showToast(`Pelanggan "${name}" berhasil terdaftar!`);
        }

        function deleteCustomer(id) {
            customers = customers.filter(c => c.id !== id);
            localStorage.setItem("bengkel_customers", JSON.stringify(customers));
            renderCustomerTable();
            showToast("Pelanggan berhasil dihapus.");
        }

        function showHistory(id) {
            const customer = customers.find(c => c.id === id);
            if (!customer) return;

            const container = document.getElementById("history-details");
            container.innerHTML = `
                <div class="border-b border-slate-100 pb-3">
                    <span class="text-slate-400 block text-[10px] font-bold uppercase tracking-wider">PELANGGAN</span>
                    <span class="text-slate-800 font-extrabold text-sm block mt-0.5">${customer.name}</span>
                </div>
            `;

            if (customer.history.length === 0) {
                container.innerHTML += `
                    <div class="p-4 bg-slate-50 rounded-2xl text-center text-slate-400 font-medium">
                        Belum ada riwayat transaksi belanja.
                    </div>
                `;
            } else {
                customer.history.forEach(h => {
                    const formatRp = val => new Intl.NumberFormat('id-ID', {
                        style: 'currency', currency: 'IDR', minimumFractionDigits: 0
                    }).format(val).replace(/,00$/, '').replace('IDR', 'Rp');

                    container.innerHTML += `
                        <div class="p-4 bg-slate-50/70 border border-slate-100 rounded-2xl space-y-2">
                            <div class="flex justify-between font-bold">
                                <span class="text-slate-700">${h.invoice}</span>
                                <span class="text-slate-400 font-normal">${h.date}</span>
                            </div>
                            <div class="text-[10px] text-slate-500 font-normal">${h.items}</div>
                            <div class="flex justify-between items-baseline pt-1 border-t border-slate-200/50">
                                <span class="text-[9px] text-slate-400 font-bold">TOTAL BELANJA</span>
                                <span class="text-slate-800 font-extrabold">${formatRp(h.total)}</span>
                            </div>
                        </div>
                    `;
                });
            }
        }

        }
    </script>
    @include('partials.footer-scripts')
</body>
</html>
